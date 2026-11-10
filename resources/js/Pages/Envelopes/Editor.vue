<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import {
    PenLine, Type, CalendarDays, User, Mail, Building2, BadgeCheck, Hash, SquareCheck, List, StickyNote, Undo2, Redo2, Copy, Trash2, Settings2, CircleAlert, CircleCheck, ChevronDown,
} from '@lucide/vue';
import FocusLayout from '@/Layouts/FocusLayout.vue';
import PdfDocument from '@/Components/PdfDocument.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import { http } from '@/lib/http';
import { toast } from '@/lib/toast';
import tokens from '@/tokens.json';
import type { EnvelopeInfo, FieldInfo, RecipientInfo } from '@/types';

const props = defineProps<{ envelope: EnvelopeInfo; fieldTypes: { type: string; label: string; w: number; h: number }[]; sendErrors: string[] }>();

const PALETTE: { group: string; items: { type: string; icon: unknown }[] }[] = [
    { group: 'Assinatura', items: [{ type: 'signature', icon: PenLine }, { type: 'initials', icon: Type }, { type: 'date_signed', icon: CalendarDays }] },
    { group: 'Informações de contato', items: [{ type: 'name', icon: User }, { type: 'email', icon: Mail }, { type: 'company', icon: Building2 }, { type: 'title', icon: BadgeCheck }] },
    { group: 'Entradas', items: [{ type: 'text', icon: Type }, { type: 'number', icon: Hash }, { type: 'checkbox', icon: SquareCheck }, { type: 'dropdown', icon: List }, { type: 'note', icon: StickyNote }] },
];
const typeDef = (t: string) => props.fieldTypes.find((f) => f.type === t) ?? { type: t, label: t, w: 120, h: 20 };

const isTemplate = props.envelope.is_template;
const recipients = computed<RecipientInfo[]>(() => props.envelope.recipients.filter((r) => r.type !== 'cc'));
const lockedIds = computed(() => props.envelope.recipients.filter((r) => ['signed', 'completed', 'declined'].includes(r.status)).map((r) => r.id));
const currentRecipient = ref<number>(recipients.value.find((r) => !lockedIds.value.includes(r.id))?.id ?? recipients.value[0]?.id ?? 0);
let keySeq = 0;
const fields = ref<FieldInfo[]>(props.envelope.fields.map((f) => ({ ...f, key: `f${++keySeq}` })));
const selectedKey = ref<string | null>(null);
const selected = computed(() => fields.value.find((f) => f.key === selectedKey.value) ?? null);
const zoom = ref(1.25);
const placing = ref<string | null>(null);
const showProps = ref(false);
const saveState = reactive({ status: 'saved' as 'saved' | 'saving' | 'error', at: null as string | null, errors: [...props.sendErrors] });
const sending = ref(false);

const recipientIndex = (id: number) => Math.max(0, props.envelope.recipients.findIndex((r) => r.id === id));
const color = (id: number) => tokens.color.recipient[recipientIndex(id) % tokens.color.recipient.length];
const border = (id: number) => tokens.color.recipientBorder[recipientIndex(id) % tokens.color.recipientBorder.length];
const recipientLabel = (r: RecipientInfo) => r.name || r.role_name || r.email || `Destinatário ${r.routing_order}`;

// ---------------------------------------------------------------- histórico (desfazer/refazer)
const history: string[] = [];
const future: string[] = [];
const snapshot = () => JSON.stringify(fields.value);
let last = snapshot();
function commit() {
    const now = snapshot();
    if (now === last) return;
    history.push(last);
    if (history.length > 100) history.shift();
    future.length = 0;
    last = now;
    scheduleSave();
}
function undo() {
    const prev = history.pop();
    if (!prev) return;
    future.push(snapshot());
    fields.value = JSON.parse(prev);
    last = prev;
    scheduleSave();
}
function redo() {
    const next = future.pop();
    if (!next) return;
    history.push(snapshot());
    fields.value = JSON.parse(next);
    last = next;
    scheduleSave();
}

// ---------------------------------------------------------------- autosave (debounce 800 ms)
let timer: ReturnType<typeof setTimeout> | undefined;
let pending: Promise<void> | null = null;
function scheduleSave() {
    saveState.status = 'saving';
    clearTimeout(timer);
    timer = setTimeout(() => void flush(), 800);
}
async function flush(): Promise<void> {
    clearTimeout(timer);
    const body = { fields: fields.value.map(({ key: _k, id: _i, value: _v, ...f }) => f) };
    pending = http<{ saved_at: string; send_errors: string[] }>(route('envelopes.fields', props.envelope.id), 'PUT', body)
        .then((r) => {
            saveState.status = 'saved';
            saveState.at = r.saved_at;
            saveState.errors = r.send_errors;
        })
        .catch((e) => {
            saveState.status = 'error';
            toast((e as Error).message, 'error');
        });
    await pending;
}

// ---------------------------------------------------------------- criar / mover / redimensionar
function newField(type: string, documentId: number, page: number, x: number, y: number, w?: number, h?: number): FieldInfo {
    const d = typeDef(type);
    return {
        key: `f${++keySeq}`, document_id: documentId, recipient_id: currentRecipient.value, type, page,
        x: Math.max(0, Math.round(x)), y: Math.max(0, Math.round(y)), width: w ?? d.w, height: h ?? d.h,
        required: !['note'].includes(type), read_only: false, label: null, tooltip: null, default_value: null,
        options: type === 'dropdown' ? ['Opção 1', 'Opção 2'] : null, validation: 'none', max_length: 4000, font: 'helvetica', font_size: 10, font_color: '#0E132F',
    };
}
function pagePoint(ev: { clientX: number; clientY: number }, el: HTMLElement) {
    const r = el.getBoundingClientRect();
    return { x: (ev.clientX - r.left) / zoom.value, y: (ev.clientY - r.top) / zoom.value, pageW: r.width / zoom.value, pageH: r.height / zoom.value };
}
function addAt(type: string, documentId: number, page: number, ev: { clientX: number; clientY: number }, el: HTMLElement) {
    if (!currentRecipient.value || lockedIds.value.includes(currentRecipient.value)) {
        toast('Selecione um destinatário que ainda não assinou.', 'error');
        return;
    }
    const p = pagePoint(ev, el);
    const d = typeDef(type);
    const f = newField(type, documentId, page, Math.min(p.x - d.w / 2, p.pageW - d.w), Math.min(p.y - d.h / 2, p.pageH - d.h));
    fields.value.push(f);
    selectedKey.value = f.key ?? null;
    commit();
}
function onPaletteDragStart(e: DragEvent, type: string) {
    e.dataTransfer?.setData('application/x-ods-field', type);
    if (e.dataTransfer) e.dataTransfer.effectAllowed = 'copy';
}
function onDrop(e: DragEvent, documentId: number, page: number) {
    const type = e.dataTransfer?.getData('application/x-ods-field');
    if (type) addAt(type, documentId, page, e, e.currentTarget as HTMLElement);
}
function onPageClick(e: MouseEvent, documentId: number, page: number) {
    if (placing.value) {
        addAt(placing.value, documentId, page, e, e.currentTarget as HTMLElement);
        placing.value = null;
    } else selectedKey.value = null;
}

let drag: { key: string; mode: 'move' | 'resize'; startX: number; startY: number; orig: FieldInfo; pageW: number; pageH: number } | null = null;
function startDrag(e: PointerEvent, f: FieldInfo, mode: 'move' | 'resize') {
    if (lockedIds.value.includes(f.recipient_id)) return;
    e.stopPropagation();
    selectedKey.value = f.key ?? null;
    const pageEl = (e.currentTarget as HTMLElement).closest('[data-page]') as HTMLElement;
    const r = pageEl.getBoundingClientRect();
    drag = { key: f.key!, mode, startX: e.clientX, startY: e.clientY, orig: { ...f }, pageW: r.width / zoom.value, pageH: r.height / zoom.value };
    window.addEventListener('pointermove', onDragMove);
    window.addEventListener('pointerup', endDrag, { once: true });
}
function onDragMove(e: PointerEvent) {
    if (!drag) return;
    const f = fields.value.find((x) => x.key === drag!.key);
    if (!f) return;
    const dx = (e.clientX - drag.startX) / zoom.value;
    const dy = (e.clientY - drag.startY) / zoom.value;
    if (drag.mode === 'move') {
        f.x = Math.round(Math.min(Math.max(0, drag.orig.x + dx), drag.pageW - f.width));
        f.y = Math.round(Math.min(Math.max(0, drag.orig.y + dy), drag.pageH - f.height));
    } else {
        f.width = Math.round(Math.min(Math.max(10, drag.orig.width + dx), drag.pageW - f.x));
        f.height = Math.round(Math.min(Math.max(10, drag.orig.height + dy), drag.pageH - f.y));
    }
}
function endDrag() {
    window.removeEventListener('pointermove', onDragMove);
    drag = null;
    commit();
}

function removeSelected() {
    if (!selected.value) return;
    fields.value = fields.value.filter((f) => f.key !== selectedKey.value);
    selectedKey.value = null;
    commit();
}
function duplicateSelected() {
    if (!selected.value) return;
    const f = { ...selected.value, key: `f${++keySeq}`, id: undefined, x: selected.value.x + 12, y: selected.value.y + 12 };
    fields.value.push(f);
    selectedKey.value = f.key;
    commit();
}
function onKey(e: KeyboardEvent) {
    const tag = (e.target as HTMLElement).tagName;
    if (['INPUT', 'TEXTAREA', 'SELECT'].includes(tag)) return;
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'z') {
        e.preventDefault();
        if (e.shiftKey) redo();
        else undo();
        return;
    }
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'y') return void (e.preventDefault(), redo());
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'd') return void (e.preventDefault(), duplicateSelected());
    if (!selected.value) return;
    if (e.key === 'Delete' || e.key === 'Backspace') return void (e.preventDefault(), removeSelected());
    const step = e.shiftKey ? 10 : 1;
    const moves: Record<string, [number, number]> = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] };
    if (moves[e.key]) {
        e.preventDefault();
        selected.value.x = Math.max(0, selected.value.x + moves[e.key][0]);
        selected.value.y = Math.max(0, selected.value.y + moves[e.key][1]);
        commit();
    }
    if (e.key === 'Escape') {
        selectedKey.value = null;
        placing.value = null;
    }
}
onMounted(() => window.addEventListener('keydown', onKey));
onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKey);
    if (saveState.status === 'saving') void flush();
});
watch(() => selected.value && JSON.stringify(selected.value), (n, o) => n && o && commit());

// ---------------------------------------------------------------- enviar / fechar
async function send() {
    await flush();
    if (saveState.errors.length) {
        toast(saveState.errors[0], 'error');
        return;
    }
    if (isTemplate) {
        router.visit(route('templates.index'));
        toast('Modelo salvo.');
        return;
    }
    sending.value = true;
    router.post(route('envelopes.send', props.envelope.id), {}, { onFinish: () => (sending.value = false) });
}
async function close() {
    await flush();
    router.visit(isTemplate ? route('templates.index') : route('envelopes.index', { folder: 'drafts' }));
}
const zoomOptions = [0.5, 0.75, 1, 1.25, 1.5, 2].map((z) => ({ value: z, label: `${Math.round(z * 100)}%` }));
const countFor = (id: number) => fields.value.filter((f) => f.recipient_id === id).length;
const steps = computed(() => [{ label: isTemplate ? 'Configurar modelo' : 'Configurar envelope', href: route('envelopes.prepare', props.envelope.id) }, { label: 'Adicionar campos' }]);
</script>

<template>
    <Head title="Adicionar campos" />
    <FocusLayout :steps="steps" :current="1" :back-href="route('envelopes.prepare', envelope.id)" @close="close">
        <template #actions>
            <span class="mr-2 flex items-center gap-1 text-sm text-ink-700" aria-live="polite">
                <template v-if="saveState.status === 'saving'">Salvando…</template>
                <template v-else-if="saveState.status === 'error'"><CircleAlert :size="16" class="text-danger-600" />Erro ao salvar</template>
                <template v-else-if="saveState.at"><CircleCheck :size="16" class="text-success-600" />Salvo</template>
            </span>
            <UiButton variant="accent" :loading="sending" @click="send">{{ isTemplate ? 'Salvar modelo' : 'Enviar' }}</UiButton>
        </template>

        <div class="flex h-full">
            <!-- Paleta -->
            <aside class="flex w-[300px] shrink-0 flex-col border-r border-ink-100 bg-white">
                <div class="border-b border-ink-100 p-4">
                    <h2 class="mb-3 text-xl font-normal">Campos</h2>
                    <label class="ods-label" for="recipient-select">Destinatário</label>
                    <div class="flex items-center gap-2 rounded-full p-1 pr-3" :style="{ background: color(currentRecipient) }">
                        <UiAvatar :name="recipients.find((r) => r.id === currentRecipient)?.name ?? '?'" size="sm" :color-index="recipientIndex(currentRecipient)" />
                        <UiSelect
                            id="recipient-select"
                            v-model.number="currentRecipient"
                            class="min-w-0 flex-1"
                            variant="bare"
                            trigger-class="w-full rounded-sm bg-transparent text-sm font-medium"
                            aria-label="Destinatário"
                            :options="recipients.map((r) => ({ value: r.id, label: `${recipientLabel(r)} (${countFor(r.id)})`, disabled: lockedIds.includes(r.id) }))"
                        />
                    </div>
                </div>
                <div class="flex-1 overflow-y-auto p-4">
                    <p class="mb-3 text-xs text-ink-700">Arraste um campo para o documento ou clique nele e depois na página.</p>
                    <div v-for="g in PALETTE" :key="g.group" class="mb-4">
                        <h3 class="mb-2 text-sm font-medium">{{ g.group }}</h3>
                        <div class="grid grid-cols-2 gap-2">
                            <button
                                v-for="it in g.items"
                                :key="it.type"
                                type="button"
                                draggable="true"
                                class="flex h-10 items-center gap-2 rounded-sm border px-3 text-left text-sm transition-colors"
                                :class="placing === it.type ? 'border-accent-600 bg-accent-100' : 'border-ink-100 hover:border-ink-500'"
                                :data-field-type="it.type"
                                @dragstart="onPaletteDragStart($event, it.type)"
                                @click="placing = placing === it.type ? null : it.type"
                            >
                                <component :is="it.icon" :size="18" class="shrink-0" /><span class="truncate">{{ typeDef(it.type).label }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </aside>

            <!-- Documento -->
            <section class="flex min-w-0 flex-1 flex-col">
                <div class="flex h-14 shrink-0 items-center gap-2 border-b border-ink-100 bg-white px-4">
                    <UiButton variant="ghost" icon size="sm" aria-label="Desfazer" v-tooltip="'Desfazer (Ctrl+Z)'" @click="undo"><Undo2 :size="18" /></UiButton>
                    <UiButton variant="ghost" icon size="sm" aria-label="Refazer" v-tooltip="'Refazer (Ctrl+Y)'" @click="redo"><Redo2 :size="18" /></UiButton>
                    <span class="mx-2 h-6 w-px bg-ink-100" />
                    <UiTooltip text="Duplicar (Ctrl+D)"><UiButton variant="ghost" icon size="sm" :disabled="!selected" aria-label="Duplicar" @click="duplicateSelected"><Copy :size="18" /></UiButton></UiTooltip>
                    <UiTooltip text="Excluir (Delete)"><UiButton variant="ghost" icon size="sm" :disabled="!selected" aria-label="Excluir campo" @click="removeSelected"><Trash2 :size="18" /></UiButton></UiTooltip>
                    <div class="ml-auto w-28"><UiSelect v-model.number="zoom" size="sm" :options="zoomOptions" aria-label="Zoom" /></div>
                </div>
                <div v-if="saveState.errors.length" class="flex items-center gap-2 bg-warning-100 px-4 py-2 text-sm"><CircleAlert :size="16" class="text-warning-600" />{{ saveState.errors.join(' ') }}</div>
                <div class="flex-1 overflow-auto bg-surface-muted p-8" :class="{ 'cursor-copy': placing }">
                    <div v-for="d in envelope.documents" :key="d.id" class="mb-10">
                        <p class="mb-3 text-center text-sm text-ink-700">{{ d.name }}</p>
                        <PdfDocument :url="d.url" :scale="zoom" :document-id="d.id">
                            <template #overlay="{ page, scale }">
                                <div class="absolute inset-0" @dragover.prevent @drop.prevent="onDrop($event, d.id, page)" @click="onPageClick($event, d.id, page)">
                                    <div
                                        v-for="f in fields.filter((x) => x.document_id === d.id && x.page === page)"
                                        :key="f.key"
                                        class="group absolute flex items-center justify-center overflow-hidden rounded-[2px] border text-[11px] leading-tight select-none"
                                        :class="[selectedKey === f.key ? 'z-10 ring-2 ring-accent-600' : '', lockedIds.includes(f.recipient_id) ? 'cursor-not-allowed opacity-60' : 'cursor-move']"
                                        :style="{ left: `${f.x * scale}px`, top: `${f.y * scale}px`, width: `${f.width * scale}px`, height: `${f.height * scale}px`, background: color(f.recipient_id), borderColor: border(f.recipient_id) }"
                                        :data-field="f.type"
                                        role="button"
                                        :aria-label="`${typeDef(f.type).label} de ${recipients.find((r) => r.id === f.recipient_id)?.name ?? ''}`"
                                        tabindex="0"
                                        @pointerdown="startDrag($event, f, 'move')"
                                        @click.stop="selectedKey = f.key ?? null"
                                        @dblclick.stop="(selectedKey = f.key ?? null), (showProps = true)"
                                    >
                                        <span class="pointer-events-none flex items-center gap-1 px-1 text-ink-900">
                                            <PenLine v-if="f.type === 'signature'" :size="Math.min(16, 10 * scale)" />
                                            <span v-if="f.type !== 'checkbox'">{{ f.label || typeDef(f.type).label }}<span v-if="f.required && !['date_signed', 'name', 'email'].includes(f.type)" class="text-danger-600">*</span></span>
                                        </span>
                                        <span
                                            v-if="selectedKey === f.key && !lockedIds.includes(f.recipient_id)"
                                            class="absolute right-0 bottom-0 h-3 w-3 translate-x-1/2 translate-y-1/2 cursor-nwse-resize rounded-full border-2 border-accent-600 bg-white"
                                            aria-hidden="true"
                                            @pointerdown="startDrag($event, f, 'resize')"
                                        />
                                    </div>
                                    <!-- Barra flutuante do campo selecionado -->
                                    <div
                                        v-if="selected && selected.document_id === d.id && selected.page === page"
                                        class="absolute z-20 flex items-center gap-1 rounded-sm border border-ink-100 bg-white px-2 py-1 shadow-menu"
                                        :style="{ left: `${selected.x * scale}px`, top: `${Math.max(0, selected.y * scale - 46)}px` }"
                                        @click.stop
                                        @pointerdown.stop
                                    >
                                        <UiDropdown :items="recipients.filter((r) => !lockedIds.includes(r.id)).map((r) => ({ label: recipientLabel(r), action: () => ((selected!.recipient_id = r.id), commit()) }))" align="left">
                                            <button type="button" class="flex items-center gap-1 rounded-sm px-1 hover:bg-ink-050" aria-label="Trocar destinatário"><UiAvatar :name="recipients.find((r) => r.id === selected!.recipient_id)?.name" size="sm" :color-index="recipientIndex(selected.recipient_id)" /><ChevronDown :size="14" aria-hidden="true" /></button>
                                        </UiDropdown>
                                        <UiSwitch v-if="!['date_signed', 'name', 'email', 'signature'].includes(selected.type)" v-model="selected.required" label="Obrigatório" />
                                        <button type="button" class="rounded-sm p-1.5 hover:bg-ink-050" aria-label="Duplicar" @click="duplicateSelected"><Copy :size="16" /></button>
                                        <button type="button" class="rounded-sm p-1.5 hover:bg-ink-050" aria-label="Excluir" @click="removeSelected"><Trash2 :size="16" /></button>
                                        <button type="button" class="rounded-sm p-1.5 hover:bg-ink-050" aria-label="Propriedades" @click="showProps = true"><Settings2 :size="16" /></button>
                                    </div>
                                </div>
                            </template>
                        </PdfDocument>
                    </div>
                </div>
            </section>

            <!-- Propriedades -->
            <aside v-if="selected && showProps" class="w-[300px] shrink-0 overflow-y-auto border-l border-ink-100 bg-white p-4">
                <div class="mb-4 flex items-center justify-between"><h2 class="text-lg font-medium">{{ typeDef(selected.type).label }}</h2><button type="button" class="text-sm text-accent-600" @click="showProps = false">Fechar</button></div>
                <div class="space-y-4">
                    <UiSwitch v-if="!['date_signed', 'name', 'email', 'signature'].includes(selected.type)" v-model="selected.required" label="Obrigatório" />
                    <UiSwitch v-if="['text', 'number', 'note', 'dropdown'].includes(selected.type)" v-model="selected.read_only" label="Somente leitura" description="Exibe o texto predefinido sem permitir edição" />
                    <UiInput v-model="selected.label" label="Rótulo do campo" maxlength="100" placeholder="Ex.: CPF" />
                    <UiInput v-model="selected.tooltip" label="Dica (aparece para o signatário)" maxlength="150" />
                    <UiInput v-if="['text', 'number', 'note'].includes(selected.type)" v-model="selected.default_value" label="Texto predefinido" />
                    <UiInput v-if="['text', 'note'].includes(selected.type)" v-model.number="selected.max_length" type="number" min="1" max="4000" label="Limite de caracteres" />
                    <UiSelect
                        v-if="selected.type === 'text'"
                        v-model="selected.validation"
                        label="Validação"
                        :options="[
                            { value: 'none', label: 'Nenhuma' },
                            { value: 'email', label: 'E-mail' },
                            { value: 'number', label: 'Números' },
                            { value: 'letters', label: 'Letras' },
                            { value: 'date', label: 'Data (dd/mm/aaaa)' },
                            { value: 'cpf', label: 'CPF' },
                        ]"
                    />
                    <div v-if="selected.type === 'dropdown'">
                        <label class="ods-label">Opções (uma por linha)</label>
                        <textarea class="w-full rounded-sm border border-ink-500 p-2 text-sm" rows="4" :value="(selected.options ?? []).join('\n')" @change="selected!.options = ($event.target as HTMLTextAreaElement).value.split('\n').map((s) => s.trim()).filter(Boolean)" />
                    </div>
                    <div v-if="!['signature', 'initials', 'checkbox'].includes(selected.type)" class="grid grid-cols-2 gap-2">
                        <UiSelect v-model="selected.font" label="Fonte" size="sm" :options="[{ value: 'helvetica', label: 'Helvetica' }, { value: 'times', label: 'Times' }, { value: 'courier', label: 'Courier' }]" />
                        <UiSelect v-model.number="selected.font_size" label="Tamanho" size="sm" :options="[7, 8, 9, 10, 11, 12, 14, 16, 18, 20, 24].map((n) => ({ value: n, label: String(n) }))" />
                    </div>
                    <fieldset class="grid grid-cols-2 gap-2">
                        <legend class="ods-label">Posição e tamanho (pt)</legend>
                        <UiInput v-model.number="selected.x" type="number" size="sm" label="Esquerda" min="0" />
                        <UiInput v-model.number="selected.y" type="number" size="sm" label="Topo" min="0" />
                        <UiInput v-model.number="selected.width" type="number" size="sm" label="Largura" min="10" />
                        <UiInput v-model.number="selected.height" type="number" size="sm" label="Altura" min="10" />
                    </fieldset>
                    <UiButton variant="danger" block @click="removeSelected"><Trash2 :size="16" />Excluir campo</UiButton>
                </div>
            </aside>
        </div>
    </FocusLayout>
</template>
