import { execFile } from 'node:child_process';
import { promisify } from 'node:util';
import type { BrowserContextOptions, Page } from '@playwright/test';
import { env, php, root } from './env.mjs';
import { DESKTOP, expect, test } from './support';

/** As telas do Superadmin, com os dados fictícios de superadmin.php. */
const app = async <T>(...args: string[]): Promise<T> => JSON.parse((await promisify(execFile)(php, ['tests/Browser/superadmin.php', ...args], { cwd: root, env })).stdout) as T;

// Um arquivo só, na ordem: os dados são criados uma vez.
test.describe.configure({ mode: 'default' });
let data: { conta: number; pessoa: number };
test.beforeAll(async () => {
    data = await app('dados');
});

/** Entra como um membro novo da equipe (com todos os módulos ou só os dados), pela senha e pelo código das duas etapas. */
async function enter(visit: (options?: BrowserContextOptions) => Promise<Page>, options: BrowserContextOptions = DESKTOP, modules?: string[]): Promise<Page> {
    const member = await app<{ email: string; code: string }>('membro', ...(modules ? [JSON.stringify(modules)] : []));
    const page = await visit(options);
    await page.goto('/login');
    await page.getByLabel(/^E-mail/).fill(member.email);
    await page.getByLabel(/^Senha/).fill('senha-de-teste');
    await page.keyboard.press('Enter');
    await page.getByRole('textbox', { name: /Código/ }).first().fill(member.code);
    await page.getByRole('button', { name: 'Próxima' }).click();
    await page.waitForURL((url) => !url.pathname.startsWith('/login'));
    return page;
}

/** Pedidos que mudam alguma coisa, na ordem. */
function changes(page: Page): string[] {
    const sent: string[] = [];
    page.on('request', (r) => r.method() !== 'GET' && sent.push(`${r.method()} ${new URL(r.url()).pathname}`));
    return sent;
}

test('Trocar plano abre com o desconto do plano e só diz que veio dele quando veio', async ({ visit }) => {
    const page = await enter(visit);
    await page.goto(`/superadmin/contas/${data.conta}`);
    await page.getByRole('button', { name: 'Trocar plano' }).click();
    const drawer = page.getByRole('dialog');
    const discount = drawer.getByLabel('Desconto (R$)');
    await expect(discount).toHaveValue('5.52');
    await expect(drawer.getByText('Preenchido com o desconto do plano (16%).')).toBeVisible();
    await discount.fill('0');
    await expect(drawer.getByText(/O desconto do plano é de R\$\s5,52 \(16%\)\./)).toBeVisible();
});

test('Promover à equipe abre a escolha do acesso e não muda nada antes de confirmar', async ({ visit }) => {
    const page = await enter(visit);
    await page.goto(`/superadmin/usuarios/${data.pessoa}`);
    const sent = changes(page);
    await page.getByRole('button', { name: 'Mais ações do usuário' }).click();
    await page.getByRole('menuitem', { name: 'Promover à equipe Superadmin' }).click();
    const drawer = page.getByRole('dialog');
    await expect(drawer.getByText('Maria Aparecida dos Santos Oliveira')).toBeVisible();
    const add = drawer.getByRole('button', { name: 'Adicionar à equipe' });
    await expect(add).toBeDisabled();
    await drawer.getByRole('button', { name: 'Suporte' }).click();
    await expect(add).toBeEnabled();
    expect(sent).toEqual([]);
});
