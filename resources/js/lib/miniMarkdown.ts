/**
 * Markdown simples em HTML seguro, para as respostas do assistente e os artigos da central no chat de ajuda (v-html): o
 * texto é escapado antes; vale **negrito**, *itálico*, `código`, [links](https://...) (só http e https, em outra aba),
 * listas com - e 1., títulos ## e ###, citações > e parágrafos. Nada de HTML do texto passa.
 */
const esc = (s: string) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

function inline(s: string): string {
    return esc(s)
        .replace(/`([^`\n]+)`/g, '<code class="rounded-sm bg-surface-muted px-1 text-[0.9em]">$1</code>')
        .replace(/\*\*([^*\n]+)\*\*/g, '<strong>$1</strong>')
        .replace(/(^|[^*\w])\*([^*\n]+)\*(?=[^*\w]|$)/g, '$1<em>$2</em>')
        .replace(/\[([^\]\n]+)\]\((https?:\/\/[^\s)]+)\)/g, '<a href="$2" target="_blank" rel="noopener" class="font-medium text-accent-600 underline underline-offset-2">$1</a>')
        .replace(/(^|[\s(])(https:\/\/[^\s<]+[^\s<.,;:!?)])/g, '$1<a href="$2" target="_blank" rel="noopener" class="text-accent-600 underline underline-offset-2 break-all">$2</a>');
}

export function miniMarkdown(text: string | null | undefined): string {
    const lines = String(text ?? '').replace(/\r/g, '').split('\n');
    const out: string[] = [];
    let list: 'ul' | 'ol' | null = null;
    let para: string[] = [];
    const flushPara = () => {
        if (para.length) out.push(`<p>${para.map(inline).join('<br>')}</p>`);
        para = [];
    };
    const closeList = () => {
        if (list) out.push(`</${list}>`);
        list = null;
    };
    for (const raw of lines) {
        const line = raw.trimEnd();
        const ul = /^\s*[-•*]\s+(.*)$/.exec(line);
        const ol = /^\s*\d+[.)]\s+(.*)$/.exec(line);
        const h = /^(#{1,4})\s+(.*)$/.exec(line);
        const quote = /^>\s?(.*)$/.exec(line);
        if (ul || ol) {
            flushPara();
            const kind = ul ? 'ul' : 'ol';
            if (list !== kind) {
                closeList();
                out.push(kind === 'ul' ? '<ul class="list-disc space-y-1 pl-5">' : '<ol class="list-decimal space-y-1 pl-5">');
                list = kind;
            }
            out.push(`<li>${inline((ul ?? ol)![1])}</li>`);
        } else if (h) {
            flushPara();
            closeList();
            out.push(`<p class="pt-2 font-semibold text-ink-900">${inline(h[2])}</p>`);
        } else if (quote) {
            flushPara();
            closeList();
            out.push(`<p class="border-l-2 border-ink-300 pl-3 text-ink-700">${inline(quote[1])}</p>`);
        } else if (line.trim() === '' || /^!\[/.test(line.trim())) {
            flushPara();
            closeList();
        } else {
            closeList();
            para.push(line);
        }
    }
    flushPara();
    closeList();
    return out.join('');
}
