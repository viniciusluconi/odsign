<?php

namespace App\Services\Mobile;

use App\Models\Account;
use App\Models\Envelope;
use App\Models\Plan;
use App\Models\Recipient;
use App\Models\User;
use App\Services\Auth\UserSessions;
use App\Services\Billing\BillingService;
use App\Services\EnvelopeService;
use App\Services\Pdf\PdfFont;
use App\Services\SigningService;
use App\Support\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use InvalidArgumentException;
use TCPDF;

/**
 * Conta de demonstração da revisão da App Store (ios/metadata/revisao.md, `php artisan ios:review-account`): o revisor
 * da Apple entra no app com e-mail e senha, sem SMS, numa conta só dele, com os dados de exemplo das capturas (Carla
 * Dias, do Estúdio Aurora Arquitetura). Os envelopes passam pelos serviços reais (envio, assinatura, recusa e
 * conclusão), com os e-mails retidos enquanto são criados e os destinatários fictícios em example.com (RFC 2606: o
 * domínio não recebe e-mail). Cortesia sem prazo, sem lembretes nem validade nos envelopes. Rodar de novo deixa a conta
 * pronta para outra revisão (ativa, com a cortesia e com um documento aguardando a assinatura do revisor) e só troca a
 * senha quando pedido.
 */
class ReviewAccount
{
    public const EMAIL = 'revisao-apple@odsign.com.br';

    /** Marca em accounts.settings: só a conta com ela é alterada por aqui. */
    public const MARK = 'app_review';

    public const ACCOUNT_NAME = 'Estúdio Aurora Arquitetura';

    public const USER_NAME = 'Carla Dias';

    public const PLAN = 'Business';

    /** O documento que as notas da revisão pedem para assinar ("Assinar agora"). */
    public const TASK = 'Aditivo contratual nº 2 — Obra Vila Madalena';

    /** IP de documentação (RFC 5737) e navegador do celular nas evidências dos envelopes de exemplo. */
    protected const IP = '203.0.113.24';

    protected const USER_AGENT = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_6 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.6 Mobile/15E148 Safari/604.1';

    /** @var array<string, array{0: string, 1: string}> destinatários fictícios (nome, e-mail) */
    protected const PEOPLE = [
        'bruno' => ['Bruno Lima', 'bruno.lima@example.com'],
        'ana' => ['Ana Souza', 'ana.souza@example.com'],
        'helena' => ['Helena Rocha', 'helena.rocha@example.com'],
        'marcos' => ['Marcos Teixeira', 'marcos.teixeira@example.com'],
    ];

    /** Texto dos PDFs de exemplo (o Faker não existe em produção: é dependência só de desenvolvimento). */
    protected const CLAUSES = [
        'Do objeto' => 'O presente instrumento tem por objeto a prestação dos serviços descritos na proposta aceita pelas partes, que passa a fazer parte deste documento para todos os fins. Qualquer serviço adicional dependerá de acordo por escrito.',
        'Das obrigações das partes' => 'A contratada executará os serviços com zelo e dentro dos prazos combinados, mantendo a contratante informada sobre o andamento. A contratante fornecerá as informações e os acessos necessários e acompanhará as entregas.',
        'Do preço e da forma de pagamento' => 'Pelos serviços, a contratante pagará o valor indicado na proposta, em parcelas mensais, até o quinto dia útil de cada mês. O atraso sujeita a parcela a multa de 2% e juros de 1% ao mês.',
        'Do prazo e da rescisão' => 'Este documento vigora por doze meses a partir da assinatura e pode ser renovado por acordo entre as partes. Qualquer das partes pode encerrá-lo com aviso prévio de trinta dias, sem multa.',
        'Da confidencialidade' => 'As partes manterão em sigilo as informações a que tiverem acesso em razão deste documento, durante a vigência e por dois anos após o seu término, salvo autorização por escrito ou obrigação legal.',
        'Do foro' => 'Fica eleito o foro da comarca de São Paulo/SP para dirimir quaisquer dúvidas oriundas deste instrumento, com renúncia a qualquer outro, por mais privilegiado que seja.',
    ];

    protected string $tmp;

    public function __construct(
        protected EnvelopeService $envelopes,
        protected SigningService $signing,
        protected BillingService $billing,
    ) {}

    /**
     * Cria a conta ou a deixa pronta para a próxima revisão.
     *
     * @return array{user: User, created: bool, password: ?string, examples: int, task: bool}
     */
    public function ensure(string $email = self::EMAIL, bool $newPassword = false, string $planName = self::PLAN): array
    {
        Tenant::clear();
        $email = mb_strtolower(trim($email));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Informe um e-mail válido.');
        }
        $plan = Plan::where('name', $planName)->first();
        if (! $plan) {
            throw new InvalidArgumentException("Plano \"{$planName}\" não encontrado. Planos: ".Plan::orderBy('sort_order')->pluck('name')->implode(', ').'.');
        }

        $user = User::query()->where('email', $email)->first();
        if ($user && ! ($user->account?->settings[self::MARK] ?? false)) {
            throw new InvalidArgumentException("O e-mail {$email} já é de um usuário de verdade: escolha outro com --email.");
        }
        $created = ! $user;
        $password = $created || $newPassword ? Str::password(16, symbols: false) : null;
        $user ??= $this->create($email, (string) $password);
        $account = $user->account;

        // Pronta para outra revisão: ativa, com a cortesia, com o celular dispensado e sem lembretes nem validade.
        $account->update([
            'status' => 'active',
            'suspended_at' => null,
            'settings' => array_merge($account->settings ?? [], self::settings()),
        ]);
        $sub = $account->subscription;
        if (! $sub || ! ($sub->courtesy || $sub->status === 'courtesy') || (int) $account->plan_id !== $plan->id) {
            $this->billing->subscribe($account, $plan, ['courtesy' => true]);
        }
        $user->forceFill(array_filter([
            'status' => 'active',
            'role' => 'admin',
            'phone_verified_at' => $user->phone_verified_at ?? now(),
            'password' => $created ? null : $password,
        ]))->save();
        if (! $created && $password !== null) {
            app(UserSessions::class)->end($user);
        }

        $examples = 0;
        $task = false;
        $this->quietly($account->id, function () use ($user, &$examples, &$task) {
            if (! Envelope::envelopes()->where('account_id', $user->account_id)->exists()) {
                $examples = $this->examples($user);
            }
            if (MobileEnvelopes::tasks($user)->doesntExist()) {
                $this->task($user);
                $task = true;
            }
        });

        return ['user' => $user->fresh(), 'created' => $created, 'password' => $password, 'examples' => $examples, 'task' => $task];
    }

    /** @return array<string, mixed> */
    public static function settings(): array
    {
        return [
            self::MARK => true,
            'reminders' => ['enabled' => false],
            'expiration' => ['enabled' => false],
        ];
    }

    protected function create(string $email, string $password): User
    {
        $account = Account::create([
            'name' => self::ACCOUNT_NAME,
            'email' => $email,
            'status' => 'active',
            'settings' => self::settings(),
        ]);
        $user = new User;
        $user->forceFill([
            'account_id' => $account->id,
            'name' => self::USER_NAME,
            'email' => $email,
            'password' => $password,
            'role' => 'admin',
            'status' => 'active',
            'timezone' => 'America/Sao_Paulo',
            'email_verified_at' => now(),
            // Sem celular: ninguém recebe o código por SMS desta conta, e o revisor entra só com a senha.
            'phone_verified_at' => now(),
        ])->save();

        return $user;
    }

    /** Envelopes de exemplo, como nas capturas: concluídos, recusado, em curso e rascunho. */
    protected function examples(User $user): int
    {
        $p = self::PEOPLE;
        $count = 0;
        $this->at(9 * 24, function () use ($user, $p, &$count) {
            $this->completed($user, 'Contrato de locação — Sala 304', [$p['helena']]);
            $count++;
        });
        $this->at(6 * 24, function () use ($user, $p, &$count) {
            $this->completed($user, 'Termo de confidencialidade — Projeto Atlas', [$p['bruno'], $p['helena']]);
            $count++;
        });
        $this->at(4 * 24, function () use ($user, $p, &$count) {
            $e = $this->sent($user, 'Procuração para registro em cartório', [$p['marcos']]);
            $r = $e->recipients()->first();
            $this->signing->open($r);
            $this->signing->decline($r->fresh(), 'O nome do cartório está desatualizado. Pode corrigir e enviar de novo?');
            $count++;
        });
        $this->at(2 * 24, function () use ($user, $p, &$count) {
            $e = $this->sent($user, 'Proposta comercial 2026 — Café Brasília', [$p['marcos']]);
            $this->signing->open($e->recipients()->first());
            $count++;
        });
        $this->at(26, function () use ($user, $p, &$count) {
            $e = $this->sent($user, 'Contrato de prestação de serviços — Grupo Vértice', [$p['bruno'], $p['ana']], order: true);
            Carbon::setTestNow(now()->addHours(3));
            $this->sign($e->recipients()->orderBy('routing_order')->first());
            $count++;
        });
        $this->at(5, function () use ($user, $p, &$count) {
            $this->draft($user, 'Acordo de parceria — Programa de indicação', [$p['ana']]);
            $count++;
        });

        return $count;
    }

    /** O documento para o revisor assinar: só ele assina, então a assinatura conclui o envelope sem avisar mais ninguém. */
    protected function task(User $user): void
    {
        $this->at(2, fn () => $this->sent($user, self::TASK, [[$user->name, $user->email]]));
    }

    /** @param  array<int, array{0: string, 1: string}>  $people */
    protected function draft(User $user, string $subject, array $people, bool $order = false): Envelope
    {
        $e = $this->envelopes->createDraft($user);
        $this->envelopes->addDocument($e, $this->pdf($subject));
        $e->update(['subject' => $subject, 'message' => 'Olá! Segue o documento para assinatura eletrônica. Qualquer dúvida, estou à disposição.']);
        $this->envelopes->syncRecipients($e, array_map(fn (array $person, int $i) => [
            'type' => 'signer',
            'name' => $person[0],
            'email' => $person[1],
            'routing_order' => $i + 1,
            'channel' => 'email',
            'auth_method' => 'link',
            'require_tax_id' => false,
        ], $people, array_keys($people)), $order);

        return $e->fresh();
    }

    /** @param  array<int, array{0: string, 1: string}>  $people */
    protected function sent(User $user, string $subject, array $people, bool $order = false): Envelope
    {
        $e = $this->draft($user, $subject, $people, $order);
        $this->envelopes->send($e);

        return $e->fresh();
    }

    /** @param  array<int, array{0: string, 1: string}>  $people */
    protected function completed(User $user, string $subject, array $people): Envelope
    {
        $e = $this->sent($user, $subject, $people, order: count($people) > 1);
        foreach ($e->recipients()->orderBy('routing_order')->get() as $i => $r) {
            Carbon::setTestNow(now()->addHours(2 + $i * 20));
            $this->sign($r->fresh());
        }

        return $e->fresh();
    }

    /** Link pessoal: abrir, aceitar o termo e confirmar. */
    protected function sign(Recipient $r): void
    {
        $this->signing->open($r);
        $this->signing->consent($r);
        $this->signing->finish($r->fresh());
    }

    /**
     * Cria os exemplos dentro da conta (o account_id do envelope vem do Tenant), com os e-mails retidos (convites,
     * avisos e conclusões ficam só na conta), as evidências com o IP de documentação e o navegador do celular, e tudo
     * de volta ao normal no fim.
     */
    protected function quietly(int $accountId, callable $callback): void
    {
        $this->tmp = storage_path('framework/cache/review-account');
        @mkdir($this->tmp, 0775, true);
        $mailer = Mail::getFacadeRoot();
        $request = request();
        $ip = $request->server('REMOTE_ADDR');
        $agent = $request->headers->get('User-Agent');
        $queue = config('queue.default');
        Mail::fake();
        // A conclusão e os avisos aqui mesmo: na fila de verdade, sairiam com o e-mail de verdade.
        config(['queue.default' => 'sync']);
        Tenant::set($accountId);
        $request->server->set('REMOTE_ADDR', self::IP);
        $request->headers->set('User-Agent', self::USER_AGENT);
        try {
            $callback();
        } finally {
            config(['queue.default' => $queue]);
            Carbon::setTestNow();
            Tenant::clear();
            Mail::swap($mailer);
            $ip === null ? $request->server->remove('REMOTE_ADDR') : $request->server->set('REMOTE_ADDR', $ip);
            $agent === null ? $request->headers->remove('User-Agent') : $request->headers->set('User-Agent', $agent);
            array_map('unlink', glob($this->tmp.'/*') ?: []);
        }
    }

    /** Executa com o relógio algumas horas no passado. */
    protected function at(int $hoursAgo, callable $callback): void
    {
        Carbon::setTestNow(Carbon::now()->subHours($hoursAgo)->subMinutes(($hoursAgo * 7) % 50));
        try {
            $callback();
        } finally {
            Carbon::setTestNow();
        }
    }

    /** PDF A4 de 2 páginas com o título e um contrato fictício. */
    protected function pdf(string $title): UploadedFile
    {
        $pdf = new TCPDF('P', 'pt', 'A4');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(72, 72, 72);
        $pdf->SetAutoPageBreak(true, 72);
        $pdf->SetTitle($title);
        $font = PdfFont::register($pdf);
        $pdf->AddPage();
        $pdf->SetFont($font, 'B', 16);
        $pdf->MultiCell(0, 22, mb_strtoupper($title), 0, 'L');
        $pdf->Ln(4);
        $pdf->SetFont($font, '', 9);
        $pdf->MultiCell(0, 12, 'Documento fictício da conta de demonstração do ODSign.', 0, 'L');
        $pdf->Ln(8);
        $i = 0;
        foreach (self::CLAUSES as $clause => $text) {
            if ($i === 4) {
                $pdf->AddPage();
            }
            $pdf->SetFont($font, 'B', 11);
            $pdf->Cell(0, 18, 'Cláusula '.(++$i).' — '.$clause, 0, 1);
            $pdf->SetFont($font, '', 10);
            $pdf->MultiCell(0, 14, $text, 0, 'J');
            $pdf->Ln(6);
        }
        $pdf->Ln(10);
        $pdf->MultiCell(0, 14, 'E, por estarem de acordo, as partes assinam eletronicamente o presente instrumento.', 0, 'L');
        $path = $this->tmp.'/'.md5($title.microtime()).'.pdf';
        $pdf->Output($path, 'F');

        return new UploadedFile($path, $title.'.pdf', 'application/pdf', null, true);
    }
}
