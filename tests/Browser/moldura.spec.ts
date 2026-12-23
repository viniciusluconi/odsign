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
            await expect(page.getByRole('heading', { name: 'Visão geral' })).toBeVisible();
            expect(await sideways(page), `Início em ${size}`).toBeLessThanOrEqual(0);
            if (device === DESKTOP) expect((await page.locator('#busca-workspace input').boundingBox())!.width, `busca em ${size}`).toBeGreaterThanOrEqual(216);
            // Os números da Visão geral ficam dentro do bloco.
            const outside = await page.locator('.ods-home-link-value').evaluateAll((all) => all.filter((el) => el.getBoundingClientRect().right > el.closest('.ods-home-links')!.getBoundingClientRect().right).length);
            expect(outside, `Visão geral em ${size}`).toBe(0);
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
