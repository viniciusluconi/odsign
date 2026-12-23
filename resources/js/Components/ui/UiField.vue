<script setup lang="ts">
/**
 * Moldura dos campos do kit, no desenho do Firebase (rótulo 13/20 em cima, em on-surface-variant; ajuda e erro 12/16 com
 * 4 px acima) (UiInput, UiSelect, UiTextarea, UiPhoneInput, UiAutocomplete): rótulo ligado ao campo pelo
 * `for`, o asterisco de obrigatório e, embaixo, o erro (no lugar da ajuda) ou a ajuda. Com `for`, o erro e a ajuda levam
 * os ids `<for>-error` e `<for>-help`, que o campo aponta em aria-describedby (`fieldDescription`). O slot `action` é
 * um botão de ícone pequeno na linha do rótulo, à direita, sem mudar a altura do campo. Use direto só para
 * um controle que o kit não tem, passando o mesmo `for` do controle.
 */
defineProps<{ label?: string; error?: string | null; help?: string; required?: boolean; for?: string }>();
</script>

<script lang="ts">
/** O aria-describedby do campo: o erro, se houver, ou a ajuda, mais o que já vier de fora. */
export function fieldDescription(id: string, error?: string | null, help?: string, extra?: unknown): string | undefined {
    const own = error ? `${id}-error` : help ? `${id}-help` : null;
    return [typeof extra === 'string' ? extra : null, own].filter(Boolean).join(' ') || undefined;
}
</script>

<template>
    <div class="ods-field-group">
        <label v-if="label" class="ods-label" :for="$props.for">{{ label }}<span v-if="required" class="text-danger-600" aria-hidden="true"> *</span></label>
        <div v-if="$slots.action" class="ods-field-action"><slot name="action" /></div>
        <slot />
        <p v-if="error" :id="$props.for ? `${$props.for}-error` : undefined" class="ods-error">{{ error }}</p>
        <p v-else-if="help" :id="$props.for ? `${$props.for}-help` : undefined" class="ods-help">{{ help }}</p>
    </div>
</template>
