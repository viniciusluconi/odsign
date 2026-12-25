<script setup lang="ts">
import { nextTick, onMounted, watch } from 'vue';
import { scrollToElement } from '@/lib/scroll';
import SmsProviderCard from './SmsProviderCard.vue';
import type { SmsProvider } from './types';

/**
 * Aba Conexão do SMS: as credenciais, o teste e o webhook de cada provedor, na ordem de envio.
 * `focus`: o provedor pedido pelo Configurar da Visão geral, que a tela rola até mostrar.
 */
const props = defineProps<{ providers: SmsProvider[]; focus?: string | null }>();

function reveal() {
    if (!props.focus) return;
    nextTick(() => scrollToElement(document.getElementById(`sms-conexao-${props.focus}`), 'start'));
}
onMounted(reveal);
watch(() => props.focus, reveal);
</script>

<template>
    <div class="space-y-6">
        <div v-for="p in providers" :id="`sms-conexao-${p.key}`" :key="p.key" class="scroll-mt-20">
            <SmsProviderCard :provider="p" :other="providers.find((x) => x.key !== p.key) ?? null" />
        </div>
    </div>
</template>
