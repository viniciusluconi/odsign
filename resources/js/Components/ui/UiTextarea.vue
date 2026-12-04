<script setup lang="ts">
import { computed, nextTick, onMounted, ref, useAttrs, useId, useSlots, watch } from 'vue';
import UiField, { fieldDescription } from './UiField.vue';

/**
 * Campo de texto longo. autoGrow: começa com `rows` linhas e cresce com o texto até `maxRows` (depois rola).
 * Slot `append`: ação embutida no canto inferior direito do campo (ex.: o botão de enviar do Chat); `prepend`, no canto
 * inferior esquerdo (ex.: anexos e emojis do Chat, até dois botões de 36 px).
 * pill: caixa arredondada sobre o contêiner, sem contorno até o foco, como a caixa de mensagem do WhatsApp (Chat do
 * Superadmin). Sem `pill`, o campo do Firebase (raio 4, contorno de 1 px, 2 px no primary com o foco).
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
        <div :class="slots.append || slots.prepend ? 'relative' : undefined">
            <textarea
                :id="fieldId"
                ref="el"
                v-model="model"
                v-bind="$attrs"
                :rows="rows ?? 4"
                :aria-required="required || undefined"
                :aria-invalid="error ? true : undefined"
                :aria-describedby="describedBy"
                class="ods-field block w-full"
                :class="[
                    { 'ods-field--pill': pill, 'resize-none': autoGrow },
                    pill ? 'py-3' : '',
                    slots.append ? (pill ? 'pr-14' : 'pr-12') : pill ? 'pr-5' : '',
                    slots.prepend ? (pill ? 'pl-24' : 'pl-20') : pill ? 'pl-5' : '',
                ]"
            />
            <div v-if="slots.prepend" class="absolute flex items-center gap-1" :class="pill ? 'bottom-2 left-2' : 'bottom-1 left-1'"><slot name="prepend" /></div>
            <div v-if="slots.append" class="absolute flex items-center" :class="pill ? 'right-2 bottom-2' : 'right-1 bottom-1'"><slot name="append" /></div>
        </div>
        <p v-if="counter" class="ods-help text-right tabular-nums"><span aria-hidden="true">{{ (model ?? '').length }}/{{ counter }}</span><span :id="`${fieldId}-limite`" class="sr-only">Até {{ counter }} caracteres.</span></p>
    </UiField>
</template>
