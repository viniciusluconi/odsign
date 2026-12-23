# Atendimento no Libredesk: chat e assistente de IA (11/12/2026)

O chat do ODSign fica na caixa **Site e app ODSign** do Libredesk deste servidor (`atende.orvya.net`, o mesmo do
Orvya). Abre no site (`odsign.com.br`), na central de ajuda (`ajuda.odsign.com.br`) e no app (`app.odsign.com.br`). Quem
responde primeiro é o **Assistente ODSign**, um agente de IA do Libredesk (modelo da Anthropic, o provedor de IA que o
Libredesk já usa). Ele responde pela central de ajuda e resolve na conta da pessoa, com as ferramentas que o ODSign
expõe. Quando não resolve, passa para a equipe **Suporte ODSign**.

**Desligado por decisão do dono de 22/12/2026:** o chat, o assistente e a central de ajuda. O código fica, para poder religar:
veja "Desligar e religar", no fim. No servidor, o chat ainda estava ligado nessa data, à espera do passo de desligar
(`docs/pendencias.md`, item 1).

## Peças

| Onde | O quê |
|---|---|
| ODSign | `App\Services\Support\SupportTools` (ferramentas), `AtendeIdentity` (quem é a pessoa), `SupportAtende` (situação), `SupportChat` (widget no app), `App\Http\Controllers\Api\AtendeToolsController`, rotas `GET /api/atende/ferramentas` e `POST /api/atende/ferramentas/{nome}` (fora do contrato da API v1), comando `support:atende`, `resources/js/lib/supportChat.ts` (carregado pelo `WorkspaceLayout`). Teste: `tests/Feature/AtendeToolsTest.php` |
| Libredesk | caixa, equipe, ferramentas, assistente e regra (conversa nova da caixa vai para o assistente) criados por `/opt/libredesk-deploy/scripts/odsign_atende.py`; central "odsign" com o chat da caixa; patch `v2.10.0-orvya-kb-por-central.patch`, que limita a busca do assistente aos artigos da central da caixa (`help.help_center_id`), para os artigos do ODSign e do Orvya não se misturarem |
| Site (Hostinger) | o script do widget no fim das páginas, com a caixa |

## Ferramentas

Todas com o prefixo `odsign_` (os nomes são únicos no Libredesk, que também tem as do Orvya).

| Ferramenta | O que faz | Quem |
|---|---|---|
| `odsign_identificar_pessoa`, `odsign_confirmar_codigo`, `odsign_esquecer_identidade` | código de 6 dígitos no e-mail de login, que liga a conversa à conta por 12 h | visitante do site |
| `odsign_planos_disponiveis` | planos à venda, preços e limites | qualquer um |
| `odsign_resumo_da_conta` | perfil, plano, assinatura, uso do mês, cancelamento, administradores, funcionalidades fora do plano | identificado |
| `odsign_enviar_link_de_senha` | link para criar nova senha (`PasswordLinks`), só ao e-mail de login da própria pessoa | identificado |
| `odsign_cobrancas`, `odsign_segunda_via` | últimas cobranças, fatura, Pix copia e cola e linha digitável | administrador |
| `odsign_alterar_plano` | pedido de plano por Pix ou boleto (`BillingService::checkout`); no cartão, só o link da página de pagamento | administrador, com prévia |
| `odsign_cancelar_plano`, `odsign_desfazer_cancelamento` | `PlanCancellation::cancel` e `resume` | administrador, com prévia |
| `odsign_buscar_envelopes`, `odsign_ver_envelope`, `odsign_reenviar_convite`, `odsign_reprocessar_prova` | envelopes que a pessoa vê; reenviar e reprocessar só quem enviou ou administra | identificado, a partir do fim do aviso |

Fora de propósito: excluir, anular ou corrigir envelopes, cupom, estorno, desconto, e-mail de login, celular, dados de
cartão, a senha em si, link de assinatura, documentos, fotos e códigos. Esses pedidos vão para a equipe.

## Segurança

- **Sem shell nem acesso ao código**: o assistente só chama estas ferramentas, que usam os mesmos serviços das telas
  (regras de visão, perfis, travas, log de atividades). Nenhum comando livre no servidor.
- **Quem é a pessoa**: vem só dos cabeçalhos que o servidor do Libredesk põe em cada chamada (`X-Libredesk-Contact-*`), que
  o modelo não vê nem altera. No app, o widget leva um JWT assinado com o segredo da caixa. O id externo é
  `ods-{id}.{assinatura}`, com HMAC da chave do app, e um contato criado à mão no Libredesk não age como ninguém. No site, a
  pessoa recebe o código no e-mail de login (assunto "Código para o atendimento do ODSign"), com até 3 tentativas por código
  e limite de envios por contato e por e-mail. A resposta é a mesma com ou sem conta.
- **Recusados pelo código**: Superadmin e quem usa a verificação em duas etapas, porque o código por e-mail não pode valer
  mais que o segundo fator. Quem usa as duas etapas abre o chat logado no app. O Superadmin vê o chat no app, mas as
  ferramentas nunca agem como ele, nem pelo login. O "acessar como" não tem o chat.
- **Duas etapas**: mudar, cancelar ou desfazer o cancelamento do plano só com o `codigo_da_previa` que a primeira chamada
  devolveu, para a mesma conversa, a mesma pessoa e os mesmos dados, em até 10 minutos.
- **Token**: no ODSign fica só o hash SHA-256 (integração `support_atende`, cifrada). O token fica no Libredesk (cabeçalho
  das ferramentas) e em `/opt/libredesk-deploy/.env` (`ODSIGN_ATENDE_TOOLS_TOKEN`).

## Textos legais e dados de envelopes

A Política de privacidade, o Acordo e os Termos 2.17 (publicados em 11/12/2026, `docs/legal/textos-2.17.md`) registram o
**fim** do chat, do assistente virtual e da consulta da conta pelo assistente. O chat deste documento foi ligado no mesmo
dia, depois da 2.17: até uma versão nova dos textos voltar a prevê-los (finalidade, a Anthropic como suboperadora no
atendimento e o cookie do widget, `libredesk-*`), o chat fica em desacordo com os textos publicados: risco aceito pelo
dono em 11/12/2026 e encerrado com a decisão de 22/12/2026 de desligar.

Os dados dos envelopes são Dados do Cliente, e o Acordo (7.2) pede 30 dias de aviso antes de um suboperador novo. O aviso
de 08/12/2026 (textos 2.16) para o assistente foi encerrado pela 2.17. Por isso as quatro ferramentas de envelope ficam
**fechadas** (`--envelopes-from=nunca`) até um aviso novo; depois dele, informe o dia do fim do prazo.

## Operar

```bash
php artisan support:atende                                   # situação
php artisan support:atende --token-hash=<sha256> --url=https://atende.orvya.net --inbox=<uuid> --widget-secret=<segredo> --on
php artisan support:atende --envelopes-from=aaaa-mm-dd       # fim de um aviso novo de 30 dias; "nunca" fecha (hoje)
php artisan support:atende --off                             # desliga o chat no app e as ferramentas na hora
```

## Desligar e religar

Desligado é a configuração, sem mudar código: `php artisan support:atende --off` (chat e assistente) e `DOCS_DOMAIN=` vazio no
`.env` (central; é também o padrão de `config/site.php`), com `php artisan config:clear`, `php artisan optimize` e o reinício de
`queue`, `queue-fast` e `scheduler`. O que cada ponto faz (`HelpCenterOffTest`):

| Onde | Com o atendimento e a central desligados |
|---|---|
| Menu do perfil | sem Falar com o atendimento e sem Central de ajuda; no lugar, **Fale conosco**, do site |
| Botão e script do chat | não carregam (numa aba já aberta, somem ao recarregar) |
| `/api/atende/ferramentas` | 404 |
| Configurações › API e automações | somem os quatro guias da central; a Referência da API e a de eventos continuam, porque são do site |
| `/.well-known/oauth-authorization-server` | sem `service_documentation` |
| Contrato da API | os guias apontam para `odsign.com.br/ajuda/api` |
| Apps do iPhone e do Android | Central de ajuda abre o Fale conosco (o endereço vem do servidor) |
| E-mails | não usam a central: os links do rodapé são os de Superadmin › Configurações gerais › E-mails |

Fora deste repositório: o site tem o script do chat e links para a central, a URL de suporte da App Store é
`https://odsign.com.br/contato` e o endereço `ajuda.` precisa responder com um redirecionamento, para os apps já instalados, os
buscadores e os links antigos.

Para religar: `support:atende --on`, `DOCS_DOMAIN=ajuda.odsign.com.br` e `php artisan api:spec`, depois de uma versão nova dos
textos legais que preveja o chat e o assistente.

Mudou o nome, a descrição ou os parâmetros de uma ferramenta? Rode de novo `python3 /opt/libredesk-deploy/scripts/odsign_atende.py`
para o Libredesk ler as definições. As instruções do assistente ficam nesse script.
