#!/usr/bin/env node
/**
 * Teste, no ambiente de testes (sandbox) do Asaas, da cobrança no cartão guardado: a base do Pague pelo uso e do excedente.
 * Confere o que a documentação deixa em aberto antes de o app depender disso. Não usa nada do app nem do banco e não roda
 * em produção: só aceita chave de sandbox ($aact_hmlg_) e só fala com api-sandbox.asaas.com.
 *
 *   node scripts/asaas-sandbox-cartao.mjs [--manter] [--criar-chave-pix]
 *
 * A chave fica num arquivo do servidor, fora do repositório: /root/.config/odsign/asaas-sandbox.key (permissão 600), ou o
 * caminho de ASAAS_SANDBOX_KEY_FILE. Ela, os cartões e os tokens nunca aparecem na saída.
 *
 * A cobrança segue o desenho do app: nasce no cartão (CREDIT_CARD), só aceita Pix depois da recusa (muda para UNDEFINED) e,
 * com erro 5xx ou sem resposta, é consultada antes de tentar de novo (o sandbox às vezes responde 500 e deixa a cobrança
 * em aberto). Quantas vezes isso aconteceu sai no resumo: nada é escondido.
 *
 * --manter            deixa o cliente e as cobranças de teste no sandbox, para olhar no painel
 * --criar-chave-pix   cria uma chave Pix aleatória na conta de testes, se faltar (o sandbox não deixa removê-la depois)
 *
 * Saída: 0 = tudo o que é essencial passou; 1 = algo essencial falhou (parar o projeto e avisar); 2 = o teste não rodou.
 */
import { readFileSync, statSync } from 'node:fs';

const SANDBOX = 'https://api-sandbox.asaas.com/v3';
const KEY_FILE = process.env.ASAAS_SANDBOX_KEY_FILE || '/root/.config/odsign/asaas-sandbox.key';
// Só para testar este arquivo contra um servidor de mentira na própria máquina.
const LOCAL = process.env.ASAAS_SANDBOX_LOCAL || '';
const BASE = /^http:\/\/127\.0\.0\.1:\d+$/.test(LOCAL) ? LOCAL : SANDBOX;
const flags = new Set(process.argv.slice(2));

// Cartões de teste da documentação do Asaas ("Testando pagamento com cartão de crédito").
const APPROVED = '4539656048392220';
const REFUSED = '5184019740373151';
// Pessoa fictícia; o IP é de uma faixa reservada para exemplos (o Asaas pede o do cliente, nunca o do servidor).
const HOLDER = { name: 'Cliente de Teste', email: 'cliente.teste@example.com', cpfCnpj: '52998224725', postalCode: '01310100', addressNumber: '100', phone: '1130000000' };
const CLIENT_IP = '203.0.113.10';

const secrets = new Set();
const results = [];
const hide = (text) => [...secrets].reduce((t, s) => t.replaceAll(s, '••••'), String(text));
const say = (text) => console.log(hide(text));
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

function stop(message) {
    console.error(hide(message));
    process.exit(2);
}

/** Uma parte do teste: as partes rodam ao mesmo tempo, e a saída de cada uma sai junta, na ordem. */
async function section(title, fn) {
    const lines = [];
    /** Registra um resultado. `essential`: sem ele o desenho da cobrança não funciona. */
    const check = (name, ok, detail = '', essential = true) => {
        results.push({ name, ok, essential });
        lines.push(`  ${ok ? 'OK     ' : essential ? 'FALHOU ' : 'ATENÇÃO'} ${name}${detail ? `: ${detail}` : ''}`);
        return ok;
    };
    try {
        await fn(check, (text) => lines.push(`          ${text}`));
    } catch (e) {
        check(`${title}: terminar esta parte`, false, e.message);
    }
    return () => say([title, ...lines].join('\n'));
}

function readKey() {
    let mode;
    let key;
    try {
        mode = statSync(KEY_FILE).mode & 0o077;
        key = readFileSync(KEY_FILE, 'utf8').trim();
    } catch {
        stop(`Falta a chave de API do sandbox em ${KEY_FILE}.`);
    }
    secrets.add(key);
    if (mode) stop(`O arquivo ${KEY_FILE} pode ser lido por outros usuários: use chmod 600.`);
    if (!key.startsWith('$aact_hmlg_')) stop('A chave não é do sandbox (o prefixo dela é $aact_hmlg_). Nada foi enviado.');
    return key;
}

const key = readKey();

/** Uma chamada: nunca lança por recusa. status 0 = sem resposta. */
async function call(method, uri, body, timeout = 60_000) {
    try {
        const res = await fetch(BASE + uri, {
            method,
            headers: { access_token: key, accept: 'application/json', 'content-type': 'application/json', 'user-agent': 'ODSign' },
            body: body === undefined ? undefined : JSON.stringify(body),
            signal: AbortSignal.timeout(timeout),
            redirect: 'error',
        });
        const json = await res.json().catch(() => ({}));
        const error = (json?.errors ?? []).map((e) => `${e.code ?? ''} ${e.description ?? ''}`.trim()).join(' | ');
        return { ok: res.ok, status: res.status, json, error: res.ok ? '' : `HTTP ${res.status} ${error}`.trim() };
    } catch (e) {
        return { ok: false, status: 0, json: {}, error: `sem resposta (${e.name})` };
    }
}

const PAID = ['CONFIRMED', 'RECEIVED'];
const OPEN = ['PENDING', 'OVERDUE'];
const run = Date.now().toString(36);
const customers = [];
const charges = [];

/** Dia de hoje em Brasília mais `days`, aaaa-mm-dd. */
const day = (days) => new Intl.DateTimeFormat('sv-SE', { timeZone: 'America/Sao_Paulo' }).format(new Date(Date.now() + days * 86_400_000));
const card = (number) => ({ holderName: HOLDER.name, number, expiryMonth: '12', expiryYear: String(new Date().getFullYear() + 3), ccv: '123' });
const statusOf = async (id) => (await call('GET', `/payments/${id}`)).json?.status ?? 'desconhecida';
const pay = (id, body, timeout) => call('POST', `/payments/${id}/payWithCreditCard`, body, timeout);

async function customer(label) {
    const res = await call('POST', '/customers', { name: `${HOLDER.name} ${label}`, cpfCnpj: HOLDER.cpfCnpj, email: HOLDER.email, notificationDisabled: true, externalReference: `teste:${run}:${label}` });
    if (!res.ok) stop(`O cliente de teste não foi criado: ${res.error}`);
    customers.push(res.json.id);
    return res.json.id;
}

async function tokenize(owner, number) {
    const res = await call('POST', '/creditCard/tokenizeCreditCard', { customer: owner, creditCard: card(number), creditCardHolderInfo: HOLDER, remoteIp: CLIENT_IP });
    if (res.json?.creditCardToken) secrets.add(res.json.creditCardToken);
    return res;
}

/** A fatura no Asaas: nasce no cartão, sem Pix nem boleto. */
async function charge(owner, value, label) {
    const reference = `teste:${run}:${label}`;
    const res = await call('POST', '/payments', { customer: owner, billingType: 'CREDIT_CARD', value, dueDate: day(3), description: 'Teste da fatura de uso', externalReference: reference });
    if (res.ok) charges.push(res.json.id);
    return { ...res, id: res.json?.id, value, reference };
}

const uncertain = (res) => res.status === 0 || res.status >= 500;
const wait = (ms) => sleep(BASE === SANDBOX ? ms : 20);
let attempts = 0;
const doubts = [];

/**
 * Cobra como o app vai cobrar: a recusa (4xx) é definitiva; 5xx ou sem resposta não é recusa nem confirmação, então a
 * situação é consultada e só se repete com a cobrança ainda em aberto. No máximo 3 vezes.
 */
async function collect(id, body) {
    for (let n = 1; ; n++) {
        attempts++;
        const res = await pay(id, body);
        if (!uncertain(res)) return { ...res, state: await statusOf(id) };
        await wait(4000);
        const state = await statusOf(id);
        doubts.push(state);
        if (PAID.includes(state)) return { ...res, ok: true, state };
        if (!OPEN.includes(state) || n === 3) return { ...res, state };
    }
}

async function cleanup() {
    if (flags.has('--manter')) return say(`\nDados mantidos no sandbox (referência teste:${run}).`);
    // O estorno logo depois do pagamento pode ser recusado ("tente novamente em alguns instantes").
    const refund = async (id) => {
        for (let n = 0; n < 4; n++) {
            if (n) await wait(4000);
            if (!PAID.includes(await statusOf(id)) || (await call('POST', `/payments/${id}/refund`, {})).ok) return true;
        }
        return false;
    };
    const refunds = await Promise.all(charges.map(refund));
    // Remover o cliente remove também as cobranças em aberto dele.
    const removals = await Promise.all(customers.map(async (id) => (await call('DELETE', `/customers/${id}`)).ok));
    const left = [...refunds, ...removals].filter((done) => !done).length;
    say(left ? `\nLimpeza: ${left} item(ns) de teste ficaram no sandbox (referência teste:${run}).` : '\nLimpeza: dados de teste estornados e removidos do sandbox.');
}

async function test() {
    say(`Asaas, ambiente de testes: ${BASE}\n`);
    const access = await call('GET', '/myAccount/commercialInfo/');
    if (!access.ok) stop(`A chave não foi aceita: ${access.error}`);

    const [owner, other] = [await customer('A'), await customer('B')];
    let token = null;
    let refusal = null;
    (await section('1. Guardar o cartão sem cobrar', async (check, note) => {
        const saved = await tokenize(owner, APPROVED);
        token = saved.json?.creditCardToken ?? null;
        if (!check('Guardar o cartão', Boolean(token), token ? `${saved.json.creditCardBrand} final ${saved.json.creditCardNumber}` : saved.error)) return;
        const none = await call('GET', `/payments?customer=${owner}`);
        check('Guardar o cartão não cria cobrança', none.ok && (none.json.data ?? []).length === 0);
        const bad = await tokenize(owner, REFUSED);
        refusal = bad.json?.creditCardToken ? { creditCardToken: bad.json.creditCardToken } : { creditCard: card(REFUSED), creditCardHolderInfo: HOLDER };
        note(bad.ok ? 'O cartão de recusa pôde ser guardado: a recusa vem na cobrança.' : `O cartão de recusa é barrado ao guardar (${bad.error}): a recusa é testada com os dados dele.`);
    }))();
    if (!token) return;
    const good = { creditCardToken: token };

    const parts = [
        // Só com o token: sem dados do cartão, do titular nem IP, porque o cliente não está presente.
        section('2. Cobrar depois, com valores diferentes, sem o cliente presente', async (check) => {
            await Promise.all([[17.91, 'fatura-1'], [143, 'fatura-2'], [5, 'minimo']].map(async ([value, label]) => {
                const invoice = await charge(owner, value, label);
                if (!invoice.ok) return check(`Criar a cobrança de R$ ${value.toFixed(2)}`, false, invoice.error);
                const paid = await collect(invoice.id, good);
                check(`Cobrar R$ ${value.toFixed(2)} no cartão guardado`, paid.ok && PAID.includes(paid.state), paid.error || paid.state);
            }));
            const below = await charge(owner, 4.99, 'abaixo');
            check('R$ 4,99 é recusado (mínimo de R$ 5,00)', !below.ok, below.ok ? 'aceito na criação: o mínimo pode ser menor' : below.error, false);
        }),

        section('3. Nunca cobrar duas vezes', async (check, note) => {
            const invoice = await charge(owner, 22.4, 'repetida');
            const paid = await collect(invoice.id, good);
            check('Cobrar a fatura', paid.ok && PAID.includes(paid.state), paid.error || paid.state);
            const found = await call('GET', `/payments?customer=${owner}&externalReference=${encodeURIComponent(invoice.reference)}`);
            check('Achar a cobrança pela nossa referência', (found.json.data ?? []).length === 1 && found.json.data[0].id === invoice.id);
            const again = await collect(invoice.id, good);
            check('Cobrar de novo uma fatura paga é recusado', !again.ok && again.status >= 400 && again.status < 500, again.error || `aceito, situação ${again.state}`);
            const both = await charge(owner, 23.4, 'ao-mesmo-tempo');
            const two = await Promise.all([pay(both.id, good), pay(both.id, good)]);
            check('Dois pedidos ao mesmo tempo: só um passa', two.filter((r) => r.ok).length <= 1, two.map((r) => (r.ok ? r.json.status : r.error)).join(' / '), false);
            note('No app, a fatura fica travada durante a cobrança: dois pedidos ao mesmo tempo não chegam ao Asaas.');
        }),

        section('4. Cartão recusado: nova tentativa na mesma cobrança', async (check) => {
            const invoice = await charge(owner, 25.5, 'recusa');
            const refused = await collect(invoice.id, refusal);
            check('A recusa vem com erro claro', !refused.ok && refused.status === 400, refused.error || `aceito, situação ${refused.state}`);
            if (!check('Depois da recusa a cobrança segue aberta', OPEN.includes(refused.state), refused.state)) return;
            const second = await collect(invoice.id, good);
            check('Nova tentativa, com outro cartão', second.ok && PAID.includes(second.state), second.error || second.state);
        }),

        section('5. Fatura vencida', async (check) => {
            const invoice = await charge(owner, 31.2, 'vencida');
            await collect(invoice.id, refusal);
            const forced = await call('POST', `/sandbox/payment/${invoice.id}/overdue`, {});
            const state = await statusOf(invoice.id);
            if (!check('Simular o vencimento', state === 'OVERDUE', forced.error || state)) return;
            const paid = await collect(invoice.id, good);
            check('Cobrar no cartão guardado depois do vencimento', paid.ok && PAID.includes(paid.state), paid.error || paid.state);
        }),

        section('6. Pix só depois da recusa', async (check, note) => {
            if (flags.has('--criar-chave-pix')) {
                const keys = await call('GET', '/pix/addressKeys?status=ACTIVE');
                if (keys.ok && !(keys.json.data ?? []).length) {
                    const made = await call('POST', '/pix/addressKeys', { type: 'EVP' });
                    note(`Chave Pix de teste: ${made.ok ? 'criada' : made.error}`);
                    await wait(5000);
                }
            }
            const invoice = await charge(owner, 19.9, 'pix');
            const before = await call('GET', `/payments/${invoice.id}/pixQrCode`);
            check('Antes da recusa, a fatura não aceita Pix', !before.ok, before.error || 'aceitou', false);
            await collect(invoice.id, refusal);
            const opened = await call('PUT', `/payments/${invoice.id}`, { billingType: 'UNDEFINED', value: invoice.value, dueDate: day(3) });
            check('Liberar outras formas na mesma cobrança', opened.ok, opened.error);
            const qr = await call('GET', `/payments/${invoice.id}/pixQrCode`);
            if (!check('Pix na mesma cobrança', qr.ok && Boolean(qr.json.payload), qr.ok ? '' : `${qr.error} (a conta de testes precisa de uma chave Pix: --criar-chave-pix)`)) return;
            const received = await call('POST', `/sandbox/payment/${invoice.id}/confirm`, {});
            const state = await statusOf(invoice.id);
            check('Pagamento por fora do cartão confirma a cobrança', PAID.includes(state) || state === 'RECEIVED_IN_CASH', received.error || state);
            const twice = await collect(invoice.id, good);
            check('Fatura paga por fora não é cobrada no cartão', !twice.ok && twice.status >= 400 && twice.status < 500, twice.error || `aceito, situação ${twice.state}`);
        }),

        section('7. Sem resposta: consultar antes de repetir', async (check, note) => {
            await Promise.all([150, 1200].map(async (ms) => {
                const invoice = await charge(owner, 42.3 + ms / 1000, `sem-resposta-${ms}`);
                const cut = await pay(invoice.id, good, ms);
                let state = await statusOf(invoice.id);
                const seen = [state];
                for (let i = 0; i < 6 && !PAID.includes(state); i++) {
                    await wait(3000);
                    state = await statusOf(invoice.id);
                    if (seen.at(-1) !== state) seen.push(state);
                }
                note(`Resposta cortada em ${ms} ms (${cut.error || `HTTP ${cut.status}`}): situação ${seen.join(' → ')}`);
                if (PAID.includes(state)) return check(`Cortada em ${ms} ms: a consulta mostra que foi paga`, true, state);
                const resumed = await collect(invoice.id, good);
                check(`Cortada em ${ms} ms: repetir depois de ver que não foi paga`, resumed.ok && PAID.includes(resumed.state), resumed.error || resumed.state);
            }));
        }),

        section('8. O cartão guardado só serve para o próprio cliente', async (check) => {
            const invoice = await charge(other, 12, 'outro-cliente');
            const misuse = await collect(invoice.id, good);
            check('Cartão de um cliente não paga a fatura de outro', !misuse.ok && !PAID.includes(misuse.state), misuse.error || 'aceito');
        }),
    ];
    for (const part of parts) (await part)();
}

try {
    await test();
} finally {
    if (customers.length) await cleanup();
}

const broken = results.filter((r) => r.essential && !r.ok);
const notes = results.filter((r) => !r.essential && !r.ok);
say(`\n${results.filter((r) => r.ok).length} de ${results.length} conferências passaram.`);
if (notes.length) say(`Para avaliar: ${notes.map((r) => r.name).join('; ')}.`);
if (doubts.length) say(`Instabilidade: ${doubts.length} de ${attempts} cobranças tiveram erro 5xx ou ficaram sem resposta; ao consultar, ${doubts.join(', ')}.`);
say(broken.length ? `PARE: ${broken.map((r) => r.name).join('; ')}.` : 'O essencial passou: a cobrança no cartão guardado funciona no sandbox.');
process.exitCode = broken.length ? 1 : 0;
