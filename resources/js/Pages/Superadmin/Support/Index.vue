<script setup lang="ts">
import { ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import WaChat from '@/Components/Superadmin/WhatsApp/WaChat.vue';
import HelpInbox from '@/Components/Superadmin/HelpInbox/HelpInbox.vue';
import UiTogglePill from '@/Components/ui/UiTogglePill.vue';
import type { WaChat as WaChatData } from '@/Components/Superadmin/WhatsApp/types';

/**
 * Superadmin › Atendimento: o Chat com as conversas do WhatsApp e o chat de ajuda do app web (assistente de IA), em
 * canais trocados no topo da lista (?canal=app abre o do app). Abre em tela cheia.
 */
const props = defineProps<{ chat: WaChatData; configured: boolean; channel: 'whatsapp' | 'app'; helpOpen: number | null; helpWaiting: number }>();
const channel = ref(props.channel);
function pick(c: 'whatsapp' | 'app') {
    channel.value = c;
    const url = new URL(window.location.href);
    if (c === 'app') url.searchParams.set('canal', 'app');
    else url.searchParams.delete('canal');
    url.searchParams.delete('conversa');
    window.history.replaceState(window.history.state, '', url);
}
</script>

<template>
    <Head title="Atendimento" />
    <SuperadminLayout title="Atendimento">
        <component :is="channel === 'app' ? HelpInbox : WaChat" v-bind="channel === 'app' ? { open: helpOpen } : { chat, configured }">
            <template #channel>
                <div class="flex gap-2 px-4 pt-3" role="group" aria-label="Canal">
                    <UiTogglePill :pressed="channel === 'whatsapp'" @click="pick('whatsapp')">WhatsApp</UiTogglePill>
                    <UiTogglePill :pressed="channel === 'app'" @click="pick('app')">
                        Chat do app<span v-if="helpWaiting" class="text-xs font-semibold text-warning-600 tabular-nums">{{ helpWaiting }}</span>
                    </UiTogglePill>
                </div>
            </template>
        </component>
    </SuperadminLayout>
</template>
