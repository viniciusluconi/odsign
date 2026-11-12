<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { Camera, CameraOff, CircleCheck, CreditCard, Flashlight, FlashlightOff, IdCard, RotateCcw, ScanLine, ShieldCheck, Smartphone, Sun, SwitchCamera, X } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import { http } from '@/lib/http';
import {
    CameraError,
    FrameAnalyzer,
    captureFrame,
    frameFor,
    frameOk,
    guidance,
    isMobileDevice,
    listCameras,
    openCamera,
    setTorch,
    stopCamera,
    toVideoRect,
    type CameraErrorKind,
    type CameraHandle,
    type FrameReport,
    type Rect,
} from '@/lib/idCapture';

type Side = 'front' | 'back';
interface Captured {
    type: string;
    recognized: string;
    captured_at: string | null;
}

const props = defineProps<{
    token: string;
    sender: string;
    types: Record<string, string>;
    front: Captured | null;
    back: Captured | null;
    handoffUrl: string;
}>();
const emit = defineEmits<{ close: []; done: [] }>();

type Step = 'intro' | 'camera' | 'checking' | 'turn' | 'done' | 'error' | 'handoff';
const step = ref<Step>(props.front && props.back ? 'done' : 'intro');
const side = ref<Side>(props.front ? 'back' : 'front');
const docType = ref<string>(props.front?.type ?? props.back?.type ?? 'rg');
const sides = reactive<Record<Side, (Captured & { preview?: string }) | null>>({ front: props.front, back: props.back });
const mobile = isMobileDevice();

// ---------------------------------------------------------------- câmera
const video = ref<HTMLVideoElement | null>(null);
const stage = ref<HTMLElement | null>(null);
const camera = ref<CameraHandle | null>(null);
const cameras = ref<MediaDeviceInfo[]>([]);
const opening = ref(false);
const error = ref<{ kind: CameraErrorKind; message: string } | null>(null);
const torchOn = ref(false);
const frame = ref<Rect>({ x: 0, y: 0, w: 0, h: 0 });
const analyzer = new FrameAnalyzer();
const report = ref<FrameReport | null>(null);
const startedAt = ref(0);
const now = ref(Date.now());
const rejection = ref<string | null>(null);
const preview = ref<string | null>(null);
let attempts = 0;
let timer: ReturnType<typeof setTimeout> | undefined;
let clock: ReturnType<typeof setInterval> | undefined;

function layout() {
    const el = stage.value;
    if (el) frame.value = frameFor(el.clientWidth, el.clientHeight);
}

async function start(deviceId?: string | null) {
    // Uma abertura por vez: duas em paralelo deixariam a primeira câmera ligada, sem ninguém para desligá-la.
    if (opening.value) return;
    opening.value = true;
    error.value = null;
    rejection.value = null;
    try {
        stopCamera(camera.value);
        camera.value = await openCamera(deviceId);
        cameras.value = await listCameras();
        step.value = 'camera';
        await nextTick();
        layout();
        const v = video.value!;
        v.srcObject = camera.value.stream;
        await v.play().catch(() => undefined);
        torchOn.value = false;
        analyzer.reset();
        startedAt.value = Date.now();
        loop();
    } catch (e) {
        stopCamera(camera.value);
        camera.value = null;
        const err = e instanceof CameraError ? e : new CameraError('failed', 'Não foi possível abrir a câmera.');
        error.value = { kind: err.kind, message: err.message };
        step.value = 'error';
    } finally {
        opening.value = false;
    }
}

function stop() {
    clearTimeout(timer);
    stopCamera(camera.value);
    camera.value = null;
    if (video.value) video.value.srcObject = null;
}

/**
 * Análise a cada ~120 ms só para orientar: com o documento bem enquadrado a moldura fica verde, mas a foto sai apenas
 * quando a pessoa toca em "Tirar a foto" (nunca automaticamente).
 */
function loop() {
    clearTimeout(timer);
    timer = setTimeout(loop, 120);
    const v = video.value;
    if (step.value !== 'camera' || busy.value || rejection.value || !v || v.readyState < 2 || !v.videoWidth) return;
    report.value = analyzer.analyze(v, toVideoRect(v, frame.value));
}

async function switchCamera() {
    if (!cameras.value.length) return;
    const i = cameras.value.findIndex((c) => c.deviceId === camera.value?.deviceId);
    await start(cameras.value[(i + 1) % cameras.value.length].deviceId);
}

async function toggleTorch() {
    if (camera.value && (await setTorch(camera.value, !torchOn.value))) torchOn.value = !torchOn.value;
}

// ---------------------------------------------------------------- foto e verificação no servidor
const busy = ref(false);
const ready = computed(() => !!report.value && frameOk(report.value));
/** Disparo manual: com o documento bem enquadrado ou, depois de 3 s tentando, sempre (o servidor confere a foto). */
const canShoot = computed(() => !busy.value && !rejection.value && (ready.value || now.value - startedAt.value > 3000));
const message = computed(() => (rejection.value ? rejection.value : guidance(report.value, side.value)));

interface CaptureResult {
    accepted: boolean;
    side: Side;
    message: string;
    recognized?: string;
    captured_at?: string;
}

async function shoot() {
    const v = video.value;
    if (busy.value || !v || !camera.value) return;
    busy.value = true;
    attempts++;
    try {
        const shot = await captureFrame(v, toVideoRect(v, frame.value));
        if (preview.value) URL.revokeObjectURL(preview.value);
        preview.value = URL.createObjectURL(shot.blob);
        step.value = 'checking';
        const fd = new FormData();
        fd.append('side', side.value);
        fd.append('document_type', docType.value);
        fd.append('image', shot.blob, `${side.value}.jpg`);
        fd.append(
            'meta',
            JSON.stringify({
                source: 'camera',
                auto: false,
                camera: camera.value.label.slice(0, 120),
                facing: camera.value.facing,
                video: [v.videoWidth, v.videoHeight],
                crop: [shot.width, shot.height],
                metrics: report.value,
                attempt: attempts,
                device: mobile ? 'mobile' : 'desktop',
            }),
        );
        const res = await http<CaptureResult>(route('signing.identity.store', props.token), 'POST', fd);
        if (res.accepted) {
            sides[side.value] = { type: docType.value, recognized: res.recognized ?? '', captured_at: res.captured_at ?? null, preview: preview.value };
            preview.value = null;
            if (side.value === 'front' && !sides.back) {
                side.value = 'back';
                step.value = 'turn';
                analyzer.reset();
            } else {
                stop();
                step.value = sides.front && sides.back ? 'done' : 'intro';
            }
        } else {
            rejection.value = res.message;
            step.value = 'camera';
        }
    } catch (e) {
        rejection.value = (e as Error).message || 'Não foi possível enviar a foto. Tente de novo.';
        step.value = 'camera';
    } finally {
        busy.value = false;
    }
}

function retry() {
    rejection.value = null;
    if (preview.value) URL.revokeObjectURL(preview.value);
    preview.value = null;
    // Câmera desligada com a aba escondida (por exemplo durante "Verificando o documento…"): abre de novo, senão a
    // tela ficaria preta com o botão Tirar a foto sem efeito.
    if (!camera.value) {
        void start();
        return;
    }
    analyzer.reset();
    startedAt.value = Date.now();
    step.value = 'camera';
}

function continueBack() {
    retry();
}

/** Refazer um lado já aceito (a nova foto substitui a anterior). */
async function redo(s: Side) {
    side.value = s;
    await start(camera.value?.deviceId);
}

function close() {
    stop();
    emit('close');
}

// ---------------------------------------------------------------- continuar no celular (QR Code do link pessoal)
let poll: ReturnType<typeof setInterval> | undefined;
watch(step, (s) => {
    clearInterval(poll);
    if (s === 'handoff') {
        // Com o envelope: se a assinatura terminar no celular, esta página mostra os downloads e o documento assinado.
        poll = setInterval(() => router.reload({ only: ['auth', 'state', 'envelope'] }), 4000);
    }
    if (s === 'turn') setTimeout(() => step.value === 'turn' && continueBack(), 2600);
});
watch(
    () => [props.front, props.back],
    ([f, b]) => {
        // Fotos tiradas no celular: a página do computador recebe o resultado pela atualização periódica.
        if (f && !sides.front) sides.front = f;
        if (b && !sides.back) sides.back = b;
        if (step.value !== 'handoff') return;
        if (sides.front && sides.back) step.value = 'done';
        // Só a frente veio do celular: voltando para a câmera deste computador, a vez é do verso.
        else if (sides.front) side.value = 'back';
    },
);

function onVisibility() {
    if (document.hidden) stop();
    else if (step.value === 'camera' && !camera.value) void start();
}
function onKey(e: KeyboardEvent) {
    if (e.key === 'Escape' && step.value !== 'checking') close();
}
onMounted(() => {
    document.body.style.overflow = 'hidden';
    window.addEventListener('resize', layout);
    window.addEventListener('keydown', onKey);
    document.addEventListener('visibilitychange', onVisibility);
    clock = setInterval(() => (now.value = Date.now()), 500);
});
onBeforeUnmount(() => {
    stop();
    clearInterval(poll);
    clearInterval(clock);
    document.body.style.overflow = '';
    window.removeEventListener('resize', layout);
    window.removeEventListener('keydown', onKey);
    document.removeEventListener('visibilitychange', onVisibility);
    for (const s of ['front', 'back'] as Side[]) if (sides[s]?.preview) URL.revokeObjectURL(sides[s]!.preview!);
    if (preview.value) URL.revokeObjectURL(preview.value);
});

const sideTitle = computed(() => (side.value === 'front' ? 'Frente do documento' : 'Verso do documento'));
const frameStyle = computed(() => ({ left: `${frame.value.x}px`, top: `${frame.value.y}px`, width: `${frame.value.w}px`, height: `${frame.value.h}px` }));
const tone = computed(() => (rejection.value ? 'danger' : ready.value ? 'success' : 'idle'));
const errorTitle: Record<CameraErrorKind, string> = {
    insecure: 'Conexão não segura',
    unsupported: 'Câmera indisponível neste navegador',
    denied: 'Permita o acesso à câmera',
    notfound: 'Nenhuma câmera encontrada',
    busy: 'A câmera está em uso',
    failed: 'Não foi possível abrir a câmera',
};
</script>

<template>
    <div class="fixed inset-0 z-[70] flex flex-col bg-brand-950 text-white" role="dialog" aria-modal="true" aria-label="Fotografar o documento pessoal">
        <!-- Introdução: tipo do documento e orientações -->
        <div v-if="step === 'intro' || step === 'done' || step === 'error' || step === 'handoff'" class="flex flex-1 items-start justify-center overflow-y-auto bg-surface-muted p-4 text-ink-900 sm:items-center">
            <div class="relative w-full max-w-lg rounded-lg border border-ink-100 bg-white p-6 sm:p-8">
                <button type="button" class="absolute top-3 right-3 rounded-sm p-2 hover:bg-ink-050" aria-label="Fechar" @click="close"><X :size="24" /></button>

                <template v-if="step === 'intro'">
                    <IdCard :size="32" class="mb-3 text-accent-600" />
                    <h2 class="text-xl font-medium">Fotografe seu documento pessoal</h2>
                    <p class="mt-1 text-sm text-ink-700">{{ sender }} pediu a foto de um documento oficial com foto para confirmar sua assinatura. A foto é tirada aqui mesmo, pela câmera do navegador: primeiro a frente, depois o verso.</p>

                    <fieldset class="mt-5">
                        <legend class="ods-label">Qual documento você vai usar?</legend>
                        <div class="grid gap-2">
                            <label v-for="(label, key) in types" :key="key" class="flex items-center gap-3 rounded-sm border px-4 py-3 text-sm" :class="docType === key ? 'border-accent-600 bg-accent-100' : 'border-ink-100 hover:border-ink-500'">
                                <input v-model="docType" type="radio" name="doc-type" :value="key" class="accent-accent-600" />
                                <span>{{ label }}</span>
                            </label>
                        </div>
                    </fieldset>

                    <ul class="mt-5 space-y-2 text-sm text-ink-700">
                        <li class="flex gap-2"><CreditCard :size="18" class="mt-px shrink-0 text-accent-600" aria-hidden="true" />Use o documento original, fora do plástico.</li>
                        <li class="flex gap-2"><Sun :size="18" class="mt-px shrink-0 text-accent-600" aria-hidden="true" />Fique num lugar iluminado, sem reflexo sobre o documento.</li>
                        <li class="flex gap-2"><ScanLine :size="18" class="mt-px shrink-0 text-accent-600" aria-hidden="true" />Coloque-o sobre uma superfície escura, encaixe-o inteiro na moldura e toque em Tirar a foto.</li>
                    </ul>

                    <div v-if="sides.front || sides.back" class="mt-5 space-y-1 text-sm">
                        <p v-if="sides.front" class="flex items-center gap-2 text-success-600"><CircleCheck :size="18" filled class="shrink-0" />Frente reconhecida</p>
                        <p v-if="sides.back" class="flex items-center gap-2 text-success-600"><CircleCheck :size="18" filled class="shrink-0" />Verso reconhecido</p>
                    </div>

                    <div class="mt-6 flex flex-col gap-3 sm:flex-row">
                        <UiButton variant="primary" :loading="opening" class="sm:flex-1" @click="start()"><Camera :size="20" />Abrir a câmera</UiButton>
                        <UiButton v-if="!mobile" variant="secondary" @click="step = 'handoff'"><Smartphone :size="20" />Continuar no celular</UiButton>
                    </div>
                    <p class="mt-4 flex gap-2 text-xs text-ink-700"><ShieldCheck :size="16" class="shrink-0" aria-hidden="true" />As fotos ficam guardadas com segurança e são anexadas à trilha de assinaturas do documento assinado, que as partes recebem.</p>
                </template>

                <template v-else-if="step === 'done'">
                    <CircleCheck :size="48" filled class="mb-3 text-success-600" />
                    <h2 class="text-xl font-medium">Documento reconhecido</h2>
                    <p class="mt-1 text-sm text-ink-700">A frente e o verso foram reconhecidos como documento pessoal. Conclua para registrar sua assinatura.</p>
                    <div class="mt-5 grid grid-cols-2 gap-3">
                        <div v-for="s in ['front', 'back'] as const" :key="s" class="rounded-sm border border-ink-100 p-2 text-center">
                            <img v-if="sides[s]?.preview" :src="sides[s]!.preview" :alt="s === 'front' ? 'Frente do documento' : 'Verso do documento'" class="aspect-[1.586] w-full rounded-[2px] object-cover" />
                            <div v-else class="flex aspect-[1.586] w-full items-center justify-center rounded-[2px] bg-ink-050"><IdCard :size="28" class="text-ink-500" /></div>
                            <p class="mt-2 text-xs font-medium">{{ s === 'front' ? 'Frente' : 'Verso' }}<span v-if="sides[s]?.recognized" class="font-normal text-ink-700"> · {{ sides[s]!.recognized }}</span></p>
                            <button type="button" class="mt-1 inline-flex items-center gap-1 text-xs text-accent-600 hover:underline" @click="redo(s)"><RotateCcw :size="16" />Fotografar de novo</button>
                        </div>
                    </div>
                    <UiButton variant="accent" block class="mt-6" @click="emit('done')">Concluir assinatura</UiButton>
                </template>

                <template v-else-if="step === 'handoff'">
                    <Smartphone :size="32" class="mb-3 text-accent-600" />
                    <h2 class="text-xl font-medium">Continue pelo celular</h2>
                    <p class="mt-1 text-sm text-ink-700">Aponte a câmera do celular para o código ou abra o link abaixo nele. Fotografe o documento por lá; esta página se atualiza sozinha quando terminar.</p>
                    <div class="mt-5 flex justify-center"><img :src="route('signing.qrcode', token)" alt="QR Code do seu link pessoal" class="h-48 w-48" /></div>
                    <p class="mt-3 text-center text-sm font-medium break-all tabular-nums">{{ handoffUrl }}</p>
                    <p class="mt-3 text-center text-xs text-ink-700">Este link é pessoal: não compartilhe.</p>
                    <div class="mt-6 flex flex-col gap-3 sm:flex-row">
                        <UiButton variant="secondary" class="sm:flex-1" @click="step = 'intro'">Usar a câmera deste computador</UiButton>
                    </div>
                </template>

                <template v-else-if="step === 'error' && error">
                    <CameraOff :size="32" class="mb-3 text-danger-600" />
                    <h2 class="text-xl font-medium">{{ errorTitle[error.kind] }}</h2>
                    <p class="mt-1 text-sm text-ink-700">{{ error.message }}</p>
                    <ul v-if="error.kind === 'denied'" class="mt-3 list-disc space-y-1 pl-5 text-sm text-ink-700">
                        <li>No iPhone: Ajustes › Safari › Câmera › Permitir, e recarregue a página.</li>
                        <li>No Android: toque no cadeado ao lado do endereço › Permissões › Câmera › Permitir.</li>
                        <li>No computador: clique no ícone de câmera na barra de endereço e permita.</li>
                    </ul>
                    <p v-else-if="error.kind === 'busy'" class="mt-3 text-sm text-ink-700">Feche outros aplicativos ou abas que estejam usando a câmera e tente de novo.</p>
                    <div class="mt-6 flex flex-col gap-3 sm:flex-row">
                        <UiButton variant="primary" :loading="opening" class="sm:flex-1" @click="start()"><RotateCcw :size="20" />Tentar de novo</UiButton>
                        <UiButton v-if="!mobile || error.kind === 'notfound'" variant="secondary" @click="step = 'handoff'"><Smartphone :size="20" />Continuar no celular</UiButton>
                    </div>
                </template>
            </div>
        </div>

        <!-- Câmera ao vivo com moldura do cartão -->
        <div v-show="step === 'camera' || step === 'checking' || step === 'turn'" ref="stage" class="relative flex-1 overflow-hidden">
            <video ref="video" class="absolute inset-0 h-full w-full object-cover" autoplay muted playsinline disablepictureinpicture aria-hidden="true" />

            <!-- Fora da moldura escurecido; a moldura muda de cor quando o documento está bem enquadrado -->
            <div class="pointer-events-none absolute rounded-[14px] border-2 transition-colors duration-200" :class="tone === 'success' ? 'border-success-600' : tone === 'danger' ? 'border-danger-600' : 'border-white/80'" :style="{ ...frameStyle, boxShadow: '0 0 0 9999px rgba(14, 19, 47, 0.66)' }">
                <span v-for="c in ['top-0 left-0 border-t-4 border-l-4 rounded-tl-[14px]', 'top-0 right-0 border-t-4 border-r-4 rounded-tr-[14px]', 'bottom-0 left-0 border-b-4 border-l-4 rounded-bl-[14px]', 'bottom-0 right-0 border-b-4 border-r-4 rounded-br-[14px]']" :key="c" class="absolute -m-[3px] h-8 w-8" :class="[c, tone === 'success' ? 'border-success-600' : 'border-white']" />
                <!-- Silhueta do lado pedido (some quando o documento entra na moldura) -->
                <svg v-if="!ready && step === 'camera'" class="absolute inset-[10%] h-[80%] w-[80%] opacity-40" viewBox="0 0 160 100" fill="none" stroke="white" stroke-width="2" aria-hidden="true">
                    <template v-if="side === 'front'">
                        <rect x="6" y="18" width="40" height="52" rx="4" />
                        <circle cx="26" cy="38" r="9" />
                        <path d="M14 64c3-8 21-8 24 0" />
                        <path d="M58 26h86M58 42h70M58 58h80M58 74h50" stroke-linecap="round" />
                    </template>
                    <template v-else>
                        <path d="M10 20h96M10 34h120M10 48h84M10 62h110" stroke-linecap="round" />
                        <rect x="118" y="14" width="34" height="34" rx="3" />
                        <path d="M10 82h140M10 92h140" stroke-linecap="round" stroke-dasharray="4 3" />
                    </template>
                </svg>
                <img v-if="preview && step === 'checking'" :src="preview" alt="" class="absolute inset-0 h-full w-full rounded-[12px] object-cover" />
            </div>

            <!-- Barra superior -->
            <div class="absolute inset-x-0 top-0 flex items-center gap-3 bg-gradient-to-b from-brand-950/80 to-transparent px-4 pt-4 pb-8">
                <div class="min-w-0 flex-1">
                    <p class="text-lg font-medium">{{ sideTitle }}</p>
                    <p class="text-sm text-white/75">{{ side === 'front' ? '1' : '2' }} de 2 · {{ types[docType] }}</p>
                </div>
                <button type="button" class="rounded-full bg-white/10 p-2 hover:bg-white/20" aria-label="Fechar a câmera" @click="close"><X :size="24" /></button>
            </div>

            <!-- Orientação ao vivo -->
            <div class="absolute inset-x-0 flex flex-col items-center px-4" :style="{ top: `${frame.y + frame.h + 18}px` }" aria-live="polite">
                <p class="max-w-md rounded-full px-4 py-2 text-center text-sm font-medium" :class="rejection ? 'bg-danger-600' : ready ? 'bg-success-600' : 'bg-brand-950/80'">{{ step === 'checking' ? 'Verificando o documento…' : message }}</p>
                <UiButton v-if="rejection" variant="secondary" class="mt-3 !border-white !bg-white !text-ink-900" @click="retry"><RotateCcw :size="20" />Tentar de novo</UiButton>
            </div>

            <!-- Verificando -->
            <div v-if="step === 'checking'" class="absolute inset-0 flex items-center justify-center" role="status"><UiSpinner size="lg" /></div>

            <!-- Frente aceita: virar o documento -->
            <div v-if="step === 'turn'" class="absolute inset-0 flex flex-col items-center justify-center gap-4 bg-brand-950/85 p-6 text-center" role="status">
                <CircleCheck :size="48" filled class="text-success-600" />
                <p class="text-xl font-medium">Frente reconhecida</p>
                <p class="text-white/80">Agora vire o documento para fotografar o verso.</p>
                <UiButton variant="accent" @click="continueBack">Fotografar o verso</UiButton>
            </div>

            <!-- Controles -->
            <div v-if="step === 'camera'" class="absolute inset-x-0 bottom-0 flex items-center justify-center gap-8 bg-gradient-to-t from-brand-950/85 to-transparent px-6 pt-10 pb-8">
                <button type="button" class="rounded-full bg-white/10 p-3 hover:bg-white/20 disabled:opacity-30" :disabled="cameras.length < 2 || opening" aria-label="Trocar de câmera" @click="switchCamera"><SwitchCamera :size="24" /></button>
                <button
                    type="button"
                    class="flex h-[72px] w-[72px] items-center justify-center rounded-full border-4 border-white transition disabled:opacity-40"
                    :disabled="!canShoot"
                    aria-label="Tirar a foto"
                    @click="shoot()"
                >
                    <span class="h-[54px] w-[54px] rounded-full" :class="ready ? 'bg-success-600' : 'bg-white'" />
                </button>
                <button type="button" class="rounded-full bg-white/10 p-3 hover:bg-white/20 disabled:opacity-30" :disabled="!camera?.torch" :aria-label="torchOn ? 'Desligar a lanterna' : 'Ligar a lanterna'" @click="toggleTorch">
                    <FlashlightOff v-if="torchOn" :size="24" /><Flashlight v-else :size="24" />
                </button>
            </div>
        </div>
    </div>
</template>
