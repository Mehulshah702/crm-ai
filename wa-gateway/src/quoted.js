import { getContentType, normalizeMessageContent } from 'baileys';

const QUOTED_TYPE = { imageMessage: 'image', videoMessage: 'video', audioMessage: 'audio', documentMessage: 'document', stickerMessage: 'sticker' };

/**
 * "This message answers that one" (a swipe-reply): which message, who wrote it, and what it said, in the shape SetuCRM
 * stores (quoted: { id, participant, type, text }). undefined when the message is not a reply.
 * Brought back from the gateway that ran before 1 Dec 2026; the new gateway kept only the id (quoted_id).
 */
export function quotedOf(ctx) {
  if (!ctx?.stanzaId) return undefined;
  const qm = normalizeMessageContent(ctx.quotedMessage);
  const qt = qm ? getContentType(qm) : null;
  const qi = qt && qm[qt] && typeof qm[qt] === 'object' ? qm[qt] : {};
  return {
    id: ctx.stanzaId,
    participant: ctx.participant || null,
    type: qt ? QUOTED_TYPE[qt] || 'text' : null,
    text: qt === 'conversation' ? qm.conversation : qi.text || qi.caption || qi.fileName || null,
  };
}
