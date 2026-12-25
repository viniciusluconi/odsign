<?php

namespace App\Services\Links;

use App\Models\Integration;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Google Web Risk (Superadmin › Integrações): diz se um endereço está na lista de páginas de golpe, vírus ou programa indesejado do Google. Vai a
 * ele só o começo do endereço, até o "?": o que vem depois pode levar o dado de alguém. A chave é lida na hora e não vai para o log; desligada ou sem
 * resposta, ninguém fica parado: o link nasce e a rotina de hora em hora o confere depois (App\Console\Commands\CheckShortLinks).
 */
class WebRisk
{
    public const TYPE = 'web_risk';

    public const THREATS = ['MALWARE', 'SOCIAL_ENGINEERING', 'UNWANTED_SOFTWARE'];

    /** Página que o próprio Google mantém marcada, para testar a conexão. */
    public const MARKED = 'http://testsafebrowsing.appspot.com/s/malware.html';

    protected const ENDPOINT = 'https://webrisk.googleapis.com/v1/uris:search';

    /** Quem está criando o link espera por ela. */
    protected const TIMEOUT = 2;

    public function on(): bool
    {
        return $this->key() !== '';
    }

    /** O endereço é seguro? null: não deu para saber agora (desligada, sem resposta ou recusada). */
    public function safe(string $url): ?bool
    {
        if (($key = $this->key()) === '') {
            return null;
        }
        try {
            return $this->threats($key, $url) === [];
        } catch (ConnectionException|RequestException $e) {
            // Sem o endereço, que é do cliente e vem na mensagem do erro.
            Log::warning('Google Web Risk sem resposta.', ['status' => $e instanceof RequestException ? $e->response->status() : 0]);

            return null;
        }
    }

    /**
     * As ameaças que o Google conhece no endereço.
     *
     * @return list<string>
     *
     * @throws ConnectionException|RequestException
     */
    public function threats(string $key, string $url, int $timeout = self::TIMEOUT): array
    {
        $query = implode('&', array_map(fn (string $t) => 'threatTypes='.$t, self::THREATS)).'&uri='.rawurlencode(self::sent($url));

        return array_values((array) Http::withHeaders(['X-Goog-Api-Key' => $key])->acceptJson()->connectTimeout($timeout)->timeout($timeout)
            ->get(self::ENDPOINT.'?'.$query)->throw()->json('threat.threatTypes', []));
    }

    /** O que vai ao Google: o domínio e o caminho. */
    public static function sent(string $url): string
    {
        $p = parse_url($url) ?: [];

        return ($p['scheme'] ?? 'https').'://'.($p['host'] ?? '').(isset($p['port']) ? ':'.$p['port'] : '').($p['path'] ?? '/');
    }

    protected function key(): string
    {
        return trim((string) Integration::active(self::TYPE)?->credential('api_key'));
    }
}
