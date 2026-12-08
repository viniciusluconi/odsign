<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { initials } from '@/lib/format';
import { avatarColor } from '@/lib/tones';

/**
 * Avatar do Material 3: o círculo com a foto ou as iniciais em 500, nos contêineres da paleta (`colorIndex`: o id da
 * pessoa, sempre na mesma cor; `branded`: no primary). Tamanhos: md é o de TODAS as listas (40 px; 32 nas tabelas, como no
 * Firebase; use o mesmo no UiIconAvatar) · sm (32 px) fora de listas (menu do cabeçalho, chip de seleção) · xs (20 px)
 * dentro de uma frase · lg (56 px) cabeçalho de perfil · xl (96 px) edição da foto.
 */
const props = withDefaults(defineProps<{ name?: string | null; text?: string; src?: string | null; colorIndex?: number; branded?: boolean; size?: 'xs' | 'sm' | 'md' | 'lg' | 'xl' }>(), { size: 'md' });
const label = computed(() => props.text ?? initials(props.name));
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
        :class="`ods-avatar--${size}`"
        :data-color="showImg ? undefined : branded ? 'brand' : avatarColor(colorIndex)"
        aria-hidden="true"
        ><img v-if="showImg" :src="src!" alt="" class="h-full w-full object-cover" @error="failed = true" /><template v-else>{{ label }}</template></span
    >
</template>
