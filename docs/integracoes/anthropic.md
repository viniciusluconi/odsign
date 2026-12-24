# Anthropic: Preencher com IA

Decisão do dono de 11/12/2026, na proposta "Envio com leitura do documento pela IA" (Claude Doc da equipe). A regra
"Sem IA no produto" (07/12/2026) foi revogada no mesmo dia e trocada por: **IA só para ler o documento e sugerir os
destinatários (Anthropic), por escolha de quem envia; o envio sem IA continua o padrão e o administrador pode desligar a
IA da conta.**

**Situação (22/12/2026):** funcionalidade `envelopes.ai_recipients` e integração `anthropic` ligadas na produção, com os
textos legais da 2.17 em diante (`docs/legal/textos-2.17.md`). A IA só aparece com as duas ligadas e com a chave da API
(Superadmin › Integrações). O teste com documentos reais (abaixo) usa essa chave.

## O que a pessoa vê

- **A pergunta ao adicionar um documento (24/12/2026):** a janela **Preencher os destinatários com IA?** (`AiOfferDialog`)
  aparece toda vez que um documento entra num rascunho, venha ele do Início, do Aceite via WhatsApp ou de Preparar, e diz
  que a análise é gratuita, que a pessoa confere tudo e que a IA só lê se ela permitir. São duas respostas, **Preencher com IA** e
  **Preencher manualmente**, e só elas fecham a janela (sem o X, o Esc nem o clique fora). É o único caminho para a IA: o
  botão Preencher com IA da página saiu no mesmo dia, por decisão do dono.
  - Vários arquivos escolhidos de uma vez: uma pergunta só. Documento adicionado enquanto a IA lê: a pergunta espera ela
    terminar, e a leitura seguinte vale para todos os documentos.
  - A pergunta sem resposta fica no envelope (`ai_extraction.status = offered`, `AiReadings::offer`): recarregar a tela ou
    voltar ao rascunho depois não a perde. Respondida, só volta com outro documento.
  - Não aparece: no modelo e na correção, com a IA desligada (na plataforma, para a pessoa ou na conta), sem leituras no mês (o
    motivo fica em Adicionar destinatários) e no "acessar como". Os rascunhos da API não perguntam.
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
- Mais gente do que cabe no envelope (50 pessoas): entram as primeiras, e um aviso diz quantas faltam (22/12/2026).
- Nada sai sem a pessoa conferir e apertar **Enviar para assinatura**. Quem já estava na lista nunca é apagado nem
  trocado: ganha só o motivo. Você mesmo vira o Incluir-me.

### Nos apps do celular (24/12/2026)

A mesma pergunta, a cada documento que entra em Preparar (da escolha de arquivos, das fotos, da digitalização ou do Compartilhar),
no envio padrão e no Aceite via WhatsApp, com as mesmas etapas, o motivo de cada pessoa, "Falta o contato", "Confira…", os citados e as
regras de não apagar nem trocar o que já estava (`AiFill` nos dois núcleos, com os mesmos testes). O que muda:

- O envelope em montagem fica no aparelho, e não num rascunho do servidor. Com o sim, o app manda os documentos **só para a leitura**
  (`POST /api/app/ai-readings`) e consulta o resultado. No envio, eles vão de novo.
- A pergunta sem resposta fica com o envelope em montagem, e some com ele. Arquivo que o servidor recusaria (formato, tamanho) não é
  perguntado até a pessoa o trocar. Sem rede no começo, a pergunta volta; arquivo que não se lê diz o motivo.
- O trecho lido, o CPF ou CNPJ e o campo a conferir aparecem ao abrir o destinatário. Os papéis entram em **Assina como**, que os apps
  passaram a ter (até três, com o "Outro"; `sign_as` em `POST /api/app/envelopes`, nomes em `me.sign_roles`).
- **No iPhone**, a janela não diz que a análise é gratuita (o app não fala de preço, regra 3.1.3 da App Store) e diz que o documento vai
  para a Anthropic, porque a regra 5.1.2(i) pede o nome do terceiro de IA antes da permissão.
- `me.features.ai_recipients` (`available` e `reason`) decide se a pergunta aparece. Sem ele (servidor antigo), nada aparece.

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
| Integração | Superadmin › Integrações › Anthropic (tipo `anthropic`: chave da API cifrada e modelo; Testar consulta o modelo com a chave). Não liga sem a chave |
| Funcionalidade | `envelopes.ai_recipients` (de base, `FeatureManager::BASE`: todos os planos), ligada no padrão global desde 11/12/2026 |
| Desligar por conta | Configurações › Dados da empresa › Preencher com IA (`accounts.settings.ai.enabled`), só para o administrador e só com a IA disponível |
| Limite | `App\Services\Ai\AiReadings`: 1,5 vez o limite de envelopes do mês do plano, para cima (Starter com 5: 8 leituras); sem limite de envelopes, sem limite. Falha antes de a IA ler não conta. Acabou: a pergunta não aparece, e Adicionar destinatários diz o motivo |
| Leitura | `App\Services\Ai\RecipientExtractor` (pedido, esquema e conferência da resposta) e `AnthropicReader` (SDK oficial `anthropic-ai/sdk`, PDF como bloco de documento, saída estruturada em `output_config.format`) |
| Fila | `App\Jobs\ExtractRecipients`, fila padrão, uma tentativa; na hospedagem compartilhada, depois da resposta no mesmo processo. A fila é a dos convites: a leitura inteira cabe em `ai.timeout` (60 s), com a segunda tentativa só para a falha que vem logo e com o tempo que sobrou (`AnthropicReader::withinTime`, sem as novas tentativas do SDK, que recomeçam o tempo), e o limite do job é um minuto maior. Se a fila para no meio, `failed()` registra o motivo e libera a tela (22/12/2026) |
| Resultado | `envelopes.ai_extraction` (a pergunta sem resposta ou a leitura: situação, sugestões e citados), apagado ao aplicar na tela, em Preencher manualmente, no envio e com o envelope |
| Uso e custo | `ai_readings` (modelo, páginas, tokens, custo estimado, tempo, quantos sugeridos, erro), sem nada do documento; resumo do mês em Superadmin › Integrações › Anthropic |
| Rotas | `envelopes.store` com `ai=1`; `POST/GET/DELETE /envelopes/{envelope}/ia` (`envelopes.ai.start`, `.status`, `.discard`) |
| Apps do celular | `App\Services\Ai\UploadedReadings` (documentos cifrados na pasta da conta, `envelopes/{conta}/leituras-ia`, até a IA os ler; sugestões cifradas no cache por até 15 min), `App\Jobs\ReadUploadedDocuments` e `POST`, `GET` e `DELETE /api/app/ai-readings` (`Mobile\AiReadingController`), só para quem pediu a leitura. O que uma fila parada deixar sai na `system:prune`, de hora em hora |
| Registro | `ai_requested` e `ai_suggested` no log de atividades, só com a contagem (`Envelope::activityChanges` tira `ai_extraction` do que o log guarda de cada mudança); a trilha do PDF não muda |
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

## Notas da versão

Outro uso da mesma integração, só do Superadmin e por decisão do dono de 23/12/2026: as faíscas do modal Alterar versão
(`docs/superadmin.md` › Troca de versão e redeploy), uma nas Notas da revisão e outra nas Alterações realizadas.

- **O que vai:** as mensagens dos commits desde a versão no ar (até 200, sem autor, coautor nem e-mail) e os nomes dos
  arquivos mudados. Nada de cliente, de documento, nem o código (`GitRepository::sinceVersion`).
- **O que volta:** as notas em uma ou duas frases, ou até 8 alterações, uma por linha. O texto entra no campo e nada é
  guardado até a pessoa confirmar a troca. Falha vira a mensagem do campo, e dá para escrever à mão.
- **Modelo:** próprio, em `config/ai.php` › `release_notes` (Claude Sonnet 5.6, esforço médio). O modelo da integração
  segue valendo só para a leitura dos documentos.
- **Registro:** `system_release_ai` em Atividades, só com o campo. Não entra em `ai_readings`, que é das contas.

## Teste com documentos reais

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
resposta bruta (nem no log). Dos apps, os documentos mandados para a leitura saem assim que a IA os lê (ou a pessoa cancela), e as
sugestões, quando o app as recebe ou em 15 minutos. A chave nunca vai para o log nem para a tela (só os 4 últimos caracteres).
