<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import SettingsLayout from '@/Layouts/SettingsLayout.vue';
import UiTabs from '@/Components/ui/UiTabs.vue';
import ApiTokens from '@/Components/Settings/ApiTokens.vue';
import ApiWebhooks from '@/Components/Settings/ApiWebhooks.vue';
import type { ApiDocs, ApiToken, WebhookEvent, WebhookRow } from '@/Components/Settings/types';

/**
 * Configurações › API (administradores): abas Tokens (acesso à API REST) e Webhooks (avisos de saída, só com a
 * funcionalidade no plano). A aba fica no endereço (`?tab=webhooks`), para voltar a ela depois de salvar e nos links.
 */
const props = defineProps<{
    tab: 'tokens' | 'webhooks';
    apiUrl: string;
    tokens: ApiToken[];
    newToken: string | null;
    webhooks: WebhookRow[] | null;
    events: WebhookEvent[];
    newSecret: string | null;
    webhookTimeout: number;
    docs: ApiDocs | null;
}>();
const appName = computed(() => usePage().props.app.name);

const tab = ref<string>(props.webhooks ? props.tab : 'tokens');
watch(tab, (t) => {
    const url = new URL(window.location.href);
    if (t === 'tokens') url.searchParams.delete('tab');
    else url.searchParams.set('tab', t);
    window.history.replaceState(window.history.state, '', url);
});
const tabs = computed(() => [
    { key: 'tokens', label: 'Tokens', count: props.tokens.length },
    ...(props.webhooks ? [{ key: 'webhooks', label: 'Webhooks', count: props.webhooks.length }] : []),
]);
</script>

<template>
    <Head title="API" />
    <SettingsLayout title="API" width="max-w-6xl">
        <div class="max-w-6xl">
            <p class="-mt-2 mb-6 max-w-3xl text-sm text-ink-700">
                Conecte o {{ appName }} aos sistemas da sua empresa: com os tokens, eles usam a API REST para criar, enviar e acompanhar envelopes<template v-if="webhooks">; com os webhooks, são avisados na hora do que acontece com cada envelope</template>.
            </p>
            <UiTabs v-if="tabs.length > 1" v-model="tab" :tabs="tabs" class="mb-6" />
            <section v-show="tab === 'tokens'" aria-label="Tokens">
                <ApiTokens :tokens="tokens" :new-token="newToken" :api-url="apiUrl" :docs="docs" />
            </section>
            <section v-if="webhooks" v-show="tab === 'webhooks'" aria-label="Webhooks">
                <ApiWebhooks :webhooks="webhooks" :events="events" :new-secret="newSecret" :timeout="webhookTimeout" :docs="docs" />
            </section>
        </div>
    </SettingsLayout>
</template>
