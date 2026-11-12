<?php

namespace App\Services\Proofs\Seal;

use App\Support\Cnpj;

/**
 * Confere um certificado de selo antes de aceitá-lo: senha, chave privada correspondente, CNPJ da operadora,
 * vigência, perfil (selo eletrônico em software SE-S ou e-CNPJ A1, os dois com a chave em software), uso da chave,
 * cadeia até uma raiz oficial da ICP-Brasil e situação de revogação. Devolve o relatório completo (para a tela) e a
 * credencial em memória.
 */
class SealCredentialValidator
{
    public const LABELS = [
        'password' => 'Senha do arquivo',
        'key' => 'Chave privada correspondente',
        'cnpj' => 'CNPJ da operadora',
        'validity' => 'Vigência',
        'policy' => 'Perfil do certificado (SE-S ou e-CNPJ A1)',
        'key_usage' => 'Uso da chave (assinatura)',
        'chain' => 'Cadeia até raiz oficial da ICP-Brasil',
        'revocation' => 'Situação de revogação (LCR)',
    ];

    public function __construct(protected Pkcs12Reader $reader, protected CertificateInspector $inspector, protected ChainValidator $chains) {}

    /**
     * @return array{credential: SealCredential, info: array, chain: array, profile: string, development: bool, report: list<array{key: string, label: string, ok: bool|null, detail: string}>}
     *
     * @throws SealValidationException com o relatório quando alguma conferência falha
     */
    public function validate(#[\SensitiveParameter] string $pfx, #[\SensitiveParameter] string $password, ?string $operatorCnpj): array
    {
        $report = [];
        $add = function (string $key, ?bool $ok, string $detail) use (&$report) {
            $report[] = ['key' => $key, 'label' => self::LABELS[$key], 'ok' => $ok, 'detail' => $detail];
        };
        try {
            $credential = $this->reader->read($pfx, $password);
        } catch (SealValidationException $e) {
            if ($e->check === 'password') {
                $add('password', false, $e->getMessage());
            } elseif ($e->check === 'key') {
                $add('password', true, 'Senha aceita.');
                $add('key', false, $e->getMessage());
            } else {
                $add('password', null, $e->getMessage());
            }
            throw new SealValidationException($e->check, $e->getMessage(), $report);
        }
        $add('password', true, 'Senha aceita.');
        $add('key', $credential->matchesCertificate(), 'A chave privada do arquivo corresponde ao certificado.');

        $info = $this->inspector->inspect($credential->certificate);
        $operator = Cnpj::digits($operatorCnpj);
        if (! $operator) {
            $add('cnpj', false, 'Informe o CNPJ da operadora (Superadmin › Integrações › Selo) antes de enviar o certificado.');
        } elseif (! $info['cnpj']) {
            $add('cnpj', false, 'O certificado não traz CNPJ (otherName 2.16.76.1.3.3): não é um certificado de pessoa jurídica da ICP-Brasil.');
        } else {
            $add('cnpj', $info['cnpj'] === $operator, $info['cnpj'] === $operator
                ? 'CNPJ '.Cnpj::format($info['cnpj']).' confere com a operadora.'
                : 'O certificado é do CNPJ '.Cnpj::format($info['cnpj']).', diferente do CNPJ da operadora ('.Cnpj::format($operator).').');
        }

        $now = time();
        $validity = $info['not_before']->getTimestamp() <= $now && $now <= $info['not_after']->getTimestamp();
        $add('validity', $validity, $validity
            ? 'Válido de '.$info['not_before']->format('d/m/Y').' até '.$info['not_after']->format('d/m/Y').'.'
            : ($now < $info['not_before']->getTimestamp() ? 'O certificado só passa a valer em '.$info['not_before']->format('d/m/Y').'.' : 'O certificado expirou em '.$info['not_after']->format('d/m/Y').'.'));

        $profile = SealPolicies::classify($info['policy_oids']);
        $add('policy', in_array($profile, ['SE-S', 'DEV'], true) || ($profile === 'A1' && $info['cnpj']), match ($profile) {
            'SE-S' => 'Selo eletrônico em software (SE-S) da ICP-Brasil.',
            'A1' => $info['cnpj']
                ? 'e-CNPJ A1 (certificado de pessoa jurídica da ICP-Brasil com a chave em software), aceito para o selo.'
                : 'Certificado A1 sem CNPJ: o selo exige um certificado de pessoa jurídica (selo eletrônico SE-S ou e-CNPJ A1).',
            'DEV' => 'Credencial de DESENVOLVIMENTO (fictícia, aceita só fora de produção): o perfil real (SE-S ou e-CNPJ A1) será conferido quando o superadmin enviar o certificado de produção.',
            'SE-H' => 'O certificado é de selo eletrônico em hardware (SE-H), cuja chave fica no HSM e não pode ser exportada para o servidor. Envie um selo eletrônico em software (SE-S) ou um e-CNPJ A1.',
            'A2', 'A3', 'A4' => 'O certificado é do tipo '.$profile.', cuja chave fica em token, cartão ou HSM e não pode ser exportada para o servidor. Envie um selo eletrônico em software (SE-S) ou um e-CNPJ A1.',
            default => 'Política do certificado não reconhecida: o selo aceita selo eletrônico em software (SE-S) ou e-CNPJ A1 da ICP-Brasil ('.(implode(', ', $info['policy_oids']) ?: 'sem políticas').').',
        });

        $ku = strtolower((string) $info['key_usage']);
        $add('key_usage', str_contains($ku, 'digital signature') || str_contains($ku, 'non repudiation'), $ku ? 'Uso da chave: '.$info['key_usage'].'.' : 'O certificado não declara o uso da chave.');

        $chain = $this->chains->validate($credential->certificate, $credential->chain, true);
        $chainOk = $chain['ok'] || in_array($chain['revocation'], ['revoked', 'unknown'], true) && $chain['root'];
        $add('chain', (bool) $chainOk, $chainOk
            ? 'Cadeia: '.implode(' › ', array_column($chain['chain'], 'subject')).($chain['development'] ? ' (raiz de DESENVOLVIMENTO, fictícia)' : '').'.'
            : (string) $chain['error']);
        $add('revocation', match ($chain['revocation']) {
            'good' => true,
            'revoked' => false,
            default => $chainOk ? false : null,
        }, match ($chain['revocation']) {
            'good' => 'Não revogado (LCR de cada nível conferida agora).',
            'revoked' => 'O certificado (ou uma AC da cadeia) está revogado.',
            'unknown' => (string) $chain['revocation_error'],
            default => 'Não conferida: a cadeia não foi validada.',
        });
        if ($profile === 'DEV' && ! $chain['development']) {
            $report = array_map(fn ($r) => $r['key'] === 'policy' ? ['ok' => false, 'detail' => 'Política de desenvolvimento em certificado fora da raiz de desenvolvimento.'] + $r : $r, $report);
        }

        $failed = collect($report)->first(fn ($r) => $r['ok'] !== true);
        if ($failed) {
            throw new SealValidationException($failed['key'], $failed['detail'], $report);
        }

        return ['credential' => $credential->withChain($chain['intermediates']), 'info' => $info, 'chain' => $chain, 'profile' => $profile === 'A1' ? 'e-CNPJ A1' : $profile, 'development' => $chain['development'], 'report' => $report];
    }
}
