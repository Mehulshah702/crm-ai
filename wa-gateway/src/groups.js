import {
  downloadMediaMessage,
  isJidGroup,
  isJidNewsletter,
  isJidStatusBroadcast,
  isLidUser,
  isPnUser,
  jidNormalizedUser,
  normalizeMessageContent,
} from 'baileys';
import { config } from './config.js';
import { baileysLogger } from './logger.js';
import { describe } from './normalize.js';
import { quotedOf } from './quoted.js';
import { withTimeout } from './timeout.js';

/**
 * WhatsApp groups. Brought back from the gateway that ran before 1 Dec 2026 (src/sessions.js): the group list for the
 * "Choose groups to share" screen, a group's name and members, group messages, and a group's photos and files.
 *
 * Group traffic has its own path. The one-to-one path (normalize.js, the 'messages' event) is not touched: a group
 * message never goes through it, and a failure here can never stop a chat message.
 * SetuCRM keeps only the groups an employee shared (GroupIngestor), so a private group's messages are dropped there.
 */

const httpError = (status, message) => Object.assign(new Error(message), { status });
const toNum = (v) => (v == null ? 0 : typeof v === 'number' ? v : typeof v.toNumber === 'function' ? v.toNumber() : Number(v) || 0);
const digits = (v) => String(v || '').replace(/\D/g, '');
const STATUS_NAMES = { 0: 'failed', 1: 'pending', 2: 'sent', 3: 'delivered', 4: 'read', 5: 'played' };
// describe() names a few types differently from what SetuCRM stores for groups.
const GROUP_TYPE = { voice: 'audio', unsupported: 'other' };

/**
 * Which chats Baileys must drop before decrypting them (the socket's shouldIgnoreJid).
 * Always: Status, channels, and an empty id. Groups: only while groups are switched off (GROUPS_ENABLED=0), which is
 * then exactly what the gateway did before groups were added. Broadcast lists are never ignored (normalize() drops them).
 */
export function ignoreJid(jid, groupsEnabled = config.groupsEnabled) {
  if (!jid) return true;
  if (isJidStatusBroadcast(jid) || isJidNewsletter(jid)) return true;
  if (isJidGroup(jid)) return !groupsEnabled;
  return false;
}

/** Phone number (digits) for a user JID, or a hidden "LID" resolved through WhatsApp's mapping. null if not known. */
export async function pnFor(sock, ...jids) {
  for (const jid of jids) if (jid && isPnUser(jid)) return digits(jidNormalizedUser(jid).split('@')[0]);
  for (const jid of jids) {
    if (jid && isLidUser(jid)) {
      try {
        const pn = await withTimeout(Promise.resolve(sock?.signalRepository?.lidMapping?.getPNForLID(jid)), 3_000, 'LID lookup');
        if (pn) return digits(jidNormalizedUser(pn).split('@')[0]);
      } catch {
        /* mapping not known yet */
      }
    }
  }
  return null;
}

/** Name, description and members of one group (the 'group_meta' event, and GET /groups/:jid). */
export async function groupInfo(session, jid) {
  const md = await withTimeout(session.sock.groupMetadata(jid), 30_000, 'group info');
  const participants = [];
  // A big group with many hidden-number members must not hold the connection for long: after this, the rest are listed
  // without a phone and filled in by a later update.
  const budgetEnds = Date.now() + 20_000;
  for (const p of md.participants || []) {
    const phone = Date.now() < budgetEnds || isPnUser(p.phoneNumber) || isPnUser(p.id) ? await pnFor(session.sock, p.phoneNumber, p.id, p.jid) : null;
    participants.push({ jid: p.id, phone, name: p.notify || p.name || null, admin: p.admin || null });
  }
  return {
    jid: md.id,
    subject: md.subject || '',
    description: md.desc || null,
    owner: md.owner || null,
    size: md.size || participants.length,
    created: md.creation || null,
    announce: !!md.announce,
    participants,
  };
}

/** Every group this number is in (the "Choose groups to share" screen). */
export async function listGroups(session) {
  const all = await withTimeout(session.sock.groupFetchAllParticipating(), 45_000, 'group list');
  const out = [];
  for (const md of Object.values(all || {})) {
    out.push({ jid: md.id, subject: md.subject || '', size: md.size || (md.participants || []).length, announce: !!md.announce });
  }
  return out.sort((a, b) => a.subject.localeCompare(b.subject));
}

/**
 * One received group message in the shape of the 'group_messages' event (what SetuCRM's GroupIngestor reads), or null.
 * A photo or file is NOT downloaded here (personal groups stay private): it is kept for a while in session.groupMedia and
 * downloaded only when SetuCRM asks for it, which it does for shared groups only.
 */
export async function groupMessage(session, msg, { history = false } = {}) {
  const key = msg?.key;
  const jid = key?.remoteJid;
  if (!key?.id || !msg.message || !isJidGroup(jid)) return null;
  const content = normalizeMessageContent(msg.message);
  if (!content) return null;
  const d = describe(content);
  if (!d) return null;

  const out = {
    id: key.id,
    jid,
    group_jid: jid,
    phone: null,
    from_me: !!key.fromMe,
    push_name: key.fromMe ? null : msg.pushName || null,
    type: GROUP_TYPE[d.type] || d.type,
    text: d.body ?? null,
    timestamp: toNum(msg.messageTimestamp) || Math.floor(Date.now() / 1000),
    status: key.fromMe ? STATUS_NAMES[msg.status] || 'sent' : null,
    history: !!history,
    media: null,
    sender_jid: key.fromMe ? null : key.participant || null,
    sender_phone: key.fromMe ? session.phone || null : await pnFor(session.sock, key.participantPn, key.participantAlt, key.participant),
  };
  const quoted = quotedOf(d.ctx);
  if (quoted) out.quoted = quoted;

  if (d.media) {
    out.media = {
      mimetype: d.media.mimetype || null,
      filename: d.fileName || d.media.fileName || null,
      size: toNum(d.media.fileLength) || null,
      path: null,
      on_request: !history,
    };
    if (!history) session.groupMedia.set(key.id, msg);
  }
  return out;
}

/** The file of a recent group message, as a stream (GET /group-media/:id). Only what groupMessage() kept. */
export async function groupMediaStream(session, messageId) {
  const msg = session.groupMedia.get(messageId);
  if (!msg) throw httpError(404, 'Media no longer available.');
  const size = toNum(describe(normalizeMessageContent(msg.message))?.media?.fileLength);
  if (size > config.maxMediaMb * 1024 * 1024) throw httpError(413, `File is larger than ${config.maxMediaMb} MB`);
  try {
    return await downloadMediaMessage(msg, 'stream', {}, { logger: baileysLogger, reuploadRequest: session.sock.updateMediaMessage });
  } catch (err) {
    session.log.warn({ id: messageId, err: err.message }, 'group file download failed');
    throw httpError(502, 'Could not download this file from WhatsApp.');
  }
}

/** Profile picture of a contact or a group as image bytes, or null (none, hidden, or too big). */
export async function avatarImage(sock, jid) {
  let url = null;
  try {
    url = await withTimeout(sock.profilePictureUrl(jid, 'image'), 15_000, 'avatar');
  } catch {
    return null;
  }
  if (!url) return null;
  try {
    const r = await fetch(url, { signal: AbortSignal.timeout(15_000) });
    if (!r.ok) return null;
    if (Number(r.headers.get('content-length') || 0) > 3 * 1024 * 1024) return null;
    const buf = Buffer.from(await r.arrayBuffer());
    return buf.length > 3 * 1024 * 1024 ? null : buf;
  } catch {
    return null;
  }
}
