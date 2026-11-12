<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Integration;
use App\Models\SealCertificate;
use App\Services\Proofs\Seal\SealValidationException;
use App\Services\Proofs\SealService;
use App\Services\Storage\DocumentStorage;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

/**
 * Certificado de selo eletrônico da operadora (Superadmin › Integrações › Selo): envio/substituição por
 * formulário multipart (arquivo .pfx/.p12 + senha), remoção e PDF de exemplo do último teste. O arquivo e a
 * senha nunca voltam para a tela, nem mascarados.
 */
class SealCertificateController extends Controller
{
    public function store(Request $request, SealService $seals)
    {
        $request->validate([
            'certificate' => ['required', 'file', 'extensions:pfx,p12', 'max:256'],
            'password' => ['required', 'string', 'max:256'],
        ], ['certificate.extensions' => 'Envie um arquivo .pfx ou .p12.'], ['certificate' => 'arquivo do certificado', 'password' => 'senha']);
        if (! SealService::operatorCnpj()) {
            return back()->withErrors(['certificate' => 'Salve o CNPJ da operadora antes de enviar o certificado.'])->with('error', 'Informe o CNPJ da operadora.');
        }
        $pfx = (string) file_get_contents($request->file('certificate')->getRealPath());
        try {
            $cert = $seals->install($pfx, (string) $request->input('password'), $request->user());
        } catch (SealValidationException $e) {
            return back()
                ->withErrors([$e->check === 'password' ? 'password' : 'certificate' => $e->getMessage()])
                ->with('sealReport', $e->report)
                ->with('error', 'Certificado recusado: '.$e->getMessage().($this->hasActive() ? ' O certificado atual continua ativo.' : ''));
        } catch (\Throwable $e) {
            // Arquivo com estrutura inesperada, disco ou banco: sem erro 500 e sem detalhes na tela. No log vai só o
            // tipo do erro (a mensagem de uma falha de banco traria o INSERT com os segredos cifrados).
            report(new \RuntimeException('Falha inesperada ao validar o certificado de selo: '.class_basename($e).($e instanceof QueryException ? '' : ' — '.$e->getMessage())));

            return back()
                ->withErrors(['certificate' => 'Não foi possível validar este arquivo. Confira se é o .pfx/.p12 do certificado de selo e tente de novo.'])
                ->with('error', 'Certificado não instalado.'.($this->hasActive() ? ' O certificado atual continua ativo.' : ''));
        } finally {
            unset($pfx);
        }
        // O certificado fica ativo; o selo só é aplicado com a integração ligada (remover o certificado a desliga).
        $on = (bool) Integration::active('icp_seal');

        return back()->with('sealReport', $cert->checks)->with('success', 'Certificado de selo de '.$cert->subject_name.' validado'
            .($on ? ' e ativo para as próximas selagens.' : '. Ative a integração do selo nesta tela para aplicá-lo aos próximos envelopes.')
            .($cert->is_development ? ' (credencial de DESENVOLVIMENTO)' : ''));
    }

    public function destroy(Request $request, SealService $seals)
    {
        $removed = $seals->remove($request->user());

        return back()->with($removed ? 'success' : 'error', $removed ? 'Certificado removido. O selo foi desligado; envelopes já selados não mudam.' : 'Não há certificado ativo.');
    }

    public function sample(DocumentStorage $storage)
    {
        abort_unless($storage->disk()->exists(SealService::TEST_SAMPLE_PATH), 404);

        return response($storage->get(SealService::TEST_SAMPLE_PATH), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="odsign-teste-selo.pdf"']);
    }

    protected function hasActive(): bool
    {
        return (bool) SealCertificate::current()?->hasSecrets();
    }
}
