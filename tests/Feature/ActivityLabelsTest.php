<?php

namespace Tests\Feature;

use App\Http\Controllers\Superadmin\DashboardController;
use App\Models\ActivityLog;
use App\Models\Concerns\LogsActivity;
use App\Models\User;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * Todo código de ActivityLog::record em app/ tem rótulo legível no Log de atividades (activityLabels.ts) e entra num
 * grupo das pílulas (DashboardController::ACTIVITY_TYPES). Sem isso, o código aparece cru na tela e some dos filtros.
 */
class ActivityLabelsTest extends TestCase
{
    /**
     * Códigos usados no primeiro argumento de ActivityLog::record, lidos pelos tokens do PHP: cada texto literal (também
     * nos dois lados de um ternário) e, quando o texto é concatenado com uma parte variável, o prefixo.
     *
     * @return array{codes: array<string, string>, prefixes: array<string, string>} código => onde aparece
     */
    protected function recordedCodes(): array
    {
        $codes = $prefixes = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $tokens = array_values(array_filter(token_get_all((string) file_get_contents($file->getPathname())), fn ($t) => ! is_array($t) || ! in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
            $where = str_replace(base_path().'/', '', $file->getPathname());
            foreach ($tokens as $i => $t) {
                if (! is_array($t) || $t[1] !== 'ActivityLog' || ($tokens[$i + 1][0] ?? null) !== T_DOUBLE_COLON || ($tokens[$i + 2][1] ?? null) !== 'record' || ($tokens[$i + 3] ?? null) !== '(') {
                    continue;
                }
                // Primeiro argumento: até a vírgula (ou o fecha-parênteses) no nível de fora.
                $depth = 0;
                for ($j = $i + 4; isset($tokens[$j]); $j++) {
                    $tok = $tokens[$j];
                    if (in_array($tok, ['(', '[', '{'], true)) {
                        $depth++;
                    } elseif (in_array($tok, [')', ']', '}'], true)) {
                        if ($depth === 0) {
                            break;
                        }
                        $depth--;
                    } elseif ($tok === ',' && $depth === 0) {
                        break;
                    } elseif (is_array($tok) && $tok[0] === T_CONSTANT_ENCAPSED_STRING) {
                        $value = trim($tok[1], '\'"');
                        if (($tokens[$j + 1] ?? null) === '.') {
                            $prefixes[$value] = $where.':'.$tok[2];
                        } else {
                            $codes[$value] = $where.':'.$tok[2];
                        }
                    }
                }
            }
        }

        return ['codes' => $codes, 'prefixes' => $prefixes];
    }

    /** @return list<string> chaves de um objeto exportado do activityLabels.ts */
    protected function labelKeys(string $const): array
    {
        $ts = (string) file_get_contents(resource_path('js/Components/Superadmin/activityLabels.ts'));
        $this->assertMatchesRegularExpression('/export const '.$const.'[^=]*= \{(.*?)\n\};/s', $ts);
        preg_match('/export const '.$const.'[^=]*= \{(.*?)\n\};/s', $ts, $m);
        preg_match_all("/^\s*'?([a-z0-9_.\-]+)'?\s*:/mi", $m[1], $keys);

        return $keys[1];
    }

    public function test_every_recorded_code_has_a_label_and_a_group(): void
    {
        ['codes' => $codes, 'prefixes' => $prefixes] = $this->recordedCodes();
        $this->assertNotEmpty($codes, 'Nenhum ActivityLog::record encontrado em app/: o leitor de tokens quebrou.');
        $this->assertArrayHasKey('system_', $prefixes);

        $labels = $this->labelKeys('ACTION_LABELS');
        $labelPrefixes = $this->labelKeys('ACTION_PREFIXES');
        $groups = collect(DashboardController::ACTIVITY_TYPES)->flatten()->all();
        $grouped = fn (string $code) => in_array($code, $groups, true) || collect($groups)->contains(fn ($g) => str_ends_with($g, '*') && str_starts_with($code, rtrim($g, '*')));

        $missing = [];
        foreach ($codes as $code => $where) {
            if (! in_array($code, $labels, true) && ! collect($labelPrefixes)->contains(fn ($p) => str_starts_with($code, $p))) {
                $missing[] = "{$code} sem rótulo em activityLabels.ts ({$where})";
            }
            if (! $grouped($code)) {
                $missing[] = "{$code} fora dos grupos de DashboardController::ACTIVITY_TYPES ({$where})";
            }
        }
        foreach ($prefixes as $prefix => $where) {
            if (! in_array($prefix, $labelPrefixes, true)) {
                $missing[] = "prefixo {$prefix} sem rótulo em ACTION_PREFIXES ({$where})";
            }
            if (! in_array($prefix.'*', $groups, true)) {
                $missing[] = "prefixo {$prefix} fora dos grupos (use '{$prefix}*') ({$where})";
            }
        }
        $this->assertSame([], $missing, "Códigos do log sem rótulo ou sem grupo:\n".implode("\n", $missing));
    }

    public function test_every_model_that_records_itself_has_a_name_in_portuguese(): void
    {
        $models = collect(glob(app_path('Models/*.php')))->map(fn ($file) => basename($file, '.php'))
            ->filter(fn ($model) => in_array(LogsActivity::class, class_uses_recursive('App\\Models\\'.$model), true));
        $this->assertContains('SmsAction', $models);
        $this->assertSame([], $models->diff($this->labelKeys('TARGET_LABELS'))->values()->all(), 'Sem nome em TARGET_LABELS (activityLabels.ts).');
    }

    public function test_groups_filter_the_log(): void
    {
        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa);
        ActivityLog::record('system_clear-cache', null, [], 'Limpar cache');
        ActivityLog::record('checkout_paid', null, [], 'Plano ativado');

        $this->get(route('superadmin.activity', ['type' => 'system']))->assertInertia(fn ($p) => $p->where('logs.meta.total', 1)->where('logs.data.0.action', 'system_clear-cache')->where('counts.commercial', 1));
    }
}
