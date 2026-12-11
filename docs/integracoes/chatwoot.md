# Chatwoot: atendimento, chat e central de ajuda (08/12/2026)

O atendimento da equipe fica no Chatwoot da Orvya Digital (`helpdesk.orvyadigital.com.br`, conta 1, em outro servidor). O
ODSign usa três partes dele, todas opcionais para o app: nenhuma falha do Chatwoot interrompe cadastro, envio, assinatura ou
pagamento.

| Parte | Onde |
|---|---|
| WhatsApp do atendimento | o ODSign repassa as mensagens recebidas e mostra os modelos que envia: `docs/integracoes/whatsapp.md` › Atendimento pelo Chatwoot |
| Chat com a equipe | no app e no site, nesta página |
| Central de ajuda | `https://ajuda.odsign.com.br`: `docs/site-e-ajuda.md` |

## Chat no app

- **Onde**: botão flutuante no canto inferior direito (`.ods-chat-fab`, no computador e no celular) e botão **Ajuda** da barra
  superior (Central de ajuda e Falar com a equipe), cujos itens, no celular, ficam no menu do perfil. Fora do Preparar, que é em
  tela cheia. Nunca no Superadmin, no "acessar como", no login, na assinatura nem nas páginas públicas.
- **Ligar**: Superadmin › Integrações › **Chatwoot**, com o endereço e o **código do widget** (`websiteToken` da caixa do site,
  público). Sem o código, aparece só a Central de ajuda. Desligar a integração tira o chat e para o repasse do WhatsApp.
- **Chave de identidade** (opcional e secreta, na caixa do site em Configuração): com ela, a pessoa entra no chat já com nome e
  e-mail, e o identificador vai assinado (HMAC). Sem ela, o chat pergunta os dados, porque um identificador sem assinatura
  deixaria qualquer um abrir a conversa de outra pessoa.
- **Carregamento** (`resources/js/lib/supportChat.ts`): o script só é baixado quando a pessoa abre o chat. O widget informa à
  equipe o endereço da página, e os de assinatura levam token: por isso ele é descarregado antes de qualquer página sem chat.
  Outra pessoa que entre no mesmo navegador começa uma conversa nova.
- **Código**: `App\Services\Support\SupportChat`, propriedade `help` de `HandleInertiaRequests`. Teste:
  `tests/Feature/SupportChatTest.php`.

## Botão do chat

No app, no site e na central, o botão é igual ao que o Chatwoot gera (decisão do dono, 08/12/2026): círculo de 64 px a 20 px do
canto, balão branco cheio de 24 px (`bubbleSVG`), sombra `0 8px 24px` a 16% (no hover, `0 8px 32px` a 40%) e o X de fechar com
o chat aberto, no ultramar, que é também a cor da caixa no Chatwoot. Como o script só carrega ao abrir, ele é uma cópia de
`app/javascript/sdk` (`sdk.css` e `bubbleHelpers.js`): se o Chatwoot mudar o dele, mude os três. No site e na central, o
original toma o lugar da cópia quando o chat carrega; no app fica sempre a cópia, que respeita os modais, o menu do celular e a
barra de ações em lote.

## Chat no site

Botão no canto inferior direito, no lugar do botão do WhatsApp (retirado em 08/12/2026), no componente `resources/views/components/site/chat.blade.php` do site (fora deste
repositório), com o endereço e o código em `config/site.php` › `chat` de lá. O script carrega ao abrir o chat ou quando já há
uma conversa no navegador (cookie `cw_conversation`, na lista de cookies do site). Na central de ajuda, o chat é o do próprio
portal, que também só carrega ao abrir (`docker/nginx/odsign-ajuda/central.js`).

O quadro do chat só abre em páginas HTTPS de `odsign.com.br` e dos subdomínios (domínios permitidos da caixa no Chatwoot).

## Organização do atendimento

Configurada no painel do Chatwoot, sem código aqui: equipe **atendimento odsign**, etiquetas por assunto, respostas prontas,
macros, automações (equipe e etiqueta por palavra-chave, só nas caixas do ODSign), o campo `codigo_envelope`, pesquisa de
satisfação no chat e encerramento depois de 14 dias sem atividade, exceto nas conversas que esperam resposta da equipe.

Desligadas por regra do produto: as campanhas (nenhuma mensagem promocional).

## Assistente virtual

Ligado em 08/12/2026, por decisão do dono, no chat e no WhatsApp: o Captain do Chatwoot ("Assistente do ODSign"), com o Claude, da
Anthropic. Responde com os artigos da central, consulta a conta de quem confirma o e-mail por código
(`docs/integracoes/mcp-atendimento.md`) e passa a conversa para a equipe. A caixa de e-mail segue só com a equipe. Textos legais:
`docs/legal/textos-2.16.md`. Para desligar: no Chatwoot, Captain › Assistente do ODSign › Caixas de entrada.
