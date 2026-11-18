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
import { isSituationIcon, notificationIcon } from '@/lib/notificationIcons';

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
// depois dela, com o estado final de todas as preferências.
let again = false;
function save() {
    if (form.processing) {
        again = true;
        return;
    }
    form.put(route('settings.notifications.update'), {
        preserveScroll: true,
        onFinish: () => {
            if (!again) return;
            again = false;
            save();
        },
    });
}
watch(() => [form.app, form.email], save, { deep: true });
</script>

<template>
    <Head title="Preferências de notificação" />
    <SettingsLayout title="Preferências de notificação" width="max-w-4xl">
        <template #actions>
            <UiButton variant="ghost" :href="route('notifications.index')">Ver notificações</UiButton>
        </template>
        <template #description>
            As notificações chegam no sino do cabeçalho. Aqui você escolhe o que aparece nele e o que também chega por e-mail. Cada mudança é salva na hora e vale só para você.
            <template v-if="sendsEnvelopes">Os destinatários dos seus envelopes continuam recebendo os convites e avisos de sempre.</template>
        </template>
        <div class="grid max-w-4xl grid-cols-1 gap-6">
            <UiAlert v-if="impersonating" tone="warning">As preferências são da própria pessoa: no "acessar como" elas não podem ser alteradas.</UiAlert>
            <UiCard v-for="g in groups" :key="g.key" :title="g.label" :description="g.description" :padded="false">
                <div class="hidden grid-cols-[1fr_96px_96px] gap-4 border-b border-ink-100 px-5 pt-3 pb-2 text-xs font-semibold text-ink-700 sm:grid">
                    <span>Notificação</span>
                    <span class="text-center">No app</span>
                    <span class="text-center">Por e-mail</span>
                </div>
                <ul class="divide-y divide-linha-tabela">
                    <li v-for="t in g.types" :key="t.key" class="relative grid grid-cols-2 gap-x-4 gap-y-3 px-4 py-3.5 sm:grid-cols-[1fr_96px_96px] sm:items-center sm:px-5">
                        <div class="col-span-2 flex min-w-0 items-start gap-3 sm:col-span-1">
                            <!-- O mesmo ícone e a mesma cor do aviso no sino (UiIconAvatar md, como na lista). -->
                            <UiIconAvatar :icon="notificationIcon(t.icon)" :tone="t.tone" :filled="isSituationIcon(t.icon)" />
                            <span class="min-w-0">
                                <span class="block text-sm font-medium text-ink-900">{{ t.label }}</span>
                                <span class="block text-xs leading-4 text-ink-700">{{ t.description }}</span>
                            </span>
                        </div>
                        <div class="flex items-center gap-2 pl-13 sm:justify-center sm:pl-0">
                            <UiTooltip :text="t.locked ? 'Aviso obrigatório: não pode ser desligado no app.' : null">
                                <UiSwitch v-model="form.app[t.key]" :disabled="t.locked || impersonating">
                                    <span class="sm:sr-only">No app</span><span class="sr-only">: {{ t.label }}</span>
                                </UiSwitch>
                            </UiTooltip>
                        </div>
                        <div class="items-center gap-2 sm:flex sm:justify-center" :class="t.email === null ? 'hidden' : 'flex'">
                            <template v-if="t.email !== null">
                                <UiSwitch v-model="form.email[t.key]" :disabled="impersonating">
                                    <span class="sm:sr-only">Por e-mail</span><span class="sr-only">: {{ t.label }}</span>
                                </UiSwitch>
                            </template>
                            <span v-else class="hidden text-sm text-ink-500 sm:inline" aria-hidden="true">—</span>
                        </div>
                    </li>
                </ul>
            </UiCard>
            <p class="text-xs text-ink-700">As notificações ficam no sino por 90 dias.</p>
        </div>
    </SettingsLayout>
</template>
