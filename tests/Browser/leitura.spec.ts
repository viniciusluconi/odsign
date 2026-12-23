import type { Page } from '@playwright/test';
import { DESKTOP, PHONE, draw, expect, sendEnvelope, signButton, test } from './support';
import { enter, newEnvelope, newOwner, sideways } from './telas';

/** Ler, preencher e entrar em qualquer aparelho, com o dedo, o teclado ou o leitor de tela. */
const board = (page: Page) => page.getByLabel('Desenhe sua assinatura');

test('mensagem com um link comprido: a página fica na largura do celular, com o Assinar à vista', async ({ visit }) => {
    const message = `Segue a pasta do contrato: https://drive.google.com/drive/folders/${'1aB2cD3eF4'.repeat(6)}?usp=sharing\nDúvidas: ${'comercial.'.repeat(5)}empresa@example.com`;
    const [link] = await sendEnvelope({ attrs: { message } });
    const page = await visit(PHONE);
    await page.goto(link);
    await expect(page.getByText('Segue a pasta do contrato')).toBeVisible();
    expect(await sideways(page)).toBe(0);
    await expect(signButton(page)).toBeInViewport({ ratio: 1 });
});

test('código das duas etapas: o cursor já está nele, e quem digita direto não perde nada', async ({ visit }) => {
    const { email } = await newOwner({ account: null });
    const page = await visit(DESKTOP);
    await page.goto('/login');
    await expect(page.getByLabel(/^E-mail/)).toBeFocused();
    await page.keyboard.type(email);
    await page.getByLabel(/^Senha/).fill('senha-de-teste');
    await page.keyboard.press('Enter');
    const code = page.getByRole('textbox', { name: 'Código' });
    await expect(code).toBeFocused();
    await page.keyboard.type('123456');
    await expect(code).toHaveValue('123456');
});
