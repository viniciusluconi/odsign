<?php

namespace App\Support;

/**
 * Nome da marca (Superadmin › Configurações gerais, config('app.name'); padrão ODSign) e a troca do nome padrão nos textos
 * gerados (referência do produto do assistente, e-mails, push e contrato da API).
 */
final class Brand
{
    public static function name(): string
    {
        return (string) (config('app.name') ?: 'ODSign');
    }

    /** Troca o nome padrão "ODSign" dos textos (e a grafia antiga "OdSign") pelo nome configurado da marca. */
    public static function apply(string $text): string
    {
        return str_replace(['ODSign', 'OdSign'], self::name(), $text);
    }
}
