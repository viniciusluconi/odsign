<script setup lang="ts">
import { ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import { ChevronDown } from '@/icons';
import AppLayout from '@/Layouts/AppLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiTextarea from '@/Components/ui/UiTextarea.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiCheckbox from '@/Components/ui/UiCheckbox.vue';
import UiRadio from '@/Components/ui/UiRadio.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiStatus from '@/Components/ui/UiStatus.vue';
import UiChip from '@/Components/ui/UiChip.vue';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiTabs from '@/Components/ui/UiTabs.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiPagination from '@/Components/ui/UiPagination.vue';
import UiStepper from '@/Components/ui/UiStepper.vue';
import { toast } from '@/lib/toast';
import tokens from '@/tokens.json';

const text = ref('');
const sel = ref<string | number | null>('a');
const chk = ref(true);
const rad = ref<string | number | null>('1');
const sw = ref(true);
const tab = ref('a');
const modal = ref(false);
const drawer = ref(false);
</script>

<template>
    <Head title="Catálogo de UI" />
    <AppLayout>
        <div class="mx-auto max-w-6xl space-y-8 px-8 py-8">
            <h1 class="text-[32px] font-semibold">Catálogo de componentes (somente local)</h1>
            <UiCard title="Cores (tokens)">
                <div class="flex flex-wrap gap-3">
                    <div v-for="(v, k) in tokens.color.palette" :key="k" class="w-28 text-xs"><div class="h-12 rounded-sm border border-ink-100" :style="{ background: v }" />{{ k }} {{ v }}</div>
                    <div v-for="(c, i) in tokens.color.recipient" :key="c" class="w-28 text-xs"><div class="h-12 rounded-sm border" :style="{ background: c, borderColor: tokens.color.recipientBorder[i] }" />destinatário {{ i + 1 }}</div>
                </div>
            </UiCard>
            <UiCard title="Botões">
                <div class="flex flex-wrap items-center gap-3">
                    <UiButton variant="primary">Primário</UiButton><UiButton variant="accent">Destaque</UiButton><UiButton>Secundário</UiButton><UiButton variant="secondary-danger">Secundário de perigo</UiButton><UiButton variant="ghost">Fantasma</UiButton><UiButton variant="danger">Perigo</UiButton><UiButton variant="link">Link</UiButton>
                    <UiButton size="sm">Pequeno</UiButton><UiButton loading variant="primary">Carregando</UiButton><UiButton disabled variant="primary">Desabilitado</UiButton>
                </div>
            </UiCard>
            <UiCard title="Formulário">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                    <UiInput v-model="text" label="Campo" required help="Texto de ajuda" />
                    <UiInput model-value="x" label="Com erro" error="Mensagem de erro" />
                    <UiSelect v-model="sel" label="Seleção" :options="[{ value: 'a', label: 'Opção A' }, { value: 'b', label: 'Opção B' }]" />
                    <UiTextarea v-model="text" label="Área de texto" :counter="200" />
                    <div class="space-y-3"><UiCheckbox v-model="chk" label="Caixa de seleção" description="Descrição" /><UiSwitch v-model="sw" label="Interruptor" /></div>
                    <UiRadio v-model="rad" name="r" :options="[{ value: '1', label: 'Um' }, { value: '2', label: 'Dois' }]" />
                </div>
            </UiCard>
            <UiCard title="Estados e rótulos">
                <div class="flex flex-wrap items-center gap-4">
                    <UiBadge>Neutro</UiBadge><UiBadge tone="success">Sucesso</UiBadge><UiBadge tone="danger">Perigo</UiBadge><UiBadge tone="warning">Aviso</UiBadge><UiBadge tone="info">Info</UiBadge><UiBadge tone="accent">Destaque</UiBadge>
                    <UiStatus status="completed" label="Concluído" /><UiStatus status="declined" label="Recusado" /><UiStatus status="expired" label="Expirado" /><UiStatus status="voided" label="Anulado" /><UiStatus status="created" label="Rascunho" /><UiStatus status="correct" label="A corrigir" /><UiStatus status="sent" label="Em curso" /><UiStatus status="sent" label="Em curso" :progress="50" waiting-for="Maria" />
                    <UiChip removable>Data: últimos 6 meses</UiChip><UiAvatar name="Ana Souza" /><UiAvatar name="João" :color-index="1" />
                    <UiTooltip text="Dica de ferramenta"><UiButton size="sm">Passe o mouse</UiButton></UiTooltip><UiSpinner />
                </div>
            </UiCard>
            <UiCard title="Navegação e feedback">
                <UiStepper :steps="[{ label: 'Configurar envelope' }, { label: 'Adicionar campos' }]" :current="1" />
                <UiTabs v-model="tab" class="mt-4" :tabs="[{ key: 'a', label: 'Destinatários', count: 2 }, { key: 'b', label: 'Detalhes' }]" />
                <div class="mt-4 space-y-2"><UiAlert tone="info">Informação</UiAlert><UiAlert tone="danger" title="Erro">Algo deu errado.</UiAlert></div>
                <div class="mt-4 flex gap-3">
                    <UiButton @click="modal = true">Modal</UiButton><UiButton @click="drawer = true">Drawer</UiButton>
                    <UiButton @click="toast('Envelope eliminado.', 'success', { label: 'Desfazer', run: () => toast('Restaurado.') })">Toast com Desfazer</UiButton>
                    <UiDropdown :items="[{ label: 'Editar' }, { label: 'Copiar' }, { divider: true, label: '' }, { label: 'Eliminar', danger: true }]"><UiButton>Menu <ChevronDown :size="20" aria-hidden="true" /></UiButton></UiDropdown>
                </div>
                <UiPagination :meta="{ current_page: 1, last_page: 3, total: 60, per_page: 25 }" :per-page-options="[5, 10, 25, 50]" />
                <UiEmptyState title="Estado vazio" description="Nada por aqui ainda." />
            </UiCard>
        </div>
        <UiModal v-model:open="modal" title="Modal de exemplo">Conteúdo.<template #footer><UiButton variant="primary" @click="modal = false">OK</UiButton></template></UiModal>
        <UiDrawer v-model:open="drawer" title="Drawer de exemplo">Formulário curto.</UiDrawer>
    </AppLayout>
</template>
