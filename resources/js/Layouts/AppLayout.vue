<script setup lang="ts">
import { computed, ref, watch, type Component } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    BarChart3,
    FolderPlus,
    House,
    LayoutTemplate,
    Lock,
    Mail,
    MessageCircle,
    Settings,
    ShieldCheck,
    UserRound,
} from '@/icons';
import HelpFab from '@/Components/Support/HelpFab.vue';
import HelpPanel from '@/Components/Support/HelpPanel.vue';
import { support, toggleSupport } from '@/lib/support';
import FolderNameDialog from '@/Components/FolderNameDialog.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCount from '@/Components/ui/UiCount.vue';
import UiNavGroup from '@/Components/ui/UiNavGroup.vue';
import { toast } from '@/lib/toast';
import { useFeature } from '@/composables/useFeature';
import WorkspaceLayout from './WorkspaceLayout.vue';
import { formatTime } from '@/lib/format';
import type { Crumb } from '@/lib/pageTitle';

interface NavChild {
    key: string;
    label: string;
    href: string;
    active: boolean;
}
interface NavItem {
    key: string;
    label: string;
    icon: Component;
    /** Link do item ou, nos grupos, da primeira página (menu recolhido). */
    href?: string;
    active: boolean;
    children?: NavChild[];
    hidden?: boolean;
    /** Contador ao lado do nome (Envelopes: aguardando você). */
    count?: number;
    /** Fora do plano da conta: o nome do plano mais barato que tem o recurso (o item aparece com cadeado). */
    locked?: string | null;
}

const page = usePage();
const user = computed(() => page.props.auth.user);
const imp = computed(() => page.props.auth.impersonating);
const { has, locked } = useFeature();
const pathname = computed(() => page.url.split('?')[0]);
const query = computed(() => new URLSearchParams(page.url.split('?')[1] ?? ''));
const isRoute = (r: string) => pathname.value === new URL(route(r)).pathname;

// Contadores do menu (aguardando você e rascunhos), em todas as páginas.
const counts = computed(() => page.props.envelopeCounts);
const folders = computed(() => page.props.nav?.folders ?? []);
const admin = computed(() => user.value?.role === 'admin');

const items = computed<NavItem[]>(() => {
    const onEnvelopes = isRoute('envelopes.index');
    const folder = query.value.get('folder') ?? 'all';
    // As situações (aguardando você, rascunhos, em curso...) ficam em abas no topo da lista; no menu, só as pastas.
    const folderItems: NavChild[] = has('folders')
        ? [
              { key: 'all', label: 'Todos os envelopes', href: route('envelopes.index'), active: onEnvelopes && !folder.startsWith('f') },
          ]
        : [];
    const settings = (r: string, label: string): NavChild => ({ key: r, label, href: route(r), active: isRoute(r) });
    const lock = (key: string) => (has(key) ? null : locked(key));

    return (
        [
            { key: 'home', label: 'Início', icon: House, href: route('home'), active: pathname.value === '/' },
            {
                key: 'envelopes',
                label: 'Envelopes',
                icon: Mail,
                href: route('envelopes.index'),
                active: pathname.value.startsWith('/envelopes') && !pathname.value.endsWith('/envio-em-massa'),
                count: counts.value?.action || undefined,
                children: folderItems.length ? folderItems : undefined,
            },
            {
                key: 'templates',
                label: 'Modelos',
                icon: LayoutTemplate,
                href: route('templates.index'),
                active: pathname.value.startsWith('/modelos') || pathname.value.startsWith('/envios-em-massa') || pathname.value.endsWith('/envio-em-massa'),
                hidden: !has('templates') && !lock('templates'),
                locked: lock('templates'),
            },
            { key: 'contacts', label: 'Contatos', icon: UserRound, href: route('contacts.index'), active: pathname.value.startsWith('/contatos'), hidden: !has('contacts') || !user.value?.account },
            { key: 'reports', label: 'Relatórios', icon: BarChart3, href: route('reports.index'), active: pathname.value.startsWith('/relatorios'), hidden: !has('reports') && !lock('reports'), locked: lock('reports') },
            {
                key: 'settings',
                label: 'Configurações',
                icon: Settings,
                href: route('settings.profile'),
                active: pathname.value.startsWith('/configuracoes'),
                // Primeiro as páginas de cada um; depois as da conta inteira, só para os administradores (sem títulos de bloco).
                children: [
                    settings('settings.profile', 'Perfil e assinatura'),
                    settings('settings.notifications', 'Notificações'),
                    ...(admin.value ? [settings('settings.account', 'Dados da empresa'), settings('settings.users', 'Usuários'), settings('settings.plan', 'Plano e cobrança'), settings('settings.api', 'API')] : []),
                ],
            },
        ] as NavItem[]
    ).filter((i) => !i.hidden);
});

/** Recurso fora do plano: o administrador vai a Plano e cobrança; os outros, um aviso de quem pode contratar. */
function openLocked(i: NavItem) {
    if (admin.value) router.visit(route('settings.plan'));
    else toast(`${i.label} fazem parte do plano ${i.locked}. Fale com o administrador da conta.`, 'info');
}

// Apenas um item expansível aberto por vez; começa no grupo da página atual.
const expanded = ref<string | null>(items.value.find((i) => i.children && i.active)?.key ?? null);
const folderActive = computed(() => pathname.value === '/envelopes' && /^f\d+$/.test(query.value.get('folder') ?? ''));
const foldersOpen = ref(folderActive.value);
watch(() => page.url, () => {
    const group = items.value.find((i) => i.children && i.active);
    if (group) expanded.value = group.key;
    if (folderActive.value) foldersOpen.value = true;
});

// Ajuda (botão flutuante com o chat do atendimento e a central de ajuda): null para Superadmin e no "acessar como".
const help = computed(() => page.props.support);
// Aviso de aceite (uma vez): "Quero receber" liga WhatsApp e e-mail; "Agora não" não pergunta de novo.
const prompting = ref(false);
function answerPrompt(accept: boolean) {
    router.post(route('settings.communications.prompt'), { accept }, { preserveScroll: true, onStart: () => (prompting.value = true), onFinish: () => (prompting.value = false) });
}

const folderModal = ref(false);

// Caminho da barra de endereço (Windows 11): Início › a seção do menu › a página ou a pasta aberta.
const trail = computed<Crumb[]>(() => {
    const list: Crumb[] = [{ label: 'Início', href: route('home'), icon: House }];
    const section = items.value.find((i) => i.active && i.key !== 'home');
    if (!section) return list;
    list.push({ label: section.label, href: section.href, icon: section.icon });
    const child = section.children?.find((c) => c.active && c.label !== section.label);
    if (child) list.push({ label: child.label, href: child.href });
    else if (folderActive.value) {
        const f = folders.value.find((x) => `f${x.id}` === query.value.get('folder'));
        if (f) list.push({ label: f.name });
    }
    return list;
});
</script>

<template>
    <WorkspaceLayout :home="route('home')" :trail="trail">
        <template #notice>
            <div v-if="imp" class="flex flex-wrap items-center justify-center gap-x-4 gap-y-1 bg-warning-100 px-4 py-2 text-center text-sm">
                <span>Você está acessando como <b>{{ user?.name }}</b> ({{ user?.email }})<template v-if="imp.since"> desde {{ formatTime(imp.since) }}; termina sozinho às {{ formatTime(imp.until ?? imp.since) }}</template>.</span>
                <UiButton variant="link" @click="router.post(route('impersonate.stop'))">Voltar ao Superadmin</UiButton>
            </div>
        </template>
        <template #navigation="{ mini }">
            <nav class="ods-rail-nav" aria-label="Principal">
                <template v-for="i in items" :key="i.key">
                    <!-- Fora do plano: o item aparece com cadeado e leva a Plano e cobrança (administrador) ou explica. -->
                    <button
                        v-if="i.locked"
                        type="button"
                        class="ods-nav-item"
                        :aria-label="`${i.label} (no plano ${i.locked})`"
                        v-tooltip.right="`No plano ${i.locked}`"
                        @click="openLocked(i)"
                    >
                        <component :is="i.icon" :size="20" class="shrink-0" />
                        <template v-if="!mini"><span class="flex-1">{{ i.label }}</span><Lock :size="16" class="shrink-0 text-ink-500" aria-hidden="true" /></template>
                    </button>
                    <!-- Recolhido: só o ícone (com a dica à direita); o grupo leva à primeira página dele. -->
                    <Link
                        v-else-if="mini"
                        :href="i.href!"
                        class="ods-nav-item"
                        :aria-label="i.count ? `${i.label} (${i.count} aguardando você)` : i.label"
                        :aria-current="i.active ? 'page' : undefined"
                        v-tooltip.right="i.label"
                        ><component :is="i.icon" :size="20" class="shrink-0" /><span v-if="i.count" class="absolute top-1.5 right-1.5 h-2 w-2 rounded-full bg-accent-600" aria-hidden="true"
                    /></Link>
                    <Link
                        v-else-if="!i.children"
                        :href="i.href!"
                        class="ods-nav-item"
                        :aria-current="i.active ? 'page' : undefined"
                        ><component :is="i.icon" :size="20" class="shrink-0" :class="{ 'text-accent-600': i.active }" /><span class="flex-1">{{ i.label }}</span
                        ><UiCount v-if="i.count" v-tooltip.right="'Aguardando você'" :value="i.count" label="aguardando você" /></Link
                    >
                    <UiNavGroup v-else :label="i.label" :active="i.active" :open="expanded === i.key" @update:open="expanded = $event ? i.key : null">
                        <template #icon><component :is="i.icon" :size="20" class="shrink-0" /></template>
                        <template v-if="i.count" #badge><UiCount v-tooltip.right="'Aguardando você'" :value="i.count" label="aguardando você" /></template>
                        <Link v-for="c in i.children" :key="c.key" :href="c.href" class="ods-nav-item ods-subnav-item" :aria-current="c.active ? 'page' : undefined">
                            <span class="min-w-0 flex-1 truncate">{{ c.label }}</span>
                        </Link>
                        <UiNavGroup v-if="i.key === 'envelopes' && has('folders')" v-model:open="foldersOpen" label="Pastas" nested :active="folderActive">
                            <Link v-for="f in folders" :key="f.id" :href="route('envelopes.index', { folder: `f${f.id}` })" class="ods-nav-item ods-subnav-item"
                                :aria-current="folderActive && query.get('folder') === `f${f.id}` ? 'page' : undefined"><span class="truncate">{{ f.name }}</span></Link>
                            <button type="button" class="ods-nav-item ods-subnav-item w-full text-left" @click="folderModal = true"><FolderPlus :size="18" />Nova pasta</button>
                        </UiNavGroup>
                    </UiNavGroup>
                </template>
            </nav>
        </template>
        <template #rail-footer="{ mini }">
            <div v-if="user?.is_superadmin && !imp" class="ods-rail-footer shrink-0 border-t border-ink-100">
                <Link
                    :href="route(has('superadmin.system') ? 'superadmin.system.dashboard' : 'superadmin.dashboard')"
                    class="ods-nav-item"
                    :aria-label="mini ? 'Superadmin' : undefined"
                    v-tooltip.right="mini ? 'Superadmin' : null"
                    ><ShieldCheck :size="20" class="shrink-0" /><template v-if="!mini">Superadmin</template></Link
                >
            </div>
        </template>
        <template #banner>
            <!-- O aviso do kit (névoa e ultramar, canto reto), com as duas respostas embaixo do texto. -->
            <UiAlert v-if="user?.marketing_prompt" tone="accent" :icon="MessageCircle">
                <p>Quer receber dicas, novidades e ofertas do {{ page.props.app.name }} pelo WhatsApp e por e-mail? Você pode cancelar quando quiser.</p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <UiButton size="sm" variant="secondary" :loading="prompting" @click="answerPrompt(true)">Quero receber</UiButton>
                    <UiButton size="sm" variant="ghost" :disabled="prompting" @click="answerPrompt(false)">Agora não</UiButton>
                </div>
            </UiAlert>
        </template>
        <slot />
        <template #footer>
            <!-- A barra de status do Explorador, no pé da área de conteúdo. -->
            <footer class="ods-statusbar" :class="help ? 'pr-20! sm:pr-24!' : ''">
                <span>{{ page.props.app.name }} v{{ page.props.app.version }}</span>
                <span v-if="counts?.action">{{ counts.action }} aguardando você</span>
                <a href="/verificar">Verificar autenticidade</a>
            </footer>
        </template>
        <template #overlays>
            <FolderNameDialog v-model:open="folderModal" />
            <HelpPanel v-if="user && help" />
            <HelpFab v-if="user && help" :open="support.open" :unread="support.unread" controls="painel-ajuda" @toggle="toggleSupport()" />
        </template>
    </WorkspaceLayout>
</template>
