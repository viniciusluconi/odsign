<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Support\AtendeIdentity;
use App\Services\Support\SupportAtende;
use App\Services\Support\SupportToolDenied;
use App\Services\Support\SupportTools;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Ferramentas do assistente de IA do atendimento no Libredesk (docs/integracoes/atendimento.md), uma rota por ferramenta.
 * Agem como a pessoa identificada pelos cabeçalhos que o servidor do Libredesk acrescenta (AtendeIdentity), nunca por um
 * argumento do modelo. Respondem 200 com `ok`: o Libredesk entrega o corpo ao modelo, que lê `erro` como orientação. Com
 * a integração desligada, 404, como se não existissem.
 */
class AtendeToolsController extends Controller
{
    private const NOT_IDENTIFIED = 'A identidade da pessoa ainda não foi confirmada nesta conversa. Peça o e-mail que ela usa para entrar no ODSign, use odsign_identificar_pessoa e depois odsign_confirmar_codigo com o código que ela receber. Até lá, ajude só com a central de ajuda.';

    private const TEAM_LOGIN = 'A pessoa está no app com um login de Superadmin da equipe do ODSign, e o atendimento não age por esse login. Diga isso a ela com naturalidade. Se quiser usar o atendimento numa conta, ela pode informar o e-mail de um usuário comum (não Superadmin, sem duas etapas) e confirmar com o código que chega nele, por odsign_identificar_pessoa e odsign_confirmar_codigo, ou entrar no app com esse usuário.';

    public function __construct(private SupportTools $tools) {}

    /** As definições para cadastrar no Libredesk: nome, título, descrição e parâmetros (JSON Schema). */
    public function index(Request $request): JsonResponse
    {
        $this->guard($request);

        return $this->reply(['ferramentas' => SupportTools::definitions()]);
    }

    public function call(Request $request, string $name): JsonResponse
    {
        $this->guard($request);
        abort_unless(in_array($name, SupportTools::names(), true), 404);
        $body = json_decode($request->getContent(), true);
        $input = is_array($body) ? array_filter($body, fn ($v, $k) => is_string($k) && (is_string($v) || is_int($v)), ARRAY_FILTER_USE_BOTH) : [];
        $input = array_map(fn ($v) => mb_substr((string) $v, 0, 500), $input);
        try {
            $identity = AtendeIdentity::fromRequest($request) ?? throw new SupportToolDenied('O atendimento não informou quem é o contato desta conversa. Ofereça passar para a equipe.');
            $result = match ($name) {
                'odsign_identificar_pessoa' => $identity->sendCode($input['email'] ?? ''),
                'odsign_confirmar_codigo' => $identity->confirmCode($input['codigo'] ?? ''),
                'odsign_esquecer_identidade' => $identity->forget(),
                default => null,
            };
            if ($result !== null) {
                return $this->reply(['ok' => true, 'resultado' => $result]);
            }
            $user = $identity->user();
            if (! $user && ! in_array($name, SupportTools::PUBLIC, true)) {
                return $this->reply(['ok' => false, 'identificacao_necessaria' => true, 'erro' => $identity->login()?->is_superadmin ? self::TEAM_LOGIN : self::NOT_IDENTIFIED]);
            }
            // A mensagem da pessoa que está sendo respondida: é ela que mostra que houve resposta depois da prévia.
            $message = trim((string) $request->header('X-Libredesk-Message-UUID'));
            $conversation = $identity->contactId.':'.trim((string) $request->header('X-Libredesk-Conversation-UUID'));

            return $this->reply(['ok' => true, 'resultado' => $this->tools->run($name, $user, $input, $conversation, $message)]);
        } catch (SupportToolDenied $e) {
            return $this->reply(['ok' => false, 'erro' => $e->getMessage()]);
        } catch (Throwable $e) {
            Log::error('Falha numa ferramenta do atendimento.', ['tool' => $name, 'error' => $e->getMessage()]);
            report($e);

            return $this->reply(['ok' => false, 'erro' => 'O ODSign não concluiu a operação por uma falha interna. Consulte a situação antes de tentar de novo, porque parte dela pode ter sido feita, ou ofereça passar para a equipe.']);
        }
    }

    private function guard(Request $request): void
    {
        abort_unless(SupportAtende::enabled(), 404);
        abort_unless(SupportAtende::accepts($request->bearerToken()), 401, 'Não autenticado.');
    }

    /** @param array<string, mixed> $data */
    private function reply(array $data): JsonResponse
    {
        return new JsonResponse($data, 200, ['Cache-Control' => 'no-store, private'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
