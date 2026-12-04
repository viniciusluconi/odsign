<script setup lang="ts">
import { computed } from 'vue';
import { initials } from '@/lib/format';

/** Avatar do chat de ajuda: o símbolo do ODSign para o assistente e as iniciais para quem é da equipe. */
const props = withDefaults(defineProps<{ kind?: 'ai' | 'team'; name?: string | null; size?: 'sm' | 'md' | 'lg' }>(), { kind: 'ai', name: null, size: 'md' });
const box = computed(() => ({ sm: 'size-6 text-xs', md: 'size-8 text-xs', lg: 'size-10 text-sm' })[props.size]);
</script>

<template>
    <span v-if="kind === 'ai'" class="grid shrink-0 place-items-center rounded-full bg-primary" :class="box" aria-hidden="true">
        <img src="/brand/odsign-simbolo-luz.svg" alt="" class="size-[58%]" />
    </span>
    <span v-else class="grid shrink-0 place-items-center rounded-full bg-primary-container font-semibold text-on-primary-container" :class="box" aria-hidden="true">{{ initials(name) }}</span>
</template>
