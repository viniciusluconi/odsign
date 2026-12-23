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
