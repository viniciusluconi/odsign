import { execFile } from 'node:child_process';
import { promisify } from 'node:util';
import type { Locator, Page } from '@playwright/test';
import { env, php, root } from './env.mjs';
import { expect } from './support';

const run = async <T>(command: string, data: object): Promise<T> => JSON.parse((await promisify(execFile)(php, ['tests/Browser/telas.php', command, JSON.stringify(data)], { cwd: root, env })).stdout) as T;

export interface Owner {
    id: number;
    email: string;
    /** Código das duas etapas, só do Superadmin. */
    code: string | null;
}
/** Usuário novo, com a conta dele; com `account: null`, um Superadmin sem conta. */
export const newOwner = (data: { name?: string; account?: string | null; folders?: number; features?: string[] } = {}) => run<Owner>('pessoa', data);
/** Rascunho da pessoa ou, com `send`, envelope já enviado; devolve o endereço dele. */
export async function newEnvelope(owner: Owner, data: { subject?: string; people?: { name?: string; email?: string }[]; attrs?: object; send?: boolean } = {}): Promise<string> {
    return `/envelopes/${(await run<{ id: string }>('envelope', { email: owner.email, ...data })).id}`;
}

/** Um formulário do app, sem passar pela tela dele. */
export async function post(page: Page, path: string, form: Record<string, string> = {}): Promise<void> {
    const token = (await page.context().cookies()).find((c) => c.name === 'XSRF-TOKEN')?.value ?? '';
    const response = await page.request.post(path, { form, headers: { 'X-XSRF-TOKEN': decodeURIComponent(token) }, maxRedirects: 0 });
    expect(response.status(), path).toBe(302);
}
/** Entra sem passar pela tela de login e abre a página. */
export async function enter(page: Page, owner: Owner, url = '/'): Promise<void> {
    await page.request.get('/login');
    await post(page, '/login', { email: owner.email, password: 'senha-de-teste' });
    if (owner.code) await post(page, '/login/verificacao', { code: owner.code });
    await page.goto(url);
    await expect(page.locator('h1').first()).toBeVisible();
}

/** Quanto a página passa da largura da tela. */
export const sideways = (page: Page): Promise<number> => page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);

/** O controle da pessoa em Preparar, pelo nome no cartão dela. */
export const card = (page: Page, name: string): Locator => page.getByRole('group', { name, exact: true });
