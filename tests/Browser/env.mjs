import { existsSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

/** Endereço, pastas e variáveis do app nos testes de navegador: banco, arquivos, e-mail e filas próprios, acima do .env. */
export const root = fileURLToPath(new URL('../../', import.meta.url));
export const home = fileURLToPath(new URL('./.app/', import.meta.url));
/** O PHP da produção (8.5) quando há mais de um instalado. */
export const php = process.env.E2E_PHP ?? (existsSync('/usr/bin/php8.5') ? '/usr/bin/php8.5' : 'php');
export const port = Number(process.env.E2E_PORT ?? 8190);
export const base = `http://127.0.0.1:${port}`;
/** O navegador: E2E_CHROME (o Chrome do sistema), o da nuvem ou, sem eles, o que o Playwright instalou. */
export const chrome = process.env.E2E_CHROME ?? ['/opt/pw-browsers/chromium'].find((path) => existsSync(path));

export const env = {
    ...process.env,
    APP_NAME: 'ODSign',
    APP_ENV: 'e2e',
    APP_KEY: `base64:${Buffer.alloc(32, 'odsign-e2e').toString('base64')}`,
    APP_DEBUG: 'false',
    APP_URL: base,
    VERIFY_DOMAIN: '',
    // Links curtos: o domínio existe, e a funcionalidade é ligada para as pessoas dos testes dela.
    SHORT_DOMAIN: 'ods.li',
    HOSTING: 'docker',
    HMR_KEY: '',
    LARAVEL_STORAGE_PATH: `${home}storage`,
    DB_CONNECTION: 'sqlite',
    DB_URL: '',
    DB_DATABASE: `${home}banco.sqlite`,
    // Quatro processos gravando ao mesmo tempo: a transação espera a vez já no começo, em vez de falhar ao gravar.
    DB_TRANSACTION_MODE: 'IMMEDIATE',
    DOCUMENTS_DISK: 'local',
    FILESYSTEM_DISK: 'local',
    SESSION_DRIVER: 'file',
    CACHE_STORE: 'file',
    QUEUE_CONNECTION: 'sync',
    MAIL_MAILER: 'array',
    LOG_CHANNEL: 'single',
    LOG_ACCESS_ENABLED: 'false',
    BCRYPT_ROUNDS: '4',
    CLAMAV_SOCKET: '',
    // A página de pagamento abre, e nenhum pedido do servidor sai da máquina: o proxy não existe.
    ASAAS_API_KEY: 'chave-de-teste',
    ASAAS_ENVIRONMENT: 'sandbox',
    ASAAS_SUSPEND_AFTER_DAYS: '7',
    HTTPS_PROXY: 'http://127.0.0.1:9',
    https_proxy: 'http://127.0.0.1:9',
    GOTENBERG_URL: '',
    AWS_ACCESS_KEY_ID: '',
    AWS_SECRET_ACCESS_KEY: '',
    AWS_BUCKET: '',
    AWS_ENDPOINT: '',
    SITE_DOMAIN: '',
};
