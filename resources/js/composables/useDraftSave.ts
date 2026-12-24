import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { http, HttpError } from '@/lib/http';
import { toast, toasts } from '@/lib/toast';

/** O que a tela tinha ao sair sem conseguir guardar tudo: fica só nesta aba, até o servidor guardar. */
interface Left {
    envelope: string;
    user: number;
    tab: string;
    seq: number;
    base: string;
    form: unknown;
}
const KEY = 'ods-draft';
/** Telas já abertas nesta página: a que volta do histórico do navegador traz os dados de antes. */
const opened = new Set<string>();
/** O último pedido de quem saiu da tela: quem volta espera por ele. */
let last: Promise<unknown> = Promise.resolve();

function read(): Left | null {
    try {
        return JSON.parse(sessionStorage.getItem(KEY) ?? 'null') as Left | null;
    } catch {
        return null;
    }
}
function write(left: Left | null): void {
    try {
        if (left) sessionStorage.setItem(KEY, JSON.stringify(left));
        else sessionStorage.removeItem(KEY);
    } catch {
        // Sem armazenamento na aba (navegação restrita), vale o que o servidor guardou.
    }
}
/** Sessão vencida: o aviso com o caminho para entrar, o mesmo do envio e do rascunho guardado sozinho. */
const EXPIRED = 'Sua sessão expirou. Entre de novo e tente outra vez: o que você digitou continua aqui.';
export function sessionExpired(): void {
    if (toasts.some((t) => t.message === EXPIRED)) return;
    toast(EXPIRED, 'error', { label: 'Entrar', run: () => window.open(route('login'), '_blank', 'noopener') }, 30_000);
}
const fromHistory = () => !opened.size && (performance.getEntriesByType('navigation')[0] as PerformanceNavigationTiming | undefined)?.type === 'back_forward';

/**
 * Preparar guarda o rascunho sozinho: pouco depois de cada mudança e ao sair da tela (voltar, fechar a aba, recarregar), com
 * o que estiver pela metade. Uma aba nunca apaga o que outra guardou (App\Services\DraftVersion). `draft` nulo (modelo e
 * correção de um envelope enviado): nada é gravado sem a pessoa mandar.
 */
export function useDraftSave<F>(o: {
    draft: () => { version: string; opened: string } | null;
    envelope: string;
    user: number;
    /** O que vai ao servidor; saindo da tela, tudo. */
    body: (leaving: boolean) => Record<string, unknown>;
    /** A pessoa está no meio de um nome, ou há um arquivo a caminho: guarda daqui a pouco. */
    busy: () => boolean;
    /** Os ids que os destinatários ganharam: `adopt` lembra quem foi no pedido e recebe os ids na mesma ordem. */
    adopt: () => (ids: number[]) => void;
    form: () => F;
    restore: (form: F) => void;
}) {
    const first = o.draft();
    const old = !!first && (opened.has(first.opened) || fromHistory());
    if (first) opened.add(first.opened);
    let tab = Math.random().toString(36).slice(2) + Date.now().toString(36);
    let seq = 0;
    let base = first?.version ?? '';
    /** Parado: a tela vai mandar tudo (Enviar, Guardar e fechar, Excluir) ou não pode mais guardar. */
    let held = !first || old;
    let gone = false;
    let running: Promise<unknown> | null = null;
    let timer: ReturnType<typeof setTimeout> | undefined;
    const state = ref<'' | 'saved' | 'failed'>('');
    /** Outra aba mudou, enviou ou excluiu o rascunho: a frase para a pessoa. */
    const conflict = ref<string | null>(null);

    // Os ids vêm do servidor, sem a pessoa mudar nada.
    const print = (body: Record<string, unknown>) => JSON.stringify(body, (key, value) => (key === 'id' ? undefined : value));
    const current = computed(() => (first ? print(o.body(false)) : ''));
    const stored = ref(current.value);
    const dirty = computed(() => current.value !== stored.value);
    if (first && !old) {
        const left = read();
        write(null);
        if (left && left.envelope === o.envelope && left.user === o.user) {
            ({ tab, seq, base } = left);
            o.restore(left.form as F);
            // O pedido da saída pode ter chegado antes ou depois de o servidor montar esta tela: guarda de novo.
            stored.value = '';
        }
    }

    function schedule(ms = 800) {
        clearTimeout(timer);
        if (held || gone || !dirty.value) return;
        timer = setTimeout(() => (o.busy() || running ? schedule(400) : void save()), ms);
    }
    /** O navegador só deixa seguir depois de fechar a página um pedido de até 64 KB (`keepalive`). */
    function save(leaving = false, keepalive = leaving): Promise<unknown> {
        clearTimeout(timer);
        const body = o.body(leaving);
        const sent = current.value;
        const adopt = o.adopt();
        const request = http<{ version: string; ids: number[] | null }>(route('envelopes.autosave', o.envelope), 'PUT', { ...body, tab, seq: ++seq, base }, { keepalive: keepalive && sent.length < 40_000 })
            .then((saved) => {
                base = saved.version;
                stored.value = sent;
                if (saved.ids) adopt(saved.ids);
                state.value = 'saved';
                if (read()?.tab === tab) write(null);
            }, failed)
            .finally(() => {
                if (running !== request) return;
                running = null;
                if (state.value !== 'failed') schedule();
            });
        return (running = request);
    }
    function failed(e: unknown) {
        const { status, message } = e instanceof HttpError ? e : { status: 0, message: '' };
        if (gone) return;
        const before = state.value;
        state.value = 'failed';
        if ([403, 404, 409].includes(status)) {
            held = true;
            conflict.value = status === 404 ? 'Este rascunho não está mais aqui' : message;
            write(null);
        } else if (status === 401 || status === 419) {
            if (before !== 'failed') sessionExpired();
        } else schedule(10_000);
    }
    /** O que falta guardar fica na aba, para a tela que abrir de novo, e o servidor recebe o pedido antes de a tela sair. */
    function leave() {
        if (held || (print(o.body(true)) === stored.value && !running)) return;
        write({ envelope: o.envelope, user: o.user, tab, seq: seq + 1, base, form: o.form() });
        last = save(true);
    }
    /** A tela de novo, como está no servidor. */
    const fresh = () => router.visit(window.location.href, { replace: true, preserveState: false, preserveScroll: true });

    // Saiu do nome, voltou a internet, voltou de entrar em outra aba: guarda logo.
    const soon = () => schedule(50);
    const visibility = () => {
        if (document.visibilityState === 'visible') soon();
        else if (!held && dirty.value && !running) void save(false, true);
    };
    onMounted(async () => {
        if (old) {
            await last;
            if (!gone) fresh();
        }
        if (!first || old) return;
        schedule();
        window.addEventListener('pagehide', leave);
        window.addEventListener('online', soon);
        document.addEventListener('visibilitychange', visibility);
    });
    onBeforeUnmount(() => {
        leave();
        gone = true;
        clearTimeout(timer);
        window.removeEventListener('pagehide', leave);
        window.removeEventListener('online', soon);
        document.removeEventListener('visibilitychange', visibility);
    });
    watch(current, () => schedule());
    // O envio que não deu certo guardou o rascunho e devolveu a tela com a versão nova.
    watch(
        () => o.draft()?.version,
        (version) => version && (base = version),
    );

    return {
        /** A tela voltou do histórico com os dados de antes: a de agora já vem do servidor, no lugar desta. */
        old,
        /** O texto discreto do cabeçalho. */
        label: computed(() => (state.value === 'failed' ? 'Não salvo' : state.value === 'saved' && !dirty.value ? 'Salvo' : '')),
        conflict,
        fresh,
        /** Espera o pedido a caminho e para: a tela vai mandar tudo. O que identifica a aba vai junto. */
        async hold(): Promise<Record<string, unknown>> {
            if (!first) return {};
            held = true;
            clearTimeout(timer);
            await running;
            return conflict.value ? {} : { tab, seq: ++seq, base };
        },
        release() {
            if (!first || conflict.value) return;
            held = false;
            schedule();
        },
        /** O servidor mudou o rascunho a pedido desta aba (o assunto que veio do primeiro documento). */
        moved: ([from, to]: [string, string]) => void (from === base && (base = to)),
    };
}
