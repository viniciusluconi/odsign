<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { initials } from '@/lib/format';
import tokens from '@/tokens.json';

/**
 * Tamanhos: md (40px) é o padrão de TODAS as listas (usuários, contas, planos — use o mesmo no UiIconAvatar) ·
 * sm (28px) fora de listas (menu do cabeçalho, chip de seleção) · xs (20px) dentro de uma frase ·
 * lg (56px) cabeçalho de perfil · xl (96px) edição da foto.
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
        class="inline-flex shrink-0 items-center justify-center overflow-hidden rounded-full font-semibold"
        :class="[branded ? 'text-white' : 'text-nanquim', { xs: 'h-5 w-5 text-[9px]', sm: 'h-7 w-7 text-xs', md: 'h-10 w-10 text-sm', lg: 'h-14 w-14 text-lg', xl: 'h-24 w-24 text-3xl' }[size]]"
        :style="showImg ? undefined : { background: branded ? 'var(--ultramar)' : bg }"
        aria-hidden="true"
        ><img v-if="showImg" :src="src!" alt="" class="h-full w-full object-cover" @error="failed = true" /><template v-else>{{ label }}</template></span
    >
</template>
