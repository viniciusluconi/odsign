<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { RotateCcw } from '@/icons';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiChip from '@/Components/ui/UiChip.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiTextarea from '@/Components/ui/UiTextarea.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import TestSend from '../TestSend.vue';
import WaPreview from './WaPreview.vue';
import { qrVariables, renderQr } from './qrText';
import { TEMPLATE_TONE, type WaAction, type WaMethod, type WaParameter, type WaTemplate, type WaVariable } from './types';

/**
 * Modelo usado por uma ação, qual informação vai em cada parâmetro do modelo, ligar/desligar e enviar teste. No WhatsApp
 * por QR Code, no lugar do modelo, o texto comum que sai, editável com as variáveis (clique para inserir), a prévia com
 * os valores de exemplo e o Restaurar do texto padrão (como o texto do SMS).
 */
const props = withDefaults(defineProps<{ action: WaAction | null; templates: WaTemplate[]; variables: WaVariable[]; method?: WaMethod }>(), { method: 'cloud' });
const qrMode = computed(() => props.method === 'qr');
/** Pode ligar: com modelo na Cloud API; com o texto comum no QR Code. */
const canEnable = computed(() => (qrMode.value ? !!props.action?.qr_template : !!templateId.value));
const open = defineModel<boolean>('open', { default: false });
const emit = defineEmits<{ create: [] }>();

const templateId = ref<number | null>(null);
const mapping = ref<Record<string, string>>({});
const active = ref(false);
const required = ref(true);
const flowId = ref('');
const flowDocumentId = ref('');
const qrText = ref('');
const saving = ref(false);
const errors = ref<Record<string, string>>({});
const test = useForm({ phone: '' });

watch(open, (v) => {
    if (!v || !props.action) return;
    templateId.value = props.action.template_id;
    mapping.value = { ...props.action.mapping };
    active.value = props.action.active || (!props.action.template_id && !qrMode.value);
    required.value = props.action.required ?? true;
    flowId.value = props.action.flow_id ?? '';
    flowDocumentId.value = props.action.flow_document_id ?? '';
    qrText.value = props.action.qr_template ?? '';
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
/**
 * Informações que cada parâmetro aceita: modelo de autenticação só recebe o código; botão de link recebe o link
 * pessoal; botão "copiar código" recebe o código; texto recebe as demais informações da ação.
 */
function choices(p: WaParameter) {
    const vars = props.action?.variables ?? [];
    const pick =
        template.value?.category === 'AUTHENTICATION'
            ? vars.filter((k) => k === 'codigo')
            : p.component !== 'button'
              ? vars.filter((k) => !isButtonVar(k))
              : p.kind === 'copy_code'
                ? vars.filter((k) => k === 'codigo')
                : vars.filter(isButtonVar);
    return pick.map((k) => ({ value: k, label: variableLabel(k) }));
}
const suggested = computed(() => (props.action?.suggested && props.action.suggested !== templateId.value ? props.templates.find((t) => t.id === props.action!.suggested) ?? null : null));
/** Aviso (sem bloquear) quando uma ação de código usa modelo que não é de autenticação. */
const categoryWarning = computed(() => (props.action?.category === 'AUTHENTICATION' && template.value && template.value.category !== 'AUTHENTICATION' ? template.value.category_label : null));
/** O PDF do cabeçalho e os botões de resposta são preenchidos pelo app (assinatura pelo WhatsApp): sem associação. */
const byApp = (p: WaParameter) => p.kind === 'document' || p.kind === 'quick_reply';
const mappable = computed(() => (template.value?.parameters ?? []).filter((p) => !byApp(p)));
const missing = computed(() => mappable.value.filter((p) => !mapping.value[p.key]));
/** {{variavel}} montado aqui: chaves duplas soltas no template conflitam com a interpolação do Vue. */
const tag = (k: string) => `${'{'.repeat(2)}${k}${'}'.repeat(2)}`;
const qrUsed = computed(() => qrVariables(qrText.value));
const qrUnknown = computed(() => qrUsed.value.filter((k) => !props.action?.qr_variables.some((v) => v.key === k)));
const qrMissing = computed(() => (props.action?.qr_required ?? []).filter((k) => !qrUsed.value.includes(k)));
const qrPreview = computed(() => renderQr(qrText.value, props.action?.qr_examples ?? {}));
const qrIsDefault = computed(() => qrText.value.trim() === (props.action?.qr_default ?? '').trim());
const qrDirty = computed(() => qrText.value.trim() !== (props.action?.qr_template ?? '').trim());
/** Por que o Salvar está desabilitado no QR Code: o mesmo que os erros embaixo do texto dizem. */
const saveHint = computed(() =>
    !qrMode.value || !props.action?.qr_template
        ? null
        : !qrText.value.trim()
          ? 'Escreva o texto da mensagem.'
          : qrUnknown.value.length
            ? `Tire do texto ${qrUnknown.value.map(tag).join(', ')}: esta ação não oferece.`
            : qrMissing.value.length
              ? `Inclua no texto ${qrMissing.value.map(tag).join(', ')}.`
              : null,
);
function insert(key: string) {
    const el = document.getElementById('qr-text') as HTMLTextAreaElement | null;
    const token = tag(key);
    if (!el) {
        qrText.value += token;
        return;
    }
    const start = el.selectionStart ?? qrText.value.length;
    const end = el.selectionEnd ?? start;
    qrText.value = qrText.value.slice(0, start) + token + qrText.value.slice(end);
    requestAnimationFrame(() => {
        el.focus();
        el.setSelectionRange(start + token.length, start + token.length);
    });
}
const pendingApproval = computed(() => !!template.value && template.value.status !== 'APPROVED');

function save() {
    if (!props.action) return;
    saving.value = true;
    router.put(
        route('superadmin.whatsapp.actions.update', props.action.key),
        {
            template_id: templateId.value,
            mapping: mapping.value,
            active: active.value && canEnable.value,
            required: required.value,
            ...(props.action.flow_id !== null ? { flow_id: flowId.value.trim() || null, flow_document_id: flowDocumentId.value.trim() || null } : {}),
            // Igual ao padrão vai vazio (acompanha as melhorias do texto padrão).
            ...(qrMode.value && props.action.qr_template ? { qr_text: qrIsDefault.value ? null : qrText.value } : {}),
        },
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
        <div v-if="action" class="space-y-6">
            <p class="text-sm text-on-surface-variant">{{ action.description }}</p>
            <UiAlert v-if="errors.mapping || errors.template_id || errors.active" tone="danger">{{ errors.mapping || errors.template_id || errors.active }}</UiAlert>

            <template v-if="qrMode">
                <template v-if="action.qr_template">
                    <div>
                        <UiTextarea id="qr-text" v-model="qrText" label="Texto da mensagem" :rows="8" :counter="1024" maxlength="1024" :error="errors.qr_text" help="*negrito*, _itálico_ e ~riscado~ como no WhatsApp. A linha em que todas as variáveis ficam vazias não sai (ex.: o prazo de um envelope sem prazo)." />
                        <!-- As variáveis em chips: o clique põe no texto, e as que já estão nele ficam no contêiner do primary. -->
                        <div class="mt-2 flex flex-wrap gap-2">
                            <UiChip v-for="v in action.qr_variables" :key="v.key" v-tooltip="v.label" :selected="qrUsed.includes(v.key)" @click="insert(v.key)">{{ tag(v.key) }}</UiChip>
                        </div>
                        <p v-if="qrMissing.length" class="ods-error">O texto precisa ter {{ qrMissing.map(tag).join(', ') }}.</p>
                        <p v-if="qrUnknown.length" class="ods-error">Variável que esta ação não oferece: {{ qrUnknown.map(tag).join(', ') }}.</p>
                        <UiButton v-if="!qrIsDefault" variant="ghost" size="sm" class="mt-2 -ml-3" @click="qrText = action.qr_default ?? ''"><RotateCcw :size="18" />Restaurar o texto padrão</UiButton>
                    </div>
                    <div>
                        <p class="ods-label">Prévia</p>
                        <WaPreview :preview="{ header: null, body: qrPreview, footer: null, buttons: [] }" :auth="false" compact />
                        <p class="ods-help mt-1.5">Com dados de exemplo: sai como mensagem comum pelo número conectado por QR Code, com o link por extenso. Evite texto promocional e mantenha o nome do ODSign e de quem enviou no começo: quem não reconhece a mensagem denuncia, e denúncia é o que mais derruba o número.</p>
                    </div>
                </template>
                <UiAlert v-else tone="info">{{ action.issues[0] ?? 'Esta ação só sai pela Cloud API da Meta.' }}</UiAlert>
            </template>
            <div v-else>
                <UiSelect :model-value="templateId" label="Modelo de mensagem" placeholder="Nenhum (não envia pelo WhatsApp)" :options="options" @update:model-value="pick" />
                <p v-if="!options.length" class="ods-help mt-1">
                    Nenhum modelo de {{ action.category === 'AUTHENTICATION' ? 'autenticação' : 'utilidade' }} ainda.
                    <UiButton variant="link" @click="emit('create')">Criar modelo</UiButton>
                </p>
                <p v-else class="ods-help mt-1">
                    {{
                        action.category === 'AUTHENTICATION'
                            ? 'O ideal para códigos é um modelo de Autenticação; modelos de Utilidade com o código em um parâmetro também são aceitos.'
                            : 'Avisos usam modelos de Utilidade (com o botão do link, quando houver).'
                    }}
                </p>
                <p v-if="suggested" class="mt-2 text-sm">
                    Modelo correspondente na conta: <b>{{ suggested.name }}</b> ({{ suggested.status_label.toLowerCase() }}).
                    <UiButton variant="link" @click="pick(suggested.id)">Usar este</UiButton>
                </p>
                <p v-if="action.fallback && !templateId" class="ods-help mt-1">Sem modelo, esta ação usa o de "{{ action.fallback }}".</p>
            </div>

            <template v-if="template && !qrMode">
                <div class="flex flex-wrap items-center gap-2">
                    <UiBadge :tone="TEMPLATE_TONE[template.status] ?? 'neutral'">{{ template.status_label }}</UiBadge>
                    <UiBadge :tone="template.category === 'MARKETING' ? 'warning' : 'neutral'">{{ template.category_label }}</UiBadge>
                    <span v-if="template.quality_label" class="text-xs text-on-surface-variant">Qualidade: {{ template.quality_label }}</span>
                </div>
                <UiAlert v-if="pendingApproval" tone="warning">O modelo está "{{ template.status_label }}". A ação começa a enviar quando a Meta aprovar.</UiAlert>
                <UiAlert v-if="categoryWarning" tone="warning" :title="`Código em modelo de ${categoryWarning}`">A Meta exige a categoria Autenticação para códigos de verificação. Um modelo de {{ categoryWarning }} com código pode ser recusado ou reclassificado pela Meta, e o uso repetido pode restringir os modelos de utilidade da conta. Use um modelo de Autenticação assim que puder.</UiAlert>
                <UiAlert v-if="template.category === 'MARKETING' && action.category === 'UTILITY'" tone="warning">A Meta classificou este modelo como Marketing: custa mais, pode não ser entregue a quem não aceita promoções e deixa de funcionar pela Cloud API em 2027. Prefira um modelo de Utilidade.</UiAlert>
                <WaPreview :preview="template.preview" :auth="template.category === 'AUTHENTICATION'" compact />

                <p v-if="action.document" class="ods-help">O PDF do cabeçalho{{ action.flow_id !== null ? ' e os botões Assinar e Recusar' : '' }} são preenchidos pelo ODSign em cada envio.</p>
                <fieldset v-if="mappable.length">
                    <legend class="ods-section-title mb-4">Informação em cada parâmetro</legend>
                    <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
                        <UiSelect v-for="p in mappable" :key="p.key" :model-value="mapping[p.key] ?? null" :label="p.label" placeholder="Selecione" :options="choices(p)" @update:model-value="(v) => (mapping = { ...mapping, [p.key]: String(v ?? '') })" />
                    </div>
                    <p v-if="missing.length" class="ods-error">Associe todos os parâmetros antes de ligar a ação.</p>
                </fieldset>
            </template>

            <div class="space-y-6 border-t border-outline-variant pt-6">
                <UiTooltip :text="canEnable ? null : qrMode ? 'Esta ação não sai pelo QR Code.' : 'Escolha um modelo de mensagem para ligar a ação.'" class="w-full">
                    <UiSwitch v-model="active" label="Ação ligada" :disabled="!canEnable" description="Desligada, nada é enviado pelo WhatsApp para esta ação (o e-mail continua)." />
                </UiTooltip>
                <UiInput
                    v-if="action.flow_id !== null && !qrMode"
                    v-model="flowId"
                    label="ID do Flow de confirmação"
                    inputmode="numeric"
                    :error="errors.flow_id"
                    help="O Flow com o CPF e o aceite (resources/whatsapp/flows/odsign_confirmar.json), publicado no WhatsApp Manager. O botão Assinar abre este Flow."
                />
                <UiInput
                    v-if="action.flow_id !== null && !qrMode"
                    v-model="flowDocumentId"
                    label="ID do Flow com a foto do documento"
                    inputmode="numeric"
                    :error="errors.flow_document_id"
                    help="O Flow com o CPF, uma foto do documento pessoal pela câmera (o lado com a foto) e o aceite (odsign_confirmar_documento_foto.json). Abre no lugar do outro para quem tem também a forma Documento pessoal."
                />
                <UiSwitch
                    v-if="action.key === 'phone_verification'"
                    v-model="required"
                    label="Confirmação obrigatória para usar o app"
                    description="Antes de liberar o app, cada usuário confirma o celular com o código (no primeiro acesso ou na próxima visita). Superadmins não são bloqueados."
                />
                <p v-if="action.quota" class="text-xs text-on-surface-variant">Conta na cota mensal de WhatsApp do plano da conta{{ action.key === 'signing_code' ? ' (o código sai mesmo com a cota esgotada, para a assinatura não travar)' : '' }}.</p>
                <p v-else class="text-xs text-on-surface-variant">Mensagem de segurança da conta: não conta na cota do plano.</p>
            </div>

            <TestSend
                v-model:phone="test.phone"
                :description="qrMode ? 'Envia o texto salvo pelo número do QR Code (vale com a ação desligada; sem a reserva). Não conta em nenhuma cota.' : 'Usa o modelo salvo com dados de exemplo (vale com a ação desligada; precisa de modelo aprovado). Não conta em nenhuma cota.'"
                :processing="test.processing"
                :error="test.errors.phone"
                :blocked="qrMode ? (!action.qr_template ? 'Esta ação não sai pelo QR Code.' : qrDirty ? 'Salve as alterações antes de testar: o teste usa o texto salvo.' : null) : action.template_id ? null : 'Escolha um modelo e salve a ação antes de testar.'"
                @send="sendTest"
            />
        </div>
        <template #footer>
            <UiButton variant="ghost" @click="open = false">Cancelar</UiButton>
            <UiTooltip :text="saveHint">
                <UiButton variant="primary" :loading="saving" :disabled="!!saveHint" @click="save">Salvar</UiButton>
            </UiTooltip>
        </template>
    </UiDrawer>
</template>
