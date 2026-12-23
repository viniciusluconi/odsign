import type { Page } from '@playwright/test';
import { CPF, DESKTOP, PHONE, expect, sendEnvelope, signButton, test } from './support';

const dialog = (page: Page) => page.getByRole('dialog');
const next = (page: Page) => dialog(page).getByRole('button', { name: 'Continuar' });
const field = (page: Page, name: 'CPF' | 'CNPJ') => dialog(page).getByRole('textbox', { name, exact: true });

test('CPF ou CNPJ: o rótulo é o do número informado, que aparece parcialmente oculto', async ({ visit }) => {
    const [link] = await sendEnvelope({ people: [{ auth_method: 'email', require_tax_id: true }] });
    const page = await visit(PHONE);
    await page.goto(link);
    await signButton(page).click();
    await field(page, 'CPF').pressSequentially('11222333000181');
    await expect(field(page, 'CNPJ')).toHaveValue('11.222.333/0001-81');
    await next(page).click();
    await page.getByRole('dialog', { name: 'Assinar com código por e-mail' }).getByRole('button', { name: 'Cancelar' }).click();
    await expect(page.getByText('CNPJ 11.222.•••/••••-81')).toBeVisible();

    await page.getByRole('button', { name: 'Alterar o CNPJ' }).click();
    await expect(field(page, 'CPF')).toHaveValue('');
    await field(page, 'CPF').pressSequentially(CPF.replace(/\D/g, ''));
    await next(page).click();
    await expect(dialog(page)).toHaveCount(0);
    const cpf = page.getByText(`CPF •••.${CPF.slice(4, 11)}-••`);
    await expect(cpf).toBeVisible();
    await page.reload();
    await expect(cpf).toBeVisible();
});

test('colar o número funciona, com letras ou com o nome na frente', async ({ visit }) => {
    const [link] = await sendEnvelope({ people: [{ require_tax_id: true }, {}] });
    const page = await visit(DESKTOP);
    await page.goto(link);
    await signButton(page).click();
    await dialog(page).getByRole('textbox').fill(`CPF: ${CPF}`);
    await expect(field(page, 'CPF')).toHaveValue(CPF);
    await expect(dialog(page).getByText('CPF conferido')).toBeVisible();
    for (const text of ['12.ABC.345/01DE-35', 'cnpj 12abc34501de35']) {
        await dialog(page).getByRole('textbox').fill(text);
        await expect(field(page, 'CNPJ')).toHaveValue('12.ABC.345/01DE-35');
        await expect(dialog(page).getByText('CNPJ conferido')).toBeVisible();
    }
    await next(page).click();
    await expect(page.getByText('CNPJ 12.ABC.•••/••••-35')).toBeVisible();
});

test('testemunha: a janela pede só o CPF', async ({ visit }) => {
    const [link] = await sendEnvelope({ people: [{ sign_as: ['witness'] }, {}] });
    const page = await visit(PHONE);
    await page.goto(link);
    await signButton(page).click();
    await expect(field(page, 'CPF')).toBeVisible();
    await expect(dialog(page).getByText('CNPJ')).toHaveCount(0);
    await field(page, 'CPF').pressSequentially(`${CPF.replace(/\D/g, '')}99`);
    await expect(field(page, 'CPF')).toHaveValue(CPF);
    await next(page).click();
    await expect(dialog(page).getByRole('button', { name: 'Confirmar e assinar' })).toBeVisible();
});
