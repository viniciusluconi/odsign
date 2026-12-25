<script setup lang="ts">
import { nextTick, onMounted, watch } from 'vue';
import { scrollToElement } from '@/lib/scroll';
import SmsProviderCard from './SmsProviderCard.vue';
import type { SmsProvider } from './types';

/**
 * Aba Conexão do SMS: as credenciais, o teste e o webhook de cada provedor, na ordem de envio, e a Comtele, a reserva
 * dos códigos da conta. `focus`: o provedor pedido pelo Configurar da Visão geral, que a tela rola até mostrar.
 */
const props = defineProps<{ providers: SmsProvider[]; comtele: SmsProvider; focus?: string | null }>();

function reveal() {
    if (!props.focus) return;
    nextTick(() => scrollToElement(document.getElementById(`sms-conexao-${props.focus}`), 'start'));
}
onMounted(reveal);
watch(() => props.focus, reveal);
</script>

<template>
    <!-- Duas colunas só do xl: no lg, com o menu lateral aberto, cada formulário ficaria espremido. -->
    <div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-2">
        <div v-for="p in providers" :id="`sms-conexao-${p.key}`" :key="p.key" class="scroll-mt-20">
            <SmsProviderCard :provider="p" :other="providers.find((x) => x.key !== p.key) ?? null" />
        </div>
        <div id="sms-conexao-comtele" class="scroll-mt-20">
            <SmsProviderCard :provider="comtele" :other="null" />
        </div>
    </div>
</template>
