<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { Building2, Download, FileText, Plug, Send } from '@/icons';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';
import { formatDateTime } from '@/lib/format';

/**
 * Tela de consentimento de um aplicativo (OAuth 2.0): quem pede, em qual conta e com qual usuário ("Entrar com outra
 * conta"), o plano atual e o que ele permite, e as permissões em linguagem simples, com Permitir e Cancelar. Sempre
 * exibida, também para o aplicativo já conectado. Quem não pode autorizar (não administrador, conta parada, "acessar
 * como") vê a recusa e volta ao aplicativo. Permitir e Cancelar levam ao endereço do aplicativo (Inertia::location).
 */
type Usage = { used: number; limit: number | null };
const props = defineProps<{
    authorization: number;
    client: { name: string; logo_url: string | null; homepage_url: string | null; privacy_url: string | null; terms_url: string | null; host: string | null };
    account: { name: string } | null;
    user: { name: string; email: string; role: string; role_label: string };
    plan: { name: string; cycle: string; free: boolean; status: string; status_label: string; until: string | null; usage: Record<'envelopes' | 'users' | 'whatsapp' | 'sms', Usage> } | null;
    scopes: { key: string; label: string; description: string; icon: string }[];
    refusal: { code: string; title: string; message: string; link: { label: string; href: string } | null } | null;
    canSwitch: boolean;
}>();
const appName = computed(() => usePage().props.app?.name ?? 'ODSign');
const ICONS = { Building2, FileText, Send, Download } as const;
const iconFor = (name: string) => ICONS[name as keyof typeof ICONS] ?? Plug;

const busy = ref<'allow' | 'deny' | 'switch' | null>(null);
function decide(decision: 'allow' | 'deny') {
    router.post(route('oauth.decide'), { authorization: props.authorization, decision }, { onStart: () => (busy.value = decision), onFinish: () => (busy.value = null) });
}
function switchAccount() {
    router.post(route('oauth.switch'), { authorization: props.authorization }, { onStart: () => (busy.value = 'switch'), onFinish: () => (busy.value = null) });
}

const statusTone = computed(() => {
    const s = props.plan?.status;
    if (s === 'active' || s === 'free' || s === 'trial') return 'selo';
    if (s === 'canceled' || s === 'overdue' || s === 'free_ended') return 'warning';
    return 'danger';
});
const statusText = computed(() => {
    const p = props.plan;
    if (!p) return '';
    return p.until ? `${p.status_label} até ${formatDateTime(p.until)}` : p.status_label;
});
const quota = (u: Usage, unit: string, perMonth = true) =>
    u.limit === null ? `${unit} ilimitados` : u.limit === 0 ? `${unit} não incluídos` : `${u.used} de ${u.limit} ${unit.toLowerCase()}${perMonth ? ' no mês' : ''}`;
const usageLines = computed(() =>
    props.plan
        ? [
              { key: 'envelopes', text: quota(props.plan.usage.envelopes, 'Envelopes') },
              { key: 'whatsapp', text: quota(props.plan.usage.whatsapp, 'Envios por WhatsApp') },
              { key: 'sms', text: quota(props.plan.usage.sms, 'Envios por SMS') },
          ]
        : [],
);
</script>

<template>
    <Head :title="`Conectar o ${client.name}`" />
    <AuthLayout :title="`Conectar o ${client.name}`" :subtitle="`O ${client.name} quer acessar a sua conta do ${appName}.`">
        <div class="space-y-5">
            <!-- Quem pede -->
            <div class="flex items-center gap-3">
                <img v-if="client.logo_url" :src="client.logo_url" alt="" referrerpolicy="no-referrer" class="size-10 shrink-0 rounded-md object-contain" />
                <UiIconAvatar v-else :icon="Plug" size="md" />
                <div class="min-w-0">
                    <p class="truncate font-medium">{{ client.name }}</p>
                    <p v-if="client.host" class="truncate text-xs text-on-surface-variant">{{ client.host }}</p>
                </div>
            </div>

            <!-- Em qual conta e com qual usuário -->
            <div class="rounded-lg border border-outline-variant px-4 py-3 text-sm">
                <div class="flex items-start gap-3">
                    <UiIconAvatar :icon="Building2" size="sm" />
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-medium">{{ account?.name ?? '—' }}</p>
                        <p class="truncate text-on-surface-variant">{{ user.name }} · {{ user.email }}</p>
                        <p class="text-on-surface-variant">{{ user.role_label }}</p>
                    </div>
                </div>
                <p v-if="canSwitch" class="mt-2 border-t border-outline-variant pt-2 text-on-surface-variant">
                    Não é você?
                    <UiButton variant="link" :loading="busy === 'switch'" :disabled="busy !== null" @click="switchAccount">Entrar com outra conta</UiButton>
                </p>
            </div>

            <template v-if="refusal">
                <UiAlert tone="warning" :title="refusal.title">
                    <p class="mt-1">{{ refusal.message }}</p>
                </UiAlert>
                <div class="ods-auth-actions">
                    <UiButton v-if="refusal.link" variant="ghost" :href="refusal.link.href" external>{{ refusal.link.label }}</UiButton>
                    <UiButton variant="primary" :loading="busy === 'deny'" :disabled="busy !== null" @click="decide('deny')">Voltar ao {{ client.name }}</UiButton>
                </div>
            </template>

            <template v-else>
                <!-- Plano atual: o aplicativo passa a mostrar e respeitar o que ele permite -->
                <div v-if="plan" class="rounded-lg border border-outline-variant px-4 py-3 text-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="font-medium">Plano {{ plan.name }}</p>
                        <UiBadge :tone="statusTone">{{ statusText }}</UiBadge>
                    </div>
                    <ul class="mt-2 space-y-1 text-on-surface-variant">
                        <li v-for="line in usageLines" :key="line.key">{{ line.text }}</li>
                    </ul>
                </div>

                <div>
                    <p class="text-sm font-medium">O {{ client.name }} poderá:</p>
                    <ul class="mt-3 space-y-3">
                        <li v-for="s in scopes" :key="s.key" class="flex items-start gap-3 text-sm">
                            <component :is="iconFor(s.icon)" :size="20" class="shrink-0 text-on-surface-variant" />
                            <div>
                                <p class="font-medium">{{ s.label }}</p>
                                <p class="text-on-surface-variant">{{ s.description }}</p>
                            </div>
                        </li>
                    </ul>
                </div>

                <p class="text-xs text-on-surface-variant">
                    Tudo é feito em seu nome, com o seu perfil, e você pode desconectar quando quiser em Configurações › API e automações › Aplicativos conectados. O {{ client.name }} segue os próprios
                    <a v-if="client.terms_url" :href="client.terms_url" target="_blank" rel="noopener noreferrer" class="text-accent-600 hover:underline">termos de uso<span class="sr-only"> (abre em outra aba)</span></a><template v-else>termos de uso</template>
                    e
                    <a v-if="client.privacy_url" :href="client.privacy_url" target="_blank" rel="noopener noreferrer" class="text-accent-600 hover:underline">política de privacidade<span class="sr-only"> (abre em outra aba)</span></a><template v-else>política de privacidade</template>.
                </p>

                <div class="ods-auth-actions">
                    <UiButton variant="ghost" :loading="busy === 'deny'" :disabled="busy !== null" @click="decide('deny')">Cancelar</UiButton>
                    <UiButton variant="primary" :loading="busy === 'allow'" :disabled="busy !== null" @click="decide('allow')">Permitir</UiButton>
                </div>
            </template>
        </div>
    </AuthLayout>
</template>
