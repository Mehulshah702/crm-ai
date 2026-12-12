// Restart safety (spec of 11 Dec 2026, Change 4.1 and 4.2). Run: npm test
// No WhatsApp connection is made: Session.connect is replaced by a stub that only counts.
import { after, before, beforeEach, test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';

const dataDir = fs.mkdtempSync(path.join(os.tmpdir(), 'wa-gateway-test-'));
Object.assign(process.env, {
  GATEWAY_API_KEY: 'test-key',
  CRM_WEBHOOK_URL: 'http://127.0.0.1:9/walite/webhook', // nothing listens: events wait in the outbox
  WEBHOOK_SECRET: 'test-secret',
  DATA_DIR: dataDir,
  RESTORE_STAGGER_SECONDS: '0',
  LOG_LEVEL: 'silent',
});

const { manager } = await import('../src/manager.js');
const { Session } = await import('../src/session.js');
const { sessionsDir, stateFile } = await import('../src/config.js');

const ids = Array.from({ length: 28 }, (_, i) => `office${String(i + 1).padStart(2, '0')}`);
const saved = () => JSON.parse(fs.readFileSync(stateFile, 'utf8')).running;
let connects = [];
let onConnect = () => {};

before(() => {
  Session.prototype.connect = async function () {
    connects.push(this.id);
    onConnect(this);
  };
});

beforeEach(() => {
  // A fresh "gateway start": 28 numbers with a saved login, all on the saved list.
  manager.sessions.clear();
  manager.pendingRestore.clear();
  connects = [];
  onConnect = () => {};
  fs.rmSync(sessionsDir, { recursive: true, force: true });
  for (const id of ids) {
    fs.mkdirSync(path.join(sessionsDir, id), { recursive: true });
    fs.writeFileSync(path.join(sessionsDir, id, 'creds.json'), JSON.stringify({ registered: true, me: { id: `${id}@s.whatsapp.net` } }));
  }
  fs.writeFileSync(stateFile, JSON.stringify({ running: ids }));
});

after(() => {
  fs.rmSync(dataDir, { recursive: true, force: true });
  setTimeout(() => process.exit(0), 50).unref(); // the outbox keeps retrying the unreachable CRM
});

test('a restart after 4 numbers are started still has all 28 on the saved list', async () => {
  let atFour = null;
  onConnect = () => {
    if (connects.length === 4) atFour = saved(); // what a second restart at this moment would read
  };
  await manager.restore();
  assert.equal(connects.length, 28);
  assert.deepEqual([...atFour].sort(), ids);
  assert.deepEqual([...saved()].sort(), ids);
  assert.equal(manager.pendingRestore.size, 0);
});

test('the list survives a second restart during start-up (9 Dec: 28 became 4)', async () => {
  // First start: stop the loop after 4 numbers, as a restart would.
  onConnect = () => {
    if (connects.length === 4) manager.shuttingDown = true;
  };
  await manager.restore();
  manager.shuttingDown = false;
  assert.equal(connects.length, 4);
  // Second start: every number comes back.
  manager.sessions.clear();
  manager.pendingRestore.clear();
  connects = [];
  onConnect = () => {};
  await manager.restore();
  assert.deepEqual([...connects].sort(), ids);
});

test('stop, logout, QR timeout and ban still take a number off the list, also during start-up', async () => {
  onConnect = (s) => {
    if (connects.length === 2) {
      // Someone stops office20 before restore() reached it: loaded from its saved login and stopped.
      const other = manager.getOrLoad('office20');
      other.wantRunning = false;
      manager.saveDesired();
    }
    if (s.id === 'office05') {
      s.wantRunning = false; // as on logout / QR timeout / ban
      manager.saveDesired();
    }
  };
  await manager.restore();
  const list = saved();
  assert.ok(!list.includes('office20'), 'stopped before restore reached it');
  assert.ok(!list.includes('office05'), 'logged out during start-up');
  assert.equal(list.length, 26);
  assert.ok(!connects.includes('office20'), 'restore did not start the stopped number');
});

test('Reconnect right after a restart loads the number from its saved login (no "Session not found")', () => {
  assert.equal(manager.get('office07'), null);
  const s = manager.getOrLoad('office07');
  assert.ok(s, 'loaded from the saved login');
  assert.equal(s.id, 'office07');
  assert.equal(manager.getOrLoad('nobody'), null, 'no saved login: still not found');
  assert.equal(manager.getOrLoad('../etc'), null, 'invalid id');
});

test('a saved login not on the list is not started', async () => {
  fs.writeFileSync(stateFile, JSON.stringify({ running: ids.slice(0, 27) }));
  await manager.restore();
  assert.equal(connects.length, 27);
  assert.ok(!connects.includes('office28'));
});
