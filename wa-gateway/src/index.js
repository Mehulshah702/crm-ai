import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import express from 'express';
import { config, mediaDir } from './config.js';
import { acquireLock } from './lock.js';
import { logger } from './logger.js';
import { isValidSessionId, manager } from './manager.js';
import { MemoryGate } from './memory.js';
import { outboxStats } from './outbox.js';

acquireLock();

// Baileys sometimes rejects promises nobody awaits. Log them instead of crashing
// (a crash would drop every number at once).
process.on('unhandledRejection', (err) => logger.error({ err: err?.message || String(err), stack: err?.stack }, 'unhandled rejection'));
process.on('uncaughtException', (err) => logger.error({ err: err?.message, stack: err?.stack }, 'uncaught exception'));

const app = express();
app.disable('x-powered-by');
app.use(express.json({ limit: `${Math.ceil(config.maxMediaMb * 1.4) + 1}mb` })); // base64 ≈ 1.33x

const startedAt = new Date().toISOString();
const memoryGate = new MemoryGate(manager);

app.get('/health', (_req, res) => {
  const list = manager.list();
  const count = (st) => list.filter((s) => s.status === st).length;
  res.json({
    ok: true,
    version: '2.0.0',
    started_at: startedAt,
    uptime_s: Math.round(process.uptime()),
    rss_mb: Math.round(process.memoryUsage().rss / 1048576),
    memory: memoryGate.info(), // memory_level, level_since, heap_used_mb, external_mb, array_buffers_mb, last_clean
    restoring: manager.restoring,
    restore_pending: manager.pendingRestore.size,
    wa_version: manager.waVersion?.join('.') || 'bundled',
    sessions: list.length,
    connected: count('connected'),
    reconnecting: count('reconnecting') + count('connecting'),
    logged_out: count('logged_out'),
    outbox_pending: outboxStats.pending(),
    outbox_last_ok_at: outboxStats.lastOkAt,
    outbox_last_error: outboxStats.lastError,
    night_reconnect: config.nightReconnectHour >= 0
      ? { hour: config.nightReconnectHour, time_zone: config.nightReconnectTz, running: manager.nightRunning, last: manager.lastNight.at ? manager.lastNight : null }
      : 'off',
  });
});

// Every other route needs the shared API key.
app.use((req, res, next) => {
  const given = Buffer.from(String(req.get('X-API-Key') || ''));
  const expected = Buffer.from(config.apiKey);
  if (given.length !== expected.length || !crypto.timingSafeEqual(given, expected)) return res.status(401).json({ error: 'Unauthorized' });
  next();
});

const wrap = (fn) => (req, res) =>
  Promise.resolve(fn(req, res)).catch((err) => {
    if (!err.status || err.status >= 500) logger.error({ err: err.message, path: req.path }, 'request failed');
    res.status(err.status || 500).json({ error: err.message || 'Gateway error' });
  });

const session = (create) => (req, res, next) => {
  if (!isValidSessionId(req.params.id)) return res.status(422).json({ error: 'Invalid session id' });
  req.s = manager.get(req.params.id, create);
  if (!req.s) return res.status(404).json({ error: 'Session not found', status: 'idle' });
  next();
};

/** Like session(false), but a number not loaded yet that has a saved login is loaded from it (right after a restart). */
const sessionOrSaved = (req, res, next) => {
  if (!isValidSessionId(req.params.id)) return res.status(422).json({ error: 'Invalid session id' });
  req.s = manager.getOrLoad(req.params.id);
  if (!req.s) return res.status(404).json({ error: 'Session not found', status: 'idle' });
  next();
};

app.get('/sessions', (_req, res) => res.json({ sessions: manager.list() }));

app.get('/sessions/:id', (req, res) => {
  if (!isValidSessionId(req.params.id)) return res.status(422).json({ error: 'Invalid session id' });
  const s = manager.get(req.params.id);
  res.json(s ? s.info() : { id: req.params.id, status: 'idle', qr: null, phone: null, name: null, want_running: false });
});

/** Start / show QR. Safe to call repeatedly. */
app.post('/sessions/:id/start', session(true), wrap(async (req, res) => {
  await req.s.start({ fresh: true });
  res.json(req.s.info());
}));

/**
 * Force a fresh connection while keeping the login. Works right after a gateway restart too, before restore() has
 * reached the number: it is loaded from its saved login instead of answering "Session not found".
 */
app.post('/sessions/:id/restart', sessionOrSaved, wrap(async (req, res) => {
  req.s.wantRunning = true;
  req.s.reconnectAttempts = 0;
  req.s.replacedCount = 0;
  manager.saveDesired();
  await req.s.connect();
  res.json(req.s.info());
}));

/** Stop without logging out (number stays linked on the phone). */
app.post('/sessions/:id/stop', sessionOrSaved, wrap(async (req, res) => {
  await req.s.stop();
  res.json(req.s.info());
}));

/** Log out on WhatsApp and delete the login. */
app.post('/sessions/:id/logout', session(true), wrap(async (req, res) => {
  await req.s.logout();
  res.json(req.s.info());
}));

app.post('/sessions/:id/send', session(false), wrap(async (req, res) => res.json(await req.s.send(req.body || {}))));
app.post('/sessions/:id/read', session(false), wrap(async (req, res) => res.json(await req.s.read(req.body || {}))));
app.get('/sessions/:id/check', session(false), wrap(async (req, res) => res.json(await req.s.check(req.query.phone))));
app.get('/sessions/:id/avatar', session(false), wrap(async (req, res) => res.json({ url: await req.s.avatar(String(req.query.jid || '')) })));

/** Delete every received file of one number. SetuCRM calls this only when a number is purged (the files have no other copy). */
app.delete('/sessions/:id/media', wrap(async (req, res) => {
  if (!isValidSessionId(req.params.id)) return res.status(422).json({ error: 'Invalid session id' });
  await fs.promises.rm(path.join(mediaDir, req.params.id), { recursive: true, force: true });
  res.json({ ok: true });
}));

app.get('/media/:id/:file', (req, res) => {
  const { id, file } = req.params;
  if (!isValidSessionId(id) || !/^[A-Za-z0-9_-]+\.[A-Za-z0-9]{1,8}$/.test(file)) return res.status(422).end();
  const full = path.join(mediaDir, id, file);
  if (!fs.existsSync(full)) return res.status(404).end();
  res.sendFile(full);
});

const server = app.listen(config.port, config.host, async () => {
  logger.info(`WhatsApp gateway v2 listening on http://${config.host}:${config.port} (data: ${config.dataDir})`);
  await manager.refreshVersion();
  manager.startTimers();
  memoryGate.start();
  manager.restore();
});

server.on('error', (err) => {
  logger.error({ err: err.message }, 'HTTP server error (port in use? another gateway running?)');
  process.exit(1);
});

let stopping = false;
const shutdown = async (signal) => {
  if (stopping) return;
  stopping = true;
  logger.info({ signal }, 'shutting down (logins are kept)');
  setTimeout(() => process.exit(0), 10_000).unref();
  await manager.stopAll();
  server.close(() => process.exit(0));
};
process.on('SIGINT', () => shutdown('SIGINT'));
process.on('SIGTERM', () => shutdown('SIGTERM'));
