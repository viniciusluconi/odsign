/**
 * Códigos por SMS pelo Firebase (App\Services\Sms\FirebasePhoneAuth, docs/integracoes/sms.md).
 *
 * O servidor não envia o SMS: devolve um desafio (flash `firebaseSms` do Inertia ou `firebase` numa resposta JSON) e
 * o navegador pede o SMS ao Firebase com o reCAPTCHA invisível. O código digitado é trocado pelo token de identidade
 * do Firebase, que vai no lugar do código (resolveSmsCode). Se o Firebase não enviar, o código sai pela SMS Mais na
 * hora (rota sms.firebase.fallback), sem a pessoa fazer nada.
 *
 * O SDK é baixado nas telas que podem pedir um código (preloadFirebaseSms), antes do desafio, para o SMS sair sem esperar
 * o download; as conexões com o Google (reCAPTCHA e Authentication) também são abertas antes. A sessão do Firebase fica só na memória (nada no navegador); o desafio em
 * andamento fica na sessionStorage da aba enquanto o código vale, para sobreviver a um recarregamento da página.
 *
 * Código para entrar e recuperação de senha (23/12/2026): aqui só sai o reCAPTCHA (smsCaptcha), que vai com o pedido; o
 * servidor pede o SMS ao Firebase e confere os 6 dígitos, e o celular da conta não chega ao navegador.
 */
import type { Auth } from 'firebase/auth';
import type { InertiaForm } from '@inertiajs/vue3';
import { http } from '@/lib/http';
import { toast } from '@/lib/toast';

/** Cabeçalho que diz ao servidor que este navegador sabe pedir o SMS ao Firebase. */
export const FIREBASE_SMS_HEADER = 'X-Sms-Firebase';

/** Configuração pública do app Web do Firebase. */
export interface FirebaseSmsConfig {
    apiKey: string;
    authDomain: string;
    projectId: string;
    appId: string;
}

export interface FirebaseSmsChallenge {
    handle: string;
    purpose: 'phone' | 'signing';
    phone: string;
    config: FirebaseSmsConfig;
}

interface Pending {
    handle: string;
    purpose: string;
    verificationId: string;
    config: FirebaseSmsChallenge['config'];
    expires: number;
}

const STORAGE_KEY = 'ods.firebaseSms';
const TTL_MS = 10 * 60 * 1000;

type AuthModule = typeof import('firebase/auth');
let loaded: Promise<{ auth: Auth; mod: AuthModule }> | null = null;

/** Firebase e o Authentication, uma vez por página, com a sessão só na memória. */
function load(config: FirebaseSmsChallenge['config']) {
    loaded ??= Promise.all([import('firebase/app'), import('firebase/auth')]).then(([app, mod]) => {
        const instance = app.getApps()[0] ?? app.initializeApp(config);
        const auth = mod.initializeAuth(instance, { persistence: mod.inMemoryPersistence });
        auth.languageCode = 'pt-BR';
        return { auth, mod };
    });
    return loaded.catch((error) => {
        loaded = null;
        throw error;
    });
}

const ORIGINS = ['https://www.google.com', 'https://www.gstatic.com', 'https://identitytoolkit.googleapis.com'];
let preloaded = false;

/**
 * Nas telas que podem pedir um código pelo Firebase (celular e assinatura): baixa o SDK e abre as conexões
 * com o Google antes do desafio, para o pedido do SMS não esperar o download (uma vez por página).
 */
export function preloadFirebaseSms(): void {
    if (preloaded) return;
    preloaded = true;
    for (const href of ORIGINS) {
        const link = document.createElement('link');
        link.rel = 'preconnect';
        link.href = href;
        link.crossOrigin = 'anonymous';
        document.head.appendChild(link);
    }
    void Promise.all([import('firebase/app'), import('firebase/auth')]).catch(() => {
        preloaded = false;
    });
}

function readPending(): Pending | null {
    try {
        const p = JSON.parse(sessionStorage.getItem(STORAGE_KEY) ?? 'null') as Pending | null;
        return p && p.expires > Date.now() ? p : null;
    } catch {
        return null;
    }
}

function savePending(p: Pending | null) {
    try {
        if (p) sessionStorage.setItem(STORAGE_KEY, JSON.stringify(p));
        else sessionStorage.removeItem(STORAGE_KEY);
    } catch {
        // Sem sessionStorage o desafio vale só enquanto a página estiver aberta (fica no `memory`).
    }
    memory = p;
}

let memory: Pending | null = null;
const current = () => readPending() ?? (memory && memory.expires > Date.now() ? memory : null);

function errorCode(error: unknown): string {
    const code = (error as { code?: unknown })?.code;
    return typeof code === 'string' && /^[a-z]+\/[a-z0-9-]{2,60}$/.test(code) ? code : 'auth/unknown';
}

function recaptchaContainer(): HTMLElement {
    let el = document.getElementById('ods-recaptcha');
    if (el) el.remove();
    el = document.createElement('div');
    el.id = 'ods-recaptcha';
    document.body.appendChild(el);
    return el;
}

/** Quanto esperar pelo reCAPTCHA (com folga para um desafio de imagens) antes de pedir o código sem ele. */
const CAPTCHA_MS = 90_000;

/**
 * reCAPTCHA invisível do Firebase para os códigos que o servidor pede (entrar e recuperar a senha): vai no campo
 * `recaptcha` do pedido. Sem a configuração, ou se ele falhar, o campo não vai e o código sai pela SMS Mais.
 */
export async function smsCaptcha(config?: FirebaseSmsConfig | null): Promise<{ recaptcha?: string }> {
    if (!config) return {};
    let timer: ReturnType<typeof setTimeout> | undefined;
    try {
        const { auth, mod } = await load(config);
        const verifier = new mod.RecaptchaVerifier(auth, recaptchaContainer(), { size: 'invisible' });
        try {
            const limit = new Promise<never>((_, reject) => {
                timer = setTimeout(() => reject(new Error('timeout')), CAPTCHA_MS);
            });
            return { recaptcha: await Promise.race([verifier.verify(), limit]) };
        } finally {
            verifier.clear();
        }
    } catch {
        return {};
    } finally {
        clearTimeout(timer);
    }
}

let running: string | null = null;

/** Pede o SMS ao Firebase; se ele não enviar, o mesmo código sai pela SMS Mais. */
export async function startFirebaseSms(challenge: FirebaseSmsChallenge): Promise<void> {
    if (running === challenge.handle) return;
    running = challenge.handle;
    savePending(null);
    try {
        const { auth, mod } = await load(challenge.config);
        const verifier = new mod.RecaptchaVerifier(auth, recaptchaContainer(), { size: 'invisible' });
        try {
            const result = await mod.signInWithPhoneNumber(auth, challenge.phone, verifier);
            savePending({ handle: challenge.handle, purpose: challenge.purpose, verificationId: result.verificationId, config: challenge.config, expires: Date.now() + TTL_MS });
        } finally {
            verifier.clear();
        }
    } catch (error) {
        await fallback(challenge.handle, errorCode(error));
    } finally {
        running = null;
    }
}

async function fallback(handle: string, reason: string) {
    try {
        await http(route('sms.firebase.fallback'), 'POST', { handle, reason });
    } catch (error) {
        toast((error as Error).message || 'Não conseguimos enviar o código. Peça um novo.', 'error');
    }
}

/** Erro do código do Firebase com a mensagem para o campo. */
export class FirebaseSmsError extends Error {}

/**
 * O que enviar no campo do código: com um desafio do Firebase desta finalidade, o token do Firebase depois de
 * conferir os 6 dígitos com ele; sem desafio, o próprio código (SMS Mais, recuperação). Código que
 * o Firebase recusa vai como está: o servidor conta a tentativa e responde.
 *
 * @throws FirebaseSmsError código expirado ou Firebase fora do ar
 */
export async function resolveSmsCode(code: string, purpose: FirebaseSmsChallenge['purpose']): Promise<string> {
    const pending = current();
    const digits = code.replace(/\D+/g, '');
    if (!pending || pending.purpose !== purpose || digits.length !== 6) return code;
    const { auth, mod } = await load(pending.config);
    try {
        const credential = mod.PhoneAuthProvider.credential(pending.verificationId, digits);
        const result = await mod.signInWithCredential(auth, credential);
        const token = await result.user.getIdToken();
        await mod.signOut(auth);
        savePending(null);
        return token;
    } catch (error) {
        const reason = errorCode(error);
        if (reason === 'auth/code-expired' || reason === 'auth/session-expired') {
            savePending(null);
            throw new FirebaseSmsError('O código expirou. Peça um novo.');
        }
        if (reason === 'auth/invalid-verification-code') return code;
        if (reason === 'auth/too-many-requests') throw new FirebaseSmsError('Muitas tentativas. Peça um novo código.');
        throw new FirebaseSmsError('Não conseguimos conferir o código agora. Tente de novo.');
    }
}

/**
 * Envia um formulário do Inertia com o campo `code` trocado pelo token do Firebase quando for o caso. Código errado
 * no Firebase vira o erro do campo, sem ir ao servidor.
 */
export async function submitSmsCode<T extends { code: string }>(form: InertiaForm<T>, purpose: FirebaseSmsChallenge['purpose'], send: () => void): Promise<void> {
    form.clearErrors();
    let value: string;
    try {
        value = await resolveSmsCode(form.code, purpose);
    } catch (error) {
        form.setError('code' as never, (error as Error).message);
        return;
    }
    form.transform((data) => ({ ...data, code: value }));
    send();
    form.transform((data) => ({ ...data }));
}
