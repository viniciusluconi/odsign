<script setup lang="ts">
import { type Component } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { AlarmClock, Ban, BarChart3, ChevronRight, CircleCheck, Clock, FileKey, Headset, MessageCircle, MessageSquareText, Plug, Receipt, TriangleAlert } from '@/icons';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import StatCard from '@/Components/StatCard.vue';
import StatGrid from '@/Components/Superadmin/StatGrid.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';
import { money } from '@/lib/format';

interface Kpi { key: string; label: string; value: number; detail: string | null; href: string | null; money?: boolean }
interface Attention { key: string; label: string; count: number; detail: string | null; href: string; tone: 'danger' | 'warning'; icon: string }

/**
 * Hoje: os indicadores curtos e o que precisa de atenção agora, conforme os módulos de quem vê; cada item leva à lista já
 * filtrada. Uso da VPS, saúde e versões ficam no Dashboard.
 */
defineProps<{ kpis: Kpi[]; attention: Attention[] }>();
const ICONS: Record<string, Component> = { AlarmClock, Ban, BarChart3, Clock, FileKey, Headset, MessageCircle, MessageSquareText, Plug, Receipt, TriangleAlert };
</script>

<template>
    <Head title="Hoje" />
    <SuperadminLayout title="Hoje">
        <!-- A mesma faixa de indicadores das outras páginas: uma linha no computador (3 ou 4 cartões, conforme os módulos). -->
        <StatGrid v-if="kpis.length" :columns="kpis.length === 3 ? 3 : kpis.length >= 4 ? 4 : 2">
            <StatCard v-for="(k, i) in kpis" :key="k.key" :label="k.label" :value="k.money ? money(k.value) : k.value.toLocaleString('pt-BR')" :detail="k.detail" :href="k.href ?? undefined" :tone="i === 0 ? 'accent' : undefined" />
        </StatGrid>

        <UiCard title="Precisa de atenção" :padded="false">
            <ul v-if="attention.length" class="divide-y divide-outline-variant">
                <li v-for="a in attention" :key="a.key">
                    <Link :href="a.href" class="flex min-h-14 items-center gap-3 rounded-row px-4 py-3 hover:bg-surface-container-high sm:px-6">
                        <UiIconAvatar :icon="ICONS[a.icon] ?? TriangleAlert" :tone="a.tone" />
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm font-medium text-on-surface">{{ a.label }}</span>
                            <span v-if="a.detail" class="block text-xs text-on-surface-variant">{{ a.detail }}</span>
                        </span>
                        <!-- As cores de texto das situações, as mesmas do número do StatCard (contraste do -ink). -->
                        <span class="text-xl font-semibold tabular-nums" :class="a.tone === 'danger' ? 'text-danger-ink' : 'text-warning-ink'">{{ a.count.toLocaleString('pt-BR') }}</span>
                        <ChevronRight :size="20" class="shrink-0 text-on-surface-variant" aria-hidden="true" />
                    </Link>
                </li>
            </ul>
            <div v-else class="flex items-center gap-3 px-4 py-6 sm:px-6">
                <UiIconAvatar :icon="CircleCheck" tone="success" />
                <div>
                    <p class="text-sm font-medium">Tudo em dia</p>
                    <p class="text-xs text-on-surface-variant">Nada pede atenção nas áreas que você acompanha.</p>
                </div>
            </div>
        </UiCard>
    </SuperadminLayout>
</template>
