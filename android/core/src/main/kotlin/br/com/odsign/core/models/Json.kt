package br.com.odsign.core.models

import kotlinx.serialization.KSerializer
import kotlinx.serialization.Serializable
import kotlinx.serialization.descriptors.PrimitiveKind
import kotlinx.serialization.descriptors.PrimitiveSerialDescriptor
import kotlinx.serialization.descriptors.SerialDescriptor
import kotlinx.serialization.encoding.Decoder
import kotlinx.serialization.encoding.Encoder
import kotlinx.serialization.json.Json
import kotlinx.serialization.json.JsonNamingStrategy
import java.time.Instant
import java.time.OffsetDateTime
import java.time.format.DateTimeFormatter
import java.time.format.DateTimeParseException

/**
 * Decodificação das respostas do servidor (Laravel): chaves em snake_case e datas ISO 8601 com fuso
 * (`2026-11-13T23:38:31-03:00`, às vezes com frações de segundo). O que é nulo não vai no JSON enviado.
 */
object JsonCoding {
    val json: Json = Json {
        namingStrategy = JsonNamingStrategy.SnakeCase
        ignoreUnknownKeys = true
        explicitNulls = false
        coerceInputValues = true
    }

    fun parseDate(text: String): Instant? = try {
        OffsetDateTime.parse(text, DateTimeFormatter.ISO_OFFSET_DATE_TIME).toInstant()
    } catch (_: DateTimeParseException) {
        null
    }
}

/** Data ISO 8601 do servidor (com fuso; frações opcionais). */
object InstantSerializer : KSerializer<Instant> {
    override val descriptor: SerialDescriptor = PrimitiveSerialDescriptor("br.com.odsign.Instant", PrimitiveKind.STRING)

    override fun deserialize(decoder: Decoder): Instant {
        val text = decoder.decodeString()
        return JsonCoding.parseDate(text) ?: throw IllegalArgumentException("Data inválida: $text")
    }

    override fun serialize(encoder: Encoder, value: Instant) {
        encoder.encodeString(DateTimeFormatter.ISO_INSTANT.format(value))
    }
}

typealias Date = @Serializable(with = InstantSerializer::class) Instant

/** Resposta com o conteúdo em `data`, como a API do app devolve. */
@Serializable
data class DataEnvelope<T>(val data: T)

@Serializable
data class MessageResponse(val message: String)
