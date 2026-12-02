/**
 * Give up on a promise after `ms`. Used around every WhatsApp call made while handling incoming events:
 * one call that never answers (a media re-upload the phone never sends, a LID lookup) would otherwise
 * hold the session's event queue for good, and the number would look "connected" but receive nothing.
 */
export function withTimeout(promise, ms, what) {
  let timer;
  const limit = new Promise((_, reject) => {
    timer = setTimeout(() => reject(Object.assign(new Error(`${what} timed out after ${Math.round(ms / 1000)}s`), { status: 504 })), ms);
  });
  return Promise.race([promise, limit]).finally(() => clearTimeout(timer));
}
