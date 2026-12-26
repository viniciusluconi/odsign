import type { Page } from '@playwright/test';
import { DESKTOP, PHONE, expect, login, newAccount, test } from './support';
import { sideways } from './telas';

/** Links curtos: criar, escolher o final, copiar, trocar o destino e excluir, com os dados de conta.php. */
const LONG = 'https://www.exemplo.com.br/catalogo/primavera-verao/produto-com-um-nome-bem-comprido?utm_source=instagram&utm_campaign=lancamento';

async function open(page: Page, data: Record<string, unknown> = {}): Promise<void> {
    await login(page, (await newAccount({ links: [], ...data })).email);
    await page.goto('/links-curtos');
    await expect(page.getByRole('heading', { name: 'Links curtos', level: 1 })).toBeVisible();
}
const field = (page: Page) => page.locator('main').getByLabel(/^Endereço/);
const create = (page: Page) => page.getByRole('button', { name: 'Gerar link curto' });

test('cola o endereço, gera e copia; o destino comprido não alarga a página', async ({ visit }) => {
    for (const device of [PHONE, DESKTOP]) {
        const page = await visit(device);
        await page.context().grantPermissions(['clipboard-read', 'clipboard-write']);
        await open(page);
        await expect(page.getByRole('heading', { name: 'Nenhum link curto' })).toBeVisible();
        await field(page).fill(LONG);
        await page.keyboard.press('Enter');
        const link = page.locator('main form ~ div code');
        await expect(link).toHaveText(/\/\/ods\.li\/[a-z0-9]{7}$/);
        await expect(field(page)).toHaveValue('');
        await page.getByRole('button', { name: 'Copiar link', exact: true }).click();
        expect(await page.evaluate(() => navigator.clipboard.readText())).toBe(await link.textContent());
        await expect(page.getByText('1 de 10 links curtos neste mês.')).toBeVisible();
        await expect(page.getByRole('row').filter({ hasText: 'exemplo.com.br' })).toHaveCount(1);
        expect(await sideways(page)).toBe(0);
    }
});

test('escolhe o final: a página diz na hora se está livre, e o do plano é um por vez', async ({ visit }) => {
    await newAccount({ links: [{ url: 'https://outra.com.br', ending: 'ja-usado' }] });
    const page = await visit(DESKTOP);
    await open(page);
    await field(page).fill('www.exemplo.com.br/loja');
    await page.getByRole('checkbox', { name: 'Escolher o final do link' }).check();
    const ending = page.getByLabel(/^Final do link/);
    await ending.fill('ja-usado');
    await expect(page.getByText('Este final já está em uso. Escolha outro.')).toBeVisible();
    await ending.fill('senha');
    await expect(page.getByText('Este final é reservado. Escolha outro.')).toBeVisible();
    await ending.fill('Loja da Ana');
    await expect(page.getByText('ods.li/loja-da-ana está disponível.')).toBeVisible();
    await create(page).click();
    await expect(page.getByRole('link', { name: 'ods.li/loja-da-ana' })).toBeVisible();
    // Com o final do plano em uso, a opção explica por que não dá outro.
    await expect(page.getByRole('checkbox', { name: 'Escolher o final do link' })).toBeDisabled();
    await expect(page.getByText('Exclua um para criar outro')).toBeVisible();

    await page.getByRole('button', { name: 'Ações para ods.li/loja-da-ana' }).click();
    await page.getByRole('menuitem', { name: 'Trocar destino' }).click();
    const dialog = page.getByRole('dialog', { name: 'Trocar destino' });
    await dialog.getByLabel(/^Endereço/).fill('javascript:alert(1)');
    await dialog.getByRole('button', { name: 'Salvar' }).click();
    await expect(dialog.getByText('Use o endereço de uma página da internet')).toBeVisible();
    await dialog.getByLabel(/^Endereço/).fill('https://www.exemplo.com.br/nova-loja');
    await dialog.getByRole('button', { name: 'Salvar' }).click();
    await expect(dialog).toBeHidden();
    await expect(page.getByRole('row').filter({ hasText: 'nova-loja' })).toHaveCount(1);

    await page.getByRole('button', { name: 'Ações para ods.li/loja-da-ana' }).click();
    await page.getByRole('menuitem', { name: 'Excluir' }).click();
    await page.getByRole('dialog', { name: 'Excluir o link curto?' }).getByRole('button', { name: 'Excluir' }).click();
    await expect(page.getByRole('heading', { name: 'Nenhum link curto' })).toBeVisible();
    await expect(page.getByRole('checkbox', { name: 'Escolher o final do link' })).toBeEnabled();
});

test('no Pague pelo uso, o final personalizado só nasce depois de confirmar o preço', async ({ visit }) => {
    const page = await visit(PHONE);
    await open(page, { usage: { on: true, card: true } });
    await expect(page.getByText('0 links curtos neste mês, R$ 0,10 cada.')).toBeVisible();
    await field(page).fill('https://www.exemplo.com.br');
    await page.getByRole('checkbox', { name: 'Escolher o final do link' }).check();
    await page.getByLabel(/^Final do link/).fill('minha-clinica');
    await create(page).click();
    const dialog = page.getByRole('dialog', { name: 'Criar o final personalizado?' });
    await expect(dialog).toContainText('R$ 1,50 por mês');
    await dialog.getByRole('button', { name: 'Cancelar' }).click();
    await expect(page.getByRole('heading', { name: 'Nenhum link curto' })).toBeVisible();
    await create(page).click();
    await dialog.getByRole('button', { name: 'Criar' }).click();
    await expect(page.getByRole('link', { name: 'ods.li/minha-clinica' })).toBeVisible();
    await expect(page.getByText('1 final personalizado, R$ 1,50 por mês cada.')).toBeVisible();
    await page.goto('/configuracoes/plano');
    await expect(page.getByText('1 final personalizado × R$ 1,50')).toBeVisible();
    expect(await sideways(page)).toBe(0);
});

test('com os links do mês usados, ainda dá para criar um com final escolhido', async ({ visit }) => {
    const page = await visit(PHONE);
    await open(page, { links: [{ url: 'https://um.com.br' }], link_limits: { max_short_links_month: 1 } });
    await expect(page.getByText('O link curto deste mês já foi.')).toBeVisible();
    await expect(page.getByRole('checkbox', { name: 'Escolher o final do link' })).toBeChecked();
    await field(page).fill('https://dois.com.br');
    await page.getByLabel(/^Final do link/).fill('o-segundo');
    await create(page).click();
    await expect(page.getByRole('link', { name: 'ods.li/o-segundo' })).toBeVisible();
    await expect(create(page)).toBeDisabled();
    expect(await sideways(page)).toBe(0);
});

test('plano sem final personalizado: a página não conta "0 de 0", e o que a conta já tinha aparece pausado', async ({ visit }) => {
    const page = await visit(PHONE);
    await open(page, { link_limits: { max_custom_links: 0 } });
    await expect(page.getByRole('checkbox', { name: 'Escolher o final do link' })).toBeDisabled();
    await expect(page.getByText('O seu plano não inclui final personalizado.')).toBeVisible();
    await expect(page.getByText('0 de 10 links curtos neste mês.', { exact: true })).toBeVisible();

    const other = await visit(DESKTOP);
    await open(other, { links: [{ url: 'https://um.com.br', ending: 'era-meu' }], link_limits_after: { max_custom_links: 0 } });
    await expect(other.getByText('Os que a conta já tinha ficam pausados e voltam a abrir num plano que inclua.')).toBeVisible();
    await expect(other.getByRole('row').filter({ hasText: 'era-meu' })).toContainText('Pausado');
    expect(await sideways(other)).toBe(0);
});
