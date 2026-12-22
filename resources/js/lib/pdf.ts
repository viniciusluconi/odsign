// Build "legacy" do pdf.js: a padrão (moderna) chama APIs recentes sem polyfill (Map.getOrInsertComputed,
// Math.sumPrecise...) e quebra no Safari/iOS antes mesmo de baixar o PDF. A legacy traz os polyfills.
import * as pdfjs from 'pdfjs-dist/legacy/build/pdf.mjs';
import workerUrl from 'pdfjs-dist/legacy/build/pdf.worker.min.mjs?url';

pdfjs.GlobalWorkerOptions.workerSrc = workerUrl;

/**
 * Pastas que o pdf.js busca pelo nome: sem os decodificadores (wasm), a digitalização em fax G4, JBIG2 ou JPEG 2000 sai em
 * branco, sem erro. No build, as que o vite.config.ts publica; no servidor do Vite, as do próprio pacote.
 */
const files = import.meta.env.DEV ? new URL(/* @vite-ignore */ '/node_modules/pdfjs-dist/', import.meta.url).href : new URL(`${import.meta.env.BASE_URL}pdfjs-${pdfjs.version}/`, document.baseURI).href;

/** Abre um PDF do app com tudo o que ele pode pedir para ser desenhado. */
export function openPdf(url: string): pdfjs.PDFDocumentLoadingTask {
    return pdfjs.getDocument({
        url,
        withCredentials: true,
        wasmUrl: `${files}wasm/`,
        cMapUrl: `${files}cmaps/`,
        cMapPacked: true,
        standardFontDataUrl: `${files}standard_fonts/`,
        iccUrl: `${files}iccs/`,
    });
}
export type { PDFDocumentProxy } from 'pdfjs-dist/legacy/build/pdf.mjs';
