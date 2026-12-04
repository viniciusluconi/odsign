<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\Envelope;
use App\Models\User;
use App\Services\EnvelopeService;
use App\Services\FeatureManager;
use App\Services\Pdf\PdfFont;
use App\Support\Tenant;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use TCPDF;

/**
 * Modelos de lançamento do ODSign (roadmap v3, P0.1): procuração, contrato de
 * honorários e substabelecimento.
 *
 * Não é chamado pelo `DatabaseSeeder`: rode explicitamente
 * `php artisan db:seed --class=LaunchTemplateSeeder`. Semeia para todas as
 * contas ativas com a funcionalidade `templates`, sem duplicar (por
 * `template_name`), com o primeiro administrador da conta como remetente.
 *
 * O PDF gerado é só a estrutura do modelo — título, linhas para as partes e
 * campos de assinatura — e NÃO é um texto jurídico pronto: o texto definitivo
 * deve ser revisado e substituído pelo escritório antes do uso.
 */
class LaunchTemplateSeeder extends Seeder
{
    /** @var array<int, array{name: string, description: string, roles: array<int, string>}> */
    public const TEMPLATES = [
        ['name' => 'Procuração', 'description' => 'Modelo de lançamento: procuração para representação. Texto a ser revisado antes do uso.', 'roles' => ['Outorgante', 'Outorgado']],
        ['name' => 'Contrato de honorários', 'description' => 'Modelo de lançamento: contrato de honorários advocatícios. Texto a ser revisado antes do uso.', 'roles' => ['Contratante', 'Contratada']],
        ['name' => 'Substabelecimento', 'description' => 'Modelo de lançamento: substabelecimento de procuração. Texto a ser revisado antes do uso.', 'roles' => ['Substabelecente', 'Substabelecido']],
    ];

    protected string $tmp = '';

    public function run(EnvelopeService $envelopes, FeatureManager $features): void
    {
        Tenant::clear();
        $this->tmp = storage_path('framework/cache/launch-templates');
        if (! is_dir($this->tmp)) {
            mkdir($this->tmp, 0755, true);
        }

        foreach (Account::query()->where('status', 'active')->get() as $account) {
            if (! $features->enabledForAccount('templates', $account)) {
                continue;
            }
            $sender = $account->users()->where('role', 'admin')->orderBy('id')->first()
                ?? $account->users()->orderBy('id')->first();
            if (! $sender) {
                continue;
            }
            foreach (self::TEMPLATES as $template) {
                $exists = Envelope::templates()->where('account_id', $account->id)->where('template_name', $template['name'])->exists();
                if ($exists) {
                    continue;
                }
                $this->template($envelopes, $sender, $template['name'], $template['description'], $template['roles']);
            }
        }

        array_map('unlink', glob($this->tmp.'/*') ?: []);
    }

    /** @param  array<int,string>  $roles */
    protected function template(EnvelopeService $envelopes, User $sender, string $name, string $description, array $roles): void
    {
        $t = $envelopes->createDraft($sender, template: true);
        $envelopes->addDocument($t, $this->pdf($name, $roles));
        $t->update(['template_name' => $name, 'template_description' => $description, 'subject' => $name]);
        $envelopes->syncRecipients($t, array_map(fn ($role, $i) => ['type' => 'signer', 'role_name' => $role, 'routing_order' => $i + 1], $roles, array_keys($roles)), true);
        $this->placeFields($envelopes, $t);
    }

    /** Assinatura + nome + data na última página para cada signatário; campo de cidade para o primeiro. */
    protected function placeFields(EnvelopeService $envelopes, Envelope $e): void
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
        $envelopes->syncFields($e, $fields);
    }

    /** @param  array<int,string>  $roles */
    protected function pdf(string $title, array $roles): UploadedFile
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
        $pdf->SetFont($font, '', 10);
        $pdf->Cell(0, 18, 'Cidade: ____________________', 0, 1, 'R');
        $pdf->Ln(6);
        $pdf->MultiCell(0, 14, 'Modelo de documento — o texto definitivo deve ser revisado e substituído pelo escritório antes do uso.', 0, 'L');
        $pdf->Ln(10);
        foreach ($roles as $role) {
            $pdf->SetFont($font, 'B', 11);
            $pdf->Cell(0, 18, $role, 0, 1);
            $pdf->SetFont($font, '', 10);
            $pdf->MultiCell(0, 14, 'Nome: ________________________________________', 0, 'L');
            $pdf->MultiCell(0, 14, 'CPF/CNPJ: __________________________________', 0, 'L');
            $pdf->Ln(6);
        }
        $pdf->Ln(10);
        $pdf->MultiCell(0, 14, 'E, por estarem de acordo, as partes assinam eletronicamente o presente instrumento.', 0, 'L');
        $pdf->AddPage();
        $pdf->SetFont($font, 'B', 11);
        $pdf->Cell(0, 18, 'Assinaturas', 0, 1);

        $path = $this->tmp.'/'.md5($title.microtime()).'.pdf';
        $pdf->Output($path, 'F');

        return new UploadedFile($path, $title.'.pdf', 'application/pdf', null, true);
    }
}
