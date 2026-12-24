import { DESKTOP, PHONE, expect, test } from './support';
import { enter, newEnvelope, newOwner, sideways } from './telas';

/** Início pela ordem do trabalho (24/12/2026): o que precisa da pessoa, o que está em andamento e os últimos. */
test('Início: assinar vem antes do que está com os outros, Lembrar avisa ali mesmo e tudo cabe no celular', async ({ visit }) => {
    const owner = await newOwner({ name: 'Rita Remetente' });
    await newEnvelope(owner, { subject: 'Contrato que a Rita assina', people: [{ name: 'Rita Remetente', email: owner.email }], send: true });
    await newEnvelope(owner, { subject: 'Contrato com a Ana', people: [{ name: 'Ana Souza', email: 'ana@example.com' }], send: true });
    for (const device of [DESKTOP, PHONE]) {
        const page = await visit(device);
        await enter(page, owner);
        const titles = page.locator('.ods-home-column h2');
        await expect(titles).toHaveText(['Precisa de você (1)', 'Em andamento', 'Últimos envelopes', 'Nenhum envelope por aqui ainda']);
        await expect(page.getByRole('button', { name: 'Assinar Contrato que a Rita assina' })).toBeVisible();
        expect(await sideways(page)).toBeLessThanOrEqual(0);
    }
    const page = await visit(DESKTOP);
    await enter(page, owner);
    await page.getByRole('button', { name: 'Lembrar Ana Souza de Contrato com a Ana' }).click();
    await expect(page.locator('.ods-snackbar')).toBeVisible();
    await expect(page).toHaveURL(/\/$/);
});

test('Envelopes em andamento sem nenhum: a lista vazia diz o que falta, sem pedir outro termo', async ({ visit }) => {
    const page = await visit(DESKTOP);
    await enter(page, await newOwner(), '/envelopes?folder=inprogress&date=all');
    await expect(page.getByText('Nenhum envelope em curso')).toBeVisible();
    await expect(page.getByText('Nenhum resultado')).toHaveCount(0);
});

test('Início: Em andamento e Últimos envelopes lado a lado no computador e um embaixo do outro no celular', async ({ visit }) => {
    const owner = await newOwner();
    for (let i = 1; i <= 7; i++) await newEnvelope(owner, { subject: `Contrato ${i}`, people: [{ name: 'Ana Souza', email: 'ana@example.com' }], send: true });
    for (const [device, together] of [[{ viewport: { width: 1536, height: 800 } }, true], [PHONE, false]] as const) {
        const page = await visit(device);
        await enter(page, owner);
        const [progress, recent] = await page.locator('.ods-home-pair section:has(#em-andamento, #ultimos-envelopes)').evaluateAll((all) => all.map((el) => el.getBoundingClientRect().top));
        expect(progress === recent).toBe(together);
        await expect(page.getByRole('region', { name: 'Últimos envelopes' }).getByRole('listitem')).toHaveCount(2);
        expect(await sideways(page)).toBeLessThanOrEqual(0);
    }
});
