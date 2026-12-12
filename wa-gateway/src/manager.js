import fs from 'node:fs';
import path from 'node:path';
import { fetchLatestBaileysVersion, fetchLatestWaWebVersion } from 'baileys';
import { hasSavedLogin } from './auth-state.js';
import { config, mediaDir, sessionsDir, stateFile } from './config.js';
import { logger } from './logger.js';
import { sendEvent } from './outbox.js';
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
    // Numbers restore() has yet to start after a restart. They stay on the saved list (sessions.json) until started,
    // so a second restart during start-up still knows them (9 Dec 2026: a restart during start-up turned 28 into 4).
    this.pendingRestore = new Set();
    this.restoring = false;
    fs.mkdirSync(sessionsDir, { recursive: true });
    fs.mkdirSync(mediaDir, { recursive: true });
  }

  get(id, create = false) {
    let s = this.sessions.get(id);
    if (!s && create) {
      s = new Session(id, this);
      this.sessions.set(id, s);
      // Loaded now (by restore, or because someone clicked Start / Reconnect / Stop first): from here its own
      // wantRunning decides whether it is on the saved list, and restore() leaves it alone.
      this.pendingRestore.delete(id);
    }
    return s || null;
  }

  /**
   * The session, also when it is not loaded yet but has a saved login (right after a restart, before restore()
   * reached it): it is loaded from that login, like Start does. Null when there is neither.
   */
  getOrLoad(id) {
    const s = this.get(id);
    if (s) return s;
    return isValidSessionId(id) && hasSavedLogin(path.join(sessionsDir, id)) ? this.get(id, true) : null;
  }

  list() {
    return [...this.sessions.values()].map((s) => s.info());
  }

  /** Remember which sessions should be running, so a restart brings them back. */
  saveDesired() {
    if (this.shuttingDown) return;
    const ids = [...this.sessions.values()].filter((s) => s.wantRunning).map((s) => s.id);
    // Not started yet but still wanted. A number leaves the list only through its own session: stop, logout, QR
    // timeout, ban (they set wantRunning = false).
    for (const id of this.pendingRestore) if (!this.sessions.has(id)) ids.push(id);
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
    // Every number to bring back is pending until it is started: saveDesired() keeps writing all of them, so a restart
    // in the middle of this loop loses none.
    for (const id of ids) if (!this.sessions.has(id)) this.pendingRestore.add(id);
    this.restoring = true;
    logger.info({ count: ids.length }, 'restoring sessions');

    // A saved login that is not on the list is not started (stopped on purpose, or lost from the list by an older
    // gateway). Say so in the log, and tell SetuCRM it is not connected, so it never shows such a number as connected.
    if (desired !== null) {
      for (const id of dirs.filter((d) => !ids.includes(d) && !this.sessions.has(d))) {
        logger.warn({ session: id }, 'not restored: has a saved login but is not on the saved list (click Reconnect to start it)');
        sendEvent(id, 'connection', {
          status: 'stopped',
          at: new Date().toISOString(),
          last_disconnected_at: null,
          phone: null,
          name: null,
          code: null,
          reason: 'not restored after gateway restart',
          hint: 'Not started after the gateway restart. Click Reconnect to start it.',
          report: true,
        });
      }
    }

    try {
      for (const id of ids) {
        if (this.shuttingDown) return;
        // Skipped when it was loaded meanwhile (Start, Reconnect, Stop or Logout clicked first): that already decided.
        if (!this.pendingRestore.has(id)) continue;
        this.get(id, true)
          .start()
          .catch((err) => logger.error({ session: id, err: err.message }, 'restore failed'));
        await new Promise((r) => setTimeout(r, config.restoreStaggerMs));
      }
    } finally {
      this.restoring = false;
    }
    this.saveDesired();
    // Right after start-up: every number's status to SetuCRM (see reportAll).
    this.reportAll();
  }

  /**
   * Status report: send every loaded number's current status to SetuCRM. Right after start-up and every
   * STATUS_REPORT_SECONDS, so the CRM never shows a dead number as connected. SetuCRM changes nothing when the status
   * it has is the same (MessageIngestor::connection), so "connected since" keeps its real time.
   */
  reportAll() {
    if (this.shuttingDown) return;
    for (const s of this.sessions.values()) {
      try {
        s.report();
      } catch (err) {
        logger.error({ session: s.id, err: err.message }, 'status report failed');
      }
    }
  }

  startTimers() {
    // Session watchdog
    setInterval(() => {
      for (const s of this.sessions.values()) s.watchdog().catch((err) => logger.error({ session: s.id, err: err.message }, 'watchdog failed'));
    }, 60_000).unref();

    // Status report to SetuCRM (see reportAll). Not while restore() is still starting numbers: it reports at its end.
    if (config.statusReportMs > 0) {
      setInterval(() => {
        if (!this.restoring) this.reportAll();
      }, config.statusReportMs).unref();
    }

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
    const skipped = {}; // number -> why it was left alone
    let stoppedAt = null;
    logger.info({ rssMb: rssBefore }, 'night reconnect: starting');
    try {
      // Busiest first: one process cannot measure memory per number, so messages handled since its last refresh
      // stand in for it. Only numbers that are up; the rest have their own repair.
      const order = [...this.sessions.values()]
        .filter((s) => s.wantRunning && s.status === 'connected')
        .sort((a, b) => b.handledSinceRefresh - a.handledSinceRefresh);
      for (const s of order) {
        if (this.shuttingDown) break;
        // Strictly one at a time: the previous number is fully back (refresh waited for it) before this one starts.
        const blocker = s.refreshBlocker();
        if (blocker) {
          skipped[s.id] = blocker;
          logger.info({ session: s.id, why: blocker }, 'night reconnect: number skipped');
          continue;
        }
        const ok = await s.refresh().catch((err) => {
          logger.error({ session: s.id, err: err.message }, 'night reconnect of a number failed');
          return false;
        });
        if (!ok) {
          // A number that does not come back stops the sequence: the normal reconnect keeps trying that one number,
          // the others are not touched, and SetuCRM hears of it through the number's own status change.
          notBack.push(s.id);
          stoppedAt = s.id;
          logger.error({ session: s.id, waitedS: Math.round(config.refreshBackTimeoutMs / 1000) }, 'night reconnect: number not back in time, sequence stopped');
          break;
        }
        reconnected++;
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
      stopped_at: stoppedAt,
      left_alone: skipped,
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
