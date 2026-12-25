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

test('convite do celular: um botão para cada canal, sem SMS para fora do Brasil, e o Agora não não volta', async ({ visit }) => {
    const page = await visit(PHONE);
    await enter(page, await newOwner());
    const invite = page.getByText('Entre sem senha, só com o celular');
    await expect(invite).toBeVisible();
    expect(await sideways(page)).toBeLessThanOrEqual(0);
    await page.getByRole('link', { name: 'Confirmar celular' }).click();
    await page.waitForURL('**/confirmar-celular');
    const phone = page.getByLabel(/^Celular/);
    const sms = page.getByRole('button', { name: 'Receber por SMS' });
    await phone.fill('11987654321');
    await expect(page.getByRole('button', { name: 'Receber código pelo WhatsApp' })).toBeEnabled();
    await expect(sms).toBeEnabled();
    await phone.fill('+351912345678');
    await expect(page.getByRole('button', { name: 'Receber código pelo WhatsApp' })).toBeEnabled();
    await expect(sms).toHaveCount(0);
    expect(await sideways(page)).toBeLessThanOrEqual(0);
    await page.getByRole('button', { name: 'Agora não' }).click();
    await page.waitForURL((url) => url.pathname === '/');
    await expect(page.getByText('Enviar documentos')).toBeVisible();
    await expect(invite).toHaveCount(0);
    await page.reload();
    await expect(page.getByText('Enviar documentos')).toBeVisible();
    await expect(invite).toHaveCount(0);
});

test('Agora não no próprio Início tira o convite, e Meu perfil continua confirmando o celular', async ({ visit }) => {
    const page = await visit(DESKTOP);
    await enter(page, await newOwner());
    await page.getByRole('button', { name: 'Agora não' }).click();
    await expect(page.getByText('Entre sem senha, só com o celular')).toHaveCount(0);
    await page.waitForLoadState('networkidle');
    await page.goto('/configuracoes/perfil');
    await page.getByRole('link', { name: 'Adicionar celular' }).click();
    await page.getByRole('link', { name: 'Voltar ao perfil' }).click();
    await expect(page.getByText('Nenhum celular cadastrado.')).toBeVisible();
    await page.goto('/');
    await expect(page.getByText('Enviar documentos')).toBeVisible();
    await expect(page.getByText('Entre sem senha, só com o celular')).toHaveCount(0);
});
