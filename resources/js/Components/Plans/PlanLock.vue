<script setup lang="ts">
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { Lock } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';
import { useFeature } from '@/composables/useFeature';

/**
 * Recurso fora do plano da conta, com o cadeado e o nome do plano mais barato que o tem (nada aparece quando o recurso
 * está liberado ou foi desligado pelo administrador). Padrão: o administrador vê um botão que leva a Plano e cobrança, e
 * os outros, a mesma linha em texto (ações de cabeçalho e cartões de Configurações, Modelos e API).
 * `inline`: uma linha de texto dentro de um formulário que não pode perder o que foi digitado (Preparar): o cadeado, a
 * frase do slot (com o `plan` no escopo; sem slot, "label faz parte do plano X.") e, para o administrador, "Ver planos"
 * em outra aba, para o rascunho ficar onde está.
 */
const props = defineProps<{ feature: string; label?: string; inline?: boolean }>();
const page = usePage();
const { locked } = useFeature();
const plan = computed(() => locked(props.feature));
const admin = computed(() => page.props.auth.user?.role === 'admin');
</script>

<template>
    <p v-if="plan && inline" class="flex flex-wrap items-center gap-x-1.5 gap-y-1 text-sm text-on-surface-variant">
        <Lock :size="18" class="shrink-0 text-on-surface-variant" />
        <span class="min-w-0"><slot :plan="plan">{{ label }} faz parte do plano {{ plan }}.</slot></span>
        <UiButton v-if="admin" variant="link" external :href="route('settings.plan')" target="_blank" rel="noopener">Ver planos<span class="sr-only"> (abre em outra aba)</span></UiButton>
    </p>
    <UiButton v-else-if="plan && admin" variant="secondary" :href="route('settings.plan')">
        <Lock :size="18" class="shrink-0" /><span class="break-words">{{ label }} · Plano {{ plan }}</span>
    </UiButton>
    <span v-else-if="plan" class="inline-flex items-center gap-2 text-sm text-on-surface-variant">
        <Lock :size="18" class="shrink-0" /><span>{{ label }} · Plano {{ plan }}</span>
    </span>
</template>
