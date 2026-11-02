import crypto from 'node:crypto';
import { config } from './config.js';
import { logger } from './logger.js';

/**
 * Sends events to SetuCRM. Each request body is signed with HMAC-SHA256
 * (header X-WaLite-Signature) so the CRM can reject anything not from us.
 * Events are queued per session so they arrive in order, and retried with backoff.
 */
const queues = new Map(); // session -> Promise chain

const sign = (body) => crypto.createHmac('sha256', config.webhookSecret).update(body).digest('hex');

async function post(payload, attempt = 1) {
  const body = JSON.stringify(payload);
  try {
    const res = await fetch(config.webhookUrl, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-WaLite-Signature': sign(body),
      },
      body,
      signal: AbortSignal.timeout(30000),
    });
    if (!res.ok) throw new Error(`CRM responded ${res.status}: ${(await res.text()).slice(0, 300)}`);
  } catch (err) {
    if (attempt >= 5) {
      logger.error({ err: err.message, event: payload.event }, 'webhook failed permanently');
      return;
    }
    const wait = Math.min(30000, 1000 * 2 ** attempt);
    logger.warn({ err: err.message, attempt, wait }, 'webhook failed, retrying');
    await new Promise((r) => setTimeout(r, wait));
    return post(payload, attempt + 1);
  }
}

export function sendEvent(session, event, data) {
  const payload = { event, session, sent_at: new Date().toISOString(), data };
  const prev = queues.get(session) || Promise.resolve();
  const next = prev.then(() => post(payload)).catch(() => {});
  queues.set(session, next);
  return next;
}
