import fs from 'node:fs';
import path from 'node:path';
import { fetchLatestBaileysVersion, fetchLatestWaWebVersion } from 'baileys';
import { hasSavedLogin } from './auth-state.js';
import { config, mediaDir, sessionsDir, stateFile } from './config.js';
import { logger } from './logger.js';
import { Session } from './session.js';

const ID_RE = /^[A-Za-z0-9_-]{1,64}$/;
export const isValidSessionId = (id) => ID_RE.test(String(id || ''));
const rssMb = () => Math.round(process.memoryUsage().rss / 1048576);

/** Today's date and the hour in a time zone, e.g. { day: '2026-12-10', hour: 3 }. Throws on an unknown zone. */
export function localClock(timeZone, now = new Date()) {
  const day = new Intl.DateTimeFormat('en-CA', { timeZone, year: 'numeric', month: '2-digit', day: '2-digit' }).format(now);
  const hour = Number(new Intl.DateTimeFormat('en-GB', { timeZone, hour: 'numeric', hourCycle: 'h23' }).format(now));
  return { day, hour };
}

class Manager {
  constructor() {
    this.sessions = new Map();
    this.waVersion = undefined; // undefined = Baileys' bundled version
    this.versionCheckedAt = null;
    this.shuttingDown = false;
    this.nightRunning = false;
    this.lastNight = { day: null }; // last night reconnect, shown on /health
    fs.mkdirSync(sessionsDir, { recursive: true });
    fs.mkdirSync(mediaDir, { recursive: true });
  }

  get(id, create = false) {
    let s = this.sessions.get(id);
    if (!s && create) {
      s = new Session(id, this);
      this.sessions.set(id, s);
    }
    return s || null;
  }

  list() {
    return [...this.sessions.values()].map((s) => s.info());
  }

  /** Remember which sessions should be running, so a restart brings them back. */
  saveDesired() {
    if (this.shuttingDown) return;
    const ids = [...this.sessions.values()].filter((s) => s.wantRunning).map((s) => s.id);
    try {
      fs.writeFileSync(`${stateFile}.tmp`, JSON.stringify({ running: ids, saved_at: new Date().toISOString() }));
      fs.renameSync(`${stateFile}.tmp`, stateFile);
    } catch (err) {
      logger.error({ err: err.message }, 'could not save sessions.json');
    }
  }

  readDesired() {
    try {
      return JSON.parse(fs.readFileSync(stateFile, 'utf8')).running || [];
    } catch {
      return null; // first run of v2: fall back to "every folder with a login"
    }
  }

 async refreshVersion() {
    let result = null;
    try {
      // live version from web.whatsapp.com (same source as the purchase gateway)
      result = await fetchLatestWaWebVersion();
      if (!Array.isArray(result?.version) || result.version.length !== 3) result = null;
    } catch (err) {
      logger.warn({ err: err.message }, 'web.whatsapp.com version lookup failed, trying Baileys list');
    }
    try {
      if (!result) result = await fetchLatestBaileysVersion();
      const { version, isLatest } = result;
      if (Array.isArray(version) && version.length === 3) {
        const changed = String(version) !== String(this.waVersion);
        this.waVersion = version;
        this.versionCheckedAt = new Date().toISOString();
        if (changed) logger.info({ version: version.join('.'), isLatest }, 'using WhatsApp Web version');
      }
    } catch (err) {
      logger.warn({ err: err.message }, 'could not fetch latest WhatsApp Web version, keeping current');
    }
  }

  /** Bring back every session that was running before the restart, a few seconds apart. */
  async restore() {
    const dirs = fs.readdirSync(sessionsDir).filter((d) => isValidSessionId(d) && hasSavedLogin(path.join(sessionsDir, d)));
    const desired = this.readDesired();
    const ids = desired === null ? dirs : desired.filter((id) => dirs.includes(id));
    logger.info({ count: ids.length }, 'restoring sessions');
    for (const id of ids) {
      if (this.shuttingDown) return;
      this.get(id, true)
        .start()
        .catch((err) => logger.error({ session: id, err: err.message }, 'restore failed'));
      await new Promise((r) => setTimeout(r, config.restoreStaggerMs));
    }
    this.saveDesired();
  }

  startTimers() {
    // Session watchdog
    setInterval(() => {
      for (const s of this.sessions.values()) s.watchdog().catch((err) => logger.error({ session: s.id, err: err.message }, 'watchdog failed'));
    }, 60_000).unref();

    // WhatsApp Web version: an outdated version is a common reason for ALL numbers dropping at once.
    setInterval(() => this.refreshVersion(), 6 * 3_600_000).unref();

    // Memory guard: restart cleanly (logins are kept) instead of being killed by the OS.
    if (config.maxRssMb > 0) {
      setInterval(() => {
        const rss = Math.round(process.memoryUsage().rss / 1048576);
        if (rss > config.maxRssMb) {
          logger.error({ rssMb: rss, limitMb: config.maxRssMb }, 'memory limit reached, restarting gracefully');
          process.emit('SIGTERM');
        }
      }, 60_000).unref();
    }

    // Night reconnect: frees the memory the connections built up during the day (see nightReconnect).
    if (config.nightReconnectHour >= 0) {
      try {
        localClock(config.nightReconnectTz); // fail now, loudly, on a wrong time zone name
        setInterval(() => {
          const { day, hour } = localClock(config.nightReconnectTz);
          // Not on a gateway that has just started: its connections are fresh anyway.
          if (hour !== config.nightReconnectHour || this.lastNight.day === day || process.uptime() < 3600) return;
          this.lastNight.day = day;
          this.nightReconnect().catch((err) => logger.error({ err: err.message }, 'night reconnect failed'));
        }, 60_000).unref();
      } catch (err) {
        logger.error({ err: err.message, tz: config.nightReconnectTz }, 'NIGHT_RECONNECT_TZ is not a time zone, night reconnect is off');
      }
    }

    // No media cleanup: SetuCRM keeps no copy of received files. This folder is their only home, so nothing
    // here is deleted automatically (a purged number's folder is removed by DELETE /sessions/:id/media).
  }

  /**
   * Give every connected number a fresh connection, one at a time, a few seconds apart. Each is offline only a few
   * seconds (same login, no QR; WhatsApp delivers what arrived meanwhile); the others stay online. Frees what the
   * connections held in memory (Baileys' own caches included). Runs once a night, see startTimers.
   */
  async nightReconnect() {
    if (this.nightRunning || this.shuttingDown) return;
    const rssBefore = rssMb();
    if (config.nightReconnectMinRssMb > 0 && rssBefore < config.nightReconnectMinRssMb) {
      logger.info({ rssMb: rssBefore, minMb: config.nightReconnectMinRssMb }, 'night reconnect: memory is low, skipped');
      Object.assign(this.lastNight, { at: new Date().toISOString(), skipped: true, rss_before_mb: rssBefore });
      return;
    }
    this.nightRunning = true;
    const started = Date.now();
    let reconnected = 0;
    const notBack = [];
    logger.info({ rssMb: rssBefore }, 'night reconnect: starting');
    try {
      for (const s of [...this.sessions.values()]) {
        if (this.shuttingDown) break;
        if (!s.wantRunning || s.status !== 'connected') continue; // only numbers that are up; the rest have their own repair
        const ok = await s.refresh().catch((err) => {
          logger.error({ session: s.id, err: err.message }, 'night reconnect of a number failed');
          return false;
        });
        if (ok) reconnected++;
        else notBack.push(s.id);
        await new Promise((r) => setTimeout(r, config.nightReconnectGapMs));
      }
    } finally {
      this.nightRunning = false;
    }
    const result = {
      at: new Date().toISOString(),
      skipped: false,
      reconnected,
      not_back_yet: notBack,
      minutes: Math.round((Date.now() - started) / 6000) / 10,
      rss_before_mb: rssBefore,
      rss_after_mb: rssMb(), // may keep falling for a while: Node returns freed memory to the server slowly
    };
    Object.assign(this.lastNight, result);
    logger.info(result, 'night reconnect: finished');
  }

  async stopAll() {
    this.shuttingDown = true;
    await Promise.allSettled([...this.sessions.values()].map((s) => s.stop({ keepDesired: true })));
  }
}

export const manager = new Manager();
