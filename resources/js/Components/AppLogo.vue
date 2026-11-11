<script setup lang="ts">
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

// superadmin: menu do painel Superadmin, que pode ter logotipo próprio (cai no do app quando não há).
// size lg: cabeçalho do app (AppLayout); os demais lugares usam md.
const props = withDefaults(defineProps<{ dark?: boolean; name?: string; superadmin?: boolean; size?: 'md' | 'lg' }>(), { name: 'OdSign', size: 'md' });
const page = usePage();
// Símbolo: ultramar sobre fundo claro e luz sobre nanquim (paleta oficial).
// Logotipo enviado no superadmin (Sistema > Configurações gerais) substitui o símbolo + nome.
const logoUrl = computed(() => (props.superadmin ? page.props.app?.superadmin_logo_url : null) ?? page.props.app?.logo_url ?? null);
const alt = computed(() => props.name || page.props.app?.name || 'OdSign');
// Tamanhos: o app e o site usam o logotipo menor; o painel Superadmin mantém o tamanho original.
const px = computed(() => (props.superadmin ? (props.size === 'lg' ? 40 : 28) : props.size === 'lg' ? 28 : 24));
const maxW = computed(() => (props.superadmin ? (props.size === 'lg' ? 'max-w-[208px]' : 'max-w-[180px]') : props.size === 'lg' ? 'max-w-[160px]' : 'max-w-[140px]'));
</script>

<template>
    <span v-if="logoUrl" class="inline-flex items-center">
        <img :src="logoUrl" :alt="alt" :class="maxW" :style="{ height: `${px}px`, width: 'auto' }" class="object-contain" />
    </span>
    <span v-else class="inline-flex items-center gap-2 font-semibold" :class="dark ? 'text-white' : 'text-ink-900'">
        <svg :width="px" :height="px" viewBox="0 0 32 32" aria-hidden="true"><rect width="32" height="32" rx="7" :fill="dark ? '#8EA5FD' : '#2F4BE3'" /><path d="M8 21c3-1 4-9 7-9s1 7 4 7 3-4 5-4" fill="none" :stroke="dark ? '#0E132F' : '#FFFFFF'" stroke-width="2.4" stroke-linecap="round" /><circle cx="24" cy="10" r="2.4" :fill="dark ? '#0E132F' : '#FFFFFF'" /></svg>
        <span class="tracking-tight" :class="px >= 36 ? 'text-xl' : px >= 28 ? 'text-lg' : 'text-base'">{{ name }}</span>
    </span>
</template>
