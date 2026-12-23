import type { Page } from '@playwright/test';
import { DESKTOP, PHONE, expect, test } from './support';
import { card, enter, newEnvelope, newOwner, sideways } from './telas';

/** Preparar: o que a pessoa digita não se perde, e o erro fica com quem errou. */
const PEOPLE = [{ name: 'Ana Um', email: 'ana@example.com' }, { name: 'Beto Dois', email: 'beto@example.com' }, { name: 'Caio Três', email: 'caio@example.com' }];
const send = (page: Page) => page.getByRole('button', { name: 'Enviar para assinatura' });
const names = (page: Page) => page.getByRole('combobox', { name: 'Nome' });
const values = (page: Page) => names(page).evaluateAll((all) => all.map((el) => (el as HTMLInputElement).value));
const numbers = (page: Page) => page.getByRole('spinbutton', { name: 'Ordem' }).evaluateAll((all) => all.map((el) => (el as HTMLInputElement).value));

test('definir a ordem numera a lista, e desmarcar guarda os números', async ({ visit }) => {
    const owner = await newOwner();
    const page = await visit(DESKTOP);
    const url = await newEnvelope(owner, { subject: 'Contrato em ordem', people: PEOPLE });
    await enter(page, owner, `${url}/preparar`);
    const order = page.getByRole('checkbox', { name: 'Definir a ordem de assinatura' });
    await order.check();
    expect(await numbers(page)).toEqual(['1', '2', '3']);
    await page.getByRole('spinbutton', { name: 'Ordem' }).nth(2).fill('1');
    await page.keyboard.press('Tab');
    await expect(names(page).nth(1)).toHaveValue('Caio Três');
    await order.uncheck();
    await order.check();
    expect(await numbers(page)).toEqual(['1', '1', '2']);

    // Só a primeira vez recebe o convite.
    await send(page).click();
    await page.getByRole('link', { name: 'Contrato em ordem' }).first().click();
    await expect(page.getByText('Falta: Ana Um e Caio Três')).toBeVisible();
});

test('Sou o único signatário: desmarcar devolve quem estava na lista', async ({ visit }) => {
    const owner = await newOwner();
    const page = await visit(DESKTOP);
    await enter(page, owner, `${await newEnvelope(owner, { people: PEOPLE })}/preparar`);
    await names(page).first().fill('Ana Maria Um');
    const alone = page.getByRole('checkbox', { name: 'Sou o único signatário' });
    await alone.check();
    expect(await values(page)).toEqual(['Rita Remetente']);
    await alone.uncheck();
    expect(await values(page)).toEqual(['Ana Maria Um', 'Beto Dois', 'Caio Três']);

    // Rascunho que já tinha só a pessoa: desmarcar abre o lugar da próxima, sem apagar nada.
    await alone.check();
    await page.getByRole('button', { name: 'Guardar e fechar' }).click();
    await page.getByRole('button', { name: /^Editar/ }).first().click();
    await alone.uncheck();
    expect(await values(page)).toEqual(['Rita Remetente', '']);
    await expect(alone).not.toBeChecked();
});

test('o erro continua com a pessoa ao remover, e o rascunho guarda o e-mail pela metade', async ({ visit }) => {
    const owner = await newOwner();
    const page = await visit(DESKTOP);
    const url = await newEnvelope(owner, { people: PEOPLE });
    await enter(page, owner, `${url}/preparar`);
    await card(page, 'Caio Três').getByRole('textbox', { name: 'E-mail' }).fill('caio@');
    await send(page).click();
    const error = (name: string) => card(page, name).getByText('Informe um e-mail válido.');
    await expect(error('Caio Três')).toBeVisible();
    await page.getByRole('button', { name: 'Remover Ana Um' }).click();
    await expect(error('Caio Três')).toBeVisible();
    await expect(error('Beto Dois')).toHaveCount(0);

    await page.getByRole('button', { name: 'Guardar e fechar' }).click();
    await expect(page.getByText('Rascunho salvo.')).toBeVisible();
    await page.goto(`${url}/preparar`);
    await expect(card(page, 'Caio Três').getByRole('textbox', { name: 'E-mail' })).toHaveValue('caio@');
});

for (const [screen, where] of [[PHONE, 'celular'], [DESKTOP, 'computador']] as const)
    test(`${where}: excluir um documento do rascunho pede confirmação`, async ({ visit }) => {
        const owner = await newOwner();
        const page = await visit(screen);
        await enter(page, owner, `${await newEnvelope(owner)}/preparar`);
        const remove = page.getByRole('button', { name: 'Excluir contrato.pdf' });
        const dialog = page.getByRole('dialog', { name: 'Excluir o documento?' });
        await remove.click();
        await expect(dialog.getByText('contrato.pdf')).toBeVisible();
        expect(await sideways(page)).toBe(0);
        await dialog.getByRole('button', { name: 'Cancelar' }).click();
        await expect(dialog).toHaveCount(0);
        await page.reload();
        await remove.click();
        await dialog.getByRole('button', { name: 'Excluir', exact: true }).click();
        await expect(dialog).toHaveCount(0);
        await expect(remove).toHaveCount(0);
        await page.reload();
        await expect(page.getByText('Enviar documentos')).toBeVisible();
    });

test('cinquenta pessoas: a lista está cheia, e o botão diz por quê', async ({ visit }) => {
    const owner = await newOwner();
    const page = await visit(DESKTOP);
    await enter(page, owner, `${await newEnvelope(owner, { people: Array.from({ length: 49 }, () => ({})) })}/preparar`);
    const add = page.getByRole('button', { name: 'Adicionar destinatário', exact: true });
    await add.click();
    await expect(add).toBeDisabled();
    await expect(add).toHaveAccessibleDescription('O envelope vai até 50 pessoas.');
    await expect(names(page)).toHaveCount(50);
});

test.describe('Enviar que não deu certo: o que foi digitado continua na tela', () => {
    test.use({ expectedErrors: /Failed to load resource/ });
    const typed = async (page: Page) => {
        expect(await values(page)).toEqual(['Ana Um', 'Pessoa digitada agora']);
        await expect(page.getByRole('textbox', { name: 'Assunto' })).toHaveValue('Assunto digitado agora');
    };

    test('sessão vencida, sem internet e servidor fora', async ({ visit }) => {
        const owner = await newOwner();
        const page = await visit(DESKTOP);
        const url = `${await newEnvelope(owner, { people: PEOPLE.slice(0, 1) })}/preparar`;
        await enter(page, owner, url);
        await page.getByRole('button', { name: 'Adicionar destinatário', exact: true }).click();
        await names(page).nth(1).fill('Pessoa digitada agora');
        await page.getByRole('textbox', { name: 'E-mail' }).nth(1).fill('nova@example.com');
        await page.getByRole('textbox', { name: 'Assunto' }).fill('Assunto digitado agora');

        // O servidor falhou ao salvar e continua fora do ar: a resposta é a página de erro.
        const error = { component: 'Error', props: { status: 500, message: 'O servidor está em manutenção.', errors: {} }, url, version: null };
        await page.route(`**${url.replace('/preparar', '')}`, (route) => route.fulfill({ status: 500, headers: { 'X-Inertia': 'true' }, contentType: 'application/json', body: JSON.stringify(error) }), { times: 1 });
        await send(page).click();
        await expect(page.getByText('O servidor está em manutenção.')).toBeVisible();
        await typed(page);

        await page.context().setOffline(true);
        await send(page).click();
        await expect(page.getByText('Sem conexão. Confira a internet e tente de novo.')).toBeVisible();
        await typed(page);
        await page.context().setOffline(false);

        await page.context().clearCookies();
        await send(page).click();
        await expect(page.getByText('Sua sessão expirou. Entre de novo e tente outra vez: o que você digitou continua aqui.')).toBeVisible();
        await typed(page);
        const [login] = await Promise.all([page.context().waitForEvent('page'), page.getByRole('button', { name: 'Entrar' }).click()]);
        await expect(login.getByRole('heading', { name: 'Entrar' })).toBeVisible();
        await enter(login, owner);
        await send(page).click();
        await expect(page.getByText('Envelope enviado para assinatura.')).toBeVisible();
    });
});

test('nome com emoji ou de outro alfabeto: Preparar diz o que não sai no documento assinado', async ({ visit }) => {
    const owner = await newOwner();
    const page = await visit();
    await enter(page, owner, `${await newEnvelope(owner, { people: PEOPLE })}/preparar`);
    await names(page).first().fill('João 🚀 Łukasz 👩‍💻 D’Ávila');
    await expect(page.getByText('No documento assinado, o nome sai sem 🚀 👩 💻')).toBeVisible();
    await names(page).first().fill('山田');
    await expect(page.getByText('este nome não aparece: escreva com letras como as do português')).toBeVisible();
    await names(page).first().fill('João Łukasz D’Ávila');
    await expect(page.getByText('No documento assinado,')).toHaveCount(0);
});

/** PDF fictício de uma página, menor que o carimbo do ODSign e com uma assinatura digital. */
function signedLabel(): Buffer {
    const drawing = '0 0 0 rg 0 20 100 2 re 0 40 100 2 re 0 60 100 2 re 0 80 100 2 re f';
    const objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Count 1 /Kids [3 0 R] >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 100 100] /Resources << >> /Contents 4 0 R >>',
        `<< /Length ${drawing.length} >>\nstream\n${drawing}\nendstream`,
        '<< /Type /Sig /Filter /Adobe.PPKLite /ByteRange [0 840 960 240] /Contents <3000> >>',
    ];
    let pdf = '%PDF-1.7\n';
    const at = objects.map((body, i) => {
        const offset = pdf.length;
        pdf += `${i + 1} 0 obj\n${body}\nendobj\n`;
        return `${String(offset).padStart(10, '0')} 00000 n \n`;
    });
    return Buffer.from(`${pdf}xref\n0 6\n0000000000 65535 f \n${at.join('')}trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n${pdf.length}\n%%EOF\n`, 'latin1');
}

test('antes do envio, a linha do documento diz o que não vai para o documento assinado', async ({ visit }) => {
    const owner = await newOwner();
    const page = await visit();
    const url = await newEnvelope(owner, { subject: 'Aditivo do contrato', people: PEOPLE });
    await enter(page, owner, `${url}/preparar`);
    await page.locator('input[type=file]').setInputFiles({ name: 'etiqueta.pdf', mimeType: 'application/pdf', buffer: signedLabel() });
    const line = page.getByRole('listitem').filter({ hasText: 'etiqueta.pdf' });
    await expect(line.getByText('A assinatura digital deste PDF não vale no documento assinado.')).toBeVisible();
    await expect(line.getByText('Sem espaço em branco na página: o carimbo do ODSign fica só na trilha de assinaturas.')).toBeVisible();
    await card(page, 'Ana Um').getByRole('checkbox', { name: 'Rubricar todas as páginas' }).check();
    await expect(line.getByText(/o carimbo do ODSign e as rubricas ficam só na trilha/)).toBeVisible();
    await expect(page.getByRole('listitem').filter({ hasText: 'contrato.pdf' }).getByText('Sem espaço')).toHaveCount(0);
    expect(await sideways(page)).toBe(0);

    await send(page).click();
    await page.getByRole('link', { name: 'Aditivo do contrato' }).first().click();
    await expect(page.getByRole('link', { name: /Arquivo com a assinatura digital/ })).toHaveAttribute('href', /\/enviado$/);
});
