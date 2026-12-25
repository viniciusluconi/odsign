<script setup lang="ts">
import { nextTick, onMounted, watch } from 'vue';
import { scrollToElement } from '@/lib/scroll';
import SmsProviderCard from './SmsProviderCard.vue';
import FirebaseSmsCard from './FirebaseSmsCard.vue';
import type { FirebaseSms, SmsProvider } from './types';

/**
 * Aba Conexão do SMS: as credenciais, o teste e o webhook de cada provedor, na ordem de envio, e os dois caminhos dos códigos
 * da conta (Comtele ou Firebase, pelo PHONE_OTP_PROVIDER do .env). `focus`: o provedor pedido pelo Configurar da Visão geral,
 * que a tela rola até mostrar.
 */
const props = defineProps<{ providers: SmsProvider[]; comtele: SmsProvider; firebase: FirebaseSms; focus?: string | null }>();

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
        <div id="sms-conexao-firebase" class="scroll-mt-20">
            <FirebaseSmsCard :firebase="firebase" :replaced="comtele.enabled" />
        </div>
    </div>
</template>
