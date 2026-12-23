import type { Page } from '@playwright/test';
import { DESKTOP, expect, test } from './support';
import { card, enter, newEnvelope, newOwner } from './telas';

/** Preparar: o que a pessoa digita não se perde, e o erro fica com quem errou. */
const PEOPLE = [{ name: 'Ana Um', email: 'ana@example.com' }, { name: 'Beto Dois', email: 'beto@example.com' }, { name: 'Caio Três', email: 'caio@example.com' }];
const send = (page: Page) => page.getByRole('button', { name: 'Enviar para assinatura' });
const names = (page: Page) => page.getByRole('combobox', { name: 'Nome' });
const values = (page: Page) => names(page).evaluateAll((all) => all.map((el) => (el as HTMLInputElement).value));
const numbers = (page: Page) => page.getByRole('spinbutton', { name: 'Ordem' }).evaluateAll((all) => all.map((el) => (el as HTMLInputElement).value));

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
