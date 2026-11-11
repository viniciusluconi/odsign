/**
 * Texto do SMS no navegador, com as mesmas regras do backend (App\Services\Sms\SmsText): variáveis {{nome}},
 * remoção de acentos e contagem de partes (160/153 caracteres no GSM-7; 70/67 com acentos ou emojis).
 */
const GSM_BASIC = '@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&\'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà';
const GSM_EXTENDED = '^{}\\[~]|€\f';

export function renderSms(template: string, values: Record<string, string | null | undefined>): string {
    return template
        .replace(/\{\{\s*([a-z_]+)\s*\}\}/gi, (_, k: string) => values[k.toLowerCase()] ?? '')
        .replace(/[ \t]{2,}/g, ' ')
        .replace(/ +([,.!?;:])/g, '$1')
        .trim();
}

export function smsVariables(template: string): string[] {
    return [...new Set([...template.matchAll(/\{\{\s*([a-z_]+)\s*\}\}/gi)].map((m) => m[1].toLowerCase()))];
}

export function asciiSms(text: string): string {
    const map: Record<string, string> = { '“': '"', '”': '"', '‘': "'", '’': "'", '–': '-', '—': '-', '…': '...', '•': '*', ' ': ' ', º: 'o', ª: 'a', '°': 'o', '`': "'" };
    return [...text]
        .map((ch) => map[ch] ?? ch)
        .join('')
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '');
}

export interface SmsMeasure {
    chars: number;
    segments: number;
    unicode: boolean;
    per_segment: number;
}

export function measureSms(text: string): SmsMeasure {
    let units = 0;
    let unicode = false;
    for (const ch of text) {
        if (GSM_EXTENDED.includes(ch)) units += 2;
        else if (GSM_BASIC.includes(ch)) units += 1;
        else unicode = true;
    }
    if (unicode) units = text.length; // UTF-16: emojis ocupam duas posições, como no envio
    const [single, multi] = unicode ? [70, 67] : [160, 153];
    const segments = units === 0 ? 0 : units <= single ? 1 : Math.ceil(units / multi);
    return { chars: units, segments, unicode, per_segment: segments > 1 ? multi : single };
}
