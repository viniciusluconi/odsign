import type { BrowserContextOptions, Page } from '@playwright/test';
import { DESKTOP, PHONE, expect, test } from './support';
import { enter, newEnvelope, newOwner, post, sideways } from './telas';

/** Menu lateral, barra do topo, janelas e avisos: o que está em volta de toda página do app. */
const SMALL_PHONE = { ...PHONE, viewport: { width: 390, height: 664 } };
const openMenu = (page: Page) => page.getByRole('button', { name: 'Abrir menu' });
const drag = async (page: Page, from: number, to: number) => {
    const cdp = await page.context().newCDPSession(page);
    const touch = (type: 'touchStart' | 'touchMove' | 'touchEnd', y?: number) => cdp.send('Input.dispatchTouchEvent', { type, touchPoints: y === undefined ? [] : [{ x: 150, y }] });
    await touch('touchStart', from);
    for (let i = 1; i <= 8; i++) await touch('touchMove', from + ((to - from) * i) / 8);
    await touch('touchEnd');
};

test('gaveta do celular em Configurações: tudo se alcança rolando, e fechar devolve o foco ao Menu', async ({ visit }) => {
    const page = await visit(SMALL_PHONE);
    await enter(page, await newOwner(), '/configuracoes/perfil');
    await openMenu(page).tap();
    const menu = page.getByRole('complementary', { name: 'Menu', exact: true });
    await expect(menu.getByRole('link', { name: 'Contatos' })).toBeInViewport({ ratio: 1 });
    const theme = menu.getByRole('button', { name: 'Usar o modo escuro' });
    await expect(async () => {
        await drag(page, 560, 120);
        await expect(theme).toBeInViewport({ ratio: 1, timeout: 500 });
    }).toPass({ timeout: 8_000 });
    await expect(menu.getByRole('button', { name: 'Fechar menu' })).toBeInViewport({ ratio: 1 });

    await page.keyboard.press('Escape');
    await expect(openMenu(page)).toBeFocused();
    for (const close of [() => menu.getByRole('button', { name: 'Fechar menu' }).tap(), () => page.touchscreen.tap(382, 300)]) {
        await openMenu(page).tap();
        await expect(menu.getByRole('link', { name: 'Início' }).last()).toBeFocused();
        await close();
        await expect(openMenu(page)).toBeFocused();
    }
});

test('muitas pastas: o resto do menu continua perto, e a pasta aberta fica à vista', async ({ visit }) => {
    const page = await visit(DESKTOP);
    await enter(page, await newOwner({ folders: 60 }), '/envelopes');
    const menu = page.getByRole('navigation', { name: 'Principal' });
    await expect(menu.getByRole('link', { name: 'Pasta 060' })).toBeAttached();
    const distance = await menu.evaluate((nav) => ([...nav.querySelectorAll('a')].find((a) => a.textContent!.trim() === 'Contatos')!.getBoundingClientRect().top - nav.getBoundingClientRect().top) / nav.clientHeight);
    expect(distance).toBeLessThan(1.2);
    await menu.getByRole('link', { name: 'Pasta 040' }).click();
    await expect(page.getByRole('heading', { name: 'Pasta 040' })).toBeVisible();
    await expect(menu.getByRole('link', { name: 'Pasta 040' })).toBeInViewport({ ratio: 1 });
});

test('nome comprido e o maior texto: tudo cabe na largura, com espaço para a busca', async ({ visit }) => {
    const owner = await newOwner({ account: 'Associação Beneficente dos Profissionais da Educação de São José do Rio Preto', features: ['referral'] });
    const cases: [BrowserContextOptions, [width: number, scale: number][]][] = [[DESKTOP, [[1024, 0], [1024, 2], [1280, 2]]], [PHONE, [[320, 0], [320, 2], [390, 2]]]];
    for (const [device, sizes] of cases) {
        const page = await visit(device);
        await enter(page, owner);
        for (const [width, scale] of sizes) {
            const size = `${width} px, texto ${scale}`;
            await page.setViewportSize({ width, height: 720 });
            await page.evaluate((value) => localStorage.setItem('odsign.escala', String(value)), scale);
            await page.goto('/relatorios');
            await expect(page.getByRole('heading', { name: 'Relatórios' })).toBeVisible();
            expect(await sideways(page), `Relatórios em ${size}`).toBeLessThanOrEqual(0);
            await page.goto('/');
            await expect(page.getByRole('button', { name: 'Enviar documentos' })).toBeVisible();
            expect(await sideways(page), `Início em ${size}`).toBeLessThanOrEqual(0);
            if (device === DESKTOP) expect((await page.locator('#busca-workspace input').boundingBox())!.width, `busca em ${size}`).toBeGreaterThanOrEqual(216);
        }
    }
});

test('janela aberta: a página de trás não rola, no toque nem com o mouse', async ({ visit }) => {
    const owner = await newOwner();
    for (let i = 0; i < 8; i++) await newEnvelope(owner, { send: true });
    const scrolled = (page: Page) => page.evaluate(() => Math.round(window.scrollY));

    const phone = await visit(SMALL_PHONE);
    await enter(phone, owner, '/envelopes');
    await phone.getByRole('button', { name: 'Mais filtros' }).tap();
    await expect(phone.getByRole('dialog')).toBeVisible();
    await drag(phone, 160, 20);
    await drag(phone, 160, 20);
    await phone.waitForTimeout(300);
    expect(await scrolled(phone)).toBe(0);
    await phone.keyboard.press('Escape');
    await expect(phone.getByRole('dialog')).toHaveCount(0);
    await drag(phone, 560, 160);
    await expect.poll(() => scrolled(phone)).toBeGreaterThan(100);

    const desk = await visit({ viewport: { width: 1280, height: 500 } });
    await enter(desk, owner, '/envelopes');
    const width = () => desk.locator('.ods-topbar').evaluate((el) => el.clientWidth);
    const before = await width();
    await desk.getByRole('button', { name: 'Mais filtros' }).click();
    await expect(desk.getByRole('dialog')).toBeVisible();
    await desk.mouse.move(1200, 20);
    await desk.mouse.wheel(0, 600);
    await desk.waitForTimeout(300);
    expect(await scrolled(desk)).toBe(0);
    expect(await width()).toBe(before);
});

test('no celular, o aviso fica acima dos botões da janela, e o texto comprido dentro dele', async ({ visit }) => {
    const owner = await newOwner({ name: 'financeiro.e.contratos@residencialjardimdasacacias.com.br' });
    const page = await visit(SMALL_PHONE);
    const url = await newEnvelope(owner, { people: [{ name: 'sindico.administrativo@residencialjardimdasacacias.com.br' }], send: true });
    await enter(page, owner, url);
    expect(await sideways(page), 'nome sem espaço na descrição da página').toBeLessThanOrEqual(0);
    await page.getByRole('button', { name: 'Reenviar' }).tap();
    const toast = page.locator('.ods-snackbar');
    await expect(toast).toBeVisible();
    await page.getByRole('button', { name: /^Mais ações para/ }).tap();
    await page.getByRole('menuitem', { name: 'Anular' }).tap();
    const action = page.getByRole('dialog').getByRole('button', { name: 'Anular' });
    await expect(action).toBeInViewport({ ratio: 1 });
    await expect(async () => {
        const [box, button] = [(await toast.boundingBox())!, (await action.boundingBox())!];
        expect(box.y + box.height).toBeLessThanOrEqual(button.y);
    }).toPass({ timeout: 3_000 });
    const [text, close] = [toast.locator('.ods-snackbar-text'), toast.getByRole('button', { name: 'Fechar o aviso' })];
    expect(await text.evaluate((el) => el.scrollWidth - el.clientWidth)).toBe(0);
    expect((await text.boundingBox())!.x + (await text.boundingBox())!.width).toBeLessThanOrEqual((await close.boundingBox())!.x);
});

test('o link copiado: fechar a janela devolve o foco ao botão que a abriu', async ({ visit }) => {
    const owner = await newOwner();
    const page = await visit({ ...DESKTOP, permissions: ['clipboard-write'] });
    await enter(page, owner, await newEnvelope(owner, { people: [{ name: 'Ana Souza' }], send: true }));
    const copy = page.getByRole('button', { name: 'Copiar o link de assinatura de Ana Souza' });
    await copy.focus();
    await page.keyboard.press('Enter');
    await expect(page.getByRole('dialog')).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(copy).toBeFocused();
});

test('Superadmin sem conta: o menu e o Início só mostram o que abre, e a faixa do acessar como cabe no celular', async ({ visit }) => {
    const page = await visit(DESKTOP);
    await enter(page, await newOwner({ account: null }));
    await expect(page.getByRole('navigation', { name: 'Principal' }).getByRole('link')).toHaveText(['Início']);
    await expect(page.getByRole('button', { name: /Envelopes|Enviar documento/ })).toHaveCount(0);
    await expect(page.locator('.ods-home-send')).toHaveCount(0);
    await page.getByRole('button', { name: 'Configurações', exact: true }).press('ArrowRight');
    await expect(page.getByRole('group', { name: 'Configurações' }).getByRole('link')).toHaveText(['Meu perfil', 'Assinatura', 'Segurança', 'Notificações']);

    const client = await newOwner({ name: 'sindico.administrativo.do.condominio@residencialjardimdasacacias.com.br' });
    await post(page, `/superadmin/acessar-como/${client.id}`);
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/');
    await expect(page.getByRole('button', { name: 'Voltar ao Superadmin' })).toBeInViewport({ ratio: 1 });
    expect(await sideways(page)).toBeLessThanOrEqual(0);
});

test('tema e texto mudados neste navegador: no computador, o menu do perfil volta ao padrão', async ({ visit }) => {
    const owner = await newOwner();
    const page = await visit(DESKTOP);
    await enter(page, owner);
    const profile = page.getByRole('button', { name: /^Perfil de/ });
    await profile.click();
    await expect(page.getByRole('menuitem', { name: 'Meu perfil' })).toBeVisible();
    await expect(page.getByRole('menuitem', { name: 'Voltar à aparência padrão' })).toHaveCount(0);
    await page.evaluate(() => (localStorage.setItem('odsign.aparencia', 'dark'), localStorage.setItem('odsign.escala', '2')));
    await page.reload();
    await profile.click();
    await page.getByRole('menuitem', { name: 'Voltar à aparência padrão' }).click();
    expect(await page.evaluate(() => ({ ...document.documentElement.dataset }))).toMatchObject({ odsWorkspace: 'light', odsScale: '0' });
});

test('Verificar autenticidade: ícone entre Configurações e o sino e, no celular, no menu do perfil', async ({ visit }) => {
    const owner = await newOwner();
    const desk = await visit({ viewport: { width: 1024, height: 700 } });
    await enter(desk, owner);
    const tools = desk.getByRole('group', { name: 'Ferramentas' });
    const names = await tools.locator('a, button').evaluateAll((els) => els.map((el) => el.getAttribute('aria-label') ?? el.textContent?.trim() ?? ''));
    const at = names.indexOf('Configurações');
    expect(names[at + 1]).toBe('Verificar autenticidade (abre em outra aba)');
    expect(names[at + 2]).toMatch(/^Notificações/);
    const [verifier] = await Promise.all([desk.waitForEvent('popup'), tools.getByRole('link', { name: /^Verificar autenticidade/ }).click()]);
    await expect(verifier).toHaveURL(/\/verificar$/);
    expect(await sideways(desk)).toBeLessThanOrEqual(0);

    const phone = await visit(PHONE);
    await enter(phone, owner);
    await expect(phone.getByRole('link', { name: /^Verificar autenticidade/ })).toHaveCount(0);
    await phone.getByRole('group', { name: 'Ferramentas' }).getByRole('button').last().tap();
    await expect(phone.getByRole('menuitem', { name: 'Verificar autenticidade' })).toBeVisible();
});
