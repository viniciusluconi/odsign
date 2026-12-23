<script setup lang="ts">
import { computed, watch } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import SettingsLayout from '@/Layouts/SettingsLayout.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';
import type { NotificationTone } from '@/lib/notifications';
import { notificationIcon } from '@/lib/notificationIcons';

/**
 * Configurações › Preferências de notificação (a caixa de entrada é o sino do cabeçalho e a página Notificações): por
 * tipo, "No app" (o sino) e, quando o aviso também sai por e-mail para o remetente, "Por e-mail" (é o único controle do
 * e-mail de abertura do documento). Avisos obrigatórios ficam ligados; cada pessoa só vê os tipos que valem para o papel dela.
 */
interface TypePref {
    key: string;
    label: string;
    description: string;
    icon: string;
    tone: NotificationTone;
    locked: boolean;
    app: boolean;
    email: boolean | null;
}
const props = defineProps<{ groups: { key: string; label: string; description: string; types: TypePref[] }[]; impersonating: boolean }>();


const all = computed(() => props.groups.flatMap((g) => g.types));
// Quem não envia envelopes (Visualizador) não vê o texto sobre os destinatários.
const sendsEnvelopes = computed(() => props.groups.some((g) => g.key === 'envelopes'));
const form = useForm({
    app: Object.fromEntries(all.value.map((t) => [t.key, t.app])) as Record<string, boolean>,
    email: Object.fromEntries(all.value.filter((t) => t.email !== null).map((t) => [t.key, !!t.email])) as Record<string, boolean>,
});

// Salva a cada mudança (sem botão no fim da página): uma gravação por vez, e a mudança feita durante uma gravação sai logo
// depois dela, com o estado final de todas as preferências. A que não foi salva (sem internet) volta: a chave nunca mostra o
// que não está guardado.
const now = () => ({ app: { ...form.app }, email: { ...form.email } });
let saved = now();
let again = false;
function save() {
    if (form.processing) {
        again = true;
        return;
    }
    const sent = now();
    if (JSON.stringify(sent) === JSON.stringify(saved)) return;
    let ok = false;
    form.put(route('settings.notifications.update'), {
        preserveScroll: true,
        onSuccess: () => {
            ok = true;
            saved = sent;
        },
        onFinish: () => {
            const next = again;
            again = false;
            if (!ok) Object.assign(form, { app: { ...saved.app }, email: { ...saved.email } });
            else if (next) save();
        },
    });
}
watch(() => [form.app, form.email], save, { deep: true });
</script>

<template>
    <Head title="Preferências de notificação" />
    <SettingsLayout title="Preferências de notificação">
        <template #actions>
            <UiButton variant="ghost" :href="route('notifications.index')">Ver notificações</UiButton>
        </template>
        <template #description>
            As notificações chegam no sino do cabeçalho. Aqui você escolhe o que aparece nele e o que também chega por e-mail. Cada mudança é salva na hora e vale só para você.
            <template v-if="sendsEnvelopes">Os destinatários dos seus envelopes continuam recebendo os convites e avisos de sempre.</template>
        </template>
        <div class="grid grid-cols-1 gap-6">
            <UiAlert v-if="impersonating" tone="warning">As preferências são da própria pessoa: no "acessar como" elas não podem ser alteradas.</UiAlert>
            <UiCard v-for="g in groups" :key="g.key" :title="g.label" :description="g.description" :padded="false">
                <!-- O cabeçalho das colunas, como o das tabelas (32 px, 12/16 500). -->
                <div class="hidden min-h-8 grid-cols-[1fr_96px_96px] items-center gap-4 border-b border-outline-variant px-6 text-xs font-medium text-on-surface-variant sm:grid">
                    <span>Notificação</span>
                    <span class="text-center">No app</span>
                    <span class="text-center">Por e-mail</span>
                </div>
                <ul class="divide-y divide-outline-variant">
                    <li v-for="t in g.types" :key="t.key" class="relative grid min-h-14 grid-cols-1 gap-y-3 px-4 py-3.5 sm:grid-cols-[1fr_96px_96px] sm:items-center sm:gap-x-4 sm:px-6">
                        <div class="flex min-w-0 items-start gap-3">
                            <!-- O mesmo ícone do aviso no sino, no círculo cinza-claro padrão (12/12/2026, sem a cor do tipo). -->
                            <UiIconAvatar :icon="notificationIcon(t.icon)" tone="neutral" />
                            <span class="min-w-0">
                                <span class="block text-sm font-medium text-on-surface">{{ t.label }}</span>
                                <span class="block text-xs leading-4 text-on-surface-variant">{{ t.description }}</span>
                            </span>
                        </div>
                        <!-- No celular, as duas chaves na mesma linha ou, com o texto maior, uma embaixo da outra. -->
                        <div class="flex flex-wrap items-center gap-x-6 gap-y-3 pl-13 sm:contents">
                            <div class="flex items-center sm:justify-center">
                                <UiTooltip :text="t.locked ? 'Aviso obrigatório: não pode ser desligado no app.' : null">
                                    <UiSwitch v-model="form.app[t.key]" class="sm:gap-0" :disabled="t.locked || impersonating">
                                        <span class="whitespace-nowrap sm:sr-only">No app</span><span class="sr-only">: {{ t.label }}</span>
                                    </UiSwitch>
                                </UiTooltip>
                            </div>
                            <div class="items-center sm:flex sm:justify-center" :class="t.email === null ? 'hidden' : 'flex'">
                                <UiSwitch v-if="t.email !== null" v-model="form.email[t.key]" class="sm:gap-0" :disabled="impersonating">
                                    <span class="whitespace-nowrap sm:sr-only">Por e-mail</span><span class="sr-only">: {{ t.label }}</span>
                                </UiSwitch>
                                <span v-else class="hidden text-sm text-on-surface-variant sm:inline" aria-hidden="true">—</span>
                            </div>
                        </div>
                    </li>
                </ul>
            </UiCard>
            <p class="text-xs text-on-surface-variant">As notificações ficam no sino por 90 dias.</p>
        </div>
    </SettingsLayout>
</template>
