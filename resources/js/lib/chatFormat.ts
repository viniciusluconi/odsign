/**
 * Formatação de chat em HTML seguro (*negrito*, _itálico_, ~riscado~ e quebras de linha), para v-html: o texto é
 * escapado antes. links: endereços https viram links (abrem em outra aba). É o formato do WhatsApp, usado também pelo
 * chat do app (painel Ajuda) e pelo Chat do Superadmin.
 */
export function waFormat(text: string | null | undefined, links = false): string {
    const safe = String(text ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
    const html = safe
        .replace(/\*([^*\n]+)\*/g, '<strong>$1</strong>')
        .replace(/(^|\s)_([^_\n]+)_(?=\s|$|[.,!?])/g, '$1<em>$2</em>')
        .replace(/~([^~\n]+)~/g, '<s>$1</s>')
        .replace(/\n/g, '<br>');
    return links ? html.replace(/(https:\/\/[^\s<]+[^\s<.,;:!?)])/g, '<a href="$1" target="_blank" rel="noopener" class="text-accent-600 underline break-all">$1</a>') : html;
}
