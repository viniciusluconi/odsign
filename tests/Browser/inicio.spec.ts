import { DESKTOP, PHONE, expect, test } from './support';
import { enter, newEnvelope, newOwner, sideways } from './telas';

/** Início pela ordem do trabalho (24/12/2026): o que precisa da pessoa, o que está em andamento e os números. */
test('Início: assinar vem antes do que está com os outros, Lembrar avisa ali mesmo e tudo cabe no celular', async ({ visit }) => {
    const owner = await newOwner({ name: 'Rita Remetente' });
    await newEnvelope(owner, { subject: 'Contrato que a Rita assina', people: [{ name: 'Rita Remetente', email: owner.email }], send: true });
    await newEnvelope(owner, { subject: 'Contrato com a Ana', people: [{ name: 'Ana Souza', email: 'ana@example.com' }], send: true });
    for (const device of [DESKTOP, PHONE]) {
        const page = await visit(device);
        await enter(page, owner);
        const titles = page.locator('.ods-home-column h2');
        await expect(titles).toHaveText(['Precisa de você (1)', 'Em andamento']);
        await expect(page.getByRole('button', { name: 'Assinar Contrato que a Rita assina' })).toBeVisible();
        expect(await sideways(page)).toBeLessThanOrEqual(0);
    }
    const page = await visit(DESKTOP);
    await enter(page, owner);
    await page.getByRole('button', { name: 'Lembrar Ana Souza de Contrato com a Ana' }).click();
    await expect(page.locator('.ods-snackbar')).toBeVisible();
    await expect(page).toHaveURL(/\/$/);
});

test('Início: o número zerado abre uma lista que diz o que falta, sem pedir outro termo', async ({ visit }) => {
    const page = await visit(DESKTOP);
    await enter(page, await newOwner());
    await page.getByRole('navigation', { name: 'Resumo dos envelopes' }).getByRole('link', { name: 'Em andamento 0' }).click();
    await expect(page.getByText('Nenhum envelope em curso')).toBeVisible();
    await expect(page.getByText('Nenhum resultado')).toHaveCount(0);
});
