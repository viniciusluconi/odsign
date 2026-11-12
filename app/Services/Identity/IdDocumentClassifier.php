<?php

namespace App\Services\Identity;

use Illuminate\Support\Str;

/**
 * Reconhece, pelo texto lido na foto (OCR), se ela mostra um documento de identificação brasileiro e de qual lado:
 * cabeçalhos e rótulos oficiais impressos (RG/CIN, CNH, carteiras de conselho, CRNM), a zona de leitura mecânica (MRZ)
 * e padrões de data e de CPF. Não identifica a pessoa nem guarda os dados lidos: só quais marcadores apareceram.
 *
 * Frente = lado com a foto do titular (RG antigo: "Carteira de identidade", assinatura e polegar; CNH e CIN: foto e
 * dados); verso = o outro lado (RG antigo: "Registro geral" e filiação; CNH: observações e emissão; CIN: MRZ).
 */
final class IdDocumentClassifier
{
    /**
     * Marcadores normalizados (maiúsculas, sem acento, só letras, números e "<"): [texto, peso, lado, tipo].
     * Peso 2 ou mais = marcador oficial (difícil de aparecer fora de um documento de identificação).
     *
     * @var list<array{0: string, 1: float, 2: 'front'|'back'|null, 3: 'rg'|'cnh'|'other'|null}>
     */
    public const MARKERS = [
        ['REPUBLICA FEDERATIVA DO BRASIL', 3, null, null],
        ['VALIDA EM TODO O TERRITORIO NACIONAL', 3, null, null],
        ['TERRITORIO NACIONAL', 2, null, null],
        // CNH
        ['CARTEIRA NACIONAL DE HABILITACAO', 3, 'front', 'cnh'],
        ['DEPARTAMENTO NACIONAL DE TRANSITO', 3, 'front', 'cnh'],
        ['MINISTERIO DA INFRAESTRUTURA', 2, 'front', 'cnh'],
        ['MINISTERIO DOS TRANSPORTES', 2, 'front', 'cnh'],
        ['MINISTERIO DAS CIDADES', 2, 'front', 'cnh'],
        ['PERMISO DE CONDUCCION', 2, 'front', 'cnh'],
        ['DRIVER LICENSE', 2, 'front', 'cnh'],
        ['1A HABILITACAO', 2, 'front', 'cnh'],
        ['DOC IDENTIDADE', 2, 'front', 'cnh'],
        ['ORG EMISSOR', 2, 'front', 'cnh'],
        ['DATA NASCIMENTO', 1, 'front', 'cnh'],
        ['HABILITACAO', 2, null, 'cnh'],
        ['PERMISSAO', 1, 'front', 'cnh'],
        ['CAT HAB', 2, 'front', 'cnh'],
        ['ASSINATURA DO EMISSOR', 2, 'back', 'cnh'],
        ['ASSINATURA DO PORTADOR', 2, null, 'cnh'],
        ['OBSERVACOES', 2, 'back', 'cnh'],
        ['DATA EMISSAO', 2, 'back', 'cnh'],
        ['SENATRAN', 2, null, 'cnh'],
        ['DENATRAN', 2, null, 'cnh'],
        ['CONTRAN', 2, null, 'cnh'],
        ['DETRAN', 2, null, 'cnh'],
        ['RENACH', 2, null, 'cnh'],
        // RG antigo e Carteira de Identidade Nacional (CIN)
        ['CARTEIRA DE IDENTIDADE', 3, 'front', 'rg'],
        ['REGISTRO GERAL', 3, 'back', 'rg'],
        ['INSTITUTO DE IDENTIFICACAO', 2, null, 'rg'],
        ['SEGURANCA PUBLICA', 2, null, 'rg'],
        ['ASSINATURA DO TITULAR', 2, 'front', 'rg'],
        ['ASSINATURA DO DIRETOR', 2, 'back', 'rg'],
        ['POLEGAR DIREITO', 2, 'front', 'rg'],
        ['DATA DE EXPEDICAO', 2, 'back', 'rg'],
        ['DOC ORIGEM', 2, 'back', 'rg'],
        ['NOME SOCIAL', 2, 'front', 'rg'],
        ['7 116', 2, 'back', 'rg'],
        ['ORGAO EXPEDIDOR', 2, 'back', null],
        ['LOCAL DE EMISSAO', 2, 'back', null],
        ['DATA DE EMISSAO', 2, 'back', null],
        ['DATE OF BIRTH', 1, 'front', null],
        ['NATIONALITY', 1, 'front', null],
        // Outros documentos oficiais com foto
        ['CARTEIRA DE IDENTIDADE PROFISSIONAL', 3, 'front', 'other'],
        ['ORDEM DOS ADVOGADOS DO BRASIL', 3, 'front', 'other'],
        ['REGISTRO NACIONAL MIGRATORIO', 3, null, 'other'],
        ['CONSELHO REGIONAL', 2, null, 'other'],
        ['CONSELHO FEDERAL', 2, null, 'other'],
        ['POLICIA FEDERAL', 2, null, null],
        ['CARTEIRA FUNCIONAL', 2, null, 'other'],
        // Rótulos comuns (sozinhos não bastam: aparecem também em formulários e contratos)
        ['DATA DE NASCIMENTO', 1, null, null],
        ['NACIONALIDADE', 1, 'front', null],
        ['NATURALIDADE', 1, 'back', null],
        ['IDENTIDADE', 1, null, null],
        ['MINISTERIO', 1, null, null],
        ['FILIACAO', 1, null, null],
        ['VALIDADE', 1, null, null],
        ['REGISTRO', 1, null, null],
        ['BRASIL', 1, null, null],
        ['SEXO', 1, 'front', null],
        ['CPF', 1, null, null],
        ['ASSINATURA', 0.5, null, null],
        ['NOME', 0.5, null, null],
    ];

    /**
     * @return array{document: bool, side: 'front'|'back'|null, type: 'rg'|'cnh'|'other'|null, score: float, strong: float, front_score: float, back_score: float, mrz: string|null, markers: list<string>}
     */
    public function classify(string $text): array
    {
        $normalized = self::normalize($text);
        $markers = self::MARKERS;
        usort($markers, fn ($a, $b) => strlen($b[0]) <=> strlen($a[0]));
        $used = [];
        $found = [];
        foreach ($markers as [$phrase, $weight, $side, $type]) {
            $at = $this->find($normalized, $phrase, $used);
            if ($at === null) {
                continue;
            }
            $used[] = [$at, $at + strlen($phrase)];
            $found[] = ['phrase' => $phrase, 'weight' => (float) $weight, 'side' => $side, 'type' => $type];
        }
        $mrz = $this->mrz($text);
        $dates = min(2, (int) preg_match_all('#\b\d{2}\s?[/.-]\s?\d{2}\s?[/.-]\s?\d{4}\b#', $text));
        $cpf = preg_match('/\b\d{3}\.?\s?\d{3}\.?\s?\d{3}\s?-?\s?\d{2}\b/', $text) ? 1 : 0;

        $weights = array_column($found, 'weight');
        $strong = array_sum(array_filter($weights, fn ($w) => $w >= 2)) + ($mrz ? 4 : 0);
        $score = array_sum($weights) + ($mrz ? 4 : 0) + $dates + $cpf;
        $sideScore = fn (string $side) => array_sum(array_map(fn ($f) => $f['side'] === $side ? $f['weight'] : 0, $found));
        $front = $sideScore('front');
        // MRZ de cartão (TD1, "IDBRA") fica no verso da CIN.
        $back = $sideScore('back') + ($mrz === 'td1' ? 3 : 0);
        $types = [];
        foreach ($found as $f) {
            if ($f['type']) {
                $types[$f['type']] = ($types[$f['type']] ?? 0) + $f['weight'];
            }
        }
        if ($mrz === 'td1') {
            $types['rg'] = ($types['rg'] ?? 0) + 3;
        }
        arsort($types);

        return [
            'document' => $mrz !== null || ($strong >= 3 && $score >= 5) || ($strong >= 2 && $score >= 6),
            'side' => $front >= $back + 2 ? 'front' : ($back >= $front + 2 ? 'back' : null),
            'type' => $types ? array_key_first($types) : null,
            'score' => $score,
            'strong' => $strong,
            'front_score' => $front,
            'back_score' => $back,
            'mrz' => $mrz,
            'markers' => array_column($found, 'phrase'),
        ];
    }

    /** Maiúsculas sem acento, só letras, números e "<", com um espaço entre as palavras. */
    public static function normalize(string $text): string
    {
        $text = Str::upper(Str::ascii($text));

        return trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^A-Z0-9<]+/', ' ', $text)));
    }

    /**
     * Posição do marcador no texto fora dos trechos já usados por marcadores maiores. Marcadores longos admitem erros
     * de leitura (cerca de 1 a cada 7 letras); os curtos só valem como palavra inteira e exata.
     *
     * @param  list<array{0: int, 1: int}>  $used
     */
    protected function find(string $text, string $phrase, array $used): ?int
    {
        $len = strlen($phrase);
        $offset = 0;
        while (($at = strpos($text, $phrase, $offset)) !== false) {
            if ($this->bounded($text, $at, $len) && ! $this->overlaps($at, $len, $used)) {
                return $at;
            }
            $offset = $at + 1;
        }
        if ($len < 10) {
            return null;
        }
        $max = intdiv($len, 7);
        $last = strlen($text) - $len;
        for ($i = 0; $i <= $last; $i++) {
            if (($i > 0 && $text[$i - 1] !== ' ') || $this->overlaps($i, $len, $used)) {
                continue;
            }
            if (levenshtein(substr($text, $i, $len), $phrase) <= $max) {
                return $i;
            }
        }

        return null;
    }

    protected function bounded(string $text, int $at, int $len): bool
    {
        return ($at === 0 || $text[$at - 1] === ' ') && ($at + $len >= strlen($text) || $text[$at + $len] === ' ');
    }

    /** @param  list<array{0: int, 1: int}>  $used */
    protected function overlaps(int $at, int $len, array $used): bool
    {
        foreach ($used as [$from, $to]) {
            if ($at < $to && $at + $len > $from) {
                return true;
            }
        }

        return false;
    }

    /**
     * Zona de leitura mecânica: linha longa só com letras, números e vários "<". Devolve o formato (td1 = cartão,
     * td3 = passaporte, generic) ou null.
     */
    protected function mrz(string $text): ?string
    {
        foreach (preg_split('/\R/', Str::upper($text)) ?: [] as $line) {
            $line = str_replace(['«', '‹', '〈'], '<', (string) preg_replace('/\s+/', '', $line));
            $valid = (int) preg_match_all('/[A-Z0-9<]/', $line);
            if (strlen($line) < 25 || substr_count($line, '<') < 4 || $valid / max(1, strlen($line)) < 0.9) {
                continue;
            }

            return match (true) {
                (bool) preg_match('/^I[A-Z<]BRA/', $line) => 'td1',
                (bool) preg_match('/^P[A-Z<]BRA/', $line) => 'td3',
                default => 'generic',
            };
        }

        return null;
    }
}
