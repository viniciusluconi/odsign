/**
 * Celular no mesmo formato do backend (App\Support\Phone): só dígitos com o código do país.
 * Sem "+" na frente o número é brasileiro (DDD + 8 ou 9 dígitos).
 */

/** Máscara enquanto digita: (11) 99234-5678; com "+" na frente, só limpa (número de outro país). */
export function maskPhoneInput(value: string | null | undefined): string {
    const raw = String(value ?? '');
    if (raw.trim().startsWith('+')) return '+' + raw.replace(/[^\d ]/g, '').replace(/\s{2,}/g, ' ').trimStart().slice(0, 20);
    let d = raw.replace(/\D/g, '');
    // Colou com o 55 na frente (ex.: 5511987654321): mostra no formato nacional. No campo já com a máscara, "(55) 99123-4567" é
    // o DDD 55: o dígito a mais é só ignorado, em vez de virar outro número. Tecla a tecla, 5511987654321 também passa por essa
    // máscara, mas não como celular: "(55) 1198", ou "(55) 9198" nos DDDs de 91 a 99.
    if (d.length > 11 && d.startsWith('55') && !/^\(55\) 9\d[0-8]\d/.test(raw)) d = d.slice(2);
    d = d.slice(0, 11);
    if (d.length <= 2) return d.length ? `(${d}` : '';
    const ddd = d.slice(0, 2);
    const rest = d.slice(2);
    if (rest.length <= 4) return `(${ddd}) ${rest}`;
    const split = rest.length === 9 ? 5 : 4;
    return `(${ddd}) ${rest.slice(0, split)}${rest.length > split ? '-' + rest.slice(split) : ''}`;
}

/** +55 11 98765-4321 a partir dos dígitos salvos. */
export function formatPhone(digits: string | null | undefined): string {
    const d = String(digits ?? '').replace(/\D/g, '');
    if (!d) return '';
    if (d.startsWith('55') && (d.length === 12 || d.length === 13)) return `+55 ${d.slice(2, 4)} ${d.slice(4, -4)}-${d.slice(-4)}`;
    return `+${d}`;
}

/**
 * Número salvo (dígitos com DDI) como valor do UiPhoneInput: o brasileiro fica como está (o campo mostra a máscara) e o
 * de outro país ganha o "+", senão o backend o leria como brasileiro ao salvar de novo.
 */
export function phoneFieldValue(digits: string | null | undefined): string {
    const d = String(digits ?? '').replace(/\D/g, '');
    if (!d) return '';
    return d.startsWith('55') ? d : `+${d}`;
}

/** Valor salvo (dígitos com DDI) a partir do que foi digitado; null quando inválido. */
export function normalizePhone(value: string | null | undefined): string | null {
    const raw = String(value ?? '').trim();
    if (!raw) return null;
    let d = raw.replace(/\D/g, '');
    if (!raw.startsWith('+')) {
        d = d.replace(/^0+/, '');
        if (d.length === 10 || d.length === 11) d = '55' + d;
    }
    if (d.startsWith('55') && d.length >= 12) return /^55[1-9][1-9](\d{8}|9\d{8})$/.test(d) ? d : null;
    // Outro país só com "+" na frente; sem ele, o número tinha de ser brasileiro.
    return raw.startsWith('+') && /^[1-9]\d{7,14}$/.test(d) ? d : null;
}

export function phoneError(value: string | null | undefined): string | null {
    if (!String(value ?? '').trim()) return null;
    return normalizePhone(value) ? null : 'Informe um celular válido com DDD.';
}
