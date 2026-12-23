/**
 * CPF ou CNPJ digitado pelo signatário antes de assinar (mesmo critério de app/Support/TaxId.php). A máscara põe a
 * pontuação sozinha enquanto a pessoa digita: até 11 números é CPF (000.000.000-00); a partir do 12º, CNPJ
 * (00.000.000/0000-00). O CNPJ alfanumérico (IN RFB 2.229/2024, emitido desde julho de 2026) tem letras nas 12
 * primeiras posições e 2 dígitos verificadores numéricos; o cálculo usa o código ASCII de cada caractere menos 48 e vale
 * também para o CNPJ só com números.
 */

export type TaxIdKind = 'cpf' | 'cnpj';

/** Só o que conta: números e, no CNPJ, letras maiúsculas. Sem letras, no máximo 14 números. */
export function taxIdChars(value: string | null | undefined, letters = false): string {
    const v = String(value ?? '').toUpperCase();
    if (!letters) return v.replace(/\D/g, '').slice(0, 14);
    // CNPJ com letras: 12 posições com letras ou números e, depois, só os 2 dígitos verificadores.
    let out = '';
    for (const ch of v.replace(/[^0-9A-Z]/g, '')) {
        if (out.length < 12 || /\d/.test(ch)) out += ch;
        if (out.length === 14) break;
    }
    return out;
}

/**
 * CNPJ com letras num texto colado ("CNPJ 12.ABC.345/01DE-35"), para a tela aceitar as letras sem a pessoa trocar o teclado.
 * Null sem ele, ou quando os números sozinhos já são um CPF ("CPF52998224725").
 */
export function cnpjWithLetters(text: string): string | null {
    const found = text.toUpperCase().match(/\b[0-9A-Z]{2}\.?[0-9A-Z]{3}\.?[0-9A-Z]{3}\/?[0-9A-Z]{4}-?\d{2}\b/)?.[0];
    return found && /[A-Z]/.test(found) && !taxIdValid(found.replace(/\D/g, '')) ? found : null;
}

/** Tipo pelo tamanho (e pelas letras): CPF com 11 números, CNPJ com 14 caracteres. */
export function taxIdKind(value: string | null | undefined): TaxIdKind | null {
    const v = String(value ?? '').toUpperCase().replace(/[^0-9A-Z]/g, '');
    if (/^\d{11}$/.test(v)) return 'cpf';
    if (/^[0-9A-Z]{12}\d{2}$/.test(v)) return 'cnpj';
    return null;
}

/** Pontuação enquanto digita: CPF até 11 números; CNPJ a partir do 12º caractere (ou quando há letra). */
export function maskTaxId(value: string | null | undefined, letters = false): string {
    const v = taxIdChars(value, letters);
    if (v.length <= 11 && !/[A-Z]/.test(v)) {
        return v
            .replace(/^(\d{3})(\d)/, '$1.$2')
            .replace(/^(\d{3})\.(\d{3})(\d)/, '$1.$2.$3')
            .replace(/\.(\d{3})(\d{1,2})$/, '.$1-$2');
    }
    const parts = [v.slice(0, 2), v.slice(2, 5), v.slice(5, 8), v.slice(8, 12), v.slice(12, 14)];
    let out = parts[0];
    if (parts[1]) out += `.${parts[1]}`;
    if (parts[2]) out += `.${parts[2]}`;
    if (parts[3]) out += `/${parts[3]}`;
    if (parts[4]) out += `-${parts[4]}`;
    return out;
}

function validCpf(d: string): boolean {
    if (/^(\d)\1{10}$/.test(d)) return false;
    for (let t = 9; t < 11; t++) {
        let sum = 0;
        for (let i = 0; i < t; i++) sum += Number(d[i]) * (t + 1 - i);
        if (Number(d[t]) !== ((10 * sum) % 11) % 10) return false;
    }
    return true;
}

function validCnpj(v: string): boolean {
    if (/^(\d)\1{13}$/.test(v)) return false;
    for (const t of [12, 13]) {
        let sum = 0;
        let weight = t - 7;
        for (let i = 0; i < t; i++) {
            sum += (v.charCodeAt(i) - 48) * weight--;
            if (weight < 2) weight = 9;
        }
        const check = sum % 11 < 2 ? 0 : 11 - (sum % 11);
        if (Number(v[t]) !== check) return false;
    }
    return true;
}

export function taxIdValid(value: string | null | undefined): boolean {
    const v = String(value ?? '').toUpperCase().replace(/[^0-9A-Z]/g, '');
    const kind = taxIdKind(v);
    return kind === 'cpf' ? validCpf(v) : kind === 'cnpj' ? validCnpj(v) : false;
}

/** Mensagem para o número completo e errado (null quando está certo ou ainda incompleto). */
export function taxIdError(value: string | null | undefined): string | null {
    const kind = taxIdKind(value);
    if (!kind || taxIdValid(value)) return null;
    return kind === 'cpf' ? 'CPF inválido. Confira os números.' : 'CNPJ inválido. Confira os números.';
}
