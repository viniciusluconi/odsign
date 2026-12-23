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

test('leitor de tela: o texto de cada página vem antes do botão Assinar', async ({ visit }) => {
    const [link] = await sendEnvelope({ documents: ['contrato-teste.pdf', 'digitalizado-fax-g4.pdf'] });
    const page = await visit(DESKTOP);
    await page.goto(link);
    await expect(page.getByRole('img', { name: 'Página 1 de 2' })).toBeVisible();
    await page.locator('[data-page]').last().scrollIntoViewIfNeeded();
    await expect(page.getByText('Esta página é uma imagem, sem texto para o leitor de tela.')).toBeAttached();
    const heard = await page.locator('main').ariaSnapshot();
    const [text, button] = [heard.indexOf('Contrato de Teste - Pagina 1'), heard.lastIndexOf('button "Assinar"')];
    expect(text).toBeGreaterThan(heard.indexOf('Página 1 de 2'));
    expect(button).toBeGreaterThan(text);
    expect(await sideways(page)).toBe(0);
});

test('campos no celular: a folga em volta vale como toque, e a rubrica pequena fica só com o ícone', async ({ visit }) => {
    const field = { page: 1, x: 60, width: 140, height: 18, required: false };
    const [link] = await sendEnvelope({
        people: [{}, {}],
        fields: [{ ...field, type: 'initials', y: 300, width: 48, height: 30 }, { ...field, type: 'text', y: 340, label: 'Cidade' }, { ...field, type: 'checkbox', y: 380, width: 14, height: 14, label: 'Li' }],
    });
    const page = await visit(PHONE);
    await page.goto(link);
    const [city, read] = [page.getByRole('textbox', { name: 'Cidade' }), page.getByRole('checkbox', { name: 'Li' })];
    await city.scrollIntoViewIfNeeded();
    await expect(page.getByRole('button', { name: 'Rubricar aqui' })).toHaveText('');
    // A borda de baixo da Cidade continua dela, mesmo dentro da folga da caixa.
    const text = (await city.boundingBox())!;
    await page.touchscreen.tap(text.x + 6, text.y + text.height - 1);
    await expect(city).toBeFocused();
    const box = (await read.boundingBox())!;
    expect(box.height).toBeLessThan(12);
    await page.touchscreen.tap(box.x + box.width / 2 + 14, box.y + box.height / 2);
    await expect(read).toBeChecked();
});

test('caixas de seleção no toque: cada uma com 44 px, da folga de cima à de baixo', async ({ visit }) => {
    const owner = await newOwner();
    const page = await visit(PHONE);
    await enter(page, owner, `${await newEnvelope(owner)}/preparar`);
    const drawing = page.getByRole('checkbox', { name: 'Assinatura na tela' });
    await drawing.scrollIntoViewIfNeeded();
    const row = (await drawing.locator('..').boundingBox())!;
    for (const [y, checked] of [[row.y - 10, true], [row.y + row.height + 10, false], [row.y + row.height / 2, true]] as const) {
        await page.touchscreen.tap(row.x + row.width / 2, y);
        await expect(drawing).toBeChecked({ checked });
    }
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
