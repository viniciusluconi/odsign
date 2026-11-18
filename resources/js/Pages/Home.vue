<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { CircleCheck, ChevronRight, CloudUpload, FilePlus2, Lock, PenLine, LayoutTemplate, Mail } from '@/icons';
import AppLayout from '@/Layouts/AppLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiStatus from '@/Components/ui/UiStatus.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import { formatDate, relativeTime } from '@/lib/format';
import { toast } from '@/lib/toast';
import { useFeature } from '@/composables/useFeature';
import type { EnvelopeRow } from '@/types';

const props = defineProps<{
    tasks: EnvelopeRow[];
    activity: EnvelopeRow[];
    overview: { waiting: number; expiring: number; drafts: number; completed: number };
    /** Primeiros passos (some ao concluir tudo ou ao dispensar). */
    onboarding?: { steps: { key: 'send' | 'signature' | 'team' | 'company' | 'about'; done: boolean }[]; dismissible: boolean } | null;
    /** Linha do plano para o administrador, só quando importa (dias grátis, teste, cancelado, atraso ou 80% usado). */
    plan?: { name: string; status: string; until: string | null; used: number; limit: number | null } | null;
}>();
const page = usePage();
const { has, locked } = useFeature();
const start = () => router.post(route('envelopes.store'));
const canSend = computed(() => has('envelopes.send') && page.props.auth.user?.role !== 'viewer');
const admin = computed(() => page.props.auth.user?.role === 'admin');
// Saudação curta com o primeiro nome (o nome inteiro quebrava em duas linhas no celular).
const firstName = computed(() => (page.props.auth.user?.name ?? '').trim().split(/\s+/)[0] ?? '');
// Os números abrem a lista com o mesmo filtro: o que você enviou ou recebeu (sender=me).
const overviewRows = computed(() => [
    { label: 'Aguardando outras pessoas', value: props.overview.waiting, href: route('envelopes.index', { folder: 'inprogress', sender: 'me' }) },
    { label: 'Expiram em breve', value: props.overview.expiring, href: route('envelopes.index', { folder: 'expiring', sender: 'me' }) },
    { label: 'Rascunhos', value: props.overview.drafts, href: route('envelopes.index', { folder: 'drafts' }) },
    { label: 'Concluídos (6 meses)', value: props.overview.completed, href: route('envelopes.index', { folder: 'completed', sender: 'me' }) },
]);

// ---------------------------------------------------------------- soltar o arquivo no Início já começa o envio
const ACCEPT = computed(() => ['.pdf', '.png', '.jpg', '.jpeg', ...(has('docx_conversion') ? ['.doc', '.docx', '.odt', '.rtf', '.txt'] : [])].join(','));
const dragging = ref(false);
const uploading = ref(false);
const fileInput = ref<HTMLInputElement | null>(null);
function upload(files: FileList | File[] | null | undefined) {
    const list = Array.from(files ?? []).slice(0, 10);
    if (!list.length || uploading.value) return;
    router.post(route('envelopes.store'), { files: list }, {
        forceFormData: true,
        onStart: () => (uploading.value = true),
        onFinish: () => (uploading.value = false),
        onError: (e) => toast((Object.values(e)[0] as string) ?? 'Não foi possível enviar o arquivo.', 'error'),
    });
}
function onDrop(ev: DragEvent) {
    dragging.value = false;
    if (canSend.value) upload(ev.dataTransfer?.files);
}
function onDragOver(ev: DragEvent) {
    if (!canSend.value || !ev.dataTransfer?.types.includes('Files')) return;
    ev.preventDefault();
    dragging.value = true;
}

// ---------------------------------------------------------------- primeiros passos
const STEPS = {
    send: { title: 'Envie seu primeiro documento', text: 'Pode ser para você mesmo, para ver como chega a quem assina.', action: 'Enviar para assinatura', href: null as string | null },
    signature: { title: 'Guarde a sua assinatura', text: 'Desenhe uma vez e use em todos os documentos que você assinar.', action: 'Abrir Perfil e assinatura', href: route('settings.profile') },
    team: { title: 'Chame a sua equipe', text: 'Os usuários são ilimitados: cada pessoa envia e acompanha os seus envelopes.', action: 'Convidar usuário', href: route('settings.users') },
    company: { title: 'Complete os dados da empresa', text: 'O CNPJ e o nome da empresa aparecem para quem assina.', action: 'Abrir dados da empresa', href: route('settings.account') },
    about: { title: 'Conte sobre você (opcional)', text: 'O seu ramo e como conheceu o ODSign: duas perguntas, para mostrarmos o que mais serve para você.', action: 'Responder', href: null },
} as const;

// "Conte sobre você": duas escolhas numa janela curta (opcional; o cadastro não pede nada disso).
const SEGMENTS = [
    { value: 'contabilidade', label: 'Contabilidade' },
    { value: 'advocacia', label: 'Advocacia' },
    { value: 'imobiliaria', label: 'Imobiliária ou corretagem' },
    { value: 'rh', label: 'RH ou departamento pessoal' },
    { value: 'outro', label: 'Outro' },
];
const HEARD = [
    { value: 'google', label: 'Google' },
    { value: 'instagram', label: 'Instagram' },
    { value: 'indicacao', label: 'Indicação de colega' },
    { value: 'parceiro', label: 'Contador ou parceiro' },
    { value: 'evento', label: 'Evento' },
    { value: 'outro', label: 'Outro' },
];
const aboutOpen = ref(false);
const about = useForm({ segment: '', segment_other: '', heard: '', heard_other: '' });
function saveAbout() {
    about.post(route('home.about'), { preserveScroll: true, onSuccess: () => (aboutOpen.value = false) });
}
const steps = computed(() => (props.onboarding?.steps ?? []).map((s) => ({ ...s, ...STEPS[s.key] })));
const doneCount = computed(() => steps.value.filter((s) => s.done).length);
function dismiss() {
    router.post(route('home.onboarding.dismiss'), {}, { preserveScroll: true });
}

// ---------------------------------------------------------------- linha do plano (administrador)
const planLine = computed(() => {
    const p = props.plan;
    if (!p) return null;
    const usage = p.limit !== null ? `${p.used} de ${p.limit} envelopes usados neste mês` : null;
    const parts: Record<string, string> = {
        free: `Plano ${p.name}${p.until ? `, grátis até ${formatDate(p.until)}` : ''}`,
        free_ended: `Os dias grátis do plano ${p.name} terminaram`,
        trial: `Teste grátis do plano ${p.name}${p.until ? ` até ${formatDate(p.until)}` : ''}`,
        canceled: `Plano ${p.name} cancelado${p.until ? `: acesso até ${formatDate(p.until)}` : ''}`,
        overdue: `Pagamento do plano ${p.name} em atraso`,
    };
    const head = parts[p.status] ?? `Plano ${p.name}`;
    return { text: [head, usage].filter(Boolean).join(' · '), warn: ['free_ended', 'overdue'].includes(p.status) || (p.limit !== null && p.used >= p.limit), action: p.status === 'overdue' ? 'Ver cobrança' : 'Ver planos' };
});
/** Modelos fora do plano: o atalho fica com cadeado e leva o administrador a Plano e cobrança. */
const templatesLock = computed(() => locked('templates'));
function lockedTemplates() {
    if (admin.value) router.visit(route('settings.plan'));
    else toast(`Modelos fazem parte do plano ${templatesLock.value}. Fale com o administrador da conta.`, 'info');
}
</script>

<template>
    <Head title="Início" />
    <AppLayout>
        <div class="mx-auto max-w-6xl px-4 py-6 sm:px-8 lg:py-8" @dragover="onDragOver" @dragleave.self="dragging = false" @drop.prevent="onDrop">
            <!-- Título e atalhos alinhados com os cartões; no celular, os botões na largura toda, o principal em cima. -->
            <div class="flex flex-wrap items-center justify-between gap-4">
                <h1 class="min-w-0 text-2xl leading-8 font-semibold break-words sm:text-[32px] sm:leading-10">{{ firstName ? `Olá, ${firstName}` : 'Olá' }}</h1>
                <div v-if="canSend || has('templates') || templatesLock" class="flex w-full flex-col-reverse gap-2 sm:w-auto sm:flex-row sm:gap-3">
                    <UiButton v-if="has('templates')" variant="secondary" :href="route('templates.index')"><LayoutTemplate :size="20" />Usar modelo</UiButton>
                    <UiButton v-else-if="templatesLock && canSend" variant="secondary" @click="lockedTemplates"><Lock :size="20" />Usar modelo</UiButton>
                    <UiButton v-if="canSend" variant="primary" @click="start"><FilePlus2 :size="20" />Enviar para assinatura</UiButton>
                </div>
            </div>

            <!-- Linha do plano (administrador), só quando importa. -->
            <div v-if="planLine" class="mt-6 flex flex-wrap items-center justify-between gap-x-4 gap-y-2 rounded-canto px-4 py-3 text-sm" :class="planLine.warn ? 'bg-warning-100 text-ink-900' : 'bg-accent-100 text-ink-900'">
                <span class="min-w-[12rem] flex-1">{{ planLine.text }}</span>
                <Link :href="route('settings.plan')" class="font-medium text-accent-600 hover:underline">{{ planLine.action }}</Link>
            </div>

            <!-- Soltar o arquivo aqui (ou escolher) já começa o envio, com o documento em Preparar. -->
            <button
                v-if="canSend"
                type="button"
                class="mt-6 flex w-full flex-wrap items-center justify-center gap-x-3 gap-y-1 rounded-canto-lg border-2 border-dashed px-4 py-4 text-sm transition-colors"
                :class="dragging ? 'border-accent-600 bg-accent-100' : 'border-linha bg-white hover:border-accent-600'"
                :disabled="uploading"
                @click="fileInput?.click()"
            >
                <CloudUpload :size="24" class="shrink-0 text-accent-600" aria-hidden="true" />
                <span class="text-ink-700">{{ uploading ? 'Enviando o arquivo…' : 'Solte o PDF aqui para enviar para assinatura' }}</span>
                <span v-if="!uploading" class="font-medium text-accent-600">ou escolha o arquivo</span>
            </button>
            <input ref="fileInput" type="file" class="sr-only" multiple :accept="ACCEPT" tabindex="-1" aria-hidden="true" @change="upload(($event.target as HTMLInputElement).files)" />

            <!-- Até 1280 px, uma coluna: Primeiros passos, Aguardando você, Visão geral e Atividade recente; na tela larga, a Visão geral fica na coluna da direita. -->
            <div class="mt-6 grid grid-cols-1 gap-6 lg:mt-8 xl:grid-cols-3">
                <UiCard v-if="steps.length" title="Primeiros passos" :description="`${doneCount} de ${steps.length} concluídos`" :padded="false" class="min-w-0 xl:col-span-2">
                    <template v-if="onboarding?.dismissible" #actions>
                        <button type="button" class="text-sm font-medium text-accent-600 hover:underline" @click="dismiss">Dispensar</button>
                    </template>
                    <ul class="divide-y divide-ink-100">
                        <li v-for="(s, i) in steps" :key="s.key" class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-4 sm:px-5">
                            <CircleCheck v-if="s.done" :size="24" filled class="shrink-0 text-success-600" aria-hidden="true" />
                            <span v-else class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-canto-sm bg-ultramar text-xs font-bold text-white" aria-hidden="true">{{ i + 1 }}</span>
                            <div class="min-w-[12rem] flex-1">
                                <p class="font-medium" :class="{ 'text-ink-700 line-through': s.done }">{{ s.title }}</p>
                                <p v-if="!s.done" class="text-sm text-ink-700">{{ s.text }}</p>
                            </div>
                            <template v-if="!s.done">
                                <UiButton v-if="s.key === 'send'" size="sm" variant="secondary" @click="start">{{ s.action }}</UiButton>
                                <UiButton v-else-if="s.key === 'about'" size="sm" variant="secondary" :disabled="!onboarding?.dismissible" @click="aboutOpen = true">{{ s.action }}</UiButton>
                                <UiButton v-else size="sm" variant="secondary" :href="s.href!">{{ s.action }}</UiButton>
                            </template>
                        </li>
                    </ul>
                </UiCard>

                <UiCard title="Aguardando você" :padded="false" class="min-w-0 xl:col-span-2">
                    <template v-if="tasks.length >= 5" #actions>
                        <Link :href="route('envelopes.index', { folder: 'action' })" class="text-sm font-medium text-accent-600 hover:underline">Ver todos</Link>
                    </template>
                    <UiEmptyState v-if="!tasks.length" title="Nada para você assinar" description="Quando alguém enviar um documento para você, ele aparece aqui.">
                        <template #icon><PenLine :size="28" /></template>
                    </UiEmptyState>
                    <ul v-else class="divide-y divide-ink-100">
                        <li v-for="t in tasks" :key="t.id" class="flex items-center gap-3 px-4 py-4 sm:gap-4 sm:px-5">
                            <UiAvatar :name="t.sender" :src="t.sender_avatar_url" :color-index="t.sender_id" size="md" />
                            <div class="min-w-0 flex-1">
                                <p class="line-clamp-2 font-medium break-words">{{ t.subject }}</p>
                                <p class="truncate text-xs text-ink-700">De {{ t.sender }} · {{ relativeTime(t.updated_at) }}</p>
                            </div>
                            <UiButton variant="primary" class="shrink-0" @click="router.post(route('envelopes.sign-now', t.id))">Assinar</UiButton>
                        </li>
                    </ul>
                </UiCard>

                <UiCard title="Visão geral" :padded="false" class="xl:col-start-3 xl:row-span-3 xl:row-start-1 xl:self-start">
                    <ul class="divide-y divide-ink-100">
                        <li v-for="o in overviewRows" :key="o.label">
                            <Link :href="o.href" class="flex items-center justify-between gap-4 px-4 py-3.5 hover:bg-ink-050 sm:px-5">
                                <span class="min-w-0">{{ o.label }}</span>
                                <span class="flex shrink-0 items-center gap-2">
                                    <span class="font-display text-2xl font-semibold tabular-nums">{{ o.value }}</span>
                                    <ChevronRight :size="16" class="text-ink-500" aria-hidden="true" />
                                </span>
                            </Link>
                        </li>
                    </ul>
                </UiCard>

                <UiCard title="Atividade recente" :padded="false" class="min-w-0 xl:col-span-2">
                    <template v-if="activity.length" #actions>
                        <Link :href="route('envelopes.index')" class="text-sm font-medium text-accent-600 hover:underline">Ver todos</Link>
                    </template>
                    <UiEmptyState v-if="!activity.length" title="Nenhum envelope ainda" :description="canSend ? 'Envie seu primeiro documento para assinatura e acompanhe aqui quem já assinou.' : 'Os envelopes enviados por você ou para você aparecem aqui.'">
                        <template #icon><Mail :size="28" /></template>
                        <UiButton v-if="canSend" variant="primary" @click="start">Enviar para assinatura</UiButton>
                    </UiEmptyState>
                    <ul v-else class="divide-y divide-ink-100">
                        <li v-for="a in activity" :key="a.id">
                            <!-- Celular: a situação embaixo do nome, que fica com a largura toda. -->
                            <Link :href="route('envelopes.show', a.id)" class="flex flex-col items-start gap-2 px-4 py-4 hover:bg-ink-050 sm:flex-row sm:items-center sm:justify-between sm:gap-4 sm:px-5">
                                <div class="w-full min-w-0 sm:w-auto sm:flex-1">
                                    <p class="truncate font-medium" v-tooltip.truncated="a.subject">{{ a.subject }}</p>
                                    <p class="text-xs text-ink-700">{{ relativeTime(a.updated_at) }}</p>
                                </div>
                                <UiStatus :status="a.status" :label="a.status_label" :progress="a.progress" :waiting-for="a.waiting_for" :signed-count="a.signed_count" :total-count="a.total_count" :waiting-names="a.waiting_names" />
                            </Link>
                        </li>
                    </ul>
                </UiCard>
            </div>
        </div>
            <UiModal v-model:open="aboutOpen" title="Conte sobre você">
            <form id="about-form" class="space-y-4" @submit.prevent="saveAbout">
                <div>
                    <UiSelect id="about-segment" v-model="about.segment" label="Seu ramo" :options="SEGMENTS" placeholder="Escolha" required :error="about.errors.segment" />
                </div>
                <div v-if="about.segment === 'outro'">
                    <UiInput id="about-segment-other" v-model="about.segment_other" label="Qual?" maxlength="60" required :error="about.errors.segment_other" />
                </div>
                <div>
                    <UiSelect id="about-heard" v-model="about.heard" label="Como conheceu o ODSign" :options="HEARD" placeholder="Escolha" required :error="about.errors.heard" />
                </div>
                <div v-if="about.heard === 'outro'">
                    <UiInput id="about-heard-other" v-model="about.heard_other" label="Onde?" maxlength="60" required :error="about.errors.heard_other" />
                </div>
            </form>
            <template #footer>
                <UiButton @click="aboutOpen = false">Cancelar</UiButton>
                <UiButton type="submit" form="about-form" variant="primary" :loading="about.processing" :disabled="!about.segment || !about.heard">Salvar</UiButton>
            </template>
        </UiModal>
</AppLayout>
</template>
