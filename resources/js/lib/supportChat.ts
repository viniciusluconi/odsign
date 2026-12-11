import type { SupportChat } from '@/types';

// Chat do atendimento (Libredesk, docs/integracoes/atendimento.md): o widget da caixa do ODSign, carregado uma vez por
// página e já com a pessoa identificada pelo JWT do servidor. O botão é o do próprio widget, no canto da tela.

interface LibredeskWidget {
    show: () => void;
    logout?: () => void;
}

declare global {
    interface Window {
        Libredesk?: LibredeskWidget | (new (...args: never[]) => LibredeskWidget);
        LibredeskSettings?: SupportChat;
    }
}

let loaded = false;

function widget(): LibredeskWidget | null {
    const w = window.Libredesk;
    return w && typeof w === 'object' ? w : null;
}

export function loadSupportChat(chat: SupportChat): void {
    if (loaded || typeof document === 'undefined') return;
    loaded = true;
    window.LibredeskSettings = { baseURL: chat.baseURL, inboxID: chat.inboxID, userJWT: chat.userJWT };
    const s = document.createElement('script');
    s.async = true;
    s.src = `${chat.baseURL}/widget.js`;
    document.head.appendChild(s);
}

export function openSupportChat(): void {
    widget()?.show();
}

/** Ao sair do app, a conversa não fica aberta para a próxima pessoa no mesmo navegador. */
export function logoutSupportChat(): void {
    try {
        widget()?.logout?.();
    } catch {
        // O widget pode não ter terminado de carregar: o JWT da próxima pessoa troca a sessão de qualquer forma.
    }
}
