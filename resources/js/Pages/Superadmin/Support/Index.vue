<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import WaChat from '@/Components/Superadmin/WhatsApp/WaChat.vue';
import type { WaChat as WaChatData } from '@/Components/Superadmin/WhatsApp/types';

/**
 * Superadmin › Atendimento: o Chat com as conversas do WhatsApp, do painel Ajuda do app e do chat do site, num item
 * próprio do menu (antes era a aba Chat de WhatsApp, cujo link antigo redireciona para cá). Abre em tela cheia.
 */
defineProps<{ chat: WaChatData; configured: boolean }>();
</script>

<template>
    <Head title="Atendimento" />
    <SuperadminLayout title="Atendimento">
        <WaChat :chat="chat" :configured="configured" />
    </SuperadminLayout>
</template>
