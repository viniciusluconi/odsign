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
import UiModal from '@/Components/ui/UiModal.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiNavGroup from '@/Components/ui/UiNavGroup.vue';
import { toast } from '@/lib/toast';
import { useFeature } from '@/composables/useFeature';
import WorkspaceLayout from './WorkspaceLayout.vue';
import { formatTime } from '@/lib/format';

interface NavChild {
    key: string;
    label: string;
    href: string;
    active: boolean;
    count?: number;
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
const folderName = ref('');
function createFolder() {
    router.post(route('folders.store'), { name: folderName.value }, { onSuccess: () => ((folderModal.value = false), (folderName.value = '')) });
}
</script>

<template>
    <WorkspaceLayout :home="route('home')">
        <template #notice>
            <div v-if="imp" class="flex flex-wrap items-center justify-center gap-x-4 gap-y-1 bg-warning-100 px-4 py-2 text-center text-sm">
                <span>Você está acessando como <b>{{ user?.name }}</b> ({{ user?.email }})<template v-if="imp.since"> desde {{ formatTime(imp.since) }}; termina sozinho às {{ formatTime(imp.until ?? imp.since) }}</template>.</span>
                <button type="button" class="font-semibold text-accent-600 underline" @click="router.post(route('impersonate.stop'))">Voltar ao Superadmin</button>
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
                        ><span v-if="i.count" class="rounded-full bg-accent-100 px-2 text-xs font-semibold text-accent-600" v-tooltip.right="'Aguardando você'"
                            >{{ i.count }}<span class="sr-only"> aguardando você</span></span
                        ></Link
                    >
                    <UiNavGroup v-else :label="i.label" :active="i.active" :open="expanded === i.key" @update:open="expanded = $event ? i.key : null">
                        <template #icon><component :is="i.icon" :size="20" class="shrink-0" /></template>
                        <template v-if="i.count" #badge><span class="rounded-full bg-accent-100 px-2 text-xs font-semibold text-accent-600" v-tooltip.right="'Aguardando você'">{{ i.count }}<span class="sr-only"> aguardando você</span></span></template>
                        <Link v-for="c in i.children" :key="c.key" :href="c.href" class="ods-nav-item ods-subnav-item" :aria-current="c.active ? 'page' : undefined">
                            <span class="min-w-0 flex-1 truncate">{{ c.label }}</span>
                            <span v-if="c.count" class="rounded-full bg-accent-100 px-2 text-xs font-semibold text-accent-600">{{ c.count }}</span>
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
            <div v-if="user?.marketing_prompt" class="flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-panel-edge bg-surface-tint rounded-md px-4 py-2 text-sm">
                <span class="flex min-w-0 flex-[1_1_320px] items-start gap-2">
                    <MessageCircle :size="20" class="shrink-0 text-accent-600" />
                    <span>Quer receber dicas, novidades e ofertas do {{ page.props.app.name }} pelo WhatsApp e por e-mail? Você pode cancelar quando quiser.</span>
                </span>
                <span class="flex shrink-0 gap-2">
                    <UiButton size="sm" variant="secondary" :loading="prompting" @click="answerPrompt(true)">Quero receber</UiButton>
                    <UiButton size="sm" variant="ghost" :disabled="prompting" @click="answerPrompt(false)">Agora não</UiButton>
                </span>
            </div>
        </template>
        <slot />
        <template #footer>
            <footer
                class="flex min-h-12 flex-wrap items-center justify-between gap-x-4 gap-y-1 py-3 text-xs text-ink-700"
                :class="help ? 'pr-20 sm:pr-24' : 'pr-4 sm:pr-6'"
            >
                <span>{{ page.props.app.name }} v{{ page.props.app.version }}</span>
                <a href="/verificar" class="hover:underline">Verificar autenticidade</a>
            </footer>
        </template>
        <template #overlays>
            <UiModal v-model:open="folderModal" title="Nova pasta" size="sm">
                <form id="nav-folder-form" @submit.prevent="createFolder"><UiInput v-model="folderName" label="Nome da pasta" required maxlength="80" autofocus /></form>
                <template #footer>
                    <UiButton variant="ghost" @click="folderModal = false">Cancelar</UiButton>
                    <UiButton variant="primary" type="submit" form="nav-folder-form" :disabled="!folderName">Criar</UiButton>
                </template>
            </UiModal>
            <HelpPanel v-if="user && help" />
            <HelpFab v-if="user && help" :open="support.open" :unread="support.unread" controls="painel-ajuda" @toggle="toggleSupport()" />
        </template>
    </WorkspaceLayout>
</template>
