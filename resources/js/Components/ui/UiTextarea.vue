<script setup lang="ts">
import { computed, nextTick, onMounted, ref, useAttrs, useId, useSlots, watch } from 'vue';
import UiField, { fieldDescription } from './UiField.vue';

/**
 * Campo de texto longo. autoGrow: começa com `rows` linhas e cresce com o texto até `maxRows` (depois rola).
 * Slot `append`: ação embutida no canto inferior direito do campo (ex.: o botão de enviar do Chat); `prepend`, no canto
 * inferior esquerdo (ex.: anexos e emojis do Chat, até dois botões de 36 px).
 * pill: caixa arredondada, sem borda e com sombra, como a caixa de mensagem do WhatsApp (Chat do Superadmin).
 * Sem `id`, um é gerado, para o rótulo, a ajuda e o erro ficarem ligados ao campo.
 */
defineOptions({ inheritAttrs: false });
const props = defineProps<{ label?: string; error?: string | null; help?: string; required?: boolean; id?: string; counter?: number; rows?: number; autoGrow?: boolean; maxRows?: number; pill?: boolean }>();
const model = defineModel<string | null>();
const slots = useSlots();
const attrs = useAttrs();
const uid = useId();
const fieldId = computed(() => props.id ?? `campo-${uid}`);
// Com `counter`, o limite também vai para a descrição do campo ("Até 500 caracteres."): a contagem "12/500" é só visual.
const describedBy = computed(() => [fieldDescription(fieldId.value, props.error, props.help, attrs['aria-describedby']), props.counter ? `${fieldId.value}-limite` : null].filter(Boolean).join(' ') || undefined);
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
defineExpose({ focus: () => el.value?.focus(), el });
</script>

<template>
    <UiField :label="label" :error="error" :help="help" :required="required" :for="fieldId">
        <!-- Na pílula a sombra fica no invólucro: no campo ela tomaria o lugar do halo de foco. -->
        <div :class="pill ? 'relative rounded-3xl bg-surface shadow-sm' : slots.append || slots.prepend ? 'relative' : undefined">
            <textarea
                :id="fieldId"
                ref="el"
                v-model="model"
                v-bind="$attrs"
                :rows="rows ?? 4"
                :aria-required="required || undefined"
                :aria-invalid="error ? true : undefined"
                :aria-describedby="describedBy"
                class="ods-field w-full border bg-surface text-ink-900"
                :class="[
                    pill ? 'rounded-3xl py-[13px]' : 'rounded-md py-2',
                    error ? 'border-danger-600' : pill ? 'border-transparent' : 'border-control-edge',
                    slots.append ? (pill ? 'block pr-14' : 'block pr-12') : pill ? 'pr-5' : 'pr-3',
                    slots.prepend ? (pill ? 'pl-[5.75rem]' : 'pl-20') : pill ? 'pl-5' : 'pl-3',
                    autoGrow ? 'resize-none' : '',
                ]"
            />
            <div v-if="slots.prepend" class="absolute flex items-center gap-1" :class="pill ? 'bottom-2 left-2' : 'bottom-[5px] left-[5px]'"><slot name="prepend" /></div>
            <div v-if="slots.append" class="absolute flex items-center" :class="pill ? 'right-2 bottom-2' : 'right-[5px] bottom-[5px]'"><slot name="append" /></div>
        </div>
        <p v-if="counter" class="ods-help text-right tabular-nums"><span aria-hidden="true">{{ (model ?? '').length }}/{{ counter }}</span><span :id="`${fieldId}-limite`" class="sr-only">Até {{ counter }} caracteres.</span></p>
    </UiField>
</template>
