package br.com.odsign.core.models

import br.com.odsign.core.domain.Slice
import br.com.odsign.core.domain.Tone
import kotlinx.serialization.Serializable

/** Aviso da central de notificações (o mesmo texto do sino do site, só os de envelopes). */
@Serializable
data class AppNotification(
    val id: Int,
    val type: String,
    val category: String,
    val categoryLabel: String? = null,
    /** Nome do ícone no site (FilePen, Eye, PenLine...), o mesmo do catálogo de ícones do app. */
    val icon: String,
    /** accent, success, danger, warning ou neutral. */
    val tone: String,
    val actor: String? = null,
    val title: String,
    val body: String? = null,
    val url: String? = null,
    val external: Boolean = false,
    val count: Int = 1,
    val read: Boolean,
    val seen: Boolean,
    val createdAt: Date? = null,
    val envelopeId: String? = null,
) {
    val notificationTone: Tone get() = Tone.from(tone)

    /** Ícone do aviso no app: o mesmo nome (e desenho) do site, se o catálogo do app o tem; senão, Info. */
    val iconName: String get() = if (icon in ICONS) icon else "Info"

    /** O mesmo aviso marcado (para a lista mudar na hora, antes da resposta do servidor). */
    fun marking(read: Boolean? = null): AppNotification = copy(read = read ?: this.read, seen = true)

    companion object {
        /** Os ícones dos avisos de envelope (`MobileApp::NOTIFICATION_TYPES`) que o catálogo do app traz. */
        val ICONS = setOf("FilePen", "Eye", "PenLine", "FileCheck", "CircleX", "AlarmClock", "Clock", "Ban", "TriangleAlert", "MessageCircle", "Info")
    }
}

/** Contadores: `unseen` acende o número na aba; `unread` são as não lidas da lista. */
@Serializable
data class NotificationSummary(val unseen: Int, val unread: Int) {
    companion object {
        val ZERO = NotificationSummary(0, 0)
    }
}

@Serializable
data class NotificationPage(val data: List<AppNotification>, val next: String? = null, val summary: NotificationSummary) {
    val slice: Slice<AppNotification> get() = Slice(data, next)
}

/** Resposta das marcações (lida, não lida, excluída): os avisos alterados ou excluídos e os contadores novos. */
@Serializable
data class NotificationUpdate(val ids: List<Int>, val data: NotificationSummary)

/** Abas da lista. A API ainda aceita `archived` (devolve a lista vazia) só pelos apps antigos das lojas. */
enum class NotificationFilter(val raw: String, val label: String) {
    ALL("all", "Todas"),
    UNREAD("unread", "Não lidas");

    companion object {
        fun from(raw: String?): NotificationFilter? = entries.firstOrNull { it.raw == raw }
    }
}

/**
 * Ações de `POST /api/app/notifications/update`. Excluir é definitivo: sem ids, "Excluir lidas" (o servidor exclui só
 * as lidas). A API ainda aceita `archive` (= excluir) e `unarchive` (nada) só pelos apps antigos das lojas.
 */
enum class NotificationAction(val raw: String) {
    READ("read"),
    UNREAD("unread"),
    DELETE("delete");

    /**
     * A lista como fica logo depois da ação, antes da resposta do servidor (sem ids: todas as da lista; ao excluir, só
     * as lidas). Lida na aba Não lidas e excluída saem da lista.
     */
    fun applied(items: List<AppNotification>, ids: List<Int>?, filter: NotificationFilter): List<AppNotification> {
        val targets = (ids ?: items.map { it.id }).toSet()
        return when (this) {
            READ ->
                if (filter == NotificationFilter.UNREAD) {
                    items.filterNot { it.id in targets }
                } else {
                    items.map { if (it.id in targets) it.marking(read = true) else it }
                }
            UNREAD -> items.map { if (it.id in targets) it.marking(read = false) else it }
            DELETE -> items.filterNot { it.id in targets && (ids != null || it.read) }
        }
    }
}
