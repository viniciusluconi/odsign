import { cpSync, readFileSync } from 'node:fs';
import { defineConfig, type Plugin } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import tailwindcss from '@tailwindcss/vite';
import { fileURLToPath, URL } from 'node:url';

// Dev server atrás de proxy HTTPS (ex.: Caddy em app.odsign.com.br): VITE_PUBLIC_ORIGIN=https://app.odsign.com.br.
// O navegador carrega /@vite, /resources e /node_modules pelo próprio domínio e o HMR usa wss em /__vite_hmr.
const publicOrigin = process.env.VITE_PUBLIC_ORIGIN ? new URL(process.env.VITE_PUBLIC_ORIGIN) : null;

/**
 * O que o pdf.js busca pelo nome na hora de desenhar (resources/js/lib/pdf.ts): os decodificadores das digitalizações (fax
 * G4, JBIG2 e JPEG 2000), os mapas de caracteres, as fontes padrão e os perfis de cor. Vão ao lado do build, da versão
 * instalada e com ela no endereço: uma versão nova nunca encontra os arquivos da anterior guardados no navegador.
 */
function pdfjsFiles(): Plugin {
    const source = fileURLToPath(new URL('./node_modules/pdfjs-dist', import.meta.url));
    const { version } = JSON.parse(readFileSync(`${source}/package.json`, 'utf8')) as { version: string };
    return {
        name: 'odsign:pdfjs-files',
        apply: 'build',
        writeBundle({ dir }) {
            for (const folder of ['wasm', 'cmaps', 'standard_fonts', 'iccs']) cpSync(`${source}/${folder}`, `${dir}/pdfjs-${version}/${folder}`, { recursive: true });
        },
    };
}

export default defineConfig({
    plugins: [
        laravel({
            // As quatro Inter do e-mail (resources/views/mail/envelope.blade.php) entram como arquivos próprios para o
            // Vite::asset achar no manifesto.
            input: [
                'resources/css/app.css',
                'resources/js/app.ts',
                'resources/fonts/web/inter/Inter-Regular.woff2',
                'resources/fonts/web/inter/Inter-Medium.woff2',
                'resources/fonts/web/inter/Inter-SemiBold.woff2',
                'resources/fonts/web/inter/Inter-Bold.woff2',
            ],
            refresh: true,
            // Nunca public/hot (valeria para todos): só o superadmin usa o dev server (SuperadminViteDevServer).
            hotFile: 'storage/framework/vite.hot',
        }),
        vue({
            template: { transformAssetUrls: { base: null, includeAbsolute: false } },
        }),
        tailwindcss(),
        pdfjsFiles(),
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
    // O processo do pdf.js (resources/js/lib/pdfWorker.ts) é um módulo, como o original.
    worker: { format: 'es' },
});
