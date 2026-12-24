import { maskPhoneInput, normalizePhone } from '@/lib/phone';
import { emailError } from '@/lib/validation';

/** Campo único do login: e-mail ou número de telefone (docs/modulos/login-telefone.md). */
export type LoginKind = 'email' | 'phone';

/** Telefone é o que só tem números e a pontuação deles; qualquer outra coisa (letra, "@", "_") é e-mail. */
export function loginKind(value: string): LoginKind {
    return /\d/.test(value) && /^[\d\s()+.-]+$/.test(value) ? 'phone' : 'email';
}

export function loginError(value: string, phones: boolean): string | null {
    if (phones && loginKind(value) === 'phone') return normalizePhone(value) ? null : 'Informe um número de telefone válido, com DDD.';
    return emailError(value.trim()) ? (phones ? 'Informe um e-mail ou um número de telefone com DDD.' : 'Informe um e-mail válido.') : null;
}

const digits = (value: string) => value.replace(/\D/g, '');
/** O texto está como a máscara o deixou. */
const masked = (value: string) => value.startsWith('(') && maskPhoneInput(value) === value;

/**
 * Máscara de telefone enquanto só há números, sem atrapalhar o e-mail que começa com eles: na primeira letra (ou no ponto e
 * no hífen que a pessoa digita), a máscara sai e o texto fica como foi digitado ("(20) 24" + "-" vira "2024-").
 */
export function maskLoginId(next: string, previous: string): string {
    if (loginKind(next) === 'email') {
        if (!masked(previous) || !next.includes('(')) return next;
        const plain = next.replace(/[()\s]/g, '');
        return previous.includes('-') ? plain.replace(/(\d)-(\d)/, '$1$2') : plain;
    }
    if (next.trim().startsWith('+')) return maskPhoneInput(next);
    if (next.length > previous.length && /[.-]$/.test(next)) return (masked(previous) ? digits(next) : next.slice(0, -1)) + next.slice(-1);
    if (/[.-]/.test(previous) && !masked(previous)) return next;
    // Mais de 11 números ficam como foram digitados, também com o 55 na frente (que vale como telefone): ainda pode ser o começo
    // de um e-mail, e a máscara tiraria o 55 dele.
    const d = digits(next);
    return d.length > 11 ? d : maskPhoneInput(next);
}
