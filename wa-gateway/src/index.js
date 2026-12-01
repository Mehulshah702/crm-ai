import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import express from 'express';
import { config, mediaDir } from './config.js';
import { logger } from './logger.js';
import { getSession, isValidSessionId, listSessions, restoreSessions, stopAll } from './sessions.js';
import { patchState } from '../scripts/patch-baileys.mjs';
import { selfTest } from './webhook.js';

const app = express();
app.disable('x-powered-by');
app.use(express.json({ limit: `${config.maxMediaMb * 2}mb` })); // base64 is ~1.33x the file size

app.get('/health', (_req, res) => res.json({ ok: true, sessions: listSessions().length }));

// Every other route needs the shared API key.
app.use((req, res, next) => {
  const given = Buffer.from(String(req.get('X-API-Key') || ''));
  const expected = Buffer.from(config.apiKey);
  if (given.length !== expected.length || !crypto.timingSafeEqual(given, expected)) {
    return res.status(401).json({ error: 'Unauthorized' });
  }
  next();
});

const withSession = (create) => (req, res, next) => {
  if (!isValidSessionId(req.params.id)) return res.status(422).json({ error: 'Invalid session id' });
  req.session = getSession(req.params.id, create);
  if (!req.session) return res.status(404).json({ error: 'Session not found', status: 'idle' });
  next();
};

const wrap = (fn) => (req, res) => fn(req, res).catch((err) => {
  logger.error({ err: err.message, path: req.path }, 'request failed');
  res.status(err.status || 500).json({ error: err.message || 'Gateway error' });
});

app.get('/sessions', (_req, res) => res.json({ sessions: listSessions() }));

app.post('/sessions/:id/start', withSession(true), wrap(async (req, res) => {
  if (['qr_timeout', 'logged_out', 'idle'].includes(req.session.status)) {
    req.session.qrAttempts = 0;
    req.session.status = 'idle';
  }
  await req.session.start();
  res.json(req.session.info());
}));

// Link with a phone number instead of a QR (returns pairing_code)
app.post('/sessions/:id/pair', withSession(true), wrap(async (req, res) => {
  res.json(await req.session.pair((req.body || {}).phone));
}));

// Is this number on WhatsApp?
app.get('/sessions/:id/check', withSession(false), wrap(async (req, res) => {
  res.json(await req.session.checkNumber(String(req.query.phone || '')));
}));

app.get('/sessions/:id', (req, res) => {
  if (!isValidSessionId(req.params.id)) return res.status(422).json({ error: 'Invalid session id' });
  const s = getSession(req.params.id);
  res.json(s ? s.info() : { id: req.params.id, status: 'idle', qr: null, phone: null, name: null });
});

app.post('/sessions/:id/send', withSession(false), wrap(async (req, res) => {
  res.json(await req.session.send(req.body || {}));
}));

// Edit / delete-for-everyone a message this number sent (chats and groups)
app.post('/sessions/:id/edit', withSession(false), wrap(async (req, res) => {
  res.json(await req.session.editMessage(req.body || {}));
}));

app.post('/sessions/:id/delete', withSession(false), wrap(async (req, res) => {
  res.json(await req.session.deleteMessage(req.body || {}));
}));

// Profile pictures (contacts and groups)
app.get('/sessions/:id/avatar', withSession(false), wrap(async (req, res) => {
  const jid = String(req.query.jid || '');
  if (!/^[0-9-]{5,40}@(s\.whatsapp\.net|g\.us|lid)$/.test(jid)) return res.status(422).end();
  const buf = await req.session.avatar(jid);
  if (!buf) return res.status(404).end();
  res.set('Content-Type', 'image/jpeg').send(buf);
}));

// WhatsApp groups
app.get('/sessions/:id/groups', withSession(false), wrap(async (req, res) => {
  res.json({ groups: await req.session.listGroups() });
}));

app.get('/sessions/:id/groups/:jid', withSession(false), wrap(async (req, res) => {
  req.session.requireConnected();
  if (!/^[0-9-]+@g\.us$/.test(req.params.jid)) return res.status(422).json({ error: 'Invalid group' });
  res.json({ group: await req.session.groupInfo(req.params.jid) });
}));

app.get('/sessions/:id/group-media/:msgId', withSession(false), wrap(async (req, res) => {
  req.session.requireConnected();
  if (!/^[A-Za-z0-9_-]{6,80}$/.test(req.params.msgId)) return res.status(422).end();
  const buf = await req.session.groupMediaFor(req.params.msgId);
  res.set('Content-Type', 'application/octet-stream').send(buf);
}));

app.post('/sessions/:id/logout', withSession(true), wrap(async (req, res) => {
  await req.session.logout();
  res.json(req.session.info());
}));

app.get('/media/:id/:file', (req, res) => {
  const { id, file } = req.params;
  if (!isValidSessionId(id) || !/^[A-Za-z0-9_-]+\.[A-Za-z0-9]{1,8}$/.test(file)) return res.status(422).end();
  const full = path.join(mediaDir, id, file);
  if (!fs.existsSync(full)) return res.status(404).end();
  res.sendFile(full);
});

const server = app.listen(config.port, config.host, () => {
  logger.info(`WhatsApp gateway listening on http://${config.host}:${config.port}`);
  // Which platform Baileys announces to WhatsApp (scripts/patch-baileys.mjs). "web" gets 405 / no QR code.
  const patch = patchState();
  if (patch === 'already') logger.info({ platform: 'macOS' }, 'WhatsApp client');
  else logger.warn({ platform: 'web', patch }, 'WhatsApp client announces web: run "npm run postinstall" in wa-gateway and restart, or numbers may not get a QR code (405)');
  selfTest();
  restoreSessions();
});

const shutdown = async () => {
  logger.info('shutting down');
  await stopAll();
  server.close(() => process.exit(0));
  setTimeout(() => process.exit(0), 5000).unref();
};
process.on('SIGINT', shutdown);
process.on('SIGTERM', shutdown);
