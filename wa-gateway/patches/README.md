# Patches to node_modules

Applied automatically by `patch-package` on every `npm install` / `npm ci`
(the `postinstall` script). `npm run check` tells you if it is in place.

## baileys+7.2.1.patch: never NACK a WhatsApp Status

**Problem.** The gateway ignores WhatsApp Status (`status@broadcast`,
`shouldIgnoreJid` in `src/session.js`), so contacts' Status posts are dropped
before they are decrypted (they used to fill memory). Baileys answers an
ignored message with an *error* ack (NACK, `Socket/messages-recv.js`).
WhatsApp then redelivers the same Status and, roughly every 50 minutes, closes
the connection with `Stream Errored (ack)` (code 500). See Baileys issue #2858.

**Fix.** `sendMessageAck` drops the error code for any `message` from
`status@broadcast` and for any `<status>` stanza, so WhatsApp always gets a
plain "received" ack. It never sends a "read" receipt, so nobody sees the
office as having viewed their Status. Normal chats, groups and sending are not
touched. **Without this patch, numbers drop every ~50 minutes again.**

## History

- **rc14 (until 11 Dec 2026)** needed two more fixes that Baileys 7.x now has
  itself: a handler for `<status>` stanzas (`handleStatus`; the gateway had its
  own in `src/session.js`, removed with the upgrade) and media downloads
  passing on connection errors (`pipeline` in `downloadEncryptedContent`).
- **7.2.1** reads the login files rc14 wrote (session records in the
  libsignal 6.x JSON shape) and keeps writing that shape, so going back to rc14
  stays possible. Tested 11 Dec 2026: sessions started on rc14 continued on
  7.2.1 in both directions, and back on rc14.

**When upgrading Baileys.** The patch file is named after the exact version.
After changing the `baileys` version, check whether upstream stopped NACKing
ignored Status; if not, re-apply the same change and run
`npx patch-package baileys` to regenerate it. `npm install` fails
(`--error-on-fail`) if the patch no longer applies. Also check that login
files from the old version still work (see the 11 Dec test above).
