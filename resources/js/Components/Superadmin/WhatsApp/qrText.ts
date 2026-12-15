/**
 * Texto do WhatsApp por QR Code no navegador (prévia do editor), com as mesmas regras do backend
 * (App\Services\WhatsApp\Qr\QrTexts::fill): variáveis {{nome}}; a linha com variáveis que ficaram todas vazias sai;
 * "()" vazio some e "Olá, ." vira "Olá.".
 */
const VAR = /\{\{\s*([a-z_]+)\s*\}\}/gi;

export function qrVariables(template: string): string[] {
    return [...new Set([...template.matchAll(VAR)].map((m) => m[1].toLowerCase()))];
}

export function renderQr(template: string, values: Record<string, string | null | undefined>): string {
    const lines: string[] = [];
    for (const raw of template.split(/\r\n|\r|\n/)) {
        const vars = qrVariables(raw);
        if (vars.length && vars.every((k) => !values[k])) continue;
        const line = raw
            .replace(VAR, (_, k: string) => values[k.toLowerCase()] ?? '')
            .replace(/\s*\(\s*\)/g, '')
            .replace(/,\s*([.!?])/g, '$1')
            .replace(/[ \t]{2,}/g, ' ')
            .trimEnd();
        lines.push(line);
    }
    return lines.join('\n').replace(/\n{3,}/g, '\n\n').trim();
}
