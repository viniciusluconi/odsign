/** Configurações › API (`Pages/Settings/Api.vue`): tokens de acesso e webhooks de saída. */
export interface ApiToken {
    id: number;
    name: string;
    created_at: string | null;
    last_used_at: string | null;
}

export interface WebhookDelivery {
    id: number;
    event: string;
    status_code: number | null;
    attempts: number;
    error: string | null;
    delivered_at: string | null;
    created_at: string | null;
}

export interface WebhookRow {
    id: number;
    url: string;
    events: string[];
    active: boolean;
    deliveries: WebhookDelivery[];
}

/** Evento que o webhook pode receber, com o mesmo texto da referência da API (`OpenApiSpec::EVENT_DESCRIPTIONS`). */
export interface WebhookEvent {
    key: string;
    description: string | null;
}

/** Artigos da central de ajuda e referência da API (ausentes com o site desligado). */
export interface ApiDocs {
    reference: string;
    quickstart: string | null;
    token: string | null;
    webhooks: string | null;
    signature: string | null;
    events: string;
}
/** Links de ajuda de uma seção, sem os guias que não existem (central de ajuda desligada). */
export const docLinks = (links: { label: string; href: string | null }[]) => links.filter((l): l is { label: string; href: string } => !!l.href);

/** Aplicativo conectado à conta pelo OAuth (aba Aplicativos conectados). */
export interface ConnectedApp {
    id: number;
    app: { name: string | null; logo_url: string | null; homepage_url: string | null };
    connected_by: string | null;
    connected_at: string | null;
    last_used_at: string | null;
    scopes: { key: string; label: string }[];
}
