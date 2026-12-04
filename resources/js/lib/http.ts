/**
 * fetch com CSRF e JSON, para autosave e chamadas fora do fluxo Inertia.
 *
 * O token vai do cookie XSRF-TOKEN (cabeçalho X-XSRF-TOKEN), que o Laravel renova a cada resposta, como faz o próprio
 * Inertia: o da meta tag é o do carregamento da página e fica velho quando a sessão troca o token sem recarregar (sair
 * e entrar pelo app). Navegadores atuais passam pelo Sec-Fetch-Site same-origin mesmo com o token velho; os antigos
 * (Safari antes do 16.4) dependem do token certo. Sem o cookie, vale a meta tag (X-CSRF-TOKEN, que o Laravel confere
 * antes do X-XSRF-TOKEN: os dois nunca vão juntos).
 */
function csrfHeader(): Record<string, string> {
    const cookie = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    if (cookie) return { 'X-XSRF-TOKEN': decodeURIComponent(cookie[1]) };
    return { 'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '' };
}

export class HttpError extends Error {
    constructor(
        message: string,
        public status: number,
        public errors: Record<string, string[]> = {},
    ) {
        super(message);
    }
}

export async function http<T = unknown>(url: string, method = 'GET', body?: unknown): Promise<T> {
    const isForm = body instanceof FormData;
    const res = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            ...csrfHeader(),
            'X-Requested-With': 'XMLHttpRequest',
            // Códigos por SMS pelo Firebase (lib/firebaseSms.ts): o servidor devolve o desafio em vez de enviar o SMS.
            'X-Sms-Firebase': '1',
            ...(isForm || body === undefined ? {} : { 'Content-Type': 'application/json' }),
        },
        body: body === undefined ? undefined : isForm ? body : JSON.stringify(body),
    });
    if (res.status === 204) return undefined as T;
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
        const errors = (data && data.errors) || {};
        const first = Object.values(errors as Record<string, string[]>)[0]?.[0];
        throw new HttpError(first || data.message || (res.status === 413 ? "Arquivo grande demais para enviar (máximo 25 MB)." : `Erro ${res.status}`), res.status, errors);
    }
    return data as T;
}
