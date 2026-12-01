#!/usr/bin/env node
/**
 * Make Baileys announce itself to WhatsApp as the macOS desktop app instead of "web".
 *
 * Why: since late 2026 WhatsApp refuses linked-device logins that announce Platform.WEB
 * with an older WhatsApp Web version ("405 Connection Failure"): numbers loop on
 * "Connecting…" and never show a QR code. Baileys 7.0.0-rc14 always announces WEB (for any
 * browser except Android). Announcing MACOS gets a QR code whatever version we send, so
 * linking keeps working even when the version lookup on web.whatsapp.com fails.
 *
 * Runs after every `npm install` / `npm ci` (postinstall). Safe to run again. If a future
 * Baileys changes this code, it only warns: check the gateway log line "WhatsApp client".
 *
 *   node scripts/patch-baileys.mjs          apply (default)
 *   node scripts/patch-baileys.mjs --check  only report; exit 1 if not applied
 */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
export const TARGET = path.join(here, '..', 'node_modules', 'baileys', 'lib', 'Utils', 'validate-connection.js');

const WEB = ': proto.ClientPayload.UserAgent.Platform.WEB,';
const MACOS = ': proto.ClientPayload.UserAgent.Platform.MACOS, // patched by SetuCRM (scripts/patch-baileys.mjs)';

/** @returns {'patched' | 'already' | 'missing' | 'unknown'} */
export function patchState() {
  if (!fs.existsSync(TARGET)) return 'missing';
  const src = fs.readFileSync(TARGET, 'utf8');
  if (src.includes(MACOS)) return 'already';
  return src.includes(WEB) ? 'patched' : 'unknown';   // 'patched' here = can be patched
}

function apply() {
  const state = patchState();
  if (state === 'missing') {
    console.warn(`[patch-baileys] ${TARGET} not found: is baileys installed? Nothing patched.`);
    return;
  }
  if (state === 'already') {
    console.log('[patch-baileys] Baileys already announces macOS. Nothing to do.');
    return;
  }
  if (state === 'unknown') {
    console.warn('[patch-baileys] WARNING: this Baileys version builds its user agent differently; the macOS patch was NOT applied. '
      + 'If numbers do not get a QR code (405), update scripts/patch-baileys.mjs.');
    return;
  }
  const src = fs.readFileSync(TARGET, 'utf8');
  fs.writeFileSync(TARGET, src.replace(WEB, MACOS));
  console.log('[patch-baileys] Baileys now announces macOS instead of web (fixes 405 / no QR code).');
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  if (process.argv.includes('--check')) {
    const state = patchState();
    console.log(`[patch-baileys] ${state === 'already' ? 'applied' : 'NOT applied'} (${state})`);
    process.exit(state === 'already' ? 0 : 1);
  }
  apply();
}
