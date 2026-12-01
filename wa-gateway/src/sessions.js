import fs from 'node:fs';
import path from 'node:path';
import QRCode from 'qrcode';
import makeWASocket, {
  Browsers,
  DisconnectReason,
  downloadMediaMessage,
  extractUrlFromText,
  fetchLatestBaileysVersion,
  fetchLatestWaWebVersion,
  generateMessageIDV2,
  getContentType,
  getUrlInfo,
  isJidBroadcast,
  isJidGroup,
  isJidStatusBroadcast,
  isLidUser,
  isPnUser,
  jidNormalizedUser,
  normalizeMessageContent,
  useMultiFileAuthState,
} from 'baileys';
import { config, mediaDir, sessionsDir } from './config.js';
import { baileysLogger, logger } from './logger.js';
import { sendEvent } from './webhook.js';
import { normalizeLinks } from './links.js';

// Link preview cards on outgoing text: how long the page fetch may take, and the hard cap for the whole preview
// (page + thumbnail). Past the cap, or on any error, the message goes out as plain text.
const PREVIEW_FETCH_MS = 7000;
const PREVIEW_TOTAL_MS = 8000;

// WhatsApp protocol message types (proto.Message.ProtocolMessage.Type) and the stub for "deleted for everyone".
const PROTO_REVOKE = 0;
const PROTO_MESSAGE_EDIT = 14;
const STUB_REVOKE = 1;

/** The visible text of a message (text, or a photo / video / document caption). */
function textOf(message) {
  const c = normalizeMessageContent(message);
  if (!c) return null;
  const t = getContentType(c);
  if (!t) return null;
  if (t === 'conversation') return c.conversation || null;
  const inner = c[t] || {};
  return inner.text || inner.caption || null;
}

/** A protocolMessage (edit / delete for everyone) inside a raw message, however WhatsApp wrapped it. */
function protocolOf(message) {
  if (!message) return null;
  return message.protocolMessage
    || message.editedMessage?.message?.protocolMessage
    || normalizeMessageContent(message)?.protocolMessage
    || null;
}

const MAX_QR_ATTEMPTS = 6; // ~2 minutes of QR codes before we stop and wait for "Connect" again
const STATUS_NAMES = { 0: 'failed', 1: 'pending', 2: 'sent', 3: 'delivered', 4: 'read', 5: 'played' };
const MEDIA_TYPES = {
  imageMessage: 'image',
  videoMessage: 'video',
  audioMessage: 'audio',
  documentMessage: 'document',
  stickerMessage: 'sticker',
};
const EXT_BY_MIME = {
  'image/jpeg': 'jpg', 'image/png': 'png', 'image/webp': 'webp', 'image/gif': 'gif',
  'video/mp4': 'mp4', 'video/3gpp': '3gp',
  'audio/ogg': 'ogg', 'audio/ogg; codecs=opus': 'ogg', 'audio/mpeg': 'mp3', 'audio/mp4': 'm4a', 'audio/aac': 'aac',
  'application/pdf': 'pdf',
};

/*
 * The WhatsApp Web version the sockets announce. WhatsApp refuses clients that
 * are too old: the connection closes before it opens, every session loops on
 * "connecting" and never shows a QR code. So the version comes from WhatsApp
 * Web itself (falling back to Baileys' GitHub master, then the bundled one),
 * is refreshed every few hours, and again whenever a connect fails.
 */
const VERSION_TTL_MS = 6 * 3600 * 1000;
let waVersion = null;
let waVersionAt = 0;
let waVersionPending = null;

async function fetchVersion() {
  const web = await fetchLatestWaWebVersion().catch(() => null);
  if (web?.isLatest && web.version) return web.version;
  const gh = await fetchLatestBaileysVersion().catch(() => null);
  return gh?.version; // undefined: Baileys uses its bundled version
}

async function getVersion() {
  if (waVersion && Date.now() - waVersionAt < VERSION_TTL_MS) return waVersion;
  if (!waVersionPending) {
    waVersionPending = fetchVersion()
      .then((v) => {
        if (v) {
          if (!waVersion || v.join('.') !== waVersion.join('.')) logger.info({ version: v.join('.') }, 'WhatsApp Web version');
          waVersion = v;
          waVersionAt = Date.now();
        }
        return waVersion || undefined;
      })
      .finally(() => { waVersionPending = null; });
  }
  return waVersionPending;
}

/** A connect was refused: look the version up again before the next try. */
function staleVersion() {
  waVersionAt = 0;
}

export const isValidSessionId = (id) => typeof id === 'string' && /^[A-Za-z0-9_-]{1,64}$/.test(id);
const digitsOnly = (v) => String(v || '').replace(/\D/g, '');

class Session {
  constructor(id) {
    this.id = id;
    this.sock = null;
    this.status = 'idle';
    this.qr = null;
    this.pairing = null; // { phone, code, at } while linking by phone number
    this.qrAttempts = 0;
    this.me = null;
    this.reconnectDelay = 2000;
    this.lastError = null; // why the last connect attempt closed, for the CRM and the logs
    this.stopped = false;
    this.authDir = path.join(sessionsDir, id);
    this.apiSent = new Map(); // ids of messages sent through the CRM API -> sent time
    this.groupMeta = new Map(); // group jid -> time the CRM was last sent its metadata
    this.groupMedia = new Map(); // recent group media messages, downloaded only if the CRM asks (shared groups)
  }

  info() {
    return {
      id: this.id,
      status: this.status,
      qr: this.status === 'qr' ? this.qr : null,
      pairing_code: this.status === 'qr' && this.pairing ? this.pairing.code : null,
      phone: this.me?.phone || null,
      name: this.me?.name || null,
      last_error: this.status === 'connected' ? null : this.lastError,
    };
  }

  /**
   * Link with a phone number instead of a QR code: returns an 8-character code the employee types in
   * WhatsApp → Linked devices → Link a device → "Link with phone number instead".
   */
  async pair(phone) {
    const digits = digitsOnly(phone);
    if (digits.length < 8 || digits.length > 15) {
      const err = new Error('Give the WhatsApp number to link, with country code (e.g. 919876543210).');
      err.status = 422;
      throw err;
    }
    if (this.status === 'connected') {
      const err = new Error('This account is already connected.');
      err.status = 409;
      throw err;
    }
    if (['qr_timeout', 'logged_out', 'idle'].includes(this.status)) {
      this.qrAttempts = 0;
      this.status = 'idle';
    }
    this.pairing = null;
    await this.start();
    // WhatsApp is ready to pair once it offers the first QR code.
    const deadline = Date.now() + 25000;
    while (this.status !== 'qr' && this.status !== 'connected' && Date.now() < deadline) {
      await new Promise((r) => setTimeout(r, 250));
    }
    if (this.status === 'connected') return this.info();
    if (this.status !== 'qr' || !this.sock) {
      const err = new Error('WhatsApp did not get ready to link in time. Try again.');
      err.status = 504;
      throw err;
    }
    const code = await this.sock.requestPairingCode(digits);
    this.pairing = { phone: digits, code, at: Date.now() };
    this.qrAttempts = 0; // give the employee the full time to type the code
    logger.info({ session: this.id }, 'pairing code issued');
    return this.info();
  }

  /** Whether a number has WhatsApp, and its chat id. */
  async checkNumber(phone) {
    this.requireConnected();
    const digits = digitsOnly(phone);
    if (digits.length < 8 || digits.length > 15) {
      const err = new Error('Invalid phone number.');
      err.status = 422;
      throw err;
    }
    const [result] = (await this.sock.onWhatsApp(digits)) || [];
    return { phone: digits, exists: !!result?.exists, jid: result?.exists ? result.jid : null };
  }

  setStatus(status, extra = {}) {
    const changed = this.status !== status;
    this.status = status;
    if (changed) {
      logger.info({ session: this.id, status }, 'session status');
      sendEvent(this.id, 'connection', { status, phone: this.me?.phone || null, name: this.me?.name || null, ...extra });
    }
  }

  async start() {
    this.stopped = false;
    if (this.sock) return;
    fs.mkdirSync(this.authDir, { recursive: true });
    const { state, saveCreds } = await useMultiFileAuthState(this.authDir);
    const sock = makeWASocket({
      version: await getVersion(),
      auth: state,
      logger: baileysLogger,
      browser: Browsers.macOS(config.browserName),
      markOnlineOnConnect: false, // keep the employee's phone receiving notifications
      syncFullHistory: false,
      generateHighQualityLinkPreview: true, // link preview cards carry the full-size thumbnail, like the phone app
    });
    this.sock = sock;
    this.setStatus('connecting');

    sock.ev.on('creds.update', saveCreds);
    sock.ev.on('connection.update', (u) => this.onConnection(u).catch((e) => logger.error(e, 'connection handler')));
    sock.ev.on('messages.upsert', ({ messages, type }) => this.onMessages(messages, { history: false, upsertType: type }).catch((e) => logger.error(e, 'upsert handler')));
    sock.ev.on('messaging-history.set', ({ messages }) => this.onMessages(messages, { history: true }).catch((e) => logger.error(e, 'history handler')));
    sock.ev.on('messages.update', (updates) => this.onUpdates(updates));
    // Groups: name/description changes and members joining, leaving, promoted, demoted
    sock.ev.on('groups.update', (list) => { for (const g of list || []) if (g?.id) this.pushGroupMeta(g.id, true); });
    sock.ev.on('group-participants.update', (u) => { if (u?.id) this.pushGroupMeta(u.id, true); });
  }

  /** Phone number for any user JID (PN, or LID resolved through WhatsApp's mapping). */
  async pnFor(...jids) {
    for (const jid of jids) if (jid && isPnUser(jid)) return digitsOnly(jidNormalizedUser(jid).split('@')[0]);
    for (const jid of jids) {
      if (jid && isLidUser(jid)) {
        try {
          const pn = await this.sock?.signalRepository?.lidMapping?.getPNForLID(jid);
          if (pn) return digitsOnly(jidNormalizedUser(pn).split('@')[0]);
        } catch { /* not known yet */ }
      }
    }
    return null;
  }

  async groupInfo(jid) {
    const md = await this.sock.groupMetadata(jid);
    const participants = [];
    for (const p of md.participants || []) {
      participants.push({ jid: p.id, phone: await this.pnFor(p.phoneNumber, p.id, p.jid), name: p.notify || p.name || null, admin: p.admin || null });
    }
    return { jid: md.id, subject: md.subject || '', description: md.desc || null, owner: md.owner || null, size: md.size || participants.length,
      created: md.creation || null, announce: !!md.announce, participants };
  }

  /** Tell the CRM a group's name and members (at most every 6 hours unless something changed). */
  async pushGroupMeta(jid, force = false) {
    const last = this.groupMeta.get(jid) || 0;
    if (!force && Date.now() - last < 6 * 3600 * 1000) return;
    this.groupMeta.set(jid, Date.now());
    try {
      sendEvent(this.id, 'group_meta', { group: await this.groupInfo(jid) });
    } catch (e) {
      this.groupMeta.delete(jid);
      logger.warn({ session: this.id, jid, err: e.message }, 'group metadata failed');
    }
  }

  /** All groups this number is in (for the "choose groups to share" screen). */
  async listGroups() {
    this.requireConnected();
    const all = await this.sock.groupFetchAllParticipating();
    const out = [];
    for (const md of Object.values(all || {})) {
      out.push({ jid: md.id, subject: md.subject || '', size: md.size || (md.participants || []).length, announce: !!md.announce });
    }
    return out.sort((a, b) => a.subject.localeCompare(b.subject));
  }

  /** Download a recent group message's media, only when the CRM asks (the group is shared). */
  async groupMediaFor(messageId) {
    const msg = this.groupMedia.get(messageId);
    if (!msg) { const err = new Error('Media no longer available.'); err.status = 404; throw err; }
    return downloadMediaMessage(msg, 'buffer', {}, { logger: baileysLogger, reuploadRequest: this.sock.updateMediaMessage });
  }

  async onConnection({ connection, lastDisconnect, qr }) {
    if (qr) {
      this.qrAttempts += 1;
      if (this.qrAttempts > MAX_QR_ATTEMPTS) {
        logger.info({ session: this.id }, 'QR not scanned in time, stopping');
        await this.stop();
        this.setStatus('qr_timeout');
        return;
      }
      this.qr = await QRCode.toDataURL(qr, { margin: 1, width: 320 });
      this.setStatus('qr');
    }
    if (connection === 'open') {
      this.qr = null;
      this.pairing = null;
      this.qrAttempts = 0;
      this.reconnectDelay = 2000;
      this.lastError = null;
      const user = this.sock?.user;
      this.me = { phone: digitsOnly(jidNormalizedUser(user?.id).split('@')[0]), name: user?.name || user?.verifiedName || null };
      this.setStatus('connected');
    }
    if (connection === 'close') {
      const code = lastDisconnect?.error?.output?.statusCode;
      const wasOpen = this.status === 'connected';
      this.sock = null;
      if (this.stopped) return;
      this.lastError = { code: code ?? null, message: lastDisconnect?.error?.message || null, at: new Date().toISOString() };
      // Closed before it ever opened (e.g. 405 for an outdated WhatsApp version): say why, and refresh the version.
      if (!wasOpen && code !== DisconnectReason.restartRequired) {
        logger.warn({ session: this.id, code, err: this.lastError.message }, 'connection closed before opening');
        staleVersion();
      }
      if (code === DisconnectReason.loggedOut || code === DisconnectReason.forbidden) {
        // The employee removed the device from their phone (or WhatsApp blocked it). Credentials are useless now.
        fs.rmSync(this.authDir, { recursive: true, force: true });
        this.me = null;
        this.setStatus('logged_out', { reason: code });
        return;
      }
      if (this.status === 'qr_timeout') return;
      const delay = code === DisconnectReason.restartRequired ? 0 : this.reconnectDelay;
      this.reconnectDelay = Math.min(this.reconnectDelay * 2, 60000);
      if (this.status === 'connected') this.setStatus('reconnecting', { reason: code });
      setTimeout(() => this.start().catch((e) => logger.error(e, 'reconnect failed')), delay);
    }
  }

  /** Turn a chat JID into a plain phone number, resolving WhatsApp's privacy "LID" ids where possible. */
  async phoneFor(key) {
    const candidates = [key.remoteJid, key.remoteJidAlt];
    for (const jid of candidates) if (jid && isPnUser(jid)) return digitsOnly(jidNormalizedUser(jid).split('@')[0]);
    if (isLidUser(key.remoteJid)) {
      try {
        const pn = await this.sock?.signalRepository?.lidMapping?.getPNForLID(key.remoteJid);
        if (pn) return digitsOnly(jidNormalizedUser(pn).split('@')[0]);
      } catch { /* mapping not known yet */ }
    }
    return null;
  }

  async serialize(msg, { history }) {
    const key = msg.key || {};
    const jid = key.remoteJid;
    if (!jid || isJidBroadcast(jid) || isJidStatusBroadcast(jid) || jid.endsWith('@newsletter')) return null;
    const group = isJidGroup(jid);
    const content = normalizeMessageContent(msg.message);
    if (!content) return null;
    const ctype = getContentType(content);
    if (!ctype || ['protocolMessage', 'senderKeyDistributionMessage', 'reactionMessage', 'messageContextInfo', 'pollUpdateMessage'].includes(ctype)) return null;

    const inner = content[ctype] || {};
    let type = MEDIA_TYPES[ctype] || 'text';
    let text = null;
    if (ctype === 'conversation') text = content.conversation;
    else if (ctype === 'extendedTextMessage') text = inner.text;
    else if (MEDIA_TYPES[ctype]) text = inner.caption || null;
    else if (ctype === 'locationMessage' || ctype === 'liveLocationMessage') {
      type = 'location';
      text = `📍 ${inner.name || 'Location'} https://maps.google.com/?q=${inner.degreesLatitude},${inner.degreesLongitude}`;
    } else if (ctype === 'contactMessage') { type = 'contact'; text = `👤 ${inner.displayName || 'Contact card'}`; }
    else if (ctype === 'contactsArrayMessage') { type = 'contact'; text = `👤 ${inner.displayName || 'Contact cards'}`; }
    else if (ctype === 'pollCreationMessage' || ctype === 'pollCreationMessageV3') { type = 'poll'; text = `📊 ${inner.name || 'Poll'}`; }
    else if (ctype === 'buttonsResponseMessage') text = inner.selectedDisplayText;
    else if (ctype === 'listResponseMessage') text = inner.title;
    else if (ctype === 'templateButtonReplyMessage') text = inner.selectedDisplayText;
    else { type = 'other'; text = `[${ctype.replace(/Message$/, '')}]`; }

    const out = {
      id: key.id,
      jid,
      phone: group ? null : await this.phoneFor(key),
      from_me: !!key.fromMe,
      push_name: key.fromMe ? null : msg.pushName || null,
      type,
      text,
      timestamp: Number(msg.messageTimestamp?.toNumber ? msg.messageTimestamp.toNumber() : msg.messageTimestamp) || Math.floor(Date.now() / 1000),
      status: key.fromMe ? STATUS_NAMES[msg.status] || 'sent' : null,
      history: !!history,
      media: null,
    };

    // A swipe-reply ("reply" to an earlier message, photo or file): keep which message it answers.
    const ctx = (inner && typeof inner === 'object' && inner.contextInfo) || null;
    if (ctx?.stanzaId) {
      const qm = normalizeMessageContent(ctx.quotedMessage);
      const qt = qm ? getContentType(qm) : null;
      const qi = (qt && qm[qt] && typeof qm[qt] === 'object') ? qm[qt] : {};
      out.quoted = {
        id: ctx.stanzaId,
        participant: ctx.participant || null,
        type: qt ? (MEDIA_TYPES[qt] || 'text') : null,
        text: qt === 'conversation' ? qm.conversation : (qi.text || qi.caption || qi.fileName || null),
      };
    }

    if (group) {
      out.group_jid = jid;
      out.sender_jid = key.fromMe ? null : (key.participant || null);
      out.sender_phone = key.fromMe ? (this.me?.phone || null) : await this.pnFor(key.participantPn, key.participantAlt, key.participant);
      if (MEDIA_TYPES[ctype]) {
        // Not downloaded here: personal groups stay private. The CRM fetches it only for shared groups.
        out.media = { mimetype: inner.mimetype || null, filename: inner.fileName || null, size: Number(inner.fileLength || 0) || null, path: null, on_request: !history };
        if (!history) {
          this.groupMedia.set(key.id, msg);
          if (this.groupMedia.size > 400) this.groupMedia.delete(this.groupMedia.keys().next().value);
        }
      }
      return out;
    }

    if (MEDIA_TYPES[ctype]) {
      out.media = { mimetype: inner.mimetype || null, filename: inner.fileName || null, size: Number(inner.fileLength || 0) || null, path: null };
      // Download live media only; history media is often expired and would slow the first sync down a lot.
      const tooBig = out.media.size && out.media.size > config.maxMediaMb * 1024 * 1024;
      if (!history && !tooBig) {
        try {
          const buf = await downloadMediaMessage(msg, 'buffer', {}, { logger: baileysLogger, reuploadRequest: this.sock.updateMediaMessage });
          const ext = EXT_BY_MIME[out.media.mimetype] || (out.media.filename?.split('.').pop() || 'bin').replace(/[^a-z0-9]/gi, '').slice(0, 8) || 'bin';
          const dir = path.join(mediaDir, this.id);
          fs.mkdirSync(dir, { recursive: true });
          const file = `${key.id.replace(/[^A-Za-z0-9_-]/g, '')}.${ext}`;
          fs.writeFileSync(path.join(dir, file), buf);
          out.media.path = `/media/${this.id}/${file}`;
          out.media.size = buf.length;
        } catch (e) {
          logger.warn({ session: this.id, id: key.id, err: e.message }, 'media download failed');
        }
      }
    }
    return out;
  }

  async onMessages(messages, { history }) {
    const cutoff = Math.floor(Date.now() / 1000) - config.historyDays * 86400;
    const batch = [];
    const groupBatch = [];
    const changes = [];
    for (const msg of messages) {
      // Messages sent from the CRM are recorded from the /send response, so don't echo them back.
      if (msg.key?.fromMe && this.apiSent.has(msg.key.id)) continue;
      const ts = Number(msg.messageTimestamp?.toNumber ? msg.messageTimestamp.toNumber() : msg.messageTimestamp) || 0;
      if (history && ts && ts < cutoff) continue;
      // Someone edited or deleted an earlier message: tell the CRM (it updates the stored copy).
      if (!history) {
        const proto = protocolOf(msg.message);
        if (proto && proto.key?.id && (proto.type === PROTO_MESSAGE_EDIT || proto.type === PROTO_REVOKE)) {
          const change = this.change(msg.key, proto.key.id, proto.type === PROTO_MESSAGE_EDIT ? 'edit' : 'delete',
            proto.type === PROTO_MESSAGE_EDIT ? textOf(proto.editedMessage) : null, ts);
          if (change) changes.push(change);
          continue;
        }
      }
      const item = await this.serialize(msg, { history });
      if (item) (item.group_jid ? groupBatch : batch).push(item);
    }
    // Chunk so a large history sync doesn't produce one giant request.
    for (let i = 0; i < batch.length; i += 50) sendEvent(this.id, 'messages', { messages: batch.slice(i, i + 50) });
    // Group messages go as their own event, so CRM versions without groups simply ignore them.
    for (const gj of new Set(groupBatch.map((m) => m.group_jid))) await this.pushGroupMeta(gj);
    for (let i = 0; i < groupBatch.length; i += 50) sendEvent(this.id, 'group_messages', { messages: groupBatch.slice(i, i + 50) });
    if (changes.length) sendEvent(this.id, 'message_changes', { changes });
  }

  /** One edit / delete-for-everyone of an earlier message, for the 'message_changes' event. */
  change(key, targetId, kind, text, timestamp) {
    const jid = key?.remoteJid;
    if (!jid || !targetId || isJidBroadcast(jid) || isJidStatusBroadcast(jid) || jid.endsWith('@newsletter')) return null;
    return {
      kind,                      // 'edit' | 'delete'
      id: String(targetId),      // the ORIGINAL message's id
      jid,
      group: isJidGroup(jid),
      from_me: !!key.fromMe,
      text: kind === 'edit' ? (text ?? null) : null,
      timestamp: Number(timestamp) || Math.floor(Date.now() / 1000),
    };
  }

  onUpdates(updates) {
    const statuses = [];
    const groupStatuses = [];
    const changes = [];
    for (const { key, update } of updates) {
      if (key?.fromMe && update?.status !== undefined && update.status !== null) {
        (isJidGroup(key.remoteJid) ? groupStatuses : statuses).push({ id: key.id, status: STATUS_NAMES[update.status] || 'sent' });
      }
      // Baileys reports an edit as an update carrying the new content, keyed by the original id…
      const edited = update?.message?.editedMessage?.message;
      if (key?.id && edited) {
        const ts = Number(update.messageTimestamp?.toNumber ? update.messageTimestamp.toNumber() : update.messageTimestamp) || 0;
        const c = this.change(key, key.id, 'edit', textOf(edited), ts);
        if (c) changes.push(c);
      }
      // …and a "delete for everyone" as the REVOKE stub with the content removed.
      if (key?.id && update?.messageStubType === STUB_REVOKE) {
        const c = this.change(key, key.id, 'delete', null, 0);
        if (c) changes.push(c);
      }
    }
    if (statuses.length) sendEvent(this.id, 'statuses', { statuses });
    if (groupStatuses.length) sendEvent(this.id, 'group_statuses', { statuses: groupStatuses });
    if (changes.length) sendEvent(this.id, 'message_changes', { changes });
  }

  /** Profile picture (contact or group) as bytes, or null when hidden / none. */
  async avatar(jid) {
    this.requireConnected();
    let url = null;
    try { url = await this.sock.profilePictureUrl(jid, 'image'); } catch { url = null; }
    if (!url) return null;
    const r = await fetch(url);
    if (!r.ok) return null;
    return Buffer.from(await r.arrayBuffer());
  }

  requireConnected() {
    if (this.status !== 'connected' || !this.sock) {
      const err = new Error(`WhatsApp is not connected for this account (status: ${this.status}).`);
      err.status = 409;
      throw err;
    }
  }

  async resolveRecipient(to) {
    const digits = digitsOnly(to);
    if (digits.length < 8) {
      const err = new Error('Invalid phone number.');
      err.status = 422;
      throw err;
    }
    const [result] = (await this.sock.onWhatsApp(digits)) || [];
    if (!result?.exists) {
      const err = new Error(`${digits} is not on WhatsApp.`);
      err.status = 422;
      throw err;
    }
    return result.jid;
  }

  async send({ to, group_jid: groupJid, text, media, quoted }) {
    this.requireConnected();
    let jid;
    if (groupJid) {
      if (!isJidGroup(groupJid)) { const err = new Error('Invalid group.'); err.status = 422; throw err; }
      jid = groupJid; // WhatsApp refuses the send if this number is not a member
    } else {
      jid = await this.resolveRecipient(to);
    }
    let content;
    let sentText = text ?? null;   // the text as it goes out (captions are never changed)
    if (media?.base64) {
      const buffer = Buffer.from(media.base64, 'base64');
      const mimetype = media.mimetype || 'application/octet-stream';
      if (mimetype.startsWith('image/')) content = { image: buffer, mimetype, caption: text || undefined };
      else if (mimetype.startsWith('video/')) content = { video: buffer, mimetype, caption: text || undefined };
      else if (mimetype.startsWith('audio/')) content = { audio: buffer, mimetype };
      else content = { document: buffer, mimetype, fileName: media.filename || 'file', caption: text || undefined };
    } else {
      if (!text || !String(text).trim()) {
        const err = new Error('Message text is empty.');
        err.status = 422;
        throw err;
      }
      // Bare web addresses get https:// (Baileys previews https links only), then the preview card is built
      // for the first link — the same card the phone app shows when you wait for it before pressing send.
      const norm = normalizeLinks(String(text));
      if (norm.changed) logger.info({ session: this.id, before: String(text).slice(0, 300), after: norm.text.slice(0, 300) }, 'link normalised to https');
      sentText = norm.text;
      content = { text: sentText, linkPreview: await this.linkPreview(sentText) };
    }
    const messageId = generateMessageIDV2(this.sock.user?.id);
    this.apiSent.set(messageId, Date.now());
    for (const [id, at] of this.apiSent) if (Date.now() - at > 10 * 60 * 1000) this.apiSent.delete(id);
    const options = { messageId };
    // A reply to an earlier message (swipe-reply): WhatsApp shows the quoted bubble.
    // quoted = { id, from_me, participant (group sender jid), type, text }
    if (quoted && /^[A-Za-z0-9_-]{6,100}$/.test(String(quoted.id || ''))) {
      const qText = String(quoted.text || '').slice(0, 1000);
      options.quoted = {
        key: {
          remoteJid: jid,
          fromMe: !!quoted.from_me,
          id: String(quoted.id),
          participant: groupJid ? (quoted.from_me ? (this.sock.user?.id || undefined) : (quoted.participant || undefined)) : undefined,
        },
        message: { conversation: qText || (quoted.type ? `[${quoted.type}]` : '') },
      };
    }
    const sent = await this.sock.sendMessage(jid, content, options);
    if (content.text !== undefined) {
      logger.info({ session: this.id, id: sent?.key?.id, text: String(content.text).slice(0, 300),
        preview: content.linkPreview ? { url: content.linkPreview['matched-text'], title: content.linkPreview.title,
          thumbnail: content.linkPreview.highQualityThumbnail ? 'high-quality' : (content.linkPreview.jpegThumbnail ? 'jpeg' : 'none') } : null }, 'text sent');
    }
    return { id: sent?.key?.id, jid, phone: groupJid ? null : digitsOnly(jidNormalizedUser(jid).split('@')[0]), timestamp: Math.floor(Date.now() / 1000), text: sentText };
  }

  /**
   * The preview card for the first https:// link in a text (title, description, thumbnail), or null.
   * Never throws: no link, a slow site or any error simply means a plain-text message.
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
      return Promise.race([promise, new Promise((resolve) => { timer = setTimeout(() => resolve(null), left); })])
        .finally(() => clearTimeout(timer));
    };
    const opts = (uploadImage) => ({ thumbnailWidth: 192, fetchOpts: { timeout: PREVIEW_FETCH_MS }, logger: baileysLogger, uploadImage });
    for (const upload of [this.sock?.waUploadToServer, undefined]) {
      try {
        const info = await capped(getUrlInfo(url, opts(upload)));
        if (info?.title) return info;
        if (Date.now() >= deadline) break;
        if (info === undefined) break;   // the page has no title: nothing to preview, no point retrying
      } catch (e) {
        logger.warn({ session: this.id, url, err: e.message, highQuality: !!upload }, 'link preview failed');
      }
    }
    logger.info({ session: this.id, url }, 'link preview skipped, sending plain text');
    return null;
  }

  /** A message key for one of our own messages, in a chat or a group. */
  ownKey(jid, id) {
    this.requireConnected();
    if (!/^[A-Za-z0-9_-]{6,80}$/.test(String(id || ''))) { const err = new Error('Invalid message id.'); err.status = 422; throw err; }
    if (!/^[0-9-]{5,40}@(s\.whatsapp\.net|g\.us|lid)$/.test(String(jid || ''))) { const err = new Error('Invalid chat.'); err.status = 422; throw err; }
    return { remoteJid: jid, fromMe: true, id };
  }

  /** Change the text of a message we sent (WhatsApp allows this for about 15 minutes). */
  async editMessage({ jid, id, text }) {
    const key = this.ownKey(jid, id);
    if (!text || !String(text).trim()) { const err = new Error('Message text is empty.'); err.status = 422; throw err; }
    // linkPreview: null keeps edits exactly as before (no preview fetch on an edit).
    await this.sock.sendMessage(jid, { text: String(text), edit: key, linkPreview: null });
    return { ok: true, id };
  }

  /** "Delete for everyone" for a message we sent. */
  async deleteMessage({ jid, id }) {
    const key = this.ownKey(jid, id);
    await this.sock.sendMessage(jid, { delete: key });
    return { ok: true, id };
  }

  async stop() {
    this.stopped = true;
    const sock = this.sock;
    this.sock = null;
    try { sock?.end(undefined); } catch { /* already closed */ }
  }

  async logout() {
    this.stopped = true;
    try { await this.sock?.logout(); } catch { /* not connected */ }
    await this.stop();
    fs.rmSync(this.authDir, { recursive: true, force: true });
    this.me = null;
    this.qr = null;
    this.pairing = null;
    this.setStatus('logged_out', { reason: 'crm' });
  }
}

const sessions = new Map();

export function getSession(id, create = false) {
  if (!sessions.has(id) && create) sessions.set(id, new Session(id));
  return sessions.get(id) || null;
}

export function listSessions() {
  return [...sessions.values()].map((s) => s.info());
}

/** On boot, reconnect every account that was linked before the restart. */
export async function restoreSessions() {
  if (!fs.existsSync(sessionsDir)) return;
  for (const id of fs.readdirSync(sessionsDir)) {
    if (!isValidSessionId(id) || !fs.existsSync(path.join(sessionsDir, id, 'creds.json'))) continue;
    logger.info({ session: id }, 'restoring session');
    await getSession(id, true).start().catch((e) => logger.error(e, 'restore failed'));
  }
}

export async function stopAll() {
  await Promise.all([...sessions.values()].map((s) => s.stop()));
}
