<script setup lang="ts">
import { computed } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import PageTabs from '@/Components/ui/UiPageTabs.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import SaveActions from '@/Components/Superadmin/SaveActions.vue';
import { settingsTabs } from '@/Components/Superadmin/settingsTabs';
import { useFeature } from '@/composables/useFeature';

/**
 * Superadmin › Configurações › Apps do celular (Fase 4 da entrada pelo Firebase, docs/integracoes/firebase-auth.md):
 * a versão mínima de cada plataforma e as versões em uso. Abaixo da mínima, o app mostra "Atualize o app" e não entra.
 */
type Platform = 'ios' | 'android';
interface Usage {
    platform: Platform;
    version: string;
    devices: number;
    active: number;
}
const props = defineProps<{ minimum: Record<Platform, string | null>; usage: Usage[]; activeDays: number }>();
const { has } = useFeature();
const labels: Record<Platform, string> = { ios: 'iPhone', android: 'Android' };

const form = useForm<Record<Platform, string>>({ ios: props.minimum.ios ?? '', android: props.minimum.android ?? '' });

/** Compara versões numéricas (1.10.0 > 1.9.2); versão ilegível conta como mais antiga. */
const older = (version: string, minimum: string) => {
    if (!/^\d+(\.\d+)*$/.test(version)) return true;
    const a = version.split('.').map(Number);
    const b = minimum.split('.').map(Number);
    for (let i = 0; i < Math.max(a.length, b.length); i++) {
        const diff = (a[i] ?? 0) - (b[i] ?? 0);
        if (diff !== 0) return diff < 0;
    }
    return false;
};
const valid = (value: string) => /^\d{1,3}(\.\d{1,3}){0,3}$/.test(value.trim());
const blocked = (row: Usage) => {
    const minimum = form[row.platform].trim();
    return minimum !== '' && valid(minimum) && older(row.version, minimum);
};
const blockedCount = (platform: Platform) => props.usage.filter((row) => row.platform === platform && blocked(row)).reduce((sum, row) => sum + row.active, 0);
const help = (platform: Platform) => {
    const minimum = form[platform].trim();
    if (minimum === '') return 'Vazio: todas as versões entram.';
    if (!valid(minimum)) return 'Use o número da versão, como 1.4.0.';
    const count = blockedCount(platform);
    return count ? `${count} ${count === 1 ? 'aparelho em uso precisará' : 'aparelhos em uso precisarão'} atualizar.` : 'Nenhum aparelho em uso será barrado.';
};
const rows = computed(() => props.usage);

const save = () => form.put(route('superadmin.settings.apps.update'), { preserveScroll: true });
</script>

<template>
    <Head title="Apps do celular" />
    <SuperadminLayout title="Configurações">
        <PageTabs model-value="apps" :tabs="settingsTabs(has)" label="Configurações" />
        <form class="space-y-6" @submit.prevent="save">
            <UiCard title="Versão mínima" description="Abaixo dela, o app mostra a mensagem para atualizar na loja e não entra. As versões publicadas já mostram essa mensagem.">
                <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
                    <UiInput v-for="platform in (['ios', 'android'] as const)" :key="platform" v-model="form[platform]" :label="`App do ${labels[platform]}`" placeholder="Sem exigência" inputmode="decimal" :error="form.errors[platform]" :help="help(platform)" />
                </div>
            </UiCard>

            <UiCard title="Versões em uso" :description="`Aparelhos conectados aos apps; em uso, os vistos nos últimos ${activeDays} dias.`" :padded="false">
                <UiAlert v-if="!rows.length" tone="info" class="m-4">Nenhum aparelho conectado aos apps.</UiAlert>
                <UiDataTable v-else>
                    <table class="ods-table">
                        <thead>
                            <tr><th>App</th><th>Versão</th><th class="text-right">Em uso</th><th class="hidden text-right sm:table-cell">Conectados</th><th><span class="sr-only">Situação</span></th></tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in rows" :key="`${row.platform}-${row.version}`">
                                <td>{{ labels[row.platform] ?? row.platform }}</td>
                                <td class="font-mono">{{ row.version }}</td>
                                <td class="text-right">{{ row.active }}</td>
                                <td class="hidden text-right sm:table-cell">{{ row.devices }}</td>
                                <td class="text-right text-on-surface-variant">{{ blocked(row) ? 'Precisa atualizar' : '' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </UiDataTable>
            </UiCard>

            <div class="flex flex-col-reverse gap-2 border-t border-outline-variant pt-6 sm:flex-row sm:items-center sm:justify-end sm:gap-3 [&>*]:max-sm:w-full">
                <SaveActions :dirty="form.isDirty" :processing="form.processing" label="Salvar" submit discard @discard="form.reset()" />
            </div>
        </form>
    </SuperadminLayout>
</template>
