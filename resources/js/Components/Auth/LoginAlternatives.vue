<script setup lang="ts">
import { MessageSquareText } from '@/icons';
import GoogleIcon from '@/Components/icons/GoogleIcon.vue';
import UiButton from '@/Components/ui/UiButton.vue';

/**
 * Outras formas de entrar, abaixo do formulário de e-mail e senha: Continuar com o Google (página inteira, ida ao
 * Google) e, no login, Receber código por SMS (usa o e-mail digitado). Cada uma só aparece quando está disponível.
 */
const props = withDefaults(defineProps<{ google?: boolean; sms?: boolean; googleHref?: string; size?: 'md' | 'lg'; smsLoading?: boolean }>(), { size: 'md', googleHref: undefined });
const emit = defineEmits<{ sms: [] }>();
const href = () => props.googleHref ?? route('google.redirect');
</script>

<template>
    <div v-if="google || sms" class="space-y-3">
        <div class="flex items-center gap-3 text-xs text-ink-700" aria-hidden="true"><span class="h-px flex-1 bg-ink-100" />ou<span class="h-px flex-1 bg-ink-100" /></div>
        <UiButton v-if="google" variant="secondary" :size="size" block external :href="href()"><GoogleIcon :size="20" />Continuar com o Google</UiButton>
        <UiButton v-if="sms" variant="secondary" :size="size" block :loading="smsLoading" @click="emit('sms')"><MessageSquareText v-if="!smsLoading" :size="20" />Receber código por SMS</UiButton>
    </div>
</template>
