import {
  downloadMediaMessage,
  getContentType,
  isJidBroadcast,
  isJidGroup,
  isJidNewsletter,
  isJidStatusBroadcast,
  isLidUser,
  jidDecode,
  jidNormalizedUser,
  normalizeMessageContent,
} from 'baileys';
import { config } from './config.js';
import { receivedFileName, saveMediaStream } from './media.js';
import { quotedOf } from './quoted.js';
import { withTimeout } from './timeout.js';
import { baileysLogger, logger } from './logger.js';

const toNum = (v) => (v == null ? null : typeof v === 'number' ? v : typeof v.toNumber === 'function' ? v.toNumber() : Number(v));

/** Chats the core connector handles: 1:1 chats only (no groups, status, channels). */
export function isSupportedChat(jid) {
  if (!jid) return false;
  return !(isJidGroup(jid) || isJidBroadcast(jid) || isJidStatusBroadcast(jid) || isJidNewsletter(jid));
}

/**
 * WhatsApp now often identifies people by a hidden "LID" instead of their phone.
 * Resolve the real phone-number JID so chats still match leads by phone.
 */
export async function resolvePnJid(sock, jid, alt) {
  if (!jid) return null;
  if (!isLidUser(jid)) return jidNormalizedUser(jid);
  if (alt && !isLidUser(alt)) return jidNormalizedUser(alt);
  try {
    const pn = await withTimeout(Promise.resolve(sock?.signalRepository?.lidMapping?.getPNForLID(jid)), 5_000, 'LID lookup');
    if (pn) return jidNormalizedUser(pn);
  } catch {
    /* mapping not known yet */
  }
  return null;
}

export const phoneOf = (jid) => (jid ? jidDecode(jid)?.user?.split(':')[0] || null : null);

/** Map one Baileys message to the flat shape SetuCRM stores. Returns null for things we ignore. */
export function describe(content) {
  const type = getContentType(content);
  if (!type) return null;
  const m = content[type];
  switch (type) {
    case 'conversation':
      return { type: 'text', body: content.conversation };
    case 'extendedTextMessage':
      return { type: 'text', body: m.text, ctx: m.contextInfo };
    case 'imageMessage':
      return { type: 'image', body: m.caption || null, media: m, ctx: m.contextInfo };
    case 'videoMessage':
      return { type: 'video', body: m.caption || null, media: m, ctx: m.contextInfo };
    case 'audioMessage':
      return { type: m.ptt ? 'voice' : 'audio', body: null, media: m, ctx: m.contextInfo };
    case 'documentMessage':
      return { type: 'document', body: m.caption || null, media: m, fileName: m.fileName, ctx: m.contextInfo };
    case 'stickerMessage':
      return { type: 'sticker', body: null, media: m, ctx: m.contextInfo };
    case 'locationMessage':
    case 'liveLocationMessage':
      return {
        type: 'location',
        body: [m.name, m.address, `https://maps.google.com/?q=${m.degreesLatitude},${m.degreesLongitude}`].filter(Boolean).join('\n'),
        ctx: m.contextInfo,
      };
    case 'contactMessage':
      return { type: 'contact', body: `${m.displayName || 'Contact'}\n${m.vcard || ''}`.trim(), ctx: m.contextInfo };
    case 'contactsArrayMessage':
      return { type: 'contact', body: (m.contacts || []).map((c) => c.displayName).join(', '), ctx: m.contextInfo };
    case 'buttonsResponseMessage':
      return { type: 'text', body: m.selectedDisplayText || m.selectedButtonId, ctx: m.contextInfo };
    case 'listResponseMessage':
      return { type: 'text', body: m.title || m.singleSelectReply?.selectedRowId, ctx: m.contextInfo };
    case 'templateButtonReplyMessage':
      return { type: 'text', body: m.selectedDisplayText, ctx: m.contextInfo };
    case 'pollCreationMessage':
    case 'pollCreationMessageV2':
    case 'pollCreationMessageV3':
      return { type: 'text', body: `Poll: ${m.name}\n${(m.options || []).map((o) => `- ${o.optionName}`).join('\n')}` };
    // things that are not chat messages
    case 'protocolMessage':
    case 'reactionMessage':
    case 'senderKeyDistributionMessage':
    case 'pollUpdateMessage':
    case 'messageContextInfo':
    case 'keepInChatMessage':
    case 'pinInChatMessage':
      return null;
    default:
      return { type: 'unsupported', body: `[${type.replace(/Message$/, '')}]` };
  }
}

/**
 * Normalize a Baileys WAMessage. `download` = also fetch media to disk.
 */
export async function normalize(session, msg, { download = true } = {}) {
  const key = msg?.key;
  if (!key?.id || !msg.message) return null;
  const rawJid = key.remoteJid;
  if (!isSupportedChat(rawJid)) return null;

  const content = normalizeMessageContent(msg.message);
  if (!content) return null;
  const d = describe(content);
  if (!d) return null;

  const pnJid = await resolvePnJid(session.sock, rawJid, key.remoteJidAlt);
  const out = {
    id: key.id,
    jid: pnJid || jidNormalizedUser(rawJid), // stable chat id (phone JID when known)
    lid: isLidUser(rawJid) ? rawJid : null,
    phone: phoneOf(pnJid),
    from_me: !!key.fromMe,
    push_name: key.fromMe ? null : msg.pushName || null,
    type: d.type,
    body: d.body ?? null,
    quoted_id: d.ctx?.stanzaId || null,
    timestamp: toNum(msg.messageTimestamp) || Math.floor(Date.now() / 1000),
    media: null,
  };
  // A reply also says which message it answers and what that said (only added for replies: other messages are unchanged).
  const quoted = quotedOf(d.ctx);
  if (quoted) out.quoted = quoted;

  if (d.media) {
    const mime = d.media.mimetype || 'application/octet-stream';
    const size = toNum(d.media.fileLength) || 0;
    out.media = { mime, name: d.fileName || null, size, file: null, skipped: null };
    if (!download) out.media.skipped = 'history';
    else if (size > config.maxMediaMb * 1024 * 1024) out.media.skipped = 'too_large';
    else if (key.fromMe && session.sentCache.get(key.id)) {
      // WhatsApp echoes back a message we just sent through the API. The file is already handled (send() kept it, or
      // the CRM did not ask us to). Downloading it again would store the same file a second time.
      const kept = session.sentFiles.get(key.id);
      if (kept) {
        out.media.file = kept.file;
        out.media.size = kept.size;
      }
    } else {
      // Time-limited: an expired file makes Baileys ask the phone to re-upload it and wait for the answer,
      // which arrives as an event of this same session, queued behind this very handler. Without a limit
      // the wait never ends and every later message of the number is stuck (status still "connected").
      // One limit covers both getting the file and writing it: when it runs out, the download is stopped.
      const limit = new AbortController();
      const timer = setTimeout(
        () => limit.abort(Object.assign(new Error(`media download timed out after ${Math.round(config.mediaTimeoutMs / 1000)}s`), { status: 504 })),
        config.mediaTimeoutMs,
      );
      // 10 Dec 2026: 'stream', written to disk piece by piece (saveMediaStream), instead of 'buffer', which held the
      // whole file (up to MAX_MEDIA_MB) in memory first. Errors and the re-upload request work the same in both modes.
      const download = downloadMediaMessage(msg, 'stream', {}, { logger: baileysLogger, reuploadRequest: session.sock.updateMediaMessage });
      try {
        const timedOut = new Promise((_, reject) => limit.signal.addEventListener('abort', () => reject(limit.signal.reason), { once: true }));
        const stream = await Promise.race([download, timedOut]);
        const file = receivedFileName(session.id, key.id, mime, d.fileName);
        out.media.size = await saveMediaStream(session.id, file, stream, { maxBytes: config.maxMediaMb * 1024 * 1024, signal: limit.signal });
        out.media.file = file;
      } catch (err) {
        download.then((s) => s?.destroy?.(), () => {}); // a download that answers after the limit is closed at once
        out.media.skipped = 'download_failed';
        logger.warn({ session: session.id, id: key.id, err: err.message }, 'media download failed');
      } finally {
        clearTimeout(timer);
      }
    }
  }
  return out;
}
