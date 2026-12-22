<?php

namespace App\Services\Proofs\Seal;

use App\Services\Proofs\OpenSsl;
use App\Support\Der;

/**
 * PKI FICTÍCIA de desenvolvimento, para testar o selo e o carimbo sem um certificado real: raiz, AC
 * intermediária, certificado de selo (perfil de desenvolvimento, OID no arco 2.999 "example"), e-CNPJ A1,
 * TSA e LCR. Os nomes dizem "DESENVOLVIMENTO — FICTÍCIO". Nunca é confiável em produção (ChainValidator só lê a
 * raiz de desenvolvimento com APP_ENV diferente de production).
 */
class DevPki
{
    public const POLICY_SE_S = '2.999.76.1.2.1';

    public const HOST = 'http://pki-dev.odsign.invalid';

    public const DEFAULT_CNPJ = '11222333000181';

    public function __construct(protected OpenSsl $openssl) {}

    /**
     * Gera tudo em $dir. Arquivos: root.crt, inter.crt, inter.key, root.key, seal.crt, seal.key, seal.p12,
     * seal-legacy.p12, ecnpj.p12, tsa.crt, tsa.key, root.crl, inter.crl, other-root.crt, foreign.p12.
     *
     * @return array<string, string> nome => caminho
     */
    public function generate(string $dir, string $cnpj = self::DEFAULT_CNPJ, string $password = 'senha-dev-123', string $company = 'EMPRESA FICTICIA DE TESTES LTDA', array $revokedSerials = []): array
    {
        if (app()->environment('production')) {
            throw new \RuntimeException('A PKI de desenvolvimento não pode ser gerada em produção.');
        }
        @mkdir($dir, 0700, true);
        $p = fn ($f) => "{$dir}/{$f}";
        $ext = <<<CNF
        [root]
        basicConstraints = critical,CA:TRUE
        keyUsage = critical,keyCertSign,cRLSign
        subjectKeyIdentifier = hash
        [inter]
        basicConstraints = critical,CA:TRUE,pathlen:0
        keyUsage = critical,keyCertSign,cRLSign
        subjectKeyIdentifier = hash
        authorityKeyIdentifier = keyid
        crlDistributionPoints = URI:{$this->url('root.crl')}
        authorityInfoAccess = caIssuers;URI:{$this->url('root.crt')}
        [seal]
        basicConstraints = critical,CA:FALSE
        keyUsage = critical,digitalSignature,nonRepudiation
        extendedKeyUsage = clientAuth
        certificatePolicies = {$this->policySeS()}
        subjectAltName = @seal_san
        crlDistributionPoints = URI:{$this->url('inter.crl')}
        authorityInfoAccess = caIssuers;URI:{$this->url('inter.crt')}
        authorityKeyIdentifier = keyid
        [seal_san]
        otherName.1 = 2.16.76.1.3.3;OCTETSTRING:{$cnpj}
        [ecnpj_san]
        otherName.1 = 2.16.76.1.3.4;OCTETSTRING:0101198000000000000000000000000000000000000000
        otherName.2 = 2.16.76.1.3.2;OCTETSTRING:RESPONSAVEL FICTICIO DE TESTES
        otherName.3 = 2.16.76.1.3.3;OCTETSTRING:{$cnpj}
        otherName.4 = 2.16.76.1.3.7;OCTETSTRING:000000000000
        [ecnpj]
        basicConstraints = critical,CA:FALSE
        keyUsage = critical,digitalSignature,nonRepudiation,keyEncipherment
        extendedKeyUsage = clientAuth,emailProtection
        certificatePolicies = 2.16.76.1.2.1.999
        subjectAltName = @ecnpj_san
        crlDistributionPoints = URI:{$this->url('inter.crl')}
        authorityKeyIdentifier = keyid
        [tsa]
        basicConstraints = critical,CA:FALSE
        keyUsage = critical,digitalSignature,nonRepudiation
        extendedKeyUsage = critical,timeStamping
        CNF;
        file_put_contents($p('ext.cnf'), $ext);

        $this->req($p('root.key'), $p('root.crt'), '/C=BR/O=ODSign DESENVOLVIMENTO/OU=FICTICIO - NAO E ICP-BRASIL/CN=AC Raiz de Desenvolvimento ODSign FICTICIA', $p('ext.cnf'), 'root');
        $this->req($p('other-root.key'), $p('other-root.crt'), '/C=BR/O=Outra PKI/CN=Raiz Desconhecida FICTICIA', $p('ext.cnf'), 'root');
        $this->issue('inter', '/C=BR/O=ODSign DESENVOLVIMENTO/OU=FICTICIO - NAO E ICP-BRASIL/CN=AC Selo de Desenvolvimento FICTICIA', 'root', $dir, 'inter', 1001);
        $this->issue('seal', "/C=BR/O=ICP-Brasil DESENVOLVIMENTO/OU=Selo Eletronico FICTICIO/CN={$company}/serialNumber={$cnpj}", 'inter', $dir, 'seal', 2001);
        $this->issue('ecnpj', "/C=BR/O=ICP-Brasil DESENVOLVIMENTO/OU=e-CNPJ A1 FICTICIO/CN={$company}:{$cnpj}", 'inter', $dir, 'ecnpj', 2002);
        $this->issue('tsa', '/C=BR/O=ODSign DESENVOLVIMENTO/CN=TSA de Desenvolvimento FICTICIA', 'root', $dir, 'tsa', 3001);
        $this->issue('foreign', "/C=BR/O=Outra PKI/CN={$company}:{$cnpj}", 'other-root', $dir, 'seal', 4001);

        $this->pkcs12($dir, 'seal', ['inter', 'root'], $password, 'seal.p12');
        $this->pkcs12($dir, 'seal', ['inter', 'root'], $password, 'seal-legacy.p12', true);
        $this->pkcs12($dir, 'ecnpj', ['inter', 'root'], $password, 'ecnpj.p12');
        $this->pkcs12($dir, 'foreign', ['other-root'], $password, 'foreign.p12');

        file_put_contents($p('root.crl'), $this->crl($p('root.crt'), $p('root.key'), []));
        file_put_contents($p('inter.crl'), $this->crl($p('inter.crt'), $p('inter.key'), $revokedSerials));
        file_put_contents($p('ts.cnf'), $this->tsConfig($dir));
        file_put_contents($p('tsa.serial'), "01\n");

        return collect(['root.crt', 'inter.crt', 'seal.p12', 'seal-legacy.p12', 'ecnpj.p12', 'foreign.p12', 'tsa.crt', 'tsa.key', 'root.crl', 'inter.crl', 'ts.cnf', 'other-root.crt', 'inter.key', 'root.key'])
            ->mapWithKeys(fn ($f) => [$f => $p($f)])->all();
    }

    public function url(string $file): string
    {
        return self::HOST.'/'.$file;
    }

    protected function policySeS(): string
    {
        return self::POLICY_SE_S;
    }

    protected function req(string $key, string $crt, string $subject, string $extFile, string $section): void
    {
        $this->must(['req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-keyout', $key, '-out', $crt, '-days', '3650', '-subj', $subject, '-sha256', '-extensions', $section, '-config', $this->reqConfig(dirname($key), $extFile)]);
    }

    protected function issue(string $name, string $subject, string $issuer, string $dir, string $section, int $serial): void
    {
        $this->must(['req', '-new', '-newkey', 'rsa:2048', '-nodes', '-keyout', "{$dir}/{$name}.key", '-out', "{$dir}/{$name}.csr", '-subj', $subject, '-config', $this->reqConfig($dir, "{$dir}/ext.cnf")]);
        $this->must(['x509', '-req', '-in', "{$dir}/{$name}.csr", '-CA', "{$dir}/{$issuer}.crt", '-CAkey', "{$dir}/{$issuer}.key", '-set_serial', (string) $serial, '-days', '1825', '-sha256', '-extfile', "{$dir}/ext.cnf", '-extensions', $section, '-out', "{$dir}/{$name}.crt"]);
    }

    protected function pkcs12(string $dir, string $leaf, array $chain, string $password, string $out, bool $legacy = false): void
    {
        file_put_contents("{$dir}/{$out}.chain.pem", implode('', array_map(fn ($c) => file_get_contents("{$dir}/{$c}.crt"), $chain)));
        $args = ['pkcs12', '-export', '-inkey', "{$dir}/{$leaf}.key", '-in', "{$dir}/{$leaf}.crt", '-certfile', "{$dir}/{$out}.chain.pem", '-passout', 'env:ODS_P12_PASS', '-out', "{$dir}/{$out}"];
        if ($legacy) {
            array_push($args, '-legacy');
        }
        $this->must($args, ['ODS_P12_PASS' => $password]);
    }

    protected function reqConfig(string $dir, string $extFile): string
    {
        $path = "{$dir}/req.cnf";
        file_put_contents($path, "[req]\ndistinguished_name = dn\nprompt = no\n[dn]\nCN = x\n".file_get_contents($extFile));

        return $path;
    }

    protected function tsConfig(string $dir): string
    {
        return <<<CNF
        [tsa]
        default_tsa = tsa_config1
        [tsa_config1]
        serial = {$dir}/tsa.serial
        crypto_device = builtin
        signer_cert = {$dir}/tsa.crt
        signer_key = {$dir}/tsa.key
        signer_digest = sha256
        default_policy = 1.2.3.4.1
        digests = sha256
        accuracy = secs:1
        ordering = yes
        tsa_name = yes
        ess_cert_id_chain = no
        ess_cert_id_alg = sha256
        CNF;
    }

    /** LCR v1 assinada pela AC (DER), que vence em $validFor segundos. @param list<int> $revoked números de série revogados */
    public function crl(string $caCrt, string $caKey, array $revoked, int $validFor = 86400 * 7): string
    {
        $info = (new CertificateInspector)->inspect((string) file_get_contents($caCrt));
        $utc = fn (int $t) => Der::tlv(0x17, gmdate('ymdHis', $t).'Z');
        $entries = array_map(fn ($s) => Der::seq(Der::int((int) $s), $utc(time() - 3600)), $revoked);
        $tbs = Der::seq(
            Der::int(1),
            Der::algorithm(Der::OID_SHA256_RSA),
            $info['subject_raw'],
            $utc(time() - 600),
            $utc(time() + $validFor),
            ...($entries ? [Der::seq(...$entries)] : []),
        );
        openssl_sign($tbs, $sig, openssl_pkey_get_private((string) file_get_contents($caKey)), OPENSSL_ALGO_SHA256);

        return Der::seq($tbs, Der::algorithm(Der::OID_SHA256_RSA), Der::tlv(0x03, "\0".$sig));
    }

    /** Resposta RFC 3161 da TSA de desenvolvimento para uma requisição (simula a FreeTSA nos testes). */
    public function timestampReply(string $dir, string $request): string
    {
        return $this->openssl->withTempDir(function (string $tmp) use ($dir, $request) {
            file_put_contents("{$tmp}/req.tsq", $request);
            $this->must(['ts', '-reply', '-config', "{$dir}/ts.cnf", '-queryfile', "{$tmp}/req.tsq", '-out', "{$tmp}/resp.tsr"]);

            return (string) file_get_contents("{$tmp}/resp.tsr");
        });
    }

    protected function must(array $args, array $env = []): void
    {
        $res = $this->openssl->run($args, null, $env, 60);
        if ($res['code'] !== 0) {
            throw new \RuntimeException('PKI de desenvolvimento: openssl '.$args[0].' falhou: '.OpenSsl::reason($res['stderr']));
        }
    }
}
