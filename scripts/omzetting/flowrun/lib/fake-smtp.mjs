// Fake SMTP server with STARTTLS for the flow run: stores every received message as $FLOWRUN_WORK/oldmail/<n>.eml.
// Usage: node fake-smtp.mjs <port> <cert.pem> <key.pem>. Sandbox only.
import net from 'net';
import tls from 'tls';
import fs from 'fs';

const [port, certFile, keyFile] = [Number(process.argv[2]), process.argv[3], process.argv[4]];
const dir = `${process.env.FLOWRUN_WORK || '/tmp/flowrun'}/oldmail`;
fs.mkdirSync(dir, { recursive: true });
let counter = fs.readdirSync(dir).length;
const context = { cert: fs.readFileSync(certFile), key: fs.readFileSync(keyFile) };

/**
 * Speaks SMTP on a socket (plain or upgraded to TLS).
 * @param {net.Socket} socket Client socket.
 * @param {boolean} secure Whether TLS is already on.
 */
function serve(socket, secure) {
  let buffer = '';
  let data = null;
  let envelope = [];
  socket.on('error', () => {});
  socket.on('data', (chunk) => {
    buffer += chunk.toString('latin1');
    for (;;) {
      if (data !== null) {
        const end = buffer.indexOf('\r\n.\r\n');
        if (end < 0) return;
        const raw = buffer.slice(0, end);
        buffer = buffer.slice(end + 5);
        counter += 1;
        fs.writeFileSync(`${dir}/${String(counter).padStart(5, '0')}.eml`, `X-Envelope-To: ${envelope.join(', ')}\r\n` + raw.replace(/^\.\./gm, '.'), 'latin1');
        data = null;
        envelope = [];
        socket.write('250 ok\r\n');
        continue;
      }
      const at = buffer.indexOf('\r\n');
      if (at < 0) return;
      const line = buffer.slice(0, at);
      buffer = buffer.slice(at + 2);
      const command = line.slice(0, 4).toUpperCase();
      if (command === 'EHLO') socket.write(`250-localhost\r\n${secure ? '250-AUTH PLAIN LOGIN\r\n' : '250-STARTTLS\r\n'}250 8BITMIME\r\n`);
      else if (command === 'STAR') {
        socket.write('220 go\r\n');
        socket.removeAllListeners('data');
        const upgraded = new tls.TLSSocket(socket, { isServer: true, ...context });
        serve(upgraded, true);
        return;
      } else if (command === 'AUTH') socket.write('235 ok\r\n');
      else if (command === 'MAIL') socket.write('250 ok\r\n');
      else if (command === 'RCPT') { envelope.push(line.slice(8).replace(/[<>]/g, '')); socket.write('250 ok\r\n'); }
      else if (command === 'DATA') { data = ''; socket.write('354 go\r\n'); }
      else if (command === 'QUIT') { socket.write('221 bye\r\n'); socket.end(); return; }
      else socket.write('250 ok\r\n');
    }
  });
  if (!secure) socket.write('220 localhost fake\r\n');
}
net.createServer((socket) => serve(socket, false)).listen(port, '127.0.0.1');
