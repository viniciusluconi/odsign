<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { ArrowLeftRight, Camera, CircleCheck, Glasses, IdCard, RotateCcw, ScanFace, ShieldCheck, Smartphone, Sun, SwitchCamera, X } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import CameraErrorPanel from '@/Components/Signing/CameraErrorPanel.vue';
import CaptureCard from '@/Components/Signing/CaptureCard.vue';
import CaptureHandoff from '@/Components/Signing/CaptureHandoff.vue';
import CaptureStuck from '@/Components/Signing/CaptureStuck.vue';
import CaptureTips from '@/Components/Signing/CaptureTips.vue';
import DocTypeChoice from '@/Components/Signing/DocTypeChoice.vue';
import type { RubricFit } from '@/types';
import InitialsNote from '@/Components/Signing/InitialsNote.vue';
import RestartButton from '@/Components/Signing/RestartButton.vue';
import { useDialogFocus } from '@/composables/useDialogFocus';
import { signingHttp } from '@/lib/signing';
import { CameraError, captureFailure, isMobileDevice, listCameras, openCamera, stopCamera, type CameraErrorKind, type CameraHandle } from '@/lib/idCapture';
import { SelfieAnalyzer, VIDEO_POS_Y, captureSelfie, displayRect, selfieGuidance, selfieGuides, type CardSide, type SelfieReport } from '@/lib/selfieCapture';

/**
 * Selfie com documento (forma de autenticação "Selfie com documento"): câmera frontal na própria página, com a moldura
 * oval do rosto e, ao lado, a do documento. Reaproveita a câmera, os textos de erro e o "Continuar no celular" do
 * documento pessoal (IdDocumentCapture.vue); a análise ao vivo e o recorte ficam em resources/js/lib/selfieCapture.ts.
 */
interface Captured {
    type: string;
    recognized: string;
    captured_at: string | null;
}

const props = defineProps<{
    token: string;
    sender: { name: string; email: string };
    types: Record<string, string>;
    photo: Captured | null;
    handoffUrl: string;
    /** Botão da confirmação final (padrão "Concluir assinatura"; "Rubricar e assinar" com a rubrica junto). */
    confirmLabel?: string;
    /** Rubrica pedida pelo remetente: a prévia vai na confirmação final, junto com a assinatura. */
    initials?: { text: string; fit?: RubricFit | null; pages: number; date: string } | null;
}>();
const emit = defineEmits<{ close: []; done: [] }>();

type Step = 'intro' | 'camera' | 'checking' | 'done' | 'error' | 'handoff';
const step = ref<Step>(props.photo ? 'done' : 'intro');
const docType = ref<string>(props.photo?.type ?? 'rg');
const taken = ref<(Captured & { preview?: string }) | null>(props.photo);
const mobile = isMobileDevice();

/** Janela de tela cheia, com o foco do kit (useDialogFocus), como o documento pessoal (IdDocumentCapture). */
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
const size = ref({ w: 0, h: 0 });
/** Resolução do vídeo da câmera (o quadro aparece inteiro na tela, sem cortar as laterais). */
const videoSize = ref({ w: 0, h: 0 });
/** Lado da tela em que fica o documento (troca sozinho quando o rosto fica do outro lado, ou pelo botão). */
const cardSide = ref<CardSide>('left');
/** Onde o quadro da câmera aparece no palco; as molduras ficam dentro dele. */
const area = computed(() => displayRect(videoSize.value.w, videoSize.value.h, size.value.w, size.value.h));
const guides = computed(() => selfieGuides(area.value, cardSide.value));
/** Câmera frontal (ou webcam): a imagem aparece espelhada, como num espelho; a foto enviada não é espelhada. */
const mirrored = computed(() => camera.value?.facing !== 'environment');
const analyzer = new SelfieAnalyzer();
const detector = ref(false);
const report = ref<SelfieReport | null>(null);
const startedAt = ref(0);
const now = ref(Date.now());
const rejection = ref<string | null>(null);
/** Motivo da recusa do servidor: só a moldura do que faltou fica vermelha. */
const reason = ref<string | null>(null);
const busy = ref(false);
/** Recusas seguidas: na terceira, a tela diz o que tentar e com quem falar. */
const refusals = ref(0);
let preview: string | null = null;
let attempts = 0;
let flipVotes = 0;
let timer: ReturnType<typeof setTimeout> | undefined;
let clock: ReturnType<typeof setInterval> | undefined;

function layout() {
    const el = stage.value;
    if (el) size.value = { w: el.clientWidth, h: el.clientHeight };
    const v = video.value;
    if (v?.videoWidth) videoSize.value = { w: v.videoWidth, h: v.videoHeight };
}

async function start(deviceId?: string | null) {
    // Uma abertura por vez: duas em paralelo deixariam a primeira câmera ligada, sem ninguém para desligá-la.
    if (opening.value) return;
    opening.value = true;
    error.value = null;
    rejection.value = null;
    try {
        stopCamera(camera.value);
        const handle = await openCamera(deviceId, 'user');
        if (unmounted) return stopCamera(handle);
        camera.value = handle;
        // Sem esperar o detector de rosto: numa internet lenta, a câmera abre e a orientação do rosto entra quando ele chegar.
        loadDetector();
        cameras.value = await listCameras();
        step.value = 'camera';
        await nextTick();
        layout();
        const v = video.value!;
        v.srcObject = camera.value.stream;
        await v.play().catch(() => undefined);
        layout();
        analyzer.reset();
        report.value = null;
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

/** Baixa o detector de rosto (204 KB) uma vez; se falhou, a próxima abertura da câmera tenta de novo. */
function loadDetector() {
    if (!analyzer.ready) void analyzer.load().then((ok) => (detector.value = ok));
}

function stop() {
    clearTimeout(timer);
    stopCamera(camera.value);
    camera.value = null;
    if (video.value) video.value.srcObject = null;
}

/** Análise a cada ~150 ms só para orientar: a foto sai apenas quando a pessoa toca em "Tirar a foto". */
function loop() {
    clearTimeout(timer);
    try {
        look();
    } finally {
        // A pausa conta depois da análise: num celular lento, a tela continua respondendo.
        timer = setTimeout(loop, 150);
    }
}

function look() {
    const v = video.value;
    if (step.value !== 'camera' || busy.value || rejection.value || !v || v.readyState < 2 || !v.videoWidth || !size.value.w) return;
    // A resolução pode mudar com o celular girado: as molduras acompanham o quadro.
    if (v.videoWidth !== videoSize.value.w || v.videoHeight !== videoSize.value.h) layout();
    const r = analyzer.analyze(v, guides.value, mirrored.value, area.value);
    report.value = r;
    // Rosto do outro lado do quadro por ~1 s: a pessoa segura o documento com a outra mão, e as molduras trocam de lado.
    if (r.face.found) {
        const cx = (r.face.x - area.value.x) / Math.max(1, area.value.w);
        flipVotes = (cardSide.value === 'left' ? cx < 0.42 : cx > 0.58) ? flipVotes + 1 : 0;
        if (flipVotes >= 7) swapSide();
    }
}

function swapSide() {
    cardSide.value = cardSide.value === 'left' ? 'right' : 'left';
    flipVotes = 0;
    analyzer.reset();
    report.value = null;
}

async function switchCamera() {
    if (cameras.value.length < 2) return;
    const i = cameras.value.findIndex((c) => c.deviceId === camera.value?.deviceId);
    await start(cameras.value[(i + 1) % cameras.value.length].deviceId);
}

// ---------------------------------------------------------------- foto e verificação no servidor
const faceOk = computed(() => !!report.value?.sharp && report.value.faceOk);
const cardOk = computed(() => !!report.value?.sharp && report.value.cardOk);
const ready = computed(() => faceOk.value && cardOk.value);
/** Disparo manual: com rosto e documento bem enquadrados ou, depois de 3 s tentando, sempre (o servidor confere). */
const canShoot = computed(() => !busy.value && !rejection.value && (ready.value || now.value - startedAt.value > 3000));
const message = computed(() => {
    if (step.value === 'checking') return 'Verificando a selfie…';
    return rejection.value ?? selfieGuidance(report.value, detector.value);
});

interface CaptureResult {
    accepted: boolean;
    message: string;
    reason?: string;
    recognized?: string;
    captured_at?: string;
}

const round = (v: number) => Math.round(v * 1000) / 1000;

async function shoot() {
    const v = video.value;
    if (busy.value || !v || !camera.value) return;
    busy.value = true;
    attempts++;
    try {
        const shot = await captureSelfie(v, guides.value, mirrored.value);
        v.pause();
        if (preview) URL.revokeObjectURL(preview);
        preview = URL.createObjectURL(shot.blob);
        step.value = 'checking';
        const r = report.value;
        const fd = new FormData();
        fd.append('side', 'selfie');
        fd.append('document_type', docType.value);
        fd.append('image', shot.blob, 'selfie.jpg');
        fd.append(
            'meta',
            JSON.stringify({
                source: 'camera',
                auto: false,
                camera: camera.value.label.slice(0, 120),
                facing: camera.value.facing,
                mirrored: mirrored.value,
                video: [v.videoWidth, v.videoHeight],
                crop: [shot.width, shot.height],
                guides: shot.guides,
                layout: cardSide.value,
                metrics: r && {
                    face: { found: r.face.found, ratio: round(r.face.ratio), dx: round(r.face.dx), dy: round(r.face.dy), brightness: Math.round(r.face.brightness) },
                    card: { score: r.cardScore === null ? null : round(r.cardScore), photo: r.docPhoto, density: round(r.card.density), glare: round(r.card.glare), sharpness: Math.round(r.card.sharpness) },
                    detector: detector.value,
                },
                attempt: attempts,
                device: mobile ? 'mobile' : 'desktop',
            }),
        );
        const res = await signingHttp<CaptureResult>(route('signing.identity.store', props.token), 'POST', fd);
        if (res.accepted) {
            refusals.value = 0;
            if (taken.value?.preview) URL.revokeObjectURL(taken.value.preview);
            taken.value = { type: docType.value, recognized: res.recognized ?? '', captured_at: res.captured_at ?? null, preview };
            preview = null;
            stop();
            step.value = 'done';
        } else {
            refusals.value++;
            rejection.value = res.message;
            reason.value = res.reason ?? null;
            step.value = 'camera';
            await v.play().catch(() => undefined);
        }
    } catch (e) {
        rejection.value = captureFailure(e);
        reason.value = null;
        step.value = 'camera';
        await video.value?.play().catch(() => undefined);
    } finally {
        busy.value = false;
    }
}

function retry() {
    rejection.value = null;
    // Câmera desligada com a aba escondida (por exemplo durante "Verificando a selfie…"): abre de novo, senão a tela
    // ficaria preta com o botão Tirar a foto sem efeito.
    if (!camera.value) {
        void start();
        return;
    }
    analyzer.reset();
    report.value = null;
    startedAt.value = Date.now();
    step.value = 'camera';
    void video.value?.play().catch(() => undefined);
}

/** Selfie recusada no computador (a webcam pode não ter resolução ou foco para isso): continuar pelo celular. */
function handoff() {
    stop();
    rejection.value = null;
    step.value = 'handoff';
}

function close() {
    stop();
    emit('close');
}

// ---------------------------------------------------------------- continuar no celular (CaptureHandoff)
watch(
    () => props.photo,
    (p) => {
        // Selfie tirada no celular: a página do computador recebe o resultado pela consulta periódica. Uma selfie nova
        // (outra data) substitui a mostrada, inclusive a miniatura de uma tirada antes neste computador, que o servidor
        // já trocou pela do celular.
        if (p && p.captured_at !== taken.value?.captured_at) {
            if (taken.value?.preview) URL.revokeObjectURL(taken.value.preview);
            taken.value = p;
        }
        if (p && step.value === 'handoff') step.value = 'done';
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
    // Já vai baixando enquanto a pessoa lê as orientações.
    loadDetector();
});
onBeforeUnmount(() => {
    unmounted = true;
    stop();
    clearInterval(clock);
    document.body.style.overflow = '';
    window.removeEventListener('resize', layout);
    window.removeEventListener('keydown', onKey);
    document.removeEventListener('visibilitychange', onVisibility);
    if (taken.value?.preview) URL.revokeObjectURL(taken.value.preview);
    if (preview) URL.revokeObjectURL(preview);
});

/** Recusas que são só do rosto; a do documento é `no_document`, e as demais (luz, foco, envio) valem para a foto toda. */
const FACE_REASONS = ['no_face', 'face_small', 'face_dark'];
const tone = (ok: boolean, failed: boolean) => (rejection.value && failed ? 'stroke-danger-600' : ok ? 'stroke-success-600' : 'stroke-white');
const faceTone = computed(() => tone(faceOk.value, reason.value !== 'no_document'));
const cardTone = computed(() => tone(cardOk.value, !FACE_REASONS.includes(reason.value ?? '')));
const oval = computed(() => {
    const f = guides.value.face;
    return { cx: f.x + f.w / 2, cy: f.y + f.h / 2, rx: f.w / 2, ry: f.h / 2 };
});
const TIPS = [
    { icon: Sun, text: 'Limpe a lente da câmera e fique num lugar claro, com a luz à sua frente (não atrás de você).' },
    { icon: Glasses, text: 'Tire boné e óculos escuros e olhe para a câmera.' },
    { icon: Smartphone, text: 'Segure o celular na frente do rosto, com o braço um pouco dobrado: não precisa esticar.' },
    { icon: IdCard, text: 'Segure o documento ao lado do rosto, fora do plástico, com a foto dele virada para a câmera e sem cobrir o rosto.' },
    { icon: ScanFace, text: 'Encaixe o rosto na moldura oval e o documento no retângulo ao lado, e toque em Tirar a foto.' },
];
const below = computed(() => Math.max(guides.value.face.y + guides.value.face.h, guides.value.card.y + guides.value.card.h) + 18);
</script>

<template>
    <div ref="root" class="ods-camera fixed inset-0 z-[70] flex flex-col bg-nanquim text-white" role="dialog" aria-modal="true" aria-label="Tirar a selfie com o documento" tabindex="-1" @keydown="trapTab">
        <!-- Introdução, conclusão, erro da câmera e continuar no celular -->
        <CaptureCard v-if="step === 'intro' || step === 'done' || step === 'error' || step === 'handoff'" @close="close">
                <template v-if="step === 'intro'">
                    <ScanFace :size="32" class="mb-3 text-accent-600" />
                    <h2 class="pr-10 text-xl font-semibold">Tire uma selfie com seu documento</h2>
                    <p class="mt-1 text-sm text-on-surface-variant">{{ sender.name }} pediu uma foto do seu rosto segurando um documento oficial com foto, para confirmar sua assinatura. A foto é tirada aqui mesmo, pela câmera da frente.</p>

                    <!-- Como segurar: rosto na oval, documento ao lado com a foto virada para a câmera -->
                    <svg viewBox="0 0 240 132" class="mx-auto mt-5 h-32 w-auto" role="img" aria-label="Pessoa segurando o documento ao lado do rosto">
                        <rect x="1" y="1" width="238" height="130" rx="12" class="fill-ink-050" />
                        <g class="text-ink-500" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M112 131c0-24 15-38 36-38s36 14 36 38" />
                            <ellipse cx="148" cy="56" rx="21" ry="26" />
                            <path d="M138 66c5 5 15 5 20 0" />
                        </g>
                        <g class="text-ink-500" fill="currentColor"><circle cx="140" cy="52" r="2.6" /><circle cx="156" cy="52" r="2.6" /></g>
                        <ellipse cx="148" cy="56" rx="31" ry="38" fill="none" class="stroke-success-600" stroke-width="2.5" stroke-dasharray="6 5" />
                        <g>
                            <rect x="36" y="46" width="66" height="42" rx="6" class="fill-white stroke-accent-600" stroke-width="3" />
                            <rect x="43" y="53" width="18" height="23" rx="2" class="fill-accent-100 stroke-accent-600" stroke-width="2" />
                            <path d="M67 57h28M67 65h22M67 73h26" class="stroke-accent-600" stroke-width="2.5" stroke-linecap="round" />
                        </g>
                        <path d="M60 131c4-14 10-24 20-34l12-8" class="text-ink-500" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" />
                        <rect x="84" y="82" width="16" height="20" rx="7" class="fill-white text-ink-500" stroke="currentColor" stroke-width="3" />
                    </svg>

                    <DocTypeChoice v-model="docType" class="mt-5" :types="types" legend="Qual documento você vai segurar?" name="selfie-doc-type" />

                    <div class="mt-5 flex flex-col gap-3 sm:flex-row">
                        <UiButton variant="primary" :loading="opening" class="sm:flex-1" @click="start()"><Camera v-if="!opening" :size="20" />Abrir a câmera</UiButton>
                        <UiButton v-if="!mobile" variant="secondary" @click="step = 'handoff'"><Smartphone :size="20" />Continuar no celular</UiButton>
                    </div>

                    <CaptureTips class="mt-6" title="Dicas para a selfie sair na primeira" :tips="TIPS" />
                    <p class="mt-4 flex gap-2 text-xs text-on-surface-variant"><ShieldCheck :size="16" class="shrink-0" aria-hidden="true" />A foto fica guardada com segurança e é anexada à trilha de assinaturas do documento assinado, que as partes recebem.</p>
                </template>

                <template v-else-if="step === 'done'">
                    <CircleCheck :size="48" class="mb-3 text-success-600" />
                    <h2 class="pr-10 text-xl font-semibold">Selfie aceita</h2>
                    <p class="mt-1 text-sm text-on-surface-variant">Encontramos seu rosto e o documento na foto. Conclua para registrar sua assinatura.</p>
                    <div class="mt-5 flex justify-center">
                        <img v-if="taken?.preview" :src="taken.preview" alt="Sua selfie com o documento" class="max-h-72 w-auto rounded-md border border-outline-control" />
                        <div v-else class="flex h-40 w-32 items-center justify-center rounded-md bg-surface-container-high"><ScanFace :size="40" class="text-ink-500" /></div>
                    </div>
                    <p v-if="taken?.recognized" class="mt-2 text-center text-xs text-on-surface-variant">{{ taken.recognized }}</p>
                    <div class="mt-2 flex justify-center">
                        <UiButton variant="link" :loading="opening" @click="start()"><RotateCcw v-if="!opening" :size="18" />Tirar de novo</UiButton>
                    </div>
                    <InitialsNote v-if="initials" class="mt-5" :text="initials.text" :fit="initials.fit" :pages="initials.pages" :date="initials.date" />
                    <UiButton variant="primary" size="lg" block class="mt-6" @click="emit('done')">{{ confirmLabel ?? 'Concluir assinatura' }}</UiButton>
                </template>

                <CaptureHandoff
                    v-else-if="step === 'handoff'"
                    :token="token"
                    :handoff-url="handoffUrl"
                    hint="Aponte a câmera do celular para o código ou abra o link abaixo nele. Tire a selfie por lá; esta página se atualiza sozinha quando terminar."
                    @back="step = 'intro'"
                />

                <CameraErrorPanel v-else-if="step === 'error' && error" :error="error" :opening="opening" :mobile="mobile" :link="handoffUrl" @retry="start()" @handoff="step = 'handoff'" />
        </CaptureCard>

        <!-- Câmera frontal ao vivo com as molduras do rosto e do documento -->
        <div v-show="step === 'camera' || step === 'checking'" ref="stage" class="relative flex-1 overflow-hidden">
            <!-- Quadro inteiro da câmera (contain): o campo de visão todo, para caber rosto e documento sem esticar o braço -->
            <video ref="video" class="absolute inset-0 h-full w-full object-contain" :class="{ '-scale-x-100': mirrored }" :style="{ objectPosition: `50% ${VIDEO_POS_Y * 100}%` }" autoplay muted playsinline disablepictureinpicture aria-hidden="true" @loadedmetadata="layout" @resize="layout" />

            <svg v-if="size.w" class="pointer-events-none absolute inset-0 h-full w-full" :viewBox="`0 0 ${size.w} ${size.h}`" aria-hidden="true">
                <defs>
                    <mask id="ods-selfie-mask">
                        <rect :width="size.w" :height="size.h" fill="white" />
                        <ellipse :cx="oval.cx" :cy="oval.cy" :rx="oval.rx" :ry="oval.ry" fill="black" />
                        <rect :x="guides.card.x" :y="guides.card.y" :width="guides.card.w" :height="guides.card.h" rx="10" fill="black" />
                    </mask>
                </defs>
                <!-- Fora das molduras escurecido; cada moldura fica verde quando o rosto ou o documento está bem enquadrado -->
                <rect :width="size.w" :height="size.h" class="fill-nanquim/65" mask="url(#ods-selfie-mask)" />
                <ellipse :cx="oval.cx" :cy="oval.cy" :rx="oval.rx" :ry="oval.ry" fill="none" stroke-width="3" class="transition-colors duration-200" :class="faceTone" />
                <rect :x="guides.card.x" :y="guides.card.y" :width="guides.card.w" :height="guides.card.h" rx="10" fill="none" stroke-width="3" class="transition-colors duration-200" :class="cardTone" />
                <!-- Silhueta do documento (some quando ele entra na moldura) -->
                <svg v-if="!report?.cardOk && step === 'camera'" :x="guides.card.x + guides.card.w * 0.12" :y="guides.card.y + guides.card.h * 0.14" :width="guides.card.w * 0.76" :height="guides.card.h * 0.72" viewBox="0 0 160 100" fill="none" stroke="white" stroke-width="3" opacity="0.45">
                    <rect x="6" y="14" width="44" height="58" rx="4" />
                    <circle cx="28" cy="36" r="10" />
                    <path d="M14 66c3-9 25-9 28 0" />
                    <path d="M62 24h86M62 42h70M62 60h80M62 78h50" stroke-linecap="round" />
                </svg>
                <text :x="oval.cx" :y="guides.face.y - 10" text-anchor="middle" class="fill-white text-sm font-medium">Seu rosto</text>
                <text :x="guides.card.x + guides.card.w / 2" :y="guides.card.y - 10" text-anchor="middle" class="fill-white text-sm font-medium">Documento</text>
            </svg>

            <!-- Barra superior -->
            <div class="absolute inset-x-0 top-0 flex items-center gap-3 bg-gradient-to-b from-nanquim/80 to-transparent px-4 pt-4 pb-8">
                <div class="min-w-0 flex-1">
                    <p class="text-lg font-medium">Selfie com documento</p>
                    <p class="truncate text-sm text-white/75">{{ types[docType] }}</p>
                </div>
                <RestartButton class="rounded-full bg-white/10 p-2 hover:bg-white/20" />
                <button type="button" class="rounded-full bg-white/10 p-2 hover:bg-white/20" aria-label="Fechar a câmera" @click="close"><X :size="24" /></button>
            </div>

            <!-- Orientação ao vivo. A recusa fica por cima dos controles, e o espaço acima dela encolhe quando falta altura (celular deitado): o botão sempre aparece inteiro e recebe o toque -->
            <div class="pointer-events-none absolute inset-0 flex flex-col" :class="{ 'z-10': rejection }" aria-live="polite">
                <div :style="{ flexBasis: `${below}px` }" />
                <div class="flex shrink-0 flex-col items-center px-4 pb-3">
                    <p class="max-w-md rounded-full px-4 py-2 text-center text-sm font-medium" :class="rejection ? 'bg-danger-600' : ready ? 'bg-success-600' : 'bg-nanquim/80'">{{ message }}</p>
                    <div v-if="rejection" class="pointer-events-auto mt-3 flex flex-wrap justify-center gap-3">
                        <UiButton variant="secondary" class="!border-white !bg-white !text-on-surface" @click="retry"><RotateCcw :size="20" />Tentar de novo</UiButton>
                        <UiButton v-if="!mobile" variant="secondary" class="!border-white/40 !bg-white/10 !text-white" @click="handoff"><Smartphone :size="20" />Continuar no celular</UiButton>
                    </div>
                    <CaptureStuck v-if="rejection && refusals >= 3" tip="Fique diante de um fundo escuro e liso." :sender="sender" />
                </div>
            </div>

            <!-- Verificando -->
            <div v-if="step === 'checking'" class="absolute inset-0 flex items-center justify-center" role="status"><UiSpinner size="lg" /></div>

            <!-- Controles -->
            <div v-if="step === 'camera'" class="absolute inset-x-0 bottom-0 flex items-center justify-center gap-8 bg-gradient-to-t from-nanquim/85 to-transparent px-6 pt-8 pb-6">
                <button type="button" class="rounded-full bg-white/10 p-3 hover:bg-white/20" aria-label="Trocar o lado do documento" v-tooltip="'Documento do outro lado'" @click="swapSide"><ArrowLeftRight :size="24" /></button>
                <button type="button" class="flex h-[72px] w-[72px] items-center justify-center rounded-full border-4 border-white transition disabled:opacity-40" :disabled="!canShoot" aria-label="Tirar a foto" @click="shoot()">
                    <span class="h-[54px] w-[54px] rounded-full" :class="ready ? 'bg-success-600' : 'bg-white'" />
                </button>
                <button type="button" class="rounded-full bg-white/10 p-3 hover:bg-white/20 disabled:opacity-30" :disabled="cameras.length < 2 || opening" aria-label="Trocar de câmera" @click="switchCamera"><SwitchCamera :size="24" /></button>
            </div>
        </div>
    </div>
</template>
