<?php

namespace App\Console\Commands;

use App\Models\Contact;
use App\Services\Ai\AiReadings;
use App\Services\Ai\DocumentReader;
use App\Services\Ai\RecipientExtractor;
use App\Support\TaxId;
use Illuminate\Console\Command;

/**
 * Teste do Preencher com IA com documentos reais (docs/integracoes/anthropic.md, "Teste com documentos reais"), antes de
 * ligar a funcionalidade para qualquer cliente. Roda o mesmo pedido e o mesmo esquema da função em cada PDF da pasta e
 * compara com o gabarito marcado à mão (gabarito.json na mesma pasta):
 *
 *     { "contrato.pdf": { "signers": [ { "name": "Maria da Silva", "tax_id": "529.982.247-25", "email": null,
 *       "phone": null, "roles": ["lessor"] }, { "name": null, "roles": ["witness"] } ] } }
 *
 * O modelo passa se: lista de quem assina certa em 90% dos documentos, papel principal certo em 90% das pessoas, todo
 * CPF/CNPJ legível certo, nenhum dado inventado e a maioria dos erros marcada com pouca confiança. Cada documento é
 * uma chamada paga à API: só roda com a chave configurada e a autorização do dono. Os documentos não vão para o log;
 * o relatório (--out) guarda só as contagens, sem os dados lidos.
 */
class AiTestRecipients extends Command
{
    protected $signature = 'ai:test-recipients {dir : Pasta com os PDFs e o gabarito.json}
        {--model= : Modelo (padrão: o da integração, ou o Haiku)}
        {--out= : Arquivo JSON com o relatório (só contagens)}
        {--limit=0 : Ler só os primeiros N documentos}';

    protected $description = 'Testa a leitura dos destinatários pela IA com documentos reais e um gabarito';

    public function handle(DocumentReader $reader, RecipientExtractor $extractor): int
    {
        $dir = rtrim((string) $this->argument('dir'), '/');
        $expected = json_decode((string) @file_get_contents("{$dir}/gabarito.json"), true);
        if (! is_array($expected)) {
            $this->error("Não encontrei {$dir}/gabarito.json (veja o formato no topo de app/Console/Commands/AiTestRecipients.php).");

            return self::FAILURE;
        }
        $integration = AiReadings::integration();
        $key = (string) ($integration?->credential('api_key') ?: env('ANTHROPIC_API_KEY', ''));
        if ($key === '') {
            $this->error('Configure a chave em Superadmin › Integrações › Anthropic (ou ANTHROPIC_API_KEY) antes do teste.');

            return self::FAILURE;
        }
        $model = (string) ($this->option('model') ?: AiReadings::model($integration));
        [$inPrice, $outPrice] = config("ai.prices.{$model}") ?? [0, 0];

        $files = array_keys($expected);
        if ((int) $this->option('limit') > 0) {
            $files = array_slice($files, 0, (int) $this->option('limit'));
        }
        $rows = [];
        $totals = ['docs' => 0, 'list_ok' => 0, 'people' => 0, 'roles_ok' => 0, 'tax_ids' => 0, 'tax_ids_ok' => 0, 'invented' => 0, 'errors' => 0, 'errors_flagged' => 0, 'failed' => 0, 'cost_usd' => 0.0, 'seconds' => 0.0];
        foreach ($files as $file) {
            $path = "{$dir}/{$file}";
            if (! is_file($path)) {
                $this->warn("{$file}: arquivo não encontrado, fora da conta.");

                continue;
            }
            $totals['docs']++;
            $started = microtime(true);
            try {
                $doc = $extractor->prepare((string) file_get_contents($path));
                $answer = $reader->read($key, $model, RecipientExtractor::system(), $doc['pdf'], RecipientExtractor::instruction($doc), RecipientExtractor::schema(), (int) config('ai.timeout', 60));
                $got = $extractor->normalize($answer['data'], 0)['recipients'];
            } catch (\Throwable $e) {
                $totals['failed']++;
                $rows[] = [$file, 'falhou', '', '', '', '', round(microtime(true) - $started, 1)];
                $this->warn("{$file}: {$e->getMessage()}");

                continue;
            }
            $seconds = microtime(true) - $started;
            $cost = ($answer['input_tokens'] * $inPrice + $answer['output_tokens'] * $outPrice) / 1_000_000;
            $score = $this->score((array) ($expected[$file]['signers'] ?? []), $got);
            foreach (['people', 'roles_ok', 'tax_ids', 'tax_ids_ok', 'invented', 'errors', 'errors_flagged'] as $k) {
                $totals[$k] += $score[$k];
            }
            $totals['list_ok'] += $score['list_ok'] ? 1 : 0;
            $totals['cost_usd'] += $cost;
            $totals['seconds'] += $seconds;
            $rows[] = [$file, $score['list_ok'] ? 'certa' : 'errada', "{$score['roles_ok']}/{$score['people']}", "{$score['tax_ids_ok']}/{$score['tax_ids']}", $score['invented'], sprintf('US$ %.4f', $cost), round($seconds, 1)];
        }

        $this->table(['Documento', 'Quem assina', 'Papéis', 'CPF/CNPJ', 'Inventados', 'Custo', 'Segundos'], $rows);
        $docs = max(1, $totals['docs']);
        $criteria = [
            'Lista de quem assina certa em 90% dos documentos' => $totals['list_ok'] / $docs >= 0.9,
            'Papel certo em 90% das pessoas' => $totals['people'] === 0 || $totals['roles_ok'] / $totals['people'] >= 0.9,
            'Todo CPF/CNPJ do documento certo' => $totals['tax_ids_ok'] === $totals['tax_ids'],
            'Nenhum dado inventado' => $totals['invented'] === 0,
            'Maioria dos erros com pouca confiança' => $totals['errors'] === 0 || $totals['errors_flagged'] / $totals['errors'] > 0.5,
        ];
        $this->newLine();
        $this->line("Modelo {$model}: {$totals['docs']} documentos, {$totals['failed']} com falha, custo US$ ".number_format($totals['cost_usd'], 4).', '.number_format($totals['seconds'] / $docs, 1).' s por documento.');
        foreach ($criteria as $label => $ok) {
            $this->line(($ok ? '  [passa] ' : '  [falha] ').$label);
        }
        $passed = ! in_array(false, $criteria, true) && $totals['failed'] === 0;
        $this->line($passed ? 'Resultado: passou.' : 'Resultado: não passou.');
        if ($out = $this->option('out')) {
            file_put_contents((string) $out, json_encode(['model' => $model, 'totals' => $totals, 'criteria' => $criteria, 'passed' => $passed, 'documents' => $rows], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $this->info("Relatório em {$out}.");
        }

        return $passed ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Compara a resposta com o gabarito de um documento: as pessoas casam pelo CPF/CNPJ e, sem ele, pelo nome; as
     * testemunhas sem nome casam entre si.
     *
     * @param  list<array<string, mixed>>  $expected
     * @param  list<array<string, mixed>>  $got
     * @return array{list_ok: bool, people: int, roles_ok: int, tax_ids: int, tax_ids_ok: int, invented: int, errors: int, errors_flagged: int}
     */
    public function score(array $expected, array $got): array
    {
        $s = ['list_ok' => true, 'people' => count($expected), 'roles_ok' => 0, 'tax_ids' => 0, 'tax_ids_ok' => 0, 'invented' => 0, 'errors' => 0, 'errors_flagged' => 0];
        $left = $got;
        foreach ($expected as $e) {
            $tax = TaxId::valid($e['tax_id'] ?? null) ? TaxId::normalize($e['tax_id']) : null;
            $name = Contact::nameKey($e['name'] ?? null);
            $idx = null;
            foreach ($left as $i => $g) {
                $same = ($tax !== null && ($g['tax_id'] ?? null) === $tax)
                    || ($name !== '' && Contact::nameKey($g['name'] ?? null) === $name)
                    || ($name === '' && ($g['name'] ?? null) === null && in_array('witness', (array) ($g['roles'] ?? []), true) && in_array('witness', (array) ($e['roles'] ?? []), true));
                if ($same) {
                    $idx = $i;
                    break;
                }
            }
            if ($tax !== null) {
                $s['tax_ids']++;
            }
            if ($idx === null) {
                $s['list_ok'] = false;

                continue;
            }
            $g = $left[$idx];
            unset($left[$idx]);
            $wrong = false;
            if (in_array(($e['roles'] ?? [])[0] ?? null, (array) ($g['roles'] ?? []), true)) {
                $s['roles_ok']++;
            } else {
                $wrong = true;
            }
            if ($tax !== null) {
                ($g['tax_id'] ?? null) === $tax ? $s['tax_ids_ok']++ : $wrong = true;
            }
            // Inventado: veio um dado que o documento não traz (o gabarito diz nulo); só o que a IA preencheu.
            foreach (['tax_id', 'email', 'phone'] as $f) {
                if (empty($e[$f]) && in_array($f, (array) ($g['ai'] ?? []), true)) {
                    $s['invented']++;
                    $wrong = true;
                }
            }
            if ($wrong) {
                $s['errors']++;
                $s['errors_flagged'] += ($g['check'] ?? []) !== [] ? 1 : 0;
            }
        }
        if ($left !== []) {
            $s['list_ok'] = false; // sobrou gente que não assina
        }

        return $s;
    }
}
