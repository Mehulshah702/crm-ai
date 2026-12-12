import crypto from 'node:crypto';
import { createWriteStream } from 'node:fs';
import fs from 'node:fs/promises';
import path from 'node:path';
import { Transform } from 'node:stream';
import { pipeline } from 'node:stream/promises';
import { mediaDir } from './config.js';

/**
 * Files live in DATA_DIR/media/<session id>/. This folder is the ONLY copy of every photo, voice note and
 * document of a number (SetuCRM keeps a reference, not a file), so a file must never exist twice here either:
 *   - a file a customer sends is named after the message (receivedFileName), one file per message;
 *   - a file we send is named after its content (sentFileName), so the same file sent to many customers is one file.
 */

const EXT = {
  'image/jpeg': 'jpg', 'image/png': 'png', 'image/webp': 'webp', 'image/gif': 'gif',
  'video/mp4': 'mp4', 'video/3gpp': '3gp', 'audio/ogg': 'ogg', 'audio/mpeg': 'mp3', 'audio/mp4': 'm4a',
  'audio/aac': 'aac', 'application/pdf': 'pdf', 'text/plain': 'txt', 'text/csv': 'csv',
  'application/zip': 'zip', 'application/msword': 'doc', 'application/vnd.ms-excel': 'xls',
  'application/vnd.openxmlformats-officedocument.wordprocessingml.document': 'docx',
  'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet': 'xlsx',
  'application/vnd.openxmlformats-officedocument.presentationml.presentation': 'pptx',
};

export const extFor = (mime, name) => {
  const fromName = name && /\.([A-Za-z0-9]{1,8})$/.exec(name)?.[1];
  return (fromName || EXT[(mime || '').split(';')[0].trim()] || 'bin').toLowerCase();
};

/** A file a customer sent: named after the message. */
export const receivedFileName = (sessionId, messageId, mime, name) =>
  `${crypto.createHash('sha1').update(`${sessionId}:${messageId}`).digest('hex').slice(0, 24)}.${extFor(mime, name)}`;

/** A file we sent: named after its content. */
export const sentFileName = (buf, mime, name) => sentFileNameFromHash(crypto.createHash('sha256').update(buf).digest('hex'), mime, name);

export const sentFileNameFromHash = (sha256hex, mime, name) => `${sha256hex.slice(0, 32)}.${extFor(mime, name)}`;

/** sha256 of a file on disk, read in pieces (never whole in memory). */
export async function hashFile(full) {
  const hash = crypto.createHash('sha256');
  for await (const chunk of (await fs.open(full)).createReadStream()) hash.update(chunk);
  return hash.digest('hex');
}

/** Like saveMedia, from a file on disk: copied, never loaded into memory. */
export async function saveMediaFromFile(sessionId, file, source, size, { onlyIfNew = false } = {}) {
  const dir = path.join(mediaDir, sessionId);
  const full = path.join(dir, file);
  await fs.mkdir(dir, { recursive: true });
  if (onlyIfNew) {
    const have = await fs.stat(full).catch(() => null);
    if (have && have.size === size) return;
  }
  const tmp = `${full}.${crypto.randomBytes(4).toString('hex')}.tmp`;
  try {
    await fs.copyFile(source, tmp);
    await fs.rename(tmp, full);
  } catch (err) {
    await fs.rm(tmp, { force: true }).catch(() => {});
    throw err;
  }
}

/**
 * Write a file into this session's media folder. It is written aside and renamed, so a reader (the CRM opening
 * the file) never sees half of it, and a crash leaves no broken file under the real name.
 * onlyIfNew: the name already says what is inside (sentFileName), so a file that is already there is left alone.
 */
export async function saveMedia(sessionId, file, buf, { onlyIfNew = false } = {}) {
  const dir = path.join(mediaDir, sessionId);
  const full = path.join(dir, file);
  await fs.mkdir(dir, { recursive: true });
  if (onlyIfNew) {
    const have = await fs.stat(full).catch(() => null);
    if (have && have.size === buf.length) return;
  }
  const tmp = `${full}.${crypto.randomBytes(4).toString('hex')}.tmp`;
  try {
    await fs.writeFile(tmp, buf);
    await fs.rename(tmp, full);
  } catch (err) {
    await fs.rm(tmp, { force: true }).catch(() => {});
    throw err;
  }
}

/**
 * Same as saveMedia, but writes a download stream piece by piece, so a 16 MB video never sits whole in memory
 * (10 Dec 2026: received files used to be read fully into a Buffer first). Returns the number of bytes written.
 * maxBytes: stop and fail if the file turns out bigger. signal: abort (time limit) stops the download and the write.
 */
export async function saveMediaStream(sessionId, file, stream, { maxBytes = 0, signal } = {}) {
  const dir = path.join(mediaDir, sessionId);
  const full = path.join(dir, file);
  await fs.mkdir(dir, { recursive: true });
  const tmp = `${full}.${crypto.randomBytes(4).toString('hex')}.tmp`;
  let size = 0;
  const count = new Transform({
    transform(chunk, _enc, cb) {
      size += chunk.length;
      if (maxBytes && size > maxBytes) return cb(new Error(`file is larger than ${Math.round(maxBytes / 1048576)} MB`));
      cb(null, chunk);
    },
  });
  try {
    await pipeline(stream, count, createWriteStream(tmp), { signal });
    await fs.rename(tmp, full);
    return size;
  } catch (err) {
    stream.destroy?.();
    await fs.rm(tmp, { force: true }).catch(() => {});
    throw err;
  }
}
