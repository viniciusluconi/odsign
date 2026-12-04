<script setup lang="ts">
import { computed, ref, watch, type Component } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    BarChart3,
    CreditCard,
    FilePlus2,
    FolderPlus,
    Wand,
    House,
    LayoutTemplate,
    Lock,
    Mail,
    Plug,
    MessageCircle,
    Settings,
    UserRound,
} from '@/icons';
import FolderNameDialog from '@/Components/FolderNameDialog.vue';
import HelpMessenger from '@/Components/HelpChat/HelpMessenger.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCount from '@/Components/ui/UiCount.vue';
import UiNavGroup from '@/Components/ui/UiNavGroup.vue';
import { useBusyAction } from '@/composables/useBusyAction';
import { useFeature } from '@/composables/useFeature';
import WorkspaceLayout from './WorkspaceLayout.vue';
import { formatTime } from '@/lib/format';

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
    /** Linha divisória acima do item. */
    divider?: boolean;
    /** Fora do plano da conta: o nome do plano mais barato que tem o recurso (o item aparece com cadeado). */
    locked?: string | null;
}

const page = usePage();
const user = computed(() => page.props.auth.user);
const imp = computed(() => page.props.auth.impersonating);
// Recurso fora do plano (openLocked): o administrador vai a Plano e cobrança; os outros, um aviso de quem pode contratar.
const { has, locked, openLocked } = useFeature();
// "Enviar documento" no topo do menu lateral (01/12/2026; texto sem ícone nem carregamento em 02/12/2026, o ícone só no menu recolhido): cria o envelope, como o botão do Início e de Envelopes. O clique duplo já é ignorado pelo useBusyAction.
const canSend = computed(() => has('envelopes.send') && user.value?.role !== 'viewer');
const { run } = useBusyAction();
const start = () => run('start', route('envelopes.store'));
const pathname = computed(() => page.url.split('?')[0]);
const query = computed(() => new URLSearchParams(page.url.split('?')[1] ?? ''));
const isRoute = (r: string) => pathname.value === new URL(route(r)).pathname;
const onApi = computed(() => pathname.value.startsWith(new URL(route('settings.api')).pathname));
const onPlan = computed(() => pathname.value.startsWith(new URL(route('settings.plan')).pathname));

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
                active: pathname.value.startsWith('/configuracoes') && !isRoute('settings.referral') && !onPlan.value && !onApi.value,
                // Ordem de 28/11/2026: Meu perfil, Assinatura, Segurança, Dados da empresa, Notificações e Usuários; as da conta inteira só para os administradores (sem títulos de bloco).
                children: [
                    settings('settings.profile', 'Meu perfil'),
                    settings('settings.signature', 'Assinatura'),
                    settings('settings.security', 'Segurança'),
                    ...(admin.value ? [settings('settings.account', 'Dados da empresa')] : []),
                    settings('settings.notifications', 'Notificações'),
                    ...(admin.value ? [settings('settings.users', 'Usuários')] : []),
                ],
            },
            // Plano e cobrança (03/12/2026): item próprio abaixo da divisória, só para os administradores.
            {
                key: 'plan',
                label: 'Plano e cobrança',
                icon: CreditCard,
                href: route('settings.plan'),
                active: onPlan.value,
                hidden: !admin.value,
                divider: true,
            },
            // API e automações (03/12/2026): item próprio abaixo da divisória, só para os administradores.
            { key: 'api', label: 'API e automações', icon: Plug, href: route('settings.api'), active: onApi.value, hidden: !admin.value },
            // Indique e ganhe (02/12/2026; item próprio abaixo de uma linha divisória em 03/12/2026): programa da plataforma, não do plano; só com a funcionalidade ligada.
            {
                key: 'referral',
                label: 'Indique e ganhe',
                icon: Wand,
                href: route('settings.referral'),
                active: isRoute('settings.referral'),
                hidden: !(admin.value && has('referral')),
            },
        ] as NavItem[]
    ).filter((i) => !i.hidden);
});


// Apenas um item expansível aberto por vez; começa no grupo da página atual.
const expanded = ref<string | null>(items.value.find((i) => i.children && i.active)?.key ?? null);
const folderActive = computed(() => pathname.value === '/envelopes' && /^f\d+$/.test(query.value.get('folder') ?? ''));
watch(() => page.url, () => {
    const group = items.value.find((i) => i.children && i.active);
    if (group) expanded.value = group.key;
});

// Aviso de aceite (uma vez): "Quero receber" liga WhatsApp e e-mail; "Agora não" não pergunta de novo.
const prompting = ref(false);
function answerPrompt(accept: boolean) {
    router.post(route('settings.communications.prompt'), { accept }, { preserveScroll: true, onStart: () => (prompting.value = true), onFinish: () => (prompting.value = false) });
}

const folderModal = ref(false);
</script>

<template>
    <WorkspaceLayout :home="route('home')">
        <template #notice>
            <div v-if="imp" class="flex flex-wrap items-center justify-center gap-x-4 gap-y-1 bg-warning-100 px-4 py-2 text-center text-sm">
                <span>Você está acessando como <b>{{ user?.name }}</b> ({{ user?.email }})<template v-if="imp.since"> desde {{ formatTime(imp.since) }}; termina sozinho às {{ formatTime(imp.until ?? imp.since) }}</template>.</span>
                <UiButton variant="link" @click="router.post(route('impersonate.stop'))">Voltar ao Superadmin</UiButton>
            </div>
        </template>
        <template #navigation="{ mini }">
            <nav class="ods-rail-nav" aria-label="Principal">
                <template v-for="i in items" :key="i.key">
                    <hr v-if="i.divider" class="mx-4 my-4 border-border" aria-hidden="true" />
                    <!-- Fora do plano: o item aparece com cadeado e leva a Plano e cobrança (administrador) ou explica. -->
                    <button
                        v-if="i.locked"
                        type="button"
                        class="ods-nav-item"
                        :aria-label="`${i.label} (no plano ${i.locked})`"
                        v-tooltip.right="`No plano ${i.locked}`"
                        @click="openLocked(i.key, i.label)"
                    >
                        <component :is="i.icon" :size="20" class="shrink-0" />
                        <template v-if="!mini"><span class="flex-1">{{ i.label }}</span><Lock :size="16" class="shrink-0 text-ink-500" aria-hidden="true" /></template>
                    </button>
                    <!-- Recolhido: só o ícone (com a dica à direita); o grupo leva à primeira página dele. -->
                    <Link
                        v-else-if="mini"
                        :href="i.href!"
                        class="ods-nav-item"
                        :class="{ 'ods-nav-promo': i.key === 'referral' }"
                        :aria-label="i.count ? `${i.label} (${i.count} aguardando você)` : i.label"
                        :aria-current="i.active ? 'page' : undefined"
                        v-tooltip.right="i.label"
                        ><component :is="i.icon" :size="20" class="shrink-0" /><span v-if="i.count" class="absolute top-1.5 right-1.5 h-2 w-2 rounded-full bg-accent-600" aria-hidden="true"
                    /></Link>
                    <Link
                        v-else-if="!i.children"
                        :href="i.href!"
                        class="ods-nav-item"
                        :class="{ 'ods-nav-promo': i.key === 'referral' }"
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
                        <!-- Pastas direto sob Envelopes (30/11/2026): Todos os envelopes, as pastas e Nova pasta, sem o grupo Pastas. -->
                        <template v-if="i.key === 'envelopes' && has('folders')">
                            <Link v-for="f in folders" :key="f.id" :href="route('envelopes.index', { folder: `f${f.id}` })" class="ods-nav-item ods-subnav-item"
                                :aria-current="folderActive && query.get('folder') === `f${f.id}` ? 'page' : undefined"><span class="min-w-0 flex-1 truncate">{{ f.name }}</span></Link>
                            <button type="button" class="ods-nav-item ods-subnav-item ods-subnav-action w-full text-left" @click="folderModal = true"><FolderPlus :size="18" class="shrink-0" />Nova pasta</button>
                        </template>
                    </UiNavGroup>
                </template>
            </nav>
        </template>
        <template #rail-top="{ mini }">
            <div v-if="canSend" class="ods-rail-send">
                <UiButton
                    variant="primary"
                    :block="!mini"
                    :icon="mini"
                    :aria-label="mini ? 'Enviar documento' : undefined"
                    v-tooltip.right="mini ? 'Enviar documento' : null"
                    @click="start"
                    ><FilePlus2 v-if="mini" :size="18" aria-hidden="true" /><template v-else>Enviar documento</template></UiButton
                >
            </div>
        </template>
        <template #banner>
            <!-- O aviso do kit (névoa e ultramar, canto reto), com as duas respostas embaixo do texto; mt-4 o descola do cabeçalho. -->
            <UiAlert v-if="user?.marketing_prompt" tone="accent" :icon="MessageCircle" class="mt-4">
                <p>Quer receber dicas, novidades e ofertas do {{ page.props.app.name }} pelo WhatsApp e por e-mail? Você pode cancelar quando quiser.</p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <UiButton size="sm" variant="secondary" :loading="prompting" @click="answerPrompt(true)">Quero receber</UiButton>
                    <UiButton size="sm" variant="ghost" :disabled="prompting" @click="answerPrompt(false)">Agora não</UiButton>
                </div>
            </UiAlert>
        </template>
        <slot />
        <template #footer>
            <footer
                class="flex min-h-12 flex-wrap items-center justify-between gap-x-4 gap-y-1 py-3 pr-4 text-xs text-ink-700 sm:pr-6"
            >
                <span>{{ page.props.app.name }} v{{ page.props.app.version }}</span>
                <a :href="route('verify.show')" class="hover:underline">Verificar autenticidade</a>
            </footer>
        </template>
        <template #overlays>
            <FolderNameDialog v-model:open="folderModal" />
            <HelpMessenger v-if="page.props.help_chat" />
        </template>
    </WorkspaceLayout>
</template>
