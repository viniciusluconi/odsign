<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ChevronRight, FilePlus2, PenLine, LayoutTemplate, Mail } from '@/icons';
import AppLayout from '@/Layouts/AppLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiStatus from '@/Components/ui/UiStatus.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import { relativeTime } from '@/lib/format';
import { useFeature } from '@/composables/useFeature';
import type { EnvelopeRow } from '@/types';

const props = defineProps<{ tasks: EnvelopeRow[]; activity: EnvelopeRow[]; overview: { waiting: number; expiring: number; completed: number } }>();
const page = usePage();
const { has } = useFeature();
const start = () => router.post(route('envelopes.store'));
const canSend = computed(() => has('envelopes.send') && page.props.auth.user?.role !== 'viewer');
// Saudação curta com o primeiro nome (o nome inteiro quebrava em duas linhas no celular).
const firstName = computed(() => (page.props.auth.user?.name ?? '').trim().split(/\s+/)[0] ?? '');
const overviewRows = computed(() => [
    { label: 'Aguardando outras pessoas', value: props.overview.waiting, href: route('envelopes.index', { folder: 'inprogress', sender: 'me' }) },
    { label: 'Expiram em breve', value: props.overview.expiring, href: route('envelopes.index', { folder: 'expiring' }) },
    { label: 'Concluídos (6 meses)', value: props.overview.completed, href: route('envelopes.index', { folder: 'completed' }) },
]);
</script>

<template>
    <Head title="Início" />
    <AppLayout>
        <div class="mx-auto max-w-6xl px-4 py-6 sm:px-8 lg:py-8">
            <!-- Título e atalhos alinhados com os cartões; no celular, os botões na largura toda, o principal em cima. -->
            <div class="flex flex-wrap items-center justify-between gap-4">
                <h1 class="min-w-0 text-2xl leading-8 font-semibold break-words sm:text-[32px] sm:leading-10">{{ firstName ? `Olá, ${firstName}` : 'Olá' }}</h1>
                <div v-if="canSend || has('templates')" class="flex w-full flex-col-reverse gap-2 sm:w-auto sm:flex-row sm:gap-3">
                    <UiButton v-if="has('templates')" variant="secondary" :href="route('templates.index')"><LayoutTemplate :size="20" />Usar modelo</UiButton>
                    <UiButton v-if="canSend" variant="primary" @click="start"><FilePlus2 :size="20" />Enviar para assinatura</UiButton>
                </div>
            </div>

            <!-- Até 1280 px, uma coluna: Tarefas, Visão geral e Atividade recente; na tela larga, a Visão geral fica na coluna da direita (com o menu lateral aberto, ela ficaria estreita demais antes disso). -->
            <div class="mt-6 grid grid-cols-1 gap-6 lg:mt-8 xl:grid-cols-3">
                <UiCard title="Tarefas" :padded="false" class="min-w-0 xl:col-span-2">
                    <template v-if="tasks.length >= 5" #actions>
                        <Link :href="route('envelopes.index', { folder: 'action' })" class="text-sm font-medium text-accent-600 hover:underline">Ver todas</Link>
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

                <UiCard title="Visão geral" :padded="false" class="xl:col-start-3 xl:row-span-2 xl:row-start-1 xl:self-start">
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
                    </UiEmptyState>
                    <ul v-else class="divide-y divide-ink-100">
                        <li v-for="a in activity" :key="a.id">
                            <!-- Celular: a situação embaixo do nome, que fica com a largura toda. -->
                            <Link :href="route('envelopes.show', a.id)" class="flex flex-col items-start gap-2 px-4 py-4 hover:bg-ink-050 sm:flex-row sm:items-center sm:justify-between sm:gap-4 sm:px-5">
                                <div class="w-full min-w-0 sm:w-auto sm:flex-1">
                                    <p class="truncate font-medium" v-tooltip.truncated="a.subject">{{ a.subject }}</p>
                                    <p class="text-xs text-ink-700">{{ relativeTime(a.updated_at) }}</p>
                                </div>
                                <UiStatus :status="a.status" :label="a.status_label" :progress="a.progress" :waiting-for="a.waiting_for" />
                            </Link>
                        </li>
                    </ul>
                </UiCard>
            </div>
        </div>
    </AppLayout>
</template>
