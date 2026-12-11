import fs from 'node:fs';
import fsp from 'node:fs/promises';
import path from 'node:path';
import { BufferJSON, initAuthCreds, proto } from 'baileys';
import { logger } from './logger.js';

/**
 * Crash-safe replacement for Baileys' useMultiFileAuthState.
 *
 * Same folder layout and file names (creds.json, <type>-<id>.json), so logins
 * saved by the old gateway keep working. Differences that stop "bad session"
 * disconnects after a crash, reboot or full disk:
 *   - every write goes to a temp file first, then an atomic rename
 *     (a half-written creds.json can no longer happen)
 *   - writes to the same file are serialised
 *   - the last good creds.json is kept as creds.json.bak and restored
 *     automatically if creds.json is unreadable
 */
const fixFileName = (file) => file?.replace(/\//g, '__')?.replace(/:/g, '-');

export async function useSafeAuthState(folder) {
  await fsp.mkdir(folder, { recursive: true });
  const chains = new Map(); // file -> promise chain, only while that file has a read/write in progress
  const pending = new Set();

  const serial = (file, fn) => {
    const prev = chains.get(file) || Promise.resolve();
    const next = prev.then(fn, fn);
    const tail = next.catch(() => {});
    chains.set(file, tail);
    pending.add(next);
    next
      .finally(() => {
        pending.delete(next);
        // 10 Dec 2026: forget the file once its last queued job is done. Before, every key file ever touched kept an
        // entry here until the number reconnected, so memory grew all day with every contact (one of the causes of
        // the 900 MB restarts). A newer job for the same file replaces `tail`, so its entry is kept until it is done.
        if (chains.get(file) === tail) chains.delete(file);
      })
      .catch(() => {});
    return next;
  };

  const full = (file) => path.join(folder, fixFileName(file));

  const atomicWrite = async (file, text) => {
    const target = full(file);
    const tmp = `${target}.${process.pid}.tmp`;
    const fh = await fsp.open(tmp, 'w');
    try {
      await fh.writeFile(text);
      await fh.sync();
    } finally {
      await fh.close();
    }
    await fsp.rename(tmp, target);
  };

  const writeData = (data, file) =>
    serial(file, () => atomicWrite(file, JSON.stringify(data, BufferJSON.replacer))).catch((err) =>
      logger.error({ err: err.message, file, folder }, 'auth write failed (disk full or no permission?)'),
    );

  const readJson = async (p) => JSON.parse(await fsp.readFile(p, 'utf8'), BufferJSON.reviver);

  const readData = (file) =>
    serial(file, async () => {
      try {
        return await readJson(full(file));
      } catch {
        return null;
      }
    });

  const removeData = (file) => serial(file, () => fsp.unlink(full(file)).catch(() => {}));

  /**
   * Every stored key of one type, as { id, file }. File names are `${type}-${id}.json` with fixFileName applied; only
   * two id spaces contain the characters it changes: sender-key ids hold "::" (stored "--") and app-state-sync-key ids
   * are base64 with "/" (stored "__"). sender-key-memory files share the "sender-key-" prefix and are not sender keys.
   */
  async function* filesOfType(type) {
    const prefix = `${fixFileName(type)}-`;
    const others = ['sender-key-memory'].filter((t) => t !== type && t.startsWith(`${type}-`)).map((t) => `${fixFileName(t)}-`);
    for (const name of await fsp.readdir(folder).catch(() => [])) {
      if (!name.startsWith(prefix) || !name.endsWith('.json') || others.some((p) => name.startsWith(p))) continue;
      let id = name.slice(prefix.length, -'.json'.length);
      if (type === 'sender-key') id = id.replace(/--/g, '::');
      else if (type === 'app-state-sync-key') id = id.replace(/__/g, '/');
      yield { id, file: `${type}-${id}.json` };
    }
  }

  // ---- load creds, falling back to the backup copy ----
  let creds = null;
  let restoredFromBackup = false;
  const credsPath = full('creds.json');
  const backupPath = `${credsPath}.bak`;
  try {
    creds = await readJson(credsPath);
  } catch (err) {
    if (fs.existsSync(credsPath)) logger.warn({ folder, err: err.message }, 'creds.json unreadable, trying backup');
    try {
      creds = await readJson(backupPath);
      restoredFromBackup = true;
      await atomicWrite('creds.json', JSON.stringify(creds, BufferJSON.replacer));
      logger.warn({ folder }, 'creds restored from creds.json.bak');
    } catch {
      creds = null;
    }
  }
  if (!creds) creds = initAuthCreds();

  let lastBackupAt = 0;
  const saveCreds = () =>
    serial('creds.json', async () => {
      const text = JSON.stringify(creds, BufferJSON.replacer);
      await atomicWrite('creds.json', text);
      // keep a backup of a registered login, at most once a minute
      if ((creds.registered || creds.me?.id) && Date.now() - lastBackupAt > 60_000) {
        lastBackupAt = Date.now();
        const tmp = `${backupPath}.tmp`;
        await fsp.writeFile(tmp, text);
        await fsp.rename(tmp, backupPath);
      }
    }).catch((err) => logger.error({ err: err.message, folder }, 'saving creds failed'));

  return {
    restoredFromBackup,
    state: {
      creds,
      keys: {
        get: async (type, ids) => {
          const data = {};
          await Promise.all(
            ids.map(async (id) => {
              let value = await readData(`${type}-${id}.json`);
              if (type === 'app-state-sync-key' && value) value = proto.Message.AppStateSyncKeyData.fromObject(value);
              data[id] = value;
            }),
          );
          return data;
        },
        set: async (data) => {
          const tasks = [];
          for (const category in data) {
            for (const id in data[category]) {
              const value = data[category][id];
              const file = `${category}-${id}.json`;
              tasks.push(value ? writeData(value, file) : removeData(file));
            }
          }
          await Promise.all(tasks);
        },
        // Baileys 7.x enumerates stored keys: to rebuild the device list of contacts from before 7.x (their sessions
        // are the only record of which devices exist) and to clean up message secrets. Without these it falls back
        // to each contact's main phone only. Same rules as Baileys' own useMultiFileAuthState.
        list: async function* (type) {
          for await (const { id, file } of filesOfType(type)) {
            let value = await readData(file);
            if (type === 'app-state-sync-key' && value) value = proto.Message.AppStateSyncKeyData.fromObject(value);
            if (value !== null && value !== undefined) yield [id, value];
          }
        },
        listIds: async function* (type) {
          for await (const { id } of filesOfType(type)) yield id;
        },
      },
    },
    saveCreds,
    /** wait until every queued write is on disk */
    flush: async () => {
      while (pending.size) await Promise.allSettled([...pending]);
    },
  };
}

export async function wipeAuth(folder) {
  await fsp.rm(folder, { recursive: true, force: true });
}

export function hasSavedLogin(folder) {
  for (const f of ['creds.json', 'creds.json.bak']) {
    try {
      const c = JSON.parse(fs.readFileSync(path.join(folder, f), 'utf8'));
      if (c?.registered || c?.me?.id) return true;
    } catch {
      /* try next */
    }
  }
  return false;
}
