/** Envio em massa (lote), como sai do BatchController::row(). */
export interface BatchRow {
    id: number;
    name: string;
    status: 'pending' | 'processing' | 'done' | 'canceled';
    status_label: string;
    running: boolean;
    total: number;
    sent: number;
    failed: number;
    user: string | null;
    user_id: number | null;
    user_avatar_url: string | null;
    created_at: string | null;
    finished_at: string | null;
}
