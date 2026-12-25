export interface AuthUser {
    id: number;
    name: string;
    email: string;
    initials: string;
    avatar_url: string | null;
    role: 'admin' | 'sender' | 'viewer';
    is_superadmin: boolean;
    account: { id: number; name: string } | null;
}

/** Widget do Libredesk: endereço, caixa e o JWT da pessoa (sem ele, o chat abre como visitante). */
export interface SupportChat {
    baseURL: string;
    inboxID: string;
    userJWT: string | null;
}

export interface SharedProps {
    app: { name: string; env: string; logo_url: string | null; superadmin_logo_url?: string | null; favicon_url: string; superadmin_favicon_url?: string; version: string };
    auth: { user: AuthUser | null; impersonating: { by: string | null; since?: string | null; until?: string | null } | null };
    /** Menu lateral: as pastas e o plano da conta (só para o administrador), com os envelopes por mês (null = sem limite). */
    nav: { folders: { id: number; name: string }[]; plan: { name: string; envelopes: number | null; usage?: { kind: 'usage' | 'overage'; envelopes: number } } | null; links?: boolean } | null;
    features: Record<string, boolean>;
    /** Recursos fora do plano da conta, com o plano mais barato que os tem (cadeado "No plano X" no lugar de esconder). */
    locked: Record<string, string>;
    /**
     * Modos de envio (12/12/2026): a disponibilidade de cada um, para o item Aceite via WhatsApp do menu lateral (`code`:
     * off e not_ready escondem o item, plan põe o cadeado, quota só avisa no clique).
     */
    sendModes: { modes: { key: SendMode; available: boolean; reason: string | null; code: 'off' | 'plan' | 'not_ready' | 'quota' | null }[] } | null;
    /** Contadores do menu: aguardando você (a sua vez de assinar) e os seus rascunhos. Null sem conta. */
    envelopeCounts: { action: number; drafts: number } | null;
    /** Sino do cabeçalho: novas desde a última abertura do painel (contador) e não lidas. */
    notifications: { unseen: number; unread: number } | null;
    /** WhatsApp da plataforma: celular obrigatório nos cadastros quando a confirmação pelo WhatsApp é exigida. */
    platform: { phone_required: boolean } | null;
    /** Central de ajuda e chat do atendimento (Libredesk); null no Superadmin e sem login, e o chat também no "acessar como". */
    help: { url: string | null; contact: string | null; chat: SupportChat | null } | null;
    flash: {
        success: string | null;
        error: string | null;
    };
    errors: Record<string, string>;
    [key: string]: unknown;
}

export type RecipientType = 'signer' | 'in_person_signer' | 'cc' | 'viewer';

export interface DocumentInfo {
    id: number;
    name: string;
    order: number;
    pages: number;
    page_sizes: { w: number; h: number }[] | null;
    size: number;
    /** O PDF enviado não deixava editar, copiar ou imprimir: a restrição não passa para o documento assinado. */
    restricted: boolean;
    /** O PDF enviado já tinha assinatura digital, que não vale no documento assinado: quem enviou baixa o arquivo como veio. */
    digitally_signed: boolean;
    url: string;
}

export interface RecipientInfo {
    id: number;
    type: RecipientType;
    type_label: string;
    role_name: string | null;
    name: string | null;
    email: string | null;
    routing_order: number;
    status: string;
    status_label: string;
    has_access_code: boolean;
    phone: string | null;
    channel: 'email' | 'whatsapp' | 'sms';
    whatsapp_auth: boolean;
    sms_auth: boolean;
    /** Forma de autenticação na assinatura (null: quem não assina ou destinatário anterior à opção, que assina pelos campos). */
    auth_method: AuthMethod | null;
    /** Todas as formas, na ordem das etapas (várias desde 28/11/2026); auth_method é a primeira. */
    auth_methods?: AuthMethod[] | null;
    auth_label: string | null;
    /** CPF ou CNPJ pedido antes de assinar (null: quem não assina ou destinatário anterior à opção) e o número informado. */
    require_tax_id: boolean | null;
    tax_id: string | null;
    /** Papéis na assinatura ("assinar como"): códigos, o texto livre de "Outro" e o nome para mostrar ("Parte e fiador"). */
    sign_as: string[];
    sign_as_label: string | null;
    sign_as_text: string | null;
    /** Rubricar todas as páginas e quando a pessoa rubricou. */
    initials: boolean;
    initialed_at: string | null;
    /** Documentos pedidos a quem assina. */
    attachment_requests: AttachmentRequestInfo[];
    /** Documentos enviados por quem assina (só para quem gerencia o envelope, na página de detalhes). */
    attachments?: RecipientAttachmentInfo[];
    /**
     * Só na tela Preparar: contato da agenda ligado ao destinatário (o escolhido ou o de mesmo nome) com o nome do
     * destinatário (trocar o nome no campo desfaz a ligação) e a opção "Adicionar aos contatos" (null: sem decisão gravada).
     */
    contact_id?: number | null;
    contact_name?: string | null;
    /** E-mail e celular do contato ligado: digitar outro desfaz a ligação (como no envio). */
    contact_email?: string | null;
    contact_phone?: string | null;
    /** Só em Preparar: o celular pela metade de um rascunho. */
    phone_draft?: string | null;
    save_contact?: boolean | null;
    /** Fotos aceitas do documento pessoal (só para quem gerencia o envelope, na página de detalhes). */
    identity_documents?: IdentityDocumentInfo[];
    color_index: number;
    sent_at: string | null;
    delivered_at: string | null;
    signed_at: string | null;
    declined_at: string | null;
    decline_reason: string | null;
}

/** Como a pessoa assina, escolhido no Enviar documento: pelo link pessoal (padrão) ou tudo no WhatsApp. */
export type SendMode = 'link' | 'whatsapp';
export type AuthMethod = 'link' | 'signature' | 'email' | 'sms' | 'whatsapp' | 'document' | 'selfie' | 'whatsapp_sign';

export interface AttachmentRequestInfo {
    id: string;
    name: string;
    help: string | null;
    required: boolean;
}

/** Arquivo que quem assina enviou para um documento pedido (página de assinatura). */
export interface SignerFileInfo {
    id: number;
    name: string;
    size: number;
    mime: string;
    uploaded_at: string | null;
}

/** Documento pedido pelo remetente, com os arquivos já enviados (página de assinatura). */
export interface SignerRequestInfo {
    id: string;
    name: string;
    help: string | null;
    required: boolean;
    files: SignerFileInfo[];
}

export interface RecipientAttachmentInfo {
    id: number;
    request: string;
    name: string;
    mime: string;
    size: number;
    sha256: string;
    uploaded_at: string | null;
    url: string;
}

export interface IdentityDocumentInfo {
    id: number;
    side: 'front' | 'back' | 'selfie';
    side_label: string;
    type_label: string;
    sha256: string;
    captured_at: string | null;
    url: string;
}

export interface FieldInfo {
    id?: number;
    key?: string;
    document_id: number;
    recipient_id: number;
    type: string;
    page: number;
    x: number;
    y: number;
    width: number;
    height: number;
    required: boolean;
    read_only: boolean;
    label: string | null;
    tooltip: string | null;
    default_value: string | null;
    options: string[] | null;
    validation: string;
    max_length: number;
    font: string;
    font_size: number;
    font_color: string;
    value?: string | null;
}

export interface EnvelopeInfo {
    id: string;
    is_template: boolean;
    /** Cartão escolhido no Enviar documento: 'whatsapp' começa cada pessoa na assinatura pelo WhatsApp (null = link). */
    sign_mode?: SendMode | null;
    template_name: string | null;
    template_description: string | null;
    subject: string | null;
    message: string | null;
    status: string;
    status_label: string;
    editable: boolean;
    signing_order_enabled: boolean;
    current_routing_order: number;
    reminder_enabled: boolean;
    reminder_delay_days: number;
    reminder_frequency_days: number;
    expire_enabled: boolean;
    expire_after_days: number;
    expire_warn_days: number;
    allow_reassign: boolean;
    category: string | null;
    sender: { name: string | null; email: string | null };
    folder: string | null;
    void_reason: string | null;
    final_sha256: string | null;
    original_sha256: string | null;
    has_final: boolean;
    has_certificate?: boolean;
    proofs?: EnvelopeProofs;
    created_at: string | null;
    sent_at: string | null;
    completed_at: string | null;
    voided_at: string | null;
    declined_at: string | null;
    expires_at: string | null;
    updated_at: string | null;
    documents: DocumentInfo[];
    recipients: RecipientInfo[];
    fields: FieldInfo[];
}

/** Prova de um envelope concluído (carimbo do tempo ou selo ICP-Brasil); null = não aplicado. */
export interface EnvelopeProofInfo {
    status: 'pending' | 'issued' | 'failed';
    issued: boolean;
    issued_at: string | null;
    verified_at: string | null;
    attempts?: number;
    last_attempt_at?: string | null;
    next_attempt_at: string | null;
    last_error?: string | null;
    sha256?: string | null;
    serial: string | null;
    policy: string | null;
    authority: string | null;
    /** Autoridade do carimbo emitido: FreeTSA ou DigiCert. */
    provider: string | null;
    cnpj: string | null;
    issuer_name: string | null;
    development: boolean;
}

export interface EnvelopeProofs {
    timestamp: EnvelopeProofInfo | null;
    seal: EnvelopeProofInfo | null;
    package: boolean;
}

export interface EnvelopeRow {
    id: string;
    subject: string;
    status: string;
    status_label: string;
    recipients: string;
    progress: number;
    waiting_for: string | null;
    sender: string | null;
    sender_id: number;
    sender_avatar_url: string | null;
    folder_id: number | null;
    updated_at: string | null;
    expires_at: string | null;
    /** Telas do app (fora da API): quantos assinaram de quantos e quem tem a vez agora. */
    signed_count?: number;
    total_count?: number;
    waiting_names?: string[];
}

export interface Paginated<T> {
    data: T[];
    meta: { current_page: number; last_page: number; total: number; per_page?: number; from?: number | null; to?: number | null };
}

/** Como o nome da rubrica cabe no espaço dele, em pontos (App\Services\Pdf\PdfFont::rubric). */
export interface RubricFit {
    size: number;
    x: number;
    y: number;
}
