<script setup lang="ts">
import { computed, ref, watch, type Component } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    BarChart3,
    FolderPlus,
    Wand,
    House,
    LayoutTemplate,
    Lock,
    Mail,
    SendFilled,
    Settings,
    UserRound,
    WhatsApp,
} from '@/icons';
import FolderNameDialog from '@/Components/FolderNameDialog.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCount from '@/Components/ui/UiCount.vue';
import UiNavGroup from '@/Components/ui/UiNavGroup.vue';
import { useBusyAction } from '@/composables/useBusyAction';
import { useFeature } from '@/composables/useFeature';
import { useSidebar } from '@/composables/useSidebar';
import WorkspaceLayout from './WorkspaceLayout.vue';
import { formatTime } from '@/lib/format';
import { toast } from '@/lib/toast';

interface NavChild {
    key: string;
    label: string;
    href: string;
    active: boolean;
    /** Contador ao lado do nome (Aguardando você, Rascunhos). */
    count?: number;
}
interface NavItem {
    key: string;
    label: string;
    icon: Component;
    /** Link do item; os grupos (children) abrem o submenu. */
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
    /** Item que faz uma ação em vez de abrir uma página (Aceite via WhatsApp cria o envelope). */
    action?: () => void;
    /** Classe do ícone (o de marca, do WhatsApp, menor dentro da mesma caixa). */
    iconClass?: string;
}

const page = usePage();
const user = computed(() => page.props.auth.user);
const imp = computed(() => page.props.auth.impersonating);
// Recurso fora do plano (openLocked): o administrador vai a Plano e cobrança; os outros, um aviso de quem pode contratar.
const { has, locked, openLocked } = useFeature();
// "Enviar documento" no topo do menu lateral (01/12/2026; sem carregamento em 02/12/2026; o ícone Send preenchido antes do texto desde 12/12/2026, sozinho no menu recolhido): cria o envelope, como o botão do Início e de Envelopes. O clique duplo já é ignorado pelo useBusyAction.
const canSend = computed(() => has('envelopes.send') && user.value?.role !== 'viewer');
const { run } = useBusyAction();
const start = () => run('start', route('envelopes.store'));
// Aceite via WhatsApp (12/12/2026): item próprio do menu lateral, no lugar da janela de escolha. Cria o envelope no modo
// WhatsApp e abre Preparar só com o aceite e o documento pessoal (o Preencher com IA fica lá); os botões Enviar documento
// seguem no envio padrão. Desligado ou não ativado na plataforma, o item some; fora do plano, cadeado; mês esgotado, avisa.
const waMode = computed(() => page.props.sendModes?.modes.find((m) => m.key === 'whatsapp') ?? null);
const startWhatsApp = () => {
    const m = waMode.value;
    if (m && !m.available) return toast(`O aceite via WhatsApp ${m.reason ?? 'não está disponível agora.'}`, 'error');
    run('start-whatsapp', route('envelopes.store'), { mode: 'whatsapp' });
};
/** Preparar aberto num envelope do Aceite via WhatsApp: o item fica marcado no lugar de Envelopes. */
const onWhatsAppPrepare = computed(() => page.component === 'Envelopes/Prepare' && (page.props as { envelope?: { sign_mode?: string | null } }).envelope?.sign_mode === 'whatsapp');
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
    // As situações no submenu de Envelopes (12/12/2026, no lugar das abas no topo da lista), com os contadores; as pastas
    // vêm depois, abaixo de uma linha.
    const situation = (key: string, label: string, count?: number): NavChild => ({
        key,
        label,
        href: route('envelopes.index', key === 'all' ? {} : { folder: key }),
        active: onEnvelopes && folder === key,
        count: count || undefined,
    });
    const envelopeItems: NavChild[] = [
        situation('all', 'Todos'),
        situation('action', 'Aguardando você', counts.value?.action),
        situation('drafts', 'Rascunhos', counts.value?.drafts),
        situation('inprogress', 'Em curso'),
        situation('completed', 'Concluídos'),
        situation('expiring', 'Expiram em breve'),
    ];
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
                active: pathname.value.startsWith('/envelopes') && !pathname.value.endsWith('/envio-em-massa') && !onWhatsAppPrepare.value,
                count: counts.value?.action || undefined,
                children: envelopeItems,
            },
            {
                key: 'whatsapp_signing',
                label: 'Aceite via WhatsApp',
                icon: WhatsApp,
                iconClass: 'ods-nav-mark',
                action: startWhatsApp,
                active: onWhatsAppPrepare.value,
                hidden: !canSend.value || (!lock('whatsapp_signing') && (!waMode.value || waMode.value.code === 'off' || waMode.value.code === 'not_ready')),
                // Fora do plano (a funcionalidade): cadeado; sem mensagens de WhatsApp no plano ou mês esgotado: o clique explica.
                locked: lock('whatsapp_signing'),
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
                active: pathname.value.startsWith('/configuracoes') && !isRoute('settings.referral'),
                // Ordem de 28/11/2026: Meu perfil, Assinatura, Segurança, Dados da empresa, Notificações, Plano e cobrança (de volta a Configurações em 08/12/2026), Usuários e API e automações (idem, em 04/12/2026); as da conta inteira só para os administradores (sem títulos de bloco).
                children: [
                    settings('settings.profile', 'Meu perfil'),
                    settings('settings.signature', 'Assinatura'),
                    settings('settings.security', 'Segurança'),
                    ...(admin.value ? [settings('settings.account', 'Dados da empresa')] : []),
                    settings('settings.notifications', 'Notificações'),
                    ...(admin.value ? [{ key: 'settings.plan', label: 'Plano e cobrança', href: route('settings.plan'), active: onPlan.value }, settings('settings.users', 'Usuários'), { key: 'settings.api', label: 'API e automações', href: route('settings.api'), active: onApi.value }] : []),
                ],
            },
            // Indique e ganhe (02/12/2026; item próprio abaixo de uma linha divisória em 03/12/2026): programa da plataforma, não do plano; só com a funcionalidade ligada.
            {
                key: 'referral',
                label: 'Indique e ganhe',
                icon: Wand,
                href: route('settings.referral'),
                active: isRoute('settings.referral'),
                hidden: !(admin.value && has('referral')),
                divider: true,
            },
        ] as NavItem[]
    ).filter((i) => !i.hidden);
});

// Um submenu aberto por vez: no computador, ao passar o mouse, ao lado do menu; na gaveta do celular, o da página já vem aberto.
const { desktop } = useSidebar();
const initialGroup = () => (desktop.value ? null : (items.value.find((i) => i.children && i.active)?.key ?? null));
const expanded = ref<string | null>(initialGroup());
watch([() => page.url, desktop], () => (expanded.value = initialGroup()));
const folderActive = computed(() => pathname.value === '/envelopes' && /^f\d+$/.test(query.value.get('folder') ?? ''));
/** O nome com o contador, para o leitor de tela no menu recolhido (só o ícone e um ponto). */
const named = (i: NavItem) => (i.count ? `${i.label} (${i.count} aguardando você)` : i.label);

// Plano da conta no pé do menu (08/12/2026), como no console do Firebase: o nome, o limite do mês e Alterar.
const plan = computed(() => page.props.nav?.plan ?? null);
const planDetail = computed(() => {
    const n = plan.value?.envelopes;
    return n === null || n === undefined ? 'Envelopes sem limite' : `${n.toLocaleString('pt-BR')} ${n === 1 ? 'envelope' : 'envelopes'} por mês`;
});

const folderModal = ref(false);
</script>

<template>
    <WorkspaceLayout :home="route('home')">
        <template #notice>
            <div v-if="imp" class="ods-impersonation">
                <span>Você está acessando como <b>{{ user?.name }}</b> ({{ user?.email }})<template v-if="imp.since"> desde {{ formatTime(imp.since) }}; termina sozinho às {{ formatTime(imp.until ?? imp.since) }}</template>.</span>
                <UiButton variant="ghost" size="sm" @click="router.post(route('impersonate.stop'))">Voltar ao Superadmin</UiButton>
            </div>
        </template>
        <template #navigation="{ mini }">
            <nav class="ods-rail-nav" aria-label="Principal">
                <template v-for="i in items" :key="i.key">
                    <hr v-if="i.divider" class="ods-nav-divider" aria-hidden="true" />
                    <!-- Fora do plano: o item aparece com cadeado e leva a Plano e cobrança (administrador) ou explica. -->
                    <button
                        v-if="i.locked"
                        type="button"
                        class="ods-nav-item"
                        :aria-label="`${i.label} (no plano ${i.locked})`"
                        v-tooltip.right="`No plano ${i.locked}`"
                        @click="openLocked(i.key, i.label)"
                    >
                        <component :is="i.icon" :size="20" :class="i.iconClass" />
                        <template v-if="!mini"><span class="flex-1">{{ i.label }}</span><Lock :size="18" aria-hidden="true" /></template>
                    </button>
                    <button
                        v-else-if="i.action"
                        type="button"
                        class="ods-nav-item"
                        :aria-label="mini ? i.label : undefined"
                        :aria-current="i.active ? 'page' : undefined"
                        v-tooltip.right="mini ? i.label : null"
                        @click="i.action"
                    >
                        <component :is="i.icon" :size="20" :class="i.iconClass" />
                        <span v-if="!mini" class="flex-1">{{ i.label }}</span>
                    </button>
                    <!-- Recolhido: só o ícone, com a dica à direita. -->
                    <Link v-else-if="!i.children" :href="i.href!" class="ods-nav-item" :aria-label="mini ? named(i) : undefined" :aria-current="i.active ? 'page' : undefined" v-tooltip.right="mini ? i.label : null">
                        <component :is="i.icon" :size="20" />
                        <span v-if="mini && i.count" class="ods-nav-dot" aria-hidden="true" />
                        <template v-if="!mini"><span class="flex-1">{{ i.label }}</span><UiCount v-if="i.count" v-tooltip.right="'Aguardando você'" :value="i.count" label="aguardando você" /></template>
                    </Link>
                    <UiNavGroup v-else :label="i.label" :name="named(i)" :active="i.active" :open="expanded === i.key" @update:open="expanded = $event ? i.key : null">
                        <template #icon><component :is="i.icon" :size="20" /></template>
                        <template v-if="i.count" #badge><UiCount v-tooltip.right="expanded === i.key ? null : 'Aguardando você'" :value="i.count" label="aguardando você" /></template>
                        <Link v-for="c in i.children" :key="c.key" :href="c.href" class="ods-nav-item" :aria-current="c.active ? 'page' : undefined"
                            ><span class="flex-1 truncate">{{ c.label }}</span><UiCount v-if="c.count" :value="c.count" :label="c.key === 'drafts' ? 'rascunhos' : 'aguardando você'"
                        /></Link>
                        <!-- Pastas direto sob Envelopes (30/11/2026), abaixo das situações (12/12/2026), com Nova pasta, sem o grupo Pastas. -->
                        <template v-if="i.key === 'envelopes' && has('folders')">
                            <hr class="ods-nav-divider" aria-hidden="true" />
                            <Link v-for="f in folders" :key="f.id" :href="route('envelopes.index', { folder: `f${f.id}` })" class="ods-nav-item"
                                :aria-current="folderActive && query.get('folder') === `f${f.id}` ? 'page' : undefined"><span class="truncate">{{ f.name }}</span></Link>
                            <button type="button" class="ods-nav-item ods-subnav-action" @click="folderModal = true"><FolderPlus :size="20" />Nova pasta</button>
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
                    ><SendFilled :size="18" aria-hidden="true" /><template v-if="!mini">Enviar documento</template></UiButton
                >
            </div>
        </template>
        <template #rail-footer="{ mini }">
            <div v-if="plan && !mini" class="ods-rail-plan">
                <p class="min-w-0 flex-1">
                    <span class="ods-rail-plan-name" v-tooltip.truncated="plan.name"><span class="sr-only">Plano </span>{{ plan.name }}</span>
                    <span class="ods-rail-plan-detail" v-tooltip.truncated="planDetail">{{ planDetail }}</span>
                </p>
                <UiButton variant="ghost" size="sm" :href="route('settings.plan')">Alterar<span class="sr-only"> o plano</span></UiButton>
            </div>
        </template>
        <slot />
        <template #overlays>
            <FolderNameDialog v-model:open="folderModal" />
        </template>
    </WorkspaceLayout>
</template>
