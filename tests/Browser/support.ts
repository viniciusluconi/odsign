import { execFile } from 'node:child_process';
import { promisify } from 'node:util';
import { expect, test as base, type BrowserContext, type BrowserContextOptions, type Locator, type Page } from '@playwright/test';
import { base as origin, env, php, root } from './env.mjs';

/** Celular de 390 px com a tela 3x e o computador de 1280 px. */
export const PHONE: BrowserContextOptions = { viewport: { width: 390, height: 700 }, deviceScaleFactor: 3, isMobile: true, hasTouch: true };
export const DESKTOP: BrowserContextOptions = { viewport: { width: 1280, height: 800 } };

/** CPF fictício com os dígitos certos. */
export const CPF = '529.982.247-25';

export interface Person {
    name?: string;
    email?: string;
    type?: string;
    auth_method?: string;
    auth_methods?: string[];
    access_code?: string;
    require_tax_id?: boolean;
    initials?: boolean;
    sign_as?: string[];
    attachment_requests?: { name: string; required?: boolean }[];
}
interface Scenario {
    /** Arquivos de tests/Fixtures ou as folhas em pontos ([[595, 842], [842, 595]]). */
    documents?: (string | number[][])[];
    people?: Person[];
    fields?: Record<string, unknown>[];
    subject?: string;
    attrs?: Record<string, unknown>;
    /** Fotos que a primeira pessoa já tem aceitas. */
    photos?: ('front' | 'back' | 'selfie')[];
    /** Quantas pessoas, da primeira em diante, já assinaram. */
    signed?: number;
}
const run = promisify(execFile);

/** Envelope já enviado; devolve os links de assinatura, na ordem das pessoas. */
export async function sendEnvelope(scenario: Scenario = {}): Promise<string[]> {
    const { stdout } = await run(php, ['tests/Browser/app.php', 'envelope', JSON.stringify(scenario)], { cwd: root, env });
    return (JSON.parse(stdout) as { tokens: string[] }).tokens.map((token) => `/assinar/${token}`);
}

/** O remetente corrige e envia de novo, trocando o documento ou só o prazo, com a página de assinatura aberta. */
export async function correctEnvelope(link: string, what: 'documento' | 'papel' | 'prazo'): Promise<void> {
    await run(php, ['tests/Browser/app.php', 'correct', link.split('/').pop()!, what], { cwd: root, env });
}

/** Conta nova com os dados pedidos (conta.php); devolve o e-mail do administrador e os ids do envio em massa e dos planos. */
export async function newAccount(data: Record<string, unknown> = {}): Promise<{ email: string; lote: number; planos: Record<string, number> }> {
    const { stdout } = await run(php, ['tests/Browser/conta.php', JSON.stringify(data)], { cwd: root, env });
    return JSON.parse(stdout);
}
/** Entra pela tela de login e espera o Início. */
export async function login(page: Page, email: string): Promise<void> {
    await page.goto('/login');
    await page.getByLabel(/^E-mail/).fill(email);
    await page.getByLabel(/^Senha/).fill('senha-de-teste');
    await page.keyboard.press('Enter');
    await page.waitForURL((url) => !url.pathname.startsWith('/login'));
}

/** Erros do navegador que o teste provoca de propósito (rede cortada, por exemplo). */
type Options = { expectedErrors: RegExp | null };
type Fixtures = Options & { visit: (options?: BrowserContextOptions) => Promise<Page> };

/** Cada pessoa vem da própria rede: os limites por endereço (entrar, código, fotos) não somam um teste com o outro. */
let people = 0;
const network = (): string => `10.${process.pid % 250}.${Math.floor(++people / 250)}.${people % 250}`;

/**
 * `visit()` abre o navegador de mais uma pessoa. Nenhum pedido sai da máquina, e o teste falha se a página deixar erro no
 * console (arquivo bloqueado, exceção, pedido recusado), a não ser os de `expectedErrors`.
 */
export const test = base.extend<Fixtures>({
    expectedErrors: [null, { option: true }],
    visit: async ({ browser, contextOptions, expectedErrors }, use) => {
        const contexts: BrowserContext[] = [];
        const errors: string[] = [];
        await use(async (options = PHONE) => {
            const context = await browser.newContext({ ...contextOptions, baseURL: origin, locale: 'pt-BR', timezoneId: 'America/Sao_Paulo', extraHTTPHeaders: { 'X-Forwarded-For': network() }, ...options });
            contexts.push(context);
            await context.route((url) => url.origin !== (options.baseURL ?? origin), (route) => (errors.push(`pedido para fora: ${route.request().url()}`), route.abort()));
            const page = await context.newPage();
            page.on('console', (m) => (m.type() === 'error' || m.type() === 'warning') && errors.push(m.text()));
            page.on('pageerror', (e) => errors.push(String(e)));
            return page;
        });
        for (const context of contexts) await context.close();
        // A dica de desempenho do Chrome (willReadFrequently) vem de ler o canvas para conferir o desenho.
        expect(errors.filter((e) => !e.includes('willReadFrequently') && !expectedErrors?.test(e))).toEqual([]);
    },
});
export { expect };

/** O botão da barra de baixo da página de assinatura (Assinar, Aprovar, Concluir). */
export const signButton = (page: Page): Locator => page.locator('main .fixed').getByRole('button').last();

/** Rabisca no quadro da assinatura. */
export async function draw(page: Page): Promise<void> {
    const board = page.getByLabel('Desenhe sua assinatura');
    await board.hover(); // espera a janela parar de subir
    const box = (await board.boundingBox())!;
    await page.mouse.move(box.x + 40, box.y + 100);
    await page.mouse.down();
    for (let i = 1; i <= 20; i++) await page.mouse.move(box.x + 40 + i * 12, box.y + 100 + 30 * Math.sin(i / 2));
    await page.mouse.up();
}

/** Parte da folha com tinta, em %, medida no que o navegador desenhou (-1: ainda não desenhada). */
export const ink = (page: Page, number = 1): Promise<number> =>
    page.locator(`[data-page="${number}"]`).first().evaluate((sheet) => {
        const canvas = sheet.querySelector('canvas');
        if (!canvas?.width) return -1;
        const { data } = canvas.getContext('2d')!.getImageData(0, 0, canvas.width, canvas.height);
        let dark = 0;
        for (let i = 0; i < data.length; i += 4) if (data[i] + data[i + 1] + data[i + 2] < 450) dark++;
        return (dark * 400) / data.length;
    });
