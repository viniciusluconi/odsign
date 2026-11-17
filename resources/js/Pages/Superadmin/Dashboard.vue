<script setup lang="ts">
import { computed, type Component } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { AlarmClock, Ban, BarChart3, ChevronRight, CircleCheck, Clock, FileKey, Headset, MessageCircle, MessageSquareText, Plug, Receipt, TriangleAlert } from '@/icons';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import StatCard from '@/Components/StatCard.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import { money } from '@/lib/format';

interface Kpi { key: string; label: string; value: number; detail: string | null; href: string | null; money?: boolean }
interface Attention { key: string; label: string; count: number; detail: string | null; href: string; tone: 'danger' | 'warning'; icon: string }

/**
 * Hoje: os indicadores curtos e o que precisa de atenção agora, conforme os módulos de quem vê; cada item leva à lista já
 * filtrada. Uso da VPS, saúde e versões ficam em Configurações › Sistema.
 */
const props = defineProps<{ kpis: Kpi[]; attention: Attention[] }>();
const ICONS: Record<string, Component> = { AlarmClock, Ban, BarChart3, Clock, FileKey, Headset, MessageCircle, MessageSquareText, Plug, Receipt, TriangleAlert };
const TONES = { danger: 'bg-danger-100 text-danger-600', warning: 'bg-warning-100 text-warning-600' } as const;
/** Celular: 2 colunas; computador: uma linha com todos (até 4). */
const grid = computed(() => (props.kpis.length >= 4 ? 'xl:grid-cols-4' : props.kpis.length === 3 ? 'xl:grid-cols-3' : ''));
</script>

<template>
    <Head title="Hoje" />
    <SuperadminLayout title="Hoje">
        <div v-if="kpis.length" class="mb-6 grid grid-cols-2 gap-3 sm:gap-4" :class="grid">
            <StatCard v-for="(k, i) in kpis" :key="k.key" :label="k.label" :value="k.money ? money(k.value) : k.value.toLocaleString('pt-BR')" :detail="k.detail" :href="k.href ?? undefined" :tone="i === 0 ? 'accent' : 'default'" />
        </div>

        <UiCard title="Precisa de atenção" :padded="false">
            <ul v-if="attention.length" class="divide-y divide-linha-tabela">
                <li v-for="a in attention" :key="a.key">
                    <Link :href="a.href" class="flex min-h-[64px] items-center gap-3 px-4 py-3 hover:bg-ink-050 sm:px-5">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full" :class="TONES[a.tone]"><component :is="ICONS[a.icon] ?? TriangleAlert" :size="20" /></span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm font-medium text-ink-900">{{ a.label }}</span>
                            <span v-if="a.detail" class="block text-xs text-ink-700">{{ a.detail }}</span>
                        </span>
                        <span class="font-display text-xl font-semibold tabular-nums" :class="a.tone === 'danger' ? 'text-danger-600' : 'text-warning-600'">{{ a.count.toLocaleString('pt-BR') }}</span>
                        <ChevronRight :size="20" class="shrink-0 text-ink-500" aria-hidden="true" />
                    </Link>
                </li>
            </ul>
            <div v-else class="flex items-center gap-3 px-4 py-6 sm:px-5">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-success-100 text-success-600"><CircleCheck :size="20" filled /></span>
                <div>
                    <p class="text-sm font-medium">Tudo em dia</p>
                    <p class="text-xs text-ink-700">Nada pede atenção nas áreas que você acompanha.</p>
                </div>
            </div>
        </UiCard>
    </SuperadminLayout>
</template>
