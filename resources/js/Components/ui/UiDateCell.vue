<script setup lang="ts">
import { computed } from 'vue';
import { formatDate, formatTime } from '@/lib/format';

/**
 * Data e hora numa célula de tabela (Última alteração, Data): a data em cima e, embaixo, a hora em 12 px on-surface-variant, num
 * `<time>` com o instante completo. No lugar da cópia `formatDate(x, false)<br>hora` com o `split('| ')`. A célula
 * (`<td>`) continua de quem usa (as classes de coluna escondida e o `whitespace-nowrap`). Sem data, "—".
 */
const props = defineProps<{ value: string | null | undefined }>();
const valid = computed(() => !!props.value && !Number.isNaN(new Date(props.value).getTime()));
</script>

<template>
    <time v-if="valid" :datetime="value!" class="block tabular-nums">
        {{ formatDate(value, false) }}<span class="block text-xs text-on-surface-variant">{{ formatTime(value!) }}</span>
    </time>
    <span v-else class="text-on-surface-variant">—</span>
</template>
