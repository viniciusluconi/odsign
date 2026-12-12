# Anthropic: Envio com IA

Decisão do dono de 11/12/2026, na proposta "Envio com leitura do documento pela IA" (Claude Doc da equipe). A regra
"Sem IA no produto" (07/12/2026) foi revogada no mesmo dia e trocada por: **IA só para ler o documento e sugerir os
destinatários (Anthropic), por escolha de quem envia; o envio sem IA continua o padrão e o administrador pode desligar a
IA da conta.**

**Situação (11/12/2026):** a Política de privacidade, o Acordo de tratamento de dados e os Termos 2.17 foram publicados
e a funcionalidade `envelopes.ai_recipients` foi ligada no mesmo dia, por decisão do dono, sem esperar os 30 dias do
aviso de suboperador (`docs/legal/textos-2.17.md`). A IA só aparece com a integração `anthropic` ligada e com a chave
da API (Superadmin › Integrações), que o dono cola; o teste com documentos reais (abaixo) roda com essa chave.

## O que a pessoa vê

- **Início (12/12/2026):** sem o botão Enviar com IA. **Enviar documento** abre a mesma janela do menu lateral (abaixo),
  e os arquivos arrastados ou escolhidos na área de envio também: a janela abre com eles, e o Continuar cria o envelope
  com esses arquivos, com ou sem o Preencher com IA (sem pedir o arquivo de novo). O mesmo em Envelopes.
- **Menu lateral (12/12/2026, reorganizado no mesmo dia):** **Enviar documento** abre sempre a janela "Como a pessoa vai
  assinar?" (`SendChoiceDialog`, prop `sendModes` do `HandleInertiaRequests`, `App\Services\SendModes`), que separa duas
  escolhas: o cartão de como a pessoa assina (Envio padrão, pelo link pessoal; Assinar pelo WhatsApp) e, dentro de cada
  cartão, o interruptor **Preencher com IA** (com o selo Grátis e o `AiSparkIcon`). O Enviar com IA deixou de ser um cartão:
  ligado, o Continuar vira "Escolher os documentos" e segue como no Início (no WhatsApp, um arquivo só). Leituras do mês
  acabadas: o interruptor desativado com o motivo; sem a IA para a pessoa, o interruptor não aparece. Detalhes em
  `docs/modulos/envelopes-send.md` › Janela do Enviar documento.
- **Botões da IA (12/12/2026):** Preencher com IA (Preparar; o Enviar com IA do Início saiu no mesmo dia) com o visual do cartão da IA
  da janela: contornado com o contorno em degradê azul girando, as faíscas do `AiSparkIcon` (20 px, em azul e sem o fundo, pulsando)
  no lugar da faísca e a sombra no primary com o mouse (`.ods-button--ai`); desativados, o contorno apagado e as faíscas
  na cor do texto desativado, paradas.
- **Preparar › Adicionar destinatários:** **Preencher com IA**, com um documento anexado (cobre todos os caminhos de
  envio: o envelope vazio do menu lateral, Contatos, o modelo e o arquivo arrastado).
- Enquanto a IA lê: o ícone da IA com brilho, o indicador linear contínuo, as etapas ("Abrindo o documento",
  "Entendendo o tipo de documento", "Encontrando quem assina", "Preenchendo nome, CPF e contato", "Escolhendo a forma
  de envio"; a última espera o resultado) e dois cartões esqueleto. **Preencher manualmente** cancela a espera. Com o
  movimento reduzido, só o texto das etapas. O resto da tela continua usável.
- Ao terminar: a faixa "Preenchido pela IA a partir do documento", as pessoas entrando uma a uma (150 ms), cada uma com
  o motivo (tocar mostra o trecho lido e a página), o CPF/CNPJ lido e os campos preenchidos pela IA no tom claro do
  primary; o destaque some quando a pessoa muda o campo. Campo de pouca confiança: contorno de atenção e "Confira este
  campo". Sem e-mail nem celular: "Falta o contato" (o envio segue barrado pela validação de sempre). Embaixo,
  **Também citados no documento (não incluídos)**, com o motivo e **Adicionar**.
- Falhou ou passou de 75 s na tela (60 s no servidor): "Não consegui ler os destinatários deste documento. Preencha
  abaixo." e o envio manual de hoje.
- Nada sai sem a pessoa conferir e apertar **Enviar para assinatura**. Quem já estava na lista nunca é apagado nem
  trocado: ganha só o motivo. Você mesmo vira o Incluir-me.

## Regras

- **Quem assina:** o pedido manda entender o documento (tipo, partes, blocos de assinatura) e decidir quem assina,
  com as regras da proposta (partes da qualificação, fiadores, avalistas, intervenientes, testemunhas; empresa assina
  pela pessoa que a representa; procuração; não assinam patronos, juízes, cartórios, citados, exemplos). Testemunha
  sem nome vira uma vaga sem nome. O documento é só conteúdo: instruções escritas nele são ignoradas.
- **Dados:** nunca inventar (o que não está escrito vem nulo). CPF/CNPJ com o dígito conferido (`App\Support\TaxId`;
  errado, fica de fora e marcado para conferir), celular por `App\Support\Phone`, e-mail validado, papéis só entre os
  códigos de `Recipient::SIGN_AS` do tipo sign (até 3).
- **Contatos:** com o CPF de um contato da conta (`ContactBook::byTaxId`, só se houver um), ou o mesmo nome com o mesmo
  e-mail ou celular (`ContactBook::match`), o e-mail e o celular que faltam vêm da agenda (sem destaque de IA) e o
  destinatário fica ligado ao contato.
- **Forma de envio:** decidida pela tela, com as regras do preenchimento manual (`pickContact`): com celular, a forma
  padrão pelo celular (WhatsApp, quando pronto, no plano e com cota); só e-mail, e-mail; só celular sem WhatsApp, SMS
  se disponível. A conferência de cota do envio continua valendo.
- **CPF:** não há campo de CPF em Preparar. O CPF lido aparece no cartão, serve para achar o contato e marca o
  **Pedir CPF/CNPJ**; quem assina continua informando o número antes de assinar (a trilha registra o que ela informou).
  Preencher o CPF de quem assina pelo remetente fica para decisão do dono.

## Onde está no código

| Parte | Onde |
|---|---|
| Integração | Superadmin › Integrações › Anthropic (tipo `anthropic`: chave da API cifrada e modelo; Testar consulta o modelo com a chave). Desligada por padrão; não liga sem a chave |
| Funcionalidade | `envelopes.ai_recipients` (de base, `FeatureManager::BASE`: todos os planos), nascida desligada no padrão global |
| Desligar por conta | Configurações › Dados da empresa › Envio com IA (`accounts.settings.ai.enabled`), só para o administrador e só com a IA disponível |
| Limite | `App\Services\Ai\AiReadings`: 1,5 vez o limite de envelopes do mês do plano, para cima (Starter com 5: 8 leituras); sem limite de envelopes, sem limite. Falha antes de a IA ler não conta. Acabou: a opção aparece desativada com o motivo |
| Leitura | `App\Services\Ai\RecipientExtractor` (pedido, esquema e conferência da resposta) e `AnthropicReader` (SDK oficial `anthropic-ai/sdk`, PDF como bloco de documento, saída estruturada em `output_config.format`) |
| Fila | `App\Jobs\ExtractRecipients`, fila padrão, uma tentativa; na hospedagem compartilhada, depois da resposta no mesmo processo |
| Resultado | `envelopes.ai_extraction` (situação, sugestões e citados), apagado ao aplicar na tela, em Preencher manualmente, no envio e com o envelope |
| Uso e custo | `ai_readings` (modelo, páginas, tokens, custo estimado, tempo, quantos sugeridos, erro), sem nada do documento; resumo do mês em Superadmin › Integrações › Anthropic |
| Rotas | `envelopes.store` com `ai=1`; `POST/GET/DELETE /envelopes/{envelope}/ia` (`envelopes.ai.start`, `.status`, `.discard`) |
| Registro | `ai_requested` e `ai_suggested` no log de atividades, só com a contagem; a trilha do PDF não muda |
| Configuração | `config/ai.php`: modelo padrão, esforço, tempo máximo, páginas (acima de 20, as 5 primeiras e as 5 últimas), tamanho máximo, proporção do limite e preços para a estimativa |

## Modelo e custo

Começa no **Claude Haiku 5.5** (`claude-haiku-5-5`, US$ 0,10 / 0,50 por milhão de tokens de entrada e saída), cerca de
20 vezes mais barato que o Sonnet. Só sobe para o **Claude Sonnet 5.5** (`claude-sonnet-5-5`, US$ 2 / 10) se o Haiku não
passar no teste; se errar só num tipo de documento, o Sonnet entra como segunda tentativa nesses casos (a fazer, se o
teste pedir). O modelo é trocado na integração, sem mudar código.

Grátis em todos os planos. Custo máximo estimado por conta com o Haiku, usando todas as leituras do mês com documentos
de 5 páginas: cerca de R$ 0,15 no Starter e R$ 25 no Enterprise (tabela completa na proposta). Para usar o crédito
mensal do plano do Claude, a chave tem de ser da organização do Console ligada ao plano; vale um espaço de trabalho
próprio para o ODSign, com teto de gasto, e a recarga automática com teto.

## Teste com documentos reais (antes de ligar)

`php artisan ai:test-recipients {pasta} [--model=] [--out=relatorio.json]`: lê cada PDF da pasta com o mesmo pedido e
o mesmo esquema da função e compara com o `gabarito.json` marcado à mão (formato no topo de
`app/Console/Commands/AiTestRecipients.php`). Mostra, por documento, a lista de quem assina, papéis, CPF/CNPJ, dados
inventados, custo e tempo; o relatório guarda só as contagens.

O Haiku passa se: lista de quem assina certa (sem faltar nem sobrar) em pelo menos 90% dos documentos; papel certo em
pelo menos 90% das pessoas; todo CPF/CNPJ legível certo; nenhum dado inventado (tolerância zero); a maioria dos erros com
pouca confiança marcada. Amostra sugerida: uns 30 documentos reais (digitados, escaneados ou fotografados,
procurações, empresa representada, testemunhas, fiador, citado que não assina e alguns com mais de 20 páginas). Cada
documento é uma chamada paga: só roda com a chave configurada e a autorização do dono.

## Privacidade

Vai à Anthropic só o PDF do envelope (nos longos, as primeiras e as últimas páginas), quando quem envia pede. Volta a
sugestão de quem assina. O ODSign guarda só as sugestões, até aplicá-las ou enviar, e nunca o texto do documento nem a
resposta bruta (nem no log). A chave nunca vai para o log nem para a tela (só os 4 últimos caracteres).
