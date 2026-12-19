// The gateway's web routes, called the way SetuCRM calls them (app/WaLite/Services/GatewayClient.php).
// Run: npm test. The real web server is started with a stub number: no WhatsApp connection is made.
import { after, test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import http from 'node:http';
import os from 'node:os';
import path from 'node:path';
import { Readable } from 'node:stream';

const dataDir = fs.mkdtempSync(path.join(os.tmpdir(), 'wa-gateway-test-'));
const PORT = 39877;
Object.assign(process.env, {
  GATEWAY_API_KEY: 'test-key',
  CRM_WEBHOOK_URL: 'http://127.0.0.1:9/walite/webhook',
  WEBHOOK_SECRET: 'test-secret',
  DATA_DIR: dataDir,
  PORT: String(PORT),
  LOG_LEVEL: 'silent',
});

await import('../src/index.js'); // starts the web server
const { manager } = await import('../src/manager.js');
const { Session } = await import('../src/session.js');

// a picture the stub number can "have" (served over HTTP like WhatsApp's picture server)
const picture = Buffer.alloc(400, 7);
const pictureServer = http.createServer((_req, res) => res.writeHead(200, { 'Content-Type': 'image/jpeg' }).end(picture));
await new Promise((r) => pictureServer.listen(0, '127.0.0.1', r));
const pictureUrl = `http://127.0.0.1:${pictureServer.address().port}/p.jpg`;

after(() => {
  pictureServer.close();
  fs.rmSync(dataDir, { recursive: true, force: true });
  setTimeout(() => process.exit(0), 50).unref();
});

const GROUP = '120363000000000001@g.us';
const ASHA = '919800000001@s.whatsapp.net';

const s = new Session('office01', manager);
s.status = 'connected';
s.wantRunning = true;
s.numberCache.set('919800000001', ASHA);
s.calls = [];
s.sock = {
  user: { id: '919800000099:5@s.whatsapp.net' },
  signalRepository: {},
  sendMessage: async (...args) => {
    s.calls.push(args);
    return { key: { id: `MSG${s.calls.length}` }, message: {} };
  },
  groupFetchAllParticipating: async () => ({
    'b@g.us': { id: '120363000000000002@g.us', subject: 'Zeta orders', size: 9, announce: true },
    'a@g.us': { id: GROUP, subject: 'Alpha delivery', participants: [{ id: ASHA }, { id: 'x@lid' }] },
  }),
  groupMetadata: async (jid) => ({ id: jid, subject: 'Alpha delivery', desc: 'Orders', size: 1, announce: false, participants: [{ id: ASHA, admin: null }] }),
  profilePictureUrl: async (jid) => (jid === ASHA || jid === GROUP ? pictureUrl : null),
  onWhatsApp: async () => [{ exists: true, jid: ASHA }],
  requestPairingCode: async () => 'ABCD1234',
};
manager.sessions.set('office01', s);
const idle = new Session('office09', manager); // known, but not connected
idle.status = 'reconnecting';
manager.sessions.set('office09', idle);

const base = `http://127.0.0.1:${PORT}`;
const call = (method, url, body, key = 'test-key') =>
  fetch(base + url, { method, headers: { 'X-API-Key': key, 'Content-Type': 'application/json', Accept: 'application/json' }, body: body ? JSON.stringify(body) : undefined });
const getJson = async (url) => {
  const r = await call('GET', url);
  return { status: r.status, body: await r.json().catch(() => null) };
};
const postJson = async (url, body) => {
  const r = await call('POST', url, body);
  return { status: r.status, body: await r.json().catch(() => null) };
};

// ---------------------------------------------------------------- groups

test('the group list answers, sorted by name (the "Choose groups to share" screen)', async () => {
  const r = await getJson('/sessions/office01/groups');
  assert.equal(r.status, 200);
  assert.deepEqual(r.body, {
    groups: [
      { jid: GROUP, subject: 'Alpha delivery', size: 2, announce: false },
      { jid: '120363000000000002@g.us', subject: 'Zeta orders', size: 9, announce: true },
    ],
  });
});

test('the group list is no longer a bare 404 (that is what the CRM showed as "Gateway error 404")', async () => {
  const r = await call('GET', '/sessions/office01/groups');
  assert.notEqual(r.status, 404);
  const unknown = await getJson('/sessions/ghost/groups');
  assert.equal(unknown.status, 404);
  assert.equal(unknown.body.error, 'Session not found', 'an unknown number gets a message, not a bare 404');
});

test('the group list needs the API key and a connected number', async () => {
  assert.equal((await call('GET', '/sessions/office01/groups', null, 'wrong')).status, 401);
  const r = await getJson('/sessions/office09/groups');
  assert.equal(r.status, 409);
  assert.match(r.body.error, /not connected/);
});

test('one group\'s name and members', async () => {
  const r = await getJson(`/sessions/office01/groups/${encodeURIComponent(GROUP)}`);
  assert.equal(r.status, 200);
  assert.equal(r.body.group.jid, GROUP);
  assert.deepEqual(r.body.group.participants, [{ jid: ASHA, phone: '919800000001', name: null, admin: null }]);
  assert.equal((await getJson(`/sessions/office01/groups/${encodeURIComponent(ASHA)}`)).status, 422);
});

test('sending to a group over HTTP', async () => {
  const r = await postJson('/sessions/office01/send', { group_jid: GROUP, text: 'Orders close at 10' });
  assert.equal(r.status, 200);
  assert.equal(r.body.jid, GROUP);
  assert.equal(r.body.phone, null);
  assert.deepEqual(s.calls.at(-1), [GROUP, { text: 'Orders close at 10' }]);
});

// ---------------------------------------------------------------- group files

test('a group file nobody kept answers 404; a too-big one 413; one WhatsApp will not give 502', async () => {
  assert.equal((await call('GET', '/sessions/office01/group-media/NOSUCHMSG1')).status, 404);
  s.groupMedia.set('BIGFILE001', { message: { documentMessage: { mimetype: 'application/pdf', fileLength: 20 * 1024 * 1024 } } });
  assert.equal((await call('GET', '/sessions/office01/group-media/BIGFILE001')).status, 413);
  s.groupMedia.set('GONEFILE01', { key: { id: 'GONEFILE01' }, message: { imageMessage: { mimetype: 'image/jpeg', fileLength: 100 } } });
  assert.equal((await call('GET', '/sessions/office01/group-media/GONEFILE01')).status, 502);
  assert.equal((await call('GET', '/sessions/office01/group-media/x')).status, 422);
});

test('a group file is streamed to SetuCRM', async () => {
  const real = s.groupMediaFor;
  s.groupMediaFor = async () => Readable.from([Buffer.from('hello '), Buffer.from('world')]);
  try {
    const r = await call('GET', '/sessions/office01/group-media/ANYFILE001');
    assert.equal(r.status, 200);
    assert.equal(r.headers.get('content-type'), 'application/octet-stream');
    assert.equal(await r.text(), 'hello world');
  } finally {
    s.groupMediaFor = real;
  }
});

test('a download cut off half way is a failed download, not a short file', async () => {
  const real = s.groupMediaFor;
  s.groupMediaFor = async () => {
    let sent = false;
    return new Readable({
      read() {
        if (sent) return; // one chunk, then the connection to WhatsApp is lost
        sent = true;
        this.push(Buffer.from('partial'));
        setTimeout(() => this.destroy(new Error('connection lost')), 20);
      },
    });
  };
  try {
    const r = await call('GET', '/sessions/office01/group-media/ANYFILE002');
    await assert.rejects(r.arrayBuffer());
  } finally {
    s.groupMediaFor = real;
  }
  assert.equal((await getJson('/health')).status, 200, 'the gateway is still up');
});

// ---------------------------------------------------------------- pictures

test('a picture comes back as the image itself (what SetuCRM stores), for a group or a contact', async () => {
  for (const jid of [GROUP, ASHA]) {
    const r = await call('GET', `/sessions/office01/avatar?jid=${encodeURIComponent(jid)}`);
    assert.equal(r.status, 200);
    assert.equal(r.headers.get('content-type'), 'image/jpeg');
    assert.deepEqual(Buffer.from(await r.arrayBuffer()), picture);
  }
});

test('no picture: 404. Not a chat id: 422. ?format=url: the address, as the gateway answered since 1 Dec', async () => {
  assert.equal((await call('GET', `/sessions/office01/avatar?jid=${encodeURIComponent('120363000000000009@g.us')}`)).status, 404);
  assert.equal((await call('GET', '/sessions/office01/avatar?jid=../etc')).status, 422);
  const r = await getJson(`/sessions/office01/avatar?jid=${encodeURIComponent(GROUP)}&format=url`);
  assert.deepEqual(r.body, { url: pictureUrl });
});

// ---------------------------------------------------------------- edit, delete, link by code

test('edit and delete over HTTP', async () => {
  const e = await postJson('/sessions/office01/edit', { jid: ASHA, id: 'ABCDEF123', text: 'Corrected' });
  assert.deepEqual(e, { status: 200, body: { ok: true, id: 'ABCDEF123' } });
  const d = await postJson('/sessions/office01/delete', { jid: GROUP, id: 'ABCDEF123' });
  assert.deepEqual(d, { status: 200, body: { ok: true, id: 'ABCDEF123' } });
  assert.equal((await postJson('/sessions/office01/edit', { jid: ASHA, id: 'x', text: 'hi' })).status, 422);
});

test('link with a phone code over HTTP', async () => {
  const p = new Session('office07', manager);
  p.start = async () => {
    p.status = 'qr';
    p.sock = { requestPairingCode: async () => 'WXYZ5678' };
  };
  manager.sessions.set('office07', p);
  const r = await postJson('/sessions/office07/pair', { phone: '919876543210' });
  assert.equal(r.status, 200);
  assert.equal(r.body.pairing_code, 'WXYZ5678');
  assert.equal((await postJson('/sessions/office07/pair', { phone: '12' })).status, 422);
});

// ---------------------------------------------------------------- what already worked

test('the routes that already worked answer as before', async () => {
  assert.equal((await getJson('/health')).body.ok, true);
  const list = await getJson('/sessions');
  assert.ok(list.body.sessions.find((x) => x.id === 'office01'));
  const info = await getJson('/sessions/office01');
  for (const k of ['id', 'status', 'qr', 'phone', 'name', 'connected_at', 'status_since', 'last_activity_at', 'want_running', 'has_login']) assert.ok(k in info.body, k);
  assert.equal(info.body.pairing_code, null);
  const check = await getJson('/sessions/office01/check?phone=919800000001');
  assert.deepEqual(check.body, { exists: true, jid: ASHA });
  const plain = await postJson('/sessions/office01/send', { to: '919800000001', text: 'Hello' });
  assert.equal(plain.body.id.startsWith('MSG'), true);
  assert.equal(plain.body.status, 'sent');
});
