import { spawn } from 'node:child_process';
import { mkdirSync, rmSync, writeFileSync } from 'node:fs';
import http from 'node:http';
import net from 'node:net';
import { base, home, port, root } from './env.mjs';

/**
 * O nginx do host nos testes da CLI do Superadmin (docker/nginx/odsign-app.conf): numa porta ao lado, entrega a conexão do terminal
 * ao serviço (cli.py) e o resto ao app. Devolve o endereço da página e como desligar tudo.
 */
export async function startCli() {
    const key = 'chave-da-cli-nos-testes-de-navegador';
    const origin = `http://127.0.0.1:${port + 1}`;
    const settings = `${home}storage/app/cli`;
    mkdirSync(settings, { recursive: true });
    writeFileSync(`${settings}/gateway.json`, JSON.stringify({ key, version: 1 }));
    const service = spawn('python3', [`${root}tests/Browser/cli.py`, origin, base, key], { stdio: ['ignore', 'pipe', 'inherit'] });
    const folder = await new Promise((resolve, reject) => {
        service.stdout.once('data', (data) => resolve(String(data).trim()));
        service.once('exit', (code) => reject(new Error(`cli.py terminou com ${code}`)));
    });
    /** @param {string | undefined} url */
    const target = (url) => (url === '/superadmin/cli/servidor' ? { socketPath: `${folder}/gateway.sock` } : { host: '127.0.0.1', port });
    const server = http.createServer((request, response) => {
        const onward = http.request({ ...target(request.url), path: request.url, method: request.method, headers: request.headers }, (answer) => {
            response.writeHead(answer.statusCode ?? 502, answer.rawHeaders);
            answer.pipe(response);
        });
        onward.on('error', () => response.destroy());
        request.pipe(onward);
    });
    server.on('upgrade', (request, socket, head) => {
        const onward = net.connect({ path: `${folder}/gateway.sock` });
        const lines = [];
        for (let i = 0; i < request.rawHeaders.length; i += 2) lines.push(`${request.rawHeaders[i]}: ${request.rawHeaders[i + 1]}`);
        onward.write(`GET ${request.url} HTTP/1.1\r\n${lines.join('\r\n')}\r\n\r\n`);
        onward.write(head);
        onward.pipe(socket).pipe(onward);
        onward.on('error', () => socket.destroy());
        socket.on('error', () => onward.destroy());
    });
    await new Promise((resolve) => server.listen(port + 1, '127.0.0.1', () => resolve(undefined)));
    return {
        origin,
        stop() {
            server.closeAllConnections();
            server.close();
            service.kill();
            rmSync(settings, { recursive: true, force: true });
        },
    };
}
