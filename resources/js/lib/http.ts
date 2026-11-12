/** fetch com CSRF e JSON, para autosave e chamadas fora do fluxo Inertia. */
function csrf(): string {
    return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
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
            'X-CSRF-TOKEN': csrf(),
            'X-Requested-With': 'XMLHttpRequest',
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
