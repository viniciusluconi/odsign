/** Formatação do WhatsApp (*negrito*, _itálico_, ~riscado~ e quebras de linha) em HTML seguro, para v-html: o texto é escapado antes. */
export function waFormat(text: string | null | undefined): string {
    return String(text ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/\*([^*\n]+)\*/g, '<strong>$1</strong>')
        .replace(/(^|\s)_([^_\n]+)_(?=\s|$|[.,!?])/g, '$1<em>$2</em>')
        .replace(/~([^~\n]+)~/g, '<s>$1</s>')
        .replace(/\n/g, '<br>');
}
