<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\Contact;
use App\Models\Envelope;
use App\Models\FeatureOverride;
use App\Models\Folder;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Recipient;
use App\Models\Setting;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Webhook;
use App\Services\EnvelopeService;
use App\Services\FeatureManager;
use App\Services\Pdf\PdfFont;
use App\Services\SigningService;
use App\Support\Dates;
use App\Support\Tenant;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use RuntimeException;
use TCPDF;

/**
 * Dados fictícios para desenvolvimento: `php artisan migrate:fresh --seed && php artisan db:seed --class=DemoSeeder`.
 * Os envelopes passam pelos serviços reais (upload, envio, assinatura, conclusão), então PDFs, hashes,
 * trilha de auditoria, certificados e e-mails (Mailpit) ficam consistentes. Senha de todos os usuários: "password".
 */
class DemoSeeder extends Seeder
{
    protected EnvelopeService $envelopes;

    protected SigningService $signing;

    protected string $tmp;

    public function run(EnvelopeService $envelopes, SigningService $signing, FeatureManager $features): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('DemoSeeder não roda com APP_ENV=production.');
        }
        $this->envelopes = $envelopes;
        $this->signing = $signing;
        $this->tmp = storage_path('framework/cache/demo-seeder');
        @mkdir($this->tmp, 0775, true);
        Tenant::clear();
        $features->sync();
        // IP e navegador "do signatário" na trilha de auditoria
        request()->server->add(['REMOTE_ADDR' => '177.71.200.15', 'HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/142.0 Safari/537.36']);
        request()->headers->set('User-Agent', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/142.0 Safari/537.36');

        $plans = Plan::pluck('id', 'name');
        $interno = Plan::firstOrCreate(['name' => 'Interno'], ['price' => 0, 'cycle' => 'monthly', 'active' => false]);

        // ------------------------------------------------------------ contas e usuários
        $platform = Account::create(['name' => 'ODSign Plataforma', 'email' => 'superadmin@odsign.test', 'plan_id' => $interno->id, 'status' => 'active']);
        $this->user($platform, 'Superadmin ODSign', 'superadmin@odsign.test', 'admin', superadmin: true);

        $demo = Account::create(['name' => 'Demo Consultoria Ltda', 'document' => '12.345.678/0001-90', 'email' => 'financeiro@demo.test', 'plan_id' => $plans['Business'], 'status' => 'active',
            'settings' => ['reminders' => ['enabled' => true, 'delay' => 1, 'frequency' => 2], 'expiration' => ['enabled' => true, 'days' => 120, 'warn' => 3]]]);
        $admin = $this->user($demo, 'Ana Souza', 'admin@demo.test', 'admin');
        $sender = $this->user($demo, 'Bruno Lima', 'remetente@demo.test', 'sender');
        $this->user($demo, 'Carla Mendes', 'leitor@demo.test', 'viewer');
        $this->user($demo, 'Diego Rocha', 'bloqueado@demo.test', 'sender', status: 'blocked');

        $acme = Account::create(['name' => 'Acme Advocacia', 'document' => '98.765.432/0001-10', 'email' => 'contato@acme.test', 'plan_id' => $plans['Team'], 'status' => 'active']);
        $acmeAdmin = $this->user($acme, 'Eduardo Pires', 'admin@acme.test', 'admin');
        $this->user($acme, 'Fernanda Alves', 'fernanda@acme.test', 'sender');

        $suspensa = Account::create(['name' => 'Inadimplente Comércio ME', 'email' => 'contato@inadimplente.test', 'plan_id' => $plans['Team'], 'status' => 'suspended', 'suspended_at' => now()->subDays(5)]);
        $this->user($suspensa, 'Gustavo Nunes', 'admin@inadimplente.test', 'admin');

        $empresa = Account::create(['name' => 'Grupo Horizonte S.A.', 'document' => '11.222.333/0001-44', 'email' => 'ti@horizonte.test', 'plan_id' => $plans['Corporate'], 'status' => 'active']);
        $this->user($empresa, 'Helena Castro', 'admin@horizonte.test', 'admin');

        // ------------------------------------------------------------ cobrança
        $this->billing($demo, 'active', ['received', 'received', 'received', 'pending']);
        $this->billing($acme, 'overdue', ['received', 'overdue']);
        $this->billing($suspensa, 'overdue', ['overdue', 'overdue']);
        $this->billing($empresa, 'active', ['received']);

        // Funcionalidade ligada por conta (exemplo de override): o plano Business não tem webhooks, e sem isto o da Demo não aparece
        FeatureOverride::create(['feature_key' => 'webhooks', 'scope' => 'account', 'scope_id' => $demo->id, 'enabled' => true]);

        // ------------------------------------------------------------ pastas, contatos, webhook
        $folders = collect(['Clientes', 'Jurídico', 'RH'])->mapWithKeys(fn ($n) => [$n => Folder::create(['account_id' => $demo->id, 'user_id' => $admin->id, 'name' => $n])]);
        foreach ($this->people() as $i => [$name, $email, $company]) {
            Contact::create(['account_id' => $demo->id, 'user_id' => $i % 3 ? $admin->id : $sender->id, 'name' => $name, 'email' => $email, 'company' => $company ?: null, 'phone' => $i % 3 === 0 ? sprintf('55119%08d', 81230000 + $i * 977) : null]);
        }
        Webhook::create(['account_id' => $demo->id, 'url' => 'https://webhook.demo.test/odsign', 'events' => Webhook::EVENTS, 'secret' => 'demo-secret', 'active' => false]);

        // ------------------------------------------------------------ envelopes (conta Demo)
        $p = $this->people();
        $who = fn (int ...$idx) => array_map(fn ($i) => ['type' => 'signer', 'name' => $p[$i][0], 'email' => $p[$i][1]], $idx);

        $this->at(95, fn () => $this->completed($admin, 'Contrato de prestação de serviços — Projeto Atlas', [...$who(0, 1), ['type' => 'cc', 'name' => $p[2][0], 'email' => $p[2][1]]], $folders['Clientes']));
        $this->at(70, fn () => $this->completed($sender, 'Aditivo contratual nº 2', $who(3), $folders['Jurídico']));
        $this->at(48, fn () => $this->completed($admin, 'Termo de confidencialidade (NDA) — Fornecedor', $who(4, 5), $folders['Jurídico']));
        $this->at(33, fn () => $this->completed($admin, 'Recibo de entrega de equipamentos', $who(6), $folders['RH']));
        $this->at(21, fn () => $this->completed($sender, 'Contrato de trabalho — Marina Duarte', $who(7), $folders['RH']));
        $this->at(9, fn () => $this->completed($admin, 'Política de privacidade — aceite do cliente', $who(8)));
        $this->at(2, fn () => $this->completed($admin, 'Autorização de uso de imagem', $who(9)));

        $this->at(26, function () use ($admin, $who) {
            $e = $this->sent($admin, 'Acordo de parceria comercial', $who(10, 11));
            $this->signing->decline($e->recipients()->first(), 'As cláusulas de exclusividade precisam ser revistas.');
        });
        $this->at(18, function () use ($sender, $who) {
            $e = $this->sent($sender, 'Orçamento revisado v1', $who(1));
            $this->envelopes->void($e, 'Valores desatualizados; enviada nova versão.');
        });
        $this->at(12, function () use ($admin, $who, $folders) {
            $e = $this->sent($admin, 'Contrato de locação comercial — Sala 804', $who(2, 3), $folders['Clientes'], order: true);
            $this->sign($e->recipients()->orderBy('routing_order')->first()); // falta o segundo signatário
        });
        $this->at(6, function () use ($admin, $who) {
            $e = $this->sent($admin, 'Termo de adesão — Plano Corporativo', $who(4));
            $this->signing->open($e->recipients()->first()); // visualizado, ainda não assinado
        });
        $this->at(4, fn () => $this->sent($sender, 'Proposta de honorários 2026', $who(5, 6), order: true));
        $this->at(3, fn () => $this->sent($admin, 'Procuração para representação', [['type' => 'signer', 'name' => $p[7][0], 'email' => $p[7][1], 'access_code' => '1234']]));
        $this->at(3, fn () => $this->sent($admin, 'Confirmação de pedido nº 4581 (expira em breve)', $who(8), expireDays: 5));
        $this->at(1, fn () => $this->sent($sender, 'Laudo técnico — vistoria', [...$who(9), ['type' => 'viewer', 'name' => $p[10][0], 'email' => $p[10][1]]]));

        $this->at(1, fn () => $this->draft($admin, 'Proposta comercial — Projeto Boreal', $who(11)));
        $this->at(0, fn () => $this->draft($sender, null, []));

        // Modelos
        $this->at(60, function () use ($admin) {
            $this->template($admin, 'Contrato de prestação de serviços', 'Modelo padrão com contratante e contratada.', ['Contratante', 'Contratada']);
            $this->template($admin, 'Termo de confidencialidade (NDA)', 'Confidencialidade bilateral, 2 anos.', ['Parte reveladora', 'Parte receptora']);
            $this->template($admin, 'Recibo simples', null, ['Recebedor']);
        });

        // ------------------------------------------------------------ outras contas
        $this->at(40, fn () => $this->completed($acmeAdmin, 'Contrato de honorários advocatícios', [['type' => 'signer', 'name' => 'Igor Teixeira', 'email' => 'igor.teixeira@cliente.test']]));
        $this->at(5, fn () => $this->sent($acmeAdmin, 'Procuração ad judicia', [['type' => 'signer', 'name' => 'Juliana Prado', 'email' => 'juliana.prado@cliente.test']]));

        Setting::put('installed_at', now()->toIso8601String());
        Setting::put('app.name', config('app.name'));
        $features->flush();
        array_map('unlink', glob($this->tmp.'/*') ?: []);
    }

    // ================================================================ envelopes

    /** @param  array<int, array<string,mixed>>  $recipients */
    protected function draft(User $user, ?string $subject, array $recipients, ?Folder $folder = null, bool $order = false): Envelope
    {
        $e = $this->envelopes->createDraft($user);
        if ($subject) {
            $this->envelopes->addDocument($e, $this->pdf($subject));
            $e->update(['subject' => $subject, 'message' => 'Olá! Segue o documento para assinatura eletrônica. Qualquer dúvida, estou à disposição.']);
        }
        if ($recipients) {
            $this->envelopes->syncRecipients($e, array_map(fn ($r, $i) => $r + ['routing_order' => $i + 1], $recipients, array_keys($recipients)), $order);
        }
        if ($folder) {
            $e->update(['folder_id' => $folder->id]);
        }

        return $e->fresh();
    }

    /** @param  array<int, array<string,mixed>>  $recipients */
    protected function sent(User $user, string $subject, array $recipients, ?Folder $folder = null, bool $order = false, ?int $expireDays = null): Envelope
    {
        $e = $this->draft($user, $subject, $recipients, $folder, $order);
        if ($expireDays) {
            $e->update(['expire_after_days' => $expireDays]);
        }
        $this->placeFields($e);
        $this->envelopes->send($e->fresh());

        return $e->fresh();
    }

    /** @param  array<int, array<string,mixed>>  $recipients */
    protected function completed(User $user, string $subject, array $recipients, ?Folder $folder = null): Envelope
    {
        $e = $this->sent($user, $subject, $recipients, $folder, order: count($recipients) > 1);
        foreach ($e->recipients()->whereIn('type', ['signer', 'viewer'])->orderBy('routing_order')->get() as $i => $r) {
            Carbon::setTestNow(now()->addHours(3 + $i * 20));
            $this->sign($r->fresh());
        }

        return $e->fresh();
    }

    protected function sign(Recipient $r): void
    {
        $this->signing->open($r);
        $this->signing->consent($r);
        if ($r->type !== 'viewer') {
            $png = $this->signaturePng($r->name);
            $initials = collect(explode(' ', $r->name))->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->implode('');
            $this->signing->adopt($r, 'draw', $png, $this->signaturePng($initials, 120), $r->name, $initials);
            foreach ($r->fields()->where('type', 'text')->get() as $f) {
                $this->signing->saveField($r, $f, 'São Paulo/SP');
            }
        }
        $this->signing->finish($r->fresh());
    }

    /** Assinatura + data na última página para cada signatário; texto obrigatório para o primeiro. */
    protected function placeFields(Envelope $e): void
    {
        $doc = $e->documents()->first();
        $page = $doc->pages;
        $fields = [];
        foreach ($e->recipients()->where('type', 'signer')->orderBy('id')->get()->values() as $i => $r) {
            $x = 72 + ($i % 2) * 260;
            $y = 600 + intdiv($i, 2) * 90;
            $fields[] = ['document_id' => $doc->id, 'recipient_id' => $r->id, 'type' => 'signature', 'page' => $page, 'x' => $x, 'y' => $y, 'width' => 150, 'height' => 44];
            $fields[] = ['document_id' => $doc->id, 'recipient_id' => $r->id, 'type' => 'name', 'page' => $page, 'x' => $x, 'y' => $y + 48, 'width' => 150, 'height' => 16, 'required' => false];
            $fields[] = ['document_id' => $doc->id, 'recipient_id' => $r->id, 'type' => 'date_signed', 'page' => $page, 'x' => $x, 'y' => $y + 64, 'width' => 100, 'height' => 16];
            if ($i === 0) {
                $fields[] = ['document_id' => $doc->id, 'recipient_id' => $r->id, 'type' => 'text', 'page' => 1, 'x' => 380, 'y' => 96, 'width' => 140, 'height' => 18, 'label' => 'Cidade'];
            }
        }
        $this->envelopes->syncFields($e, $fields);
    }

    /** @param  array<int,string>  $roles */
    protected function template(User $user, string $name, ?string $description, array $roles): void
    {
        $t = $this->envelopes->createDraft($user, template: true);
        $this->envelopes->addDocument($t, $this->pdf($name));
        $t->update(['template_name' => $name, 'template_description' => $description, 'subject' => $name, 'template_use_count' => random_int(0, 12)]);
        $this->envelopes->syncRecipients($t, array_map(fn ($role, $i) => ['type' => 'signer', 'role_name' => $role, 'routing_order' => $i + 1], $roles, array_keys($roles)), true);
        $this->placeFields($t);
    }

    // ================================================================ apoio

    protected function user(Account $account, string $name, string $email, string $role, bool $superadmin = false, string $status = 'active'): User
    {
        $user = new User;
        $user->forceFill([
            'account_id' => $account->id, 'name' => $name, 'email' => $email, 'password' => 'password', 'role' => $role,
            'is_superadmin' => $superadmin, 'status' => $status, 'timezone' => 'America/Sao_Paulo', 'email_verified_at' => now(),
            'last_login_at' => $status === 'active' ? now()->subHours(random_int(1, 200)) : null,
        ])->save();

        return $user;
    }

    /**
     * Assinatura do plano da conta e as cobranças dela, com os valores do catálogo e como a contratação online grava: o
     * preço de tabela e o desconto na assinatura e o valor já com o desconto em cada cobrança.
     *
     * @param  array<int,string>  $history  status das cobranças, da mais antiga para a mais recente
     */
    protected function billing(Account $account, string $status, array $history): void
    {
        $plan = $account->plan;
        $step = $plan->cycle === 'yearly' ? 12 : 1;
        $last = count($history) - 1;
        // A cobrança mais recente em aberto vence daqui a 5 dias; paga ou vencida, venceu há 5 (em qualquer dia do mês)
        $latest = Carbon::parse(Dates::today())->addDays($history[$last] === 'pending' ? 5 : -5);
        $sub = Subscription::create(['account_id' => $account->id, 'plan_id' => $plan->id, 'status' => $status, 'value' => $plan->price, 'discount' => $plan->discountAmount(), 'billing_type' => 'PIX',
            'next_due_date' => $history[$last] === 'received' ? $latest->copy()->addMonthsNoOverflow($step) : $latest]);
        foreach ($history as $i => $st) {
            $due = $latest->copy()->subMonthsNoOverflow(($last - $i) * $step);
            Payment::create(['account_id' => $account->id, 'subscription_id' => $sub->id, 'value' => $sub->effectiveValue(), 'due_date' => $due, 'status' => $st, 'billing_type' => 'PIX',
                'description' => 'Assinatura ODSign — '.$due->translatedFormat('F/Y'), 'paid_at' => $st === 'received' ? $due->copy()->subDays(1) : null]);
        }
    }

    /** Executa o callback com o relógio N dias no passado (horário comercial). */
    protected function at(int $daysAgo, callable $callback): void
    {
        Carbon::setTestNow(Carbon::now('America/Sao_Paulo')->subDays($daysAgo)->setTime(9 + $daysAgo % 8, ($daysAgo * 7) % 60)->utc());
        try {
            $callback();
        } finally {
            Carbon::setTestNow();
        }
    }

    /** PDF A4 de 2 páginas com o título e texto de contrato fictício. */
    protected function pdf(string $title): UploadedFile
    {
        $pdf = new TCPDF('P', 'pt', 'A4');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(72, 72, 72);
        $pdf->SetAutoPageBreak(true, 72);
        $pdf->SetTitle($title);
        $font = PdfFont::register($pdf);
        $clauses = ['Do objeto', 'Das obrigações das partes', 'Do preço e da forma de pagamento', 'Do prazo e da rescisão', 'Da confidencialidade', 'Do foro'];
        $pdf->AddPage();
        $pdf->SetFont($font, 'B', 16);
        $pdf->MultiCell(0, 22, mb_strtoupper($title), 0, 'L');
        $pdf->SetFont($font, '', 10);
        $pdf->Cell(0, 18, 'Cidade: ____________________', 0, 1, 'R');
        $pdf->Ln(6);
        foreach ($clauses as $i => $c) {
            if ($i === 4) {
                $pdf->AddPage();
            }
            $pdf->SetFont($font, 'B', 11);
            $pdf->Cell(0, 18, 'Cláusula '.($i + 1).' — '.$c, 0, 1);
            $pdf->SetFont($font, '', 10);
            $pdf->MultiCell(0, 14, fake('pt_BR')->paragraphs(2, true), 0, 'J');
            $pdf->Ln(6);
        }
        $pdf->Ln(10);
        $pdf->MultiCell(0, 14, 'E, por estarem de acordo, as partes assinam eletronicamente o presente instrumento.', 0, 'L');
        $path = $this->tmp.'/'.md5($title.microtime()).'.pdf';
        $pdf->Output($path, 'F');

        return new UploadedFile($path, $title.'.pdf', 'application/pdf', null, true);
    }

    /** Rabisco tipo assinatura em PNG transparente (data URL). */
    protected function signaturePng(string $seed, int $width = 360): string
    {
        $h = 110;
        $img = imagecreatetruecolor($width, $h);
        imagesavealpha($img, true);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
        $ink = imagecolorallocate($img, 20, 30, 110);
        imagesetthickness($img, 3);
        mt_srand(crc32($seed));
        $px = 10;
        $py = $h / 2;
        for ($x = 10; $x < $width - 10; $x += 3) {
            $y = $h / 2 + sin($x / (8 + mt_rand(0, 6))) * (18 + mt_rand(0, 14)) + sin($x / 41) * 12;
            imageline($img, (int) $px, (int) $py, $x, (int) $y, $ink);
            [$px, $py] = [$x, $y];
        }
        imageline($img, 20, $h - 22, $width - 30, $h - 30, $ink);
        mt_srand();
        ob_start();
        imagepng($img);
        imagedestroy($img);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    /** @return array<int, array{0:string,1:string,2:string}> */
    protected function people(): array
    {
        return [
            ['Lucas Ferreira', 'lucas.ferreira@cliente.test', 'Atlas Engenharia'],
            ['Mariana Costa', 'mariana.costa@cliente.test', 'Atlas Engenharia'],
            ['Rafael Oliveira', 'rafael.oliveira@parceiro.test', 'Oliveira & Filhos'],
            ['Patrícia Gomes', 'patricia.gomes@cliente.test', 'Gomes Comércio'],
            ['Thiago Martins', 'thiago.martins@fornecedor.test', 'TM Logística'],
            ['Beatriz Ribeiro', 'beatriz.ribeiro@fornecedor.test', 'TM Logística'],
            ['André Carvalho', 'andre.carvalho@demo.test', 'Demo Consultoria'],
            ['Marina Duarte', 'marina.duarte@email.test', ''],
            ['Felipe Araújo', 'felipe.araujo@cliente.test', 'Araújo Tech'],
            ['Larissa Monteiro', 'larissa.monteiro@email.test', ''],
            ['Rodrigo Barbosa', 'rodrigo.barbosa@parceiro.test', 'Barbosa Parcerias'],
            ['Camila Freitas', 'camila.freitas@cliente.test', 'Boreal Energia'],
        ];
    }
}
