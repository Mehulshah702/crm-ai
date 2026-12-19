import { getContentType, isJidBroadcast, isJidGroup, isJidNewsletter, isJidStatusBroadcast, normalizeMessageContent } from 'baileys';

/**
 * Messages edited or deleted for everyone on WhatsApp (chats and groups), sent to SetuCRM as the 'message_changes'
 * event: { kind: 'edit'|'delete', id: <the ORIGINAL message's id>, jid, group, from_me, text, timestamp }.
 * SetuCRM (MessageChanges::fromGateway) ignores repeats, so WhatsApp reporting one edit twice is harmless.
 * Brought back from the gateway that ran before 1 Dec 2026 (src/sessions.js), unchanged in behaviour.
 */

// WhatsApp protocol message types (proto.Message.ProtocolMessage.Type) and the stub for "deleted for everyone".
export const PROTO_REVOKE = 0;
export const PROTO_MESSAGE_EDIT = 14;
export const STUB_REVOKE = 1;

const toNum = (v) => (v == null ? 0 : typeof v === 'number' ? v : typeof v.toNumber === 'function' ? v.toNumber() : Number(v) || 0);

/** The visible text of a message (text, or a photo / video / document caption). */
export function textOf(message) {
  const c = normalizeMessageContent(message);
  if (!c) return null;
  const t = getContentType(c);
  if (!t) return null;
  if (t === 'conversation') return c.conversation || null;
  const inner = c[t] || {};
  return inner.text || inner.caption || null;
}

/** A protocolMessage (edit / delete for everyone) inside a raw message, however WhatsApp wrapped it. */
export function protocolOf(message) {
  if (!message) return null;
  return message.protocolMessage || message.editedMessage?.message?.protocolMessage || normalizeMessageContent(message)?.protocolMessage || null;
}

/** One edit / delete of an earlier message, or null for chats we do not handle (status, broadcast lists, channels). */
export function change(key, targetId, kind, text, timestamp) {
  const jid = key?.remoteJid;
  if (!jid || !targetId || isJidBroadcast(jid) || isJidStatusBroadcast(jid) || isJidNewsletter(jid)) return null;
  return {
    kind, // 'edit' | 'delete'
    id: String(targetId), // the ORIGINAL message's id
    jid,
    group: isJidGroup(jid),
    from_me: !!key.fromMe,
    text: kind === 'edit' ? (text ?? null) : null,
    timestamp: Number(timestamp) || Math.floor(Date.now() / 1000),
  };
}

/** The edit or delete a received message carries (WhatsApp sends these as a special message), or null. */
export function changeFromMessage(msg) {
  const proto = protocolOf(msg?.message);
  if (!proto?.key?.id || (proto.type !== PROTO_MESSAGE_EDIT && proto.type !== PROTO_REVOKE)) return null;
  const isEdit = proto.type === PROTO_MESSAGE_EDIT;
  return change(msg.key, proto.key.id, isEdit ? 'edit' : 'delete', isEdit ? textOf(proto.editedMessage) : null, toNum(msg.messageTimestamp));
}

/**
 * The edits and deletes inside a batch of message updates. Baileys reports an edit as an update carrying the new
 * content keyed by the original id, and a "delete for everyone" as the REVOKE stub with the content removed.
 */
export function changesFromUpdates(updates) {
  const out = [];
  for (const { key, update } of updates || []) {
    const edited = update?.message?.editedMessage?.message;
    if (key?.id && edited) {
      const c = change(key, key.id, 'edit', textOf(edited), toNum(update.messageTimestamp));
      if (c) out.push(c);
    }
    if (key?.id && update?.messageStubType === STUB_REVOKE) {
      const c = change(key, key.id, 'delete', null, 0);
      if (c) out.push(c);
    }
  }
  return out;
}
