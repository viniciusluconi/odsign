<script setup lang="ts">
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { RotateCcw } from '@/icons';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiChip from '@/Components/ui/UiChip.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiTextarea from '@/Components/ui/UiTextarea.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import TestSend from '../TestSend.vue';
import { asciiSms, measureSms, renderSms, smsVariables } from '@/lib/sms';
import type { SmsAction, SmsVariable } from './types';

/**
 * Configuração de uma ação de SMS: liga/desliga, texto com variáveis (clique para inserir), prévia com os valores
 * de exemplo, tamanho e partes (como os provedores cobram), aviso do limite do provedor principal (SMS Mais sem
 * SMS longo: 160 caracteres) e envio de teste para um celular. Nos códigos da conta, a última linha entra sozinha.
 */
const props = defineProps<{ action: SmsAction | null; variables: SmsVariable[]; examples: Record<string, string>; stripAccents: boolean; limit?: { label: string; max: number; fallback: string | null } | null }>();
const open = defineModel<boolean>('open', { default: false });

const form = useForm({ active: false, body: '', required: false });
const test = useForm({ phone: '' });
/** {{variavel}} montado aqui: chaves duplas soltas no template conflitam com a interpolação do Vue. */
const tag = (k: string) => `${'{'.repeat(2)}${k}${'}'.repeat(2)}`;
watch(
    () => props.action,
    (a) => {
        if (!a) return;
        form.defaults({ active: a.active, body: a.text, required: !!a.required_option });
        form.reset();
        form.clearErrors();
        test.clearErrors();
    },
    { immediate: true },
);

/** O que falta para a ação enviar; a ação desligada já aparece no interruptor. */
const issues = computed(() => (props.action?.issues ?? []).filter((i) => i !== 'Ação desligada.'));
const offered = computed(() => props.variables.filter((v) => props.action?.variables.includes(v.key)));
const preview = computed(() => {
    const a = props.action;
    if (!a) return '';
    const text = renderSms(`${form.body.trim() || a.default}\n${a.last_line}`, { ...props.examples, minutos: a.minutes });
    return props.stripAccents && !a.keeps_accents ? asciiSms(text) : text;
});
const size = computed(() => measureSms(preview.value));
const overLimit = computed(() => !!props.limit && !props.action?.max_chars && [...preview.value].length > props.limit.max);
/** Caracteres a tirar do código da conta, que precisa caber num SMS só. */
const excess = computed(() => (props.action?.max_chars ? Math.max(0, [...preview.value].length - props.action.max_chars) : 0));
const used = computed(() => smsVariables(form.body));
const missing = computed(() => (props.action?.required ?? []).filter((v) => !used.value.includes(v)));
const unknown = computed(() => used.value.filter((v) => !props.action?.variables.includes(v)));
const isDefault = computed(() => form.body.trim() === props.action?.default.trim());
/** Por que o Salvar está desabilitado (UiTooltip): o mesmo que os erros embaixo do texto dizem. */
const saveHint = computed(() =>
    unknown.value.length
        ? `Tire do texto ${unknown.value.map(tag).join(', ')}: esta ação não oferece.`
        : form.active && missing.value.length
          ? `Inclua no texto ${missing.value.map(tag).join(', ')}.`
          : excess.value
            ? `Tire ${excess.value} caracteres do texto.`
            : null,
);

function insert(key: string) {
    const el = document.getElementById('sms-body') as HTMLTextAreaElement | null;
    const token = tag(key);
    if (!el) {
        form.body += token;
        return;
    }
    const start = el.selectionStart ?? form.body.length;
    const end = el.selectionEnd ?? start;
    form.body = form.body.slice(0, start) + token + form.body.slice(end);
    requestAnimationFrame(() => {
        el.focus();
        el.setSelectionRange(start + token.length, start + token.length);
    });
}
function save() {
    if (!props.action) return;
    form.transform((d) => ({ ...d, body: d.body.trim() === props.action!.default.trim() ? null : d.body })).put(route('superadmin.sms.actions.update', props.action.key), { preserveScroll: true, onSuccess: () => (open.value = false) });
}
function sendTest() {
    if (!props.action) return;
    test.post(route('superadmin.sms.actions.test', props.action.key), { preserveScroll: true });
}
</script>

<template>
    <UiDrawer v-model:open="open" :title="action ? `SMS · ${action.label}` : 'SMS'" wide>
        <div v-if="action" class="space-y-6">
            <p class="text-sm text-on-surface-variant">{{ action.description }}</p>
            <UiAlert v-if="issues.length" tone="warning">
                <template v-if="issues.length === 1">{{ issues[0] }}</template>
                <ul v-else class="list-disc space-y-0.5 pl-4">
                    <li v-for="i in issues" :key="i">{{ i }}</li>
                </ul>
            </UiAlert>
            <UiSwitch v-model="form.active" label="Ação ligada" :description="action.fallback ? `Desligada, usa o texto de &quot;${action.fallback}&quot;.` : 'Desligada, nada é enviado por SMS nesta ação.'" />
            <UiSwitch v-if="action.key === 'phone_verification'" v-model="form.required" label="Exigir antes de liberar o app" description="Usuários sem celular confirmado passam pela confirmação (WhatsApp ou SMS) no próximo acesso. Superadmins e o acessar como não são bloqueados." />

            <div>
                <UiTextarea id="sms-body" v-model="form.body" label="Texto" :rows="5" :counter="640" :error="form.errors.body" />
                <!-- As variáveis em chips: o clique põe no texto, e as que já estão nele ficam no contêiner do primary. -->
                <div class="mt-2 flex flex-wrap gap-2">
                    <UiChip v-for="v in offered" :key="v.key" v-tooltip="v.label" :selected="used.includes(v.key)" @click="insert(v.key)">{{ tag(v.key) }}</UiChip>
                </div>
                <p v-if="missing.length" class="ods-error">O texto precisa ter {{ missing.map(tag).join(', ') }}.</p>
                <p v-if="unknown.length" class="ods-error">Variável que esta ação não oferece: {{ unknown.map(tag).join(', ') }}.</p>
                <p v-if="excess && action.max_chars" class="ods-error">O código precisa caber num SMS de {{ action.max_chars }} caracteres, com a última linha: tire {{ excess }} do texto.</p>
                <p v-if="action.last_line" class="mt-2 text-xs text-on-surface-variant">A última linha da prévia, com o endereço e o código, entra sozinha: é por ela que o celular sugere o código na hora de digitar.</p>
                <UiButton v-if="!isDefault" variant="ghost" size="sm" class="mt-2 -ml-3" @click="form.body = action.default"><RotateCcw :size="18" />Restaurar o texto padrão</UiButton>
            </div>

            <div>
                <p class="ods-label">Prévia</p>
                <div class="rounded-lg rounded-tl-sm bg-accent-100 px-4 py-3 text-sm whitespace-pre-line text-on-surface">{{ preview }}</div>
                <p class="mt-1.5 text-xs" :class="size.segments > 2 ? 'text-warning-600' : 'text-on-surface-variant'">
                    {{ size.chars }} caracteres · {{ size.segments }} {{ size.segments === 1 ? 'parte' : 'partes' }} de até {{ size.per_segment }}{{ size.unicode ? ' (com acentos ou símbolos: Unicode)' : '' }}. Cada parte é cobrada como um SMS.
                </p>
                <p v-if="overLimit && limit" class="mt-1 text-xs text-warning-600">
                    Acima de {{ limit.max }} caracteres: a {{ limit.label }} (sem SMS longo contratado) não aceita, então {{ limit.fallback ? `este texto sai pela ${limit.fallback}` : 'ele não sai (o envio falha com a explicação)' }}. Com links e nomes reais o texto pode ficar maior que a prévia.
                </p>
            </div>

            <TestSend
                v-model:phone="test.phone"
                description="Envia o texto salvo com os valores de exemplo (e um código aleatório, nas ações de código). Funciona com a ação desligada."
                :processing="test.processing"
                :error="test.errors.phone"
                :blocked="form.isDirty ? 'Salve as alterações antes de testar: o teste usa o texto salvo.' : null"
                @send="sendTest"
            />
        </div>
        <template #footer>
            <UiButton variant="ghost" @click="open = false">Cancelar</UiButton>
            <UiTooltip :text="saveHint">
                <UiButton variant="primary" class="max-sm:w-full" :loading="form.processing" :disabled="!!saveHint" @click="save">Salvar</UiButton>
            </UiTooltip>
        </template>
    </UiDrawer>
</template>
