import type { Page } from '@playwright/test';
import { DESKTOP, PHONE, expect, newAccount, test } from './support';
import { sideways } from './telas';

const field = (page: Page) => page.getByLabel(/^E-mail ou número de telefone/);
const password = (page: Page) => page.getByLabel(/^Senha/);
/** Fechada, a senha fica na página (para o gerenciador de senhas), recortada e fora do alcance de quem navega. */
const closed = (page: Page) => expect(page.locator('[inert]', { has: page.locator('#password') })).toHaveCSS('height', '0px');
const submit = (page: Page, name: 'Continuar' | 'Entrar') => page.getByRole('button', { name, exact: true });

test('e-mail: a senha desliza por baixo, sem tirar o foco, e a entrada é a de sempre', async ({ visit }) => {
    const { email } = await newAccount();
    const page = await visit(PHONE);
    await page.goto('/login');
    const google = page.getByRole('link', { name: 'Continuar com o Google' });
    await expect(google).toBeVisible();
    const before = await google.boundingBox();
    await closed(page);
    await closed(page);
    await field(page).pressSequentially(email);
    await expect(page.locator('[inert]')).toHaveCount(0);
    await expect(field(page)).toBeFocused();
    expect((await google.boundingBox())?.y).toBe(before?.y);
    expect(await sideways(page)).toBe(0);
    await page.keyboard.press('Enter');
    await expect(password(page)).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(page.getByText('Digite a senha.')).toBeVisible();
    // Aberta com o foco dentro, a senha aparece inteira, com o rótulo.
    expect(await page.locator('#password').evaluate((el) => el.closest('.min-h-0')?.scrollTop)).toBe(0);
    await password(page).fill('senha-de-teste');
    await submit(page, 'Entrar').click();
    await page.waitForURL((url) => !url.pathname.startsWith('/login'));
});

test('telefone: a máscara, o código pelo WhatsApp e a troca para SMS, sem senha', async ({ visit }) => {
    const page = await visit(PHONE);
    await page.goto('/login');
    await field(page).pressSequentially('45991234567');
    await expect(field(page)).toHaveValue('(45) 99123-4567');
    await closed(page);
    await submit(page, 'Continuar').click();
    await page.waitForURL('**/login/codigo');
    await expect(page.getByText('+55 45 •••••-4567')).toBeVisible();
    await expect(page.getByText('o código chega pelo WhatsApp')).toBeVisible();
    await expect(page.getByText(/Reenviar código em \d:\d\d/)).toBeVisible();
    expect(await sideways(page)).toBe(0);
    await page.getByRole('button', { name: 'Receber por SMS' }).click();
    await expect(page.getByText('o código chega por SMS')).toBeVisible();
    await expect(page.getByRole('button', { name: /^Receber pelo WhatsApp em \d:\d\d/ })).toBeDisabled();
    await page.getByLabel('Código de 6 dígitos').fill('123456');
    await submit(page, 'Entrar').click();
    await expect(page.getByText('Código incorreto ou expirado.')).toBeVisible();
    await page.getByRole('link', { name: 'Entrar com o e-mail' }).click();
    await expect(field(page)).toHaveValue('');
});

test('o campo não atrapalha o e-mail que começa com números nem aceita o que não é nenhum dos dois', async ({ visit }) => {
    const page = await visit(DESKTOP);
    await page.goto('/login');
    for (const email of ['2024loja@example.com', '45991234567@example.com', '5511987654321@example.com', '55991234567890@example.com', '11-22@example.com', '2024.loja@example.com', '1a@example.com']) {
        await field(page).fill('');
        await field(page).pressSequentially(email);
        await expect(field(page)).toHaveValue(email);
        await expect(page.locator('[inert]')).toHaveCount(0);
    }
    // O telefone fecha a senha; com o 55 na frente, fica como foi digitado (pode ser o começo de um e-mail) e vale como telefone.
    await field(page).fill('+55 11 98765-4321');
    await closed(page);
    await field(page).fill('5511987654321');
    await expect(field(page)).toHaveValue('5511987654321');
    await closed(page);
    for (const [typed, message] of [['ana', 'Informe um e-mail ou um número de telefone com DDD.'], ['(11) 9876', 'Informe um número de telefone válido, com DDD.']]) {
        await field(page).fill(typed);
        await submit(page, 'Continuar').click();
        await expect(page.getByText(message)).toBeVisible();
        await expect(page).toHaveURL(/\/login$/);
    }
});

test('cadastro: o e-mail errado se corrige na etapa do código, sem preencher tudo de novo', async ({ visit }) => {
    const unique = Date.now();
    const page = await visit(PHONE);
    await page.goto('/cadastro');
    await page.getByLabel(/^E-mail/).fill(`errado-${unique}@gmail.com`);
    await page.getByRole('button', { name: 'Começar agora' }).click();
    await page.getByLabel(/^Nome/).fill('Maria');
    await page.getByLabel(/^Sobrenome/).fill('Silva');
    await page.getByLabel(/^Crie uma senha/).fill('senha-de-teste');
    await page.getByRole('button', { name: 'Próxima' }).click();
    await expect(page.getByRole('heading', { name: 'Confirme seu e-mail' })).toBeVisible();
    await page.getByRole('link', { name: 'Corrigir e-mail' }).click();
    await expect(page.getByLabel(/^E-mail/)).toHaveValue(`errado-${unique}@gmail.com`);
    expect(await sideways(page)).toBe(0);
    await page.getByLabel(/^E-mail/).fill(`certo-${unique}@gmail.com`);
    await page.getByRole('button', { name: 'Enviar código' }).click();
    await expect(page.getByRole('heading', { name: 'Confirme seu e-mail' })).toBeVisible();
    await expect(page.getByRole('main').getByText(`certo-${unique}@gmail.com`).last()).toBeVisible();
    expect(await sideways(page)).toBe(0);
});
