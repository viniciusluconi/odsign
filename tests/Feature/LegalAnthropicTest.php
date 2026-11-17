<?php

namespace Tests\Feature;

use App\Support\Dates;
use App\Support\LegalInfo;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Anthropic (assistente virtual do atendimento pelo WhatsApp, desde a versão 2.2 pelo chat do app e desde a 2.3 pelo chat do site; na 2.4, os cookies do site; na 2.5, o chat do site com nome e WhatsApp; na 2.6, onde o assistente se identifica em cada canal; na 2.7, o app para iPhone, em LegalIosAppTest; na 2.8, o CPF ou CNPJ de quem assina e a agenda de contatos, em LegalContactsTest, e a selfie com documento, em LegalSelfieTest) nos documentos legais do site: na Política de
 * privacidade (dados, finalidades, compartilhamento e transferência internacional) e no Acordo de tratamento de dados,
 * como suboperadora só depois do aviso de 30 dias do item 7.2. Antes da data, assunto e nomes dos envelopes não vão
 * à API; os avisos de envelope vão só pelo tipo; a região de inferência não é fixada (Estados Unidos e outros países).
 */
class LegalAnthropicTest extends TestCase
{
    protected string $site = 'http://odsign.com.br';

    /** Local das chamadas sem região de inferência fixada, nas duas tabelas da Política e na do Acordo. */
    protected string $local = '<td>Estados Unidos e outros países onde a Anthropic opera</td>';

    public function test_privacy_policy_shows_the_assistant_and_anthropic_in_the_current_version(): void
    {
        $this->assertSame('2.10', LegalInfo::VERSION);

        $this->get("{$this->site}/privacidade")->assertOk()
            ->assertSee('Versão 2.10')->assertSee('Vigente desde 16/11/2026')
            ->assertSee('3.4. Atendimento pelo WhatsApp, pelo chat do app e pelo chat do site')->assertSee('assistente virtual')
            // Onde o assistente se identifica: no WhatsApp, na primeira resposta; nos chats do app e do site, no título da janela.
            ->assertSee('identificada como assistente virtual: no WhatsApp, na primeira resposta; no chat do app e no do site, no título da janela da conversa')
            // Chat do site: nome e WhatsApp no começo (sem conferência), a ligação com o cadastro só como referência, o código
            // no navegador, o IP só contra abusos, o que vai à Anthropic, a resposta pelo WhatsApp e as ofertas com autorização.
            ->assertSee('no começo do chat, o próprio assistente virtual pergunta como pode ajudar, o seu nome e o seu WhatsApp')
            ->assertSee('a conversa fica ligada a esse cadastro para a nossa equipe, só como referência: isso não confirma quem escreve nem libera dados da conta')
            ->assertSee('A conversa fica ligada a um código aleatório guardado num cookie necessário, que vale para o site e para a central de ajuda')
            ->assertSee('O endereço IP é usado só por até 24 horas, para limitar abusos, e não fica na conversa')
            ->assertSee('enviamos à Anthropic o nome informado, a página e o texto das mensagens da conversa')
            ->assertSee('o WhatsApp não vai à Anthropic')
            ->assertSee('no chat do site, o nome informado, a página e o texto das mensagens')
            ->assertSee('13.3. Quem conversa com a gente pelo chat do site sem ter cadastro, ou escreve para o nosso WhatsApp, também pode receber dicas, novidades e ofertas pelo WhatsApp')
            ->assertSee('no WhatsApp e no chat do site, para responder sobre a conta, o assistente primeiro confirma a identidade por um código enviado ao e-mail da conta')
            ->assertSee('O site e a central de ajuda usam só cookies e armazenamento local necessários, listados abaixo')
            // Chat do app: o que vai à Anthropic, sem código (a sessão), e a equipe respondendo no painel.
            ->assertSee('enviamos à Anthropic o seu nome, e-mail e perfil, o nome da conta e o plano, a tela do app e o texto das mensagens da conversa')
            ->assertSee('o assistente não pede código para consultar a sua conta e os envelopes que você vê no app')
            ->assertSee('no chat do app, nome, e-mail, perfil, conta, plano e tela de quem está logado e o texto das mensagens')
            ->assertSee('Execução de contrato e procedimentos preliminares a contrato (art. 7º, V)')
            ->assertSee('segundo os termos comerciais da Anthropic, os dados enviados pela API não são usados para treinar modelos')
            // O celular e o BSUID ou, de quem usa nome de usuário e não mostra o número, só o BSUID.
            ->assertSee('o celular e o identificador da conta do WhatsApp (BSUID), ou só o BSUID de quem usa nome de usuário no WhatsApp e não mostra o número')
            // A conversa vai à API (o ODSign é controlador); os arquivos, só pelo tipo e a legenda.
            ->assertSee('o que você e a nossa equipe escrevem; dos arquivos, só o tipo e a legenda ou o nome, nunca o próprio arquivo')
            // Antes de 13/12/2026, sem assunto nem nomes; a partir daí, com eles; os avisos de envelope só pelo tipo.
            ->assertSeeInOrder([
                'id="atendimento"',
                'antes de 13/12/2026, as consultas aos envelopes não levam à Anthropic o assunto nem os nomes do remetente, da empresa e dos destinatários',
                '(como "Destinatário 1") e as datas de envio, prazo e conclusão',
                'só a situação do documento e a da pessoa e as datas',
                'A partir de 13/12/2026, quando você pergunta sobre os envelopes da sua conta ou sobre o convite que recebeu, o assistente também vê o assunto e os nomes do remetente, da empresa e dos destinatários',
                'a Anthropic atua como suboperadora',
                'vão à Anthropic só pelo tipo (por exemplo, "convite com link pessoal"), nunca com o texto',
                'id="finalidades"',
            ], false)
            // Nas tabelas de compartilhamento e de transferência internacional: o local e a retenção.
            ->assertSeeInOrder([
                'id="compartilhamento"', 'Anthropic (Claude)', $this->local,
                'id="internacional"', 'Anthropic (Claude)', $this->local,
                'a partir de 13/12/2026, também o assunto e os nomes do remetente, da empresa e dos destinatários',
                'Pelo prazo dos termos comerciais da Anthropic (hoje, até 30 dias), e mais tempo só quando a lei ou a apuração de abuso exigir',
                'id="cookies"',
            ], false)
            ->assertDontSee('<td>Estados Unidos</td>', false)->assertDontSee('Anthropic, nos Estados Unidos');
    }

    public function test_dpa_lists_anthropic_as_subprocessor_only_after_the_30_day_notice(): void
    {
        $this->assertSame('13/12/2026', Dates::date(LegalInfo::ANTHROPIC_SUBPROCESSOR_FROM));

        $this->get("{$this->site}/tratamento-de-dados")->assertOk()
            ->assertSee('Versão 2.10')
            // A conversa do atendimento é dado da Operadora como controladora, salvo os trechos de envelope citados.
            ->assertSee('as conversas do atendimento pelo WhatsApp, pelo chat do app (botão Ajuda) e pelo chat do site e da central de ajuda com Usuários, Destinatários e visitantes, exceto os dados de envelopes que o assistente virtual consultar e citar nas respostas, que continuam sendo Dados do Cliente')
            ->assertSee('no WhatsApp e no chat do site, o assistente virtual só consulta os envelopes depois de confirmar a identidade do Usuário por um código enviado ao e-mail dele')
            ->assertSee('foi publicada nesta página em 13/11/2026 e vale a partir de 13/12/2026')
            ->assertSee('ficam guardados pelo prazo desses termos (hoje, até 30 dias), e mais tempo só quando a lei ou a apuração de abuso exigir')
            ->assertSee('Antes de 13/12/2026, as consultas do assistente aos envelopes não levam à Anthropic o assunto nem os nomes do remetente, da empresa e dos Destinatários')
            ->assertSee('O Controlador que não quiser a transferência à Meta pode usar o e-mail ou o SMS')
            ->assertSee('<td>Anthropic (API do Claude), a partir de 13/12/2026</td>', false)
            ->assertSeeInOrder([
                'id="suboperadores"', 'Anthropic (API do Claude), a partir de 13/12/2026',
                'Assunto do envelope, nomes do remetente, da empresa e dos Destinatários e a situação do envelope e de cada Destinatário',
                'só o tipo, sem o texto', $this->local,
                'id="internacional"', 'a partir de 13/12/2026',
                'o assunto, os nomes do remetente, da empresa e dos Destinatários e a situação do envelope e de cada Destinatário são transmitidos à Anthropic, que pode tratá-los nos Estados Unidos e em outros países onde opera',
                'id="comprovacao"',
                'vão à Anthropic só pelo tipo, sem o texto',
            ], false)
            ->assertDontSee('texto das mensagens do atendimento')
            ->assertDontSee('<td>Estados Unidos</td>', false)->assertDontSee('Anthropic, nos Estados Unidos');
    }

    public function test_anthropic_counts_as_subprocessor_from_midnight_in_brasilia(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-13 02:59:59', 'UTC')); // 12/12/2026 23:59:59 em Brasília
        $this->assertFalse(LegalInfo::anthropicSubprocessor());

        Carbon::setTestNow(Carbon::parse('2026-12-13 03:00:00', 'UTC')); // 13/12/2026 00:00 em Brasília
        $this->assertTrue(LegalInfo::anthropicSubprocessor());

        Carbon::setTestNow();
    }

    public function test_privacy_policy_explains_the_google_login_and_the_sms_code_in_version_2_5(): void
    {
        $this->get("{$this->site}/privacidade")->assertOk()
            ->assertSee('Entrar com o Google (opcional):', false)
            ->assertSee('Não recebemos a sua senha do Google nem guardamos a foto ou os tokens de acesso')
            ->assertSee('Permitir entrar com o Google ou com um código por SMS no celular confirmado')
            ->assertSee('<td>Google</td>', false);
        $this->get("{$this->site}/termos-de-uso")->assertOk()->assertSee('pelo acesso às contas Google e aos celulares que os seus Usuários usam para entrar');
    }
}
