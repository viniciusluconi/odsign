import type { Page, Route } from '@playwright/test';
import { DESKTOP, PHONE, expect, login, newAccount, test } from './support';
import { sideways } from './telas';

/** Pague pelo uso e excedente em Plano e cobrança, no menu e no Início, com os dados de conta.php; o Asaas é simulado na resposta do app. */

// O navegador escreve no console todo pedido que falha; aqui eles falham de propósito.
test.use({ expectedErrors: /Failed to load resource/ });

const PIXEL = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
const json = (body: unknown, status = 200) => (route: Route) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });

async function open(page: Page, data: Record<string, unknown>, url = '/configuracoes/plano'): Promise<void> {
    await login(page, (await newAccount({ plan: 'Starter', ...data })).email);
    await page.goto(url);
    await expect(page.locator('main h1')).toBeVisible();
}

test('ativar: a janela diz o preço, o limite e quando cobra, e só vale com a autorização', async ({ visit }) => {
    for (const device of [PHONE, DESKTOP]) {
        const page = await visit(device);
        await open(page, { usage: { card: true } });
        await page.getByRole('button', { name: 'Ativar', exact: true }).click();
        const dialog = page.getByRole('dialog', { name: 'Ativar o Pague pelo uso' });
        await expect(dialog).toContainText('Nada é cobrado agora.');
        await expect(dialog).toContainText('1º ao 10º');
        await expect(dialog).toContainText('50 envelopes por mês');
        await dialog.getByRole('button', { name: 'Ativar' }).click();
        await expect(dialog.getByText('Autorize a cobrança no cartão para continuar.')).toBeVisible();
        await dialog.getByRole('checkbox').check();
        await dialog.getByRole('button', { name: 'Ativar' }).click();
        await expect(dialog).toBeHidden();
        await expect(page.getByText('Neste mês, até agora')).toBeVisible();
        expect(await sideways(page)).toBe(0);
    }
});

test('sem cartão: o formulário aponta o erro no campo e o cartão recusado diz o motivo', async ({ visit }) => {
    const page = await visit(PHONE);
    await open(page, { usage: {} });
    await page.getByRole('button', { name: 'Ativar', exact: true }).click();
    const dialog = page.getByRole('dialog', { name: 'Ativar o Pague pelo uso' });
    await dialog.getByRole('checkbox').check();
    await dialog.getByLabel('Número do cartão').fill('4111 1111 1111 1112');
    await dialog.getByRole('button', { name: 'Ativar' }).click();
    await expect(dialog.getByLabel('Número do cartão')).toBeFocused();
    await dialog.getByLabel('Número do cartão').fill('4111 1111 1111 1111');
    await dialog.getByLabel('Validade').fill('12/30');
    await dialog.getByLabel('CVV').fill('123');
    await dialog.getByLabel('Nome impresso no cartão').fill('RITA REMETENTE');
    await dialog.getByLabel('Celular').fill('(11) 98765-4321');
    await dialog.getByLabel('CEP').fill('01310-100');
    await dialog.getByLabel('Número do endereço').fill('100');
    await page.route('**/configuracoes/plano/cartao', json({ message: 'O cartão não foi aceito. Transação não autorizada.' }, 422));
    await dialog.getByRole('button', { name: 'Ativar' }).click();
    await expect(dialog.getByText('O cartão não foi aceito. Transação não autorizada.')).toBeVisible();
    await expect(dialog.getByLabel('CVV')).toHaveValue('');
});

test('fatura recusada: a faixa do Início leva a ela, e o Pix aparece na janela', async ({ visit }) => {
    for (const device of [PHONE, DESKTOP]) {
        const page = await visit(device);
        await open(page, { usage: { on: true, card: true, sent: 8, invoices: [{ envelopes: 35, status: 'paid' }, { envelopes: 14, status: 'open', result: 'declined', attempts: 1 }] } }, '/');
        const banner = page.getByRole('region', { name: /^Falta pagar a fatura de/ });
        await expect(banner).toContainText('R$ 17,91');
        expect(await sideways(page)).toBe(0);
        await banner.getByRole('link', { name: 'Pagar agora' }).click();
        await page.route('**/configuracoes/plano/faturas/*/pix', json({ pix: { image: PIXEL, payload: '00020126PIX' }, value: 17.91 }));
        await page.getByRole('button', { name: /^Pagar a fatura/ }).click();
        const dialog = page.getByRole('dialog', { name: /^Fatura de/ });
        await expect(dialog).toContainText('9 envelopes × R$ 1,99');
        await dialog.getByRole('button', { name: 'Pagar com Pix' }).click();
        await expect(dialog.getByLabel('Código Pix copia e cola')).toHaveValue('00020126PIX');
        expect(await sideways(page)).toBe(0);
    }
});

test('excedente: ligar pede a confirmação do preço, e o menu conta os que já estão na fatura', async ({ visit }) => {
    const page = await visit(DESKTOP);
    const subscription = { value: 29.9, billing_type: 'CREDIT_CARD' };
    await open(page, { plan: 'Team', subscription, usage: { card: true } });
    await page.getByRole('switch', { name: 'Continuar enviando depois do limite do plano' }).click();
    const dialog = page.getByRole('dialog', { name: 'Ligar o excedente' });
    await expect(dialog).toContainText('R$ 1,99');
    await dialog.getByRole('checkbox').check();
    await dialog.getByRole('button', { name: 'Ligar excedente' }).click();
    await expect(page.getByRole('switch', { name: 'Continuar enviando depois do limite do plano' })).toBeChecked();
    await expect(page.locator('.ods-rail-plan')).toContainText('0 excedentes na fatura');
});

test('quem não foi liberado não vê nada novo', async ({ visit }) => {
    const page = await visit(DESKTOP);
    await open(page, {});
    await expect(page.getByText('Pague pelo uso')).toHaveCount(0);
    await expect(page.locator('.ods-rail-plan')).toContainText('5 envelopes por mês');
});
