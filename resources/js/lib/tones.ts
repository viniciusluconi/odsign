/**
 * Situação → cor, num lugar só (as cores de feedback, `success/danger/warning/info-*`, mais o primary e o neutro, nos
 * papéis do Material 3). Use no lugar de mapas copiados nas telas:
 *  - `TONE_TEXT`: ícone de situação ou texto curto na cor da situação; neutro em on-surface-variant;
 *  - `TONE_DOT`: bolinha de situação (abas do Superadmin, linha do tempo), sempre com o texto ao lado ou em `sr-only`;
 *  - `TONE_SOFT`: fundo claro com o ícone na cor (círculo do `UiIconAvatar` com `tone`); accent no contêiner do primary.
 * Selos de situação são o `UiBadge` (que tem também `selo` e `rascunho`).
 */
export type Tone = 'neutral' | 'success' | 'danger' | 'warning' | 'info' | 'accent';

export const TONE_TEXT: Record<Tone, string> = {
    neutral: 'text-on-surface-variant',
    success: 'text-success-600',
    danger: 'text-danger-600',
    warning: 'text-warning-600',
    info: 'text-info-600',
    accent: 'text-accent-600',
};

export const TONE_DOT: Record<Tone, string> = {
    neutral: 'bg-outline',
    success: 'bg-success-600',
    danger: 'bg-danger-600',
    warning: 'bg-warning-600',
    info: 'bg-info-600',
    accent: 'bg-primary',
};

export const TONE_SOFT: Record<Tone, string> = {
    neutral: 'bg-surface-container-high text-on-surface-variant',
    success: 'bg-success-100 text-success-600',
    danger: 'bg-danger-100 text-danger-600',
    warning: 'bg-warning-100 text-warning-600',
    info: 'bg-info-100 text-info-600',
    accent: 'bg-primary-container text-on-primary-container',
};

/** Cor do avatar de uma pessoa ou entidade (`data-color` do `.ods-avatar`), sempre a mesma para o mesmo id. */
export const avatarColor = (id?: number) => String((id ?? 0) % 4);

/**
 * Cor do consumo valor/limite (`UiProgress` e o texto ao lado): até 69% no primary, de 70% em aviso e de 90% em perigo.
 * A mesma nos cartões de uso da conta (Superadmin › Clientes).
 */
export function usageTone(pct: number): 'accent' | 'warning' | 'danger' {
    if (pct >= 90) return 'danger';
    return pct >= 70 ? 'warning' : 'accent';
}

/**
 * Pílula da situação de uma cobrança ou assinatura, igual no app (Plano e cobrança) e no Superadmin (Cobranças e a aba
 * Cobranças da conta): paga e ativa em verde, vencida em vermelho, pendente em amarelo, teste e cortesia em azul, as
 * demais (cancelada, estornada...) neutras.
 */
export function billingTone(status: string | null | undefined): Exclude<Tone, 'accent'> {
    if (status === 'received' || status === 'active') return 'success';
    if (status === 'overdue') return 'danger';
    if (status === 'pending') return 'warning';
    return status === 'courtesy' || status === 'trial' ? 'info' : 'neutral';
}
