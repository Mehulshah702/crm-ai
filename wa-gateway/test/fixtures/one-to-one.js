// Sample WhatsApp messages (the shape Baileys hands to the gateway) used to prove that one-to-one chat output does
// not change. golden/one-to-one.json was recorded from the gateway BEFORE the groups / edits / replies work; the test
// (test/one-to-one-unchanged.test.js) fails if the output for any of these changes.
const PHONE = '919800000001@s.whatsapp.net';
const base = (id, extra = {}) => ({ key: { id, remoteJid: PHONE, fromMe: false }, messageTimestamp: 1766000000, pushName: 'Asha', ...extra });

export const fixtures = {
  text: base('A1', { message: { conversation: 'Hello, do you have a tiffin plan?' } }),
  extendedText: base('A2', { message: { extendedTextMessage: { text: 'Monday to Friday please' } } }),
  quotedReply: base('A3', {
    message: {
      extendedTextMessage: {
        text: 'Yes this one',
        contextInfo: { stanzaId: 'ORIGINAL1', participant: PHONE, quotedMessage: { conversation: 'Which plan do you want?' } },
      },
    },
  }),
  image: base('A4', { message: { imageMessage: { mimetype: 'image/jpeg', caption: 'My address', fileLength: 1234 } } }),
  document: base('A5', { message: { documentMessage: { mimetype: 'application/pdf', fileName: 'menu.pdf', fileLength: 5000, caption: 'Menu' } } }),
  voice: base('A6', { message: { audioMessage: { mimetype: 'audio/ogg; codecs=opus', ptt: true, fileLength: 800 } } }),
  audio: base('A7', { message: { audioMessage: { mimetype: 'audio/mpeg', ptt: false, fileLength: 900 } } }),
  sticker: base('A8', { message: { stickerMessage: { mimetype: 'image/webp', fileLength: 300 } } }),
  location: base('A9', { message: { locationMessage: { degreesLatitude: 43.65, degreesLongitude: -79.38, name: 'Home', address: '1 King St' } } }),
  contact: base('A10', { message: { contactMessage: { displayName: 'Ravi', vcard: 'BEGIN:VCARD\nEND:VCARD' } } }),
  poll: base('A11', { message: { pollCreationMessage: { name: 'Lunch?', options: [{ optionName: 'Yes' }, { optionName: 'No' }] } } }),
  outgoing: { key: { id: 'A12', remoteJid: PHONE, fromMe: true }, messageTimestamp: 1766000100, message: { conversation: 'Thanks, order placed' } },
  lid: {
    key: { id: 'A13', remoteJid: '123456789012345@lid', remoteJidAlt: PHONE, fromMe: false },
    messageTimestamp: 1766000200,
    pushName: 'Asha',
    message: { conversation: 'From a hidden-number chat' },
  },
  unsupported: base('A14', { message: { orderMessage: {} } }),
  // things the one-to-one path has always ignored (they stay ignored here; groups and edits use their own paths)
  group: { key: { id: 'G1', remoteJid: '120363000000000001@g.us', participant: PHONE, fromMe: false }, messageTimestamp: 1766000300, message: { conversation: 'hi group' } },
  status: { key: { id: 'S1', remoteJid: 'status@broadcast', participant: PHONE, fromMe: false }, messageTimestamp: 1766000400, message: { conversation: 'my status' } },
  reaction: base('R1', { message: { reactionMessage: { text: '👍', key: { id: 'A1', remoteJid: PHONE } } } }),
  protocol: base('P1', { message: { protocolMessage: { type: 0, key: { id: 'A1', remoteJid: PHONE, fromMe: false } } } }),
};

export const jids = [
  PHONE,
  '123456789012345@lid',
  '120363000000000001@g.us',
  '120363000000000001-1500000000@g.us',
  'status@broadcast',
  '1234567890@broadcast',
  '120363111111111111@newsletter',
];

/** A stand-in for a connected number: no WhatsApp connection, nothing sent. */
export const fakeSession = () => ({
  id: 'office01',
  sock: { signalRepository: {} },
  sentCache: { get: () => undefined },
  sentFiles: { get: () => undefined },
});
