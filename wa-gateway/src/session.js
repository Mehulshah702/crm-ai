import fs from 'node:fs/promises';
import path from 'node:path';
import QRCode from 'qrcode';
import makeWASocket, { Browsers, DisconnectReason, isJidBroadcast, isJidStatusBroadcast, makeCacheableSignalKeyStore } from 'baileys';
import { useSafeAuthState, wipeAuth, hasSavedLogin } from './auth-state.js';
import { TtlCache } from './cache.js';
import { config, sessionsDir } from './config.js';
import { baileysLogger, logger } from './logger.js';
import { hashFile, saveMedia, saveMediaFromFile, sentFileName, sentFileNameFromHash } from './media.js';
import { isSupportedChat, normalize, phoneOf, resolvePnJid } from './normalize.js';
import { sendEvent } from './outbox.js';
import { withTimeout } from './timeout.js';

const STATUS_MAP = { 0: 'failed', 1: 'pending', 2: 'sent', 3: 'delivered', 4: 'read', 5: 'played' };
const MAX_QR = 6; // ~2 minutes of QR codes, then stop until the user clicks "Show QR" again
const httpError = (status, message) => Object.assign(new Error(message), { status });

/**
 * One linked WhatsApp number.
 *
 * Reconnect policy (the part that keeps numbers online):
 *   401 loggedOut / 411 mismatch  -> really logged out on the phone: stop, ask for a new QR
 *   403 forbidden                 -> number banned/blocked by WhatsApp: stop
 *   440 connectionReplaced        -> another program uses this login: back off, retry 3x, then stop
 *   515 restartRequired           -> normal after scanning: reconnect at once
 *   anything else (network, 408, 428, 500, 503, unknown)
 *                                 -> reconnect forever with backoff 2s, 4s, 8s ... max 5 min
 *   A watchdog (manager.js) also restarts sockets that look stuck.
 */
export class Session {
  constructor(id, manager) {
    this.id = id;
    this.manager = manager;
    this.dir = path.join(sessionsDir, id);
    this.sock = null;
    this.auth = null;
    this.status = 'idle';
    this.qr = null;
    this.qrAttempts = 0;
    this.phone = null;
    this.name = null;
    this.connectedAt = null;
    this.statusSince = Date.now();
    this.lastActivityAt = null;
    this.handlerBusySince = null; // set while incoming events are being handled (see watchdog)
    this.stuckReconnects = 0;
    this.lastDisconnect = null;
    this.reconnectAttempts = 0;
    this.replacedCount = 0;
    this.timer = null;
    this.connecting = false;
    this.wantRunning = false;
    // Sent messages, for WhatsApp's re-send requests (they come within minutes) and to spot our own echoes. 10 Dec 2026:
    // was 24 h / 5000 per number, which kept a day of sent messages in memory for each of the ~28 numbers.
    this.sentCache = new TtlCache({ ttlMs: 2 * 3_600_000, max: 1000 });
    this.sentFiles = new TtlCache({ ttlMs: 3_600_000, max: 2000 }); // message id -> file we kept for it (see send)
    this.retryCache = new TtlCache({ ttlMs: 3_600_000, max: 10000 });
    this.numberCache = new TtlCache({ ttlMs: 24 * 3_600_000, max: 20000 });
    // Baileys' own caches, made per connection (connect) so the memory gate can flush them (flushCaches) and a fresh
    // connection lets the old ones go. The signal key cache is write-through (the key is on disk first), so flushing
    // it only means a few extra disk reads. The device-list cache is re-fetched from WhatsApp when missing.
    this.signalCache = null;
    this.devicesCache = null;
    // For the one-by-one refresh (manager.nightReconnect): busiest first, never mid-send, never right after linking.
    this.handledSinceRefresh = 0;
    this.lastSendAt = null;
    this.linkedAt = null; // QR scanned in this run of the gateway
    this.lastHistoryAt = null; // last chat-history batch received (WhatsApp sends history in batches after linking)
  }

  get log() {
    return logger.child({ session: this.id });
  }

  info() {
    return {
      id: this.id,
      status: this.status,
      qr: this.status === 'qr' ? this.qr : null,
      phone: this.phone,
      name: this.name,
      connected_at: this.connectedAt,
      status_since: new Date(this.statusSince).toISOString(),
      last_activity_at: this.lastActivityAt ? new Date(this.lastActivityAt).toISOString() : null,
      handler_busy_since: this.handlerBusySince ? new Date(this.handlerBusySince).toISOString() : null,
      stuck_reconnects: this.stuckReconnects,
      last_disconnect: this.lastDisconnect,
      reconnect_attempts: this.reconnectAttempts,
      want_running: this.wantRunning,
      has_login: hasSavedLogin(this.dir),
    };
  }

  setStatus(status, extra = {}) {
    const changed = status !== this.status;
    this.status = status;
    if (changed) this.statusSince = Date.now();
    if (changed || extra.force) {
      sendEvent(this.id, 'connection', {
        status,
        at: new Date().toISOString(), // when it changed here (the outbox may deliver this event late)
        // When the connection last dropped: messages a customer sent between then and this reconnect come in
        // as catch-up, and only those are treated as live by the CRM (MessageIngestor::catchupIsLive).
        last_disconnected_at: this.lastDisconnect?.at ?? null,
        phone: this.phone,
        name: this.name,
        connected_at: this.status === 'connected' ? this.connectedAt : null, // since when (the report may come later)
        code: this.lastDisconnect?.code ?? null,
        reason: this.lastDisconnect?.reason ?? null,
        hint: extra.hint || null,
        // true = the periodic status report (manager.reportAll), not a change: SetuCRM updates nothing unless the
        // status it has differs.
        report: extra.report === true,
      });
    }
  }

  /** Re-send the current status to SetuCRM (periodic status report, see manager.reportAll). */
  report() {
    this.setStatus(this.status, { force: true, report: true });
  }

  // ------------------------------------------------------------------ lifecycle

  async start({ fresh = false } = {}) {
    this.wantRunning = true;
    this.manager.saveDesired();
    if (fresh) {
      this.qrAttempts = 0;
      this.replacedCount = 0;
    }
    if (this.sock && ['connecting', 'connected', 'qr'].includes(this.status)) return;
    clearTimeout(this.timer);
    this.timer = null;
    await this.connect();
  }

  async connect() {
    if (this.connecting) return;
    this.connecting = true;
    clearTimeout(this.timer);
    this.timer = null;
    try {
      await this.closeSocket();
      this.setStatus(this.status === 'reconnecting' ? 'reconnecting' : 'connecting');
      this.auth = await useSafeAuthState(this.dir);
      const { state, saveCreds } = this.auth;

      // Fresh per connection: what the old connection cached is let go with it.
      this.signalCache = new TtlCache({ ttlMs: 5 * 60_000, max: 20000 }); // Baileys' default: 5 min, no size limit
      this.devicesCache = new TtlCache({ ttlMs: 5 * 60_000, max: 5000 }); // Baileys' default: 5 min, no size limit
      const sock = makeWASocket({
        version: this.manager.waVersion,
        auth: { creds: state.creds, keys: makeCacheableSignalKeyStore(state.keys, baileysLogger, this.signalCache) },
        userDevicesCache: this.devicesCache,
        logger: baileysLogger,
        browser: Browsers.macOS(config.browserName),
        markOnlineOnConnect: false, // phone keeps getting notifications
        syncFullHistory: false,
        connectTimeoutMs: 60_000,
        keepAliveIntervalMs: 25_000,
        defaultQueryTimeoutMs: 60_000,
        generateHighQualityLinkPreview: false,
        msgRetryCounterCache: this.retryCache,
        // Status (status@broadcast) IS ignored: it is acked and dropped before Baileys decrypts it, so contacts' Status
        // posts no longer fill memory with decrypted messages and their encryption keys (10 Dec 2026; one of the causes
        // of the 900 MB restarts). This is safe ONLY with patches/baileys+7.2.1.patch: Baileys answers an ignored
        // jid with an error ack (NACK), which made WhatsApp drop every number every 50 min (3 Dec); the patch turns
        // that answer into a plain "received" ack for status@broadcast. `npm run check` fails if the patch is missing.
        // Broadcast lists stay un-ignored; normalize() drops them (isSupportedChat).
        shouldIgnoreJid: (jid) => isJidStatusBroadcast(jid) || (!isSupportedChat(jid) && !isJidBroadcast(jid)),
        getMessage: async (key) => this.sentCache.get(key.id),
      });
      this.sock = sock;
      this.lastActivityAt = Date.now();

      // <status> stanzas (contacts' Status updates, 7 Dec 2026) are answered by Baileys itself since 7.x (handleStatus):
      // ignored status@broadcast gets an ack, and patches/baileys+7.2.1.patch makes sure it is never an error ack.

      this.handlerBusySince = null;
      sock.ev.process(async (events) => {
        if (this.sock !== sock) return; // events from an old socket
        this.lastActivityAt = Date.now();
        // Baileys hands over the next events only after this returns: while it runs, nothing else of this
        // number comes in. The watchdog reconnects the session if it stays busy too long.
        this.handlerBusySince = Date.now();
        try {
          if (events['creds.update']) await saveCreds();
          if (events['connection.update']) await this.onConnection(sock, events['connection.update']);
          if (events['messages.upsert']) await this.onUpsert(events['messages.upsert']);
          if (events['messaging-history.set']) await this.onHistory(events['messaging-history.set']);
          if (events['messages.update']) this.onUpdates(events['messages.update']);
          if (events['message-receipt.update']) this.onReceipts(events['message-receipt.update']);
        } catch (err) {
          this.log.error({ err: err.message, stack: err.stack }, 'event handler failed');
        } finally {
          if (this.sock === sock) this.handlerBusySince = null;
        }
      });
    } catch (err) {
      this.log.error({ err: err.message }, 'connect failed');
      this.scheduleReconnect('connect_error');
    } finally {
      this.connecting = false;
    }
  }

  async onConnection(sock, { connection, lastDisconnect, qr }) {
    if (qr) {
      if (hasSavedLogin(this.dir) && this.status !== 'qr') {
        // WhatsApp asked for a QR although we had a login: the login was removed on the phone.
        this.log.warn('saved login rejected, QR required');
      }
      this.qrAttempts++;
      if (this.qrAttempts > MAX_QR) {
        this.wantRunning = false;
        this.manager.saveDesired();
        this.qr = null;
        this.setStatus('qr_timeout', { hint: 'QR not scanned in time. Click "Show QR" again.' });
        await this.closeSocket();
        return;
      }
      this.qr = await QRCode.toDataURL(qr, { margin: 1, width: 300 });
      this.setStatus('qr');
      return;
    }

    if (connection === 'open') {
      if (this.qrAttempts > 0) this.linkedAt = Date.now(); // a QR was shown on the way here: newly linked
      this.qr = null;
      this.qrAttempts = 0;
      this.reconnectAttempts = 0;
      this.replacedCount = 0;
      this.connectedAt = new Date().toISOString();
      const me = sock.user || {};
      this.phone = phoneOf(me.id) || this.phone;
      this.name = me.name || me.verifiedName || this.name;
      this.log.info({ phone: this.phone }, 'connected');
      this.setStatus('connected', { force: true });
      return;
    }

    if (connection !== 'close') return;
    if (this.sock !== sock) return;
    this.sock = null;
    const code = lastDisconnect?.error?.output?.statusCode ?? null;
    const reason = lastDisconnect?.error?.message || null;
    this.lastDisconnect = { code, reason, at: new Date().toISOString() };
    this.log.warn({ code, reason }, 'connection closed');
    if (!this.wantRunning) return this.setStatus(this.status === 'qr_timeout' ? 'qr_timeout' : 'stopped');

    switch (code) {
      case DisconnectReason.loggedOut: // 401
      case DisconnectReason.multideviceMismatch: // 411
        await this.auth?.flush().catch(() => {});
        await wipeAuth(this.dir);
        this.wantRunning = false;
        this.manager.saveDesired();
        this.phone = this.phone || null;
        return this.setStatus('logged_out', {
          hint: 'This number was logged out on the phone (Linked devices removed, or phone offline 14+ days). Scan a new QR.',
        });

      case DisconnectReason.forbidden: // 403
        this.wantRunning = false;
        this.manager.saveDesired();
        return this.setStatus('banned', { hint: 'WhatsApp blocked this number from linked devices. Check the phone.' });

      case DisconnectReason.connectionReplaced: // 440
        this.replacedCount++;
        if (this.replacedCount > 3) {
          this.wantRunning = false;
          this.manager.saveDesired();
          return this.setStatus('replaced', {
            hint: 'Another program is using this login (second gateway, copied session folder). Stop it, then click Reconnect.',
          });
        }
        this.setStatus('reconnecting', { hint: 'Login was used elsewhere, retrying.' });
        return this.scheduleReconnect('replaced', 60_000 * this.replacedCount);

      case DisconnectReason.restartRequired: // 515
        return this.scheduleReconnect('restart', 500);

      default:
        if (!hasSavedLogin(this.dir) && this.status === 'qr') {
          // QR codes ran out without a scan
          this.wantRunning = false;
          this.manager.saveDesired();
          return this.setStatus('qr_timeout', { hint: 'QR not scanned in time. Click "Show QR" again.' });
        }
        this.setStatus('reconnecting');
        return this.scheduleReconnect(String(code));
    }
  }

  scheduleReconnect(why, ms) {
    clearTimeout(this.timer);
    if (!this.wantRunning) return;
    const n = this.reconnectAttempts++;
    const delay = ms ?? Math.min(300_000, 2000 * 2 ** Math.min(n, 8)) + Math.floor(Math.random() * 1000);
    this.log.info({ why, inMs: delay, attempt: n + 1 }, 'reconnect scheduled');
    this.timer = setTimeout(() => {
      this.timer = null;
      this.connect().catch((err) => this.log.error({ err: err.message }, 'reconnect failed'));
    }, delay);
  }

  /**
   * Planned reconnect (the nightly memory clean-up, manager.nightReconnect): a fresh socket with the same login, so
   * everything the old connection held in memory is let go. No QR. Resolves true once connected again, false if not
   * back within maxWaitMs (the normal reconnect logic and watchdog then carry on as after any drop).
   */
  async refresh(maxWaitMs = config.refreshBackTimeoutMs) {
    if (!this.wantRunning || this.status !== 'connected' || this.connecting) return false;
    this.handledSinceRefresh = 0;
    // Tell the CRM when it went down: a customer message that arrives during these seconds comes back as catch-up,
    // and the CRM treats it as live only if it falls between last_disconnected_at and the reconnect.
    this.lastDisconnect = { code: null, reason: 'planned night reconnect (memory clean-up)', at: new Date().toISOString() };
    this.log.info('night reconnect');
    this.setStatus('reconnecting', { hint: 'Planned night reconnect, back in a few seconds.' });
    await this.connect();
    const until = Date.now() + maxWaitMs;
    // "Fully back" = connected AND the catch-up of what arrived during those seconds has been handled (no incoming-event
    // handler busy), so the next number is only touched once this one is quiet again.
    const back = () => this.status === 'connected' && !this.handlerBusySince;
    while (!back() && Date.now() < until && !this.manager.shuttingDown) {
      await new Promise((r) => setTimeout(r, 1000));
    }
    return back();
  }

  /**
   * Why this number must not be refreshed right now, or null when it may be (manager.nightReconnect).
   * Never in the middle of a send, never while incoming events (catch-up, history) are being handled, and never soon
   * after it was linked or received chat history: a refresh then cuts the history import short.
   */
  refreshBlocker(now = Date.now()) {
    if (!this.wantRunning || this.status !== 'connected' || this.connecting) return 'not connected';
    if (this.handlerBusySince) return 'incoming messages being handled';
    if (this.lastSendAt && now - this.lastSendAt < config.refreshQuietMs) return 'sending';
    const linked = Math.max(this.linkedAt || 0, this.lastHistoryAt || 0);
    if (linked && now - linked < config.refreshSkipLinkedMs) return 'recently linked (history import)';
    return null;
  }

  /**
   * Memory gate, Clean level (src/memory.js): let go of what this number keeps in memory that it can do without.
   * Nothing a live message needs right now: sent messages of the last 10 minutes stay (WhatsApp's re-send requests
   * come within minutes), and the signal keys are on disk (the cache is write-through). Returns entries removed.
   */
  flushCaches() {
    const keep = 10 * 60_000;
    return (
      this.sentCache.trim(keep) +
      this.sentFiles.trim(keep) +
      this.retryCache.trim(keep) +
      this.numberCache.trim(0) +
      (this.signalCache?.trim(0) || 0) +
      (this.devicesCache?.trim(0) || 0)
    );
  }

  /** Called every minute by the manager. Repairs sessions that look stuck. */
  async watchdog() {
    if (!this.wantRunning || this.connecting) return;
    const age = Date.now() - this.statusSince;
    if (!this.sock && !this.timer) {
      this.log.warn('watchdog: session should run but has no socket, starting');
      return this.connect();
    }
    if (this.status === 'connected' && this.handlerBusySince && Date.now() - this.handlerBusySince > config.stuckHandlerMs) {
      // "Connected" but frozen: one incoming-event handler never finished, so WhatsApp's later events for this
      // number are all queued behind it. A fresh socket starts a new queue, and WhatsApp re-sends the messages
      // it could not deliver as offline messages on reconnect.
      this.stuckReconnects++;
      this.log.error({ busyForS: Math.round((Date.now() - this.handlerBusySince) / 1000) }, 'watchdog: incoming events stuck while "connected", reconnecting');
      this.handlerBusySince = null;
      this.setStatus('reconnecting', { hint: 'Incoming messages were stuck; reconnecting.' });
      return this.connect();
    }
    if (this.status === 'connected') {
      let open = true;
      try {
        open = this.sock?.ws?.isOpen !== false;
      } catch {
        /* ignore */
      }
      if (!open) {
        this.log.warn('watchdog: socket not open while "connected", reconnecting');
        this.setStatus('reconnecting');
        return this.connect();
      }
    }
    if (this.status === 'connecting' && age > 120_000) {
      this.log.warn('watchdog: stuck connecting for 2 min, reconnecting');
      return this.connect();
    }
  }

  async closeSocket() {
    const sock = this.sock;
    this.sock = null;
    if (!sock) return;
    try {
      sock.ev.removeAllListeners();
    } catch {
      /* ignore */
    }
    try {
      sock.end(undefined);
    } catch {
      /* ignore */
    }
    await this.auth?.flush().catch(() => {});
  }

  /** Stop without logging out (keeps the login; used on shutdown/restart). */
  async stop({ keepDesired = false } = {}) {
    clearTimeout(this.timer);
    this.timer = null;
    if (!keepDesired) {
      this.wantRunning = false;
      this.manager.saveDesired();
    }
    const wanted = this.wantRunning;
    this.wantRunning = false; // so the close event does not reconnect
    await this.closeSocket();
    this.wantRunning = wanted;
    if (!keepDesired) this.setStatus('stopped');
  }

  /** Log out on WhatsApp and delete the saved login. */
  async logout() {
    clearTimeout(this.timer);
    this.wantRunning = false;
    this.manager.saveDesired();
    try {
      if (this.sock && this.status === 'connected') await withTimeout(this.sock.logout(), 15_000, 'logout');
    } catch (err) {
      this.log.warn({ err: err.message }, 'logout call failed, wiping login anyway');
    }
    await this.closeSocket();
    await wipeAuth(this.dir);
    this.qr = null;
    this.setStatus('logged_out', { force: true });
  }

  // ------------------------------------------------------------------ events

  async onUpsert({ messages, type }) {
    if (type !== 'notify' && type !== 'append') return;
    const out = [];
    for (const m of messages) {
      const n = await normalize(this, m, { download: true });
      if (n) out.push(n);
    }
    // "notify" = a new message (live). "append" = catch-up WhatsApp delivers after a (re)connect: messages missed while
    // offline and older ones. The CRM puts catch-up through the bulk lane and keeps only recent customer messages
    // from the offline gap live.
    this.handledSinceRefresh += out.length;
    if (out.length) sendEvent(this.id, 'messages', { history: false, catchup: type !== 'notify', messages: out });
  }

  async onHistory({ messages = [], contacts = [] }) {
    this.lastHistoryAt = Date.now();
    const since = Math.floor(Date.now() / 1000) - config.historyDays * 86400;
    const people = [];
    for (const c of contacts) {
      if (!c?.id || !isSupportedChat(c.id)) continue;
      const pn = await resolvePnJid(this.sock, c.id, c.phoneNumber);
      const name = c.name || c.notify || c.verifiedName;
      if (pn && name) people.push({ jid: pn, phone: phoneOf(pn), name });
    }
    for (let i = 0; i < people.length; i += 500) sendEvent(this.id, 'contacts', { contacts: people.slice(i, i + 500) });

    let batch = [];
    for (const m of messages) {
      const ts = Number(m.messageTimestamp?.toNumber?.() ?? m.messageTimestamp ?? 0);
      if (ts && ts < since) continue;
      const n = await normalize(this, m, { download: false });
      if (n) batch.push(n);
      if (batch.length >= 200) {
        sendEvent(this.id, 'messages', { history: true, catchup: true, messages: batch });
        batch = [];
      }
    }
    if (batch.length) sendEvent(this.id, 'messages', { history: true, catchup: true, messages: batch });
  }

  onUpdates(updates) {
    const out = [];
    for (const { key, update } of updates) {
      if (!key?.id || update?.status == null || !isSupportedChat(key.remoteJid)) continue;
      const status = STATUS_MAP[update.status];
      if (status) out.push({ id: key.id, status });
    }
    if (out.length) sendEvent(this.id, 'message_status', { updates: out });
  }

  onReceipts(receipts) {
    const out = [];
    for (const { key, receipt } of receipts) {
      if (!key?.id || !isSupportedChat(key.remoteJid)) continue;
      if (receipt?.playedTimestamp) out.push({ id: key.id, status: 'played' });
      else if (receipt?.readTimestamp) out.push({ id: key.id, status: 'read' });
      else if (receipt?.receiptTimestamp) out.push({ id: key.id, status: 'delivered' });
    }
    if (out.length) sendEvent(this.id, 'message_status', { updates: out });
  }

  // ------------------------------------------------------------------ actions

  requireConnected() {
    if (this.status !== 'connected' || !this.sock) throw httpError(409, `WhatsApp number is not connected (status: ${this.status})`);
  }

  async toJid(to) {
    if (!to) throw httpError(422, '"to" is required');
    if (String(to).includes('@')) return to;
    const digits = String(to).replace(/\D/g, '');
    if (digits.length < 8) throw httpError(422, 'Invalid phone number');
    const cached = this.numberCache.get(digits);
    if (cached) return cached;
    const [res] = await withTimeout(this.sock.onWhatsApp(digits), 20_000, 'number check');
    if (!res?.exists) throw httpError(422, `${digits} is not on WhatsApp`);
    this.numberCache.set(digits, res.jid);
    return res.jid;
  }

  async send(req) {
    this.lastSendAt = Date.now();
    this.handledSinceRefresh++;
    try {
      return await this.sendNow(req);
    } finally {
      this.lastSendAt = Date.now(); // quiet time counts from the end of the send
    }
  }

  async sendNow({ to, text, caption, media }) {
    this.requireConnected();
    const jid = await this.toJid(to);
    let content;
    let buf = null;
    let file = null; // media.path: { full, size }, read from disk in pieces
    let mimetype = null;
    if (media) {
      if (media.path) file = await this.sendableFile(media.path);
      else if (media.base64) buf = Buffer.from(media.base64, 'base64');
      else if (media.url) {
        const r = await fetch(media.url, { signal: AbortSignal.timeout(60_000) });
        if (!r.ok) throw httpError(422, `Could not fetch media (${r.status})`);
        buf = Buffer.from(await r.arrayBuffer());
      } else throw httpError(422, 'media.base64 or media.url is required');
      if ((file ? file.size : buf.length) > config.maxMediaMb * 1024 * 1024) throw httpError(413, `File is larger than ${config.maxMediaMb} MB`);
      mimetype = media.mimetype || 'application/octet-stream';
      const cap = caption || text || undefined;
      // From disk, Baileys reads the file as a stream while it encrypts it to a temp file: no whole copy in memory.
      const src = file ? { url: file.full } : buf;
      if (mimetype.startsWith('image/') && !mimetype.includes('svg')) content = { image: src, mimetype, caption: cap };
      else if (mimetype.startsWith('video/')) content = { video: src, mimetype, caption: cap };
      else if (mimetype.startsWith('audio/')) content = { audio: src, mimetype, ptt: !!media.voice };
      else content = { document: src, mimetype, fileName: media.filename || 'file', caption: cap };
    } else {
      if (!text || !String(text).trim()) throw httpError(422, '"text" is required');
      content = { text: String(text) };
    }
    const sent = await withTimeout(this.sock.sendMessage(jid, content), 90_000, 'send');
    if (sent?.message) this.sentCache.set(sent.key.id, sent.message);
    const out = { id: sent?.key?.id, jid, phone: phoneOf(jid), status: 'sent', timestamp: Math.floor(Date.now() / 1000) };

    // media.store === true: SetuCRM keeps no copy of this file, so this folder holds the only one. It is named after its
    // content, so the same file sent again (a catalogue to many customers) is still one file. Without the flag nothing
    // is kept here (an attachment the CRM owns and re-sends, or an older SetuCRM that keeps its own copy).
    // The message has already gone out: a failure here must not turn it into an error, the chat just lacks the file.
    if ((buf || file) && media.store === true && sent?.key?.id) {
      try {
        const size = file ? file.size : buf.length;
        const name = file ? sentFileNameFromHash(await hashFile(file.full), mimetype, media.filename) : sentFileName(buf, mimetype, media.filename);
        if (file) await saveMediaFromFile(this.id, name, file.full, size, { onlyIfNew: true });
        else await saveMedia(this.id, name, buf, { onlyIfNew: true });
        this.sentFiles.set(sent.key.id, { file: name, size });
        out.media = { file: name, path: `/media/${this.id}/${name}`, mime: mimetype, name: media.filename || null, size };
      } catch (err) {
        this.log.error({ err: err.message, id: sent.key.id }, 'could not keep the file we sent (disk full?)');
      }
    }
    return out;
  }

  /**
   * media.path: a file on this server that SetuCRM asks us to send (send from disk). Only inside MEDIA_PATH_ROOTS,
   * after resolving links, so a path can never reach other files. Every refusal starts with "media.path:": SetuCRM
   * then sends the same message the old way (base64), so nothing is lost and nothing is sent twice.
   */
  async sendableFile(given) {
    if (typeof given !== 'string' || !path.isAbsolute(given)) throw httpError(422, 'media.path: must be an absolute path');
    let full;
    try {
      full = await fs.realpath(given);
    } catch {
      throw httpError(422, 'media.path: file not found on the gateway server');
    }
    const inside = config.mediaPathRoots.some((root) => full === root || full.startsWith(root + path.sep));
    if (!inside) throw httpError(422, 'media.path: outside the folders the gateway may read (MEDIA_PATH_ROOTS)');
    const st = await fs.stat(full).catch(() => null);
    if (!st?.isFile()) throw httpError(422, 'media.path: not a file');
    return { full, size: st.size };
  }

  async read({ jid, ids }) {
    this.requireConnected();
    if (!jid || !Array.isArray(ids) || !ids.length) return { ok: true };
    await this.sock.readMessages(ids.slice(0, 100).map((id) => ({ remoteJid: jid, id, fromMe: false })));
    return { ok: true };
  }

  async check(phone) {
    this.requireConnected();
    try {
      const jid = await this.toJid(phone);
      return { exists: true, jid };
    } catch (err) {
      if (err.status === 422) return { exists: false, jid: null };
      throw err;
    }
  }

  async avatar(jid) {
    this.requireConnected();
    try {
      return await withTimeout(this.sock.profilePictureUrl(jid, 'image'), 15_000, 'avatar');
    } catch {
      return null;
    }
  }
}
