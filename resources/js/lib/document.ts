/** CPF (000.000.000-00) ou CNPJ (00.000.000/0000-00) enquanto digita; mesma regra de CheckoutController::validDocument. */
export function maskDocument(value: string | null | undefined): string {
    const d = String(value ?? '')
        .replace(/\D/g, '')
        .slice(0, 14);
    if (d.length <= 11) {
        return d
            .replace(/^(\d{3})(\d)/, '$1.$2')
            .replace(/^(\d{3})\.(\d{3})(\d)/, '$1.$2.$3')
            .replace(/\.(\d{3})(\d{1,2})$/, '.$1-$2');
    }
    return d
        .replace(/^(\d{2})(\d)/, '$1.$2')
        .replace(/^(\d{2})\.(\d{3})(\d)/, '$1.$2.$3')
        .replace(/\.(\d{3})(\d)/, '.$1/$2')
        .replace(/(\d{4})(\d{1,2})$/, '$1-$2');
}

export function documentValid(value: string): boolean {
    const d = value.replace(/\D/g, '');
    if (![11, 14].includes(d.length) || /^(\d)\1+$/.test(d)) return false;
    if (d.length === 11) {
        for (let t = 9; t < 11; t++) {
            let sum = 0;
            for (let i = 0; i < t; i++) sum += Number(d[i]) * (t + 1 - i);
            if (Number(d[t]) !== ((10 * sum) % 11) % 10) return false;
        }
        return true;
    }
    for (const t of [12, 13]) {
        let sum = 0;
        let w = t - 7;
        for (let i = 0; i < t; i++) {
            sum += Number(d[i]) * w--;
            if (w < 2) w = 9;
        }
        const digit = sum % 11 < 2 ? 0 : 11 - (sum % 11);
        if (Number(d[t]) !== digit) return false;
    }
    return true;
}

/** 00000-000 enquanto digita. */
export function maskCep(value: string): string {
    const d = value.replace(/\D/g, '').slice(0, 8);
    return d.length > 5 ? `${d.slice(0, 5)}-${d.slice(5)}` : d;
}
