/**
 * HTTPS sur le réseau local, pour essayer la caméra d'un téléphone : un navigateur ne la donne pas à une page en http://.
 * « npm run https », avec « php artisan serve » à côté. En ligne, c'est le serveur web qui relaie ces mêmes adresses.
 */
import { execFileSync } from 'node:child_process';
import { chmodSync, existsSync, readFileSync } from 'node:fs';
import { request } from 'node:http';
import { createServer } from 'node:https';
import { networkInterfaces } from 'node:os';

const PORT = 8443;
const RELAYS = { '/hls/': 8888, '/webrtc/': 8889 };
const addresses = Object.values(networkInterfaces()).flat().filter((row) => row.family === 'IPv4' && !row.internal).map((row) => row.address);
const names = ['DNS:localhost', 'IP:127.0.0.1', ...addresses.map((address) => `IP:${address}`)].join(',');
const [key, cert] = ['key', 'crt'].map((end) => new URL(`storage/app/private/https-local.${end}`, import.meta.url).pathname);

const known = existsSync(cert) && addresses.every((address) => execFileSync('openssl', ['x509', '-in', cert, '-noout', '-ext', 'subjectAltName', '-checkend', '86400']).includes(address));
if (!known) {
    execFileSync('openssl', ['req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-days', '365', '-subj', '/CN=Judo.cm local', '-addext', `subjectAltName=${names}`, '-keyout', key, '-out', cert], { stdio: 'ignore' });
    chmodSync(key, 0o600);
}

createServer({ key: readFileSync(key), cert: readFileSync(cert) }, (incoming, outgoing) => {
    const relay = Object.keys(RELAYS).find((prefix) => incoming.url.startsWith(prefix));
    const forward = request({
        host: '127.0.0.1', port: relay ? RELAYS[relay] : 8000, method: incoming.method, path: relay ? incoming.url.slice(relay.length - 1) : incoming.url,
        headers: { ...incoming.headers, 'x-forwarded-proto': 'https', 'x-forwarded-for': incoming.socket.remoteAddress },
    }, (answer) => {
        // Le serveur vidéo ne connaît pas le préfixe : ses redirections le perdraient.
        if (relay && answer.headers.location?.startsWith('/')) answer.headers.location = relay.slice(0, -1) + answer.headers.location;
        outgoing.writeHead(answer.statusCode, answer.headers);
        answer.pipe(outgoing);
    });
    forward.on('error', () => outgoing.headersSent ? outgoing.destroy() : outgoing.writeHead(502, { 'content-type': 'text/plain; charset=utf-8' }).end('Lancez « php artisan serve » et « docker compose up -d ».'));
    outgoing.on('close', () => forward.destroy());
    incoming.pipe(forward);
}).listen(PORT, () => console.log(addresses.map((address) => `https://${address}:${PORT}`).join('\n')));
