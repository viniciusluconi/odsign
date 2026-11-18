<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Archive, ArchiveRestore } from '@/icons';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';
import { formatDate, relativeTime } from '@/lib/format';
import { TONE_SOFT } from '@/lib/tones';
import { isSituationIcon, notificationIcon } from '@/lib/notificationIcons';
import { markRead, setArchived, toggleRead, type AppNotification } from '@/lib/notifications';

/**
 * Um aviso da central de notificações: ícone do tipo no círculo da cor da situação, título com quem agiu em negrito,
 * texto de apoio e há quanto tempo. A linha inteira abre o destino (e marca como lida); à direita, a bolinha liga e
 * desliga "não lida" e o arquivo tira da caixa de entrada. readonly: "acessar como" (só leitura).
 */
const props = defineProps<{ notification: AppNotification; compact?: boolean; readonly?: boolean; showCategory?: boolean }>();
const emit = defineEmits<{ navigate: [] }>();

const n = computed(() => props.notification);
const icon = computed(() => notificationIcon(n.value.icon));
// Quem agiu em negrito no começo do título (o texto vem pronto do servidor, sem HTML).
const lead = computed(() => (n.value.actor && n.value.title.startsWith(n.value.actor) ? n.value.actor : null));
const rest = computed(() => (lead.value ? n.value.title.slice(lead.value.length) : n.value.title));
const linkIs = computed(() => (!n.value.url ? 'span' : n.value.external ? 'a' : Link));

function open() {
    if (!props.readonly) void markRead(n.value);
    if (n.value.url) emit('navigate');
}
</script>

<template>
    <li class="group relative flex gap-3 px-4 py-3 transition-colors hover:bg-ink-050" :class="{ 'bg-accent-100/40': !n.read }">
        <UiIconAvatar :icon="icon" :tone="n.tone in TONE_SOFT ? n.tone : 'neutral'" :filled="isSituationIcon(n.icon)" />
        <div class="min-w-0 flex-1">
            <component
                :is="linkIs"
                :href="n.url ?? undefined"
                class="block text-sm leading-5 break-words after:absolute after:inset-0 after:content-['']"
                :class="n.read ? 'text-ink-700' : 'font-medium text-ink-900'"
                @click="open"
            >
                <span v-if="!n.read" class="sr-only">Não lida: </span><strong v-if="lead" class="font-semibold text-ink-900">{{ lead }}</strong>{{ rest }}
            </component>
            <p v-if="n.body" class="mt-0.5 text-sm leading-5 break-words text-ink-700" :class="{ 'line-clamp-2': compact }">{{ n.body }}</p>
            <p class="mt-1 text-xs leading-4 text-ink-700">
                <time :datetime="n.created_at ?? undefined" class="relative z-10" v-tooltip="formatDate(n.created_at)">{{ relativeTime(n.created_at) }}</time>
                <template v-if="showCategory && n.category_label"> · {{ n.category_label }}</template>
            </p>
        </div>
        <!-- Na tela de toque (sem passar o mouse), os botões ficam sempre à vista e um pouco maiores, para o dedo acertar. -->
        <div v-if="!readonly" class="relative z-10 -mr-1.5 flex shrink-0 items-start gap-0.5">
            <button
                type="button"
                class="flex h-[26px] w-[26px] items-center justify-center rounded-sm hover:bg-ink-100 [@media(hover:none)]:h-8 [@media(hover:none)]:w-8"
                :aria-label="n.read ? 'Marcar como não lida' : 'Marcar como lida'"
                v-tooltip="n.read ? 'Marcar como não lida' : 'Marcar como lida'"
                @click="toggleRead(n)"
            >
                <span
                    class="h-2.5 w-2.5 rounded-full transition-opacity"
                    :class="n.read ? 'border-[1.5px] border-ink-500 opacity-0 group-focus-within:opacity-100 group-hover:opacity-100 [@media(hover:none)]:opacity-100' : 'bg-accent-600'"
                />
            </button>
            <button
                type="button"
                class="flex h-[26px] w-[26px] items-center justify-center rounded-sm text-ink-700 opacity-0 transition-opacity group-focus-within:opacity-100 group-hover:opacity-100 hover:bg-ink-100 hover:text-ink-900 [@media(hover:none)]:h-8 [@media(hover:none)]:w-8 [@media(hover:none)]:opacity-100"
                :aria-label="n.archived ? 'Devolver à caixa de entrada' : 'Arquivar'"
                v-tooltip="n.archived ? 'Devolver à caixa de entrada' : 'Arquivar'"
                @click="setArchived(n, !n.archived)"
            >
                <component :is="n.archived ? ArchiveRestore : Archive" :size="18" />
            </button>
        </div>
        <span v-else-if="!n.read" class="mt-2 h-2.5 w-2.5 shrink-0 rounded-full bg-accent-600" aria-hidden="true" />
    </li>
</template>
