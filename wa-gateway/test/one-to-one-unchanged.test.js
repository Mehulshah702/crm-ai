// One-to-one chats must come out exactly as they did before groups / edits / replies were added.
// golden/one-to-one.json was recorded from the gateway before that work (see test/fixtures/one-to-one.js).
// Run: npm test. No WhatsApp connection.
import { after, test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { isJidBroadcast, isJidStatusBroadcast } from 'baileys';

const dataDir = fs.mkdtempSync(path.join(os.tmpdir(), 'wa-gateway-test-'));
Object.assign(process.env, {
  GATEWAY_API_KEY: 'test-key',
  CRM_WEBHOOK_URL: 'http://127.0.0.1:9/walite/webhook',
  WEBHOOK_SECRET: 'test-secret',
  DATA_DIR: dataDir,
  LOG_LEVEL: 'silent',
});

const { normalize, isSupportedChat } = await import('../src/normalize.js');
const { ignoreJid } = await import('../src/groups.js');
const { fixtures, jids, fakeSession } = await import('./fixtures/one-to-one.js');
const golden = JSON.parse(fs.readFileSync(new URL('./golden/one-to-one.json', import.meta.url), 'utf8'));

after(() => {
  fs.rmSync(dataDir, { recursive: true, force: true });
  setTimeout(() => process.exit(0), 50).unref();
});

for (const [name, msg] of Object.entries(fixtures)) {
  test(`one-to-one "${name}" is exactly what it was before`, async () => {
    const now = await normalize(fakeSession(), msg, { download: false });
    if (name === 'quotedReply') {
      // The only addition: a reply also says which message it answers. Everything else is unchanged.
      const { quoted, ...rest } = now;
      assert.deepEqual(rest, golden.messages[name]);
      assert.deepEqual(quoted, { id: 'ORIGINAL1', participant: '919800000001@s.whatsapp.net', type: 'text', text: 'Which plan do you want?' });
      assert.equal(now.quoted_id, 'ORIGINAL1', 'the old quoted_id is still there');
    } else {
      assert.deepEqual(now, golden.messages[name]);
    }
  });
}

test('which chats the one-to-one path handles is unchanged', () => {
  for (const j of jids) assert.equal(isSupportedChat(j), golden.supported[j], j);
});

test('with groups switched off, the socket ignores exactly the chats it ignored before', () => {
  // the test the gateway used before groups existed
  const before = (jid) => isJidStatusBroadcast(jid) || (!isSupportedChat(jid) && !isJidBroadcast(jid));
  for (const j of [...jids, '', undefined, null, '1203630@g.us', '5511999999999@s.whatsapp.net']) {
    assert.equal(ignoreJid(j, false), !!before(j), `GROUPS_ENABLED=0, ${j}`);
  }
});

test('with groups on, only groups are let through (Status and channels stay ignored)', () => {
  for (const j of jids) {
    const isGroup = j.endsWith('@g.us');
    assert.equal(ignoreJid(j, true), isGroup ? false : ignoreJid(j, false), j);
  }
  assert.equal(ignoreJid('status@broadcast', true), true);
  assert.equal(ignoreJid('120363111111111111@newsletter', true), true);
  assert.equal(ignoreJid(undefined, true), true);
});
