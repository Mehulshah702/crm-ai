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
