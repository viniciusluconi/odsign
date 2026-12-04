<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { initials } from '@/lib/format';
import tokens from '@/tokens.json';

/**
 * Avatar do Material 3 (círculo com as iniciais em 500 ou a foto, nas cores de destinatário da paleta). Tamanhos: md
 * (40 px) é o padrão de TODAS as listas (usuários, contas, planos — use o mesmo no UiIconAvatar) · sm (32 px) fora de
 * listas (menu do cabeçalho, chip de seleção) · xs (20 px) dentro de uma frase · lg (56 px) cabeçalho de perfil · xl
 * (96 px) edição da foto.
 */
const props = withDefaults(defineProps<{ name?: string | null; text?: string; src?: string | null; colorIndex?: number; branded?: boolean; size?: 'xs' | 'sm' | 'md' | 'lg' | 'xl' }>(), { size: 'md' });
const label = computed(() => props.text ?? initials(props.name));
const bg = computed(() => (props.colorIndex !== undefined ? tokens.color.recipient[props.colorIndex % tokens.color.recipient.length] : tokens.color.accent['100']));
// Foto indisponível (removida, sem permissão, S3 fora): volta para as iniciais.
const failed = ref(false);
watch(
    () => props.src,
    () => (failed.value = false),
);
const showImg = computed(() => !!props.src && !failed.value);
</script>

<template>
    <span
        class="ods-avatar"
        :class="[`ods-avatar--${size}`, branded ? 'text-white' : 'text-nanquim']"
        :style="showImg ? undefined : { background: branded ? 'var(--ultramar)' : bg }"
        aria-hidden="true"
        ><img v-if="showImg" :src="src!" alt="" class="h-full w-full object-cover" @error="failed = true" /><template v-else>{{ label }}</template></span
    >
</template>
