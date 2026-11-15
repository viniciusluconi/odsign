<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Send } from '@/icons';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiPhoneInput from '@/Components/ui/UiPhoneInput.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import WaPreview from './WaPreview.vue';
import { TEMPLATE_TONE, type WaAction, type WaParameter, type WaTemplate, type WaVariable } from './types';

/** Modelo usado por uma ação, qual informação vai em cada parâmetro do modelo, ligar/desligar e enviar teste. */
const props = defineProps<{ action: WaAction | null; templates: WaTemplate[]; variables: WaVariable[] }>();
const open = defineModel<boolean>('open', { default: false });
const emit = defineEmits<{ create: [] }>();

const templateId = ref<number | null>(null);
const mapping = ref<Record<string, string>>({});
const active = ref(false);
const required = ref(true);
const saving = ref(false);
const errors = ref<Record<string, string>>({});
const test = useForm({ phone: '' });

watch(open, (v) => {
    if (!v || !props.action) return;
    templateId.value = props.action.template_id;
    mapping.value = { ...props.action.mapping };
    active.value = props.action.active || !props.action.template_id;
    required.value = props.action.required ?? true;
    errors.value = {};
    test.clearErrors();
});

const template = computed(() => props.templates.find((t) => t.id === templateId.value) ?? null);
const options = computed(() =>
    (props.action?.compatible ?? [])
        .map((c) => props.templates.find((t) => t.id === c.id))
        .filter((t): t is WaTemplate => !!t)
        .map((t) => ({ value: t.id, label: `${t.name} · ${t.language_label} — ${t.status_label}` })),
);
function pick(id: string | number | null | undefined) {
    templateId.value = id === null || id === undefined ? null : Number(id);
    // Associação automática (modelo criado pelo app ou nomes iguais às informações da ação).
    mapping.value = { ...(props.action?.compatible.find((c) => c.id === templateId.value)?.auto ?? {}) };
}
const variableLabel = (k: string) => props.variables.find((v) => v.key === k)?.label ?? k;
const isButtonVar = (k: string) => !!props.variables.find((v) => v.key === k)?.button;
const isMediaVar = (k: string) => !!props.variables.find((v) => v.key === k)?.media;
/**
 * Informações que cada parâmetro aceita: modelo de autenticação só recebe o código; botão de link recebe o link
 * pessoal ou o de acompanhamento; botão "copiar código" recebe o código; imagem do cabeçalho recebe a imagem; texto
 * recebe as demais informações da ação.
 */
function choices(p: WaParameter) {
    const vars = props.action?.variables ?? [];
    const pick =
        template.value?.category === 'AUTHENTICATION'
            ? vars.filter((k) => k === 'codigo')
            : p.kind === 'image'
              ? vars.filter(isMediaVar)
              : p.component !== 'button'
                ? vars.filter((k) => !isButtonVar(k) && !isMediaVar(k))
                : p.kind === 'copy_code'
                  ? vars.filter((k) => k === 'codigo')
                  : vars.filter(isButtonVar);
    return pick.map((k) => ({ value: k, label: variableLabel(k) }));
}
const suggested = computed(() => (props.action?.suggested && props.action.suggested !== templateId.value ? props.templates.find((t) => t.id === props.action!.suggested) ?? null : null));
/** Aviso (sem bloquear) quando uma ação de código usa modelo que não é de autenticação. */
const categoryWarning = computed(() => (props.action?.category === 'AUTHENTICATION' && template.value && template.value.category !== 'AUTHENTICATION' ? template.value.category_label : null));
const missing = computed(() => (template.value?.parameters ?? []).filter((p) => !mapping.value[p.key]));
const pendingApproval = computed(() => !!template.value && template.value.status !== 'APPROVED');

function save() {
    if (!props.action) return;
    saving.value = true;
    router.put(
        route('superadmin.whatsapp.actions.update', props.action.key),
        { template_id: templateId.value, mapping: mapping.value, active: active.value && !!templateId.value, required: required.value },
        {
            preserveScroll: true,
            onSuccess: () => (open.value = false),
            onError: (e) => (errors.value = e as Record<string, string>),
            onFinish: () => (saving.value = false),
        },
    );
}
function sendTest() {
    if (!props.action) return;
    test.post(route('superadmin.whatsapp.actions.test', props.action.key), { preserveScroll: true });
}
</script>

<template>
    <UiDrawer v-model:open="open" :title="action ? action.label : 'Ação'" wide>
        <div v-if="action" class="space-y-5">
            <p class="text-sm text-ink-700">{{ action.description }}</p>
            <UiAlert v-if="errors.mapping || errors.template_id" tone="danger">{{ errors.mapping || errors.template_id }}</UiAlert>

            <div>
                <UiSelect :model-value="templateId" label="Modelo de mensagem" placeholder="Nenhum (não envia pelo WhatsApp)" :options="options" @update:model-value="pick" />
                <p v-if="!options.length" class="ods-help mt-1">
                    Nenhum modelo de {{ action.category === 'AUTHENTICATION' ? 'autenticação' : action.category === 'MARKETING' ? 'marketing' : 'utilidade' }} ainda.
                    <button type="button" class="text-accent-600 hover:underline" @click="emit('create')">Criar modelo</button>
                </p>
                <p v-else class="ods-help mt-1">
                    {{
                        action.category === 'AUTHENTICATION'
                            ? 'O ideal para códigos é um modelo de Autenticação; modelos de Utilidade com o código em um parâmetro também são aceitos.'
                            : action.category === 'MARKETING'
                              ? 'Mensagem de marketing: só sai para quem aceitou receber, pelas regras das jornadas (Superadmin › WhatsApp › Jornadas).'
                              : 'Avisos usam modelos de Utilidade (com o botão do link, quando houver).'
                    }}
                </p>
                <p v-if="suggested" class="mt-2 text-sm">
                    Modelo correspondente na conta: <b>{{ suggested.name }}</b> ({{ suggested.status_label.toLowerCase() }}).
                    <button type="button" class="text-accent-600 hover:underline" @click="pick(suggested.id)">Usar este</button>
                </p>
                <p v-if="action.fallback && !templateId" class="ods-help mt-1">Sem modelo, esta ação usa o de "{{ action.fallback }}".</p>
            </div>

            <template v-if="template">
                <div class="flex flex-wrap items-center gap-2">
                    <UiBadge :tone="TEMPLATE_TONE[template.status] ?? 'neutral'">{{ template.status_label }}</UiBadge>
                    <UiBadge :tone="template.category === 'MARKETING' ? 'warning' : 'neutral'">{{ template.category_label }}</UiBadge>
                    <span v-if="template.quality_label" class="text-xs text-ink-700">Qualidade: {{ template.quality_label }}</span>
                </div>
                <UiAlert v-if="pendingApproval" tone="warning">O modelo está "{{ template.status_label }}". A ação começa a enviar quando a Meta aprovar.</UiAlert>
                <UiAlert v-if="categoryWarning" tone="warning" :title="`Código em modelo de ${categoryWarning}`">A Meta exige a categoria Autenticação para códigos de verificação. Um modelo de {{ categoryWarning }} com código pode ser recusado ou reclassificado pela Meta, e o uso repetido pode restringir os modelos de utilidade da conta. Use um modelo de Autenticação assim que puder.</UiAlert>
                <UiAlert v-if="template.category === 'MARKETING' && action.category === 'UTILITY'" tone="warning">A Meta classificou este modelo como Marketing: custa mais, pode não ser entregue a quem não aceita promoções e deixa de funcionar pela Cloud API em 2027. Prefira um modelo de Utilidade.</UiAlert>
                <WaPreview :preview="template.preview" :auth="template.category === 'AUTHENTICATION'" compact />

                <fieldset v-if="template.parameters.length">
                    <legend class="ods-label">Informação em cada parâmetro</legend>
                    <ul class="divide-y divide-ink-100 rounded-sm border border-ink-100">
                        <li v-for="p in template.parameters" :key="p.key" class="flex flex-wrap items-center justify-between gap-3 px-3 py-2">
                            <span class="text-sm">{{ p.label }}</span>
                            <div class="w-60">
                                <UiSelect :model-value="mapping[p.key] ?? null" size="sm" placeholder="Escolha…" :options="choices(p)" :aria-label="`Informação para ${p.label}`" @update:model-value="(v) => (mapping = { ...mapping, [p.key]: String(v ?? '') })" />
                            </div>
                        </li>
                    </ul>
                    <p v-if="missing.length" class="ods-error">Associe todos os parâmetros antes de ligar a ação.</p>
                </fieldset>
            </template>

            <div class="space-y-3 border-t border-ink-100 pt-4">
                <UiSwitch v-model="active" label="Ação ligada" :disabled="!templateId" description="Desligada, nada é enviado pelo WhatsApp para esta ação (o e-mail continua)." />
                <UiSwitch
                    v-if="action.key === 'phone_verification'"
                    v-model="required"
                    label="Confirmação obrigatória para usar o app"
                    description="Antes de liberar o app, cada usuário confirma o celular com o código (no primeiro acesso ou na próxima visita). Superadmins não são bloqueados."
                />
                <p v-if="action.quota" class="text-xs text-ink-700">Conta na cota mensal de WhatsApp do plano da conta{{ action.key === 'signing_code' ? ' (o código sai mesmo com a cota esgotada, para a assinatura não travar)' : '' }}.</p>
                <p v-else class="text-xs text-ink-700">Mensagem de segurança da conta: não conta na cota do plano.</p>
            </div>

            <div class="space-y-3 rounded-sm border border-ink-100 p-4">
                <p class="text-sm font-medium">Enviar teste</p>
                <p class="text-xs text-ink-700">Usa o modelo salvo com dados de exemplo (vale com a ação desligada; precisa de modelo aprovado). Não conta em nenhuma cota.</p>
                <form class="flex flex-wrap items-start gap-2" @submit.prevent="sendTest">
                    <div class="min-w-[220px] flex-1">
                        <UiPhoneInput v-model="test.phone" aria-label="Celular para o teste" size="sm" :error="test.errors.phone" />
                    </div>
                    <UiButton type="submit" size="sm" :loading="test.processing" :disabled="!action.template_id"><Send :size="18" />Enviar teste</UiButton>
                </form>
            </div>
        </div>
        <template #footer>
            <UiButton variant="ghost" @click="open = false">Cancelar</UiButton>
            <UiButton variant="primary" :loading="saving" @click="save">Salvar</UiButton>
        </template>
    </UiDrawer>
</template>
