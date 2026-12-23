import { defineConfig } from '@playwright/test';
import { base, chrome } from './env.mjs';

/** Testes de navegador (npm run e2e): o app de verdade, com banco próprio e pessoas fictícias. */
export default defineConfig({
    testDir: '.',
    outputDir: './.saida',
    fullyParallel: true,
    forbidOnly: !!process.env.CI,
    retries: process.env.CI ? 1 : 0,
    workers: process.env.CI ? 2 : 3,
    timeout: 30_000,
    expect: { timeout: 10_000 },
    reporter: [['list']],
    use: {
        baseURL: base,
        actionTimeout: 10_000,
        locale: 'pt-BR',
        timezoneId: 'America/Sao_Paulo',
        trace: process.env.CI ? 'on-first-retry' : 'off',
        screenshot: 'only-on-failure',
        launchOptions: { executablePath: chrome },
    },
    webServer: {
        command: 'node server.mjs',
        url: `${base}/up`,
        timeout: 120_000,
        gracefulShutdown: { signal: 'SIGTERM', timeout: 5_000 },
    },
});
