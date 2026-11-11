/** CNPJ formatado (00.000.000/0000-00); devolve o valor como veio quando não tem 14 dígitos. */
export function formatCnpj(value: string | null | undefined): string {
    const d = (value ?? '').replace(/\D/g, '');
    if (d.length !== 14) return value ?? '—';
    return `${d.slice(0, 2)}.${d.slice(2, 5)}.${d.slice(5, 8)}/${d.slice(8, 12)}-${d.slice(12)}`;
}
