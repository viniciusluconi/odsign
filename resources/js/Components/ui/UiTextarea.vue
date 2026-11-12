<script setup lang="ts">
import { nextTick, onMounted, ref, useSlots, watch } from 'vue';
import UiField from './UiField.vue';

/**
 * Campo de texto longo. autoGrow: começa com `rows` linhas e cresce com o texto até `maxRows` (depois rola).
 * Slot `append`: ação embutida no canto inferior direito do campo (ex.: o botão de enviar do Chat).
 * pill: caixa arredondada, sem borda e com sombra, como a caixa de mensagem do WhatsApp (Chat do Superadmin).
 */
defineOptions({ inheritAttrs: false });
const props = defineProps<{ label?: string; error?: string | null; help?: string; required?: boolean; id?: string; counter?: number; rows?: number; autoGrow?: boolean; maxRows?: number; pill?: boolean }>();
const model = defineModel<string | null>();
const slots = useSlots();
const el = ref<HTMLTextAreaElement | null>(null);

function grow() {
    const t = el.value;
    if (!props.autoGrow || !t) return;
    const s = getComputedStyle(t);
    const border = parseFloat(s.borderTopWidth) + parseFloat(s.borderBottomWidth);
    const max = (parseFloat(s.lineHeight) || 24) * (props.maxRows ?? 6) + parseFloat(s.paddingTop) + parseFloat(s.paddingBottom) + border;
    t.style.height = 'auto';
    const wanted = t.scrollHeight + border;
    t.style.height = `${Math.min(wanted, max)}px`;
    t.style.overflowY = wanted > max ? 'auto' : 'hidden';
}
watch(model, () => nextTick(grow));
onMounted(grow);
defineExpose({ focus: () => el.value?.focus() });
</script>

<template>
    <UiField :label="label" :error="error" :help="help" :required="required" :for="id">
        <!-- Na pílula a sombra fica no invólucro: no campo ela tomaria o lugar do halo de foco. -->
        <div :class="pill ? 'relative rounded-3xl bg-white shadow-sm' : slots.append ? 'relative' : undefined">
            <textarea
                :id="id"
                ref="el"
                v-model="model"
                v-bind="$attrs"
                :rows="rows ?? 4"
                class="w-full border bg-white text-ink-900 placeholder:text-ink-500"
                :class="[
                    pill ? 'rounded-3xl py-[13px]' : 'rounded-sm py-2',
                    error ? 'border-danger-600' : pill ? 'border-transparent' : 'border-ink-500',
                    slots.append ? (pill ? 'block pr-14 pl-5' : 'block pr-12 pl-3') : pill ? 'px-5' : 'px-3',
                    autoGrow ? 'resize-none' : '',
                ]"
            />
            <div v-if="slots.append" class="absolute flex items-center" :class="pill ? 'right-2 bottom-2' : 'right-[5px] bottom-[5px]'"><slot name="append" /></div>
        </div>
        <p v-if="counter" class="ods-help text-right">{{ (model ?? '').length }}/{{ counter }}</p>
    </UiField>
</template>
