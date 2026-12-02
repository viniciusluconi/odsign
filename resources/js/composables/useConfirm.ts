import { ref } from 'vue';

/** Pedido de confirmação de uma ação sem volta (ConfirmDialog). */
export interface ConfirmRequest {
    title: string;
    /** O que acontece: uma frase por parágrafo. */
    body: string | string[];
    /** Dados do alvo (conta, valor, vencimento...), em pares rótulo e valor. */
    details?: { label: string; value: string }[];
    /** Rótulo do botão principal (o verbo da ação). */
    confirm: string;
    danger?: boolean;
    /** Executa a ação; chama `done` ao terminar (no onFinish da visita do Inertia). */
    run: (done: () => void) => void;
}

/** Estado da janela de confirmação da página: `ask` abre, o ConfirmDialog fecha. */
export function useConfirm() {
    const request = ref<ConfirmRequest | null>(null);
    return { request, ask: (r: ConfirmRequest) => (request.value = r) };
}
