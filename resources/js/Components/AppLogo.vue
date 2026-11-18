<script setup lang="ts">
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

// Marca oficial (docs/identidade-visual), servida de public/brand e nunca redesenhada com a fonte: horizontal em cor
// nos fundos claros e negativa (símbolo em Luz, logotipo branco) nos escuros, com 24 px de altura (112 × 24, como no
// handoff); name="" mostra só o símbolo. vertical: menu lateral do app, com a versão vertical (em cor; negativa com dark)
// no tamanho da do Superadmin (120 px de largura: símbolo e logotipo iguais aos de lá, sem o selo). superadmin: marca oficial do painel, horizontal em cor na barra clara ou vertical negativa no fundo escuro ou o logotipo próprio enviado (cai no do app quando não há). Logotipo enviado em Superadmin › Configurações
// gerais substitui os arquivos oficiais.
const props = withDefaults(defineProps<{ dark?: boolean; name?: string; vertical?: boolean; superadmin?: boolean; size?: 'md' | 'lg' }>(), { name: 'ODSign', size: 'md' });
const page = usePage();
const logoUrl = computed(() => (props.superadmin ? page.props.app?.superadmin_logo_url : null) ?? page.props.app?.logo_url ?? null);
const alt = computed(() => props.name || page.props.app?.name || 'ODSign');
// Logotipo enviado: o app e o site usam o menor; o painel Superadmin mantém o tamanho original.
const px = computed(() => (props.superadmin ? (props.size === 'lg' ? 40 : 28) : props.size === 'lg' ? 28 : 24));
const maxW = computed(() => (props.superadmin ? (props.size === 'lg' ? 'max-w-[208px]' : 'max-w-[180px]') : props.size === 'lg' ? 'max-w-[160px]' : 'max-w-[140px]'));
const symbolOnly = computed(() => props.name === '');
const file = computed(() => (symbolOnly.value ? `/brand/odsign-simbolo-${props.dark ? 'luz' : 'ultramar'}.svg` : `/brand/odsign-horizontal-${props.dark ? 'negativo' : 'cor'}.svg`));
</script>

<template>
    <span v-if="logoUrl" class="inline-flex items-center">
        <img :src="logoUrl" :alt="alt" :class="maxW" :style="{ height: `${px}px`, width: 'auto' }" class="object-contain" />
    </span>
    <img v-else-if="superadmin && !dark" src="/brand/odsign-superadmin-horizontal-cor.svg" :alt="`${alt} Superadmin`" width="184" height="22" class="block h-auto w-[184px] max-w-full" />
    <img v-else-if="superadmin" src="/brand/odsign-superadmin-vertical-negativo.svg" :alt="`${alt} Superadmin`" width="120" height="135" class="block h-auto w-[120px] shrink-0" />
    <img v-else-if="vertical" :src="`/brand/odsign-vertical-${dark ? 'negativo' : 'cor'}.svg`" :alt="alt" width="120" height="102" class="block h-auto w-[120px] shrink-0" />
    <img v-else :src="file" :alt="alt" :width="symbolOnly ? 24 : 110" height="24" class="block h-6 w-auto shrink-0" />
</template>
