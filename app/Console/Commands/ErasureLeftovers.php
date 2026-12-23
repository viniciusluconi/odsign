<?php

namespace App\Console\Commands;

use App\Jobs\DeleteStoredFiles;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\ApiToken;
use App\Models\Envelope;
use App\Models\EnvelopeBatchRow;
use App\Models\Signup;
use App\Models\SmsMessage;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserSignature;
use App\Models\WebhookDelivery;
use App\Services\PersonalTraces;
use App\Services\Storage\DocumentStorage;
use App\Support\SignupOrigin;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * O que não tem mais dono no banco e no armazenamento, de exclusões anteriores (a de hoje leva tudo junto,
 * App\Services\Erasure), e as cópias sem uso: a do cadastro já concluído, a assinatura trocada e o código de clique que não é o
 * do Google Ads. Os códigos de verificação e os avisos do sino saem sozinhos, em 30 e em 90 dias. Sem opção, só mostra.
 *
 * Os arquivos pedem uma opção à parte: com o banco errado (uma cópia, outro ambiente), todos pareceriam sem dono.
 */
class ErasureLeftovers extends Command
{
    protected $signature = 'erasure:leftovers
        {--apagar : Apaga do banco o que a lista mostra}
        {--arquivos : Com --apagar, apaga também as pastas sem dono do armazenamento em uso}';

    protected $description = 'Mostra (e, com --apagar, apaga) os dados sem dono de exclusões anteriores';

    public function handle(PersonalTraces $traces, DocumentStorage $storage): int
    {
        $found = [...$this->messages($traces), $this->deliveries(), $this->batchRows(), ...$this->activity(), ...$this->signups($traces), $this->signatures($storage), ...$this->clicks()];
        [$folders, $total] = $this->folders($storage);
        $this->table(['O que ficou', 'Onde', 'Quantos'], [
            ...array_map(fn (array $f) => array_slice($f, 0, 3), $found),
            ['Pastas de arquivos sem dono', "armazenamento ({$storage->diskName()})", $folders === null ? 'sem resposta' : count($folders)." de {$total}"],
        ]);
        if ($this->output->isVerbose()) {
            $this->line($folders ?? []);
        }
        if (! $this->option('apagar')) {
            $this->info('Nada foi apagado. Para apagar do banco, rode de novo com --apagar; para apagar também os arquivos, com --apagar --arquivos (com -v, a lista das pastas).');

            return self::SUCCESS;
        }
        foreach ($found as [, , $count, $erase]) {
            if ($count) {
                DB::transaction($erase);
            }
        }
        $files = $this->option('arquivos') && $folders;
        if ($files) {
            array_map(fn (string $folder) => DeleteStoredFiles::dispatch($folder), $folders);
        }
        $this->info('Apagado do banco.'.($files ? ' As pastas saem pela fila.' : ''));

        return self::SUCCESS;
    }

    /** @return list<array{0: string, 1: string, 2: int, 3: Closure}> o que é, a tabela, quantos e como apagar */
    protected function messages(PersonalTraces $traces): array
    {
        return collect(PersonalTraces::MESSAGES)->map(function (array $columns, string $model) use ($traces) {
            $table = (new $model)->getTable();
            $orphans = fn (Builder $q) => $q
                ->where(fn (Builder $w) => $w->whereNotNull('envelope_id')
                    ->whereNotExists(Envelope::withoutGlobalScopes()->whereColumn('envelopes.id', "{$table}.envelope_id"))
                    ->where(fn (Builder $c) => $c->where('to', '!=', '')->orWhereNotNull(array_diff($columns, ['error']))))
                // Códigos e avisos de uma pessoa ou de uma conta. O celular que ainda é de alguém fica.
                ->orWhere(fn (Builder $w) => $w->whereNull('envelope_id')->whereNull('user_id')->where('to', '!=', '')
                    ->when($model === SmsMessage::class, fn (Builder $s) => $s->whereNull('signup_id'))
                    ->whereNotExists(User::whereColumn('users.phone', "{$table}.to")));

            return ['Mensagens com celular ou texto', $table, $model::where($orphans)->count(), fn () => $traces->scrub($model, $orphans)];
        })->values()->all();
    }

    /** @return array{0: string, 1: string, 2: int, 3: Closure} */
    protected function deliveries(): array
    {
        $ids = collect();
        // As de hoje ainda podem estar saindo (PersonalTraces::deliveries).
        WebhookDelivery::whereNotNull('payload->envelope->id')->where('created_at', '<', now()->subDay())->select(['id', 'payload'])
            ->chunkById(500, function (Collection $page) use ($ids) {
                $envelope = fn (WebhookDelivery $d) => (string) $d->payload['envelope']['id'];
                $gone = $this->gone(Envelope::class, $page->map($envelope));
                $ids->push(...$page->filter(fn (WebhookDelivery $d) => $gone->contains($envelope($d)))->pluck('id'));
            });

        return ['Entregas com nome e e-mail de quem assinou', 'webhook_deliveries', $ids->count(), fn () => $ids->chunk(500)->each(fn (Collection $c) => WebhookDelivery::whereIn('id', $c)->delete())];
    }

    /** @return array{0: string, 1: string, 2: int, 3: Closure} */
    protected function batchRows(): array
    {
        $orphans = fn () => EnvelopeBatchRow::whereNotNull('envelope_id')->whereNotNull('data->people')
            ->whereNotExists(Envelope::withoutGlobalScopes()->whereColumn('envelopes.id', 'envelope_batch_rows.envelope_id'));

        return ['Linhas da planilha do envio em massa', 'envelope_batch_rows', $orphans()->count(), fn () => $orphans()->update(['data' => '[]'])];
    }

    /** @return list<array{0: string, 1: string, 2: int, 3: Closure}> */
    protected function activity(): array
    {
        $found = [];
        foreach (ActivityLog::PERSONAL as $model) {
            $type = class_basename($model);
            $rows = fn () => ActivityLog::where('target_type', $type)->whereNotNull('target_id');
            $said = $this->gone($model, $rows()->distinct()->pluck('target_id'))->chunk(500)->flatMap(fn (Collection $c) => $rows()->whereIn('target_id', $c)->get())
                ->filter(fn (ActivityLog $l) => $l->changes || $l->description !== ActivityLog::numberOf($l->target_id) || (! $l->user_id && $l->ip));
            $found[] = ["Log de atividades ({$type})", 'activity_log', $said->count(), fn () => $said->unique('target_id')
                ->each(fn (ActivityLog $l) => ActivityLog::forget((new $model)->forceFill(['id' => $l->target_id])))];
        }
        $devices = fn () => ActivityLog::where('target_type', class_basename(ApiToken::class))->whereNull('user_id')->whereNotNull('description');
        $found[] = ['Log de atividades (aparelho de quem saiu)', 'activity_log', $devices()->count(), fn () => $devices()->update(['description' => null])];

        return $found;
    }

    /** @return list<array{0: string, 1: string, 2: int, 3: Closure}> */
    protected function signups(PersonalTraces $traces): array
    {
        $orphans = fn (Builder $q) => $q->whereNotNull('completed_at')->whereNull('user_id');
        $copies = fn () => Signup::whereNotNull('completed_at')->whereNotNull('user_id')->where(fn (Builder $q) => $q->orWhereNotNull(['password', 'ip', 'user_agent']));
        $links = fn () => DB::table('password_reset_tokens')->whereNotExists(User::whereColumn('users.email', 'password_reset_tokens.email'));

        return [
            ['Cadastros de quem foi excluído', 'signups', Signup::where($orphans)->count(), fn () => $traces->signups($orphans)],
            ['Cópias no cadastro já concluído (senha em hash, IP e navegador)', 'signups', $copies()->count(), fn () => $copies()->update(['password' => null, 'ip' => null, 'user_agent' => null])],
            ['Links de senha de quem foi excluído', 'password_reset_tokens', $links()->count(), fn () => $links()->delete()],
        ];
    }

    /** @return array{0: string, 1: string, 2: int, 3: Closure} */
    protected function signatures(DocumentStorage $storage): array
    {
        $replaced = UserSignature::where('is_default', false)->get();

        return ['Assinaturas guardadas que a pessoa já trocou', 'user_signatures', $replaced->count(), fn () => $replaced->each(fn (UserSignature $s) => $s->erase($storage))];
    }

    /** @return list<array{0: string, 1: string, 2: int, 3: Closure}> */
    protected function clicks(): array
    {
        return collect([[Account::class, 'settings', 'signup.origin.'], [Signup::class, 'origin', ''], [Subscription::class, 'origin', '']])->map(function (array $source) {
            [$model, $column, $key] = $source;
            $unused = collect(SignupOrigin::CLICK)->reject(fn (string $id) => $id === 'gclid')->map(fn (string $id) => str_replace('.', '->', "{$column}.{$key}click.{$id}"));
            $rows = fn () => $model::withoutGlobalScopes()->where(fn (Builder $q) => $q->orWhereNotNull($unused->all()));

            return ['Códigos de clique de outros anúncios', (new $model)->getTable(), $rows()->count(), fn () => $rows()->chunkById(200, fn (Collection $page) => $page->each(function (Model $m) use ($column, $key) {
                $value = $m->getAttribute($column);
                $origin = $key === '' ? $value : data_get($value, rtrim($key, '.'));
                data_set($value, "{$key}click", SignupOrigin::normalize($origin)['click'] ?? null);
                $m->forceFill([$column => $value])->saveQuietly();
            }))];
        })->all();
    }

    /**
     * Pastas de envelopes, contas e usuários que não existem mais. A que tem arquivo de menos de um dia fica de fora: pode ser de
     * um envelope que ainda está sendo criado.
     *
     * @return array{0: list<string>|null, 1: int} as pastas (null: o armazenamento não respondeu) e quantas existem
     */
    protected function folders(DocumentStorage $storage): array
    {
        $disk = $storage->disk();
        $inside = fn (string $folder, string $name) => collect($disk->directories($folder))->map(fn (string $d) => basename($d))->filter(fn (string $d) => (bool) preg_match($name, $d));
        try {
            [$users, $accounts] = [$inside('users', '/^\d+$/'), $inside('envelopes', '/^\d+$/')];
            $goneAccounts = $this->gone(Account::class, $accounts);
            $envelopes = $accounts->diff($goneAccounts)->flatMap(fn (string $a) => $inside("envelopes/{$a}", '/^[0-9a-f-]{36}$/')->map(fn (string $e) => "envelopes/{$a}/{$e}"));
            $goneEnvelopes = $this->gone(Envelope::class, $envelopes->map(fn (string $f) => basename($f)))->flip();
            $folders = $this->gone(User::class, $users)->map(fn (string $id) => "users/{$id}")
                ->concat($goneAccounts->map(fn (string $id) => "envelopes/{$id}"))
                ->concat($envelopes->filter(fn (string $f) => $goneEnvelopes->has(basename($f))))
                ->filter(fn (string $f) => collect($disk->allFiles($f))->every(fn (string $file) => $disk->lastModified($file) < now()->subDay()->getTimestamp()));

            return [$folders->values()->all(), $users->count() + $goneAccounts->count() + $envelopes->count()];
        } catch (Throwable $e) {
            report($e);

            return [null, 0];
        }
    }

    /**
     * @param  class-string<Model>  $model
     * @param  Collection<int, mixed>  $ids
     * @return Collection<int, string> os que não existem mais
     */
    protected function gone(string $model, Collection $ids): Collection
    {
        return $ids->map(fn ($id) => (string) $id)->unique()->filter(fn (string $id) => $model === Envelope::class ? Str::isUuid($id) : ctype_digit($id))->chunk(500)
            ->flatMap(fn (Collection $c) => $c->diff($model::withoutGlobalScopes()->whereKey($c->values()->all())->pluck('id')->map(fn ($id) => (string) $id)))->values();
    }
}
