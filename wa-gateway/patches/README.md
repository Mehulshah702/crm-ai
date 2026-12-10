# Patches to node_modules

Applied automatically by `patch-package` on every `npm install` / `npm ci`
(the `postinstall` script). `npm run check:patch` tells you if it is in place.

## baileys+7.0.0-rc14.patch: never NACK a WhatsApp Status

**Problem.** When a number cannot decrypt a Status post (`status@broadcast`),
Baileys answers WhatsApp with an *error* ack (NACK, `messages-recv.js`).
WhatsApp then redelivers the same Status and, roughly every 50 minutes, closes
the connection with `stream errored out` / `Stream Errored (ack)` (code 500).
The gateway reconnects, the same Status comes back, and the loop repeats.
See Baileys issue #2858.

**Fix.** `sendMessageAck` drops the error code for any `message` from
`status@broadcast`, so WhatsApp always gets a plain "received" ack. It never
sends a "read" receipt, so nobody sees the office as having viewed their Status.
Normal chats, groups and sending are not touched.

**When upgrading Baileys.** The patch file is named after the exact version.
After changing the `baileys` version, check whether upstream fixed this; if not,
re-apply the same change and run `npx patch-package baileys` to regenerate it.
`npm install` fails (`--error-on-fail`) if the patch no longer applies.

**Since 10 Dec 2026 this patch is what makes ignoring Status safe.** The gateway
ignores `status@broadcast` again (`shouldIgnoreJid` in `src/session.js`), so
contacts' Status posts are acked and dropped without being decrypted (they used
to fill memory). Baileys answers an ignored message with a NACK; this patch turns
it into a plain ack. Without the patch, numbers drop every ~50 minutes again.

## baileys+7.0.0-rc14.patch: media downloads pass on errors and close

**Problem.** `downloadEncryptedContent` (`Utils/messages-media.js`) joins the HTTP
download to the decryption with `pipe()`, which passes on neither errors nor
closing. A connection that dropped mid-download threw an unhandled `error`, and a
download the gateway gave up on (`MEDIA_TIMEOUT_SECONDS`) kept its connection open.

**Fix.** Download errors are passed on to the reader (the gateway marks the file
`download_failed`), and the connection is closed when the reader stops.
