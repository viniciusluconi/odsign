import type { Page } from '@playwright/test';
import { DESKTOP, PHONE, expect, sendEnvelope, signButton, test } from './support';
import { enter, newEnvelope, newOwner, sideways } from './telas';

/** Lista e página do envelope com nomes de verdade, a pesquisa das listas e as ações que o servidor recusa. */
const MAIL = 'sindico.administrativo.do.condominio@residencialjardimdasacacias.com.br';

test('nome comprido de quem falta: a lista continua com os assuntos e os botões à vista', async ({ visit }) => {
    const owner = await newOwner();
    await newEnvelope(owner, { subject: 'Contrato de prestação de serviços', send: true });
    await newEnvelope(owner, { subject: 'Locação de sala', people: [{ name: 'Construtora Horizonte Azul Empreendimentos Imobiliários Ltda' }, { name: 'José' }], send: true });
    const page = await visit(DESKTOP);
    await enter(page, owner, '/envelopes');
    for (const width of [1024, 1280]) {
        await page.setViewportSize({ width, height: 800 });
        const rows = page.locator('.ods-table tbody tr');
        await expect(rows).toHaveCount(2);
        for (const row of await rows.all()) expect((await row.locator('td.w-full').boundingBox())!.width, `${width} px`).toBeGreaterThanOrEqual(200);
        expect(await page.locator('.ods-table-scroll').evaluate((el) => el.scrollWidth - el.clientWidth), `${width} px`).toBe(0);
    }
    await page.locator('.truncate:visible', { hasText: 'Falta Construtora Horizonte' }).hover();
    await expect(page.getByRole('tooltip')).toHaveText('Falta Construtora Horizonte Azul Empreendimentos Imobiliários Ltda, José');
});

test('nome sem espaço na página do envelope: quebra na coluna dele, sem cobrir a situação', async ({ visit }) => {
    const owner = await newOwner({ name: MAIL });
    const url = await newEnvelope(owner, { people: [{ name: MAIL, email: MAIL }, { name: 'Ana Souza' }], send: true });
    for (const [device, widths] of [[PHONE, [390]], [DESKTOP, [1024, 1440]]] as const) {
        const page = await visit(device);
        await enter(page, owner, url);
        for (const width of widths) {
            await page.setViewportSize({ width, height: 800 });
            expect(await sideways(page), `${width} px`).toBeLessThanOrEqual(0);
            const name = page.locator('main ol').getByText(MAIL).first();
            const text = await name.evaluate((el) => {
                const range = document.createRange();
                range.selectNodeContents(el);
                return { over: Math.round(range.getBoundingClientRect().right - el.getBoundingClientRect().right), width: Math.round(el.clientWidth) };
            });
            expect(text.over, `${width} px`).toBeLessThanOrEqual(0);
            expect(text.width, `${width} px`).toBeGreaterThanOrEqual(200);
        }
    }
});

test('digitar na pesquisa e abrir outra página: a lista não puxa a pessoa de volta', async ({ visit }) => {
    const page = await visit(DESKTOP);
    await enter(page, await newOwner(), '/modelos');
    const visits: string[] = [];
    page.on('request', (r) => r.headers()['x-inertia'] && visits.push(new URL(r.url()).pathname));
    await page.getByRole('searchbox', { name: 'Pesquisar modelos' }).pressSequentially('ana');
    await page.getByRole('navigation', { name: 'Principal' }).getByRole('link', { name: 'Relatórios' }).click();
    await expect(page.getByRole('heading', { name: 'Relatórios' })).toBeVisible();
    await page.waitForTimeout(500);
    expect(visits).toEqual(['/relatorios']);

    // Na própria lista, a pesquisa segue como antes.
    await page.goto('/modelos');
    await page.getByRole('searchbox', { name: 'Pesquisar modelos' }).pressSequentially('ana');
    await expect(page).toHaveURL(/\/modelos\?.*q=ana/);
});

test('anular um envelope que já não está em curso: a janela fecha e o aviso diz o motivo', async ({ visit }) => {
    const owner = await newOwner();
    const page = await visit(DESKTOP);
    await enter(page, owner, await newEnvelope(owner, { send: true }));
    const openVoid = async (p: Page) => {
        await p.getByRole('button', { name: /^Mais ações para/ }).click();
        await p.getByRole('menuitem', { name: 'Anular' }).click();
        return p.getByRole('dialog').getByRole('button', { name: 'Anular' });
    };
    // Duas abas: a segunda ainda mostra o envelope em curso.
    const other = await page.context().newPage();
    await other.goto(page.url());
    const late = await openVoid(other);
    await (await openVoid(page)).click();
    await expect(page.getByText('foi anulado.')).toBeVisible();
    await late.click();
    await expect(other.getByText('Só é possível anular envelopes em curso.')).toBeVisible();
    await expect(other.getByRole('dialog')).toHaveCount(0);
});
