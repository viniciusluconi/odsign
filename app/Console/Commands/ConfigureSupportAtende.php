<?php

namespace App\Console\Commands;

use App\Models\Integration;
use App\Services\Support\SupportAtende;
use App\Services\Support\SupportTools;
use Illuminate\Console\Command;

/** Liga, desliga e configura o atendimento no Libredesk (docs/integracoes/atendimento.md). Sem opções, mostra a situação. */
class ConfigureSupportAtende extends Command
{
    protected $signature = 'support:atende
        {--on : Liga o chat e as ferramentas}
        {--off : Desliga na hora}
        {--token-hash= : SHA-256 do token das ferramentas, em hexadecimal}
        {--url= : Endereço do Libredesk (https://...)}
        {--inbox= : UUID da caixa do chat no Libredesk}
        {--widget-secret= : Segredo da caixa (Segurança), que assina o login da pessoa no chat do app}
        {--ferramentas : Só imprime as definições das ferramentas em JSON, para cadastrar no Libredesk}
        {--envelopes-from= : Dia (aaaa-mm-dd) do fim do aviso de 30 dias do Acordo, a partir do qual as ferramentas de envelope valem; "nunca" fecha}';

    protected $description = 'Atendimento no Libredesk: chat do app e ferramentas do assistente';

    public function handle(): int
    {
        if ($this->option('ferramentas')) {
            $this->line((string) json_encode(['ferramentas' => SupportTools::definitions()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }
        $integration = Integration::firstOrNew(['type' => SupportAtende::TYPE], ['active' => false]);
        $c = $integration->credentials ?? [];
        $hash = $this->option('token-hash');
        $from = $this->option('envelopes-from');
        $url = $this->option('url');
        $inbox = $this->option('inbox');

        if ($hash !== null && ! preg_match('/^[0-9a-f]{64}$/', $hash)) {
            return $this->fail2('O hash precisa ter 64 caracteres hexadecimais minúsculos.');
        }
        if ($from !== null && $from !== 'nunca' && (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $from, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1]))) {
            return $this->fail2('Informe o dia como aaaa-mm-dd ou "nunca".');
        }
        if ($url !== null && ! preg_match('#^https://[a-z0-9.-]+(:\d+)?/?$#i', $url)) {
            return $this->fail2('Informe o endereço do Libredesk como https://dominio.');
        }
        if ($inbox !== null && ! preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', $inbox)) {
            return $this->fail2('Informe o UUID da caixa.');
        }
        foreach (['token_hash' => $hash, 'url' => $url !== null ? rtrim($url, '/') : null, 'inbox_uuid' => $inbox, 'widget_secret' => $this->option('widget-secret')] as $key => $value) {
            if ($value !== null) {
                $c[$key] = $value;
            }
        }
        if ($from !== null) {
            $c['envelopes_from'] = $from === 'nunca' ? null : $from;
        }
        if ($this->option('on') && empty($c['token_hash'])) {
            return $this->fail2('Informe o hash do token (--token-hash) antes de ligar.');
        }
        $changed = array_filter([$hash, $from, $url, $inbox, $this->option('widget-secret')], fn ($v) => $v !== null) !== [];
        if ($changed || $this->option('on') || $this->option('off')) {
            $active = $this->option('on') || ($integration->active && ! $this->option('off'));
            $integration->fill(['credentials' => $c, 'active' => $active])->save();
        }

        $this->line('Atendimento: '.($integration->active ? 'ligado' : 'desligado'));
        $this->line('Token das ferramentas: '.(empty($c['token_hash']) ? 'sem token' : 'definido'));
        $this->line('Chat no app: '.(empty($c['url']) || empty($c['inbox_uuid']) ? 'sem a caixa' : $c['url'].', caixa '.$c['inbox_uuid'].(empty($c['widget_secret']) ? ', sem login (visitante)' : ', com login')));
        $this->line('Ferramentas de envelope: '.(empty($c['envelopes_from']) ? 'fechadas' : 'a partir de '.$c['envelopes_from']));

        return self::SUCCESS;
    }

    private function fail2(string $message): int
    {
        $this->error($message);

        return self::FAILURE;
    }
}
