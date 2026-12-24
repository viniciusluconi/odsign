<script setup lang="ts">
import { CircleCheck } from '@/icons';
import AiSparkIcon from '@/Components/AiSparkIcon.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiModal from '@/Components/ui/UiModal.vue';

/**
 * Preencher com IA (24/12/2026, docs/integracoes/anthropic.md): a pergunta que Preparar faz a cada documento adicionado. É o único
 * caminho para a IA, e o documento só vai para ela com a resposta: por isso a janela não fecha pelo X, pelo Esc nem no clique fora.
 */
defineProps<{ busy: boolean; documents: number }>();
const open = defineModel<boolean>('open', { default: false });
defineEmits<{ accept: []; decline: [] }>();
</script>

<template>
    <UiModal v-model:open="open" title="Preencher os destinatários com IA?" size="sm" :dismissible="false">
        <div class="flex items-start gap-4">
            <AiSparkIcon :size="48" :active="busy" />
            <p class="ods-modal-text min-w-0 flex-1">A IA pode ler {{ documents > 1 ? 'os documentos' : 'o documento' }}, identificar quem assina e preencher os dados de cada pessoa para você.</p>
        </div>
        <ul class="ods-feature-list">
            <li><CircleCheck :size="20" aria-hidden="true" />A análise é gratuita.</li>
            <li><CircleCheck :size="20" aria-hidden="true" />Você confere tudo antes de enviar.</li>
            <li><CircleCheck :size="20" aria-hidden="true" />A IA só lê {{ documents > 1 ? 'os documentos' : 'o documento' }} se você permitir.</li>
        </ul>
        <template #footer>
            <UiButton variant="ghost" :disabled="busy" @click="$emit('decline')">Preencher manualmente</UiButton>
            <UiButton variant="primary" :loading="busy" @click="$emit('accept')">Preencher com IA</UiButton>
        </template>
    </UiModal>
</template>
