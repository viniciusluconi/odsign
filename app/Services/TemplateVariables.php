<?php

namespace App\Services;

use App\Models\Envelope;
use App\Models\Field;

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
 * O valor vai para `value` (aparece preenchido para quem assina, que confirma ou
 * corrige, e sai no documento) e fica também em `default_value`.
 */
class TemplateVariables
{
    public const SUPPORTED = ['nome', 'cpf', 'cnpj', 'valor', 'data', 'cidade'];

    /** Campos de texto: assinatura, rubrica, data da assinatura, caixas e anexos nunca são preenchidos por variável. */
    protected const FILLABLE = ['name', 'company', 'title', 'text', 'number', 'dropdown', 'note'];

    /** As que são da pessoa que assina, e não do contrato: não passam para outra pessoa no lugar dela (syncRecipients). */
    protected const PERSON = ['nome', 'cpf', 'cnpj'];

    public static function ofPerson(Field $field): bool
    {
        return $field->type === 'name' || in_array(self::normalize((string) $field->label), self::PERSON, true);
    }

    public static function normalize(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = (string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);

        return (string) preg_replace('/[^a-z0-9]+/', '', $value);
    }

    /**
     * @param  array<string, string>  $variables  variáveis gerais (valem para todos os destinatários)
     * @param  array<int, array<string, string>>  $byRecipient  variáveis só de um destinatário (chave: o id dele)
     */
    public function apply(Envelope $envelope, array $variables = [], array $byRecipient = []): void
    {
        foreach ($envelope->fields()->whereIn('type', self::FILLABLE)->get() as $field) {
            $value = $this->match($field, array_merge($variables, $byRecipient[$field->recipient_id] ?? []));
            if ($value === null || ($field->type === 'dropdown' && ! in_array($value, (array) $field->options, true))) {
                continue;
            }
            $value = mb_substr($value, 0, $field->max_length ?: 4000);
            $field->update(['default_value' => $value, 'value' => $value, 'filled_at' => now()]);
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
