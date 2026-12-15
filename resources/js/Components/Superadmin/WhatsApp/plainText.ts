/**
 * Texto comum do WhatsApp no navegador (editor e prévia da aba Mensagens): o mesmo texto vale no QR Code e na conversa
 * aberta da Cloud API. As mesmas regras do backend (App\Services\WhatsApp\PlainTexts::fill): variáveis {{nome}}; a linha
 * com variáveis que ficaram todas vazias sai; "()" vazio some e "Olá, ." vira "Olá.".
 */
const VAR = /\{\{\s*([a-z_]+)\s*\}\}/gi;

export function textVariables(template: string): string[] {
    return [...new Set([...template.matchAll(VAR)].map((m) => m[1].toLowerCase()))];
}

export function renderText(template: string, values: Record<string, string | null | undefined>): string {
    const lines: string[] = [];
    for (const raw of template.split(/\r\n|\r|\n/)) {
        const vars = textVariables(raw);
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

/** Variáveis usadas, as que a ação não oferece e as obrigatórias que faltam (o código ou o link). */
export function textProblems(text: string, available: { key: string }[], required: string[]) {
    const used = textVariables(text);
    return {
        used,
        unknown: used.filter((k) => !available.some((v) => v.key === k)),
        missing: required.filter((k) => !used.includes(k)),
    };
}

/** {{variavel}} montado aqui: chaves duplas soltas no template conflitam com a interpolação do Vue. */
export const tag = (k: string) => `${'{'.repeat(2)}${k}${'}'.repeat(2)}`;
