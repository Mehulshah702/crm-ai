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
      // A redirect (http -> https, www -> non-www) turns the POST into a GET and the event is silently lost.
      redirect: 'manual',
      signal: AbortSignal.timeout(30000),
    });
    if (res.status >= 300 && res.status < 400) {
      const err = new Error(`CRM redirected (${res.status}) to ${res.headers.get('location')}. Set CRM_WEBHOOK_URL to that final URL.`);
      err.permanent = true;
      throw err;
    }
    if (!res.ok) {
      const err = new Error(`CRM responded ${res.status}: ${(await res.text()).slice(0, 300)}`);
      // 401 = WEBHOOK_SECRET differs from WALITE_WEBHOOK_SECRET; 404 = wrong URL / stale route cache. Retrying cannot fix these.
      err.permanent = [401, 403, 404, 419].includes(res.status);
      throw err;
    }
  } catch (err) {
    if (err.permanent || attempt >= 5) {
      logger.error({ err: err.message, event: payload.event, url: config.webhookUrl }, 'webhook failed permanently');
      return;
    }
    const wait = Math.min(30000, 1000 * 2 ** attempt);
    logger.warn({ err: err.message, attempt, wait }, 'webhook failed, retrying');
    await new Promise((r) => setTimeout(r, wait));
    return post(payload, attempt + 1);
  }
}

/** Called once at startup: tells you straight away (pm2 logs) whether the CRM accepts our signed webhooks. */
export async function selfTest() {
  const body = JSON.stringify({ event: 'ping', session: '_selftest', sent_at: new Date().toISOString(), data: {} });
  try {
    const res = await fetch(config.webhookUrl, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-WaLite-Signature': sign(body) },
      body,
      redirect: 'manual',
      signal: AbortSignal.timeout(15000),
    });
    if (res.ok) logger.info({ url: config.webhookUrl }, 'webhook self-test OK: CRM accepts signed events');
    else logger.error({ url: config.webhookUrl, status: res.status, body: (await res.text()).slice(0, 200) }, 'webhook self-test FAILED: delivery ticks and customer replies will NOT reach the CRM (401 = secret mismatch, 503 = secret missing in CRM .env, 404 = wrong URL / run php artisan optimize:clear)');
  } catch (err) {
    logger.error({ url: config.webhookUrl, err: err.message }, 'webhook self-test FAILED: cannot reach the CRM');
  }
}

export function sendEvent(session, event, data) {
  const payload = { event, session, sent_at: new Date().toISOString(), data };
  const prev = queues.get(session) || Promise.resolve();
  const next = prev.then(() => post(payload)).catch(() => {});
  queues.set(session, next);
  return next;
}
