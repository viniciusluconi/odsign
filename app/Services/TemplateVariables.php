<?php

namespace App\Services;

use App\Models\Envelope;

/**
 * Motor mínimo de variáveis de modelos (roadmap v3, P0.1).
 *
 * Preenche campos em branco do envelope criado a partir de um modelo, pelo
 * rótulo do campo ou pelo tipo. NÃO substitui texto dentro do PDF: sem o
 * editor de campos não há como saber onde o texto está no documento, e o
 * campo posicionado continua sendo o lugar certo para o dado aparecer no
 * documento assinado.
 *
 * Chaves suportadas: `nome`, `cpf`, `cnpj`, `valor`, `data` e `cidade`.
 *
 * - `nome` preenche campos do tipo `name` e campos com rótulo "nome";
 * - `cpf` / `cnpj` preenchem campos com rótulo "cpf" / "cnpj". O número só
 *   vai para o campo: o `tax_id` digitado por quem assina nunca é preenchido
 *   por variável, e o signatário continua digitando o CPF/CNPJ quando o
 *   modelo pede (`require_tax_id`);
 * - `valor` preenche campos do tipo `number` e campos com rótulo "valor";
 * - `data` preenche campos de texto com rótulo "data". O campo `date_signed`
 *   é automático e nunca é tocado;
 * - `cidade` preenche campos com rótulo "cidade".
 *
 * Campos só de leitura recebem o valor em `default_value` e em `value`; os
 * demais recebem só `default_value` (quem assina confirma ou corrige).
 */
class TemplateVariables
{
    public const SUPPORTED = ['nome', 'cpf', 'cnpj', 'valor', 'data', 'cidade'];

    public static function normalize(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = (string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);

        return (string) preg_replace('/[^a-z0-9]+/', '', $value);
    }

    /**
     * @param  array<string, string>  $variables  variáveis gerais (valem para todos os destinatários)
     * @param  array<string, array<string, string>>  $byRole  variáveis por papel (chave: `role_name` normalizado)
     */
    public function apply(Envelope $envelope, array $variables = [], array $byRole = []): void
    {
        $envelope->loadMissing(['fields.recipient', 'recipients']);

        foreach ($envelope->fields as $field) {
            if ($field->type === 'date_signed') {
                continue;
            }
            $vars = $variables;
            $role = $field->recipient?->role_name;
            if ($role !== null && isset($byRole[self::normalize($role)])) {
                $vars = array_merge($vars, $byRole[self::normalize($role)]);
            }
            $value = $this->match($field, $vars);
            if ($value === null) {
                continue;
            }
            $field->update(['default_value' => $value] + ($field->read_only ? ['value' => $value] : []));
        }
    }

    protected function match(object $field, array $variables): ?string
    {
        $label = self::normalize((string) ($field->label ?? ''));
        foreach (self::SUPPORTED as $key) {
            $value = $variables[$key] ?? null;
            if ($value === null || (string) $value === '') {
                continue;
            }
            if ($label !== '' && $label === self::normalize($key)) {
                return (string) $value;
            }
        }

        return match ($field->type) {
            'name' => isset($variables['nome']) && (string) $variables['nome'] !== '' ? (string) $variables['nome'] : null,
            'number' => isset($variables['valor']) && (string) $variables['valor'] !== '' ? (string) $variables['valor'] : null,
            default => null,
        };
    }
}
