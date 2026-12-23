import type { Page } from '@playwright/test';
import { PHONE, expect, login, newAccount, test } from './support';

/** Configurações, Plano e cobrança, Contatos, Notificações, Usuários e envio em massa, com os dados de conta.php. */


async function open(page: Page, url: string): Promise<void> {
    await page.goto(url);
    await expect(page.locator('main h1')).toBeVisible();
}
async function enter(page: Page, data: Record<string, unknown>, url: string) {
    const account = await newAccount(data);
    await login(page, account.email);
    await open(page, url);
    return account;
}

test.describe('recurso fora do plano', () => {
    test.use({ expectedErrors: /status of 403/ });

    test('a página diz qual plano tem e leva aos planos', async ({ visit }) => {
        const page = await visit();
        await enter(page, { plan: 'Starter' }, '/relatorios');
        await expect(page.getByRole('heading', { name: 'Fora do seu plano' })).toBeVisible();
        await expect(page.getByText(/^Relatórios fazem parte do plano \S+\. Veja em Configurações › Plano e cobrança\.$/)).toBeVisible();
        await page.getByRole('link', { name: 'Ver planos' }).click();
        await expect(page.getByRole('heading', { name: 'Plano e cobrança', level: 1 })).toBeVisible();
    });
});
