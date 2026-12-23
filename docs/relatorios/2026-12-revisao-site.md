# Mudanças no site (odsign.com.br) e na central de ajuda

**Situação:** proposta de 22/12/2026, aprovada pelo dono em 23/12/2026, para aplicar no site (Hostinger, fora deste repositório). Nada foi mudado.

**O que foi conferido:** as 60 páginas do `sitemap.xml`, lidas inteiras no dia 22/12/2026, e a central (início, 11 coleções e 93 artigos). A cópia da central (93 artigos e 11 coleções) está em `central-export.json`, entregue ao dono no chat.

**Como usar a tabela da parte 1:** cada **Trecho atual** é o texto literal da página, conferido por programa. O sinal ⏎ marca uma quebra de linha. **[ADVOGADO]** pede revisão jurídica.

**Depois das decisões de 23/12/2026** (o dono aprovou todas):
- **Ajuda:** a central vira páginas do site, e o endereço antigo redireciona (partes 8 e 9).
- **Uso justo:** fica, explicado nos Termos. O Starter passa a ter **30 mensagens de WhatsApp e 30 SMS por mês**: os trechos novos já dizem isso; a página de planos pega o número da API quando ele for posto no Superadmin.
- **WhatsApp:** o número em uso é o do QR Code, então as linhas que tiram "número oficial" valem.
- **Verificação de documento excluído:** o ODSign passa a responder que o documento foi concluído e que quem enviou excluiu o envelope. Isso vale para as exclusões feitas depois da versão 1.6.0.
- **Conta em atraso ou sem plano:** depois de 15 dias, só o envio para. Todos continuam entrando e baixando os documentos.
- **Webhooks:** onde o texto disser "3 tentativas", agora são tentativas por 6 horas, com aviso no sino da conta.
- **Trocar de plano:** o plano menor começa no próximo vencimento. Dá para trocar o cartão e a forma de pagamento em Plano e cobrança.
- **Preparar:** o rascunho é guardado sozinho. Lembretes automáticos saem das 8h às 20h.

**O que manda na maior parte das linhas:** a página de planos (lida em 22/12/2026) mostra modelos, envio em massa, documento pessoal, selfie, relatórios, webhooks, WhatsApp e SMS em **todos** os planos. Só dois recursos ainda mudam: o **código de acesso** (a partir do Team) e as **ações em lote** (Starter e Business para cima; o Team não tem, ver parte 7).

## 1. Textos, por página (129 trocas)

### Início e planos

| Página | Trecho atual | Trecho novo | Motivo |
|---|---|---|---|
| `/` | Assinatura manuscrita desenhada na tela | Assinatura desenhada na tela | Nome da tela: Assinatura na tela |
| `/` | Assinatura manuscrita em todos os planos | Assinatura na tela em todos os planos | Nome da tela: Assinatura na tela |
| `/` | - Assinatura manuscrita | - Assinatura na tela | Nome da tela: Assinatura na tela. Nos 5 cartões de plano |
| `/` | os lembretes e códigos de confirmação saem pelo número oficial do ODSign. | os lembretes e códigos de confirmação saem pelo número do ODSign. | As mensagens de hoje saem por um número comum (QR Code) |
| `/` | chegam na conversa com o número oficial do ODSign. | chegam na conversa com o número do ODSign. | As mensagens de hoje saem por um número comum (QR Code) |
| `/` | Assinatura desenhada, token pelo WhatsApp ou por e-mail, documento pessoal e selfie com documento para confirmar quem está assinando. | Assinatura desenhada, código por e-mail, WhatsApp ou SMS, documento pessoal e selfie com documento para confirmar quem está assinando. | Nome da tela: Código, e o SMS existe. No cartão Autenticação de signatários |
| `/planos` | - Assinatura manuscrita | - Assinatura na tela | Nome da tela: Assinatura na tela. Nos 5 cartões de plano |
| `/planos` | Assinatura manuscrita Desenhada na tela com o dedo, o mouse ou uma caneta. | Assinatura na tela Desenhada com o dedo, o mouse ou uma caneta. | Nome da tela: Assinatura na tela. No comparativo |
| `/planos` | - Envio com IA | - Preencher com IA | Vem da API: muda sozinho quando a versão 1.6.0 do app for publicada. Conferir no topo e em Incluído em todos os planos |
| `/planos` | A rubrica vai junto com a assinatura, e as iniciais saem no canto de cada página do documento assinado. | A rubrica vai junto com a assinatura, e as iniciais saem na margem de cada página do documento assinado. | Vem da API: muda sozinho quando a versão 1.6.0 do app for publicada ("na margem lateral") |
| `/planos` | Entenda como o ODSign conta os envelopes por mês, os usuários e as mensagens por WhatsApp e SMS do seu plano, e onde acompanhar o uso. | Entenda como o ODSign conta os envelopes por mês e os usuários, e como funcionam o WhatsApp e o SMS ilimitados. | Cartão da central com o resumo antigo do artigo Limites do plano |
| `/planos` | "Ilimitado" está sujeito a uso justo. | "Ilimitado" segue o uso justo, explicado nos Termos de uso (item 3.2). | Com link para `/termos-de-uso#servico`. |
| `/planos` | Link pessoal e token por e-mail | Link pessoal e código por e-mail | Vem da API: muda sozinho quando a versão 1.6.0 do app for publicada |

### Recursos, segurança e perguntas

| Página | Trecho atual | Trecho novo | Motivo |
|---|---|---|---|
| `/recursos/whatsapp-e-sms` | Escolha, para cada destinatário, se o convite chega por e-mail ou pelo WhatsApp. Os envios usam o número oficial da plataforma e entram na cota mensal do seu plano, sem integração para configurar. | Escolha, para cada destinatário, se o convite chega por e-mail, WhatsApp ou SMS. As mensagens saem pelo número do ODSign, sem cota mensal nos planos pagos (no Starter, 30 de WhatsApp e 30 de SMS) e sem integração para configurar. | Contradiz /planos (WhatsApp e SMS ilimitados). Na introdução, na descrição e nas descrições de compartilhamento. O endereço da página fala em SMS, e o texto não |
| `/recursos/whatsapp-e-sms` | E-mail ou WhatsApp por destinatário | E-mail, WhatsApp ou SMS por destinatário | SMS em todos os planos |
| `/recursos/whatsapp-e-sms` | Número oficial da plataforma, sem configurar nada | Número do ODSign, sem configurar nada | As mensagens de hoje saem por um número comum (QR Code) |
| `/recursos/whatsapp-e-sms` | Cópia do documento concluído | Link para baixar o documento concluído | A mensagem leva o link, não a cópia (só a assinatura pelo WhatsApp devolve o PDF) |
| `/recursos/whatsapp-e-sms` | Cotas mensais de WhatsApp e SMS | WhatsApp e SMS ilimitados | Cartão da central com o título antigo: o artigo mudou de nome em 15/12/2026 |
| `/recursos/whatsapp-e-sms` | Entenda a cota mensal de mensagens de WhatsApp e SMS do seu plano: o que conta, o que não conta, onde acompanhar e o que acontece ao esgotar. | WhatsApp e SMS ilimitados nos planos pagos do ODSign e 30 de cada por mês no Starter: o que é enviado por cada canal e como acompanhar. | O resumo de hoje do artigo |
| `/recursos/whatsapp-e-sms` | Não. Os envios usam o número oficial da plataforma ODSign e contam na cota mensal de mensagens do seu plano. Veja a cota de cada plano na página de planos. | Não. As mensagens saem pelo número do ODSign e vêm em todos os planos: ilimitadas nos pagos e 30 de cada por mês no Starter. | Contradiz /planos. Também nos dados estruturados (FAQPage) |
| `/recursos/whatsapp-e-sms` | O que conta na cota de mensagens? | O WhatsApp e o SMS têm limite? | A pergunta perdeu o sentido |
| `/recursos/whatsapp-e-sms` | Convites, lembretes, avisos de expiração e de conclusão e os códigos do signatário, como o token de assinatura, enviados pelo WhatsApp. Mensagens da sua própria conta, como confirmação do celular e recuperação de senha, não contam. | Nos planos pagos, não há cota mensal; no Starter, são 30 mensagens de WhatsApp e 30 SMS por mês. Convites, lembretes, avisos e códigos dos seus envelopes saem sem custo a mais, dentro do uso justo explicado nos Termos de uso. | Contradiz /planos |
| `/recursos/whatsapp-e-sms` | O que acontece quando a cota acaba? | E se a pessoa não usa WhatsApp? | A pergunta perdeu o sentido |
| `/recursos/whatsapp-e-sms` | O envio e o token pelo WhatsApp ficam indisponíveis até o mês seguinte ou até você mudar para um plano com cota maior. O envio por e-mail e a assinatura manuscrita seguem funcionando normalmente. | Envie por e-mail ou SMS. Você escolhe a forma de envio de cada pessoa e, se precisar, troca depois em Corrigir. | Contradiz /planos |
| `/recursos/whatsapp-e-sms` | Token de assinatura no celular | Código de assinatura no celular | Nome da tela: Código. No título da seção |
| `/recursos/whatsapp-e-sms` | Escolha o token pelo WhatsApp como forma de autenticação: | Escolha o código pelo WhatsApp ou por SMS como forma de autenticação: | Nome da tela: Código, e o SMS existe |
| `/recursos/whatsapp-e-sms` | Token de assinatura no celular | Código de assinatura no celular | Nome da tela: Código. No texto alternativo da imagem (`site-token-celular.webp`, que já mostra a palavra certa) |
| `/recursos/whatsapp-e-sms` | Defina a forma de envio e, se quiser, o token na hora de assinar. | Defina a forma de envio e, se quiser, o código na hora de assinar. | Nome da tela: Código |
| `/recursos/whatsapp-e-sms` | Assinatura desenhada, token pelo WhatsApp ou por e-mail, documento pessoal e selfie com documento para confirmar quem está assinando. | Assinatura desenhada, código por e-mail, WhatsApp ou SMS, documento pessoal e selfie com documento para confirmar quem está assinando. | Nome da tela: Código, e o SMS existe. No cartão Autenticação de signatários |
| `/recursos/autenticacao` | Formas de autenticação do ODSign: assinatura manuscrita, códigos por e-mail e pelo WhatsApp e documento pessoal | Formas de autenticação do ODSign: assinatura na tela, códigos e documento pessoal | Nome da tela: Assinatura na tela. No texto alternativo da imagem |
| `/recursos/autenticacao` | A assinatura manuscrita é desenhada na tela; o token chega pelo WhatsApp ou por e-mail na hora de assinar; | A assinatura é desenhada na tela; o código chega por e-mail, WhatsApp ou SMS na hora de assinar; | Nome da tela: Assinatura na tela, e o SMS existe |
| `/recursos/autenticacao` | Assinatura manuscrita em todos os planos | Assinatura na tela em todos os planos | Nome da tela: Assinatura na tela |
| `/recursos/autenticacao` | O ODSign não lê o documento nem compara rostos: só pede outra foto quando ela sai escura, borrada ou sem a forma de um documento. As fotos ficam guardadas cifradas | O ODSign não compara rostos. A foto volta quando sai escura, borrada ou sem a forma de um documento e, na selfie, também quando não mostra um rosto e um documento. As fotos ficam guardadas cifradas | A selfie também é recusada sem rosto ou sem documento, e nela há leitura de texto (OCR). A resposta das perguntas, só sobre o documento pessoal, está certa |
| `/recursos/autenticacao` | O ODSign oferece assinatura com certificado ICP-Brasil? ⏎ Sim. Quando todas as partes assinam, | O ODSign oferece assinatura com certificado ICP-Brasil? ⏎ Não com o certificado de quem assina. Quando todas as partes assinam, | O "Sim" engana: ninguém assina com o próprio certificado (Termos 9.2) |
| `/recursos/autenticacao` | Sim. O código de acesso se combina com qualquer forma de autenticação: assinatura manuscrita, token pelo WhatsApp ou por e-mail, documento pessoal ou selfie com documento. | Sim. O código de acesso, a partir do plano Team, se combina com a assinatura na tela, os códigos por e-mail, WhatsApp ou SMS, o documento pessoal e a selfie com documento. Só não vale na assinatura feita dentro do WhatsApp. | Nome da tela: Assinatura na tela. O Starter não tem código de acesso (/planos), e a assinatura pelo WhatsApp não aceita |
| `/recursos/autenticacao` | escolha como a assinatura é confirmada: desenho na tela, token de 6 dígitos pelo WhatsApp ou por e-mail, foto do documento pessoal | escolha como a assinatura é confirmada: desenho na tela, código de 6 dígitos por e-mail, WhatsApp ou SMS, foto do documento pessoal | Nome da tela: Código, e o SMS existe. Na introdução, na descrição e nas descrições de compartilhamento |
| `/recursos/autenticacao` | - Token de uso único, válido por 10 minutos | - Código de uso único, válido por 10 minutos | Nome da tela: Código |
| `/recursos/autenticacao` | com a autenticação escolhida pelo remetente (token pelo WhatsApp ou por e-mail, documento pessoal, selfie com documento ou código de acesso). | com a autenticação escolhida pelo remetente (código por e-mail, WhatsApp ou SMS, documento pessoal, selfie com documento ou código de acesso). | Nome da tela: Código, e o SMS existe. Também nos dados estruturados (FAQPage) |
| `/recursos/assinatura-eletronica` | Assinatura manuscrita desenhada na tela | Assinatura desenhada na tela | Nome da tela: Assinatura na tela |
| `/recursos/assinatura-eletronica` | Enquanto ninguém assinou, você corrige o envelope. Você também reenvia convites, | Você corrige o envelope em curso: o contato de quem ainda não assinou, o prazo e a mensagem. Os documentos só mudam enquanto ninguém assinou. Você também reenvia convites, | O app corrige também depois da primeira assinatura (`app/Services/EnvelopeService.php:743`) |
| `/recursos/assinatura-eletronica` | Escolha por onde cada destinatário recebe o convite (e-mail ou WhatsApp) e como ele confirma a assinatura: desenhando na tela, com um token de 6 dígitos pelo WhatsApp ou por e-mail, | Escolha por onde cada destinatário recebe o convite (e-mail, WhatsApp ou SMS) e como ele confirma a assinatura: desenhando na tela, com um código de 6 dígitos por e-mail, WhatsApp ou SMS, | Nome da tela: Código, e o SMS existe |
| `/recursos/assinatura-eletronica` | - Token pelo WhatsApp ou por e-mail | - Código por e-mail, WhatsApp ou SMS | Nome da tela: Código, e o SMS existe |
| `/recursos/assinatura-eletronica` | digitando o token recebido no WhatsApp ou no e-mail, | digitando o código recebido por e-mail, WhatsApp ou SMS, | Nome da tela: Código, e o SMS existe |
| `/recursos/assinatura-eletronica` | Assinatura desenhada, token pelo WhatsApp ou por e-mail, documento pessoal ou selfie com documento. | Assinatura desenhada, código por e-mail, WhatsApp ou SMS, documento pessoal ou selfie com documento. | Nome da tela: Código, e o SMS existe. No passo a passo |
| `/recursos/assinatura-eletronica` | Assinatura desenhada, token pelo WhatsApp ou por e-mail, documento pessoal e selfie com documento para confirmar quem está assinando. | Assinatura desenhada, código por e-mail, WhatsApp ou SMS, documento pessoal e selfie com documento para confirmar quem está assinando. | Nome da tela: Código, e o SMS existe. No cartão Autenticação de signatários |
| `/recursos` | Assinatura desenhada, token pelo WhatsApp ou por e-mail, documento pessoal e selfie com documento para confirmar quem está assinando. | Assinatura desenhada, código por e-mail, WhatsApp ou SMS, documento pessoal e selfie com documento para confirmar quem está assinando. | Nome da tela: Código, e o SMS existe. No cartão Autenticação de signatários |
| `/recursos/gestao-de-documentos` | Assinatura desenhada, token pelo WhatsApp ou por e-mail, documento pessoal e selfie com documento para confirmar quem está assinando. | Assinatura desenhada, código por e-mail, WhatsApp ou SMS, documento pessoal e selfie com documento para confirmar quem está assinando. | Nome da tela: Código, e o SMS existe. No cartão Autenticação de signatários |
| `/recursos/modelos` | Assinatura desenhada, token pelo WhatsApp ou por e-mail, documento pessoal e selfie com documento para confirmar quem está assinando. | Assinatura desenhada, código por e-mail, WhatsApp ou SMS, documento pessoal e selfie com documento para confirmar quem está assinando. | Nome da tela: Código, e o SMS existe. No cartão Autenticação de signatários |
| `/seguranca` | Entrada com e-mail e senha ou conta Google, verificação em duas etapas por app autenticador para quem ativar e limite de tentativas. | Entrada com e-mail e senha, conta Google ou, no app para iPhone, conta Apple. Verificação em duas etapas pelo app autenticador ou por código no WhatsApp, para quem ativar, e limite de tentativas. | Faltam a Apple e o código pelo WhatsApp (12/12/2026) |
| `/seguranca` | assinatura desenhada na tela, token pelo WhatsApp ou por e-mail, documento pessoal ou selfie com documento, com código de acesso para reforçar. | assinatura desenhada na tela, código por e-mail, WhatsApp ou SMS, documento pessoal ou selfie com documento, com código de acesso para reforçar. | Nome da tela: Código, e o SMS existe |
| `/seguranca` | desenho na tela, token pelo WhatsApp ou por e-mail, documento pessoal ou selfie com documento, com as fotos cifradas | desenho na tela, código por e-mail, WhatsApp ou SMS, documento pessoal ou selfie com documento, com as fotos cifradas | Nome da tela: Código, e o SMS existe |
| `/seguranca` | - Códigos de acesso e tokens de assinatura | - Códigos de acesso e de assinatura | Nome da tela: Código |
| `/perguntas-frequentes` | Sim. Um envelope reúne até 10 documentos e vários destinatários, com ou sem ordem de assinatura. | Sim. Um envelope reúne vários documentos (até 10 arquivos de cada vez) e até 50 destinatários, com ou sem ordem de assinatura. | Dez é o limite de cada carregamento, não do envelope, como diz /recursos/assinatura-eletronica |
| `/integracoes` | Cada entrega é assinada para você conferir a origem. Disponível conforme o plano. | Cada entrega é assinada para você conferir a origem. Disponível em todos os planos. | Hoje vem em todos os planos (/planos) |

### Comparações

| Página | Trecho atual | Trecho novo | Motivo |
|---|---|---|---|
| `/comparar/autentique` | Link pessoal, assinatura desenhada na tela, código por e-mail ou pelo WhatsApp e, nos planos pagos, documento pessoal e selfie com documento, sem custo por uso. | Link pessoal, assinatura desenhada na tela, código por e-mail, WhatsApp ou SMS, documento pessoal e selfie com documento, em todos os planos e sem custo por uso. | Hoje vem em todos os planos (/planos) |
| `/comparar/autentique` | API REST em todos os planos; webhooks conforme o plano. | API REST e webhooks em todos os planos. | Hoje vem em todos os planos (/planos) |
| `/comparar/autentique` | documentos pedidos a quem assina e, conforme o plano, envio em massa. | documentos pedidos a quem assina e envio em massa. | Hoje vem em todos os planos (/planos) |
| `/comparar/clicksign` | Link pessoal, assinatura desenhada na tela, código por e-mail ou pelo WhatsApp e, nos planos pagos, documento pessoal e selfie com documento, sem custo por uso. | Link pessoal, assinatura desenhada na tela, código por e-mail, WhatsApp ou SMS, documento pessoal e selfie com documento, em todos os planos e sem custo por uso. | Hoje vem em todos os planos (/planos) |
| `/comparar/clicksign` | a assinatura desenhada, um código e, nos planos pagos, o documento pessoal e a selfie, mais o CPF ou CNPJ e, conforme o plano, o código de acesso. | a assinatura desenhada, um código, o documento pessoal e a selfie, mais o CPF ou CNPJ e, a partir do plano Team, o código de acesso. | Hoje vem em todos os planos (/planos), menos o código de acesso |
| `/comparar/clicksign` | Conforme o plano: modelos com papéis e envio em massa por planilha (até 500 linhas por envio). Documentos pedidos a quem assina em todos os planos. | Em todos os planos: modelos com papéis, envio em massa por planilha (até 500 linhas por envio) e documentos pedidos a quem assina. | Hoje vem em todos os planos (/planos) |
| `/comparar/clicksign` | Em compensação, modelos, envio em massa, documento pessoal e selfie com documento dependem do plano. | Em compensação, não faz comparação facial nem prova de vida e não aceita o certificado ICP-Brasil de quem assina. | A limitação deixou de existir; a frase nova é a do blog |
| `/comparar/d4sign` | Link pessoal, assinatura desenhada na tela, código por e-mail ou pelo WhatsApp e, nos planos pagos, documento pessoal e selfie com documento, sem custo por uso. | Link pessoal, assinatura desenhada na tela, código por e-mail, WhatsApp ou SMS, documento pessoal e selfie com documento, em todos os planos e sem custo por uso. | Hoje vem em todos os planos (/planos) |
| `/comparar/d4sign` | Envio em massa por planilha CSV, conforme o plano, e documentos pedidos a quem assina em todos os planos. | Envio em massa por planilha CSV e documentos pedidos a quem assina, em todos os planos. | Hoje vem em todos os planos (/planos) |
| `/comparar/d4sign` | Busca, pastas e, conforme o plano, relatórios e ações em lote. Não controla vencimentos nem tem IA sobre os documentos. | Busca, pastas, relatórios e, conforme o plano, ações em lote. Não controla vencimentos. A IA só preenche quem assina a partir do documento, se você quiser. | Hoje vem em todos os planos (/planos). O Preencher com IA existe desde 11/12/2026 |
| `/comparar/d4sign` | inclui o WhatsApp em todos os planos (no gratuito, com cota mensal), enquanto | (não trocar: o texto atual volta a estar certo com o limite do Starter) | Contradiz /planos e a linha WhatsApp da mesma página |
| `/comparar/docusign` | Documento pessoal e selfie com documento nos planos pagos, sem custo por uso. | Documento pessoal e selfie com documento em todos os planos, sem custo por uso. | Hoje vem em todos os planos (/planos) |
| `/comparar/docusign` | Envio em massa por planilha, conforme o plano. | Envio em massa por planilha, em todos os planos. | Hoje vem em todos os planos (/planos) |
| `/comparar/docusign` | Não tem IA sobre o conteúdo dos documentos. | A IA preenche quem assina a partir do documento, se você quiser. Não resume nem responde perguntas sobre ele. | O Preencher com IA existe desde 11/12/2026 |
| `/comparar/zapsign` | Link pessoal, assinatura desenhada na tela, código por e-mail ou pelo WhatsApp e, nos planos pagos, documento pessoal e selfie com documento, sem custo por uso. | Link pessoal, assinatura desenhada na tela, código por e-mail, WhatsApp ou SMS, documento pessoal e selfie com documento, em todos os planos e sem custo por uso. | Hoje vem em todos os planos (/planos) |
| `/comparar/zapsign` | Conforme o plano: modelos com papéis e envio em massa por planilha CSV, até 500 linhas por envio. | Em todos os planos: modelos com papéis e envio em massa por planilha CSV, até 500 linhas por envio. | Hoje vem em todos os planos (/planos) |
| `/comparar/zapsign` | API REST em todos os planos, webhooks conforme o plano e aplicativos conectados por OAuth 2.0. | API REST e webhooks em todos os planos e aplicativos conectados por OAuth 2.0. | Hoje vem em todos os planos (/planos) |

### Blog

| Página | Trecho atual | Trecho novo | Motivo |
|---|---|---|---|
| `/blog/como-escolher-plataforma-de-assinatura-eletronica` | não aceita o certificado ICP-Brasil de quem assina, não tem IA sobre os documentos nem controle de vencimentos, e a assinatura é só em português. Modelos, envio em massa, documento pessoal e selfie com documento dependem do plano. | não aceita o certificado ICP-Brasil de quem assina, não tem controle de vencimentos, usa a IA só para preencher quem assina, e a assinatura é só em português. Modelos, envio em massa, documento pessoal e selfie com documento vêm em todos os planos. | Hoje vem em todos os planos (/planos). O Preencher com IA existe desde 11/12/2026 |
| `/blog/como-escolher-plataforma-de-assinatura-eletronica` | \| Recursos de IA \| D4Sign, Docusign | \| Recursos de IA \| D4Sign e Docusign (resumo e perguntas) e ODSign (preencher quem assina) | O mesmo |
| `/blog/assinatura-digital-ou-eletronica-diferencas` | como um código por e-mail ou pelo WhatsApp, ou a foto do documento pessoal, conforme o plano. | como um código por e-mail ou pelo WhatsApp, ou a foto do documento pessoal. | Hoje vem em todos os planos (/planos) |
| `/blog/carta-de-responsabilidade-da-administracao` | crie um modelo com o papel "Cliente" (modelos conforme o plano). | crie um modelo com o papel "Cliente". | Hoje vem em todos os planos (/planos) |
| `/blog/carta-de-responsabilidade-da-administracao` | Com o envio em massa por planilha (conforme o plano), você preenche | Com o envio em massa por planilha, você preenche | Hoje vem em todos os planos (/planos) |
| `/blog/certificado-digital-a1-ou-a3` | o documento pessoal, a selfie com documento ou o código de acesso, conforme o plano. | o documento pessoal, a selfie com documento ou, a partir do plano Team, o código de acesso. | Hoje vem em todos os planos (/planos), menos o código de acesso |
| `/blog/contrato-de-aluguel-com-assinatura-eletronica` | Escolha a autenticação de cada pessoa (as opções variam conforme o plano): | Escolha a autenticação de cada pessoa: | Hoje vem em todos os planos (/planos) |
| `/blog/contrato-digital-precisa-de-testemunhas` | como o Código por e-mail ou, conforme o plano, o Código pelo WhatsApp. | como o Código por e-mail ou o Código pelo WhatsApp. | Hoje vem em todos os planos (/planos) |
| `/blog/odsign-lanca-aplicativo-para-iphone` | Autenticação por link pessoal, assinatura manuscrita, código por e-mail ou WhatsApp, foto de documento pessoal ou selfie com documento, conforme o plano. | Autenticação por link pessoal, assinatura na tela, código por e-mail ou WhatsApp, foto de documento pessoal ou selfie com documento. | Nome da tela: Assinatura na tela. Hoje vem em todos os planos (/planos) |
| `/blog/odsign-lanca-aplicativo-para-iphone` | O que você pode enviar, como as formas de autenticação e a cota de mensagens pelo WhatsApp, segue o plano da sua conta, igual ao site. | O que você pode enviar, como o número de envelopes por mês, segue o plano da sua conta, igual ao site. | Não há cota de WhatsApp |

### Guias

| Página | Trecho atual | Trecho novo | Motivo |
|---|---|---|---|
| `/guias/assinatura-eletronica-ou-gov-br` | um código por e-mail ou pelo WhatsApp e, conforme o plano, a foto do documento pessoal ou a selfie com documento, | um código por e-mail ou pelo WhatsApp, a foto do documento pessoal ou a selfie com documento, | Hoje vem em todos os planos (/planos) |
| `/guias/assinatura-eletronica-ou-gov-br` | armazenamento ilimitado e, conforme o plano, modelos e envio em massa por planilha. | armazenamento ilimitado, modelos e envio em massa por planilha. | Hoje vem em todos os planos (/planos) |
| `/guias/assinatura-eletronica-ou-gov-br` | basta criar a conta no ODSign com e-mail e celular; | basta criar a conta no ODSign com o seu e-mail; | O cadastro não pede celular desde 07/12/2026 |
| `/guias/como-assinar-pdf-online` | Outra opção é clicar em Escolher arquivo, na tela inicial, ou arrastar o arquivo até lá. | Outra opção é clicar em Enviar documentos, na tela inicial, ou arrastar o arquivo até lá. | O botão Escolher arquivo saiu em 12/12/2026; a área inteira abre a escolha |
| `/guias/como-assinar-pdf-online` | Arraste o PDF para a área tracejada ou clique em Carregar. | Arraste o PDF para a área de envio ou clique nela para escolher o arquivo. | O botão Carregar saiu em 12/12/2026 |
| `/guias/como-assinar-pdf-online` | Você entra como destinatário, com a assinatura manuscrita como forma de autenticação. | Você entra como destinatário, com o link pessoal como forma de autenticação. Para desenhar a assinatura, marque Assinatura na tela. | Quem assina sozinho começa com Link pessoal (`resources/js/Pages/Envelopes/Prepare.vue:177`) |
| `/guias/como-assinar-pdf-online` | PDF com senha: PDFs protegidos por senha de abertura podem não ser aceitos. Gere uma cópia sem senha. | PDF com senha: o ODSign não abre PDF protegido por senha de abertura. Gere uma cópia sem senha. | O PDF com senha é sempre recusado (item 7.7 da revisão) |
| `/guias/como-assinar-pdf-pelo-celular` | Pelo WhatsApp, o convite chega no celular pelo número oficial do ODSign. | Pelo WhatsApp, o convite chega no celular pelo número do ODSign. | As mensagens de hoje saem por um número comum (QR Code) |
| `/guias/como-enviar-contrato-pelo-whatsapp` | O convite sai do número oficial do ODSign, com o seu nome, o assunto do documento e um botão para abrir o link pessoal. | O convite sai do número do ODSign, com o seu nome, o assunto do documento e o link pessoal. | As mensagens de hoje saem por um número comum (QR Code), e a mensagem comum não tem botão, só o link |
| `/guias/como-enviar-contrato-pelo-whatsapp` | A opção WhatsApp não aparece: o envio pelo WhatsApp depende da cota de mensagens do plano e de estar ativo na plataforma. | A opção WhatsApp não aparece: o envio pelo WhatsApp pode estar parado na plataforma naquele momento. | Não há cota |
| `/guias/como-enviar-contrato-pelo-whatsapp` | Não. As mensagens saem do número oficial do ODSign. | Não. As mensagens saem do número do ODSign. | As mensagens de hoje saem por um número comum (QR Code) |
| `/guias/como-enviar-contrato-pelo-whatsapp` | Sim, com o envio em massa por planilha, conforme o plano: | Sim, com o envio em massa por planilha, em todos os planos: | Hoje vem em todos os planos (/planos) |
| `/guias/como-verificar-assinatura-eletronica` | - um print ou uma foto da tela. | - um print ou uma foto da tela. | Não trocar: o documento excluído passa a ser reconhecido |

### Soluções

| Página | Trecho atual | Trecho novo | Motivo |
|---|---|---|---|
| `/solucoes/autonomos-e-mei` | Cadastre-se, confirme o celular com o código por SMS e comece no plano gratuito de entrada, sem cartão de crédito. | Cadastre-se, confirme o e-mail com o código de 6 dígitos e comece no plano gratuito, sem cartão de crédito. | O cadastro não pede celular desde 07/12/2026 |
| `/solucoes/autonomos-e-mei` | O cadastro pede e-mail, nome, celular e uma senha; o nome da empresa é opcional. | O cadastro pede e-mail, nome e uma senha; o nome da empresa é opcional. | O mesmo |
| `/solucoes/autonomos-e-mei` | a assinatura manuscrita desenhada na tela ou o link pessoal bastam. | a assinatura desenhada na tela ou o link pessoal bastam. | Nome da tela: Assinatura na tela |
| `/solucoes/autonomos-e-mei` | Os planos mudam pelo número de envelopes por mês e por recursos como modelos, envio em massa e relatórios. | Os planos mudam pelo número de envelopes por mês. Modelos, envio em massa e relatórios vêm em todos. | Hoje vem em todos os planos (/planos) |
| `/solucoes/contabilidade` | O convite chega pelo número oficial do ODSign, sem cota mensal de mensagens, | O convite chega pelo número do ODSign, sem cota mensal de mensagens nos planos pagos, | As mensagens de hoje saem por um número comum (QR Code) |
| `/solucoes/contabilidade` | com as funções "Cliente" e "Escritório" (modelos conforme o plano). | com as funções "Cliente" e "Escritório". | Hoje vem em todos os planos (/planos) |
| `/solucoes/contabilidade` | deixe marcado Pedir CPF ou CNPJ antes de assinar: | deixe marcado Pedir CPF/CNPJ: | Nome da opção em Preparar |
| `/solucoes/contabilidade` | prefira a selfie com documento ou o documento pessoal (conforme o plano). | prefira a selfie com documento ou o documento pessoal. | Hoje vem em todos os planos (/planos) |
| `/solucoes/contabilidade` | use o envio em massa (conforme o plano). | use o envio em massa. | Hoje vem em todos os planos (/planos) |
| `/solucoes/contabilidade` | Os planos mudam pelos envelopes por mês e por recursos como modelos, envio em massa e relatórios. | Os planos mudam pelos envelopes por mês. Modelos, envio em massa e relatórios vêm em todos. | Hoje vem em todos os planos (/planos) |
| `/solucoes/escritorios-de-advocacia` | documento pessoal ou selfie com documento (conforme o plano), trilha com IP, | documento pessoal ou selfie com documento, trilha com IP, | Hoje vem em todos os planos (/planos) |
| `/solucoes/escritorios-de-advocacia` | com as funções "Cliente" e "Advogado" (modelos conforme o plano). | com as funções "Cliente" e "Advogado". | Hoje vem em todos os planos (/planos) |
| `/solucoes/escritorios-de-advocacia` | com Pedir CPF ou CNPJ antes de assinar. | com Pedir CPF/CNPJ marcado. | Nome da opção em Preparar |
| `/solucoes/escritorios-de-advocacia` | prefira a selfie com documento ou o documento pessoal (conforme o plano): | prefira a selfie com documento ou o documento pessoal: | Hoje vem em todos os planos (/planos) |
| `/solucoes/escritorios-de-advocacia` | O ODSign não lê o documento nem compara o rosto com a foto dele. Para reforçar, some o código de acesso (conforme o plano). | O ODSign não compara o rosto com a foto do documento: confira as fotos. Para reforçar, some o código de acesso (a partir do plano Team). | Na selfie há leitura de texto; o que importa para o escritório é que ninguém confere a identidade por ele |
| `/solucoes/imobiliarias` | pelo número oficial do ODSign, sem cota mensal, | pelo número do ODSign, sem cota mensal nos planos pagos, | As mensagens de hoje saem por um número comum (QR Code) |
| `/solucoes/imobiliarias` | use a selfie com documento ou o documento pessoal (conforme o plano): | use a selfie com documento ou o documento pessoal: | Hoje vem em todos os planos (/planos) |
| `/solucoes/imobiliarias` | Deixe Pedir CPF ou CNPJ antes de assinar marcado para todos. O ODSign guarda as fotos, mas não lê o documento nem compara o rosto com ele: | Deixe Pedir CPF/CNPJ marcado para todos. O ODSign guarda as fotos, mas não compara o rosto com o documento: | O mesmo das duas linhas de cima |
| `/solucoes/recursos-humanos` | a ordem e a forma de autenticação definidas uma vez (conforme o plano). | a ordem e a forma de autenticação definidas uma vez. | Hoje vem em todos os planos (/planos) |
| `/solucoes/recursos-humanos` | No envio em massa (conforme o plano), cada linha | No envio em massa, cada linha | Hoje vem em todos os planos (/planos) |
| `/solucoes/recursos-humanos` | a ordem e a forma de autenticação (modelos conforme o plano). | a ordem e a forma de autenticação. | Hoje vem em todos os planos (/planos) |
| `/solucoes/recursos-humanos` | Pastas e, conforme o plano, relatórios ajudam a organizar. | Pastas e relatórios ajudam a organizar. | Hoje vem em todos os planos (/planos) |
| `/solucoes/recursos-humanos` | o código por e-mail confirma a assinatura sem custo de mensagens. | o código por e-mail confirma a assinatura. | Dá a entender que o WhatsApp tem custo |
| `/solucoes/recursos-humanos` | a selfie com documento ou o documento pessoal (conforme o plano) guardam as fotos | a selfie com documento ou o documento pessoal guardam as fotos | Hoje vem em todos os planos (/planos) |
| `/solucoes/recursos-humanos` | Deixe Pedir CPF ou CNPJ antes de assinar marcado. | Deixe Pedir CPF/CNPJ marcado. | Nome da opção em Preparar |
| `/solucoes/vendas-e-servicos` | Crie e envie envelopes pela API REST, em todos os planos, e receba os eventos por webhooks, conforme o plano. | Crie e envie envelopes pela API REST e receba os eventos por webhooks, em todos os planos. | Hoje vem em todos os planos (/planos) |
| `/solucoes/vendas-e-servicos` | use um modelo (conforme o plano). | use um modelo. | Hoje vem em todos os planos (/planos) |
| `/solucoes/vendas-e-servicos` | Os webhooks (conforme o plano) avisam | Os webhooks avisam | Hoje vem em todos os planos (/planos) |
| `/solucoes/vendas-e-servicos` | A referência da API, com um console para testar as chamadas no navegador, fica na central de ajuda. | A referência da API, com um console para testar as chamadas no navegador, fica em odsign.com.br/ajuda/api. | A referência é do site, não da central |
| `/solucoes/vendas-e-servicos` | Sim, a API REST vem em todos os planos. Os webhooks de saída dependem do plano. | Sim, a API REST e os webhooks de saída vêm em todos os planos. | Hoje vem em todos os planos (/planos) |

### Modelos e referência da API

| Página | Trecho atual | Trecho novo | Motivo |
|---|---|---|---|
| `/modelos/distrato` | Ele faz-se pela mesma forma exigida para o contrato (Código Civil, art. 472): se o contrato foi feito por escrito, o distrato também deve ser escrito. | Ele segue a mesma forma que a lei exige para o contrato (Código Civil, art. 472). Se a lei exige escritura pública, por exemplo, o distrato também precisa dela. Se o contrato foi feito por escrito, faça o distrato por escrito. | [ADVOGADO] O artigo fala da forma exigida para o contrato, não da forma usada. E "faz-se" soa estranho |
| `/ajuda/api` | para o endereço cadastrado por um administrador em Configurações › API, na aba Webhooks (conforme o plano), | para o endereço cadastrado por um administrador em Configurações › API e automações, na aba Webhooks, | Nome do menu, e os webhooks vêm em todos os planos (/planos). O texto é do site, não do contrato |
| `/ajuda/api` | se ele for exposto, peça a revogação ao suporte. | se ele for exposto, revogue-o em Configurações › API e automações. | O administrador revoga sozinho (`routes/web.php:296`) |
| `/ajuda/api` | Usamos só cookies necessários para manter o site seguro e funcionando, como o que guarda a sua conversa com o atendimento entre o site e a central de ajuda. Nenhum é de publicidade. | Usamos só cookies necessários para o site funcionar. Nenhum é de publicidade. | Sobra do chat antigo (Chatwoot): esse cookie não existe |
| `/ajuda/api` | Fazem o site e a central de ajuda funcionarem e não podem ser desligados aqui. | Fazem o site funcionar e não podem ser desligados aqui. | A central sai do ar |

Os textos dos campos e dos endpoints dessa página vêm do contrato da API, e não do site. Eles mudam sozinhos quando a versão 1.6.0 do app for publicada: "código de 6 dígitos" no lugar de "token de 6 dígitos", Configurações › API e automações, "situação" no lugar de "estado" e "se a conta tiver o recurso" no lugar de "conforme o plano". O token da API continua com esse nome.

## 2. Em todas as páginas

| Onde | Atual | Novo | Motivo |
|---|---|---|---|
| Fim do HTML das 60 páginas | `<script async src="https://atende.orvya.net/widget.js">` e a configuração `LibredeskSettings` | Tirar | O chat do Libredesk sai por decisão do dono. Enquanto estiver no ar, a Política (3.4) diz o contrário do que o site faz |
| Aviso de cookies de 59 páginas | Usamos apenas cookies necessários para o site e o atendimento funcionarem. | Usamos apenas cookies necessários para o site funcionar. | O mesmo |
| Preferências de cookies | Fazem o site e a central de ajuda funcionarem e não podem ser desligados aqui. | Fazem o site funcionar e não podem ser desligados aqui. | |
| Menu, rodapé e bloco "Aprenda a usar na central de ajuda" | Endereços de `ajuda.odsign.com.br` | Parte 8 | |
| `/ajuda/api`, link Verificar documento | `https://app.odsign.com.br/verificar` | `https://verificar.odsign.com.br` | O endereço antigo só redireciona |

O `llms.txt` lista 3 dos 8 guias e 5 dos 9 artigos do blog, e aponta para a central. Colocar todos e trocar o endereço da ajuda.

## 3. Títulos, descrições e dados estruturados

Conferido nas 60 páginas: um `h1` em cada uma, nenhum título repetido, `canonical` e `og:url` certos, imagem de compartilhamento que abre. O que falta:

| Página | Problema | Sugestão |
|---|---|---|
| `/` | Título com 67 letras | Assinatura eletrônica online com validade jurídica \| ODSign |
| `/blog/como-assinar-documento-pelo-gov-br` | Título com 78 letras | Como assinar documento pelo gov.br: passo a passo \| ODSign |
| `/blog/contrato-de-aluguel-com-assinatura-eletronica` | Título com 75 letras | Contrato de aluguel com assinatura eletrônica: validade \| ODSign |
| `/modelos/contrato-de-locacao-residencial` | Título com 69 letras | Contrato de locação residencial: modelo grátis \| ODSign |
| `/recursos/autenticacao` | Título com 62 letras | Autenticação de quem assina: código, foto e selfie \| ODSign |
| `/blog/odsign-lanca-aplicativo-para-iphone`, `/comparar`, `/guias/como-verificar-assinatura-eletronica`, `/recursos/assinatura-eletronica`, `/recursos/autenticacao`, `/recursos/modelos`, `/seguranca`, `/solucoes/vendas-e-servicos` | A descrição (`meta description`) termina cortada em "…" | Escrever uma descrição própria de até 155 letras, em vez de cortar a introdução |
| Todas (JSON-LD `Organization`) | Traz o telefone +55 45 3189-0029, que não aparece em nenhuma página | Confirmar com o dono se é para divulgar; se não, tirar |
| `/` (JSON-LD `SoftwareApplication`) | `operatingSystem` só com "Web" | "Web, iOS, Android" |
| `/recursos/whatsapp-e-sms` (JSON-LD `FAQPage`) | As três perguntas sobre cota | As mesmas trocas da parte 1 |
| `/ajuda/api` | A imagem de compartilhamento diz "Central de ajuda" (`og/central-de-ajuda.png`) | Imagem da referência da API |

## 4. Imagens

As 52 imagens das páginas abrem. Estas mostram uma tela antiga ou um dado que não pega bem:

| Imagem | Onde | O que aparece | O que fazer |
|---|---|---|---|
| `site-assinatura-celular.webp` | `/`, `/recursos/whatsapp-e-sms`, `/solucoes/autonomos-e-mei`, `/solucoes/imobiliarias` | Botões pretos, o Alterar ilegível e o texto "gerado apenas para captura de telas do site". No app de hoje os botões são azuis (conferido aqui em 390 px) | Refazer. Está no topo do Início |
| `site-assinatura.webp` | `/recursos/assinatura-eletronica` | O mesmo texto de captura no documento | Refazer |
| `preparar-envelope-2e05e82cbe.webp` | `/`, `/recursos/assinatura-eletronica`, `/recursos/autenticacao`, `/recursos/modelos` | O aviso "Resta 1 envelope neste mês", um cadeado e o cursor | Refazer com uma conta sem limite perto do fim |
| `site-autenticacao.webp` | `/` | O nome antigo, Assinatura manuscrita | Refazer |
| `site-modelos.webp` | `/recursos/modelos`, `/solucoes/recursos-humanos` | Uma função com nome de pessoa | Refazer com funções como Cliente e Contratado |
| `site-relatorios.webp` | `/recursos/gestao-de-documentos` | 0% de conclusão | Refazer com números de uso normal |
| `app-ios-01-inicio.webp`, `app-ios-03-envelope.webp`, `app-ios-05-enviar.webp` | `/blog/odsign-lanca-aplicativo-para-iphone` | O layout antigo do app e "3 de 10 envelopes" (o gratuito tem 5) | Refazer depois de publicar a versão nova dos apps |
| `og.png` | 27 páginas, ao compartilhar | "certificado de conclusão" | Trocar por comprovante de conclusão ou trilha de assinaturas |

## 5. Links

- **Internos:** todos abrem. `/ajuda` redireciona para a central (301), e `/cadastro`, para o app (302). Os 9 arquivos de modelo baixam. Nenhuma âncora quebrada.
- **Da central:** os 51 endereços abrem, 49 deles por um redirecionamento do formato antigo (`/hc/odsign/...`). Lista na parte 8.
- **Externos:** 42 endereços. Só estes precisam de atenção:

| Página | Endereço | Situação | O que fazer |
|---|---|---|---|
| `/comparar/clicksign` | `https://ajuda.clicksign.com/article/615-como-utilizar-as-autenticacoes-adicionais` | Redireciona para ele mesmo e não abre | Trocar a fonte |
| `/comparar/clicksign` | `https://www.clicksign.com/planos` | Mudou para `https://www.clicksign.com/preco` | Trocar |
| `/comparar/autentique` | `https://docs.autentique.com.br/api/pricing-for-api-use` | Mudou para `https://docs.autentique.com.br/api/api-pricing` | Trocar |
| `/comparar/docusign` | `https://www.docusign.com/blog/whatsapp-joins-docusign-multi-channel-delivery` | Mudou para `https://www.docusign.com/blog/developers/whatsapp-joins-docusign-multi-channel-delivery` | Trocar |
| `/blog/certificado-digital-a1-ou-a3` | `https://repositorio.iti.gov.br/resolucoes/Resolucao211_pauta_modernizante.htm` | A conexão cai daqui | Abrir num navegador para confirmar |

**Comparações com concorrentes:** as 5 páginas e o artigo do blog dizem "Dados públicos conferidos em 15/11/2026". Não reli as páginas dos concorrentes. Dois endereços de preço mudaram de lugar, então os preços e os recursos deles precisam ser conferidos de novo antes de mudar a data.

## 6. Celular (390 px)

As 60 páginas foram abertas no Chrome em 390 px: nenhuma tem rolagem lateral, nada sai da tela e não há erro de JavaScript. Único ponto: em `/ajuda/api`, 64 textos têm menos de 12 px.

## 7. Preços, limites e recursos

| Plano | Tabela | Com 16% | Envelopes | Site | Banco da produção (briefing) |
|---|---|---|---|---|---|
| Starter | R$ 0,00 | grátis por 365 dias | 5 | Confere | Confere |
| Team | R$ 23,80 | R$ 19,99 | 20 | Confere | Confere |
| Business | R$ 59,51 | R$ 49,99 | 60 | Confere | Confere |
| Corporate | R$ 141,67 | R$ 119,00 | 120 | Confere | Confere |
| Enterprise | R$ 226,19 | R$ 190,00 | 300 | Confere | Confere |

**Para o dono, em Superadmin › Planos:** as **ações em lote** estão ligadas no Starter e desligadas no Team. Quem sai do gratuito e paga o Team perde o recurso. O site só repete o cadastro. Basta ligar no Team.

## 8. Endereços da central usados no site (51) e o destino sugerido 

**Recomendação:** copiar os artigos para o site, em `odsign.com.br/ajuda/<nome>`, com o mesmo nome de hoje, e uma página `odsign.com.br/ajuda` com as 11 coleções. Depois, redirecionar (301):
- `ajuda.odsign.com.br/pt-BR/articles/<nome>` e `ajuda.odsign.com.br/hc/odsign/articles/<nome>` para `odsign.com.br/ajuda/<nome>`;
- `ajuda.odsign.com.br/pt-BR/collections/<nome>` e as `categories` antigas para `odsign.com.br/ajuda#<nome>`;
- o resto para `odsign.com.br/ajuda`.

Assim continuam valendo os links do Google, dos apps já publicados (o endereço da ajuda vem do servidor), dos e-mails antigos e dos sites de terceiros. O endereço `/ajuda/api` já existe no site, e nenhum artigo se chama `api`.

Se algum artigo **não** for copiado, a última coluna traz a página do site que já fala do assunto.

**No app**, depois da troca: `DOCS_DOMAIN=` **vazio** no `.env` da produção. A partir da versão 1.6.0, apagar a linha dá no mesmo: o padrão de `config/site.php` já é vazio, e a central não volta sozinha (commit `c4035564`). Vazio, os links da central somem do app, e a ajuda passa a ser o Fale conosco. A **referência da API** continua em Configurações › API e automações, porque é do site; somem só os quatro guias da central. Se a ajuda ficar em `odsign.com.br/ajuda`, o `App\Services\Help\HelpCenter` precisa montar os endereços novos.

| Endereço usado no site | Páginas | Hoje | Destino sugerido | Se o artigo não for copiado |
|---|---|---|---|---|
| `ajuda.odsign.com.br` | 60 | 302, depois abre | `/ajuda` | `/perguntas-frequentes` |
| `ajuda.odsign.com.br/hc/odsign/articles/acoes-em-lote` | `/recursos/gestao-de-documentos` | 301, depois abre | `/ajuda/acoes-em-lote` | `/recursos/gestao-de-documentos` |
| `ajuda.odsign.com.br/hc/odsign/articles/adicionar-destinatarios` | `/recursos/assinatura-eletronica` | 301, depois abre | `/ajuda/adicionar-destinatarios` | `/recursos/assinatura-eletronica` |
| `ajuda.odsign.com.br/hc/odsign/articles/assinar-agora` | `/guias/como-assinar-pdf-online`, `/solucoes/autonomos-e-mei` | 301, depois abre | `/ajuda/assinar-agora` | `/guias/como-assinar-pdf-online` |
| `ajuda.odsign.com.br/hc/odsign/articles/assinar-com-documento-pessoal` | `/recursos/autenticacao` | 301, depois abre | `/ajuda/assinar-com-documento-pessoal` | `/recursos/autenticacao` |
| `ajuda.odsign.com.br/hc/odsign/articles/assinar-pelo-celular` | `/guias/como-assinar-pdf-pelo-celular`, `/solucoes/autonomos-e-mei` | 301, depois abre | `/ajuda/assinar-pelo-celular` | `/guias/como-assinar-pdf-pelo-celular` |
| `ajuda.odsign.com.br/hc/odsign/articles/avisos-por-whatsapp` | `/guias/como-enviar-contrato-pelo-whatsapp`, `/recursos/whatsapp-e-sms` | 301, depois abre | `/ajuda/avisos-por-whatsapp` | `/guias/como-enviar-contrato-pelo-whatsapp` |
| `ajuda.odsign.com.br/hc/odsign/articles/certificado-de-conclusao` | `/guias/assinatura-eletronica-tem-validade-juridica`, `/recursos/autenticacao`, `/seguranca` | 301, depois abre | `/ajuda/certificado-de-conclusao` | `/seguranca` |
| `ajuda.odsign.com.br/hc/odsign/articles/codigo-por-whatsapp-ou-sms` | `/recursos/autenticacao` | 301, depois abre | `/ajuda/codigo-por-whatsapp-ou-sms` | `/recursos/autenticacao` |
| `ajuda.odsign.com.br/hc/odsign/articles/como-assinar` | `/recursos/assinatura-eletronica` | 301, depois abre | `/ajuda/como-assinar` | `/guias/como-assinar-pdf-online` |
| `ajuda.odsign.com.br/hc/odsign/articles/contatos` | `/solucoes/contabilidade` | 301, depois abre | `/ajuda/contatos` | `/recursos/gestao-de-documentos` |
| `ajuda.odsign.com.br/hc/odsign/articles/contratar-plano` | `/planos` | 301, depois abre | `/ajuda/contratar-plano` | `/planos` |
| `ajuda.odsign.com.br/hc/odsign/articles/cotas-de-mensagens` | `/recursos/whatsapp-e-sms` | 301, depois abre | `/ajuda/cotas-de-mensagens` | `/planos` |
| `ajuda.odsign.com.br/hc/odsign/articles/criar-envelope` | `/recursos/assinatura-eletronica` | 301, depois abre | `/ajuda/criar-envelope` | `/recursos/assinatura-eletronica` |
| `ajuda.odsign.com.br/hc/odsign/articles/criar-modelo` | `/recursos/modelos` | 301, depois abre | `/ajuda/criar-modelo` | `/recursos/modelos` |
| `ajuda.odsign.com.br/hc/odsign/articles/documentos-pedidos` | `/solucoes/imobiliarias`, `/solucoes/recursos-humanos` | 301, depois abre | `/ajuda/documentos-pedidos` | `/planos#incluido` |
| `ajuda.odsign.com.br/hc/odsign/articles/endpoints-da-api` | `/integracoes` | 301, depois abre | `/ajuda/endpoints-da-api` | `/ajuda/api#recursos` |
| `ajuda.odsign.com.br/hc/odsign/articles/enviar-e-acompanhar` | `/solucoes/vendas-e-servicos` | 301, depois abre | `/ajuda/enviar-e-acompanhar` | `/recursos/assinatura-eletronica` |
| `ajuda.odsign.com.br/hc/odsign/articles/envio-em-massa` | `/blog/carta-de-responsabilidade-da-administracao`, `/guias/como-enviar-contrato-pelo-whatsapp`, `/solucoes/contabilidade`, `/solucoes/recursos-humanos` | 301, depois abre | `/ajuda/envio-em-massa` | `/recursos/modelos` |
| `ajuda.odsign.com.br/hc/odsign/articles/forma-de-autenticacao` | `/recursos/assinatura-eletronica`, `/recursos/autenticacao`, `/solucoes/escritorios-de-advocacia` | 301, depois abre | `/ajuda/forma-de-autenticacao` | `/recursos/autenticacao` |
| `ajuda.odsign.com.br/hc/odsign/articles/forma-de-envio` | `/recursos/whatsapp-e-sms`, `/solucoes/imobiliarias` | 301, depois abre | `/ajuda/forma-de-envio` | `/recursos/whatsapp-e-sms` |
| `ajuda.odsign.com.br/hc/odsign/articles/indique-e-ganhe` | 59 | 301, depois abre | `/ajuda/indique-e-ganhe` | tirar o link |
| `ajuda.odsign.com.br/hc/odsign/articles/informar-cpf-ou-cnpj` | `/solucoes/contabilidade` | 301, depois abre | `/ajuda/informar-cpf-ou-cnpj` | `/recursos/autenticacao` |
| `ajuda.odsign.com.br/hc/odsign/articles/limites-e-cotas` | `/planos` | 301, depois abre | `/ajuda/limites-e-cotas` | `/planos` |
| `ajuda.odsign.com.br/hc/odsign/articles/lista-de-envelopes` | `/recursos/gestao-de-documentos` | 301, depois abre | `/ajuda/lista-de-envelopes` | `/recursos/gestao-de-documentos` |
| `ajuda.odsign.com.br/hc/odsign/articles/mensagem-prazo-lembretes` | `/solucoes/recursos-humanos` | 301, depois abre | `/ajuda/mensagem-prazo-lembretes` | `/recursos/whatsapp-e-sms` |
| `ajuda.odsign.com.br/hc/odsign/articles/nao-recebi-o-convite` | `/guias/como-enviar-contrato-pelo-whatsapp` | 301, depois abre | `/ajuda/nao-recebi-o-convite` | `/contato?assunto=suporte` |
| `ajuda.odsign.com.br/hc/odsign/articles/o-que-sao-modelos` | `/recursos/modelos` | 301, depois abre | `/ajuda/o-que-sao-modelos` | `/recursos/modelos` |
| `ajuda.odsign.com.br/hc/odsign/articles/ordem-de-assinatura` | `/blog/contrato-digital-precisa-de-testemunhas`, `/guias/varias-assinaturas-no-mesmo-documento`, `/solucoes/imobiliarias`, `/solucoes/vendas-e-servicos` | 301, depois abre | `/ajuda/ordem-de-assinatura` | `/guias/varias-assinaturas-no-mesmo-documento` |
| `ajuda.odsign.com.br/hc/odsign/articles/papeis-do-modelo` | `/recursos/modelos` | 301, depois abre | `/ajuda/papeis-do-modelo` | `/recursos/modelos` |
| `ajuda.odsign.com.br/hc/odsign/articles/papel-na-assinatura` | `/blog/contrato-digital-precisa-de-testemunhas`, `/solucoes/contabilidade`, `/solucoes/escritorios-de-advocacia`, `/solucoes/imobiliarias` | 301, depois abre | `/ajuda/papel-na-assinatura` | `/guias/varias-assinaturas-no-mesmo-documento` |
| `ajuda.odsign.com.br/hc/odsign/articles/pastas` | `/recursos/gestao-de-documentos` | 301, depois abre | `/ajuda/pastas` | `/recursos/gestao-de-documentos` |
| `ajuda.odsign.com.br/hc/odsign/articles/plano-gratuito` | 59 | 301, depois abre | `/ajuda/plano-gratuito` | `/planos` |
| `ajuda.odsign.com.br/hc/odsign/articles/planos-disponiveis` | `/planos`, `/solucoes/autonomos-e-mei` | 301, depois abre | `/ajuda/planos-disponiveis` | `/planos` |
| `ajuda.odsign.com.br/hc/odsign/articles/primeiro-envelope` | `/guias/como-assinar-pdf-online`, `/guias/como-assinar-pdf-pelo-celular`, `/solucoes/autonomos-e-mei` | 301, depois abre | `/ajuda/primeiro-envelope` | `/guias/como-assinar-pdf-online` |
| `ajuda.odsign.com.br/hc/odsign/articles/problemas-com-arquivos` | `/guias/como-assinar-pdf-online` | 301, depois abre | `/ajuda/problemas-com-arquivos` | `/guias/como-assinar-pdf-online` |
| `ajuda.odsign.com.br/hc/odsign/articles/protecao-de-dados` | `/seguranca` | 301, depois abre | `/ajuda/protecao-de-dados` | `/privacidade` |
| `ajuda.odsign.com.br/hc/odsign/articles/reenviar-corrigir-anular` | `/solucoes/escritorios-de-advocacia` | 301, depois abre | `/ajuda/reenviar-corrigir-anular` | `/guias/varias-assinaturas-no-mesmo-documento` |
| `ajuda.odsign.com.br/hc/odsign/articles/relatorios` | `/recursos/gestao-de-documentos` | 301, depois abre | `/ajuda/relatorios` | `/recursos/gestao-de-documentos` |
| `ajuda.odsign.com.br/hc/odsign/articles/token-de-api` | `/ajuda/api`, `/integracoes` | 301, depois abre | `/ajuda/token-de-api` | `/ajuda/api#autenticacao` |
| `ajuda.odsign.com.br/hc/odsign/articles/usar-modelo` | `/recursos/modelos`, `/solucoes/recursos-humanos` | 301, depois abre | `/ajuda/usar-modelo` | `/recursos/modelos` |
| `ajuda.odsign.com.br/hc/odsign/articles/validade-juridica` | `/guias/assinatura-eletronica-tem-validade-juridica`, `/seguranca`, `/solucoes/escritorios-de-advocacia` | 301, depois abre | `/ajuda/validade-juridica` | `/guias/assinatura-eletronica-tem-validade-juridica` |
| `ajuda.odsign.com.br/hc/odsign/articles/validar-webhooks` | `/ajuda/api`, `/integracoes` | 301, depois abre | `/ajuda/validar-webhooks` | `/ajuda/api#validador` |
| `ajuda.odsign.com.br/hc/odsign/articles/verificacao-por-hash` | `/guias/como-assinar-pdf-online`, `/seguranca` | 301, depois abre | `/ajuda/verificacao-por-hash` | `/guias/como-verificar-assinatura-eletronica` |
| `ajuda.odsign.com.br/hc/odsign/articles/verificar-documento` | `/guias/como-verificar-assinatura-eletronica` | 301, depois abre | `/ajuda/verificar-documento` | `/guias/como-verificar-assinatura-eletronica` |
| `ajuda.odsign.com.br/hc/odsign/articles/visao-geral-da-api` | `/integracoes`, `/solucoes/vendas-e-servicos` | 301, depois abre | `/ajuda/visao-geral-da-api` | `/ajuda/api#introducao` |
| `ajuda.odsign.com.br/hc/odsign/articles/webhooks` | `/ajuda/api`, `/integracoes`, `/solucoes/vendas-e-servicos` | 301, depois abre | `/ajuda/webhooks` | `/ajuda/api#webhooks` |
| `ajuda.odsign.com.br/hc/odsign/pt_BR/categories/integracoes` | 60 | 301, depois abre | `/ajuda#integracoes` | `/ajuda/api` |
| `ajuda.odsign.com.br/hc/odsign/pt_BR/categories/primeiros-passos` | 59 | 301, depois abre | `/ajuda#primeiros-passos` | `/guias` |
| `ajuda.odsign.com.br/hc/odsign/pt_BR/categories/solucao-de-problemas` | 59 | 301, depois abre | `/ajuda#solucao-de-problemas` | `/perguntas-frequentes` |
| `ajuda.odsign.com.br/pt-BR/collections/integracoes` | `/ajuda/api` | abre | `/ajuda#integracoes` | `/ajuda/api` |

## 9. Artigos e coleções da central, para copiar antes de ela sair do ar

São **11 coleções e 93 artigos**, todos salvos em 22/12/2026 em `site-lido/central-export.json`, com título, resumo, coleção, datas e o texto em HTML, prontos para importar. As 36 imagens deles já ficam no site (`odsign.com.br/media/docs/`) e continuam no ar. Conferir cada imagem ao copiar: o layout do app mudou em 12/12/2026 e em 16/12/2026.

A coluna **Corrigir ao copiar** é uma busca automática por palavras, para começar a revisão. Artigo sem marca também precisa ser lido. O que cada marca quer dizer:

| Marca | O que corrigir |
|---|---|
| Nome antigo | Assinatura manuscrita virou Assinatura na tela, e quem entra agora começa com Link pessoal, não com ela |
| **Marca vazia** | O leitor vê `{plano-gratis}` ou `{dias-gratis}` no meio da frase. Trocar por Starter e 365 |
| **Digital** | Chama a assinatura de "digital" e cita as leis com a palavra errada. O certo é assinatura **eletrônica** |
| Cota | Fala em cota de WhatsApp ou SMS, que não existe mais |
| Conforme o plano | Diz que o recurso depende do plano. Hoje só o código de acesso e as ações em lote dependem |
| Número oficial | |
| Rubrica | Sai na margem lateral desde 22/12/2026, e não no canto inferior direito |
| Chat | Manda abrir o chat, que sai |
| Abas | As situações dos envelopes (Rascunhos, Em curso, Concluídos) saíram das abas da lista e foram para o menu lateral em 12/12/2026 |
| Uso justo | |
| Botão Carregar | Saiu: clicar na área de envio ou arrastar |
| Token | Copia um texto da trilha ou um erro que diz "token de assinatura" ou "Token de 6 dígitos". Desde a versão 1.6.0, eles dizem **código** ("Código de 6 dígitos enviado por SMS…", "Informe o celular de … para o código de assinatura.") |

Início da central: `https://ajuda.odsign.com.br/pt-BR`.

### Primeiros passos (7)

`https://ajuda.odsign.com.br/pt-BR/collections/primeiros-passos`

| Artigo | Endereço | Alterado em | Corrigir ao copiar |
|---|---|---|---|
| O que é o ODSign | `/pt-BR/articles/o-que-e-o-odsign` | 15/12/2026 | **Digital**; Conforme o plano; Abas; Uso justo |
| Criar sua conta | `/pt-BR/articles/criar-conta` | 11/12/2026 | **Marca vazia** |
| Entrar e recuperar a senha | `/pt-BR/articles/entrar-e-recuperar-senha` | 11/12/2026 | - |
| Confirmar o celular | `/pt-BR/articles/confirmar-celular` | 11/12/2026 | - |
| Conhecer a tela inicial | `/pt-BR/articles/tela-inicial` | 11/12/2026 | Conforme o plano; Abas |
| Seu primeiro envelope em 5 minutos | `/pt-BR/articles/primeiro-envelope` | 11/12/2026 | Nome antigo; Conforme o plano; Botão Carregar |
| Glossário | `/pt-BR/articles/glossario` | 11/12/2026 | Nome antigo; Cota; Conforme o plano; Abas |

### Envelopes e envio (14)

`https://ajuda.odsign.com.br/pt-BR/collections/envelopes`

| Artigo | Endereço | Alterado em | Corrigir ao copiar |
|---|---|---|---|
| Criar um envelope e adicionar documentos | `/pt-BR/articles/criar-envelope` | 11/12/2026 | Conforme o plano; Botão Carregar |
| Adicionar destinatários | `/pt-BR/articles/adicionar-destinatarios` | 11/12/2026 | Nome antigo; Conforme o plano; Rubrica |
| Definir a ordem de assinatura | `/pt-BR/articles/ordem-de-assinatura` | 11/12/2026 | - |
| Escolher a forma de envio: e-mail, WhatsApp ou SMS | `/pt-BR/articles/forma-de-envio` | 11/12/2026 | Cota; Conforme o plano |
| Escolher a forma de autenticação | `/pt-BR/articles/forma-de-autenticacao` | 11/12/2026 | Nome antigo; Cota; Conforme o plano; Token |
| Mensagem, validade e lembretes | `/pt-BR/articles/mensagem-prazo-lembretes` | 11/12/2026 | Conforme o plano |
| Papel na assinatura e testemunhas | `/pt-BR/articles/papel-na-assinatura` | 11/12/2026 | - |
| Pedir documentos a quem assina | `/pt-BR/articles/documentos-pedidos` | 11/12/2026 | Conforme o plano |
| Enviar e acompanhar o andamento | `/pt-BR/articles/enviar-e-acompanhar` | 11/12/2026 | Abas |
| Assinar você mesmo | `/pt-BR/articles/assinar-agora` | 11/12/2026 | Nome antigo |
| Baixar o documento assinado | `/pt-BR/articles/baixar-documentos` | 11/12/2026 | - |
| Reenviar, corrigir ou anular | `/pt-BR/articles/reenviar-corrigir-anular` | 11/12/2026 | - |
| Duplicar um envelope | `/pt-BR/articles/copiar-envelope` | 11/12/2026 | - |
| Excluir envelopes | `/pt-BR/articles/excluir-e-restaurar` | 11/12/2026 | Conforme o plano |

### Assinar documentos (13)

`https://ajuda.odsign.com.br/pt-BR/collections/assinar`

| Artigo | Endereço | Alterado em | Corrigir ao copiar |
|---|---|---|---|
| Como assinar um documento | `/pt-BR/articles/como-assinar` | 11/12/2026 | Nome antigo |
| Criar sua assinatura | `/pt-BR/articles/adotar-assinatura` | 11/12/2026 | Nome antigo |
| Assinar com código por e-mail, SMS ou WhatsApp | `/pt-BR/articles/assinar-com-token` | 11/12/2026 | - |
| Assinar com documento pessoal | `/pt-BR/articles/assinar-com-documento-pessoal` | 11/12/2026 | - |
| Assinar com selfie e documento | `/pt-BR/articles/assinar-com-selfie` | 11/12/2026 | - |
| Enviar os documentos pedidos | `/pt-BR/articles/enviar-documentos-pedidos` | 11/12/2026 | - |
| Informar o CPF ou CNPJ antes de assinar | `/pt-BR/articles/informar-cpf-ou-cnpj` | 11/12/2026 | - |
| Código de acesso e códigos por WhatsApp ou SMS | `/pt-BR/articles/codigos-de-verificacao` | 11/12/2026 | - |
| Rubricar as páginas | `/pt-BR/articles/rubricar-paginas` | 11/12/2026 | Nome antigo; Rubrica |
| Recusar a assinatura | `/pt-BR/articles/recusar-assinatura` | 11/12/2026 | - |
| Assinar pelo celular | `/pt-BR/articles/assinar-pelo-celular` | 11/12/2026 | Nome antigo |
| Baixar o documento depois de assinar | `/pt-BR/articles/baixar-documento-assinado` | 11/12/2026 | - |
| Verificar a autenticidade de um documento | `/pt-BR/articles/verificar-documento` | 11/12/2026 | - |

### Modelos (7)

`https://ajuda.odsign.com.br/pt-BR/collections/modelos`

| Artigo | Endereço | Alterado em | Corrigir ao copiar |
|---|---|---|---|
| O que são modelos | `/pt-BR/articles/o-que-sao-modelos` | 11/12/2026 | Conforme o plano; Abas |
| Criar um modelo | `/pt-BR/articles/criar-modelo` | 11/12/2026 | Conforme o plano |
| Papéis do modelo | `/pt-BR/articles/papeis-do-modelo` | 11/12/2026 | Nome antigo; Conforme o plano |
| Enviar a partir de um modelo | `/pt-BR/articles/usar-modelo` | 11/12/2026 | Nome antigo |
| Salvar um envelope como modelo | `/pt-BR/articles/salvar-envelope-como-modelo` | 11/12/2026 | Conforme o plano |
| Duplicar e excluir modelos | `/pt-BR/articles/gerenciar-modelos` | 11/12/2026 | Conforme o plano |
| Enviar em massa por planilha | `/pt-BR/articles/envio-em-massa` | 11/12/2026 | Conforme o plano |

### Organização e acompanhamento (8)

`https://ajuda.odsign.com.br/pt-BR/collections/organizacao`

| Artigo | Endereço | Alterado em | Corrigir ao copiar |
|---|---|---|---|
| Lista de envelopes: busca, filtros e ordenação | `/pt-BR/articles/lista-de-envelopes` | 11/12/2026 | Abas |
| Organizar em pastas | `/pt-BR/articles/pastas` | 11/12/2026 | Conforme o plano; Abas |
| Ações em lote | `/pt-BR/articles/acoes-em-lote` | 11/12/2026 | Conforme o plano; Abas |
| Exportar para CSV | `/pt-BR/articles/exportar-csv` | 11/12/2026 | Abas |
| Contatos | `/pt-BR/articles/contatos` | 11/12/2026 | - |
| Relatórios | `/pt-BR/articles/relatorios` | 11/12/2026 | Conforme o plano |
| Busca global | `/pt-BR/articles/busca-global` | 11/12/2026 | - |
| Notificações | `/pt-BR/articles/notificacoes` | 11/12/2026 | - |

### WhatsApp e SMS (4)

`https://ajuda.odsign.com.br/pt-BR/collections/whatsapp-e-sms`

| Artigo | Endereço | Alterado em | Corrigir ao copiar |
|---|---|---|---|
| Convites e avisos pelo WhatsApp | `/pt-BR/articles/avisos-por-whatsapp` | 11/12/2026 | Cota; Conforme o plano; Número oficial |
| Envio por SMS | `/pt-BR/articles/envio-por-sms` | 15/12/2026 | Uso justo |
| Código de assinatura por WhatsApp ou SMS | `/pt-BR/articles/codigo-por-whatsapp-ou-sms` | 11/12/2026 | Nome antigo; Cota; Conforme o plano; Número oficial; Token |
| WhatsApp e SMS ilimitados | `/pt-BR/articles/cotas-de-mensagens` | 15/12/2026 | Conforme o plano; Uso justo |

### Conta, perfil e usuários (7)

`https://ajuda.odsign.com.br/pt-BR/collections/conta`

| Artigo | Endereço | Alterado em | Corrigir ao copiar |
|---|---|---|---|
| Meu perfil: nome, foto e celular | `/pt-BR/articles/meu-perfil` | 11/12/2026 | - |
| Alterar a senha | `/pt-BR/articles/senha` | 11/12/2026 | - |
| Assinatura salva | `/pt-BR/articles/assinatura-salva` | 11/12/2026 | Nome antigo |
| Formas de entrar: senha, Google e duas etapas | `/pt-BR/articles/formas-de-entrar` | 11/12/2026 | - |
| Dados da empresa | `/pt-BR/articles/dados-da-conta` | 11/12/2026 | Conforme o plano |
| Usuários e permissões | `/pt-BR/articles/usuarios-e-permissoes` | 11/12/2026 | - |
| Funcionalidades disponíveis na sua conta | `/pt-BR/articles/funcionalidades-do-plano` | 11/12/2026 | Cota; Conforme o plano |

### Planos e cobrança (9)

`https://ajuda.odsign.com.br/pt-BR/collections/planos-e-cobranca`

| Artigo | Endereço | Alterado em | Corrigir ao copiar |
|---|---|---|---|
| Planos disponíveis e como escolher | `/pt-BR/articles/planos-disponiveis` | 14/12/2026 | Nome antigo; Uso justo |
| Plano gratuito: o que vem e como funciona | `/pt-BR/articles/plano-gratuito` | 14/12/2026 | Nome antigo; Conforme o plano; Uso justo |
| Plano mensal (e quem já tem plano anual) | `/pt-BR/articles/anual-ou-mensal` | 11/12/2026 | **Marca vazia** |
| Contratar ou mudar de plano | `/pt-BR/articles/contratar-plano` | 11/12/2026 | **Marca vazia** |
| Formas de pagamento | `/pt-BR/articles/formas-de-pagamento` | 11/12/2026 | - |
| Limites do plano | `/pt-BR/articles/limites-e-cotas` | 15/12/2026 | Uso justo |
| Cobranças, vencimentos e atrasos | `/pt-BR/articles/cobrancas-e-faturas` | 11/12/2026 | Cota |
| Cancelar o plano | `/pt-BR/articles/cancelar-plano` | 11/12/2026 | **Marca vazia** |
| Indique e ganhe: 1 mês grátis para você e para quem indicar | `/pt-BR/articles/indique-e-ganhe` | 11/12/2026 | - |

### API e webhooks (11)

`https://ajuda.odsign.com.br/pt-BR/collections/integracoes`

| Artigo | Endereço | Alterado em | Corrigir ao copiar |
|---|---|---|---|
| Visão geral da API REST | `/pt-BR/articles/visao-geral-da-api` | 11/12/2026 | Conforme o plano; Token |
| Início rápido da API | `/pt-BR/articles/inicio-rapido-da-api` | 11/12/2026 | - |
| Criar e usar um token de API | `/pt-BR/articles/token-de-api` | 11/12/2026 | - |
| Aplicativos conectados | `/pt-BR/articles/aplicativos-conectados` | 11/12/2026 | - |
| Referência interativa e console de testes | `/pt-BR/articles/testar-a-api-no-navegador` | 11/12/2026 | - |
| Referência dos endpoints | `/pt-BR/articles/endpoints-da-api` | 11/12/2026 | Nome antigo; Cota; Conforme o plano; Token |
| Webhooks de saída | `/pt-BR/articles/webhooks` | 11/12/2026 | Conforme o plano |
| Validar a assinatura dos webhooks | `/pt-BR/articles/validar-webhooks` | 11/12/2026 | - |
| O que acontece depois do envio | `/pt-BR/articles/fluxo-de-assinatura-pela-api` | 11/12/2026 | Cota; Conforme o plano |
| Exemplos de integração completos | `/pt-BR/articles/exemplos-de-integracao` | 11/12/2026 | - |
| Boas práticas e checklist de produção | `/pt-BR/articles/boas-praticas-da-api` | 11/12/2026 | Conforme o plano |

### Segurança e validade jurídica (5)

`https://ajuda.odsign.com.br/pt-BR/collections/seguranca`

| Artigo | Endereço | Alterado em | Corrigir ao copiar |
|---|---|---|---|
| Validade jurídica da assinatura digital | `/pt-BR/articles/validade-juridica` | 15/12/2026 | Nome antigo; **Digital**; Conforme o plano |
| Trilha de assinaturas e comprovante de conclusão | `/pt-BR/articles/certificado-de-conclusao` | 11/12/2026 | Nome antigo; Rubrica; Token |
| Verificação pública por código | `/pt-BR/articles/verificacao-por-hash` | 11/12/2026 | - |
| Proteção de dados e LGPD | `/pt-BR/articles/protecao-de-dados` | 11/12/2026 | - |
| Boas práticas de segurança da conta | `/pt-BR/articles/seguranca-da-conta` | 11/12/2026 | - |

### Solução de problemas (8)

`https://ajuda.odsign.com.br/pt-BR/collections/solucao-de-problemas`

| Artigo | Endereço | Alterado em | Corrigir ao copiar |
|---|---|---|---|
| Perguntas frequentes | `/pt-BR/articles/perguntas-frequentes` | 14/12/2026 | **Digital**; Conforme o plano; Uso justo |
| O destinatário não recebeu o convite | `/pt-BR/articles/nao-recebi-o-convite` | 11/12/2026 | Cota; Número oficial |
| O código de verificação não chegou | `/pt-BR/articles/codigo-nao-chegou` | 11/12/2026 | Conforme o plano; Número oficial |
| Link expirado, anulado ou inválido | `/pt-BR/articles/link-expirado-ou-invalido` | 11/12/2026 | - |
| Problemas ao enviar arquivos | `/pt-BR/articles/problemas-com-arquivos` | 11/12/2026 | Conforme o plano; Botão Carregar |
| Limite do plano atingido | `/pt-BR/articles/limite-atingido` | 11/12/2026 | Nome antigo; Cota; Conforme o plano |
| Conta suspensa ou acesso bloqueado | `/pt-BR/articles/conta-suspensa` | 11/12/2026 | **Marca vazia** |
| Falar com o suporte | `/pt-BR/articles/falar-com-o-suporte` | 11/12/2026 | Chat |

Com marca: 58 de 93 artigos.

Quatro pontos graves nos artigos de hoje:
- **O que é o ODSign**, **Perguntas frequentes** e **Validade jurídica da assinatura digital** chamam a assinatura do ODSign de "digital". Os três foram alterados em 14 e 15/12/2026, e o cartão do site ainda mostra o título anterior, com "eletrônica". A troca estragou até as leis citadas: a Lei 14.063/2020 (art. 4º) e o CPC (art. 784, § 4º) falam em assinatura **eletrônica**. E contradiz os Termos (9.2), a página de segurança e o artigo do blog que explica a diferença. **[ADVOGADO]**
- Nas **Perguntas frequentes**, falta uma palavra: "quando aceitos pelas, e a Lei 14.063/2020". O certo é "quando aceitos pelas partes".
- **Plano gratuito: o que vem e como funciona** diz que modelos, documento pessoal, selfie, envio em massa, relatórios e webhooks "aparecem com um cadeado" no Starter. A página de planos mostra todos incluídos.
- Cinco artigos (**Criar sua conta**, **Plano mensal**, **Contratar ou mudar de plano**, **Cancelar o plano** e **Conta suspensa ou acesso bloqueado**) mostram `{plano-gratis}` e `{dias-gratis}` ao leitor. O texto veio da central antiga, que trocava essas marcas pelos valores.

## 10. API pública do site

**O que ela entrega bate com o banco?** Sim. O teste `tests/Feature/Review/ContratoDoSiteTest.php` monta o catálogo da produção e confere nome, ordem, preço de tabela, desconto, preço mostrado (igual ao que a contratação cobra), limites, dias grátis, ilimitados, o endereço de cada botão (nenhum dá erro) e a igualdade entre `/api/public/site` e `/api/public/plans`. Os 9 eventos de webhook e os 6 assuntos do Fale conosco são iguais no site e no código. O contrato em `/ajuda/api/openapi.json` tem os mesmos 2.208 campos do código, e `php artisan api:spec --check` responde "em dia".

**O que falta para um teste de contrato:**

| Falta | Por quê | Como resolver |
|---|---|---|
| Os campos de cada plano, com o tipo | `tests/Feature/PublicSiteApiTest.php` só confere as chaves do primeiro nível. Mudar `monthly.price` ou `quotas` quebra o site sem quebrar o teste | Uma fixture com a resposta inteira (`tests/Fixtures/site-api.json`), conferida dos dois lados: aqui, a API gera o mesmo formato; no site, as páginas são montadas a partir dela |
| A versão e a vigência dos textos legais | Ficam em dois `LegalInfo`, um em cada repositório. O aviso aos administradores usa o do app, e a página mostra o do site | Entregar `legal.version` e `legal.effective` em `/api/public/site`, ou um teste que compare com a página publicada |
| O que o site escreve por conta própria | Os cartões de plano têm uma lista fixa de formas de envio e de autenticação, com o nome antigo (Assinatura manuscrita), e o aviso de uso justo | Usar os nomes da API (`plans.included` já traz "Assinatura desenhada na tela") |
| Os assuntos do Fale conosco | O site tem a própria lista; um assunto a mais daria erro 422 | Entregar a lista na API ou conferir no teste, como em `ContratoDoSiteTest` |
| Os textos de `config/plans.php` | Nenhum teste percebia quando um texto ficava velho (rubrica "no canto", Envio com IA) | Trocar agora (parte 1). Os nomes que já saíram ("token" para quem assina, manuscrita) agora têm teste no app (`tests/Feature/ScreenWordsTest.php`); o resto entra na lista de conferência de cada mudança de tela |

## 11. Arquivo novo: security.txt

`https://odsign.com.br/.well-known/security.txt` dá 404. O arquivo diz a quem acha uma falha de segurança como avisar (norma RFC 9116). Criar o arquivo na pasta pública do site (a que responde pelo endereço `/`), dentro de `.well-known/`, como texto simples:

```text
Contact: https://odsign.com.br/contato
Expires: 2027-12-01T00:00:00-03:00
Preferred-Languages: pt-BR
Canonical: https://odsign.com.br/.well-known/security.txt
```

- **Contact:** o Fale conosco já avisa a equipe por e-mail e no sino do Superadmin. Se o dono criar um e-mail só para segurança, ele entra numa linha antes desta (`Contact: mailto:...`).
- **Expires** é obrigatório e pede menos de um ano: renovar a data todo mês de novembro.
- **Conferir:** `curl -si https://odsign.com.br/.well-known/security.txt` responde `200`, com `Content-Type: text/plain`. Se der `403`, o `.htaccess` do site bloqueia pastas que começam com ponto: liberar só a `.well-known`.
- **Voltar:** apagar o arquivo.
