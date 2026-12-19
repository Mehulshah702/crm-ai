import 'dotenv/config';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const gatewayDir = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');

const required = (name) => {
  const v = (process.env[name] || '').trim();
  if (!v || v.startsWith('change-me')) {
    console.error(`[config] Missing required env var ${name}. Copy .env.example to .env and fill it in.`);
    process.exit(1);
  }
  return v;
};

const int = (name, def) => {
  const n = parseInt(process.env[name] ?? '', 10);
  return Number.isFinite(n) ? n : def;
};

const bool = (name, def) => {
  const v = (process.env[name] ?? '').trim().toLowerCase();
  if (!v) return def;
  return !['0', 'false', 'off', 'no'].includes(v);
};

export const config = {
  port: int('PORT', 3100),
  host: process.env.HOST || '127.0.0.1',
  apiKey: required('GATEWAY_API_KEY'),
  webhookUrl: required('CRM_WEBHOOK_URL'),
  webhookSecret: required('WEBHOOK_SECRET'),
  dataDir: path.resolve(process.env.DATA_DIR || './data'),
  historyDays: int('HISTORY_DAYS', 30),
  maxMediaMb: int('MAX_MEDIA_MB', 16),
  // Send from disk: SetuCRM may send media.path (a file on this server) instead of the file itself (base64), and
  // the file is then read in small pieces while it is encrypted, never held whole in memory. Only files inside these
  // folders are read (comma-separated absolute paths). Default: SetuCRM's storage folder next to this gateway, and
  // the system temp folder (PHP's uploads).
  mediaPathRoots: (process.env.MEDIA_PATH_ROOTS || [path.join(gatewayDir, '..', 'storage'), os.tmpdir()].join(','))
    .split(',')
    .map((p) => p.trim())
    .filter(Boolean)
    .map((p) => {
      try {
        return fs.realpathSync(path.resolve(p)); // the gateway compares real paths (links resolved)
      } catch {
        return path.resolve(p);
      }
    }),
  // A photo / file download gives up after this long and the message is stored without it.
  mediaTimeoutMs: int('MEDIA_TIMEOUT_SECONDS', 60) * 1000,
  // A session whose incoming-event handler has been busy this long is stuck: the watchdog reconnects it.
  stuckHandlerMs: int('STUCK_HANDLER_SECONDS', 180) * 1000,
  restoreStaggerMs: int('RESTORE_STAGGER_SECONDS', 3) * 1000,
  // Last resort: a clean full restart (logins kept) above this. The memory gate below acts long before.
  maxRssMb: int('MAX_RSS_MB', 2048),
  // Memory gate, "Clean" level (src/memory.js): above MEM_CLEAN_MB the gateway flushes its own caches and runs a full
  // garbage collection. Nothing is refused and no number goes offline. Back to Normal once under MEM_CLEAN_EXIT_MB for
  // MEM_CLEAN_EXIT_SECONDS. 0 = off.
  memCheckMs: int('MEM_CHECK_SECONDS', 15) * 1000,
  memCleanMb: int('MEM_CLEAN_MB', 1200),
  memCleanExitMb: int('MEM_CLEAN_EXIT_MB', 1100),
  memCleanExitMs: int('MEM_CLEAN_EXIT_SECONDS', 300) * 1000,
  // While still above MEM_CLEAN_MB, clean again at most this often.
  memCleanRepeatMs: int('MEM_CLEAN_REPEAT_SECONDS', 300) * 1000,
  // Status report: every N seconds the gateway re-sends every number's current status to SetuCRM, so the CRM never shows
  // a dead number as connected. SetuCRM only changes anything when the status really differs. 0 = off.
  statusReportMs: int('STATUS_REPORT_SECONDS', 600) * 1000,
  // Night reconnect: once a night, at this hour, every connected number gets a fresh connection, one at a time, which
  // frees the memory it built up during the day (each number is offline a few seconds). -1 = off.
  nightReconnectHour: int('NIGHT_RECONNECT_HOUR', 3),
  nightReconnectTz: process.env.NIGHT_RECONNECT_TZ || 'Asia/Kolkata',
  // Only when the gateway uses at least this much memory (MB) at that hour. 0 = every night.
  nightReconnectMinRssMb: int('NIGHT_RECONNECT_MIN_RSS_MB', 0),
  nightReconnectGapMs: int('NIGHT_RECONNECT_GAP_SECONDS', 10) * 1000,
  // One-by-one refresh rules (manager.nightReconnect):
  // a number must be connected again, with its catch-up handled, within this time, or the sequence stops there.
  refreshBackTimeoutMs: int('REFRESH_BACK_TIMEOUT_SECONDS', 60) * 1000,
  // a number that sent something this recently is skipped (never refreshed in the middle of a send).
  refreshQuietMs: int('REFRESH_QUIET_SECONDS', 20) * 1000,
  // a number linked (QR scanned) or that received its chat history this recently is skipped: a refresh would cut
  // its history import short.
  refreshSkipLinkedMs: int('REFRESH_SKIP_LINKED_HOURS', 6) * 3_600_000,
  // WhatsApp groups (src/groups.js). On: group messages, edits and member changes are passed to SetuCRM (which keeps only
  // the groups an employee shared). Off (GROUPS_ENABLED=0): groups are dropped before they are decrypted, as in the
  // gateway before this was added; the group list, group sending and the other routes keep working.
  groupsEnabled: bool('GROUPS_ENABLED', true),
  // A group's name and members are sent to SetuCRM at most this often (plus whenever they change).
  groupMetaMs: int('GROUP_META_HOURS', 6) * 3_600_000,
  // How many recent group photos / files stay downloadable (SetuCRM fetches a file only for a shared group, right away).
  groupMediaKeep: int('GROUP_MEDIA_KEEP', 400),
  logLevel: process.env.LOG_LEVEL || 'info',
  browserName: process.env.BROWSER_NAME || 'SetuCRM',
};

export const sessionsDir = path.join(config.dataDir, 'sessions');
export const mediaDir = path.join(config.dataDir, 'media');
export const outboxDir = path.join(config.dataDir, 'outbox');
export const stateFile = path.join(config.dataDir, 'sessions.json');
export const lockFile = path.join(config.dataDir, 'gateway.lock');
