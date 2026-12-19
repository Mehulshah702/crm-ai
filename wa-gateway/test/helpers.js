// Test helpers. No WhatsApp connection is ever made: the socket of a number is a stub, and SetuCRM is a tiny local server
// that records the events the gateway posts to it (the same posts SetuCRM's webhook receives).
import http from 'node:http';

/** Start a stand-in for SetuCRM's webhook. Set CRM_WEBHOOK_URL to crm.url BEFORE importing the gateway modules. */
export async function startCrm() {
  const events = [];
  const server = http.createServer((req, res) => {
    let body = '';
    req.on('data', (c) => (body += c));
    req.on('end', () => {
      try {
        events.push(JSON.parse(body));
      } catch {
        /* not JSON: ignore */
      }
      res.writeHead(200, { 'Content-Type': 'application/json' }).end('{}');
    });
  });
  await new Promise((r) => server.listen(0, '127.0.0.1', r));
  const url = `http://127.0.0.1:${server.address().port}/walite/webhook`;
  return {
    url,
    events,
    /** Wait until the gateway has been quiet for a moment, then return (and forget) every event received so far. */
    async quiet(ms = 250) {
      let seen = -1;
      while (seen !== events.length) {
        seen = events.length;
        await new Promise((r) => setTimeout(r, ms));
      }
      return events.splice(0, events.length);
    },
    close: () => server.close(),
  };
}

/** The names of the events, in order: ['messages', 'group_meta', 'group_messages'] */
export const names = (events) => events.map((e) => e.event);
