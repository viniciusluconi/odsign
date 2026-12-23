// Build "legacy" do pdf.js: a padrão (moderna) chama APIs recentes sem polyfill (Map.getOrInsertComputed,
// Math.sumPrecise...) e quebra no Safari/iOS antes mesmo de baixar o PDF. A legacy traz os polyfills.
import * as pdfjs from 'pdfjs-dist/legacy/build/pdf.mjs';

/**
 * Pastas que o pdf.js busca pelo nome: sem os decodificadores (wasm), a digitalização em fax G4, JBIG2 ou JPEG 2000 sai em
 * branco, sem erro. No build, as que o vite.config.ts publica; no servidor do Vite, as do próprio pacote.
 */
const files = import.meta.env.DEV ? new URL(/* @vite-ignore */ '/node_modules/pdfjs-dist/', import.meta.url).href : new URL(`${import.meta.env.BASE_URL}pdfjs-${pdfjs.version}/`, document.baseURI).href;

export interface SheetSize {
    w: number;
    h: number;
}
export interface PdfFile {
    /** Folhas na ordem, em pontos (escala 1), já giradas como aparecem. */
    sizes: SheetSize[];
    page: (number: number) => Promise<pdfjs.PDFPageProxy>;
    /** Imagens que o pdf.js não conseguiu ler até agora (pdfWorker.ts). */
    undecoded: () => number;
    close: () => void;
}

/** Abre um PDF do app num processo só dele: fechar libera tudo, e tentar de novo começa do zero. */
export async function openPdf(url: string): Promise<PdfFile> {
    const port = new Worker(new URL('./pdfWorker.ts', import.meta.url), { type: 'module' });
    let undecoded = 0;
    port.addEventListener('message', (e) => e.data === 'undecoded' && undecoded++);
    // O processo que não carrega (a rede caiu) não responde nunca: sem isto, a página ficaria carregando para sempre.
    const broken = new Promise<never>((_, reject) => port.addEventListener('error', () => reject(new Error('O leitor de PDF não carregou.')), { once: true }));
    const worker = pdfjs.PDFWorker.create({ port });
    const task = pdfjs.getDocument({
        url,
        worker,
        withCredentials: true,
        wasmUrl: `${files}wasm/`,
        cMapUrl: `${files}cmaps/`,
        cMapPacked: true,
        standardFontDataUrl: `${files}standard_fonts/`,
        iccUrl: `${files}iccs/`,
    });
    const close = () => {
        void task.destroy().catch(() => undefined);
        worker.destroy();
        port.terminate();
    };
    try {
        const doc = await Promise.race([task.promise, broken]);
        const pages = await Promise.all(Array.from({ length: doc.numPages }, (_, i) => doc.getPage(i + 1)));
        const sizes = pages.map((page) => page.getViewport({ scale: 1 })).map(({ width: w, height: h }) => ({ w, h }));
        return { sizes, page: (number) => doc.getPage(number), undecoded: () => undecoded, close };
    } catch (e) {
        close();
        throw e;
    }
}

/** O que dizer quando o documento não abre. */
export function pdfProblem(e: unknown): string {
    const status = (e as { status?: number }).status;
    if (status === 429) return 'Foram muitos pedidos seguidos. Espere um minuto e tente de novo.';
    if (status || (e as Error).name === 'InvalidPDFException') return 'Tente de novo em instantes. Se continuar assim, fale com quem enviou.';
    return 'Confira a sua conexão e tente de novo.';
}
