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
    quickstart: string;
    token: string;
    webhooks: string;
    signature: string;
    events: string;
}
