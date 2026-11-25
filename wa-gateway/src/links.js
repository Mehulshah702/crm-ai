/**
 * Link clean-up for outgoing WhatsApp text, so WhatsApp can show a preview card.
 *
 * Baileys only previews links that start with https://, and WhatsApp previews the
 * FIRST link of a message. So a bare web address ("unicropbiochem.com",
 * "www.example.com/page", "youtu.be/x", "wa.me/91…") becomes "https://…".
 *
 * Left exactly as they are:
 *  - links that already start with http:// or https://
 *  - email addresses (info@example.com), prices (Rs.250), quantities (1.5 kg),
 *    file names (brochure.pdf), abbreviations (Pvt.Ltd)
 *  - any message with more than one link (its text is kept as written)
 *
 * A Markdown-style link "[www.example.com](https://www.example.com)" is written the
 * way WhatsApp shows links: just the URL (or "label URL" when the label is other text).
 */

// Domain endings that make a bare word a web address. Longer ones first (co.in before in).
const TLDS = ['co.in', 'co.uk', 'com', 'in', 'net', 'org', 'ca', 'io', 'info', 'shop', 'store', 'online', 'biz', 'us', 'ae', 'ai', 'tech'];
// Short-link hosts, matched as a whole host.
const SHORT_HOSTS = ['youtu.be', 'wa.me', 'bit.ly', 't.me', 'goo.gl'];

const esc = (s) => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
const TLD_ALT = TLDS.map(esc).join('|');
const SHORT_ALT = SHORT_HOSTS.map(esc).join('|');

// Something that is already a full link.
const FULL_URL = /\bhttps?:\/\/[^\s<>()]+/gi;

// A bare address: starts the text or follows a space / bracket / quote (so never the part after "@" in an
// email or after "//" in a full link), then either a short-link host or name(.name)*.tld, then an optional
// :port and /path, and ends before a space, the end, or trailing punctuation.
const BARE = new RegExp(
  '(^|[\\s(\\[{<"\'])'
  + '((?:www\\.)?(?:(?:' + SHORT_ALT + ')|(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\\.)+(?:' + TLD_ALT + '))'
  + '(?::\\d{2,5})?'
  + '(?:[/?#][^\\s<>]*)?)'
  + '(?=$|[\\s)\\]}>"\'.,!?;:])',
  'gi',
);

// [label](http(s)://url)
const MARKDOWN = /\[([^\]\n]{1,300})\]\((https?:\/\/[^\s)]+)\)/gi;

/** Trailing sentence punctuation is not part of a link ("visit example.com." / "(example.com)"). */
function trimTail(url) {
  let tail = '';
  while (/[.,!?;:'")\]}]$/.test(url)) {
    // keep a closing bracket that belongs to the URL itself, e.g. /wiki/Foo_(bar)
    if (/[)\]}]$/.test(url)) {
      const open = { ')': '(', ']': '[', '}': '{' }[url.slice(-1)];
      if (url.split(open).length > url.split(url.slice(-1)).length - 1) break;
    }
    tail = url.slice(-1) + tail;
    url = url.slice(0, -1);
  }
  return [url, tail];
}

/** A bare candidate that really is a web address (not "Rs.250", "brochure.pdf", "Pvt.Ltd", an email…). */
function isWebAddress(candidate) {
  const host = candidate.replace(/^www\./i, '').split(/[/?#:]/)[0].toLowerCase();
  if (SHORT_HOSTS.includes(host)) return true;
  const tld = TLDS.find((t) => host.endsWith('.' + t));
  if (!tld) return false;
  const name = host.slice(0, -(tld.length + 1));
  // the name part must contain a letter: "123.in" or "1.5.in" are not sites
  return name.length > 0 && /[a-z]/.test(name);
}

const strip = (u) => u.replace(/^https?:\/\//i, '').replace(/^www\./i, '').replace(/\/+$/, '').toLowerCase();

/**
 * @returns {{ text: string, changed: boolean, links: number }}
 *   text: what to send; changed: whether it differs from the input; links: links found
 */
export function normalizeLinks(input) {
  if (typeof input !== 'string' || input === '') return { text: input, changed: false, links: 0 };

  // 1. Markdown links → the URL (WhatsApp does not render Markdown links).
  let text = input.replace(MARKDOWN, (all, label, url) => (strip(label) === strip(url) ? url : `${label} ${url}`));

  // 2. Count every link: full ones plus bare web addresses.
  const full = text.match(FULL_URL) || [];
  const bare = [];
  text.replace(BARE, (all, lead, candidate) => {
    const [clean] = trimTail(candidate);
    if (isWebAddress(clean)) bare.push(clean);
    return all;
  });
  const links = full.length + bare.length;

  // 3. Several links: keep the message exactly as written.
  if (links !== 1) return { text: input, changed: false, links };

  // 4. One bare address: give it https://.
  if (bare.length === 1) {
    text = text.replace(BARE, (all, lead, candidate) => {
      const [clean, tail] = trimTail(candidate);
      return isWebAddress(clean) ? `${lead}https://${clean}${tail}` : all;
    });
  }

  return { text, changed: text !== input, links };
}
