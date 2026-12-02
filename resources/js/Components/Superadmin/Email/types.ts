// Tipos da página Superadmin › E-mail (MailboxService).
export type MailKind = 'bounce' | 'auto_reply' | 'support' | 'other';
export interface MailAddress { name: string; address: string }
export interface MailFolder { path: string; label: string; total: number; unread: number }
export interface MailRow { uid: number; date: string | null; unseen: boolean; flagged: boolean; subject: string | null; from: MailAddress | null; to: MailAddress[]; hasAttachments: boolean; kind: MailKind | null }
export interface MailPage { folder: string; folders: MailFolder[]; data: MailRow[]; page: number; perPage: number; total: number }
export interface MailMessage {
    uid: number; folder: string; date: string | null; subject: string | null; from: MailAddress | null; to: MailAddress[]; cc: MailAddress[]; replyTo: MailAddress[];
    attachments: { id: string; filename: string | null; contentType: string; size: number }[];
    text: string; html: string; kind: MailKind | null;
    bounce: { email: string | null; status: string | null; detail: string | null } | null;
}
export interface MailSignature { id: string; name: string; html: string; default: boolean }
export interface MailTemplate { id: string; name: string; subject: string; html: string }
export interface MailLibrary { signatures: MailSignature[]; templates: MailTemplate[] }
export type MailAction = 'read' | 'unread' | 'flag' | 'unflag' | 'inbox' | 'spam' | 'trash' | 'delete';
export type ComposeMode = 'new' | 'reply' | 'replyAll' | 'forward';
export interface ComposeSeed { mode: ComposeMode; source?: MailMessage }
export interface MailOverview {
    connected: boolean; enabled: boolean; address: string | null; webhook: boolean; smtpFallback: boolean;
    inbox: { lastRunAt?: string; lastWebhookAt?: string; lastResult?: { processed: number; bounces: number; support: number } };
    inbound: Record<string, number>; bounces: number; suppressed: number;
}

export const KIND: Record<MailKind, { label: string; tone: 'danger' | 'neutral' | 'info' } | null> = {
    bounce: { label: 'Devolução', tone: 'danger' },
    auto_reply: { label: 'Automática', tone: 'neutral' },
    support: { label: 'Atendimento', tone: 'info' },
    other: null,
};

export const who = (a: MailAddress | null | undefined) => (a ? a.name.trim() || a.address : 'Sem remetente');
export const addrList = (list: MailAddress[]) => list.map((a) => (a.name.trim() ? `${a.name} <${a.address}>` : a.address)).join(', ');
export const escapeHtml = (s: string) => s.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c] as string);

const EMAIL_RE = /^[^\s@<>,;]+@[^\s@<>,;]+\.[^\s@<>,;]+$/;
/** Endereços digitados (vírgula, ponto e vírgula ou nova linha; aceita "Nome <email>"). */
export function parseAddresses(value: string): { valid: string[]; invalid: string[] } {
    const valid: string[] = [];
    const invalid: string[] = [];
    for (const p of value.split(/[,;\n]+/).map((x) => x.trim()).filter(Boolean)) {
        const m = p.match(/<([^>]+)>/);
        const email = (m ? m[1] : p).trim().toLowerCase();
        if (EMAIL_RE.test(email)) {
            if (!valid.includes(email)) valid.push(email);
        } else invalid.push(p);
    }
    return { valid, invalid };
}

/** Data curta da lista: hora para hoje, dia e mês no ano, data completa antes disso. */
export function listDate(v: string | null): string {
    if (!v) return '';
    const d = new Date(v);
    const now = new Date();
    if (d.toDateString() === now.toDateString()) return d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
    if (d.getFullYear() === now.getFullYear()) return d.toLocaleDateString('pt-BR', { day: '2-digit', month: 'short' }).replace('.', '');
    return d.toLocaleDateString('pt-BR');
}

export function fileToBase64(file: File): Promise<string> {
    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = () => resolve(String(reader.result).replace(/^data:[^,]*,/, ''));
        reader.onerror = () => reject(reader.error);
        reader.readAsDataURL(file);
    });
}
