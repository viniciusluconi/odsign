/**
 * Cartão de crédito na página de pagamento: bandeira pelo início do número, máscara enquanto digita e validações
 * (Luhn, validade). Só formatação local: o número nunca é guardado no navegador nem no servidor.
 */
export type CardBrand = 'elo' | 'hipercard' | 'amex' | 'diners' | 'mastercard' | 'visa' | null;

// Ordem importa: Elo e Hipercard têm BINs que começam como Visa/Mastercard.
const BRANDS: [Exclude<CardBrand, null>, RegExp][] = [
    ['elo', /^(4011(78|79)|43(1274|8935)|45(1416|7393|763[12])|50(4175|6699|67[0-7]\d|9000)|627780|63(6297|6368)|650(03[^4]|04\d|05[01]|4(0[5-9]|3\d|8[5-9]|9\d)|5([0-2]\d|3[0-8])|9([2-6]\d|7[0-8])|541|700|720|901)|651652|655000|655021)/],
    ['hipercard', /^(606282|3841)/],
    ['amex', /^3[47]/],
    ['diners', /^3(0[0-5]|[68])/],
    ['mastercard', /^(5[1-5]|2(2[2-9]|[3-6]\d|7[01]|720))/],
    ['visa', /^4/],
];

/** Bandeiras aceitas, na ordem em que aparecem (logotipos em public/img/card-brands/{bandeira}.svg). */
export const BRAND_LABELS: Record<Exclude<CardBrand, null>, string> = {
    visa: 'Visa',
    mastercard: 'Mastercard',
    elo: 'Elo',
    amex: 'American Express',
    hipercard: 'Hipercard',
    diners: 'Diners Club',
};

export function cardBrand(value: string): CardBrand {
    const d = value.replace(/\D/g, '');
    if (!d) return null;
    return BRANDS.find(([, re]) => re.test(d))?.[0] ?? null;
}

/** 4242 4242 4242 4242 (American Express: 3782 822463 10005). */
export function maskCardNumber(value: string): string {
    const d = value.replace(/\D/g, '').slice(0, 19);
    if (cardBrand(d) === 'amex') return [d.slice(0, 4), d.slice(4, 10), d.slice(10, 15)].filter(Boolean).join(' ');
    return d.replace(/(\d{4})(?=\d)/g, '$1 ');
}

export function luhn(value: string): boolean {
    const d = value.replace(/\D/g, '');
    if (d.length < 13 || d.length > 19) return false;
    let sum = 0;
    for (let i = 0; i < d.length; i++) {
        let n = Number(d[d.length - 1 - i]) * (i % 2 ? 2 : 1);
        if (n > 9) n -= 9;
        sum += n;
    }
    return sum % 10 === 0;
}

/** MM/AA enquanto digita ("1" → "1", "12" → "12/", "1228" → "12/28"). */
export function maskExpiry(value: string, previous = ''): string {
    let d = value.replace(/\D/g, '').slice(0, 4);
    if (d.length === 1 && Number(d) > 1) d = '0' + d;
    if (d.length <= 2) return d.length === 2 && value.length > previous.length ? d + '/' : d;
    return `${d.slice(0, 2)}/${d.slice(2)}`;
}

export function expiryValid(value: string, now = new Date()): boolean {
    const m = /^(\d{2})\/(\d{2})$/.exec(value);
    if (!m) return false;
    const month = Number(m[1]);
    const year = 2000 + Number(m[2]);
    if (month < 1 || month > 12) return false;
    const y = now.getFullYear();
    const mo = now.getMonth() + 1;
    return year > y || (year === y && month >= mo);
}

export const cvvLength = (brand: CardBrand) => (brand === 'amex' ? 4 : 3);

/** CEP do titular: 00000-000 enquanto digita. */
export function maskCep(value: string): string {
    const d = value.replace(/\D/g, '').slice(0, 8);
    return d.length > 5 ? `${d.slice(0, 5)}-${d.slice(5)}` : d;
}
