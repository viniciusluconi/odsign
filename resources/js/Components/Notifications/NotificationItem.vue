<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Mail, MailCheck, Trash2 } from '@/icons';
import { formatDate, relativeTime } from '@/lib/format';
import { notificationIcon } from '@/lib/notificationIcons';
import { markRead, toggleRead, type AppNotification } from '@/lib/notifications';

/**
 * Um aviso da central de notificações: o ícone do tipo no círculo (na cor cheia da situação enquanto não lido), a
 * categoria e há quanto tempo, o título, o texto de apoio e os botões de ícone que marcam como lida ou não lida e excluem
 * de vez (quem confirma é a lista). Na folha do sino (`compact`), é o cartão dos alertas do Firebase; na página, a linha da lista do
 * M3. A área toda abre o destino e marca como lida. `readonly`: "acessar como" (só leitura).
 */
const props = defineProps<{ notification: AppNotification; compact?: boolean; readonly?: boolean }>();
const emit = defineEmits<{ navigate: []; remove: [] }>();

const n = computed(() => props.notification);
const linkIs = computed(() => (!n.value.url ? 'span' : n.value.external ? 'a' : Link));
const readLabel = computed(() => (n.value.read ? 'Marcar como não lida' : 'Marcar como lida'));

function open() {
    if (!props.readonly) void markRead(n.value);
    if (n.value.url) emit('navigate');
}
</script>

<template>
    <li class="ods-notice" :class="{ 'ods-notice--card': compact }" :data-unread="!n.read">
        <span class="ods-notice-icon" :data-tone="n.tone" aria-hidden="true"><component :is="notificationIcon(n.icon)" :size="compact ? 20 : 24" /></span>
        <p class="ods-notice-meta">
            <span v-if="n.category_label" class="ods-notice-category">{{ n.category_label }}</span>
            <time :datetime="n.created_at ?? undefined" v-tooltip="formatDate(n.created_at)">{{ relativeTime(n.created_at) }}</time>
        </p>
        <div class="ods-notice-text">
            <component :is="linkIs" :href="n.url ?? undefined" class="ods-notice-title" @click="open"><span v-if="!n.read" class="sr-only">Não lida: </span>{{ n.title }}</component>
            <p v-if="n.body" class="ods-notice-body">{{ n.body }}</p>
        </div>
        <div v-if="!readonly" class="ods-notice-actions">
            <button type="button" class="ods-icon-button" :aria-label="readLabel" v-tooltip="readLabel" @click="toggleRead(n)"><component :is="n.read ? Mail : MailCheck" :size="20" /></button>
            <button type="button" class="ods-icon-button" aria-label="Excluir" v-tooltip="'Excluir'" @click="emit('remove')"><Trash2 :size="20" /></button>
        </div>
    </li>
</template>
