<script setup lang="ts">
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

// Marca oficial (docs/identidade-visual), servida de public/brand e nunca redesenhada com a fonte: horizontal em cor
// nos fundos claros e negativa (símbolo em Luz, logotipo branco) nos escuros, com 24 px de altura (112 × 24, como no
// handoff) ou 28 com size="lg" (barra do app, 08/12/2026) e 32 com size="xl" (menu lateral do app, 12/12/2026); name="" mostra só o símbolo (menu recolhido e barra do celular). vertical: a versão vertical (em cor; negativa
// com dark), com 120 px de largura. superadmin: marca oficial do painel, horizontal com o selo (184 × 22, em cor ou
// negativa), ou o logotipo próprio enviado (cai no do app quando não há). Logotipo enviado em Superadmin › Configurações
// gerais substitui os arquivos oficiais.
const props = withDefaults(defineProps<{ dark?: boolean; name?: string; vertical?: boolean; superadmin?: boolean; size?: 'md' | 'lg' | 'xl' }>(), { name: 'ODSign', size: 'md' });
const page = usePage();
const logoUrl = computed(() => (props.superadmin ? page.props.app?.superadmin_logo_url : null) ?? page.props.app?.logo_url ?? null);
const alt = computed(() => props.name || page.props.app?.name || 'ODSign');
// Logotipo enviado: o app e o site usam o menor; o painel Superadmin mantém o tamanho original.
const px = computed(() => (props.superadmin ? (props.size === 'md' ? 28 : 40) : { md: 24, lg: 28, xl: 32 }[props.size]));
const maxW = computed(() => (props.superadmin ? (props.size === 'md' ? 'max-w-[180px]' : 'max-w-[208px]') : { md: 'max-w-[140px]', lg: 'max-w-[160px]', xl: 'max-w-[184px]' }[props.size]));
const symbolOnly = computed(() => props.name === '');
const file = computed(() => (symbolOnly.value ? `/brand/odsign-simbolo-${props.dark ? 'luz' : 'ultramar'}.svg` : `/brand/odsign-horizontal-${props.dark ? 'negativo' : 'cor'}.svg`));
</script>

<template>
    <span v-if="logoUrl" class="inline-flex items-center">
        <img :src="logoUrl" :alt="alt" :class="maxW" :style="{ height: `${px}px`, width: 'auto' }" class="object-contain" />
    </span>
    <img v-else-if="superadmin && !symbolOnly" :src="`/brand/odsign-superadmin-horizontal-${dark ? 'negativo' : 'cor'}.svg`" :alt="`${alt} Superadmin`" width="184" height="22" class="block h-auto w-[184px] max-w-full" />
    <img v-else-if="vertical" :src="`/brand/odsign-vertical-${dark ? 'negativo' : 'cor'}.svg`" :alt="alt" width="120" height="102" class="block h-auto w-[120px] shrink-0" />
    <img v-else :src="file" :alt="alt" :width="symbolOnly ? px : Math.round((110 * px) / 24)" :height="px" class="block w-auto shrink-0" :class="{ md: 'h-6', lg: 'h-7', xl: 'h-8' }[size]" />
</template>
