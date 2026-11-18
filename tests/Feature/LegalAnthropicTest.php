<?php

namespace Tests\Feature;

use App\Support\LegalInfo;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Anthropic como suboperadora dos Dados do Cliente (assistente virtual do atendimento) só depois do aviso de 30 dias do
 * item 7.2 do Acordo de tratamento de dados, contado à meia-noite de Brasília (LegalInfo::anthropicSubprocessor). Os
 * textos dos documentos legais ficam no site, fora deste app.
 */
class LegalAnthropicTest extends TestCase
{
    public function test_anthropic_counts_as_subprocessor_from_midnight_in_brasilia(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-13 02:59:59', 'UTC')); // 12/12/2026 23:59:59 em Brasília
        $this->assertFalse(LegalInfo::anthropicSubprocessor());

        Carbon::setTestNow(Carbon::parse('2026-12-13 03:00:00', 'UTC')); // 13/12/2026 00:00 em Brasília
        $this->assertTrue(LegalInfo::anthropicSubprocessor());

        Carbon::setTestNow();
    }
}
