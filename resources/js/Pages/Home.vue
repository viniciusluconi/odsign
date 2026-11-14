<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { FilePlus2, PenLine, LayoutTemplate } from '@/icons';
import AppLayout from '@/Layouts/AppLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiStatus from '@/Components/ui/UiStatus.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import { relativeTime } from '@/lib/format';
import { useFeature } from '@/composables/useFeature';
import type { EnvelopeRow } from '@/types';

defineProps<{ tasks: EnvelopeRow[]; activity: EnvelopeRow[]; overview: { waiting: number; expiring: number; completed: number } }>();
const page = usePage();
const { has } = useFeature();
const start = () => router.post(route('envelopes.store'));
</script>

<template>
    <Head title="Início" />
    <AppLayout>
        <!-- Faixa de boas-vindas sem fundo próprio (transparente sobre o fundo da página), texto nanquim e os botões padrão do app. -->
        <section class="bg-transparent px-4 py-8 text-ink-900 sm:px-8 sm:py-10">
            <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-6">
                <h1 class="min-w-0 text-2xl leading-8 font-semibold break-words sm:text-[32px] sm:leading-10">Bem-vindo(a) de volta, {{ page.props.auth.user?.name }}</h1>
                <div class="flex flex-wrap gap-3">
                    <UiButton v-if="has('envelopes.send') && page.props.auth.user?.role !== 'viewer'" variant="primary" size="lg" @click="start"><FilePlus2 :size="20" />Enviar para assinatura</UiButton>
                    <UiButton v-if="has('templates')" variant="secondary" size="lg" :href="route('templates.index')"><LayoutTemplate :size="20" />Usar modelo</UiButton>
                </div>
            </div>
        </section>
        <div class="mx-auto grid max-w-6xl grid-cols-1 gap-6 px-4 py-6 sm:px-8 sm:py-8 lg:grid-cols-3">
            <div class="min-w-0 space-y-6 lg:col-span-2">
                <UiCard title="Tarefas" :padded="false">
                    <UiEmptyState v-if="!tasks.length" title="Você não tem documentos para assinar" description="Quando alguém enviar um documento para você, ele aparecerá aqui.">
                        <template #icon><PenLine :size="28" /></template>
                    </UiEmptyState>
                    <ul v-else class="divide-y divide-ink-100">
                        <li v-for="t in tasks" :key="t.id" class="flex items-center justify-between gap-4 px-5 py-4">
                            <div class="flex min-w-0 items-center gap-3">
                                <UiAvatar :name="t.sender" :src="t.sender_avatar_url" :color-index="t.sender_id" size="md" />
                                <div class="min-w-0">
                                    <p class="truncate font-medium">{{ t.subject }}</p>
                                    <p class="text-xs text-ink-700">De {{ t.sender }} · {{ relativeTime(t.updated_at) }}</p>
                                </div>
                            </div>
                            <UiButton variant="primary" @click="router.post(route('envelopes.sign-now', t.id))">Assinar</UiButton>
                        </li>
                    </ul>
                </UiCard>
                <UiCard title="Atividade recente" :padded="false">
                    <UiEmptyState v-if="!activity.length" title="Nenhum envelope ainda" description="Envie seu primeiro documento para assinatura." />
                    <ul v-else class="divide-y divide-ink-100">
                        <li v-for="a in activity" :key="a.id">
                            <Link :href="route('envelopes.show', a.id)" class="flex items-center justify-between gap-4 px-5 py-4 hover:bg-ink-050">
                                <div class="min-w-0">
                                    <p class="truncate font-medium">{{ a.subject }}</p>
                                    <p class="text-xs text-ink-700">{{ relativeTime(a.updated_at) }}</p>
                                </div>
                                <UiStatus :status="a.status" :label="a.status_label" :progress="a.progress" :waiting-for="a.waiting_for" />
                            </Link>
                        </li>
                    </ul>
                </UiCard>
            </div>
            <UiCard title="Visão geral">
                <dl class="space-y-4">
                    <Link :href="route('envelopes.index', { folder: 'inprogress', sender: 'me' })" class="flex items-center justify-between rounded-sm p-2 hover:bg-ink-050"><dt>Aguardando outras pessoas</dt><dd class="font-display text-2xl font-semibold">{{ overview.waiting }}</dd></Link>
                    <Link :href="route('envelopes.index', { folder: 'expiring' })" class="flex items-center justify-between rounded-sm p-2 hover:bg-ink-050"><dt>Expiram em breve</dt><dd class="font-display text-2xl font-semibold">{{ overview.expiring }}</dd></Link>
                    <Link :href="route('envelopes.index', { folder: 'completed' })" class="flex items-center justify-between rounded-sm p-2 hover:bg-ink-050"><dt>Concluídos (6 meses)</dt><dd class="font-display text-2xl font-semibold">{{ overview.completed }}</dd></Link>
                </dl>
            </UiCard>
        </div>
    </AppLayout>
</template>
