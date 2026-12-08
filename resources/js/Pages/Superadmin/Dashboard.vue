<script setup lang="ts">
import { type Component } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { AlarmClock, Ban, BarChart3, ChevronRight, CircleCheck, Clock, FileKey, MessageCircle, MessageSquareText, Plug, Receipt, TriangleAlert } from '@/icons';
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
const ICONS: Record<string, Component> = { AlarmClock, Ban, BarChart3, Clock, FileKey, MessageCircle, MessageSquareText, Plug, Receipt, TriangleAlert };
</script>

<template>
    <Head title="Hoje" />
    <SuperadminLayout title="Hoje">
        <!-- A mesma faixa de indicadores das outras páginas: uma linha no computador (3 ou 4 cartões, conforme os módulos). -->
        <StatGrid v-if="kpis.length" :columns="kpis.length === 3 ? 3 : kpis.length >= 4 ? 4 : 2">
            <StatCard v-for="k in kpis" :key="k.key" :label="k.label" :value="k.money ? money(k.value) : k.value.toLocaleString('pt-BR')" :detail="k.detail" :href="k.href ?? undefined" />
        </StatGrid>

        <UiCard title="Precisa de atenção" :padded="false">
            <ul v-if="attention.length" class="divide-y divide-outline-variant">
                <li v-for="a in attention" :key="a.key">
                    <Link :href="a.href" class="ods-list-item">
                        <UiIconAvatar :icon="ICONS[a.icon] ?? TriangleAlert" :tone="a.tone" />
                        <span class="ods-list-text">
                            <span class="block font-medium">{{ a.label }}</span>
                            <span v-if="a.detail" class="ods-list-detail">{{ a.detail }}</span>
                        </span>
                        <!-- As cores de texto das situações sobre a superfície, as mesmas do número do StatCard. -->
                        <span class="ods-list-value" :class="a.tone === 'danger' ? 'text-danger-600' : 'text-warning-600'">{{ a.count.toLocaleString('pt-BR') }}</span>
                        <ChevronRight :size="24" aria-hidden="true" />
                    </Link>
                </li>
            </ul>
            <div v-else class="ods-list-item mb-4">
                <UiIconAvatar :icon="CircleCheck" tone="success" />
                <div>
                    <p class="font-medium">Tudo em dia</p>
                    <p class="ods-list-detail">Nada pede atenção nas áreas que você acompanha.</p>
                </div>
            </div>
        </UiCard>
    </SuperadminLayout>
</template>
