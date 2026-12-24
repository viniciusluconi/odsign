import type { Page } from '@playwright/test';
import { DESKTOP, PHONE, expect, test } from './support';
import { enter, newEnvelope, newOwner, post, sideways } from './telas';

/** Preparar guarda o rascunho sozinho: sair da tela de qualquer jeito não perde o que foi digitado. */
const names = (page: Page) => page.getByRole('combobox', { name: 'Nome' });
const subject = (page: Page) => page.getByRole('textbox', { name: 'Assunto' });
const saved = (page: Page) => page.getByText('Salvo', { exact: true });
const autosave = (url: string) => `**${url.replace('/preparar', '')}/rascunho`;
/** Da lista para Preparar: no computador, pelo Editar (dentro do app); no celular, pelo endereço (a página inteira). */
async function open(page: Page) {
    const owner = await newOwner();
    const url = `${await newEnvelope(owner, { people: [{ name: 'Ana Um', email: 'ana@example.com' }] })}/preparar`;
    await enter(page, owner, '/envelopes');
    if (page.viewportSize()!.width < 640) await page.goto(url);
    else await page.getByRole('button', { name: /^Editar/ }).first().click();
    await expect(subject(page)).toHaveValue('Contrato de teste');
    return { owner, url };
}
/** A pessoa nova com o e-mail pela metade, o nome por último e o cursor ainda nele. */
async function type(page: Page) {
    await subject(page).fill('Assunto digitado agora');
    await page.getByRole('textbox', { name: 'Mensagem' }).fill('Segue o contr');
    await page.getByRole('button', { name: 'Adicionar destinatário', exact: true }).click();
    await page.getByRole('textbox', { name: 'E-mail' }).nth(1).fill('beto@');
    await names(page).nth(1).pressSequentially('Beto Pel');
}
async function typed(page: Page) {
    await expect(subject(page)).toHaveValue('Assunto digitado agora');
    await expect(page.getByRole('textbox', { name: 'Mensagem' })).toHaveValue('Segue o contr');
    await expect(names(page)).toHaveCount(2);
    await expect(names(page).nth(1)).toHaveValue('Beto Pel');
    await expect(page.getByRole('textbox', { name: 'E-mail' }).nth(1)).toHaveValue('beto@');
}

for (const [screen, name] of [[PHONE, 'celular'], [DESKTOP, 'computador']] as const)
    test(`${name}: voltar, recarregar e fechar a aba no meio de uma palavra`, async ({ visit }) => {
        // São seis páginas abertas, e é o primeiro teste a rodar, com o servidor ainda frio.
        test.slow();
        const page = await visit(screen);
        const { url } = await open(page);
        await type(page);
        await page.goBack();
        await expect(page.getByRole('heading', { name: 'Envelopes', exact: true })).toBeVisible();
        await page.goForward();
        await page.waitForLoadState('networkidle');
        await typed(page);

        await names(page).nth(1).press('End');
        await page.keyboard.type('a');
        await page.reload();
        await expect(names(page).nth(1)).toHaveValue('Beto Pela');
        await names(page).nth(1).fill('Beto Pel');
        await subject(page).focus();
        await expect(saved(page)).toBeVisible();
        expect(await sideways(page)).toBe(0);

        await page.getByRole('textbox', { name: 'Mensagem' }).fill('Fechei sem querer');
        await names(page).nth(1).press('End');
        await page.keyboard.type('o');
        const another = await page.context().newPage();
        // Com pedidos interceptados (support.ts), cada um espera o Playwright, e o da saída morre com a aba; sem isso, ele sempre
        // chega, como no navegador da pessoa.
        await page.context().unrouteAll();
        await page.close({ runBeforeUnload: true });
        await expect(async () => {
            await another.goto(url);
            await expect(names(another).nth(1)).toHaveValue('Beto Pelo', { timeout: 1500 });
            await expect(another.getByRole('textbox', { name: 'Mensagem' })).toHaveValue('Fechei sem querer', { timeout: 1500 });
        }).toPass();
    });

test.describe('sem internet e com a sessão vencida', () => {
    test.use({ expectedErrors: /Failed to load resource/ });

    test('o cabeçalho diz que não salvou, e o rascunho é guardado quando dá', async ({ visit }) => {
        const page = await visit(DESKTOP);
        const { owner } = await open(page);
        await page.context().setOffline(true);
        await subject(page).fill('Sem internet');
        await expect(page.getByText('Não salvo', { exact: true })).toBeVisible();
        await page.context().setOffline(false);
        await expect(saved(page)).toBeVisible();

        await page.context().clearCookies();
        await subject(page).fill('Sessão vencida');
        await expect(page.getByText('Sua sessão expirou.')).toBeVisible();
        const [login] = await Promise.all([page.context().waitForEvent('page'), page.getByRole('button', { name: 'Entrar' }).click()]);
        await enter(login, owner);
        await login.close();
        await page.evaluate(() => document.dispatchEvent(new Event('visibilitychange')));
        await expect(saved(page)).toBeVisible();
        await page.reload();
        await expect(subject(page)).toHaveValue('Sessão vencida');
    });

    test('duas abas: a que ficou para trás não apaga nada e diz o que fazer', async ({ visit }) => {
        const page = await visit(PHONE);
        const { url } = await open(page);
        const other = await page.context().newPage();
        await other.goto(url);
        await subject(other).fill('Da outra aba');
        await expect(saved(other)).toBeVisible();
        await subject(page).fill('Desta aba');
        await expect(page.getByText('Este rascunho mudou em outra aba')).toBeVisible();
        expect(await sideways(page)).toBe(0);
        await page.getByRole('button', { name: 'Recarregar' }).click();
        await expect(subject(page)).toHaveValue('Da outra aba');
        await subject(page).fill('Agora sim');
        await expect(saved(page)).toBeVisible();
    });
});

test('Sou o único signatário: enquanto dá para desmarcar, a lista de antes continua guardada', async ({ visit }) => {
    const page = await visit(DESKTOP);
    const { url } = await open(page);
    await page.getByRole('checkbox', { name: 'Sou o único signatário' }).check();
    await subject(page).fill('Só o assunto');
    await expect(saved(page)).toBeVisible();
    const other = await page.context().newPage();
    await other.goto(url);
    await expect(subject(other)).toHaveValue('Só o assunto');
    await expect(names(other)).toHaveValue('Ana Um');
    // Sair da tela guarda a escolha.
    await page.reload();
    await expect(names(page)).toHaveValue('Rita Remetente');
});

test('enviar logo depois de digitar, com o rascunho a caminho: sai uma vez, com cada pessoa uma vez', async ({ visit }) => {
    const page = await visit(DESKTOP);
    const { url } = await open(page);
    await page.route(autosave(url), async (route) => (await new Promise((resolve) => setTimeout(resolve, 1500)), route.continue()));
    const [request] = await Promise.all([page.waitForRequest(autosave(url)), page.getByRole('button', { name: 'Adicionar destinatário', exact: true }).click()]);
    expect(request.method()).toBe('PUT');
    await names(page).nth(1).fill('Beto Dois');
    await page.getByRole('textbox', { name: 'E-mail' }).nth(1).fill('beto@example.com');
    await page.getByRole('button', { name: 'Enviar para assinatura' }).click();
    await expect(page.getByText('Envelope enviado para assinatura.')).toBeVisible();
    await page.getByRole('link', { name: 'Contrato de teste' }).first().click();
    await expect(page.getByText('Falta: Ana Um e Beto Dois')).toBeVisible();
});

test('correção de um envelope enviado: nada é guardado sem a pessoa mandar', async ({ visit }) => {
    const owner = await newOwner();
    const page = await visit(DESKTOP);
    const url = await newEnvelope(owner, { send: true });
    await enter(page, owner);
    await post(page, `${url}/corrigir`);
    await page.goto(`${url}/preparar`);
    let asked = 0;
    page.on('request', (request) => void (request.method() === 'PUT' && asked++));
    await subject(page).fill('Mudança que não vale');
    await page.waitForTimeout(1500);
    await page.reload();
    await expect(subject(page)).toHaveValue('Contrato de teste');
    expect(asked).toBe(0);
});
