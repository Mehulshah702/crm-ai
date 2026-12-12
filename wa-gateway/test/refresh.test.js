// Night reconnect rules (one at a time, busiest first, skips, stop on a number not back) and the Clean level.
// Run: npm test. No WhatsApp connection is made.
import { after, beforeEach, test } from 'node:test';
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
  NIGHT_RECONNECT_GAP_SECONDS: '0',
  LOG_LEVEL: 'silent',
});

const { manager } = await import('../src/manager.js');
const { Session } = await import('../src/session.js');
const { TtlCache } = await import('../src/cache.js');
const { MemoryGate } = await import('../src/memory.js');

let order = [];
let inFlight = 0;
let maxInFlight = 0;

function number(id, handled, { back = true } = {}) {
  const s = new Session(id, manager);
  s.wantRunning = true;
  s.status = 'connected';
  s.handledSinceRefresh = handled;
  s.refresh = async () => {
    inFlight++;
    maxInFlight = Math.max(maxInFlight, inFlight);
    order.push(id);
    await new Promise((r) => setTimeout(r, 5));
    inFlight--;
    return back;
  };
  manager.sessions.set(id, s);
  return s;
}

beforeEach(() => {
  manager.sessions.clear();
  order = [];
  inFlight = 0;
  maxInFlight = 0;
});

after(() => {
  fs.rmSync(dataDir, { recursive: true, force: true });
  setTimeout(() => process.exit(0), 50).unref();
});

test('one number at a time, busiest first', async () => {
  number('a', 5);
  number('b', 50);
  number('c', 20);
  await manager.nightReconnect();
  assert.deepEqual(order, ['b', 'c', 'a']);
  assert.equal(maxInFlight, 1);
  assert.equal(manager.lastNight.reconnected, 3);
});

test('a number that does not come back stops the sequence', async () => {
  number('a', 30);
  number('b', 20, { back: false });
  number('c', 10);
  await manager.nightReconnect();
  assert.deepEqual(order, ['a', 'b']);
  assert.equal(manager.lastNight.stopped_at, 'b');
  assert.deepEqual(manager.lastNight.not_back_yet, ['b']);
});

test('never mid-send, never while busy, never right after linking', async () => {
  const sending = number('sending', 40);
  sending.lastSendAt = Date.now();
  const busy = number('busy', 30);
  busy.handlerBusySince = Date.now();
  const linked = number('linked', 20);
  linked.linkedAt = Date.now() - 3_600_000; // 1 h ago, limit 6 h
  const history = number('history', 15);
  history.lastHistoryAt = Date.now() - 60_000;
  const old = number('old', 10);
  old.linkedAt = Date.now() - 7 * 3_600_000;
  old.lastSendAt = Date.now() - 60_000;
  await manager.nightReconnect();
  assert.deepEqual(order, ['old']);
  assert.deepEqual(Object.keys(manager.lastNight.left_alone).sort(), ['busy', 'history', 'linked', 'sending']);
});

test('TtlCache.trim keeps recent entries and drops old and expired ones', () => {
  const c = new TtlCache({ ttlMs: 3_600_000, max: 100 });
  c.set('old', 1);
  c.map.get('old').exp -= 20 * 60_000; // stored 20 min ago
  c.set('new', 2);
  assert.equal(c.trim(10 * 60_000), 1);
  assert.equal(c.get('new'), 2);
  assert.equal(c.get('old'), undefined);
  assert.equal(c.trim(0), 1);
  assert.equal(c.size, 0);
});

test('Clean level: enters at the limit, flushes caches, leaves after 5 minutes below the exit limit', () => {
  const s = number('a', 0);
  s.numberCache.set('9198', 'x');
  s.sentCache.set('recent', {});
  const gate = new MemoryGate(manager);
  const rss = Math.round(process.memoryUsage().rss / 1048576);
  // Pretend the limits sit around the current memory.
  const cfg = { memCleanMb: rss - 1, memCleanExitMb: rss + 500, memCleanExitMs: 300_000, memCleanRepeatMs: 300_000 };
  return import('../src/config.js').then(({ config }) => {
    const saved = { ...config };
    Object.assign(config, cfg);
    try {
      gate.check();
      assert.equal(gate.level, 'clean');
      assert.equal(s.numberCache.size, 0, 'number cache flushed');
      assert.equal(s.sentCache.get('recent') !== undefined, true, 'recent sent message kept for re-send requests');
      assert.ok(gate.lastClean && gate.lastClean.entries_removed >= 1);
      config.memCleanMb = rss + 400; // now well below the limit, and below the exit limit
      const t = Date.now();
      gate.check(t);
      assert.equal(gate.level, 'clean', 'not before 5 minutes');
      gate.check(t + 300_001);
      assert.equal(gate.level, 'normal');
    } finally {
      Object.assign(config, saved);
    }
  });
});
