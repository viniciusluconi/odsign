import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import tailwindcss from '@tailwindcss/vite';
import { fileURLToPath, URL } from 'node:url';

// Dev server atrás de proxy HTTPS (ex.: Caddy em app.odsign.com.br): VITE_PUBLIC_ORIGIN=https://app.odsign.com.br.
// O navegador carrega /@vite, /resources e /node_modules pelo próprio domínio e o HMR usa wss em /__vite_hmr.
const publicOrigin = process.env.VITE_PUBLIC_ORIGIN ? new URL(process.env.VITE_PUBLIC_ORIGIN) : null;

export default defineConfig({
    plugins: [
        laravel({
            // As quatro Amazon Ember do e-mail (resources/views/mail/envelope.blade.php) entram como arquivos próprios para o
            // Vite::asset achar no manifesto.
            input: [
                'resources/css/app.css',
                'resources/js/app.ts',
                'resources/fonts/web/amazon-ember/AmazonEmber_W_Rg.woff2',
                'resources/fonts/web/amazon-ember/AmazonEmber_Md.woff2',
                'resources/fonts/web/amazon-ember/AmazonEmber_W_SBd.woff2',
                'resources/fonts/web/amazon-ember/AmazonEmber_W_Bd.woff2',
            ],
            refresh: true,
        }),
        vue({
            template: { transformAssetUrls: { base: null, includeAbsolute: false } },
        }),
        tailwindcss(),
    ],
    resolve: {
        alias: { '@': fileURLToPath(new URL('./resources/js', import.meta.url)) },
    },
    server: {
        watch: { ignored: ['**/storage/**', '**/vendor/**'] },
        ...(publicOrigin && {
            host: '0.0.0.0',
            port: 5173,
            strictPort: true,
            origin: publicOrigin.origin,
            allowedHosts: [publicOrigin.hostname],
            hmr: {
                protocol: publicOrigin.protocol === 'https:' ? 'wss' : 'ws',
                host: publicOrigin.hostname,
                clientPort: Number(publicOrigin.port) || (publicOrigin.protocol === 'https:' ? 443 : 80),
                path: '/__vite_hmr',
            },
        }),
    },
    build: {
        chunkSizeWarningLimit: 1500,
    },
});
