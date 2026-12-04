<script setup lang="ts">
import UiButton from '@/Components/ui/UiButton.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';

/**
 * Ações de salvar de um ajuste (rodapé do UiCard ou a faixa no fim da página): "Há alterações não salvas." com alteração,
 * Descartar (`discard`, ghost) e o principal, desabilitado até haver alteração, com o motivo no UiTooltip. Sem raiz própria:
 * no rodapé do UiCard, cada item segue a regra do rodapé (no celular, empilhados na largura toda, o principal em cima);
 * fora dele, envolva numa faixa `flex flex-col-reverse gap-2 sm:flex-row sm:items-center sm:justify-end`.
 * `form`: o id do formulário, quando o botão fica fora dele (rodapé do cartão). Sem `form` nem `submit`, emite `save`.
 */
withDefaults(defineProps<{ dirty: boolean; processing?: boolean; label?: string; form?: string; submit?: boolean; discard?: boolean }>(), { label: 'Salvar' });
const emit = defineEmits<{ save: []; discard: [] }>();
const IDLE = 'Nenhuma alteração para salvar.';
</script>

<template>
    <span v-if="dirty" class="text-center text-sm text-on-surface-variant">Há alterações não salvas.</span>
    <UiTooltip v-if="discard" :text="dirty ? null : IDLE">
        <UiButton variant="ghost" class="max-sm:w-full" :disabled="!dirty || processing" @click="emit('discard')">Descartar</UiButton>
    </UiTooltip>
    <UiTooltip :text="dirty ? null : IDLE">
        <UiButton
            variant="primary"
            class="max-sm:w-full"
            :type="form || submit ? 'submit' : 'button'"
            :form="form"
            :loading="processing"
            :disabled="!dirty"
            @click="!form && !submit && emit('save')"
            >{{ label }}</UiButton
        >
    </UiTooltip>
</template>
