<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import ChatThread from './ChatThread.vue';
import { rateService, sendMessage, support } from '@/lib/support';

/**
 * Aba Conversar do painel Ajuda: a conversa com o assistente virtual (IA) e, quando alguém assume, com a equipe, na
 * mesma tela do chat do site (ChatThread). A identidade é a sessão (nada a preencher); a mensagem leva a tela do app em
 * que a pessoa está (o componente da página).
 */
const page = usePage();
const send = (text: string) => sendMessage(text, page.component);
</script>

<template>
    <ChatThread v-model:draft="support.draft" :thread="support" topics="Pergunte sobre o app, os seus envelopes, a conta ou o plano." :send="send" :rate="rateService" />
</template>
