/**
 * Chat com a equipe (Chatwoot, App\Services\Support\SupportChat, docs/integracoes/chatwoot.md). O script só é baixado quando a
 * pessoa abre o chat. O widget informa à equipe o endereço da página em que ela está; como os de assinatura levam o token
 * da pessoa, ele é descarregado antes de qualquer página sem o chat.
 */
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { PANEL_EVENT } from '@/lib/panels';
import { toast } from '@/lib/toast';
import type { SupportChat } from '@/types';

interface ChatwootWidget {
    toggle(state?: 'open' | 'close'): void;
    setUser(id: string, user: { name: string; email: string; identifier_hash: string }): void;
    setColorScheme(scheme: 'light' | 'dark'): void;
}
declare global {
    interface Window {
        $chatwoot?: ChatwootWidget;
        chatwootSDK?: { run(options: { websiteToken: string; baseUrl: string }): void };
        chatwootSettings?: Record<string, unknown>;
    }
}

/** De quem é a conversa deste navegador: outra pessoa que entre aqui nunca vê a conversa anterior. */
const OWNER_KEY = 'odsign.chat';
let script: Promise<void> | null = null;
let ready = false;
let opening = false;
/** Com o chat aberto, o botão flutuante vira o X de fechar. */
export const chatOpen = ref(false);
if (typeof window !== 'undefined') {
    window.addEventListener('chatwoot:opened', () => {
        chatOpen.value = true;
        window.dispatchEvent(new CustomEvent(PANEL_EVENT, { detail: 'chat' }));
    });
    window.addEventListener('chatwoot:closed', () => { chatOpen.value = false; });
    // O chat e a folha das notificações ocupam o mesmo canto: abrir um fecha o outro.
    window.addEventListener(PANEL_EVENT, (e) => {
        if (chatOpen.value && (e as CustomEvent<string>).detail === 'notificacoes') closeSupportChat();
    });
}

const frame = () => document.getElementById('chatwoot_live_chat_widget') as HTMLIFrameElement | null;

function owner(): string | null {
    try {
        return localStorage.getItem(OWNER_KEY);
    } catch {
        return null;
    }
}

/** Esquece a conversa guardada quando ela não é desta pessoa (ou quando não dá para saber de quem é). */
function claim(userId: number, code: string) {
    if (owner() === String(userId)) return;
    for (const name of ['cw_conversation', `cw_user_${code}`]) document.cookie = `${name}=; path=/; max-age=0`;
    try {
        localStorage.setItem(OWNER_KEY, String(userId));
    } catch { /* Sem armazenamento, cada abertura começa uma conversa nova. */ }
}

function load(url: string): Promise<void> {
    script ??= new Promise<void>((resolve, reject) => {
        const el = document.createElement('script');
        el.src = `${url}/packs/js/sdk.js`;
        el.async = true;
        el.onload = () => resolve();
        el.onerror = () => {
            el.remove();
            script = null;
            reject(new Error('chat'));
        };
        document.head.appendChild(el);
    });
    return script;
}

/** Espera o widget avisar que carregou (o evento vem de novo quando o quadro é recarregado). */
function whenReady(start: () => void): Promise<void> {
    return new Promise((resolve, reject) => {
        const done = () => {
            clearTimeout(timer);
            resolve();
        };
        const timer = setTimeout(() => {
            window.removeEventListener('chatwoot:ready', done);
            reject(new Error('chat'));
        }, 15000);
        window.addEventListener('chatwoot:ready', done, { once: true });
        start();
    });
}

function unload() {
    const el = frame();
    if (!ready || !el) return;
    window.$chatwoot?.toggle('close');
    el.src = 'about:blank';
    ready = false;
    chatOpen.value = false;
}

// Antes de trocar de página: sem o chat na próxima (assinatura, entrada, Superadmin), o widget sai primeiro.
router.on('beforeUpdate', (event) => {
    if (!event.detail.page.props.help?.chat) unload();
});

export function closeSupportChat() {
    window.$chatwoot?.toggle('close');
}

export async function openSupportChat(chat: SupportChat, userId: number, dark: boolean) {
    if (opening) return;
    opening = true;
    const scheme = dark ? 'dark' : 'light';
    try {
        if (owner() !== String(userId)) unload();
        claim(userId, chat.code);
        if (!ready) {
            await load(chat.url);
            await whenReady(() => {
                const el = frame();
                if (el) {
                    const conversation = document.cookie.match(/(?:^|; )cw_conversation=([^;]+)/)?.[1];
                    el.src = `${chat.url}/widget?website_token=${chat.code}${conversation ? `&cw_conversation=${conversation}` : ''}`;
                    return;
                }
                window.chatwootSettings = { hideMessageBubble: true, position: 'right', locale: 'pt_BR', unavailableMessage: 'Deixe a sua mensagem. Respondemos assim que possível.' };
                window.chatwootSDK?.run({ websiteToken: chat.code, baseUrl: chat.url });
            });
            ready = true;
        }
        if (chat.user) window.$chatwoot?.setUser(chat.user.id, { name: chat.user.name, email: chat.user.email, identifier_hash: chat.user.hash });
        window.$chatwoot?.setColorScheme(scheme);
        window.$chatwoot?.toggle('open');
    } catch {
        toast('Não foi possível abrir o chat. Tente de novo em instantes.', 'error');
    } finally {
        opening = false;
    }
}
