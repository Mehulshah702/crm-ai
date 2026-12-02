import 'dotenv/config';
import path from 'node:path';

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

export const config = {
  port: int('PORT', 3100),
  host: process.env.HOST || '127.0.0.1',
  apiKey: required('GATEWAY_API_KEY'),
  webhookUrl: required('CRM_WEBHOOK_URL'),
  webhookSecret: required('WEBHOOK_SECRET'),
  dataDir: path.resolve(process.env.DATA_DIR || './data'),
  historyDays: int('HISTORY_DAYS', 30),
  maxMediaMb: int('MAX_MEDIA_MB', 16),
  // A photo / file download gives up after this long and the message is stored without it.
  mediaTimeoutMs: int('MEDIA_TIMEOUT_SECONDS', 60) * 1000,
  // A session whose incoming-event handler has been busy this long is stuck: the watchdog reconnects it.
  stuckHandlerMs: int('STUCK_HANDLER_SECONDS', 180) * 1000,
  mediaRetentionDays: int('MEDIA_RETENTION_DAYS', 7),
  restoreStaggerMs: int('RESTORE_STAGGER_SECONDS', 3) * 1000,
  maxRssMb: int('MAX_RSS_MB', 900),
  logLevel: process.env.LOG_LEVEL || 'info',
  browserName: process.env.BROWSER_NAME || 'SetuCRM',
};

export const sessionsDir = path.join(config.dataDir, 'sessions');
export const mediaDir = path.join(config.dataDir, 'media');
export const outboxDir = path.join(config.dataDir, 'outbox');
export const stateFile = path.join(config.dataDir, 'sessions.json');
export const lockFile = path.join(config.dataDir, 'gateway.lock');
