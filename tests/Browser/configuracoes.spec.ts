import type { Page } from '@playwright/test';
import { DESKTOP, PHONE, expect, login, newAccount, test } from './support';
import { sideways } from './telas';

/** Configurações, Plano e cobrança, Contatos, Notificações, Usuários e envio em massa, com os dados de conta.php. */

/** iPhone com a barra do Safari: 390 × 664. */
const SHORT = { ...PHONE, viewport: { width: 390, height: 664 } };
const LONG_NAMES = [
    'Associação dos Moradores e Proprietários do Condomínio Residencial Jardim das Acácias de São José dos Campos',
    'Ana',
    'Contratodeprestacaodeservicoscontinuadosdeapoiotecnicoeadministrativocomdedicacaoexclusiva',
];

/** Tamanho do texto da gaveta do celular (0 a 2), guardado no navegador. */
const textSize = (page: Page, scale: number) => page.evaluate((s) => localStorage.setItem('odsign.escala', String(s)), scale);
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

test('cobrança vencida: o prazo e o Pagar agora ficam no alto da tela, e todas as cobranças se alcançam', async ({ visit }) => {
    const page = await visit(SHORT);
    const payments = [{ days: -3, status: 'overdue' }, ...Array.from({ length: 29 }, (_, i) => ({ days: -33 - 30 * i }))];
    await enter(page, { subscription: { status: 'overdue', next_due_date: '2020-01-10' }, payments }, '/configuracoes/plano');
    const alert = page.getByRole('alert').filter({ hasText: 'Cobrança vencida' });
    await expect(alert).toContainText(/A cobrança de R\$\s119,00 venceu em \d\d\/\d\d\/\d{4}\. Pague até \d\d\/\d\d\/\d{4} para o envio de envelopes não parar\./);
    await expect(alert.getByRole('link', { name: 'Pagar agora' })).toBeInViewport({ ratio: 1 });
    await expect(page.getByText('Venceu em', { exact: true })).toBeAttached();

    await page.getByRole('button', { name: 'Ver todas as 30 cobranças' }).click();
    await expect(page.locator('table').first().locator('tbody tr')).toHaveCount(30);

    // O trilho da barra de uso aparece no cartão, no claro e no escuro.
    for (const theme of ['light', 'dark']) {
        await page.evaluate((t) => localStorage.setItem('odsign.aparencia', t), theme);
        await open(page, '/configuracoes/plano');
        const [track, card] = await page.locator('.ods-feature-card .ods-progress').first().evaluate((bar) => [bar, bar.closest('.ods-feature-card')!].map((e) => getComputedStyle(e).backgroundColor));
        expect(track, theme).not.toBe(card);
    }
});

test('mudar para um plano menor e trocar a forma de pagamento: a janela diz o que acontece antes de confirmar', async ({ visit }) => {
    for (const device of [SHORT, DESKTOP]) {
        const page = await visit(device);
        await enter(page, { plan: 'Corporate', subscription: { billing_type: 'CREDIT_CARD', asaas_subscription_id: 'sub_e2e' }, payments: [{ days: -10 }, { days: 20, status: 'pending' }] }, '/configuracoes/plano');
        const card = page.locator('article').filter({ has: page.getByRole('heading', { name: 'Team', exact: true }) });
        await card.getByRole('button', { name: 'Mudar para este plano' }).click();
        const change = page.getByRole('dialog', { name: 'Mudar para o plano Team?' });
        await expect(change).toContainText(/O plano Team começa em \d\d\/\d\d\/\d{4}, o seu próximo vencimento, por R\$\s19,99 por mês\. Nada é cobrado agora\./);
        await change.getByRole('button', { name: 'Voltar' }).click();

        // O plano maior segue para a página de pagamento, com o aviso dos dias já pagos.
        await page.locator('article').filter({ has: page.getByRole('heading', { name: 'Enterprise', exact: true }) }).getByRole('button', { name: 'Mudar para este plano' }).click();
        await expect(page.getByText(/O plano Enterprise começa assim que você pagar\. Os dias já pagos do Corporate, até \d\d\/\d\d\/\d{4}, não são descontados\./)).toBeVisible();

        await open(page, '/configuracoes/plano');
        await page.getByRole('button', { name: 'Trocar forma de pagamento' }).click();
        const method = page.getByRole('dialog', { name: 'Trocar forma de pagamento' });
        await expect(method.getByRole('button', { name: 'Trocar', exact: true })).toBeDisabled();
        await method.getByText('Outro cartão de crédito').click();
        await expect(method).toContainText(/Você informa o cartão na página segura do Asaas, ao pagar a cobrança de R\$\s119,00 que vence em/);
        await expect(method.getByRole('button', { name: 'Ir para o Asaas' })).toBeEnabled();
        await method.getByText('Pix', { exact: true }).click();
        await expect(method.getByRole('button', { name: 'Trocar', exact: true })).toBeEnabled();
        expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBe(0);
    }
});

test.describe('sem internet', () => {
    test.use({ expectedErrors: /ERR_INTERNET_DISCONNECTED|Network error/ });

    test('a preferência que não foi salva volta, com o aviso', async ({ visit }) => {
        const page = await visit();
        await enter(page, {}, '/configuracoes/notificacoes');
        const toggle = page.getByRole('switch', { name: /^Por e-mail ?: Envelope concluído/ });
        await expect(toggle).toHaveAttribute('aria-checked', 'true');
        await page.context().setOffline(true);
        await toggle.click();
        await expect(page.getByText('Sem conexão. Confira a internet e tente de novo.')).toBeVisible();
        await expect(toggle).toHaveAttribute('aria-checked', 'true');

        await page.context().setOffline(false);
        await toggle.click();
        await expect(page.getByText('Preferências de notificação salvas.')).toBeVisible();
        await page.reload();
        await expect(toggle).toHaveAttribute('aria-checked', 'false');
    });
});

test('preferências de notificação e indicação cabem no celular com qualquer tamanho de texto', async ({ visit }) => {
    const page = await visit();
    await enter(page, { rewards: 1 }, '/configuracoes/notificacoes');
    for (const scale of [0, 1, 2]) {
        await textSize(page, scale);
        for (const width of [360, 390]) {
            await page.setViewportSize({ width, height: 700 });
            await open(page, '/configuracoes/notificacoes');
            const past = await page.locator('main .ods-panel').first().evaluate((card) => Math.max(...[...card.querySelectorAll('label')].map((e) => e.getBoundingClientRect().right - card.getBoundingClientRect().right)));
            expect(past, `${width} px, texto ${scale}`).toBeLessThanOrEqual(0);
        }
        await open(page, '/configuracoes/indique-e-ganhe');
        const text = page.locator('.ods-list-item', { hasText: 'Por indicar uma empresa' }).locator('.ods-list-text');
        expect(await text.evaluate((e) => e.getBoundingClientRect().width), `indicação, texto ${scale}`).toBeGreaterThan(200);
    }
});

test('um nome comprido não tira as outras colunas da tela nem as espreme', async ({ visit }) => {
    const page = await visit(DESKTOP);
    const { lote } = await enter(page, { user: { name: LONG_NAMES[0] }, contacts: LONG_NAMES, batch: { name: LONG_NAMES[0], error: `O celular ${LONG_NAMES[2]} não é válido: confira o DDD e o número.` } }, '/contatos');
    for (const url of ['/contatos', '/envios-em-massa', `/envios-em-massa/${lote}`]) {
        for (const width of [390, 768, 1024, 1366, 1920]) {
            await page.setViewportSize({ width, height: 800 });
            await open(page, url);
            const at = `${url} em ${width} px`;
            expect(await page.locator('.ods-table-scroll').evaluate((e) => e.scrollWidth - e.clientWidth), at).toBeLessThanOrEqual(0);
            const name = page.locator('.ods-table tbody').getByText(url === `/envios-em-massa/${lote}` ? 'Pessoa 1' : 'Associação dos Moradores').first();
            expect(await name.evaluate((e) => e.getBoundingClientRect().width), `nome, ${at}`).toBeGreaterThan(110);
            // A situação fica numa linha só, e o motivo tem largura para ler.
            for (const badge of await page.locator('.ods-table .ods-badge:visible').all()) expect((await badge.boundingBox())!.height, `situação, ${at}`).toBeLessThan(30);
            for (const reason of await page.locator('.ods-table p:visible', { hasText: 'confira o DDD' }).all()) expect((await reason.boundingBox())!.width, `motivo, ${at}`).toBeGreaterThan(200);
        }
    }
});

test('Voltar do navegador abre o filtro das Notificações e a aba da API que estavam no endereço', async ({ visit }) => {
    const page = await visit(DESKTOP);
    await enter(page, { notifications: 3 }, '/notificacoes');
    const current = (name: string) => page.locator('main').getByRole('button', { name }).and(page.locator('[aria-current="page"]'));
    await page.getByRole('button', { name: /^Não lidas/ }).click();
    await page.waitForURL('**/notificacoes?filter=unread');
    await page.getByRole('link', { name: 'Contatos' }).click();
    await expect(page.getByRole('heading', { name: 'Contatos', level: 1 })).toBeVisible();
    await page.goBack();
    await expect(current('Não lidas')).toBeVisible();

    await open(page, '/configuracoes/api');
    await page.getByRole('button', { name: /^Aplicativos conectados/ }).click();
    await page.getByRole('link', { name: 'Contatos' }).click();
    await expect(page.getByRole('heading', { name: 'Contatos', level: 1 })).toBeVisible();
    await page.goBack();
    await expect(current('Aplicativos conectados')).toBeVisible();
});

test('Desfazer de Marcar todas como lidas devolve uma caixa com mais de 500 avisos', async ({ visit }) => {
    const page = await visit(DESKTOP);
    await enter(page, { notifications: 1100 }, '/notificacoes');
    await page.getByRole('button', { name: 'Marcar todas como lidas' }).click();
    await expect(page.getByText('1.100 notificações marcadas como lidas.')).toBeVisible();
    await page.getByRole('button', { name: 'Desfazer' }).click();
    await expect.poll(() => page.evaluate(async () => (await (await fetch('/notificacoes/resumo', { headers: { Accept: 'application/json' } })).json()).unread)).toBe(1100);
});

for (const [screen, where] of [[PHONE, 'celular'], [DESKTOP, 'computador']] as const)
    test(`${where}: excluir uma notificação, e as lidas, pede confirmação`, async ({ visit }) => {
        const page = await visit(screen);
        await enter(page, { notifications: 3 }, '/notificacoes');
        const items = page.locator('main .ods-notice');
        const dialog = page.getByRole('dialog', { name: /^Excluir/ });
        const answer = async (button: 'Cancelar' | 'Excluir') => {
            await dialog.getByRole('button', { name: button, exact: true }).click();
            await expect(dialog).toHaveCount(0);
        };
        await items.first().getByRole('button', { name: 'Excluir' }).click();
        await expect(dialog.getByText('“Contrato 1” foi concluído')).toBeVisible();
        expect(await sideways(page)).toBe(0);
        await answer('Cancelar');
        await expect(items).toHaveCount(3);
        await items.first().getByRole('button', { name: 'Excluir' }).click();
        await answer('Excluir');
        await expect(items).toHaveCount(2);

        await items.first().getByRole('button', { name: 'Marcar como lida' }).click();
        await page.getByRole('button', { name: 'Excluir lidas' }).click();
        await answer('Cancelar');
        await expect(items).toHaveCount(2);
        await page.getByRole('button', { name: 'Excluir lidas' }).click();
        await answer('Excluir');
        await expect(items).toHaveCount(1);

        // No sino, a confirmação não fecha a folha.
        await page.goto('/envelopes');
        await page.getByRole('button', { name: /^Notificações/ }).first().click();
        const sheet = page.getByRole('dialog', { name: 'Notificações' });
        await sheet.getByRole('button', { name: 'Excluir' }).click();
        await answer('Cancelar');
        await sheet.getByRole('button', { name: 'Excluir' }).click();
        await answer('Excluir');
        await expect(sheet.getByText('Nenhuma notificação por aqui')).toBeVisible();
    });

test('nome com emoji: as iniciais ficam inteiras e a assinatura é salva, e a janela diz o que foi recusado', async ({ visit }) => {
    const page = await visit(DESKTOP);
    await enter(page, { user: { name: 'Ana 🌸' } }, '/configuracoes/assinatura');
    await page.getByRole('button', { name: 'Criar assinatura' }).click();
    await expect(page.getByLabel('Iniciais')).toHaveValue('A🌸');

    // A imagem que chega estragada ao servidor.
    await page.route('**/*', (route, request) => (request.method() === 'POST' ? route.continue({ postData: JSON.stringify({ ...request.postDataJSON(), signature: 'data:image/png;base64,eA==' }) }) : route.fallback()));
    await page.getByRole('button', { name: 'Salvar assinatura' }).click();
    await expect(page.getByRole('dialog').getByText('Não conseguimos ler a imagem da assinatura')).toBeVisible();

    await page.unrouteAll();
    await page.getByRole('button', { name: 'Salvar assinatura' }).click();
    await expect(page.getByText('Assinatura salva.')).toBeVisible();
});

test('equipe grande: uma página por vez, com a pesquisa', async ({ visit }) => {
    const page = await visit(DESKTOP);
    await enter(page, { users: 30 }, '/configuracoes/usuarios');
    await expect(page.locator('tbody tr')).toHaveCount(25);
    await expect(page.locator('main').getByText('1–25 de 31')).toBeVisible();
    await page.getByRole('searchbox', { name: 'Pesquisar usuários' }).fill('pessoa 29');
    await expect(page.locator('tbody tr')).toHaveCount(1);
    await expect(page.getByText(/^31 usuários|^31 de/)).toBeVisible();
    await page.getByRole('searchbox', { name: 'Pesquisar usuários' }).fill('ninguém');
    await page.getByRole('button', { name: 'Limpar pesquisa' }).click();
    await expect(page.locator('tbody tr')).toHaveCount(25);
});

test('envio em massa: a janela pesquisa entre muitos modelos, e as linhas vêm em páginas', async ({ visit }) => {
    const page = await visit(DESKTOP);
    const { lote } = await enter(page, { templates: 30, batch: { name: 'Contratos de julho', rows: 60 } }, '/envios-em-massa');
    await page.getByRole('button', { name: 'Novo envio em massa' }).click();
    const dialog = page.getByRole('dialog');
    await expect(dialog.getByRole('link')).toHaveCount(25);
    await expect(dialog.getByText('Há mais modelos: pesquise pelo nome.')).toBeVisible();
    await dialog.getByRole('searchbox').fill('prestacao 30');
    await expect(dialog.getByRole('link')).toHaveCount(1);
    await dialog.getByRole('link', { name: 'Contrato de prestação 30' }).click();
    await expect(page.getByRole('heading', { name: 'Envio em massa', level: 1 })).toBeVisible();

    await open(page, `/envios-em-massa/${lote}`);
    await expect(page.locator('tbody tr')).toHaveCount(25);
    await page.getByRole('button', { name: 'Próxima página' }).click();
    await expect(page.locator('tbody tr').first()).toContainText('Pessoa 26');
    await page.getByRole('button', { name: /^Não enviadas/ }).click();
    await expect(page).toHaveURL(/linhas=nao-enviadas$/);
    await expect(page.locator('tbody tr').first()).toContainText('Pessoa 1');
});

test('envio em massa: a tela do lote diz quantos convites do WhatsApp ainda vão sair, no celular e no computador', async ({ visit }) => {
    for (const device of [PHONE, DESKTOP]) {
        const page = await visit(device);
        const { lote } = await enter(page, { batch: { name: LONG_NAMES[2], whatsapp: 12 } }, '/envios-em-massa');
        await textSize(page, 2);
        await open(page, `/envios-em-massa/${lote}`);
        const notice = page.getByText('Faltam sair 12 convites pelo WhatsApp. Eles vão aos poucos: até 30 por hora e 200 por dia. O que passar disso sai no dia seguinte. Não precisa enviar de novo.');
        await expect(notice).toBeVisible();
        expect(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBeLessThanOrEqual(0);
    }
});

test('Relatórios com o ponto do milhar, e o exemplo do webhook é aceito pelo campo', async ({ visit }) => {
    const page = await visit(DESKTOP);
    await enter(page, { plan: 'Corporate', envelopes: 1234 }, '/relatorios');
    await expect(page.getByRole('link', { name: '1.234 Enviados' })).toBeVisible();
    await expect(page.getByRole('link', { name: '1.234 Em curso' })).toBeVisible();
    expect(await page.locator('main').evaluate((e) => e.outerHTML)).not.toMatch(/\b1234\b/);

    await open(page, '/configuracoes/api?tab=webhooks');
    await page.getByRole('button', { name: 'Novo webhook' }).first().click();
    const url = page.getByLabel('URL');
    await url.fill((await url.getAttribute('placeholder'))!);
    expect(await url.evaluate((e) => (e as HTMLInputElement).validity.valid)).toBe(true);
});

test('Dados da empresa: o erro do outro cartão vem para a tela', async ({ visit }) => {
    const page = await visit(SHORT);
    await enter(page, { account: { document: '123' } }, '/configuracoes/conta');
    await page.getByRole('button', { name: 'Salvar' }).last().click();
    await expect(page.getByLabel('CPF ou CNPJ')).toBeFocused();
    await expect(page.getByLabel('CPF ou CNPJ')).toBeInViewport({ ratio: 1 });
    await expect(page.getByText('Informe o CPF com 11 números ou o CNPJ com 14 caracteres.')).toBeVisible();
});

test('os títulos descem um nível por vez, e a tabela que rola se alcança pelo teclado', async ({ visit }) => {
    const page = await visit();
    await enter(page, { notifications: 3, contacts: ['Ana'], rewards: 1, batch: { name: 'Contratos' }, payments: [{ days: -3 }] }, '/configuracoes/plano');
    for (const url of ['plano', 'plano/pagamento', 'perfil', 'assinatura', 'seguranca', 'conta', 'notificacoes', 'usuarios', 'api', 'indique-e-ganhe'].map((s) => `/configuracoes/${s}`).concat('/contatos', '/notificacoes', '/envios-em-massa', '/relatorios')) {
        await open(page, url);
        if (url === '/notificacoes') await expect(page.getByText('Contrato 1').first()).toBeVisible();
        const levels = await page.locator('main :is(h1, h2, h3, h4, h5)').evaluateAll((all) => all.map((h) => Number(h.tagName[1])));
        expect(levels.filter((level, i) => level > (levels[i - 1] ?? 0) + 1), `${url}: ${levels}`).toEqual([]);
    }

    await open(page, '/configuracoes/plano');
    await page.getByRole('button', { name: /^Compare os planos/ }).click();
    const table = page.getByRole('region', { name: 'Comparativo dos planos' });
    await table.focus();
    await page.keyboard.press('ArrowRight');
    await expect.poll(() => table.evaluate((e) => e.scrollLeft)).toBeGreaterThan(0);
    // A que cabe inteira não vira mais uma parada do Tab.
    await expect(page.getByRole('region', { name: 'Cobranças' })).toHaveCount(0);
});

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

test.describe('o servidor recusa antes de a sessão abrir', () => {
    test.use({ expectedErrors: /status of 50[03]/ });

    test('a ação avisa na própria tela, sem abrir a resposta numa janela', async ({ visit }) => {
        const page = await visit();
        await enter(page, {}, '/configuracoes/perfil');
        await page.getByLabel(/^Nome/).first().fill('Rita Nova');
        for (const status of [503, 500]) {
            await page.route('**/configuracoes/perfil', (route) => route.fulfill({ status, contentType: 'text/html', body: '<p>Não foi possível concluir agora.</p>' }), { times: 1 });
            await page.getByRole('button', { name: /^Salvar/ }).first().click();
            await expect(page.getByText('O servidor não respondeu. Tente de novo em instantes.')).toHaveCount(status === 503 ? 1 : 2);
            await expect(page.locator('#inertia-error-dialog')).toHaveCount(0);
        }
    });
});
