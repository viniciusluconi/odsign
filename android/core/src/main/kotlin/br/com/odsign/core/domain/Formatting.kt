package br.com.odsign.core.domain

import java.time.Duration
import java.time.Instant
import java.time.ZoneId
import java.time.format.DateTimeFormatter
import java.time.temporal.ChronoUnit
import java.util.Locale

/** Datas e tamanhos em português do Brasil, no fuso de Brasília por padrão (como o site). */
object Formatting {
    var zone: ZoneId = ZoneId.of("America/Sao_Paulo")
    private val locale = Locale.forLanguageTag("pt-BR")

    private fun formatter(pattern: String): DateTimeFormatter = DateTimeFormatter.ofPattern(pattern, locale).withZone(zone)

    /** 13/11/2026 */
    fun date(date: Instant?): String = date?.let { formatter("dd/MM/yyyy").format(it) } ?: "—"

    /** 13/11/2026 às 14:05 */
    fun dateTime(date: Instant?): String = date?.let { formatter("dd/MM/yyyy 'às' HH:mm").format(it) } ?: "—"

    private fun daysBetween(from: Instant, to: Instant): Long =
        ChronoUnit.DAYS.between(from.atZone(zone).toLocalDate(), to.atZone(zone).toLocalDate())

    /** agora, há 5 min, há 3 h, ontem, há 3 dias e, depois de uma semana, a data. */
    fun relative(date: Instant?, now: Instant = Instant.now()): String {
        if (date == null) return ""
        val seconds = Duration.between(date, now).seconds
        if (seconds < 60) return "agora"
        if (seconds < 3600) return "há ${seconds / 60} min"
        val days = daysBetween(date, now)
        return when {
            days == 0L -> "há ${seconds / 3600} h"
            days == 1L -> "ontem"
            days < 7 -> "há $days dias"
            else -> date(date)
        }
    }

    /** Prazo do envelope: "Expira hoje", "Expira amanhã", "Expira em 3 dias", "Expira em 20/12/2026" ou "Expirou em…". */
    fun expiry(date: Instant?, now: Instant = Instant.now()): String? {
        if (date == null) return null
        if (date.isBefore(now)) return "Expirou em ${date(date)}"
        return when (val days = daysBetween(now, date)) {
            0L -> "Expira hoje"
            1L -> "Expira amanhã"
            in 2L..7L -> "Expira em $days dias"
            else -> "Expira em ${date(date)}"
        }
    }

    /** Prazo curto, para destacar: verdadeiro se expira em até 7 dias. */
    fun isExpiringSoon(date: Instant?, now: Instant = Instant.now()): Boolean {
        if (date == null || date.isBefore(now)) return false
        return Duration.between(now, date).seconds <= 7 * 24 * 3600
    }

    /** 850 KB, 1,2 MB */
    fun fileSize(bytes: Long?): String {
        if (bytes == null || bytes <= 0) return ""
        if (bytes < 1024 * 1024) return "${maxOf(1, bytes / 1024)} KB"
        val mb = bytes.toDouble() / 1024 / 1024
        return String.format(Locale.ROOT, "%.1f", mb).replace('.', ',') + " MB"
    }

    /** "1 página", "3 páginas" */
    fun pages(count: Int?): String {
        if (count == null || count <= 0) return ""
        return if (count == 1) "1 página" else "$count páginas"
    }

    /** Número na aba: até 99, depois "99+". */
    fun badge(count: Int): String? = if (count <= 0) null else if (count > 99) "99+" else count.toString()
}
