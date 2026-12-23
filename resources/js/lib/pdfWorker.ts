import 'pdfjs-dist/legacy/build/pdf.worker.min.mjs';

/**
 * Processo do pdf.js (lib/pdf.ts). Quando ele não consegue ler uma imagem da folha, só escreve no console e segue: a folha
 * apareceria incompleta, como se estivesse certa. O aviso vai também para a página, que mostra o problema e não deixa assinar.
 */
const { warn } = console;
console.warn = (...args: unknown[]) => {
    if (/Unable to decode (?:inline )?image|ignoring XObject: "(?:Jbig2|Jpx|Jpeg)Error/.test(String(args[0]))) self.postMessage('undecoded');
    warn(...args);
};
