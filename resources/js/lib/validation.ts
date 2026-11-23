/**
 * Regras compartilhadas com o backend (Password::defaults() = mínimo 6 caracteres, nenhuma outra regra).
 * Decisão de produto: política de senha simplificada.
 */
export const PASSWORD_MIN = 6;

export function passwordError(value: string): string | null {
    if (!value || value.length < PASSWORD_MIN) return `A senha precisa ter pelo menos ${PASSWORD_MIN} caracteres.`;
    return null;
}

export function confirmError(value: string, confirmation: string): string | null {
    return value === confirmation ? null : 'As senhas não conferem.';
}

/**
 * Dica do botão que confirma um código (UiCodeInput), desabilitado até os dígitos estarem completos: o texto do UiTooltip
 * em volta dele (entrar por SMS, recuperar a senha, confirmar o celular, cadastro, Google e os códigos da assinatura).
 */
export function codeHint(code: string, length = 6): string | null {
    return code.length === length ? null : `Digite os ${length} dígitos do código.`;
}

export function emailError(value: string): string | null {
    return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value) ? null : 'Informe um e-mail válido.';
}
