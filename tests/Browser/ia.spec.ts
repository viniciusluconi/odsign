import type { Page } from '@playwright/test';
import { DESKTOP, PHONE, expect, test } from './support';
import { card, enter, newEnvelope, newOwner, sideways } from './telas';

/** Preencher com IA: a cada documento, a janela pergunta, e nada vai para a IA sem a resposta. A leitura é respondida aqui. */
const FILE = 'tests/Fixtures/contrato-teste.pdf';
const WITH_AI = { features: ['envelopes.ai_recipients'] };
const signer = (name: string, email: string) => ({
    name, email, tax_id: null, tax_id_formatted: null, phone: null, roles: [], role_label: null, represents: null, reason: 'Assina na página 2', page: 2, excerpt: null,
    ai: ['name', 'email'], contact: [], check: [], contact_id: null, contact_name: null, contact_email: null, contact_phone: null,
});
const DONE = { status: 'done', document_type: 'Contrato de locação', recipients: [signer('Maria da Silva', 'maria@example.com'), signer('João Souza', 'joao@example.com')], omitted: 0, mentioned: [], error: null };

/** Quantas leituras a página pediu; cada uma termina quando `finish` vira verdadeiro. */
async function fakeAi(page: Page) {
    const ai = { asked: 0, finish: true };
    await page.route(/\/envelopes\/[^/]+\/ia$/, (route) => {
        const method = route.request().method();
        if (method === 'DELETE') return route.fallback();
        if (method === 'POST') ai.asked++;
        return route.fulfill({ json: { ai: method === 'GET' && ai.finish ? DONE : { ...DONE, status: 'reading', recipients: [] } } });
    });
    return ai;
}
const question = (page: Page) => page.getByRole('dialog', { name: 'Preencher os destinatários com IA?' });
const yes = (page: Page) => question(page).getByRole('button', { name: 'Preencher com IA' });
const no = (page: Page) => question(page).getByRole('button', { name: 'Preencher manualmente' });
const add = (page: Page) => page.locator('input[type=file]').first().setInputFiles(FILE);
const names = (page: Page) => page.getByRole('combobox', { name: 'Nome' }).evaluateAll((all) => all.map((el) => (el as HTMLInputElement).value));

for (const [screen, where] of [[PHONE, 'celular'], [DESKTOP, 'computador']] as const)
    test(`${where}: o documento escolhido no Início abre Preparar com a pergunta, e a IA preenche`, async ({ visit }) => {
        const page = await visit(screen);
        const ai = await fakeAi(page);
        await enter(page, await newOwner(WITH_AI), '/');
        await add(page);
        await page.waitForURL(/\/preparar$/);
        await expect(question(page).getByText('A análise é gratuita.')).toBeVisible();
        expect(await sideways(page)).toBe(0);
        // Só as duas respostas fecham a janela.
        await page.keyboard.press('Escape');
        await page.mouse.click(5, 5);
        await expect(question(page)).toBeVisible();
        expect(ai.asked).toBe(0);
        // Sem resposta, a pergunta espera: recarregar não a perde.
        await page.reload();
        await yes(page).click();
        await expect(question(page)).toHaveCount(0);
        await expect(page.getByText('Preenchido pela IA a partir do documento')).toBeInViewport();
        await expect(card(page, 'João Souza')).toBeVisible();
        expect(await names(page)).toEqual(['Maria da Silva', 'João Souza']);
        expect(ai.asked).toBe(1);
        // O botão da página saiu: a IA só é oferecida ao adicionar um documento.
        await expect(page.getByRole('button', { name: 'Preencher com IA' })).toHaveCount(0);
    });

test('Preencher manualmente: a pergunta só volta com outro documento', async ({ visit }) => {
    const page = await visit(DESKTOP);
    const ai = await fakeAi(page);
    const owner = await newOwner(WITH_AI);
    const url = `${await newEnvelope(owner, { people: [{ name: 'Ana Um', email: 'ana@example.com' }] })}/preparar`;
    await enter(page, owner, url);
    await expect(question(page)).toHaveCount(0);
    await add(page);
    await no(page).click();
    await expect(question(page)).toHaveCount(0);
    expect(await names(page)).toEqual(['Ana Um']);
    // Sair e voltar pelo navegador, ou recarregar: já respondida.
    await page.getByRole('button', { name: 'Guardar e fechar' }).click();
    await expect(page.getByText('Rascunho salvo.')).toBeVisible();
    await page.goBack();
    await expect(page.getByRole('heading', { name: 'Adicionar documentos' })).toBeVisible();
    await page.reload();
    await expect(page.getByRole('button', { name: 'Excluir contrato-teste.pdf' })).toBeVisible();
    await expect(question(page)).toHaveCount(0);
    expect(ai.asked).toBe(0);

    await add(page);
    await yes(page).click();
    await expect(card(page, 'João Souza')).toBeVisible();
    expect(await names(page)).toEqual(['Ana Um', 'Maria da Silva', 'João Souza']);
});

test('documento adicionado enquanto a IA lê: a pergunta espera ela terminar', async ({ visit }) => {
    const page = await visit(DESKTOP);
    const ai = await fakeAi(page);
    ai.finish = false;
    const owner = await newOwner(WITH_AI);
    await enter(page, owner, `${await newEnvelope(owner, { people: [] })}/preparar`);
    await add(page);
    await yes(page).click();
    await expect(page.getByText('Abrindo o documento…')).toBeVisible();
    await add(page);
    await expect(page.getByRole('button', { name: 'Excluir contrato-teste.pdf' })).toHaveCount(2);
    await expect(question(page)).toHaveCount(0);
    ai.finish = true;
    await expect(question(page)).toBeVisible();
    expect(await names(page)).toEqual(['Maria da Silva', 'João Souza']);
});

test('excluir e escolher o mesmo arquivo de novo pergunta outra vez', async ({ visit }) => {
    const page = await visit(PHONE);
    await fakeAi(page);
    const owner = await newOwner(WITH_AI);
    await enter(page, owner, `${await newEnvelope(owner, { people: [] })}/preparar`);
    await add(page);
    // No celular, nenhum aviso por cima da janela.
    await expect(question(page)).toBeVisible();
    await expect(page.getByText('Documento adicionado.')).toHaveCount(0);
    await no(page).click();
    await page.getByRole('button', { name: 'Excluir contrato-teste.pdf' }).click();
    await page.getByRole('dialog', { name: 'Excluir o documento?' }).getByRole('button', { name: 'Excluir', exact: true }).click();
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await add(page);
    await expect(question(page)).toBeVisible();
});

test('sem a IA ligada, adicionar o documento não pergunta nada', async ({ visit }) => {
    const page = await visit(DESKTOP);
    const owner = await newOwner();
    await enter(page, owner, `${await newEnvelope(owner, { people: [] })}/preparar`);
    await add(page);
    await expect(page.getByRole('button', { name: 'Excluir contrato-teste.pdf' })).toBeVisible();
    await expect(question(page)).toHaveCount(0);
});

test.describe('leitura que não começa', () => {
    test.use({ expectedErrors: /Failed to load resource/ });
    test('a pergunta continua aberta, com o motivo', async ({ visit }) => {
        const page = await visit(DESKTOP);
        await page.route(/\/envelopes\/[^/]+\/ia$/, (route) => (route.request().method() === 'POST' ? route.fulfill({ status: 422, json: { message: 'As leituras com IA deste mês acabaram.' } }) : route.fallback()));
        const owner = await newOwner(WITH_AI);
        await enter(page, owner, `${await newEnvelope(owner, { people: [] })}/preparar`);
        await add(page);
        await yes(page).click();
        await expect(page.getByText('As leituras com IA deste mês acabaram.')).toBeVisible();
        await no(page).click();
        await expect(question(page)).toHaveCount(0);
    });
});
