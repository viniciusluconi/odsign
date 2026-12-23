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
