<?php

namespace Tests\Concerns;

use App\Services\Docs\OpenApiSpec;

/**
 * Compara uma resposta de verdade com o contrato da API v1 (OpenApiSpec): campo que o contrato não tem, tipo, nulo ou valor
 * que ele não prevê e campo obrigatório que falta.
 */
trait MatchesOpenApi
{
    /** @return list<string> as diferenças, com o caminho do campo */
    protected function contractErrors(mixed $value, string $schema, string $path = 'data'): array
    {
        return $this->compare($value, ['$ref' => "#/components/schemas/{$schema}"], $path);
    }

    /** @param  array<string, mixed>  $schema */
    private function compare(mixed $value, array $schema, string $path): array
    {
        $schema = $this->flatten($schema);
        if (isset($schema['oneOf'])) {
            $errors = array_map(fn (array $s) => $this->compare($value, $s, $path), $schema['oneOf']);

            return in_array([], $errors, true) ? [] : $errors[0];
        }
        $type = match (true) {
            $value === null => 'null',
            is_bool($value) => 'boolean',
            is_int($value) => 'integer',
            is_float($value) => 'number',
            is_string($value) => 'string',
            default => array_is_list($value) ? 'array' : 'object',
        };
        $accepted = (array) ($schema['type'] ?? $type);
        if (! in_array($type, $accepted, true) && ! ($type === 'integer' && in_array('number', $accepted, true)) && ! ($value === [] && in_array('object', $accepted, true))) {
            return ["{$path}: veio {$type}, o contrato diz ".implode(' ou ', $accepted)];
        }
        if (isset($schema['enum']) && ! in_array($value, $schema['enum'], true)) {
            return ["{$path}: ".json_encode($value, JSON_UNESCAPED_UNICODE).' não está na lista do contrato'];
        }
        $errors = [];
        if ($type === 'array') {
            foreach ($value as $i => $item) {
                array_push($errors, ...$this->compare($item, $schema['items'] ?? [], "{$path}.{$i}"));
            }
        }
        if ($type === 'object') {
            foreach (array_diff($schema['required'] ?? [], array_keys($value)) as $missing) {
                $errors[] = "{$path}.{$missing}: falta na resposta";
            }
            foreach ($value as $key => $item) {
                $property = $schema['properties'][$key] ?? $schema['additionalProperties'] ?? (isset($schema['properties']) ? null : []);
                array_push($errors, ...($property === null ? ["{$path}.{$key}: não está no contrato"] : $this->compare($item, $property, "{$path}.{$key}")));
            }
        }

        return $errors;
    }

    /** O esquema com as referências e as partes de `allOf` juntas. */
    private function flatten(array $schema): array
    {
        static $components = null;
        $components ??= OpenApiSpec::document()['components']['schemas'];
        $parts = $schema['allOf'] ?? [];
        if (isset($schema['$ref'])) {
            array_unshift($parts, $components[basename($schema['$ref'])]);
        }
        unset($schema['$ref'], $schema['allOf']);
        foreach ($parts as $part) {
            $part = $this->flatten($part);
            $schema += $part;
            foreach (['properties', 'required'] as $key) {
                if (isset($part[$key])) {
                    $schema[$key] = $key === 'required' ? array_unique([...($schema[$key] ?? []), ...$part[$key]]) : ($schema[$key] ?? []) + $part[$key];
                }
            }
        }

        return $schema;
    }
}
