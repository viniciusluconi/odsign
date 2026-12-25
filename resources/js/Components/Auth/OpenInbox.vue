<script setup lang="ts">
import { computed } from 'vue';
import { ExternalLink } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';

/**
 * Atalho para a caixa de entrada de quem espera um código por e-mail, em outra aba, quando o endereço é de um serviço conhecido.
 * No Gmail, já com a busca pelo nosso e-mail, que acha também o que caiu no spam. No toque ele some: o aviso do app de e-mail
 * já mostra o código.
 */
const props = defineProps<{ email: string | null }>();
const INBOXES = [
    { of: /@(gmail|googlemail)\.com$/i, name: 'Gmail', url: 'https://mail.google.com/mail/u/0/#search/from%3Aodsign+in%3Aanywhere+newer_than%3A1d' },
    { of: /@(outlook|hotmail|live|msn)\.[a-z.]+$/i, name: 'Outlook', url: 'https://outlook.live.com/mail/0/' },
    { of: /@(yahoo|ymail)\.[a-z.]+$/i, name: 'Yahoo Mail', url: 'https://mail.yahoo.com/' },
    { of: /@(icloud|me|mac)\.com$/i, name: 'iCloud', url: 'https://www.icloud.com/mail/' },
];
const inbox = computed(() => INBOXES.find((i) => i.of.test(props.email ?? '')));
</script>

<template>
    <UiButton v-if="inbox" variant="secondary" block external :href="inbox.url" target="_blank" rel="noopener" class="[@media(hover:none)]:hidden">
        Abrir o {{ inbox.name }}<ExternalLink :size="18" aria-hidden="true" /><span class="sr-only">(abre em outra aba)</span>
    </UiButton>
</template>
