import 'dotenv/config';
import path from 'node:path';

const required = (name) => {
  const v = process.env[name];
  if (!v) {
    console.error(`[config] Missing required env var ${name}. Copy .env.example to .env and fill it in.`);
    process.exit(1);
  }
  return v;
};

export const config = {
  port: parseInt(process.env.PORT || '3100', 10),
  host: process.env.HOST || '127.0.0.1',
  apiKey: required('GATEWAY_API_KEY'),
  webhookUrl: required('CRM_WEBHOOK_URL'),
  webhookSecret: required('WEBHOOK_SECRET'),
  dataDir: path.resolve(process.env.DATA_DIR || './data'),
  historyDays: parseInt(process.env.HISTORY_DAYS || '30', 10),
  maxMediaMb: parseInt(process.env.MAX_MEDIA_MB || '16', 10),
  logLevel: process.env.LOG_LEVEL || 'info',
  browserName: process.env.BROWSER_NAME || 'SetuCRM',
};

export const sessionsDir = path.join(config.dataDir, 'sessions');
export const mediaDir = path.join(config.dataDir, 'media');
