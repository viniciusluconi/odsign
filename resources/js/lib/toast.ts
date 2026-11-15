import { reactive } from 'vue';

export interface Toast {
    id: number;
    kind: 'success' | 'error' | 'info';
    message: string;
    action?: { label: string; run: () => void };
}

let seq = 0;
export const toasts = reactive<Toast[]>([]);

export function toast(message: string, kind: Toast['kind'] = 'success', action?: Toast['action'], ms = 6000): void {
    // O mesmo aviso de novo (ex.: "salvo" a cada mudança nas páginas que salvam sozinhas) substitui o anterior.
    if (!action) {
        const same = toasts.findIndex((t) => t.message === message && t.kind === kind && !t.action);
        if (same >= 0) toasts.splice(same, 1);
    }
    const id = ++seq;
    toasts.push({ id, kind, message, action });
    setTimeout(() => dismiss(id), action ? Math.max(ms, 8000) : ms);
}

export function dismiss(id: number): void {
    const i = toasts.findIndex((t) => t.id === id);
    if (i >= 0) toasts.splice(i, 1);
}
