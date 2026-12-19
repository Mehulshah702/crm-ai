import fs from 'node:fs/promises';
import path from 'node:path';
import QRCode from 'qrcode';
import makeWASocket, {
  Browsers,
  DisconnectReason,
  extractUrlFromText,
  getUrlInfo,
  isJidGroup,
  makeCacheableSignalKeyStore,
} from 'baileys';
import { useSafeAuthState, wipeAuth, hasSavedLogin } from './auth-state.js';
import { TtlCache } from './cache.js';
import { changeFromMessage, changesFromUpdates } from './changes.js';
import { config, sessionsDir } from './config.js';
import { avatarImage, groupInfo as fetchGroupInfo, groupMediaStream, groupMessage, ignoreJid, listGroups as fetchGroups } from './groups.js';
import { normalizeLinks } from './links.js';
import { baileysLogger, logger } from './logger.js';
import { hashFile, saveMedia, saveMediaFromFile, sentFileName, sentFileNameFromHash } from './media.js';
import { isSupportedChat, normalize, phoneOf, resolvePnJid } from './normalize.js';
import { sendEvent } from './outbox.js';
import { withTimeout } from './timeout.js';

const STATUS_MAP = { 0: 'failed', 1: 'pending', 2: 'sent', 3: 'delivered', 4: 'read', 5: 'played' };
const MAX_QR = 6; // ~2 minutes of QR codes, then stop until the user clicks "Show QR" again
// Link preview cards on outgoing text: how long the page fetch may take, and the hard cap for the whole preview
// (page + thumbnail). Past the cap, or on any error, the message goes out as plain text.
const PREVIEW_FETCH_MS = 7000;
const PREVIEW_TOTAL_MS = 8000;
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
    this.pairing = null; // { phone, code, at } while linking with a phone number instead of a QR (pair)
    // Groups (src/groups.js). Recent group photos / files, downloaded only if SetuCRM asks (a shared group, right away).
    this.groupMedia = new TtlCache({ ttlMs: 30 * 60_000, max: config.groupMediaKeep });
    this.groupMetaAt = new Map(); // group jid -> when SetuCRM was last sent the group's name and members
    this.groupMetaTimers = new Map(); // group jid -> pending update (many changes at once make one)
  }

  get log() {
    return logger.child({ session: this.id });
  }

  info() {
    return {
      id: this.id,
      status: this.status,
      qr: this.status === 'qr' ? this.qr : null,
      pairing_code: this.status === 'qr' && this.pairing ? this.pairing.code : null,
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
        // Groups are let through (GROUPS_ENABLED, on by default) so they reach src/groups.js; with GROUPS_ENABLED=0 they
        // are ignored here exactly as before (ignoreJid is the same test, with groups as the one switch).
        shouldIgnoreJid: (jid) => ignoreJid(jid, config.groupsEnabled),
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
          if (events['groups.update'] || events['group-participants.update']) this.onGroupChanges(events);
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
      this.pairing = null;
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
      this.groupMedia.trim(keep) +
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
    for (const t of this.groupMetaTimers.values()) clearTimeout(t); // pending group updates belong to the old connection
    this.groupMetaTimers.clear();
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
    this.pairing = null;
    this.groupMedia.flushAll();
    this.groupMetaAt.clear();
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
    // Group messages and edits / deletes: after the chat messages above are already on their way, in their own try, so
    // nothing in here can hold up or lose a one-to-one message.
    try {
      await this.onGroupsAndChanges(messages, type);
    } catch (err) {
      this.log.warn({ err: err.message }, 'group / edit handling failed (chat messages are not affected)');
    }
  }

  /**
   * Group messages ('group_messages' event) and messages edited or deleted for everyone ('message_changes' event).
   * SetuCRM ignores group messages of groups nobody shared, so a private group costs it almost nothing.
   */
  async onGroupsAndChanges(messages, type) {
    const cutoff = Math.floor(Date.now() / 1000) - config.historyDays * 86400;
    const groupItems = [];
    const changes = [];
    for (const m of messages) {
      try {
        const c = changeFromMessage(m);
        if (c) {
          changes.push(c);
          continue;
        }
        if (!config.groupsEnabled || !isJidGroup(m.key?.remoteJid)) continue;
        if (m.key.fromMe && this.sentCache.get(m.key.id)) continue; // the echo of a message the CRM just sent: it has it
        const ts = Number(m.messageTimestamp?.toNumber?.() ?? m.messageTimestamp ?? 0);
        if (type === 'append' && ts && ts < cutoff) continue; // old catch-up
        const item = await groupMessage(this, m);
        if (item) groupItems.push(item);
      } catch (err) {
        this.log.warn({ id: m.key?.id, err: err.message }, 'one group / edit message skipped');
      }
    }
    // The group's name and members go first, so the CRM knows the group before its messages arrive. Asking WhatsApp for
    // many groups one after the other (the first catch-up after the gateway starts) must not hold this number's incoming
    // messages for long (the watchdog reconnects a number that stays busy): after 30 s the rest are left for the next
    // message of that group, and their messages still go through.
    const metaUntil = Date.now() + 30_000;
    for (const jid of new Set(groupItems.map((i) => i.group_jid))) {
      if (Date.now() > metaUntil) break;
      await this.pushGroupMeta(jid);
    }
    for (let i = 0; i < groupItems.length; i += 50) sendEvent(this.id, 'group_messages', { messages: groupItems.slice(i, i + 50) });
    if (changes.length) sendEvent(this.id, 'message_changes', { changes });
    this.handledSinceRefresh += groupItems.length;
  }

  /** Tell SetuCRM a group's name and members: at most every GROUP_META_HOURS, unless force (something changed). */
  async pushGroupMeta(jid, force = false) {
    if (!config.groupsEnabled || !this.sock) return;
    const last = this.groupMetaAt.get(jid) || 0;
    if (!force && Date.now() - last < config.groupMetaMs) return;
    this.groupMetaAt.set(jid, Date.now());
    if (this.groupMetaAt.size > 5000) this.groupMetaAt.delete(this.groupMetaAt.keys().next().value);
    try {
      sendEvent(this.id, 'group_meta', { group: await fetchGroupInfo(this, jid) });
    } catch (err) {
      // Try again in about 10 minutes (for instance this number just left the group).
      this.groupMetaAt.set(jid, Date.now() - config.groupMetaMs + 10 * 60_000);
      this.log.warn({ jid, err: err.message }, 'group metadata failed');
    }
  }

  /** A group was renamed or its members changed: one update a few seconds later, however many changes arrive. */
  onGroupChanges(events) {
    if (!config.groupsEnabled) return;
    const jids = new Set();
    for (const g of events['groups.update'] || []) if (g?.id) jids.add(g.id);
    if (events['group-participants.update']?.id) jids.add(events['group-participants.update'].id);
    for (const jid of jids) {
      if (!isJidGroup(jid) || this.groupMetaTimers.has(jid)) continue;
      const timer = setTimeout(() => {
        this.groupMetaTimers.delete(jid);
        if (this.sock && this.status === 'connected') this.pushGroupMeta(jid, true).catch(() => {});
      }, 5_000);
      timer.unref?.();
      this.groupMetaTimers.set(jid, timer);
    }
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
    this.onUpdateExtras(updates);
  }

  /** Ticks on group messages we sent ('group_statuses'), and edits / deletes reported as an update ('message_changes'). */
  onUpdateExtras(updates) {
    try {
      const groupStatuses = [];
      if (config.groupsEnabled) {
        for (const { key, update } of updates) {
          if (key?.fromMe && isJidGroup(key.remoteJid) && update?.status != null) groupStatuses.push({ id: key.id, status: STATUS_MAP[update.status] || 'sent' });
        }
      }
      const changes = changesFromUpdates(updates);
      if (groupStatuses.length) sendEvent(this.id, 'group_statuses', { statuses: groupStatuses });
      if (changes.length) sendEvent(this.id, 'message_changes', { changes });
    } catch (err) {
      this.log.warn({ err: err.message }, 'group status / edit update skipped');
    }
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

  async sendNow({ to, group_jid: groupJid, text, caption, media, quoted }) {
    this.requireConnected();
    let jid;
    if (groupJid) {
      if (!isJidGroup(groupJid)) throw httpError(422, 'Invalid group.');
      jid = groupJid; // WhatsApp refuses the send if this number is not a member
    } else {
      jid = await this.toJid(to);
    }
    let content;
    let sentText = null; // a text-only message: the text as it went out (a bare address gets https://), see below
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
      // Bare web addresses get https:// (WhatsApp previews https links only), then the preview card is built for the first
      // link, like the phone app shows it. A message with several links, or none, is sent as written.
      const norm = normalizeLinks(String(text));
      if (norm.changed) this.log.info({ before: String(text).slice(0, 300), after: norm.text.slice(0, 300) }, 'link normalised to https');
      sentText = norm.text;
      content = { text: sentText };
      // null = send plain text and do not let Baileys try the page again; omitted when there is no link at all
      if (extractUrlFromText(sentText)) content.linkPreview = await this.linkPreview(sentText);
    }
    // A reply to an earlier message (swipe-reply): WhatsApp shows the quoted bubble.
    const options = this.quotedOptions(jid, groupJid, quoted);
    const sent = await withTimeout(options ? this.sock.sendMessage(jid, content, options) : this.sock.sendMessage(jid, content), 90_000, 'send');
    if (sent?.message) this.sentCache.set(sent.key.id, sent.message);
    const out = { id: sent?.key?.id, jid, phone: groupJid ? null : phoneOf(jid), status: 'sent', timestamp: Math.floor(Date.now() / 1000) };
    if (sentText !== null) out.text = sentText; // SetuCRM stores what the customer actually received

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

  /**
   * quoted = { id, from_me, participant (the group sender's jid), type, text }: the message this one answers.
   * Returns the Baileys options for it, or undefined when it is not a usable reply (the message is then sent plainly).
   */
  quotedOptions(jid, groupJid, quoted) {
    if (!quoted || !/^[A-Za-z0-9_-]{6,100}$/.test(String(quoted.id || ''))) return undefined;
    const qText = String(quoted.text || '').slice(0, 1000);
    return {
      quoted: {
        key: {
          remoteJid: jid,
          fromMe: !!quoted.from_me,
          id: String(quoted.id),
          participant: groupJid ? (quoted.from_me ? this.sock.user?.id || undefined : quoted.participant || undefined) : undefined,
        },
        message: { conversation: qText || (quoted.type ? `[${quoted.type}]` : '') },
      },
    };
  }

  /**
   * The preview card for the first https:// link in a text (title, description, thumbnail), or null.
   * Never throws: a slow site or any error simply means a plain-text message.
   * High-quality thumbnail first (uploaded to WhatsApp, as the phone app does); if that fails, a small inline one.
   */
  async linkPreview(text) {
    const url = extractUrlFromText(text);
    if (!url) return null;
    const deadline = Date.now() + PREVIEW_TOTAL_MS;
    const capped = (promise) => {
      const left = deadline - Date.now();
      if (left <= 0) return Promise.resolve(null);
      let timer;
      return Promise.race([
        promise,
        new Promise((resolve) => {
          timer = setTimeout(() => resolve(null), left);
        }),
      ]).finally(() => clearTimeout(timer));
    };
    const opts = (uploadImage) => ({ thumbnailWidth: 192, fetchOpts: { timeout: PREVIEW_FETCH_MS }, logger: baileysLogger, uploadImage });
    for (const upload of [this.sock?.waUploadToServer, undefined]) {
      try {
        const info = await capped(getUrlInfo(url, opts(upload)));
        if (info?.title) return info;
        if (Date.now() >= deadline) break;
        if (info === undefined) break; // the page has no title: nothing to preview, no point retrying
      } catch (err) {
        this.log.warn({ url, err: err.message, highQuality: !!upload }, 'link preview failed');
      }
    }
    this.log.info({ url }, 'link preview skipped, sending plain text');
    return null;
  }

  /** A message key for one of our own messages, in a chat or a group. */
  ownKey(jid, id) {
    this.requireConnected();
    if (!/^[A-Za-z0-9_-]{6,80}$/.test(String(id || ''))) throw httpError(422, 'Invalid message id.');
    if (!/^[0-9-]{5,40}@(s\.whatsapp\.net|g\.us|lid)$/.test(String(jid || ''))) throw httpError(422, 'Invalid chat.');
    return { remoteJid: jid, fromMe: true, id };
  }

  /** Change the text of a message we sent (WhatsApp allows this for about 15 minutes). */
  async editMessage({ jid, id, text }) {
    const key = this.ownKey(jid, id);
    if (!text || !String(text).trim()) throw httpError(422, 'Message text is empty.');
    this.lastSendAt = Date.now();
    // linkPreview: null: an edit never fetches a preview.
    await withTimeout(this.sock.sendMessage(jid, { text: String(text), edit: key, linkPreview: null }), 60_000, 'edit');
    this.lastSendAt = Date.now();
    return { ok: true, id };
  }

  /** "Delete for everyone" for a message we sent. */
  async deleteMessage({ jid, id }) {
    const key = this.ownKey(jid, id);
    this.lastSendAt = Date.now();
    await withTimeout(this.sock.sendMessage(jid, { delete: key }), 60_000, 'delete');
    this.lastSendAt = Date.now();
    return { ok: true, id };
  }

  /**
   * Link with a phone number instead of a QR code: returns info() with an 8-character pairing_code, which the employee
   * types in WhatsApp → Linked devices → Link a device → "Link with phone number instead".
   */
  async pair(phone) {
    const digits = String(phone || '').replace(/\D/g, '');
    if (digits.length < 8 || digits.length > 15) throw httpError(422, 'Give the WhatsApp number to link, with country code (e.g. 919876543210).');
    if (this.status === 'connected') throw httpError(409, 'This account is already connected.');
    this.pairing = null;
    await this.start({ fresh: true });
    // WhatsApp is ready to pair once it offers the first QR code.
    const deadline = Date.now() + 25_000;
    while (this.status !== 'qr' && this.status !== 'connected' && Date.now() < deadline) await new Promise((r) => setTimeout(r, 250));
    if (this.status === 'connected') return this.info();
    if (this.status !== 'qr' || !this.sock) throw httpError(504, 'WhatsApp did not get ready to link in time. Try again.');
    const code = await withTimeout(this.sock.requestPairingCode(digits), 30_000, 'pairing code');
    this.pairing = { phone: digits, code, at: Date.now() };
    this.qrAttempts = 0; // give the employee the full time to type the code
    this.log.info('pairing code issued');
    return this.info();
  }

  // ------------------------------------------------------------------ groups (src/groups.js)

  async listGroups() {
    this.requireConnected();
    return fetchGroups(this);
  }

  async groupInfo(jid) {
    this.requireConnected();
    return fetchGroupInfo(this, jid);
  }

  async groupMediaFor(messageId) {
    this.requireConnected();
    return groupMediaStream(this, messageId);
  }

  /** Profile picture (contact or group) as image bytes, or null. */
  async avatarImage(jid) {
    this.requireConnected();
    return avatarImage(this.sock, jid);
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
