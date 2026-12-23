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

/**
 * O que dizer quando não há frase do app para mostrar: o pedido não teve resposta (0), algo o barrou antes do app ou o
 * servidor está fora. As frases do app chegam prontas (App\Support\ErrorPage).
 */
export function httpProblem(status: number): string {
    if (status === 0) return 'Sem conexão. Confira a internet e tente de novo.';
    if (status === 413) return 'Arquivo grande demais para enviar (máximo 25 MB).';
    if (status === 429) return 'Muitas tentativas. Aguarde um minuto e tente de novo.';
    if (status >= 500) return 'O servidor não respondeu. Tente de novo em instantes.';
    return `Não foi possível concluir (erro ${status}). Atualize a página e tente de novo.`;
}

/** O fetch sem resposta (sem internet, conexão que caiu no meio) dá TypeError, com a mensagem do navegador em inglês. */
function offline(e: unknown): never {
    throw e instanceof TypeError ? new HttpError(httpProblem(0), 0) : e;
}

/** A página aberta pode acompanhar os pedidos dela: cabeçalhos a mais e o que fazer com uma recusa (useSigningVersion). */
export const pageRequests: { headers?: () => Record<string, string>; refused?: (error: HttpError) => void } = {};

/** Com `keepalive`, o pedido segue mesmo que a página feche em seguida. */
export async function http<T = unknown>(url: string, method = 'GET', body?: unknown, { keepalive = false } = {}): Promise<T> {
    const isForm = body instanceof FormData;
    const res = await fetch(url, {
        method,
        keepalive,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            ...csrfHeader(),
            'X-Requested-With': 'XMLHttpRequest',
            // Códigos por SMS pelo Firebase (lib/firebaseSms.ts): o servidor devolve o desafio em vez de enviar o SMS.
            'X-Sms-Firebase': '1',
            ...pageRequests.headers?.(),
            ...(isForm || body === undefined ? {} : { 'Content-Type': 'application/json' }),
        },
        body: body === undefined ? undefined : isForm ? body : JSON.stringify(body),
    }).catch(offline);
    if (res.status === 204) return undefined as T;
    const data = await res.json().catch((e) => (e instanceof TypeError ? offline(e) : {}));
    if (!res.ok) {
        const errors = (data && data.errors) || {};
        const first = Object.values(errors as Record<string, string[]>)[0]?.[0];
        const error = new HttpError(first || data.message || httpProblem(res.status), res.status, errors);
        pageRequests.refused?.(error);
        throw error;
    }
    return data as T;
}
