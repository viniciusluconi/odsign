import { execFile } from 'node:child_process';
import { promisify } from 'node:util';
import type { Locator, Page } from '@playwright/test';
import { startCli } from './cli.mjs';
import { env, php, root } from './env.mjs';
import { DESKTOP, PHONE, expect, test } from './support';

/** Superadmin › CLI (docs/modulos/cli.md), com o serviço e o agente de verdade: só o su é de mentira. */
const PASSWORD = 'açúcar com senha';
test.describe.configure({ mode: 'default', timeout: 60_000 });
let cli: Awaited<ReturnType<typeof startCli>>;
test.beforeAll(async () => {
    cli = await startCli();
});
test.afterAll(() => cli?.stop());

/** Entra no ODSign como alguém da equipe com a CLI e abre a página dela. */
async function open(visit: (options?: typeof DESKTOP) => Promise<Page>, options = DESKTOP): Promise<Page> {
    const { stdout } = await promisify(execFile)(php, ['tests/Browser/superadmin.php', 'membro', JSON.stringify(['superadmin.system', 'superadmin.cli'])], { cwd: root, env });
    const member = JSON.parse(stdout) as { email: string; code: string };
    const page = await visit({ ...options, baseURL: cli.origin });
    // Sem a placa de vídeo, o texto do terminal fica na página, onde o teste o lê.
    await page.addInitScript(() => localStorage.getItem('odsign.cli') ?? localStorage.setItem('odsign.cli', JSON.stringify({ gpu: false })));
    await page.goto('/login');
    await page.getByLabel(/^E-mail/).fill(member.email);
    await page.getByLabel(/^Senha/).fill('senha-de-teste');
    await page.keyboard.press('Enter');
    await page.getByRole('textbox', { name: /Código/ }).first().fill(member.code);
    await page.getByRole('button', { name: 'Próxima' }).click();
    await page.waitForURL((url) => !url.pathname.startsWith('/login'));
    await page.goto('/superadmin/cli');
    return page;
}
const password = (page: Page): Locator => page.getByLabel(/^Senha do root/);
const screen = (page: Page): Locator => page.locator('.ods-cli .xterm-rows').first();
async function enter(page: Page): Promise<void> {
    await password(page).fill(PASSWORD);
    await page.keyboard.press('Enter');
    // O sinal do terminal pronto: # como root, $ como o usuário comum do GitHub Actions.
    await expect(screen(page)).toContainText(/[#$]/);
}
async function run(page: Page, line: string): Promise<void> {
    await page.keyboard.type(line);
    await page.keyboard.press('Enter');
}

test('Pede só a senha do root e abre o terminal em tela cheia, na pasta /', async ({ visit }) => {
    const page = await open(visit);
    await expect(page.getByRole('dialog', { name: 'Entrar na CLI' }).getByRole('textbox')).toHaveCount(1);
    await password(page).fill('senha errada');
    await page.keyboard.press('Enter');
    await expect(page.getByText(/A senha do root não confere\. Restam 4 tentativas/)).toBeVisible();
    await enter(page);
    expect(await page.evaluate(() => !!document.fullscreenElement)).toBe(true);
    await run(page, 'echo "pasta $PWD, $((40 + 2))"');
    await expect(screen(page)).toContainText(/pasta.\/,.42/);
});

test('Recarregar pede a senha de novo e devolve o que ficou aberto', async ({ visit }) => {
    const page = await open(visit);
    await enter(page);
    await run(page, 'echo guar"dado"');
    await expect(screen(page)).toContainText('guardado');
    await page.reload();
    await expect(page.locator('.ods-cli')).toHaveCount(0);
    await enter(page);
    await expect(screen(page)).toContainText('guardado');
});

test('No celular, a CLI cabe na tela, com a barra de teclas', async ({ visit }) => {
    const page = await open(visit, PHONE as typeof DESKTOP);
    await enter(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    await expect(page.locator('.ods-cli').getByRole('button', { name: 'Ctrl', exact: true })).toBeVisible();
});
