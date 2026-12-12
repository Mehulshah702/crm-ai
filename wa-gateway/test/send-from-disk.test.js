// Send from disk: media.path is streamed by Baileys (never whole in memory) and only read inside MEDIA_PATH_ROOTS.
// Run: npm test. No WhatsApp connection: the socket is a stub.
import { after, test } from 'node:test';
import assert from 'node:assert/strict';
import crypto from 'node:crypto';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';

const dataDir = fs.mkdtempSync(path.join(os.tmpdir(), 'wa-gateway-test-'));
const allowed = fs.mkdtempSync(path.join(os.tmpdir(), 'wa-allowed-'));
const outside = fs.mkdtempSync(path.join(os.tmpdir(), 'wa-outside-'));
Object.assign(process.env, {
  GATEWAY_API_KEY: 'test-key',
  CRM_WEBHOOK_URL: 'http://127.0.0.1:9/walite/webhook',
  WEBHOOK_SECRET: 'test-secret',
  DATA_DIR: dataDir,
  MEDIA_PATH_ROOTS: allowed,
  LOG_LEVEL: 'silent',
});

const { manager } = await import('../src/manager.js');
const { Session } = await import('../src/session.js');
const { mediaDir } = await import('../src/config.js');

after(() => {
  for (const d of [dataDir, allowed, outside]) fs.rmSync(d, { recursive: true, force: true });
  setTimeout(() => process.exit(0), 50).unref();
});

function connected() {
  const s = new Session('office01', manager);
  s.status = 'connected';
  s.wantRunning = true;
  s.numberCache.set('919800000000', '919800000000@s.whatsapp.net');
  s.sent = [];
  s.sock = {
    sendMessage: async (jid, content) => {
      s.sent.push({ jid, content });
      return { key: { id: `MSG${s.sent.length}` }, message: {} };
    },
  };
  return s;
}

const brochure = Buffer.from('%PDF-1.7 brochure '.repeat(1000));
const pdf = path.join(allowed, 'brochure.pdf');
fs.writeFileSync(pdf, brochure);

test('a file inside MEDIA_PATH_ROOTS is handed to Baileys as a path (streamed), not loaded', async () => {
  const s = connected();
  const out = await s.send({ to: '919800000000', caption: 'Our brochure', media: { path: pdf, mimetype: 'application/pdf', filename: 'Brochure.pdf' } });
  assert.equal(out.id, 'MSG1');
  const doc = s.sent[0].content;
  assert.deepEqual(doc.document, { url: fs.realpathSync(pdf) });
  assert.equal(doc.fileName, 'Brochure.pdf');
  assert.equal(doc.caption, 'Our brochure');
});

test('store: the file is copied (not loaded) and named after its content, like a base64 send', async () => {
  const s = connected();
  const out = await s.send({ to: '919800000000', media: { path: pdf, mimetype: 'application/pdf', filename: 'Brochure.pdf', store: true } });
  const expected = `${crypto.createHash('sha256').update(brochure).digest('hex').slice(0, 32)}.pdf`;
  assert.equal(out.media.file, expected);
  assert.equal(out.media.size, brochure.length);
  assert.ok(fs.readFileSync(path.join(mediaDir, 'office01', expected)).equals(brochure));
  // The same file sent the old way (base64) gets the same name: still one copy.
  const s2 = connected();
  const out2 = await s2.send({ to: '919800000000', media: { base64: brochure.toString('base64'), mimetype: 'application/pdf', filename: 'Brochure.pdf', store: true } });
  assert.equal(out2.media.file, expected);
});

test('paths outside MEDIA_PATH_ROOTS, relative paths, links out and missing files are refused with "media.path:"', async () => {
  const s = connected();
  const secret = path.join(outside, 'secret.pdf');
  fs.writeFileSync(secret, 'secret');
  const link = path.join(allowed, 'link.pdf');
  fs.symlinkSync(secret, link);
  for (const p of [secret, link, 'brochure.pdf', path.join(allowed, '..', path.basename(outside), 'secret.pdf'), path.join(allowed, 'missing.pdf'), allowed]) {
    await assert.rejects(
      s.send({ to: '919800000000', media: { path: p, mimetype: 'application/pdf' } }),
      (err) => err.status === 422 && err.message.startsWith('media.path:'),
      p,
    );
  }
  assert.equal(s.sent.length, 0, 'nothing went out');
});

test('the size limit still applies to a file from disk', async () => {
  const s = connected();
  const big = path.join(allowed, 'big.bin');
  const fh = fs.openSync(big, 'w');
  fs.ftruncateSync(fh, 17 * 1024 * 1024);
  fs.closeSync(fh);
  await assert.rejects(s.send({ to: '919800000000', media: { path: big, mimetype: 'video/mp4' } }), (err) => err.status === 413);
});
