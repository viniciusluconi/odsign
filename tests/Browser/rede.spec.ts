import type { Page } from '@playwright/test';
import { CPF, PHONE, draw, expect, sendEnvelope, signButton, test, type Person } from './support';

// O navegador escreve no console todo pedido que falha; aqui eles falham de propósito.
test.use({ expectedErrors: /Failed to (load resource|fetch)|Unexpected server response/ });

const dialog = (page: Page) => page.getByRole('dialog');
const open = async (visit: () => Promise<Page>, ...people: Person[]) => {
    const [link] = await sendEnvelope({ people });
    const page = await visit();
    await page.goto(link);
    await expect(signButton(page)).toBeEnabled();
    return page;
};
const confirm = (page: Page) => dialog(page).getByRole('button', { name: 'Confirmar e assinar' });

test('sem internet: cada passo diz o que houve, e a assinatura segue quando a conexão volta', async ({ visit }) => {
    const page = await open(() => visit(PHONE), { auth_method: 'email', require_tax_id: true });
    const context = page.context();
    const offline = page.getByText('Sem conexão. Confira a internet e tente de novo.');

    await context.setOffline(true);
    await signButton(page).click();
    await expect(offline).toBeVisible();
    await context.setOffline(false);
    await signButton(page).click();

    await dialog(page).getByRole('textbox').fill(CPF);
    await context.setOffline(true);
    await dialog(page).getByRole('button', { name: 'Continuar' }).click();
    await expect(dialog(page).getByText('Sem conexão. Confira a internet e tente de novo.')).toBeVisible();
    await context.setOffline(false);
    await dialog(page).getByRole('button', { name: 'Continuar' }).click();

    await expect(dialog(page).getByText('Enviamos um código de 6 dígitos')).toBeVisible();
});

test('confirmar sem internet: a página diz que a assinatura não foi registrada', async ({ visit }) => {
    const page = await open(() => visit(PHONE), {}, {});
    await signButton(page).click();
    await expect(confirm(page)).toBeVisible();
    await page.context().setOffline(true);
    await confirm(page).click();
    await expect(page.getByText('Sua assinatura ainda não foi registrada: confira a internet e tente de novo.')).toBeVisible();
    await page.context().setOffline(false);
    await confirm(page).click();
    await expect(page.getByRole('heading', { name: 'Pronto! Você concluiu sua parte.' })).toBeVisible();
});

test('a resposta da assinatura se perdeu: a página confere e mostra que ela foi registrada', async ({ visit }) => {
    const page = await open(() => visit(PHONE), {}, {});
    await signButton(page).click();
    let checks = 0;
    await page.route('**/concluir', async (route) => {
        await route.fetch({ maxRedirects: 0 });
        await route.abort('connectionreset');
    });
    // A primeira conferência também cai: a página pergunta de novo sozinha.
    await page.route(/\/assinar\/\w+$/, (route) => (++checks === 1 ? route.abort('connectionreset') : route.continue()));
    await confirm(page).click();
    await expect(page.getByText('A conexão caiu. Conferindo se a sua assinatura foi registrada…')).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Pronto! Você concluiu sua parte.' })).toBeVisible();
    await expect(dialog(page)).toHaveCount(0);
    await expect(page.getByText('não está disponível')).toHaveCount(0);
});

test('a assinatura não chegou ao servidor: a página confere e pede para tentar de novo', async ({ visit }) => {
    const page = await open(() => visit(PHONE), {});
    await signButton(page).click();
    await page.route('**/concluir', (route) => route.abort('connectionreset'), { times: 1 });
    await confirm(page).click();
    await expect(page.getByText('A conexão caiu e a sua assinatura ainda não foi registrada. Tente de novo.')).toBeVisible();
    await confirm(page).click();
    await expect(page.getByRole('heading', { name: /^Finalizando|^Documento concluído/ })).toBeVisible();
});

for (const [who, status] of [['o app', 429], ['quem fica antes do app', 502]] as const) {
    test(`${who} respondeu ${status}: o aviso é em português e a página continua`, async ({ visit }) => {
        const page = await open(() => visit(PHONE), { require_tax_id: true });
        await page.route('**/cpf', (route) => route.fulfill({ status, contentType: 'text/html', body: '<h1>Bad gateway</h1>' }), { times: 1 });
        await page.route('**/consentimento', (route) => route.fulfill({ status, contentType: 'text/html', body: '<h1>Bad gateway</h1>' }), { times: 1 });
        const message = status === 429 ? 'Muitas tentativas. Aguarde um minuto e tente de novo.' : 'O servidor não respondeu. Tente de novo em instantes.';
        await signButton(page).click();
        await expect(page.getByText(message)).toBeVisible();
        await signButton(page).click();
        await dialog(page).getByRole('textbox').fill(CPF);
        await dialog(page).getByRole('button', { name: 'Continuar' }).click();
        await expect(dialog(page).getByText(message)).toBeVisible();
        await dialog(page).getByRole('button', { name: 'Continuar' }).click();
        await expect(confirm(page)).toBeVisible();
    });
}

test.describe('sessão vencida num documento com código de acesso', () => {
    const code = (page: Page) => page.getByRole('textbox', { name: 'Código' });
    const enter = async (page: Page) => {
        await code(page).fill('casa123');
        await page.getByRole('button', { name: 'Validar' }).click();
        await expect(signButton(page)).toBeEnabled();
    };
    const start = async (visit: () => Promise<Page>, person: Person) => {
        const [link] = await sendEnvelope({ people: [{ access_code: 'casa123', ...person }] });
        const page = await visit();
        await page.goto(link);
        await enter(page);
        await signButton(page).click();
        return page;
    };
    /** As janelas fecham, e a tela do código volta com o campo vazio. */
    const asksAgain = async (page: Page) => {
        await expect(page.getByRole('heading', { name: 'Código de acesso' })).toBeVisible();
        await expect(dialog(page)).toHaveCount(0);
        await expect(code(page)).toHaveValue('');
        await enter(page);
    };

    test('no CPF', async ({ visit }) => {
        const page = await start(() => visit(PHONE), { require_tax_id: true });
        await dialog(page).getByRole('textbox').fill(CPF);
        await page.context().clearCookies();
        await dialog(page).getByRole('button', { name: 'Continuar' }).click();
        await asksAgain(page);
    });
    test('no desenho', async ({ visit }) => {
        const page = await start(() => visit(PHONE), { auth_method: 'signature' });
        await draw(page);
        await page.context().clearCookies();
        await dialog(page).getByRole('button', { name: 'Assinar', exact: true }).click();
        await asksAgain(page);
    });
    test('no documento que não tinha aberto', async ({ visit }) => {
        const [link] = await sendEnvelope({ people: [{ access_code: 'casa123' }] });
        const page = await visit(PHONE);
        await page.route('**/documentos/*', (route) => route.abort());
        await page.goto(link);
        await enter(page);
        const retry = page.getByRole('button', { name: 'Tentar de novo' });
        await expect(retry).toBeVisible();
        await page.unrouteAll();
        await page.context().clearCookies();
        await retry.click();
        await asksAgain(page);
        await expect(signButton(page)).toBeEnabled();
    });
    test('na confirmação', async ({ visit }) => {
        const page = await start(() => visit(PHONE), {});
        await expect(confirm(page)).toBeVisible();
        await page.context().clearCookies();
        await confirm(page).click();
        await asksAgain(page);
    });
});
