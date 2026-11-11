<?php

namespace App\Services\Proofs\Seal;

use App\Support\Der;

/**
 * Políticas da ICP-Brasil usadas pelo selo:
 *  - perfil do certificado pelas OIDs de certificatePolicies (DOC-ICP-04, Tabela 3, com a Resolução CG
 *    ICP-Brasil nº 211/2024): 2.16.76.1.2.201.n = SE-S, 2.16.76.1.2.202.n = SE-H, 2.16.76.1.2.1/2/3/4.n = A1–A4
 *    (e-CNPJ quando trazem CNPJ). O "n" é atribuído a cada AC, por isso o reconhecimento é por prefixo. O selo
 *    aceita SE-S e e-CNPJ A1: a Resolução 211 criou o selo eletrônico para substituir o e-CNPJ, mas o A1 segue
 *    válido na transição. SE-H e A2–A4 guardam a chave em hardware (HSM, token, cartão), que não sai para um .pfx.
 *  - política de assinatura PAdES PA_PAdES_AD_RB v1.3 (DOC-ICP-15.03; OID 2.16.76.1.7.1.11.1.3), cujo hash
 *    interno (o que vai no atributo id-aa-ets-sigPolicyId) é lido do arquivo .der oficial guardado no repositório.
 */
final class SealPolicies
{
    public const SE_S = '2.16.76.1.2.201.';

    public const SE_H = '2.16.76.1.2.202.';

    public const SIGNATURE_POLICIES = [
        'AD_RB_v1_3' => ['oid' => '2.16.76.1.7.1.11.1.3', 'uri' => 'http://politicas.icpbrasil.gov.br/PA_PAdES_AD_RB_v1_3.der', 'file' => 'PA_PAdES_AD_RB_v1_3.der', 'label' => 'PA_PAdES_AD_RB v1.3 (ICP-Brasil)'],
    ];

    public const OID_SIG_POLICY_ID = '1.2.840.113549.1.9.16.2.15';

    public const OID_SPQ_URI = '1.2.840.113549.1.9.16.5.1';

    /** SE-S | SE-H | A1 | A2 | A3 | A4 | DEV | OTHER */
    public static function classify(array $policyOids): string
    {
        foreach ($policyOids as $oid) {
            if (str_starts_with($oid, self::SE_S)) {
                return 'SE-S';
            }
            if (str_starts_with($oid, self::SE_H)) {
                return 'SE-H';
            }
        }
        foreach ($policyOids as $oid) {
            if (preg_match('/^2\.16\.76\.1\.2\.([1-4])\./', $oid, $m)) {
                return 'A'.$m[1];
            }
        }
        if (ChainValidator::devTrustAllowed() && in_array(DevPki::POLICY_SE_S, $policyOids, true)) {
            return 'DEV';
        }

        return 'OTHER';
    }

    /** Política de assinatura configurada (null = PAdES baseline B-B sem política explícita). */
    public static function signaturePolicy(): ?array
    {
        $key = config('proofs.seal.signature_policy', 'AD_RB_v1_3');

        return $key ? (self::SIGNATURE_POLICIES[$key] ?? null) : null;
    }

    /** Atributo assinado id-aa-ets-sigPolicyId com o hash interno da PA (DOC-ICP-15.03, nota 2) e o URI. */
    public static function signaturePolicyAttribute(): ?string
    {
        $policy = self::signaturePolicy();
        if (! $policy) {
            return null;
        }
        $der = (string) @file_get_contents(resource_path('certs/icp-brasil-policies/'.$policy['file']));
        $parts = Der::children(Der::parse($der)['content']);
        $info = Der::children($parts[1]['content']);
        if (Der::decodeOid($info[0]['content']) !== $policy['oid']) {
            throw new \RuntimeException('Arquivo da política de assinatura não corresponde à OID '.$policy['oid'].'.');
        }
        $hash = end($parts)['content'];
        if (! hash_equals(hash('sha256', $parts[0]['raw'].$parts[1]['raw'], true), $hash)) {
            throw new \RuntimeException('Hash interno da política de assinatura não confere.');
        }

        return Der::seq(Der::oid(self::OID_SIG_POLICY_ID), Der::set(Der::seq(
            Der::oid($policy['oid']),
            Der::seq($parts[0]['raw'], Der::octet($hash)),
            Der::seq(Der::seq(Der::oid(self::OID_SPQ_URI), Der::tlv(0x16, $policy['uri']))),
        )));
    }
}
