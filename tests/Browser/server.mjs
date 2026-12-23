import { execFileSync, spawn } from 'node:child_process';
import { existsSync, mkdirSync, readFileSync, rmSync } from 'node:fs';
import { env, home, php, port, root } from './env.mjs';

/** Sobe o app dos testes: front compilado, banco novo e o servidor do PHP como o da produção (docker-compose.yml). */
const build = `${root}public/build`;
const hadBuild = existsSync(build);
if (process.env.E2E_BUILD !== '0') execFileSync('npx', ['vite', 'build', '--logLevel', 'warn'], { cwd: root, stdio: 'inherit' });

rmSync(home, { recursive: true, force: true });
for (const dir of ['app/private', 'app/public', 'fonts', 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs']) mkdirSync(`${home}storage/${dir}`, { recursive: true });
execFileSync(php, ['tests/Browser/app.php', 'install'], { cwd: root, env, stdio: 'inherit' });

const ini = readFileSync(`${root}docker/php/php.ini`, 'utf8').split('\n').filter(Boolean).concat('variables_order=EGPCS').flatMap((line) => ['-d', line]);
const server = spawn(php, [...ini, '-S', `127.0.0.1:${port}`, `${root}vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`], {
    cwd: `${root}public`,
    env: { ...env, PHP_CLI_SERVER_WORKERS: '4' },
    stdio: 'ignore',
    detached: true,
});
/** O checkout volta a ser o que era: com um public/build, os testes do PHP responderiam 409. */
function stop() {
    process.kill(-server.pid); // com os quatro processos dele
    if (!hadBuild && process.env.E2E_BUILD !== '0') rmSync(build, { recursive: true, force: true });
    process.exit();
}
process.on('SIGTERM', stop);
process.on('SIGINT', stop);
