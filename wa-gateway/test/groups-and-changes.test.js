// Group messages, group name / members, ticks, and edits / deletes: what the gateway sends to SetuCRM.
// Run: npm test. No WhatsApp connection: the socket is a stub, SetuCRM is a local recorder (test/helpers.js).
import { after, beforeEach, test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { names, startCrm } from './helpers.js';

const crm = await startCrm();
const dataDir = fs.mkdtempSync(path.join(os.tmpdir(), 'wa-gateway-test-'));
Object.assign(process.env, {
  GATEWAY_API_KEY: 'test-key',
  CRM_WEBHOOK_URL: crm.url,
  WEBHOOK_SECRET: 'test-secret',
  DATA_DIR: dataDir,
  LOG_LEVEL: 'silent',
});

const { manager } = await import('../src/manager.js');
const { Session } = await import('../src/session.js');
const { config } = await import('../src/config.js');

after(() => {
  crm.close();
  fs.rmSync(dataDir, { recursive: true, force: true });
  setTimeout(() => process.exit(0), 50).unref();
});

const GROUP = '120363000000000001@g.us';
const ASHA = '919800000001@s.whatsapp.net';
const ME = '919800000099';

let metaCalls = 0;
function connected() {
  const s = new Session('office01', manager);
  s.status = 'connected';
  s.wantRunning = true;
  s.phone = ME;
  s.sock = {
    user: { id: `${ME}:5@s.whatsapp.net` },
    signalRepository: { lidMapping: { getPNForLID: async () => null } },
    groupMetadata: async (jid) => {
      metaCalls++;
      return {
        id: jid,
        subject: 'Shri Hari Delivery',
        desc: 'Daily orders',
        owner: ASHA,
        size: 3,
        creation: 1700000000,
        announce: false,
        participants: [
          { id: ASHA, admin: 'admin' },
          { id: '5555@lid', phoneNumber: '919800000002@s.whatsapp.net', notify: 'Ravi' },
          { id: '777@lid' },
        ],
      };
    },
  };
  return s;
}

const groupMsg = (id, message, extra = {}) => ({
  key: { id, remoteJid: GROUP, participant: ASHA, fromMe: false },
  pushName: 'Asha',
  messageTimestamp: 1766000000,
  message,
  ...extra,
});
const chatMsg = (id, text) => ({ key: { id, remoteJid: ASHA, fromMe: false }, pushName: 'Asha', messageTimestamp: 1766000001, message: { conversation: text } });

beforeEach(async () => {
  config.groupsEnabled = true;
  metaCalls = 0;
  await crm.quiet(50);
});

test('a group message goes to SetuCRM as group_messages, after the group\'s name and members', async () => {
  const s = connected();
  await s.onUpsert({ type: 'notify', messages: [groupMsg('GM1', { conversation: 'Tiffin ready' })] });
  const ev = await crm.quiet();
  assert.deepEqual(names(ev), ['group_meta', 'group_messages']);
  assert.deepEqual(ev[0].data.group, {
    jid: GROUP,
    subject: 'Shri Hari Delivery',
    description: 'Daily orders',
    owner: ASHA,
    size: 3,
    created: 1700000000,
    announce: false,
    participants: [
      { jid: ASHA, phone: '919800000001', name: null, admin: 'admin' },
      { jid: '5555@lid', phone: '919800000002', name: 'Ravi', admin: null },
      { jid: '777@lid', phone: null, name: null, admin: null },
    ],
  });
  assert.deepEqual(ev[1].data.messages, [
    {
      id: 'GM1',
      jid: GROUP,
      group_jid: GROUP,
      phone: null,
      from_me: false,
      push_name: 'Asha',
      type: 'text',
      text: 'Tiffin ready',
      timestamp: 1766000000,
      status: null,
      history: false,
      media: null,
      sender_jid: ASHA,
      sender_phone: '919800000001',
    },
  ]);
  assert.equal(ev[1].session, 'office01');
});

test('the group name / members are sent once, not with every message', async () => {
  const s = connected();
  await s.onUpsert({ type: 'notify', messages: [groupMsg('GM1', { conversation: 'one' })] });
  await s.onUpsert({ type: 'notify', messages: [groupMsg('GM2', { conversation: 'two' }), groupMsg('GM3', { conversation: 'three' })] });
  const ev = await crm.quiet();
  assert.deepEqual(names(ev), ['group_meta', 'group_messages', 'group_messages']);
  assert.equal(metaCalls, 1);
  assert.deepEqual(ev[2].data.messages.map((m) => m.id), ['GM2', 'GM3']);
});

test('a chat message and a group message in the same batch: the chat message is unchanged and goes first', async () => {
  const s = connected();
  await s.onUpsert({ type: 'notify', messages: [chatMsg('C1', 'Hello'), groupMsg('GM1', { conversation: 'Hi group' })] });
  const ev = await crm.quiet();
  assert.deepEqual(names(ev), ['messages', 'group_meta', 'group_messages']);
  assert.deepEqual(ev[0].data.messages.map((m) => m.id), ['C1'], 'the group message is not in the chat event');
  assert.equal(ev[0].data.catchup, false);
  assert.equal(ev[2].data.messages[0].id, 'GM1');
});

test('a group reply says which message it answers', async () => {
  const s = connected();
  const msg = groupMsg('GM5', {
    extendedTextMessage: { text: 'Yes', contextInfo: { stanzaId: 'GM1', participant: '919800000002@s.whatsapp.net', quotedMessage: { conversation: 'Tiffin ready?' } } },
  });
  await s.onUpsert({ type: 'notify', messages: [msg] });
  const ev = await crm.quiet();
  assert.deepEqual(ev.find((e) => e.event === 'group_messages').data.messages[0].quoted, {
    id: 'GM1',
    participant: '919800000002@s.whatsapp.net',
    type: 'text',
    text: 'Tiffin ready?',
  });
});

test('a group photo or file is not downloaded: SetuCRM fetches it later, only for a shared group', async () => {
  const s = connected();
  const msg = groupMsg('GM7', { documentMessage: { mimetype: 'application/pdf', fileName: 'menu.pdf', fileLength: 5000, caption: 'Menu' } });
  await s.onUpsert({ type: 'notify', messages: [msg] });
  const ev = await crm.quiet();
  const item = ev.find((e) => e.event === 'group_messages').data.messages[0];
  assert.equal(item.type, 'document');
  assert.equal(item.text, 'Menu');
  assert.deepEqual(item.media, { mimetype: 'application/pdf', filename: 'menu.pdf', size: 5000, path: null, on_request: true });
  assert.equal(s.groupMedia.get('GM7'), msg, 'kept for a while so it can be fetched');
  assert.equal(fs.existsSync(path.join(dataDir, 'media', 'office01')), false, 'nothing written to disk');
});

test('voice notes are "audio" and unknown kinds "other" for groups (what SetuCRM stores)', async () => {
  const s = connected();
  await s.onUpsert({
    type: 'notify',
    messages: [groupMsg('GV1', { audioMessage: { mimetype: 'audio/ogg; codecs=opus', ptt: true, fileLength: 800 } }), groupMsg('GU1', { orderMessage: {} })],
  });
  const ev = await crm.quiet();
  const items = ev.find((e) => e.event === 'group_messages').data.messages;
  assert.deepEqual(items.map((m) => m.type), ['audio', 'other']);
});

test('a message we sent from the CRM is not sent back to it when WhatsApp echoes it', async () => {
  const s = connected();
  s.sentCache.set('GM8', { conversation: 'sent by the CRM' });
  await s.onUpsert({ type: 'notify', messages: [{ key: { id: 'GM8', remoteJid: GROUP, fromMe: true }, messageTimestamp: 1766000000, message: { conversation: 'sent by the CRM' } }] });
  assert.deepEqual(await crm.quiet(), []);
});

test('a message we sent from the phone is a group message from us', async () => {
  const s = connected();
  await s.onUpsert({ type: 'notify', messages: [{ key: { id: 'GM9', remoteJid: GROUP, fromMe: true }, messageTimestamp: 1766000000, status: 2, message: { conversation: 'from my phone' } }] });
  const item = (await crm.quiet()).find((e) => e.event === 'group_messages').data.messages[0];
  assert.equal(item.from_me, true);
  assert.equal(item.sender_jid, null);
  assert.equal(item.sender_phone, ME);
  assert.equal(item.status, 'sent');
});

test('catch-up older than HISTORY_DAYS is not sent for groups', async () => {
  const s = connected();
  const old = groupMsg('GOLD', { conversation: 'ancient' }, { messageTimestamp: Math.floor(Date.now() / 1000) - 90 * 86400 });
  const fresh = groupMsg('GNEW', { conversation: 'recent' }, { messageTimestamp: Math.floor(Date.now() / 1000) - 3600 });
  await s.onUpsert({ type: 'append', messages: [old, fresh] });
  const ev = await crm.quiet();
  assert.deepEqual(ev.find((e) => e.event === 'group_messages').data.messages.map((m) => m.id), ['GNEW']);
});

test('GROUPS_ENABLED=0: no group events at all, chats and edits still work', async () => {
  config.groupsEnabled = false;
  const s = connected();
  const edit = { key: { id: 'E1', remoteJid: ASHA, fromMe: false }, messageTimestamp: 1766000500, message: { protocolMessage: { type: 14, key: { id: 'C1', remoteJid: ASHA }, editedMessage: { conversation: 'fixed' } } } };
  await s.onUpsert({ type: 'notify', messages: [chatMsg('C1', 'Hello'), groupMsg('GM1', { conversation: 'Hi group' }), edit] });
  s.onUpdates([{ key: { id: 'GM9', remoteJid: GROUP, fromMe: true }, update: { status: 3 } }]);
  s.onGroupChanges({ 'groups.update': [{ id: GROUP }] });
  const ev = await crm.quiet(400);
  assert.deepEqual(names(ev), ['messages', 'message_changes']);
  assert.equal(metaCalls, 0);
});

// ---------------------------------------------------------------- failures never reach chat messages

test('a failure while handling a group message cannot stop a chat message', async () => {
  const s = connected();
  s.groupMedia = { set() { throw new Error('boom'); } }; // a group photo then fails inside the group path
  const photo = groupMsg('GP1', { imageMessage: { mimetype: 'image/jpeg', fileLength: 100 } });
  await s.onUpsert({ type: 'notify', messages: [chatMsg('C1', 'Hello'), photo] });
  const ev = await crm.quiet();
  assert.deepEqual(names(ev), ['messages']);
  assert.equal(ev[0].data.messages[0].id, 'C1');
});

test('if WhatsApp will not give the group\'s members, the group messages still go through', async () => {
  const s = connected();
  s.sock.groupMetadata = async () => { throw new Error('not a member'); };
  await s.onUpsert({ type: 'notify', messages: [groupMsg('GM1', { conversation: 'still here' })] });
  const ev = await crm.quiet();
  assert.deepEqual(names(ev), ['group_messages']);
  // and it asks again later, not on every message
  await s.onUpsert({ type: 'notify', messages: [groupMsg('GM2', { conversation: 'again' })] });
  assert.deepEqual(names(await crm.quiet()), ['group_messages']);
});

// ---------------------------------------------------------------- group name / members changing

test('many member changes at once make one group update, a few seconds later', async () => {
  const s = connected();
  for (let i = 0; i < 5; i++) s.onGroupChanges({ 'group-participants.update': { id: GROUP, action: 'add', participants: [`9198000000${i}@s.whatsapp.net`] } });
  s.onGroupChanges({ 'groups.update': [{ id: GROUP, subject: 'Renamed' }] });
  assert.equal(s.groupMetaTimers.size, 1);
  assert.deepEqual(await crm.quiet(100), [], 'not at once');
  await new Promise((r) => setTimeout(r, 5200));
  const ev = await crm.quiet();
  assert.deepEqual(names(ev), ['group_meta']);
  assert.equal(metaCalls, 1);
  assert.equal(s.groupMetaTimers.size, 0);
});

// ---------------------------------------------------------------- ticks

test('ticks on a group message we sent go as group_statuses; chat ticks are unchanged', async () => {
  const s = connected();
  s.onUpdates([
    { key: { id: 'GM9', remoteJid: GROUP, fromMe: true }, update: { status: 3 } },
    { key: { id: 'C9', remoteJid: ASHA, fromMe: true }, update: { status: 4 } },
    { key: { id: 'GM10', remoteJid: GROUP, fromMe: false }, update: { status: 3 } }, // someone else's message: not ours to tick
  ]);
  const ev = await crm.quiet();
  assert.deepEqual(names(ev), ['message_status', 'group_statuses']);
  assert.deepEqual(ev[0].data.updates, [{ id: 'C9', status: 'read' }]);
  assert.deepEqual(ev[1].data.statuses, [{ id: 'GM9', status: 'delivered' }]);
});

// ---------------------------------------------------------------- edits and deletes

const proto = (id, remoteJid, type, extra = {}, fromMe = false) => ({
  key: { id, remoteJid, fromMe, participant: remoteJid.endsWith('@g.us') ? ASHA : undefined },
  messageTimestamp: 1766000500,
  message: { protocolMessage: { type, key: { id: 'ORIG1', remoteJid }, ...extra } },
});

test('a message edited on WhatsApp reaches SetuCRM as an edit of the original (chat and group)', async () => {
  const s = connected();
  await s.onUpsert({ type: 'notify', messages: [proto('E1', ASHA, 14, { editedMessage: { conversation: 'New text' } }), proto('E2', GROUP, 14, { editedMessage: { extendedTextMessage: { text: 'Group fix' } } })] });
  const ev = await crm.quiet();
  assert.deepEqual(names(ev), ['message_changes']);
  assert.deepEqual(ev[0].data.changes, [
    { kind: 'edit', id: 'ORIG1', jid: ASHA, group: false, from_me: false, text: 'New text', timestamp: 1766000500 },
    { kind: 'edit', id: 'ORIG1', jid: GROUP, group: true, from_me: false, text: 'Group fix', timestamp: 1766000500 },
  ]);
});

test('a message deleted for everyone reaches SetuCRM as a delete of the original', async () => {
  const s = connected();
  await s.onUpsert({ type: 'notify', messages: [proto('D1', ASHA, 0), proto('D2', GROUP, 0, {}, true)] });
  const ev = await crm.quiet();
  assert.deepEqual(ev[0].data.changes, [
    { kind: 'delete', id: 'ORIG1', jid: ASHA, group: false, from_me: false, text: null, timestamp: 1766000500 },
    { kind: 'delete', id: 'ORIG1', jid: GROUP, group: true, from_me: true, text: null, timestamp: 1766000500 },
  ]);
});

test('edits and deletes reported as a message update (the other way WhatsApp tells us) are sent too', async () => {
  const s = connected();
  s.onUpdates([
    { key: { id: 'C1', remoteJid: ASHA, fromMe: false }, update: { message: { editedMessage: { message: { conversation: 'Edited' } } }, messageTimestamp: 1766000600 } },
    { key: { id: 'C2', remoteJid: GROUP, fromMe: false }, update: { messageStubType: 1 } },
  ]);
  const ev = await crm.quiet();
  assert.deepEqual(names(ev), ['message_changes']);
  assert.deepEqual(ev[0].data.changes.map((c) => [c.kind, c.id, c.group, c.text]), [['edit', 'C1', false, 'Edited'], ['delete', 'C2', true, null]]);
});

test('other special messages (reactions, protocol housekeeping) are still ignored', async () => {
  const s = connected();
  await s.onUpsert({
    type: 'notify',
    messages: [
      { key: { id: 'R1', remoteJid: ASHA, fromMe: false }, messageTimestamp: 1, message: { reactionMessage: { text: '👍', key: { id: 'C1' } } } },
      { key: { id: 'P9', remoteJid: ASHA, fromMe: false }, messageTimestamp: 1, message: { protocolMessage: { type: 5 } } },
    ],
  });
  assert.deepEqual(await crm.quiet(), []);
});

test('Status posts and channels never produce a group or change event', async () => {
  const s = connected();
  await s.onUpsert({ type: 'notify', messages: [proto('S1', 'status@broadcast', 0), proto('N1', '1203@newsletter', 14, { editedMessage: { conversation: 'x' } })] });
  assert.deepEqual(await crm.quiet(), []);
});
