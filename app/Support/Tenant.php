<?php

namespace App\Support;

/**
 * Conta (tenant) corrente da requisição. Quando nula, o escopo por conta não é aplicado
 * (rotas públicas de assinatura, jobs e área do Superadmin).
 */
class Tenant
{
    protected static ?int $accountId = null;

    public static function set(?int $accountId): void
    {
        static::$accountId = $accountId;
    }

    public static function id(): ?int
    {
        return static::$accountId;
    }

    public static function clear(): void
    {
        static::$accountId = null;
    }

    /** Executa o callback sem escopo de conta. */
    public static function withoutScope(callable $callback): mixed
    {
        $previous = static::$accountId;
        static::$accountId = null;
        try {
            return $callback();
        } finally {
            static::$accountId = $previous;
        }
    }
}
