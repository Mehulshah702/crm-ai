// Sending: to a group, as a reply, link clean-up, edit, delete, link-by-phone-code. And that plain sends are unchanged.
// Run: npm test. No WhatsApp connection: the socket is a stub.
import { after, test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';

const dataDir = fs.mkdtempSync(path.join(os.tmpdir(), 'wa-gateway-test-'));
Object.assign(process.env, {
  GATEWAY_API_KEY: 'test-key',
  CRM_WEBHOOK_URL: 'http://127.0.0.1:9/walite/webhook',
  WEBHOOK_SECRET: 'test-secret',
  DATA_DIR: dataDir,
  LOG_LEVEL: 'silent',
});

const { manager } = await import('../src/manager.js');
const { Session } = await import('../src/session.js');

after(() => {
  fs.rmSync(dataDir, { recursive: true, force: true });
  setTimeout(() => process.exit(0), 50).unref();
});

const GROUP = '120363000000000001@g.us';
const ASHA = '919800000001@s.whatsapp.net';

function connected() {
  const s = new Session('office01', manager);
  s.status = 'connected';
  s.wantRunning = true;
  s.numberCache.set('919800000001', ASHA);
  s.calls = [];
  s.sock = {
    user: { id: '919800000099:5@s.whatsapp.net' },
    // no onWhatsApp: a send to a group must not look the number up
    sendMessage: async (...args) => {
      s.calls.push(args);
      return { key: { id: `MSG${s.calls.length}` }, message: {} };
    },
  };
  s.linkPreview = async () => null; // never touch the network
  return s;
}

const rejects = (promise, status, text) =>
  assert.rejects(promise, (e) => {
    assert.equal(e.status, status);
    if (text) assert.match(e.message, text);
    return true;
  });

// ---------------------------------------------------------------- plain sends are unchanged

test('a plain text send is handed to Baileys exactly as before, and the answer only gains "text"', async () => {
  const s = connected();
  const out = await s.send({ to: '919800000001', text: 'Your tiffin is on the way' });
  assert.equal(s.calls[0].length, 2, 'no extra options');
  assert.deepEqual(s.calls[0], [ASHA, { text: 'Your tiffin is on the way' }]);
  assert.deepEqual({ ...out, timestamp: 0 }, { id: 'MSG1', jid: ASHA, phone: '919800000001', status: 'sent', timestamp: 0, text: 'Your tiffin is on the way' });
});

test('a file send is unchanged (no text field, no preview)', async () => {
  const s = connected();
  const out = await s.send({ to: '919800000001', caption: 'Menu', media: { base64: Buffer.from('pdf').toString('base64'), mimetype: 'application/pdf', filename: 'menu.pdf' } });
  assert.equal(s.calls[0].length, 2);
  assert.equal(s.calls[0][1].fileName, 'menu.pdf');
  assert.equal('text' in out, false);
});

// ---------------------------------------------------------------- links

test('a bare web address gets https:// and the answer says what went out', async () => {
  const s = connected();
  s.linkPreview = async (t) => ({ title: 'Unicrop', 'matched-text': t });
  const out = await s.send({ to: '919800000001', text: 'See unicropbiochem.com for the menu' });
  assert.equal(out.text, 'See https://unicropbiochem.com for the menu');
  assert.equal(s.calls[0][1].text, 'See https://unicropbiochem.com for the menu');
  assert.equal(s.calls[0][1].linkPreview.title, 'Unicrop');
});

test('a link whose preview could not be built is sent as plain text, without Baileys trying the page again', async () => {
  const s = connected();
  await s.send({ to: '919800000001', text: 'Menu: https://example.com/menu' });
  assert.equal(s.calls[0][1].linkPreview, null);
});

test('a message with two links, or none, is sent as written', async () => {
  const s = connected();
  const two = await s.send({ to: '919800000001', text: 'a.com and b.com' });
  assert.equal(two.text, 'a.com and b.com');
  const none = await s.send({ to: '919800000001', text: 'Rs.250 per tiffin, 1.5 kg' });
  assert.equal(none.text, 'Rs.250 per tiffin, 1.5 kg');
  assert.equal('linkPreview' in s.calls[1][1], false);
});

// ---------------------------------------------------------------- groups

test('sending to a group: no number lookup, no phone in the answer', async () => {
  const s = connected();
  const out = await s.send({ group_jid: GROUP, text: 'Orders close at 10' });
  assert.deepEqual(s.calls[0], [GROUP, { text: 'Orders close at 10' }]);
  assert.equal(out.jid, GROUP);
  assert.equal(out.phone, null);
});

test('a file to a group', async () => {
  const s = connected();
  await s.send({ group_jid: GROUP, text: 'Menu', media: { base64: Buffer.from('x').toString('base64'), mimetype: 'image/jpeg' } });
  assert.equal(s.calls[0][0], GROUP);
  assert.equal(s.calls[0][1].caption, 'Menu');
  assert.ok(s.calls[0][1].image);
});

test('group_jid must be a group', async () => {
  const s = connected();
  await rejects(s.send({ group_jid: ASHA, text: 'hi' }), 422, /Invalid group/);
  assert.equal(s.calls.length, 0);
});

// ---------------------------------------------------------------- replies

test('a reply to a customer message is sent as a reply', async () => {
  const s = connected();
  await s.send({ to: '919800000001', text: 'Yes this one', quoted: { id: 'ORIGINAL1', from_me: false, type: 'text', text: 'Which plan?' } });
  assert.deepEqual(s.calls[0][2], { quoted: { key: { remoteJid: ASHA, fromMe: false, id: 'ORIGINAL1', participant: undefined }, message: { conversation: 'Which plan?' } } });
});

test('a reply in a group names who wrote the message (or us, for our own)', async () => {
  const s = connected();
  await s.send({ group_jid: GROUP, text: 'ok', quoted: { id: 'GMSG0001', from_me: false, participant: ASHA, text: 'Tiffin ready?' } });
  assert.equal(s.calls[0][2].quoted.key.participant, ASHA);
  await s.send({ group_jid: GROUP, text: 'ok', quoted: { id: 'GMSG0002', from_me: true, type: 'image' } });
  assert.equal(s.calls[1][2].quoted.key.participant, '919800000099:5@s.whatsapp.net');
  assert.equal(s.calls[1][2].quoted.message.conversation, '[image]');
});

test('an unusable reply reference sends the message plainly', async () => {
  const s = connected();
  await s.send({ to: '919800000001', text: 'hello', quoted: { id: 'x', text: 'too short an id' } });
  assert.equal(s.calls[0].length, 2);
});

// ---------------------------------------------------------------- edit / delete

test('edit changes the text of a message we sent, without fetching a link preview', async () => {
  const s = connected();
  assert.deepEqual(await s.editMessage({ jid: ASHA, id: 'ABCDEF123', text: 'Corrected' }), { ok: true, id: 'ABCDEF123' });
  assert.deepEqual(s.calls[0], [ASHA, { text: 'Corrected', edit: { remoteJid: ASHA, fromMe: true, id: 'ABCDEF123' }, linkPreview: null }]);
});

test('delete removes a message we sent, for everyone (chat or group)', async () => {
  const s = connected();
  await s.deleteMessage({ jid: GROUP, id: 'ABCDEF123' });
  assert.deepEqual(s.calls[0], [GROUP, { delete: { remoteJid: GROUP, fromMe: true, id: 'ABCDEF123' } }]);
});

test('edit and delete refuse anything that is not one of our messages in a real chat', async () => {
  const s = connected();
  await rejects(s.editMessage({ jid: ASHA, id: 'x', text: 'hi' }), 422, /Invalid message id/);
  await rejects(s.editMessage({ jid: 'status@broadcast', id: 'ABCDEF123', text: 'hi' }), 422, /Invalid chat/);
  await rejects(s.editMessage({ jid: ASHA, id: 'ABCDEF123', text: '  ' }), 422, /empty/);
  await rejects(s.deleteMessage({ jid: '../etc', id: 'ABCDEF123' }), 422, /Invalid chat/);
  assert.equal(s.calls.length, 0);
});

test('edit and delete need a connected number', async () => {
  const s = connected();
  s.status = 'reconnecting';
  await rejects(s.editMessage({ jid: ASHA, id: 'ABCDEF123', text: 'hi' }), 409);
});

// ---------------------------------------------------------------- link with a phone code

test('link with a phone number: answers with the code, and only while a QR is being offered', async () => {
  const s = new Session('office02', manager);
  s.start = async () => {
    s.status = 'qr';
    s.sock = { requestPairingCode: async (digits) => (digits === '919876543210' ? 'ABCD1234' : 'WRONG') };
  };
  assert.equal(s.info().pairing_code, null);
  const info = await s.pair('+91 98765-43210');
  assert.equal(info.pairing_code, 'ABCD1234');
  assert.equal(info.status, 'qr');
  s.status = 'connected'; // linked: the code is no longer shown
  assert.equal(s.info().pairing_code, null);
});

test('link with a phone number refuses a bad number and a number that is already connected', async () => {
  const s = new Session('office03', manager);
  await rejects(s.pair('123'), 422, /country code/);
  s.status = 'connected';
  await rejects(s.pair('919876543210'), 409, /already connected/);
});
