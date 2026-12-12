import v8 from 'node:v8';
import vm from 'node:vm';
import { config } from './config.js';
import { logger } from './logger.js';
import { sendEvent } from './outbox.js';

/**
 * Memory gate, "Clean" level only (spec of 11 Dec 2026, Change 1, as agreed: no Slow level, no pause of history or
 * catch-up, no daytime refresh).
 *
 *   Normal  under MEM_CLEAN_MB (1200)        nothing
 *   Clean   at MEM_CLEAN_MB                  flush the gateway's own caches (Session.flushCaches) and run a full
 *                                            garbage collection. Nothing is refused, no number goes offline.
 *                                            Back to Normal once under MEM_CLEAN_EXIT_MB (1100) for 5 minutes.
 *   Restart at MAX_RSS_MB (2048)             unchanged last resort (manager.startTimers)
 *
 * Every level change is logged with memory before and after, and sent to SetuCRM as a "gateway_memory" event
 * (SetuCRM turns it into the walite.gateway.memory webhook).
 */

const mb = (n) => Math.round(n / 1048576);

/** A full garbage collection. Node started without --expose-gc (watchdog script, systemd) gets it switched on here. */
function getGc() {
  if (typeof globalThis.gc === 'function') return globalThis.gc;
  try {
    v8.setFlagsFromString('--expose-gc');
    return vm.runInNewContext('gc');
  } catch {
    return null;
  }
}

export function memoryNow() {
  const m = process.memoryUsage();
  return { rss_mb: mb(m.rss), heap_used_mb: mb(m.heapUsed), external_mb: mb(m.external), array_buffers_mb: mb(m.arrayBuffers) };
}

export class MemoryGate {
  constructor(manager) {
    this.manager = manager;
    this.level = 'normal';
    this.levelSince = Date.now();
    this.belowExitSince = null;
    this.lastCleanAt = 0;
    this.lastClean = null; // shown on /health
    this.gc = getGc();
  }

  info() {
    return {
      memory_level: this.level,
      level_since: new Date(this.levelSince).toISOString(),
      ...memoryNow(),
      clean_at_mb: config.memCleanMb,
      last_clean: this.lastClean,
      gc_available: !!this.gc,
    };
  }

  start() {
    if (config.memCleanMb <= 0 || config.memCheckMs <= 0) {
      logger.info('memory gate off (MEM_CLEAN_MB=0)');
      return;
    }
    if (!this.gc) logger.warn('memory gate: garbage collection not available, Clean only flushes caches');
    setInterval(() => {
      try {
        this.check();
      } catch (err) {
        logger.error({ err: err.message }, 'memory gate check failed');
      }
    }, config.memCheckMs).unref();
  }

  check(now = Date.now()) {
    if (this.manager.shuttingDown) return;
    const rss = memoryNow().rss_mb;
    if (this.level === 'normal') {
      if (rss >= config.memCleanMb) {
        this.setLevel('clean', rss);
        this.clean('entered Clean');
      }
      return;
    }
    // Clean
    if (rss >= config.memCleanMb && now - this.lastCleanAt >= config.memCleanRepeatMs) this.clean('still above Clean');
    if (rss < config.memCleanExitMb) {
      this.belowExitSince ??= now;
      if (now - this.belowExitSince >= config.memCleanExitMs) this.setLevel('normal', rss);
    } else {
      this.belowExitSince = null;
    }
  }

  setLevel(level, rssBefore) {
    const from = this.level;
    this.level = level;
    this.levelSince = Date.now();
    this.belowExitSince = null;
    logger.warn({ from, to: level, rssMb: rssBefore }, 'memory level changed');
    sendEvent('_gateway', 'gateway_memory', { from, to: level, at: new Date().toISOString(), ...memoryNow() });
  }

  /** Flush every number's caches, then a full garbage collection. Logs how much was freed. */
  clean(why) {
    const before = memoryNow();
    let entries = 0;
    for (const s of this.manager.sessions.values()) {
      try {
        entries += s.flushCaches();
      } catch (err) {
        logger.error({ session: s.id, err: err.message }, 'cache flush failed');
      }
    }
    if (this.gc) {
      try {
        this.gc();
      } catch (err) {
        logger.error({ err: err.message }, 'garbage collection failed');
      }
    }
    const after = memoryNow();
    this.lastCleanAt = Date.now();
    this.lastClean = { at: new Date().toISOString(), why, entries_removed: entries, rss_before_mb: before.rss_mb, rss_after_mb: after.rss_mb, freed_mb: before.rss_mb - after.rss_mb };
    logger.warn(this.lastClean, 'memory clean done');
  }
}
