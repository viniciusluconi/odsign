import type { Page } from '@playwright/test';
import { DESKTOP, PHONE, expect, sendEnvelope, test } from './support';

// O navegador escreve no console o valor recusado (422) e o pedido que falha sem internet.
test.use({ expectedErrors: /Failed to load resource/ });

const number = { type: 'number', page: 1, x: 60, y: 300, width: 90, height: 20, required: true, label: 'Valor' };
const confirm = (page: Page) => page.getByRole('dialog').getByRole('button', { name: 'Confirmar e assinar' });
const header = (page: Page) => page.getByRole('banner').getByRole('button', { name: 'Assinar', exact: true });

test('campo recusado: continua pendente e marcado, e Assinar volta a ele', async ({ visit }) => {
    const [link] = await sendEnvelope({ people: [{}, {}], fields: [number, { ...number, y: 340, required: false, label: 'Desconto' }] });
    const page = await visit(DESKTOP);
    await page.goto(link);
    const [value, discount] = [page.getByRole('textbox', { name: 'Valor' }), page.getByRole('textbox', { name: 'Desconto' })];
    await value.fill('doze');
    await header(page).click();
    await expect(page.getByText('Digite só o número, como 1234,56.').first()).toBeVisible();
    await expect(value).toHaveAttribute('aria-invalid', 'true');
    await expect(value).toBeFocused();
    await expect(value).toHaveValue('doze');
    await expect(page.getByRole('dialog')).toHaveCount(0);

    // O opcional também: sem isso, o documento sairia sem o que a pessoa digitou.
    await value.fill('1.234,56');
    await discount.fill('dez');
    await header(page).click();
    await expect(discount).toBeFocused();
    await expect(value).toHaveAttribute('aria-invalid', 'false');
    await discount.fill('');
    await header(page).click();
    await expect(confirm(page)).toBeVisible();
    await page.reload();
    await expect(value).toHaveValue('1.234,56');
});

test('campo preenchido sem internet: vai de novo ao selecionar Assinar', async ({ visit }) => {
    const [link] = await sendEnvelope({ people: [{}, {}], fields: [number] });
    const page = await visit(DESKTOP);
    await page.goto(link);
    const value = page.getByRole('textbox', { name: 'Valor' });
    await expect(value).toBeVisible();
    await page.context().setOffline(true);
    await value.fill('10');
    await header(page).click();
    await expect(page.getByText('Sem conexão. Confira a internet e tente de novo.').first()).toBeVisible();
    await expect(confirm(page)).toHaveCount(0);
    await page.context().setOffline(false);
    await header(page).click();
    await confirm(page).click();
    await expect(page.getByText('Pronto! Você concluiu sua parte.')).toBeVisible();
});

test('sessão vencida no meio do preenchimento: depois do código, o que foi digitado continua na tela e vai ao servidor', async ({ visit }) => {
    const [link] = await sendEnvelope({ people: [{ access_code: 'casa123' }, {}], fields: [{ ...number, type: 'text', width: 200, required: false, label: 'Observação' }] });
    const page = await visit(DESKTOP);
    const unlock = async () => {
        await page.getByRole('textbox', { name: 'Código' }).fill('casa123');
        await page.getByRole('button', { name: 'Validar' }).click();
    };
    await page.goto(link);
    await unlock();
    const note = page.getByRole('textbox', { name: 'Observação' });
    await expect(note).toBeVisible();
    await page.context().clearCookies();
    await note.fill('Entregar até sexta');
    await note.blur();
    await expect(page.getByRole('heading', { name: 'Código de acesso' })).toBeVisible();
    await unlock();
    await expect(note).toHaveValue('Entregar até sexta');
    await header(page).click();
    await expect(confirm(page)).toBeVisible();
    await page.reload();
    await expect(note).toHaveValue('Entregar até sexta');
});

test('campo no celular: fica no lugar dele no papel, e rolar não apaga o texto pela metade', async ({ visit }) => {
    const [link] = await sendEnvelope({ documents: [Array.from({ length: 8 }, () => [595, 842])], people: [{}, {}], fields: [{ ...number, type: 'text', label: 'Endereço' }] });
    const page = await visit(PHONE);
    await page.goto(link);
    const field = page.getByRole('textbox', { name: 'Endereço' });
    expect(await field.evaluate((el) => el.getBoundingClientRect().top - el.parentElement!.getBoundingClientRect().top)).toBe(0);
    await field.pressSequentially('Rua das Flores');
    await page.locator('[data-page="6"]').scrollIntoViewIfNeeded();
    await expect(page.locator('[data-page="6"] canvas')).toBeVisible();
    await expect(field).toHaveValue('Rua das Flores');
});

test('assinatura adotada com a internet lenta: a tela e o que fica guardado dizem o mesmo', async ({ visit }) => {
    const labels = ['Autorizo o uso da imagem', 'Aceito a cláusula 5', 'Aceito a cláusula 6'];
    const box = (label: string, i: number) => ({ type: 'checkbox', page: 1, x: 60, y: 280 + i * 30, width: 14, height: 14, label });
    const [link] = await sendEnvelope({
        people: [{}, {}],
        fields: [...labels.map(box), { ...number, type: 'text', y: 400, width: 200, required: false, label: 'Observação' }, { type: 'signature', page: 1, x: 60, y: 460, width: 200, height: 40, required: true }],
    });
    const page = await visit(DESKTOP);
    await page.goto(link);
    // Cada pedido demora, e o primeiro da observação cai.
    let dropped = false;
    await page.route(/\/campos\/\d+$/, async (route) => {
        await new Promise((done) => setTimeout(done, 600));
        if (dropped || !route.request().postData()?.includes('sexta')) return route.fallback();
        dropped = true;
        return route.abort('connectionreset');
    });
    for (const name of labels) await page.getByRole('checkbox', { name }).check({ force: true });
    await page.getByRole('textbox', { name: 'Observação' }).fill('Entregar até sexta');
    await page.locator('[data-field-id]').last().getByRole('button').click();
    await page.getByRole('dialog').getByRole('button', { name: /Adotar/ }).click();
    await expect(page.getByRole('dialog')).toHaveCount(0);
    for (const name of labels) await expect(page.getByRole('checkbox', { name })).toBeChecked();
    await expect(page.getByRole('textbox', { name: 'Observação' })).toHaveValue('Entregar até sexta');

    await header(page).click();
    await expect(confirm(page)).toBeVisible();
    await page.reload();
    for (const name of labels) await expect(page.getByRole('checkbox', { name })).toBeChecked();
    await expect(page.getByRole('textbox', { name: 'Observação' })).toHaveValue('Entregar até sexta');
    expect(dropped).toBe(true);
});

test('código de acesso num envelope com campos: eles aparecem depois do código, sem recarregar', async ({ visit }) => {
    const [link] = await sendEnvelope({ people: [{ access_code: 'casa123' }, {}], fields: [{ ...number, type: 'text', label: 'Endereço' }] });
    const page = await visit(DESKTOP);
    await page.goto(link);
    await page.getByRole('textbox', { name: 'Código' }).fill('casa123');
    await page.getByRole('button', { name: 'Validar' }).click();
    const address = page.getByRole('textbox', { name: 'Endereço' });
    await address.fill('Rua das Flores, 10');
    await header(page).click();
    await confirm(page).click();
    await expect(page.getByText('Pronto! Você concluiu sua parte.')).toBeVisible();
});
