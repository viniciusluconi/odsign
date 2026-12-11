# Política de privacidade e Acordo de tratamento de dados 2.17 (rascunho)

**Situação:** **rascunho, não publicado** (11/12/2026). Texto para o dono e o jurídico revisarem; só vai ao site
(Hostinger, fora deste repositório) com a revisão do dono. Substituirá a 2.16 (`textos-2.16.md`).

**Por que muda:** duas mudanças numa versão só.

1. **Envio com IA** (decisão de 11/12/2026, `docs/integracoes/anthropic.md`): quando quem envia escolhe Enviar com IA
   ou Preencher com IA, o documento do envelope, com os dados pessoais de quem assina e de terceiros, vai à Anthropic.
   Os dados do envelope são do Cliente: o Acordo pede o aviso de 30 dias de suboperador novo (7.2). A funcionalidade só
   é ligada depois desse prazo.
2. **Fim do atendimento pelo WhatsApp e do chat no app** (11/12/2026, `docs/pendencias.md`): sai da Política o
   assistente virtual do atendimento, o WhatsApp do suporte e o Google Analytics da central; entra o Libredesk no lugar
   do sistema de atendimento. (Esses trechos ficam com o dono: a 2.16 é a base.)

## Em aberto, com o dono e o jurídico

1. **Base legal** da leitura pela IA: execução de contrato e legítimo interesse (art. 7º, V e IX), a confirmar.
2. **Transferência internacional:** o contrato de dados da Anthropic traz as cláusulas-padrão da UE, do Reino Unido e da
   Suíça; conferir se há as cláusulas da ANPD (Res. CD/ANPD nº 19/2024) ou outra base do art. 33 da LGPD, em especial
   para quem não é cliente (quem só recebeu um documento para assinar).
3. **Retenção na Anthropic:** conferir nos termos comerciais vigentes na data da publicação (a 2.16 usou até 30 dias, e
   até 2 anos para o que os sistemas de segurança dela sinalizarem) e se a Anthropic usa os dados da API para treinar
   modelos (a frase abaixo diz que não; confirmar antes de publicar).
4. **Aviso aos administradores** (seção 16 da Política e 7.2 do Acordo): por e-mail e no sino, como na 2.16, com a
   data de vigência do suboperador (publicação + 30 dias).

## Política de privacidade

**Em resumo (item novo):**

> Se você escolher enviar com IA, o documento que você anexou é lido por uma inteligência artificial da Anthropic, dos
> Estados Unidos, para sugerir quem assina. O envio sem IA continua disponível, e nenhum documento vai para a IA sem a
> sua escolha.

**3.x, onde trata dos envelopes (item novo):**

> **Preenchimento de destinatários pela IA:** só quando você escolhe Enviar com IA ou Preencher com IA, enviamos à
> Anthropic o arquivo do documento (nos documentos longos, só as primeiras e as últimas páginas). A IA devolve sugestões
> de quem assina: nome, CPF, celular, e-mail, papel e o trecho do documento de onde saiu cada um. Guardamos só essas
> sugestões, até o envelope ser enviado ou excluído, e nunca guardamos o texto lido. A Anthropic não usa esses
> documentos para treinar os modelos dela. A IA pode errar, e você confere tudo antes de enviar. O administrador da
> conta pode desligar as opções com IA em Configurações.

**4. Finalidades e bases legais (linha nova):**

| Para quê | Base legal (LGPD) |
|---|---|
| Sugerir os destinatários de um envelope a partir do documento, quando quem envia pede | Execução de contrato e legítimo interesse (art. 7º, V e IX), a confirmar com o jurídico |

**6.1. Com quem compartilhamos (linha da Anthropic, no lugar da do atendimento):**

| Fornecedor | Para quê | Local |
|---|---|---|
| Anthropic | Ler o documento e sugerir os destinatários, quando quem envia pede (seção 3.x). Recebe o arquivo do documento, com os dados pessoais que ele contiver | Estados Unidos e outros países |

**7.1. Transferência internacional (linha da Anthropic):**

| Fornecedor | Destino | Dados e finalidade | Duração |
|---|---|---|---|
| Anthropic | Estados Unidos e outros países onde ela processa dados | O arquivo do documento escolhido, para sugerir os destinatários | O prazo dos termos comerciais da Anthropic na data da publicação (conferir) |

**7.2:** a transferência à Anthropic se apoia na execução do contrato e nas garantias do contrato de dados dela,
conforme o jurídico indicar.

**9. Por quanto tempo guardamos (linha nova):**

| Dados | Prazo |
|---|---|
| Sugestões de destinatários feitas pela IA | Até serem aplicadas na tela, ou até o envelope ser enviado ou excluído. O texto do documento não é guardado. Na Anthropic, os prazos da seção 7.1 |

## Acordo de tratamento de dados

**7.2, tabela de suboperadores (linha nova):**

| Suboperador | Para quê | Dados | Local |
|---|---|---|---|
| Anthropic, a partir de [data da publicação + 30 dias] | Ler o documento e sugerir os destinatários, quando o Usuário pede | O arquivo do documento (ou as primeiras e as últimas páginas), com os dados pessoais que ele contiver | Estados Unidos e outros países |

**8.1 (frase nova):** Quando um Usuário escolhe enviar com IA, o documento é transmitido à Anthropic, que pode
processá-lo nos Estados Unidos e em outros países, só para sugerir os destinatários.

**8.2 (frase nova):** O Cliente que não quiser essa transferência pode desligar as opções com IA da Conta em
Configurações.

## Depois de aprovar

1. Publicar a 2.17 na Hostinger e mandar o aviso aos administradores, como na 2.16.
2. Ligar a integração e a funcionalidade só depois dos 30 dias do Acordo.
3. Atualizar este arquivo com a data da publicação.
