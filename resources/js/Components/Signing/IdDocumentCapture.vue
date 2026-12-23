<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { Camera, CircleCheck, CreditCard, Flashlight, FlashlightOff, IdCard, RotateCcw, ScanLine, ShieldCheck, Smartphone, Sun, SwitchCamera, X } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';
import CameraErrorPanel from '@/Components/Signing/CameraErrorPanel.vue';
import CaptureCard from '@/Components/Signing/CaptureCard.vue';
import CaptureHandoff from '@/Components/Signing/CaptureHandoff.vue';
import CaptureStuck from '@/Components/Signing/CaptureStuck.vue';
import CaptureTips from '@/Components/Signing/CaptureTips.vue';
import DocTypeChoice from '@/Components/Signing/DocTypeChoice.vue';
import type { RubricFit } from '@/types';
import InitialsNote from '@/Components/Signing/InitialsNote.vue';
import RestartButton from '@/Components/Signing/RestartButton.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import { useDialogFocus } from '@/composables/useDialogFocus';
import { signingHttp } from '@/lib/signing';
import {
    CameraError,
    captureFailure,
    FrameAnalyzer,
    captureSharpest,
    cropFor,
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
    sender: { name: string; email: string };
    types: Record<string, string>;
    front: Captured | null;
    back: Captured | null;
    handoffUrl: string;
    /** Botão da confirmação final (padrão "Concluir assinatura"; "Rubricar e assinar" com a rubrica junto). */
    confirmLabel?: string;
    /** Rubrica pedida pelo remetente: a prévia vai na confirmação final, junto com a assinatura. */
    initials?: { text: string; fit?: RubricFit | null; pages: number; date: string } | null;
}>();
const emit = defineEmits<{ close: []; done: [] }>();

type Step = 'intro' | 'camera' | 'checking' | 'turn' | 'done' | 'error' | 'handoff';
const step = ref<Step>(props.front && props.back ? 'done' : 'intro');
const side = ref<Side>(props.front ? 'back' : 'front');
const docType = ref<string>(props.front?.type ?? props.back?.type ?? 'rg');
const sides = reactive<Record<Side, (Captured & { preview?: string }) | null>>({ front: props.front, back: props.back });
const mobile = isMobileDevice();

/**
 * Janela de tela cheia: o foco entra nela ao abrir, o Tab gira dentro dela e o foco volta para quem abriu (o Assinar);
 * a cada passo (intro → câmera → conclusão), o botão usado some e o foco fica na janela, não no início da página.
 */
const root = ref<HTMLElement | null>(null);
const { trapTab } = useDialogFocus(root, ref(true));
watch(step, () => nextTick(() => root.value && !root.value.contains(document.activeElement) && root.value.focus({ preventScroll: true })));
/** Fechada enquanto a câmera abria: a câmera que chegar depois é desligada na hora. */
let unmounted = false;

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
/** Recusas seguidas deste lado: na terceira, a tela diz o que tentar e com quem falar. */
const refusals = ref(0);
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
        const handle = await openCamera(deviceId);
        if (unmounted) return stopCamera(handle);
        camera.value = handle;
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
 * Análise a cada ~120 ms só para orientar: com o documento bem enquadrado e nítido, também no recorte que iria ao
 * servidor, a moldura fica verde, mas a foto sai apenas quando a pessoa toca em "Tirar a foto" (nunca automaticamente).
 */
function loop() {
    clearTimeout(timer);
    timer = setTimeout(loop, 120);
    const v = video.value;
    if (step.value !== 'camera' || busy.value || rejection.value || !v || v.readyState < 2 || !v.videoWidth) return;
    const guide = toVideoRect(v, frame.value);
    const r = analyzer.analyze(v, guide);
    r.shot = analyzer.shot(v, cropFor(v, guide));
    report.value = r;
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
        // Rajada curta a partir do toque: vai o quadro mais nítido (o toque costuma tremer o celular).
        const shot = await captureSharpest(v, toVideoRect(v, frame.value), analyzer);
        // Janela fechada ou aba escondida durante a rajada: a câmera parou no meio, então não envia (a foto seria preta).
        if (unmounted || !camera.value) return;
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
                metrics: report.value ? { ...report.value, shot_blur: Math.round(shot.blur * 1000) / 1000 } : null,
                attempt: attempts,
                device: mobile ? 'mobile' : 'desktop',
            }),
        );
        const res = await signingHttp<CaptureResult>(route('signing.identity.store', props.token), 'POST', fd);
        if (res.accepted) {
            refusals.value = 0;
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
            refusals.value++;
            rejection.value = res.message;
            step.value = 'camera';
        }
    } catch (e) {
        rejection.value = captureFailure(e);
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

/** Foto recusada no computador (a câmera dele raramente foca um documento de perto): continuar pelo celular. */
function handoff() {
    stop();
    rejection.value = null;
    step.value = 'handoff';
}

/** Refazer um lado já aceito (a nova foto substitui a anterior). */
async function redo(s: Side) {
    side.value = s;
    refusals.value = 0;
    await start(camera.value?.deviceId);
}

function close() {
    stop();
    emit('close');
}

watch(step, (s) => {
    if (s === 'turn') setTimeout(() => step.value === 'turn' && continueBack(), 2600);
});

// ---------------------------------------------------------------- continuar no celular (CaptureHandoff)
watch(
    () => [props.front, props.back],
    ([f, b]) => {
        // Fotos tiradas no celular: a página do computador recebe o resultado pela consulta periódica.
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
    unmounted = true;
    stop();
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
const TIPS = computed(() => [
    { icon: CreditCard, text: 'Use o documento original, fora do plástico.' },
    { icon: Sun, text: 'Limpe a lente da câmera e fique num lugar iluminado, sem reflexo sobre o documento.' },
    { icon: ScanLine, text: 'Coloque o documento sobre uma superfície escura, encaixe-o inteiro na moldura e toque em Tirar a foto.' },
    ...(docType.value === 'other' ? [{ icon: IdCard, text: 'No passaporte, a frente é a página com a foto. No verso, fotografe a capa ou outra página.' }] : []),
]);
</script>

<template>
    <div ref="root" class="ods-camera fixed inset-0 z-[70] flex flex-col bg-nanquim text-white" role="dialog" aria-modal="true" aria-label="Fotografar o documento pessoal" tabindex="-1" @keydown="trapTab">
        <!-- Introdução: tipo do documento e orientações -->
        <CaptureCard v-if="step === 'intro' || step === 'done' || step === 'error' || step === 'handoff'" @close="close">
                <template v-if="step === 'intro'">
                    <IdCard :size="32" class="mb-3 text-accent-600" />
                    <h2 class="pr-10 text-xl font-semibold">Fotografe seu documento pessoal</h2>
                    <p class="mt-1 text-sm text-on-surface-variant">{{ sender.name }} pediu a foto de um documento oficial com foto para confirmar sua assinatura. A foto é tirada aqui mesmo, pela câmera do navegador: primeiro a frente, depois o verso.</p>

                    <DocTypeChoice v-model="docType" class="mt-5" :types="types" legend="Qual documento você vai usar?" name="doc-type" />

                    <div v-if="sides.front || sides.back" class="mt-4 flex flex-wrap gap-x-4 gap-y-1 text-sm">
                        <p v-if="sides.front" class="flex items-center gap-1.5 text-success-600"><CircleCheck :size="18" class="shrink-0" />Frente reconhecida</p>
                        <p v-if="sides.back" class="flex items-center gap-1.5 text-success-600"><CircleCheck :size="18" class="shrink-0" />Verso reconhecido</p>
                    </div>

                    <div class="mt-5 flex flex-col gap-3 sm:flex-row">
                        <UiButton variant="primary" :loading="opening" class="sm:flex-1" @click="start()"><Camera v-if="!opening" :size="20" />Abrir a câmera</UiButton>
                        <UiButton v-if="!mobile" variant="secondary" @click="step = 'handoff'"><Smartphone :size="20" />Continuar no celular</UiButton>
                    </div>

                    <CaptureTips class="mt-6" title="Dicas para a foto sair na primeira" :tips="TIPS" />
                    <p class="mt-4 flex gap-2 text-xs text-on-surface-variant"><ShieldCheck :size="16" class="shrink-0" aria-hidden="true" />As fotos ficam guardadas com segurança e são anexadas à trilha de assinaturas do documento assinado, que as partes recebem.</p>
                </template>

                <template v-else-if="step === 'done'">
                    <CircleCheck :size="48" class="mb-3 text-success-600" />
                    <h2 class="pr-10 text-xl font-semibold">Documento reconhecido</h2>
                    <p class="mt-1 text-sm text-on-surface-variant">A frente e o verso foram reconhecidos como documento pessoal. Conclua para registrar sua assinatura.</p>
                    <div class="mt-5 grid grid-cols-2 gap-3">
                        <div v-for="s in ['front', 'back'] as const" :key="s" class="rounded-md border border-outline-control p-2 text-center">
                            <img v-if="sides[s]?.preview" :src="sides[s]!.preview" :alt="s === 'front' ? 'Frente do documento' : 'Verso do documento'" class="aspect-[1.586] w-full rounded-sm object-cover" />
                            <div v-else class="flex aspect-[1.586] w-full items-center justify-center rounded-sm bg-surface-container-high"><IdCard :size="28" class="text-ink-500" /></div>
                            <p class="mt-2 text-xs font-medium">{{ s === 'front' ? 'Frente' : 'Verso' }}<span v-if="sides[s]?.recognized" class="font-normal text-on-surface-variant"> · {{ sides[s]!.recognized }}</span></p>
                            <UiButton variant="link" class="mt-1 gap-1 text-xs" :loading="opening && side === s" :disabled="opening" :aria-label="`Fotografar ${s === 'front' ? 'a frente' : 'o verso'} de novo`" @click="redo(s)"><RotateCcw v-if="!(opening && side === s)" :size="16" />Fotografar de novo</UiButton>
                        </div>
                    </div>
                    <InitialsNote v-if="initials" class="mt-5" :text="initials.text" :fit="initials.fit" :pages="initials.pages" :date="initials.date" />
                    <UiButton variant="primary" size="lg" block class="mt-6" @click="emit('done')">{{ confirmLabel ?? 'Concluir assinatura' }}</UiButton>
                </template>

                <CaptureHandoff
                    v-else-if="step === 'handoff'"
                    :token="token"
                    :handoff-url="handoffUrl"
                    hint="Aponte a câmera do celular para o código ou abra o link abaixo nele. Fotografe o documento por lá; esta página se atualiza sozinha quando terminar."
                    @back="step = 'intro'"
                />

                <CameraErrorPanel v-else-if="step === 'error' && error" :error="error" :opening="opening" :mobile="mobile" :link="handoffUrl" @retry="start()" @handoff="step = 'handoff'" />
        </CaptureCard>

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
            <div class="absolute inset-x-0 top-0 flex items-center gap-3 bg-gradient-to-b from-nanquim/80 to-transparent px-4 pt-4 pb-8">
                <div class="min-w-0 flex-1">
                    <p class="text-lg font-medium">{{ sideTitle }}</p>
                    <p class="text-sm text-white/75">{{ side === 'front' ? '1' : '2' }} de 2 · {{ types[docType] }}</p>
                </div>
                <RestartButton class="rounded-full bg-white/10 p-2 hover:bg-white/20" />
                <button type="button" class="rounded-full bg-white/10 p-2 hover:bg-white/20" aria-label="Fechar a câmera" @click="close"><X :size="24" /></button>
            </div>

            <!-- Orientação ao vivo. A recusa fica por cima dos controles, e o espaço acima dela encolhe quando falta altura (celular deitado): o botão sempre aparece inteiro e recebe o toque -->
            <div class="pointer-events-none absolute inset-0 flex flex-col" :class="{ 'z-10': rejection }" aria-live="polite">
                <div :style="{ flexBasis: `${frame.y + frame.h + 18}px` }" />
                <div class="flex shrink-0 flex-col items-center px-4 pb-3">
                    <p class="max-w-md rounded-full px-4 py-2 text-center text-sm font-medium" :class="rejection ? 'bg-danger-600' : ready ? 'bg-success-600' : 'bg-nanquim/80'">{{ step === 'checking' ? 'Verificando o documento…' : message }}</p>
                    <div v-if="rejection" class="pointer-events-auto mt-3 flex flex-wrap justify-center gap-3">
                        <UiButton variant="secondary" class="!border-white !bg-white !text-on-surface" @click="retry"><RotateCcw :size="20" />Tentar de novo</UiButton>
                        <UiButton v-if="!mobile" variant="secondary" class="!border-white/40 !bg-white/10 !text-white" @click="handoff"><Smartphone :size="20" />Continuar no celular</UiButton>
                    </div>
                    <CaptureStuck v-if="rejection && refusals >= 3" tip="Coloque o documento sobre um fundo escuro e liso." :sender="sender" />
                </div>
            </div>

            <!-- Verificando -->
            <div v-if="step === 'checking'" class="absolute inset-0 flex items-center justify-center" role="status"><UiSpinner size="lg" /></div>

            <!-- Frente aceita: virar o documento -->
            <div v-if="step === 'turn'" class="absolute inset-0 flex flex-col items-center justify-center gap-4 bg-nanquim/85 p-6 text-center" role="status">
                <CircleCheck :size="48" class="text-success-600" />
                <p class="text-xl font-medium">Frente reconhecida</p>
                <p class="text-white/80">Agora vire o documento para fotografar o verso.{{ docType === 'other' ? ' No passaporte, a capa ou outra página.' : '' }}</p>
                <UiButton variant="primary" @click="continueBack">Fotografar o verso</UiButton>
            </div>

            <!-- Controles -->
            <div v-if="step === 'camera'" class="absolute inset-x-0 bottom-0 flex items-center justify-center gap-8 bg-gradient-to-t from-nanquim/85 to-transparent px-6 pt-10 pb-8">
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
