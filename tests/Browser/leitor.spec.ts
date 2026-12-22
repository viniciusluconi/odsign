import type { Page } from '@playwright/test';
import { DESKTOP, PHONE, expect, ink, sendEnvelope, signButton, test } from './support';

const A4 = [595, 842];
const A4_LANDSCAPE = [842, 595];
const A3 = [842, 1191];
const A3_LANDSCAPE = [1191, 842];

/** As folhas na ordem: onde estão, o tamanho do desenho e se já apareceram. */
const sheets = (page: Page) =>
    page.locator('[data-document]').evaluateAll((all) =>
        all.map((sheet) => {
            const { left, right, top, bottom, width, height } = sheet.getBoundingClientRect();
            const canvas = sheet.querySelector('canvas');
            return { left, right, top, bottom, width, height, drawn: !!canvas, pixels: canvas?.width ?? 0, visible: bottom > 0 && top < innerHeight };
        }),
    );
const allVisibleDrawn = (page: Page) =>
    expect
        .poll(async () => {
            const all = await sheets(page);
            return all.length > 0 && all.filter((s) => s.visible).every((s) => s.drawn);
        })
        .toBe(true);

test.describe('digitalizações', () => {
    // O que os scanners e as multifuncionais gravam: em cada um, a folha inteira de texto tem de aparecer.
    for (const [file, pages] of [['digitalizado-fax-g4.pdf', 1], ['digitalizado-jbig2.pdf', 2], ['digitalizado-jpeg2000.pdf', 1]] as const) {
        test(`${file} aparece para quem assina`, async ({ visit }) => {
            const [link] = await sendEnvelope({ documents: [file] });
            const page = await visit(PHONE);
            await page.goto(link);
            for (let i = 1; i <= pages; i++) {
                await page.locator(`[data-page="${i}"]`).scrollIntoViewIfNeeded();
                await expect.poll(() => ink(page, i), { message: `tinta da folha ${i}` }).toBeGreaterThan(3);
            }
        });
    }
});

test('contrato longo: só as folhas perto da tela ficam desenhadas, e a altura não muda', async ({ visit }) => {
    const [link] = await sendEnvelope({ documents: [Array(80).fill(A4)] });
    const page = await visit(PHONE);
    await page.goto(link);
    await allVisibleDrawn(page);
    const height = await page.evaluate(() => document.documentElement.scrollHeight);
    let most = 0;
    for (let step = 0; step <= 15; step++) {
        await page.evaluate((part) => window.scrollTo(0, document.documentElement.scrollHeight * part), step / 15);
        await allVisibleDrawn(page);
        most = Math.max(most, (await sheets(page)).filter((s) => s.drawn).length);
    }
    expect(most).toBeLessThanOrEqual(10);
    expect((await sheets(page)).at(-1)!.drawn).toBe(true);
    expect(await page.evaluate(() => document.documentElement.scrollHeight)).toBe(height);
});

for (const [size, device] of [['390 px', PHONE], ['1024 px', { viewport: { width: 1024, height: 768 } }]] as const) {
    test(`folhas em pé, deitadas e maiores cabem na largura em ${size}, com os campos na escala de cada uma`, async ({ visit }) => {
        const [link] = await sendEnvelope({ documents: [[A4, A4_LANDSCAPE, A3, A3_LANDSCAPE]], fields: [{ type: 'signature', page: 4, x: 900, y: 700, width: 200, height: 60 }] });
        const page = await visit(device);
        await page.goto(link);
        await allVisibleDrawn(page);
        const width = device.viewport!.width;
        for (const sheet of await sheets(page)) {
            expect(sheet.left).toBeGreaterThanOrEqual(0);
            expect(sheet.right).toBeLessThanOrEqual(width);
        }
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(width);
        const box = (await page.locator('[data-page="4"]').boundingBox())!;
        const field = (await page.locator('[data-field-id]').boundingBox())!;
        const scale = box.width / A3_LANDSCAPE[0];
        expect(field.x - box.x).toBeCloseTo(900 * scale, 0);
        expect(field.y - box.y).toBeCloseTo(700 * scale, 0);
        expect(field.width).toBeCloseTo(200 * scale, 0);
        await expect(page.getByRole('button', { name: 'Iniciar' })).toBeInViewport({ ratio: 1 });
    });
}

test('contrato com anexo deitado no celular: o botão Assinar fica à vista', async ({ visit }) => {
    const [link] = await sendEnvelope({ documents: [[A4, A4, A3_LANDSCAPE]] });
    const page = await visit(PHONE);
    await page.goto(link);
    await allVisibleDrawn(page);
    const { y, height } = (await signButton(page).boundingBox())!;
    expect(y + height).toBeLessThanOrEqual(PHONE.viewport!.height);
});

test('girar o celular mantém o ponto da leitura e desenha as folhas no tamanho novo', async ({ visit }) => {
    const [link] = await sendEnvelope({ documents: [Array(5).fill(A4)] });
    const page = await visit(PHONE);
    await page.goto(link);
    await allVisibleDrawn(page);
    // O meio da terceira folha logo abaixo do cabeçalho.
    await page.locator('[data-page="3"]').evaluate((el) => window.scrollBy(0, el.getBoundingClientRect().top + el.getBoundingClientRect().height / 2 - 57));
    const reading = async () => {
        const { top, height } = (await sheets(page))[2];
        return (57 - top) / height;
    };
    const samePlace = async () => expect(Math.abs((await reading()) - 0.5)).toBeLessThan(0.1);
    await samePlace();
    await page.setViewportSize({ width: 844, height: 390 });
    await expect.poll(async () => (await sheets(page))[2].width).toBeGreaterThan(700);
    await samePlace();
    await expect
        .poll(async () => {
            const { pixels, width } = (await sheets(page))[2];
            return pixels / width;
        })
        .toBeCloseTo(3, 1);
    await page.setViewportSize({ width: 390, height: 700 });
    await expect.poll(async () => (await sheets(page))[2].width).toBeLessThan(390);
    await samePlace();
});

test('zoom dos dedos: o que está à vista fica nítido, sem mudar a página', async ({ visit }) => {
    const [link] = await sendEnvelope({ documents: [[A3_LANDSCAPE, A4, A4]] });
    const page = await visit(PHONE);
    await page.goto(link);
    await allVisibleDrawn(page);
    await page.locator('[data-page="1"]').evaluate((el) => window.scrollBy(0, el.getBoundingClientRect().top - 60));
    const [before] = await sheets(page);
    const cdp = await page.context().newCDPSession(page);
    await cdp.send('Emulation.setPageScaleFactor', { pageScaleFactor: 4 });
    await expect.poll(async () => (await sheets(page))[0].pixels).toBeGreaterThan(before.pixels * 2);
    expect((await sheets(page))[0].width).toBe(before.width);
});

test.describe('o que não aparece não se assina', () => {
    test.use({ expectedErrors: /Failed to (load|fetch)|O leitor de PDF não carregou|Warning: (#get(Wasm|Js)Instance|Unable to decode image|getOperatorList - ignoring XObject|Dependent image)/ });

    const sign = async (page: Page) => {
        await signButton(page).click();
        await expect(page.getByRole('dialog', { name: 'Confirmar assinatura' })).toBeVisible();
    };
    const refuse = async (page: Page) => {
        await signButton(page).click();
        await expect(page.getByText('Selecione Tentar de novo antes de assinar.')).toBeVisible();
        await expect(page.getByRole('dialog')).toHaveCount(0);
    };

    for (const [what, blocked] of [['o documento', '**/documentos/*'], ['o leitor', '**/pdfWorker-*.js']]) {
        test(`${what} não carregou: a página diz o que fazer e tentar de novo resolve`, async ({ visit }) => {
            const [link] = await sendEnvelope();
            const page = await visit(PHONE);
            await page.route(blocked, (route) => route.abort());
            await page.goto(link);
            await expect(page.getByText('Não foi possível abrir o documento.')).toBeVisible();
            await expect(page.getByText('Confira a sua conexão e tente de novo.')).toBeVisible();
            await refuse(page);
            await page.unroute(blocked);
            await page.getByRole('button', { name: 'Tentar de novo' }).click();
            await allVisibleDrawn(page);
            await sign(page);
        });
    }

    test('a imagem da folha não pôde ser lida: a folha avisa e tentar de novo a mostra', async ({ visit }) => {
        // A segunda folha guarda o texto como máscara, e o pdf.js não acusa a falta dela em nada que devolve.
        const [link] = await sendEnvelope({ documents: ['digitalizado-jbig2.pdf'] });
        const page = await visit(PHONE);
        await page.route('**/wasm/*', (route) => route.abort());
        await page.goto(link);
        await expect(page.locator('[data-page="1"]').getByText('Esta página não apareceu por inteiro.')).toBeVisible();
        await page.locator('[data-page="2"]').scrollIntoViewIfNeeded();
        await expect(page.locator('[data-page="2"]').getByText('Esta página não apareceu por inteiro.')).toBeVisible();
        await refuse(page);
        await page.unroute('**/wasm/*');
        await page.locator('[data-page="1"]').getByRole('button', { name: 'Tentar de novo' }).click();
        await expect.poll(() => ink(page, 1)).toBeGreaterThan(3);
        await page.locator('[data-page="2"]').scrollIntoViewIfNeeded();
        await expect.poll(() => ink(page, 2)).toBeGreaterThan(3);
        await sign(page);
    });

    test('documento demorando para abrir: Assinar espera por ele', async ({ visit }) => {
        const [link] = await sendEnvelope({ documents: ['contrato-teste.pdf', 'digitalizado-fax-g4.pdf'] });
        const page = await visit(DESKTOP);
        let release = () => {};
        let requests = 0;
        await page.route('**/documentos/*', async (route) => {
            if (++requests === 2) await new Promise<void>((resolve) => (release = resolve));
            await route.continue();
        });
        await page.goto(link);
        await expect(page.locator('[data-page] canvas').first()).toBeVisible();
        await expect(signButton(page)).toBeDisabled();
        release();
        await expect(signButton(page)).toBeEnabled();
        await sign(page);
    });
});
