<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { CircleUser } from '@/icons';
import AppLogo from '@/Components/AppLogo.vue';
import UiToaster from '@/Components/ui/UiToaster.vue';

/**
 * Páginas públicas de um cartão só (entrar, cadastro, recuperar a senha, confirmar o celular, verificação em duas
 * etapas, verificar documento, instalação), no desenho Material 3 da entrada das contas do Google (04/12/2026): cartão
 * de 28 px no canvas; no computador, o logotipo, o ícone (slot `icon`, opcional), o título, o subtítulo e o chip da
 * conta (`account`, o e-mail em que se está entrando) na coluna da esquerda e o formulário na da direita; no celular,
 * tudo numa coluna. Abaixo do cartão, os links de navegação (slot `below`); no topo da página, o slot `top` (a faixa da pré-visualização do cadastro). `wide`: uma coluna só, mais larga, para
 * resultados e formulários grandes (Verificar documento, Instalação). `still`: preso pelo alto, e não no meio, para o cartão
 * que cresce com a página aberta (entrar).
 */
defineProps<{ title: string; subtitle?: string; account?: string | null; wide?: boolean; still?: boolean }>();
const page = usePage();
</script>

<template>
    <div class="ods-auth" :class="{ 'ods-auth--still': still }">
        <slot name="top" />
        <main class="ods-auth-card" :class="{ 'ods-auth-card--wide': wide }">
            <div class="ods-auth-head">
                <AppLogo :name="page.props.app?.name ?? 'ODSign'" />
                <span v-if="$slots.icon" class="ods-auth-icon" aria-hidden="true"><slot name="icon" /></span>
                <h1 class="ods-auth-title">{{ title }}</h1>
                <p v-if="subtitle" class="ods-auth-subtitle">{{ subtitle }}</p>
                <p v-if="account" class="ods-auth-account"><CircleUser :size="20" aria-hidden="true" /><span>{{ account }}</span></p>
            </div>
            <div class="ods-auth-body"><slot /></div>
        </main>
        <div v-if="$slots.below" class="ods-auth-below"><slot name="below" /></div>
        <UiToaster />
    </div>
</template>
