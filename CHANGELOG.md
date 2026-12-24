# Histórico de versões

## [2.0.1] — 24/12/2026

### Notas da revisão

Ao adicionar um documento, a IA pode preencher quem vai assinar. A verificação pública e o WhatsApp foram melhorados, e envelopes assinados pelo WhatsApp voltam a poder ser excluídos.

### Alterações realizadas

- Pague pelo uso, sem mensalidade, e opção de enviar além do limite nos planos mensais
- IA pode preencher os destinatários a cada documento adicionado, no site e nos apps
- Entrada sem senha pelo celular, via WhatsApp ou SMS, sem repetir o código nas duas etapas
- Exclusão de conta e de envelope assinado pelo WhatsApp corrigida
- Corrigidos a perda de dados ao preparar em duas abas e o login de e-mails numéricos com 55
- Verificação pública reconhece o SHA-256 impresso na trilha, do documento original
- Assistente do atendimento age na conta e pede confirmação em ações sensíveis
- WhatsApp: conexão pela tela da Meta e novos modelos de mensagem com botão para o link

## [2.0.0] — 23/12/2026

### Notas da revisão

O app, a assinatura e as páginas públicas têm nova fonte. No Superadmin, a IA agora pode escrever as notas e as alterações na troca de versão.

### Alterações realizadas

- Nova fonte no app, no Superadmin, na assinatura e nas páginas públicas
- Troca de versão: IA escreve notas e alterações para conferir antes de confirmar

## [1.6.0] — 23/12/2026

### Notas da revisão

Junta o que foi ao ar entre 12 e 22/12/2026, sem troca de versão pelo painel (o menu e as telas novas, o Firebase na entrada, o WhatsApp
por QR Code e os apps do celular no layout do site), e a revisão completa de 22 e 23/12/2026.

### Alterações realizadas

- Enviar documento sem janela e Aceite via WhatsApp com item e página próprios no menu; Preencher com IA em Preparar, no lugar de Enviar com IA
- Situações dos envelopes, pastas e Configurações no menu lateral; Início sem os Últimos envelopes no site; ícones no peso 300 e HubSpot Sans nas telas
- WhatsApp por QR Code (WAHA) como segundo método de conexão e texto comum com a conversa aberta na Cloud API
- Verificação em duas etapas também pelo código no WhatsApp
- Entrada pelo Firebase Authentication no site e nos apps, com a sessão conferida pelo servidor
- Apps do iPhone (1.5.0) e do Android (1.4.0; a 1.4.1 leva as correções da revisão) no layout do site, com a gaveta, Meu perfil e a verificação em duas etapas
- Rubricas na margem lateral das páginas, só em espaço em branco
- Selfie com documento só passa com um rosto e um documento identificados, e a recusa diz o que faltou
- O link do convite continua valendo depois de reenvio, lembrete e aviso de expiração
- Preparar sugere contatos sem diferença de acentos e quem já recebeu envelopes

### Revisão completa (22 e 23/12/2026)

- Documento assinado: campos, anotações, links e imagens do arquivo enviado aparecem por inteiro no documento final, comparado página a página nos testes; o arquivo que chegou pela metade é recusado, e nenhum link, fonte ou anexo dele impede a conclusão
- Trilha e comprovante com todas as pessoas e o nome inteiro, também com 50 pessoas e 1.000 eventos
- Selo ICP-Brasil: a última lista de revogação vale até vencer, e a autoridade fora do ar não deixa o documento sem a assinatura
- A conclusão do envelope e os avisos dela saem pela fila, com um processo só para o que não pode esperar
- Situações finais nunca mudam, e nenhuma foto, desenho ou campo entra depois da assinatura
- Assinatura: o leitor mostra o documento inteiro em qualquer aparelho, o que foi preenchido com a internet lenta chega ao documento, e a página sempre diz se a assinatura foi registrada
- Câmera do documento e da selfie: a moldura verde é sempre foto aceita, e ninguém fica preso depois de duas recusas
- Avisos conferidos na hora de sair, na trilha quando o canal aceita e com aviso a quem enviou quando não chegam; Lembrar e Reenviar dizem quando o canal está fora, e o push do celular é tentado de novo
- O que a pessoa digita para assinar chama-se código em toda parte: telas, trilha, avisos, planos e API
- Cobrança: pagamento feito sempre vale, sem cobrança em dobro nem plano perdido por falta de resposta do Asaas, e quem pagou nunca é suspenso porque o aviso não chegou
- Excluir apaga também os dados pessoais das outras tabelas; o cadastro guarda a versão dos Termos aceita
- Superadmin: cada membro da equipe no que é dele, e toda ação registrada sem o valor de senhas e chaves
- Telas: nada some em 390 px nem com o maior texto, e tudo funciona pelo teclado e pelo leitor de tela
- Preparar guarda o que foi digitado quando a sessão vence, a internet cai ou o servidor falha; listas grandes em páginas, com pesquisa; celular de outro país continua o mesmo
- Apps: o envio repetido não cria outro envelope; na API e nos apps, o limite de 30 MB é dito antes
- Webhooks em fila própria, com o mesmo X-Delivery em todas as tentativas: o servidor de um cliente que não responde só atrasa as entregas dele
- Servidor: download lento não segura o site, e o log da aplicação é um arquivo por dia, apagado depois de 14
- Limites de tentativas por minuto contados por tela: usar uma não bloqueia outra
- Assinatura sempre da versão que está na tela da pessoa, e só pelo contato atual dela
- Entrada: os limites contam os erros, por rede e por conta, no site e nos apps; imagens com as medidas conferidas antes de abrir; conversor de Word sem saída para a internet
- Avisos do envelope vão a quem cuida dele na conta, e não a quem já saiu dela
- Atendimento e central de ajuda do Libredesk desligados por configuração, com o código mantido
- Testes num navegador de verdade e a suíte também no PHP 8.5 e no PostgreSQL 19; bibliotecas com falha conhecida atualizadas

### Decisões do dono (23/12/2026)

- Preparar guarda o rascunho sozinho; correção esquecida avisa no sino depois de 2 dias; lembretes automáticos só das 8h às 20h
- Carimbo e rubricas nunca por cima do conteúdo, aviso no PDF que já tem assinatura digital, e emoji fora só no PDF
- Quem só visualiza não recusa; baixar o PDF antes de assinar; na terceira foto recusada, a tela diz com quem falar
- Conta sem plano em dia: só o envio para, 15 dias depois do vencimento e com aviso por e-mail; a verificação pública reconhece o documento de um envelope excluído
- Troca de plano com aviso dos dias já pagos, plano menor no próximo vencimento, troca do cartão e da forma de pagamento e o arrependimento de 7 dias dito ao cancelar
- Superadmin: Acessar como só consulta, estorno e contestação avisados, e o limite de um plano mostra quantas contas mudam
- Webhook tentado por 6 horas, com aviso à conta; envio em massa pelo QR Code sem atrasar os outros; DigiCert também com a FreeTSA desligada
- Prazos de guarda: fotos de quem não assinou, 30 dias; webhooks, 90 dias; mensagens e atividades, 1 ano; pagamentos de conta excluída, 5 anos
- iPhone sem nenhuma menção a plano, preço ou compra; contatos ao digitar o nome nos dois apps

## [1.5.0] — 11/12/2026

### Notas da revisão

Envio com IA e assinatura pelo WhatsApp ligados com a Política 2.17; chat do atendimento no Libredesk com assistente; texto do modelo odsign_assinado aprovado pela Meta.

### Alterações realizadas

- Envio com IA: leitura do documento pela Anthropic para sugerir quem assina, signatários com contato em comum, remetente só pelo e-mail e leitura travada
- Política de privacidade, Acordo e Termos 2.17 publicados; envio com IA e assinatura pelo WhatsApp ligados
- Chat do atendimento no Libredesk (site, central e app), com assistente que age na conta só por ferramentas próprias e identificação por login ou código no e-mail
- Modelo do WhatsApp odsign_assinado sem código no texto (recusado pela Meta como Utilidade, agora aprovado)
- Migração do envio com IA: envelope_id de ai_readings em UUID, como envelopes.id

## [1.4.0] — 11/12/2026

### Notas da revisão

Assinatura feita toda pelo WhatsApp, com o Flow publicado pelo Superadmin na integração.

### Alterações realizadas

- Assinatura feita toda pelo WhatsApp
- Teste da assinatura pelo WhatsApp compara o SHA-256 do PDF guardado no envelope
- Superadmin cria e publica o Flow da assinatura pelo WhatsApp pela integração
- Central de ajuda no Libredesk, em ajuda.odsign.com.br
- Remoção do Chatwoot (repasse do WhatsApp, chat no app, MCP do atendimento)
- E-mails num layout corporativo e minimalista

## [1.3.0] — 09/12/2026

### Notas da revisão

Esta versão deixa um aplicativo conectado criar a conta no ODSign junto com o cadastro dele, para quem assina o Orvya
começar com as assinaturas eletrônicas prontas, sem um segundo cadastro.

O caminho é só esse: quem se cadastra direto no ODSign continua só no ODSign.

### Alterações realizadas

- Aplicativos conectados: `POST /oauth/provision` cria a conta com os dados do cadastro do aplicativo e devolve os tokens da conexão, sem a tela de consentimento
- Aplicativos conectados: a permissão de criar contas é por aplicativo (`php artisan oauth:client --provision`, `--allow-provision`, `--deny-provision`) e nasce desligada
- Aplicativos conectados: a conta que ninguém usou (um usuário, nenhum envelope) é vinculada sozinha; e-mail com conta em uso recusa com o motivo, para o aplicativo pedir o consentimento
- Aplicativos conectados: a mesma criação pedida de novo devolve a mesma conexão, nunca uma segunda conta

## [1.2.0] — 01/12/2026

### Notas da revisão

Esta versão leva os e-mails do ODSign para a Mail API da Hostinger, com o SMTP de reserva.

Os avisos ao remetente ganham o descadastro em um clique.

### Alterações realizadas

- E-mail: envio pela Mail API da Hostinger, com failover para o SMTP
- E-mail: descadastro em um clique nos avisos de concluído, recusado e visualizado
- Integrações › E-mail: opção Hostinger (Mail API)
- Ajustes de layout, Contatos, Envelopes e Início

## [1.1.9] — 30/11/2026

### Notas da revisão

Esta versão lança o app do ODSign para Android, com login por e-mail e senha ou Google (sem código por SMS) e push pelo Firebase. Quem assina pode passar por várias formas de autenticação em sequência, e a mensagem privada sai do app, dos e-mails e da API.

O Starter fica grátis por um ano, só com envio por e-mail. Documento pessoal e selfie passam aos planos pagos. Há correções em modelos, envios em massa, contatos e lembretes. As Configurações ganham páginas próprias de Assinatura e Segurança, e salvar em Superadmin › Integrações deixa de dar erro 403.

No deploy, rode as migrações, que apagam a mensagem privada e estendem as contas nos dias grátis, e recrie os containers. No .env, defina o FCM_SERVICE_ACCOUNT e, após publicar o app, o ANDROID_CERT_SHA256.

### Alterações realizadas

- Lançamento do app do ODSign para Android (Android 9 ou superior), com as telas e regras do app do iPhone: Início, Envelopes, Enviar, Notificações e Conta
- Login no app do Android com e-mail e senha ou Google, sem código por SMS, e abertura de links do app pelo /.well-known/assetlinks.json (ANDROID_CERT_SHA256)
- Push no Android pelo Firebase, desligado até a configuração (FCM_SERVICE_ACCOUNT no servidor)
- Correção do Entrar, que fechava o app no Android 9 a 12
- Combinação de várias formas de autenticação por signatário (desenho, documento, selfie e código), feitas em sequência na assinatura
- Aceite de auth_methods[] e de subject opcional na API
- Remoção da mensagem privada do destinatário no banco, nos e-mails e na API
- Starter grátis por 365 dias só com envio por e-mail, sem WhatsApp e SMS, e extensão das contas ainda nos dias grátis
- Retirada do documento pessoal e da selfie da base, com cadeado nos planos pagos
- Exigência de conta e documento em modelos e envios em massa, sem criar nem anular o mesmo lote duas vezes
- Ligação de contatos só à mesma pessoa, vez pendente no Início e nomes de anexos sem caracteres invisíveis
- Limite de lembretes por vez na ordem, também no Preparar, e correções no envio e nas ações em lote
- Validade do código por SMS só no celular que o recebeu e busca da conta do Google pelo e-mail sem diferenciar maiúsculas
- Páginas próprias de Assinatura e de Segurança nas Configurações, separadas do Meu perfil
- Correção do erro 403 ao salvar em Superadmin › Integrações, com a exclusão no WAF restrita aos campos de segredo
- Componentes próprios no Superadmin para a situação das integrações, a frase do log de atividades e as ações de salvar
- Novos componentes no kit de interface (título que abre e fecha, painel de lista e pílula de alternância), cadeado de plano na linha e menu lateral revisado
- Correções de acessibilidade e de celular apontadas nas revisões de interface de 27/11/2026
- Liberação do ajuste de design ao vivo (HMR) só para o superadmin em produção, pelo cookie conferido pelo Caddy
- Prevenção de processos zumbis nos containers PHP (tini como init) e manutenção automática do git sem rodar em segundo plano
- Atualização da documentação de módulos, interface, integrações, instalação e estratégia comercial, com os textos da página na Play Store

## [1.1.8] — 27/11/2026

### Notas da revisão

Esta versão leva o login de volta ao próprio app e troca a fonte do ODSign. Entrar, cadastro e recuperação de senha saem do secure.odsign.com.br. O /entrar antigo leva ao /login, e os SMS de código passam a indicar o endereço do app. A Inter substitui a Amazon Ember no app, no Superadmin, na assinatura, nas páginas públicas, nos e-mails e nos PDFs gerados.

No app do iPhone, o Superadmin que tem conta passa a conseguir entrar, e o teste do push em Superadmin › Integrações usa o ambiente de produção.

No deploy, rode as migrações (remove a tabela login_handoffs) e retire o AUTH_DOMAIN do .env. Depois, troque no Google Cloud o endereço de retorno para https://app.odsign.com.br/google/retorno.

### Alterações realizadas

- Remoção do endereço próprio do login (secure.odsign.com.br): entrar, cadastro e recuperação de senha passam a ficar só no app
- Redirecionamento do /entrar antigo para o /login e retorno do Continuar com o Google em https://app.odsign.com.br/google/retorno, como mostrado em Superadmin › Integrações › Google
- Indicação do endereço do app no final de todos os SMS de código
- Remoção da tabela login_handoffs e da configuração AUTH_DOMAIN
- Troca da Amazon Ember pela Inter no app, no Superadmin, na assinatura, nas páginas públicas e nos e-mails, com a Inter Display nos títulos
- Uso da Inter em todos os PDFs gerados (trilha, comprovante, teste do selo, carimbo, rubricas, selo e campos), com as entrelinhas recalculadas
- Remoção dos arquivos da Amazon Ember e da Roboto, e uso da Inter no script dos cabeçalhos do WhatsApp (as imagens atuais seguem até serem regeradas)
- Liberação do login no app do iPhone para o Superadmin que tem conta, com o token do aparelho preso à conta e sem exigir a confirmação do celular
- Teste do push em Superadmin › Integrações no ambiente de produção da Apple
- Restrição do app do iPhone a iPhone, corrigindo a recusa do envio ao TestFlight
- Registro da publicação do app do iPhone no TestFlight (build 105)
- Atualização da documentação de login, instalação, integrações, SMS e design system
- Registro da verificação no Search Console e do ajuste da campanha do Google Ads

## [1.1.7] — 25/11/2026

### Notas da revisão

...

### Alterações realizadas

- ...

## [1.1.6] — 25/11/2026

### Notas da revisão

...

### Alterações realizadas

- ...

## [1.1.5] — 23/11/2026

### Notas da revisão

Na versão 1.1.5, o app, o Superadmin, a assinatura e as páginas públicas passam a usar a SF Pro (Text no corpo, Display nos títulos), com o texto centrado nos botões e campos em qualquer sistema. E-mails e PDFs seguem na Roboto. Entrar, recuperar a senha e cadastro ganham o mesmo foco dos campos do painel.

O envio de envelopes fica protegido contra clique duplo e novas tentativas, sem registro nem webhook em dobro. Assinar só aparece com o envelope em curso, sem reemitir link revogado em anulados ou expirados. Se a nova ordem dos documentos não for salva, a lista volta atrás e avisa.

Commit, push, pull e textos da versão seguem a conexão e o modelo das revisões. Não há migração. O deploy precisa do build do Vite para publicar as novas fontes.

### Alterações realizadas

- Adoção da SF Pro no app, no Superadmin, na assinatura e nas páginas públicas, com SF Pro Text no corpo e SF Pro Display nos títulos e números grandes
- Texto centrado com os ícones em botões, campos, abas e selos em qualquer sistema, inclusive no Chrome do Windows
- Manutenção da Roboto nos e-mails, imagens e PDFs gerados, com o mesmo ajuste de centralização no e-mail
- Mesma borda de foco e halo do painel nas páginas públicas de entrar, recuperar a senha e cadastro, também em botões e links pelo teclado
- Envio de envelopes protegido contra clique duplo e novas tentativas pela API, sem registro na trilha nem webhook envelope.sent em dobro, com o aviso "Este envelope já foi enviado."
- Assinar só com o envelope em curso: sem o botão em envelopes anulados, expirados, recusados ou em correção, e sem reemitir o link de assinatura já revogado
- Aviso ao tentar assinar um envelope em correção ou sem assinatura pendente, e Continuar correção no lugar de Assinar na lista de envelopes
- Ordem dos documentos em Preparar volta à anterior com aviso de erro quando a nova ordem não é salva
- Validação dos identificadores na reordenação de documentos, sem erro interno com valores inválidos
- Commit, push, pull e geração dos textos da versão seguem a conexão e o modelo escolhidos em Revisões de IA › Configurações, com a assinatura de quem pede no Codex
- Aviso em Revisões de IA › Configurações de que a seleção vale também para o commit, o push e os textos da versão
- Atualização da documentação do design system, das fontes, do Superadmin e do módulo de envio de envelopes

## [1.1.4] — 23/11/2026

### Notas da revisão

Na versão 1.1.4, o Superadmin escolhe a inteligência (esforço) da IA nas revisões, junto da conexão e do modelo. O nível escolhido vale como está; o Alto é o padrão recomendado. Os pedidos feitos antes da opção seguem no mínimo com o esforço alto.

As páginas do app e do Superadmin passam a ocupar a mesma largura do Início. A assinatura confirma a rubrica pendente com as iniciais à vista, a verificação aceita só o hash no formato correto e o teclado, o leitor de tela e o movimento reduzido ficam mais consistentes nos campos, menus e listas.

A API pública do site mostra no comparativo só o que muda entre os planos e não guarda em cache as respostas protegidas. Não há migração nesta versão.

### Alterações realizadas

- Escolha da inteligência (esforço) da IA nas revisões em Revisões de IA › Configurações, com o Alto como padrão
- Registro do esforço escolhido em cada pedido de revisão, com o mínimo alto mantido para os pedidos anteriores à opção
- Páginas do app e do Superadmin na largura do Início, com cabeçalho e conteúdo alinhados no mesmo quadro
- Aviso do limite de dez arquivos no Início antes de criar o envelope, com a orientação de acrescentar os demais em Preparar
- Confirmação da rubrica pendente com as iniciais à vista ao retomar a assinatura, e lista dos anexos obrigatórios que faltam
- Validação do hash em hexadecimal na verificação de documentos, com indicação de carregamento
- Limpar filtros dos envelopes também remove remetente, período e envio em massa; a aba Não enviadas do lote inclui as linhas canceladas e com falha
- Carregamento e opção de tentar de novo na troca de filtro das notificações, sem mostrar avisos da aba anterior
- Mesmos ícones das formas de autenticação em Preparar, no detalhe do envelope e na assinatura
- Seleção, calendário, menus e busca de contas mais consistentes no teclado e no leitor de tela, com rolagem suave só quando o navegador permite movimento
- Atalho Pular para o conteúdo ajustado ao menu do celular no app e no Superadmin
- Prévia do logotipo e do favicon fiel à marca salva ao descartar alterações no Superadmin
- Relatório da revisão protegido contra respostas atrasadas, com Tentar de novo na falha inicial
- Permissão de envio conferida também ao salvar e enviar em Preparar e ao enviar pela API v1
- Comparativo de planos da API pública só com as diferenças entre as ofertas e respostas protegidas sem cache
- Atualização da documentação da API pública do site e da central de ajuda

## [1.1.3] — 20/11/2026

### Notas da revisão

Na versão 1.1.3, o ODSign pede a rubrica pendente ao retomar a assinatura, mesmo após aceitar as fotos. No envio em massa, trocar a planilha descarta a prévia anterior e evita o envio do lote errado. A conferência e o acompanhamento mostram função, nome e contato de cada destinatário.

No Superadmin, o administrador escolhe a conexão e o modelo de IA das revisões. A equipe de Sistema recebe alertas sobre falhas repetidas de login, novos acessos administrativos e eventos da VPS.

A VPS passa a usar PostgreSQL 19, PHP 8.5, firewall de aplicação e ClamAV para verificar uploads. No deploy, aplique a migração que registra a escolha de IA nas revisões. O envio do backup ao S3 depende da liberação de escrita no bucket.

### Alterações realizadas

- Correção da retomada da assinatura para solicitar a rubrica pendente mesmo após a aprovação das fotos
- Descarte da prévia ao trocar a planilha de envio em massa, impedindo o envio do lote anterior quando a nova planilha excede o limite
- Exibição da função, do nome e do contato de cada destinatário na conferência e no acompanhamento do lote
- Verificação por antivírus antes de aceitar arquivos, assinaturas e rubricas enviados pela web ou pela API
- Alertas à equipe de Sistema sobre falhas repetidas de login, concessões de acesso administrativo e ocorrências de segurança ou backup na VPS
- Integração da OpenAI à plataforma e escolha da conexão e do modelo de IA das revisões no Superadmin, com registro da escolha em cada pedido de revisão
- Conexão da assinatura pessoal do ChatGPT no Superadmin para usar o Codex nas revisões do titular e priorizá-lo na geração de commits e notas de versão
- Exibição do remetente durante a leitura do documento e bloqueio de ações simultâneas nos anexos do signatário
- Indicação dos planos que incluem envios em massa, lembretes e webhooks, com acesso a Plano e cobrança pelos cadeados de Modelos e da API
- Indicação de envelopes em correção, exibição do horário no histórico e confirmação da cópia do link apenas após o sucesso da operação
- Unificação do formulário de criação e renomeação de pastas, com indicação de progresso e mensagens de erro
- Descarte de resultados e sugestões de destinatários ao alterar o termo de busca, com opção de repetir consultas que falharam
- Indicação de que o e-mail é obrigatório já no início do cadastro
- Ajuste do menu do Superadmin para telas de pouca altura e da exibição dos resultados de revisão em telas estreitas
- Opção de limpar os filtros de funcionalidades e revisões mesmo quando a lista está vazia
- Correção do foco do teclado nos diálogos e preservação das descrições dos campos quando há dicas na tela
- Centralização do login, da assinatura e da verificação de documentos em app.odsign.com.br na VPS
- Proteção do tráfego da VPS com firewall de aplicação e restrição das portas expostas pelos serviços
- Atualização da VPS para PostgreSQL 19 e PHP 8.5, com preservação das buscas sem distinção entre maiúsculas e minúsculas
- Retenção local por 14 dias do backup do banco, das configurações e dos arquivos da aplicação, com procedimento de restauração documentado
- Preparação do envio do backup completo ao S3 após a conclusão da cópia local, com permissão de escrita no destino ainda pendente
- Inclusão de orientações para verificar a propriedade do domínio e cadastrar a página pública na revisão do login com Google
- Adoção da fonte Roboto, servida pelo próprio ODSign, no aplicativo, no Superadmin, nas páginas de assinatura, nos e-mails, nos cabeçalhos do WhatsApp e nos PDFs gerados (trilha, comprovante, carimbo, rubricas e campos)
- Proteção das provas do envelope: o reprocessamento não reabre uma prova já emitida, o selo confere o hash do PDF armazenado, a verificação pública lista só quem assina e a trilha guarda uma mensagem genérica para falhas inesperadas
- Download do pacote completo também pelo link de quem assina e pela API v1, com os comandos do LEIA-ME protegidos contra nomes de arquivo com caracteres especiais
- Um pedido de contratação por conta de cada vez, sem cobranças duplicadas por clique duplo ou duas abas, com o CPF ou CNPJ enviado ao Asaas quando o cliente foi criado sem ele
- Separação entre a recusa do cartão e as falhas do serviço de pagamento, com conferência do pagamento no cartão antes de cancelar um pedido pendente
- Envio do código do cadastro sem pedidos simultâneos para o mesmo celular e respeito ao cadastro desligado também no reenvio e na conclusão
- Aviso de "para você assinar" mantido enquanto a mesma pessoa ainda tem outra parte a assinar, avisos da conta anterior retirados ao mover um usuário e falhas isoladas na varredura de notificações

## [1.1.2] — 19/11/2026

### Notas da revisão

A versão 1.1.2 unifica a interface do aplicativo e do Superadmin. As duas áreas passam a ter o mesmo cabeçalho, menu lateral com grupos, abas sublinhadas, campos padronizados e barra de ações em lote no rodapé. O tema claro ou escuro e o tamanho do texto ficam guardados por navegador. Os ícones passam a ser Bootstrap Icons, e a fonte Commissioner dá lugar à fonte do sistema na web, nos e-mails e no iPhone. Nos PDFs gerados, a fonte passa a ser DejaVu Sans.

A lista de envelopes ganha o período de 15 dias e um filtro com datas de início e fim, com o último dia incluído por inteiro. Os e-mails têm ilustrações próprias para cada ação.

Não há migrações nem configurações novas. Recompile o front-end no deploy. O iPhone só recebe as mudanças num novo build do app.

### Alterações realizadas

- Unificação do layout do aplicativo e do Superadmin, com o mesmo cabeçalho, menu lateral com grupos e ícones alinhados, barra Ultramar na página atual e botão Menu para recolher e expandir a lateral
- Troca das pílulas por abas sublinhadas nas visões das listas de Envelopes, Modelos, Contatos e Usuários
- Tema claro ou escuro e quatro tamanhos de texto guardados por navegador, com os controles de aparência dentro do menu no celular
- Padronização de campos e botões, com rótulos uniformes, borda de foco com halo contínuo e listas dos seletores alinhadas ao campo
- Seleção múltipla nos filtros que mantém as opções abertas e indica a seleção parcial em Marcar todos
- Barra fixa no rodapé com a contagem e as ações em lote das linhas selecionadas
- Filtro de período personalizado na lista de envelopes, com datas digitadas ou escolhidas no calendário e o último dia incluído por inteiro no fuso de exibição
- Inclusão do período de 15 dias nos períodos prontos da lista de envelopes
- Botões Filtrar e Mais filtros em Envelopes e no Log de atividades, com escolha de pessoa e conta e confirmação em Aplicar filtros no Log
- Paginação acima da tabela e menu de reticências com as ações de cada linha
- Novo Início do app, com faixa de ações para enviar, usar modelos e escolher arquivo, documentos aguardando assinatura, atividade recente, resumo da conta e atalhos
- Dashboard do Superadmin com faixa de indicadores de uso e atalhos operacionais junto de Integrações
- Menu Clientes do Superadmin que expande Contas e Usuários conforme os módulos liberados
- Valor da fatura em Cobranças › Faturas que abre os detalhes da cobrança e as ações disponíveis
- Painel do sino na borda direita até o rodapé da janela, com título, Marcar todas como lidas e caixa ao lado de cada aviso para alternar a leitura
- Menu do perfil com foto ou iniciais e link Superadmin no rodapé do menu lateral
- Troca dos ícones Hugeicons pelos Bootstrap Icons no app, Superadmin, assinatura, e-mails e iPhone, com o glifo do WhatsApp e a marca colorida oficial no botão do Google
- Troca da fonte Commissioner pela fonte do sistema na web, nos e-mails e nos cabeçalhos do WhatsApp, sem download de arquivos de fonte
- Uso da DejaVu Sans nos PDFs gerados, incluindo trilha, comprovante, carimbo do envelope, rubricas, texto dos campos e PDFs de exemplo
- Caixas de seleção e botões de opção preenchidos no PDF desenhados com marca de verificação e ponto na cor e no tamanho do campo
- Ilustrações próprias por ação nos e-mails, como visualização, cópia, teste de envio, cobrança, cancelamento desfeito e pedido de exclusão de conta, com os ícones regerados
- Tipografia nativa com Dynamic Type e ícones Bootstrap Icons no app do iPhone
- Regeração das imagens de cabeçalho dos modelos do WhatsApp com a fonte do sistema
- Inclusão da licença dos Bootstrap Icons
- Atualização da documentação e dos catálogos de revisão com o novo visual

## [1.1.1] — 18/11/2026

### Notas da revisão

A versão 1.1.1 reorganiza o menu do Superadmin. A antiga aba Configurações › Sistema passa a ser o Dashboard, primeiro item do menu, em /superadmin/dashboard. Ele reúne o uso da VPS, a saúde dos serviços, as versões, os jobs com falha e as provas. Os endereços antigos redirecionam para ele, e os avisos do sino também levam para lá.

O item Hoje sai do menu. O logotipo, o link Superadmin do app e o "Voltar ao Superadmin" sem a tela de origem agora abrem o Dashboard. Quem não tem o módulo Sistema continua indo para o painel Hoje. WhatsApp e SMS também saem do menu e abrem pelos atalhos de Integrações, que fica destacado nessas telas.

Não há migrações nem configurações novas.

### Alterações realizadas

- Aba Configurações › Sistema transformada no Dashboard, primeiro item do menu do Superadmin, com uso da VPS, saúde dos serviços, versões, jobs com falha e provas
- Redirecionamento dos endereços antigos /superadmin/sistema e /superadmin/configuracoes/sistema para o Dashboard
- Logotipo do menu e do cabeçalho, link Superadmin do app e "Voltar ao Superadmin" sem a tela de origem levando ao Dashboard, ou ao painel Hoje para quem não tem o módulo Sistema
- Remoção do item Hoje do menu do Superadmin
- Remoção dos itens WhatsApp e SMS do menu, que passam a abrir pelos atalhos de Integrações, com o item Integrações destacado nessas telas
- Avisos do sino de versão com falha, provas com falha e jobs com falha levando ao Dashboard, com os textos atualizados
- Itens "Jobs com falha" e "Provas com falha" do painel Hoje levando ao Dashboard
- Remoção da aba Sistema de Superadmin › Configurações, que fica com Configurações gerais e Detalhes da VPS
- Atualização da documentação do Superadmin com o novo menu

## [1.1.0] — 18/11/2026

### Notas da revisão

A versão 1.1.0 permite rodar o ODSign na hospedagem compartilhada da Hostinger (modo HOSTING=shared), sem Docker nem processos permanentes. Ela também reforça a segurança e ganha medição da origem dos clientes. Sem a variável, a VPS segue igual.

Trocar o e-mail ou um celular confirmado passa a pedir a senha atual. O e-mail novo só vale após confirmação. Os links de senha e convite saem na hora. O Superadmin ganha o relatório Origem dos clientes, o programa de parceiros e o Pull remote. O envio de conversões para anúncios vem desligado.

Há cinco migrações novas. Na Hostinger, configure o cron do hPanel para o schedule:run e preencha QPDF_BINARY e similares no .env. Na VPS, rode de novo os instaladores dos agentes. Mailpit e S3 de teste saem da produção.

### Alterações realizadas

- Suporte à hospedagem compartilhada da Hostinger (modo HOSTING=shared), sem Docker nem processos permanentes, com instalador, agente de troca de versão, backup diário do banco e publicação pelo GitHub Actions
- Proteção da troca do e-mail de login e do celular confirmado com senha atual, confirmação por link no e-mail novo e bloqueio no "acessar como"
- Relatório Origem dos clientes em Superadmin › Cobranças, com funil do clique ao pagamento por fonte, campanha, página de entrada e parceiro, sem cookie
- Programa de parceiros em Superadmin › Planos › Parceiros, com link de indicação, cupom ligado e relatório mensal de comissões em CSV
- Envio de conversões ao Google Ads, à Meta e à Microsoft Ads em Superadmin › Integrações › Anúncios e conversões, desligado por padrão e com opção de oposição no perfil
- Cupom do link de contratação mantido até a conta nova e oferecido na página de pagamento
- Etapa opcional "Conte sobre você" no Primeiros passos do administrador, com ramo e como conheceu o ODSign
- Envio imediato dos links de senha, convite, recuperação de senha e confirmação de e-mail, com fila separada para tarefas demoradas e conclusão do envelope logo após a última assinatura
- Painel Código-fonte em Superadmin › Sistema com a comparação com o GitHub e o botão Pull remote
- Isolamento dos agentes do host em relação ao app e ampliação dos testes de separação entre contas
- Encerramento das sessões de um usuário pelo Superadmin e cancelamento do envio em massa restrito a quem o iniciou ou ao administrador
- Bloqueio do app para buscadores, com robots.txt próprio no domínio seguro e cabeçalhos aplicados também nos redirecionamentos de quem não entrou
- Separação do site e da central de ajuda em repositório próprio, com nova API pública (/api/public/site e contrato OpenAPI) para consumo do site
- Troca da fonte de todo o ODSign pela Commissioner no app, Superadmin, assinatura, e-mails, PDFs e app do iPhone
- Troca dos ícones do app web, dos e-mails e do app do iPhone pelo Hugeicons, todos em contorno
- Links do rodapé dos e-mails, da página de assinatura e da verificação pública levando ao site do ODSign, sem oferta
- Rodapé dos e-mails lido dos dados legais configurados no lugar do texto fixo
- Catálogo de planos do seeder alinhado ao que está à venda (Starter, Team, Business e Corporate), sem alterar valores existentes
- Conversão do LibreOffice mais rápida e repetida quando só cria o perfil, e qpdf compatível com a Hostinger, com o app dependendo apenas do proc_open
- Configurações › VPS somente para leitura na hospedagem compartilhada
- Remoção do Mailpit e do S3 de teste da produção e do encaminhamento das páginas de links de ods.li
- Fluxo de CI no GitHub Actions com testes, Pint, vue-tsc e ESLint a cada push
- Atualização de dependências de desenvolvimento com correção de segurança e .env.example completo
- Remoção de código, rotas, ícones e configurações sem uso e de arquivos pesados e de engenharia reversa do repositório
- Reorganização da documentação, com CLAUDE.md enxuto, design system próprio e pendências separadas do estado da produção

## [1.0.13] — 17/11/2026

### Notas da revisão

A 1.0.13 reorganiza o Superadmin e melhora o dia a dia das contas. O Superadmin ganha o painel Hoje, a busca global e a página Configurações › Sistema. WhatsApp e SMS ganham as abas Conexão e Envios com falha. O "acessar como" passa a pedir motivo e termina sozinho após 60 minutos.

Nos envelopes, chegam ações em lote, Lembrar, Desistir da correção, um link fixo para compartilhar e contadores no menu. A tela inicial traz Primeiros passos, e os recursos fora do plano aparecem com cadeado. O convite de usuário passa a enviar um link para criar a senha.

No deploy, rode as migrações.

### Alterações realizadas

- Painel Hoje no Superadmin, com busca global, sinais das contas, explicação de onde vem cada funcionalidade e conferência de permissões por módulo reforçada
- "Acessar como" com pedido de motivo, fim automático após 60 minutos e volta à tela de origem
- Abas Conexão e Envios com falha nas páginas de WhatsApp e SMS, com credenciais e webhook saindo de Integrações e aviso de queda na qualidade do número do WhatsApp
- Configurações › Sistema com uso da VPS, versões, ações, jobs com falha e fila de provas, que saem do Painel
- Aviso no sino à equipe quando uma prova ou um job falha de vez
- Gavetas e filtros novos em Cobranças, Cupons e Planos
- Ações em lote nos envelopes para excluir com Desfazer, restaurar e mover para pasta, além de mover pelo menu da linha
- Lembrar e Copiar link de assinatura na página do envelope, com link fixo que não invalida o do convite e fica registrado na trilha
- Desistir da correção enquanto nada foi alterado e confirmação ao selecionar Corrigir
- Contadores no menu lateral, situações dos envelopes em pílulas e indicação de quem falta assinar na lista
- Busca na lista de envelopes em qualquer data e filtro por Categoria
- Primeiros passos e aviso do plano na tela inicial, além da criação do envelope ao soltar o arquivo no Início
- Recursos fora do plano exibidos com cadeado e com o nome do plano que os inclui
- Envio direto para a assinatura quando quem envia é o primeiro a assinar e descarte do rascunho vazio ao fechar
- Lembretes ligados por padrão nos envelopes novos
- Convite de usuário com link para criar a senha, reenvio do convite e link por e-mail em "Não sabe a senha atual?", sem o administrador definir senhas
- Login com Google respeitando o padrão global para novas contas e exigindo confirmação de quem tem celular confirmado
- Código por SMS confirmado só quando ainda valeria para entrar e preservação do "Manter conectado" no reenvio
- E-mail de abertura do documento dependente só da preferência da pessoa e telas renomeadas para Preferências de notificação e Dados da empresa
- Download do original por quem já assinou e convite para conhecer o ODSign depois da assinatura
- Correção da conexão de aplicativos pelo Superadmin que é administrador de uma conta
- Padronização dos termos "excluir" e "código" nas mensagens e na central de ajuda
- Registro da versão 1.0.12 no histórico de versões

## [1.0.12] — 16/11/2026

### Notas da revisão

A 1.0.12 não traz mudanças de funcionamento. A única alteração desde a última publicação é o registro da versão 1.0.11 no histórico de versões, com a atualização do número da versão.

Para quem usa o sistema, nada muda: telas, envios, assinatura, API e painel Superadmin seguem como na 1.0.11.

Não há migração nem configuração nova, e o deploy não exige nenhum cuidado especial.

### Alterações realizadas

- Registro da versão 1.0.11 no histórico de versões, com a atualização do número da versão

## [1.0.11] — 16/11/2026

### Notas da revisão

A 1.0.11 deixa de recusar documentos reais, como o verso da CNH, na autenticação por documento pessoal. Qualquer foto da frente e do verso é aceita, sem reconhecimento pelo texto (OCR), e a forma fica disponível mesmo sem o Tesseract. A tela de assinatura não muda, e a trilha deixa de dizer "reconhecido".

Sem a funcionalidade no plano, só é possível manter ou tirar os documentos pedidos vindos de modelo ou cópia. Renomear um pedido na correção apaga os arquivos já enviados para ele. Na API, quem recebe pelo WhatsApp ou SMS dispensa o e-mail e precisa do celular.

Sem migração nem configuração nova. A Política de privacidade e o Acordo de tratamento de dados ainda citam o OCR do documento pessoal.

### Alterações realizadas

- Aceite de qualquer foto da frente e do verso na autenticação por documento pessoal, sem conferência de luz, foco, enquadramento, lado, foto repetida nem reconhecimento pelo texto (OCR), que recusava documentos reais como o verso da CNH
- Disponibilidade do documento pessoal em Preparar, no envio e na assinatura mesmo sem o reconhecimento de documentos instalado no servidor, com a tela de assinatura inalterada
- Trilha de assinaturas, comprovante e histórico sem a menção "reconhecido como documento de identificação", com o tipo de documento escolhido por quem assina
- Dispensa do e-mail na API para quem recebe pelo WhatsApp ou SMS, com o celular obrigatório nesses canais e mensagens de erro em português
- Restrição dos documentos pedidos sem a funcionalidade no plano: só é possível manter ou tirar os pedidos vindos de modelo ou cópia, sem pedir novos nem alterá-los, também no servidor
- Janela de documentos pedidos em Preparar sem a funcionalidade com aviso, sem sugestões nem Outro documento e com os campos bloqueados, e gravação da retirada do último pedido
- Exclusão dos arquivos já enviados para um documento pedido renomeado na correção, que antes passavam a valer pelo novo pedido, inclusive na trilha
- Registro no histórico da correção quando um documento pedido passa a ser obrigatório ou opcional
- Limite de 5 arquivos por documento pedido respeitado também em envios simultâneos, sem arquivo guardado quando o registro falha
- Nome com acentos preservado ao abrir ou baixar os documentos enviados por quem assina
- Atualização do contrato da API e dos artigos Endpoints da API e Fluxo de assinatura pela API
- Atualização dos artigos da central de ajuda sobre documento pessoal, forma de autenticação, documentos pedidos, correção e segurança

## [1.0.10] — 16/11/2026

### Notas da revisão

A 1.0.10 corrige falhas de segurança e estabilidade. A agenda de Contatos passa a exigir uma conta. Usuários sem conta, como o Superadmin, viam os contatos de todas as contas; agora Contatos some do menu, da busca global e de Preparar, e o acesso direto é negado. A pesquisa "0" passa a filtrar.

DOC e DOCX só entram com a conversão no plano, também na API e no app. Planilhas e apresentações deixam de ser aceitas. Falhas na conversão viram aviso no arquivo, sem erro 500. Na assinatura, duas selfies ao mesmo tempo não dão mais erro, e a rubrica pendente sempre aparece antes de concluir.

Sem migração. Integrações que enviam DOCX sem a funcionalidade no plano passam a receber erro 422. Sem GOTENBERG_URL, a conversão usa o LibreOffice do servidor.

### Alterações realizadas

- Restrição da agenda de Contatos a usuários com conta, com acesso negado, Contatos fora do menu, da busca global e de Preparar para quem não tem conta, como o Superadmin, que via os contatos de todas as contas
- Conferência da conversão de DOC e DOCX no plano também na API, que aceitava esses formatos sem a funcionalidade, com erro 422 para quem não a tem
- Validação dos arquivos pelo conteúdo e pela extensão do nome na tela, na API e no app, impedindo que um PDF renomeado para .docx seja convertido sem a funcionalidade
- Fim do aceite de planilhas e apresentações (XLS, XLSX, PPT e PPTX), com os mesmos formatos de texto oferecidos na tela e na central de ajuda
- Aviso de erro no próprio arquivo, em vez de erro 500, quando a conversão falha, o conversor está fora do ar ou o PDF não pode ser lido
- Mensagens de arquivo em português e sem nomes técnicos internos, com formato não suportado e limite de 25 MB também na API e no app
- Exclusão pela API do rascunho incompleto quando um arquivo enviado é recusado
- Conversão pelo LibreOffice do servidor quando o Gotenberg não está configurado, com tempo limite de 120 segundos, conversões simultâneas sem conflito e arquivos temporários sempre apagados
- Envio ao conversor sem o nome original do arquivo e conferência de que o resultado devolvido é de fato um PDF
- Correção do erro ao gravar duas selfies ou fotos do documento ao mesmo tempo, como no computador e no celular, que agora mantêm a última foto
- Exibição das iniciais antes de concluir quando a selfie já foi aceita e a rubrica está pendente
- Correção da pesquisa "0" na lista de Contatos e nas sugestões de Preparar, que agora filtra os resultados
- Restauração repetida de um contato sem novo registro no log de atividades
- Menção a CPF e CNPJ na mensagem de pesquisa sem resultado em Contatos e Restaurar pelo menu da linha sem voltar ao topo da página
- Atualização da documentação da API e dos artigos da central de ajuda sobre conversão de arquivos, endpoints, funcionalidades do plano e Contatos

## [1.0.9] — 15/11/2026

### Notas da revisão

A 1.0.9 amplia a assinatura e traz o envio em massa. Quem assina pode ter um papel (parte, testemunha, aprovar, homologar...), rubricar todas as páginas e enviar documentos pedidos em PDF, JPG ou PNG. A correção passa a valer também depois de assinaturas: quem já assinou fica como está, e cada mudança entra na trilha.

Em Modelos › Envios em massa, cada linha de uma planilha CSV vira um envelope, enviado em fila, com aviso no sino ao terminar. Pastas eliminadas podem ser restauradas, os Relatórios exportam CSV e os avisos do login ficam fixos no cartão.

No deploy, rode a migração nova e mantenha o worker da fila ativo. Envio em massa e documentos pedidos dependem da funcionalidade do plano.

### Alterações realizadas

- Papéis na assinatura (parte, testemunha, fiador, contratante e outros), com até três qualificações por pessoa e o texto livre em Outro
- Ações Aprovar, Homologar e Acusar recebimento, que trocam o verbo do botão, do convite e da trilha, e CPF sempre pedido à testemunha
- Rubrica de todas as páginas, confirmada na mesma janela da assinatura, com as iniciais e a data no canto inferior direito de cada página
- Documentos pedidos a quem assina, até 10 por pessoa, em PDF, JPG ou PNG de até 10 MB, com até 5 arquivos por pedido e os obrigatórios antes de assinar
- Guarda cifrada dos documentos enviados, com as fotos sem metadados, só o aceite do termo libera o envio
- Acesso aos documentos enviados só para o remetente e os administradores, nunca no acessar como, com cada abertura registrada no histórico
- Lista dos documentos enviados pelos participantes na trilha de assinaturas, com nome e SHA-256 de cada um
- Correção também depois de assinaturas, com quem já assinou travado, os documentos inalterados e nenhum pendente à frente de quem assinou
- Registro na trilha de cada mudança da correção: abertura, destinatário corrigido, incluído ou retirado, e assunto, mensagem, prazo e lembretes alterados
- Reenvio das correções sem contar de novo no limite do mês, pílula A corrigir e botão Continuar correção no topo do envelope
- Envio em massa por planilha em Modelos › Envios em massa, com um envelope por linha a partir do modelo
- Planilha de exemplo com as colunas das funções do modelo, leitura do CSV do Excel em português, até 500 linhas e 2 MB, e conferência linha a linha antes de enviar
- Envio do lote pela fila, com o limite do plano conferido antes e durante e aviso no sino ao terminar
- Acompanhamento do lote com cancelamento do que falta, anulação dos envelopes em curso, relatório em CSV e filtro do lote na lista de envelopes
- Opção de cadastrar nos contatos as pessoas da planilha do envio em massa
- Papel, rubrica e documentos pedidos também na API, com a documentação OpenAPI atualizada
- Restauração da pasta eliminada pelo Desfazer, com os envelopes de volta nela, e retorno a Todos os envelopes ao abrir uma pasta que não existe mais
- Exportação em CSV nos Relatórios, com os mesmos envelopes contados na tela
- Aviso fixo no cartão de login para tentativa expirada, conta suspensa ou Google recusado, no lugar do toast
- Simplificação de Preparar, com os documentos em lista, o campo Papel no lugar de Tipo e as opções extras do destinatário em Mais opções
- Exibição da cota de WhatsApp e SMS só quando alguém usa o canal, e lembretes e expiração resumidos numa linha
- Resumo na assinatura do que vem depois de Assinar, com os passos de documentos e CPF abertos só quando faltam
- Ajustes de layout no celular e no computador: janelas como folha, rodapés empilhados, abas roláveis, tabelas sem rolagem com o menu aberto e preferências salvas a cada mudança
- Voltar à lista pelo navegador nas páginas de detalhe do Superadmin e revisão das telas do painel
- Atualização da central de ajuda, com artigos novos sobre papel, rubrica, documentos pedidos e envio em massa, e capturas de tela refeitas

## [1.0.8] — 14/11/2026

### Notas da revisão

A 1.0.8 traz cupons de desconto e transforma Contatos em agenda da conta. Os cupons ficam em Superadmin › Planos › Cupons, com validade, limite de usos, planos e ciclos, e valem em todas as renovações. Os contatos passam a ser de toda a conta, com celular e CPF ou CNPJ, e se ligam aos destinatários em Preparar.

Os planos mostram só o que muda entre eles, e o Superadmin exibe a origem do cadastro, com a campanha UTM e o endereço de chegada. O login com o Google e as operações git do painel ficaram mais seguros, e os documentos legais passam à versão 2.9.

No deploy, rode as migrações de cupons, contatos e origem do cadastro. Antes de cada envio à Apple, renove a conta de revisão com php artisan ios:review-account.

### Alterações realizadas

- Cupons de desconto na contratação online, cadastrados em Superadmin › Planos › Cupons com validade, limite de usos, planos e ciclos
- Aplicação do cupom na página de pagamento ou pelo link ?cupom=, com o desconto valendo em todas as renovações do plano
- Aviso à equipe quando um cupom se esgota
- Transformação de Contatos em agenda da conta, compartilhada por todos os usuários, com celular, CPF ou CNPJ e só o nome obrigatório
- Ligação de cada destinatário ao contato em Preparar e opção Adicionar aos contatos, que cadastra a pessoa no envio
- Preenchimento do CPF ou CNPJ do contato com o número digitado pelo signatário na assinatura
- Busca de contatos também por celular e CPF ou CNPJ, com o número mascarado no log de atividades
- Nova apresentação dos planos no site e em Plano e cobrança, só com o que muda entre eles e a seção Incluído em todos os planos
- Destaque de usuários e WhatsApp ilimitados quando valem em todos os planos à venda, com pergunta frequente própria
- Funcionalidades de base fixas em todos os planos, sem ajuste por plano em Superadmin › Planos
- Registro da origem do cadastro, com campanha UTM e endereço de chegada, sem cookie e exibida no detalhe da conta no Superadmin
- Pedido de criação de senha no cadastro pelo Google com a confirmação vencida, em vez de criar conta com senha aleatória
- Reforço do vínculo do login com o Google, conferido de novo após a confirmação e sem erro em acessos simultâneos
- Bloqueio da entrada pelo Google quando há um login do app do iPhone pendente
- Proteção do token do GitHub no painel do Superadmin, enviado só para github.com, e conferência do remote no teste da integração
- Commit e push pelo painel um por vez e sem arquivos de ambiente, com correção do nome do branch, dos caminhos e dos conflitos de exclusão
- Atualização dos documentos legais para a versão 2.9, com a Apple como suboperadora do push, os contatos, a selfie e a origem do cadastro
- Envio das notificações push só com o tipo do aviso, sem assunto nem nomes, até o fim do aviso de 30 dias
- Comando ios:review-account, que cria ou renova a conta de demonstração para a revisão da Apple
- Ajustes no botão e no layout do app
- Atualização da central de ajuda sobre contatos, cupons, planos e capturas de tela
- Registro da primeira compilação do app iOS no GitHub Actions e atualização das pendências do app
- Agenda de publicações do Instagram e plano do canal do YouTube na documentação de marketing

## [1.0.7] — 13/11/2026

### Notas da revisão

A 1.0.7 amplia o acesso. O login ganha endereço próprio, com entrada pelo Google ou por código SMS. O Superadmin continua entrando só por e-mail. Chega o app do iPhone, com avisos de envelopes por push.

Os planos ganham desconto, dias de teste e um período grátis que suspende a conta ao fim. O cliente pode cancelar a renovação e manter o plano até o fim do período pago. O site pede consentimento de cookies, e a gravação do resultado na entrega de webhooks foi corrigida.

No deploy, rode as migrações e configure AUTH_DOMAIN e o login com Google. Revise também o Caddy e o docker-compose.

### Alterações realizadas

- Lançamento do app do iPhone, com login seguro e avisos de envelopes por notificação push
- Login em endereço próprio, com entrada pelo Google ou por código SMS e abertura da sessão do app por repasse de uso único
- Restrição do Superadmin à entrada e à recuperação de senha somente por e-mail
- Desconto percentual e dias de teste grátis nos planos
- Período grátis no plano gratuito de entrada, com suspensão da conta ao fim até a contratação de um plano
- Cancelamento da renovação pelo cliente, com o plano mantido até o fim do período pago
- Aviso de consentimento de cookies no site
- Correção da gravação do resultado na entrega de webhooks e tempo limite próprio para o envio
- Nova organização da barra lateral
- Ajustes de layout em campos, cartões, avisos e telas de envelopes e assinatura
- Atualização da central de ajuda e dos guias sobre login, planos e app do iPhone
- Padronização da grafia ODSign em serviços e scripts
- Atualização das dependências do PHP e do front-end

## [1.0.6] — 12/11/2026

### Notas da revisão

A versão 1.0.6 aplica a identidade visual v2: logotipo, favicon e ícones oficiais, botões em caixa-alta, situação em pílula, e-mails no template v1.1 e a nova trilha de assinaturas com selo. O logotipo e o favicon antes enviados no Superadmin deixam de valer.

Chegam a autenticação por selfie com documento (recurso auth_selfie, conforme o plano) e o pedido de CPF ou CNPJ antes de assinar. Os lembretes passam a contar a partir do último convite.

No deploy, rode as migrações e refaça o build do front-end. Recarregue também o Caddy, que agora encaminha /odsign e /orvya de ods.li.

### Alterações realizadas

- Nova forma de autenticação Selfie com documento, pela câmera frontal, com detecção do rosto na página e no servidor, conferência do documento ao lado, liberação conforme o plano e cada visualização da foto registrada na trilha
- Pedido de CPF ou CNPJ antes de assinar, marcado por signatário em Preparar e ligado por padrão, com conferência dos dígitos, suporte ao CNPJ alfanumérico e número completo na trilha de assinaturas
- Opção de CPF ou CNPJ e forma de autenticação por selfie na API, com o número informado na resposta e na documentação da API
- Aplicação da marca nova com logotipo, favicon com troca para Luz no modo escuro, ícones do app, manifest e theme-color no app, no site, na central de ajuda e nos e-mails
- Marca do Superadmin com o selo SUPERADMIN na barra lateral e a versão horizontal no celular, deixando de valer o logotipo e o favicon antes enviados no Superadmin
- Novo modelo A4 da trilha de assinaturas e do comprovante, com QR Code de verificação, selo de assinatura, histórico com IP em coluna própria, certificação ICP-Brasil e anexos com o SHA-256 de cada imagem
- Selo em linha no carimbo do envelope nas páginas do documento e selo nos campos de assinatura, com a fonte Museo Sans e o selo da trilha alinhado à margem direita
- Componentes da identidade visual v2: botões e campos com raio 8, cartões com raio 10, tabelas com linhas mínimas de 52 px e canto reto em alertas, marcadores da ordem de assinatura e prévia do selo
- Botões com rótulo em caixa-alta, 13 px, peso 700 e espaçamento de 0,9 px, incluindo os links Exportar CSV
- Situação do envelope em pílula: Concluído em Selo, Rascunho e Anulado em cinza e, em curso, pílula com quem falta abaixo da barra de progresso
- Layout dos e-mails no template v1.1, com Museo Sans em todo o texto, inclusive no código de verificação e no ID do documento, sem fonte externa
- Museo Sans com algarismos tabulares em hashes, IDs, IPs, séries, linha digitável e código Pix, no lugar da fonte monoespaçada
- Lembretes contados a partir do último convite, seja envio, correção ou reenvio, evitando lembrete logo após o convite e a troca do link recém-recebido
- Correção do aviso de expiração, que não é mais enviado a quem foi convidado já dentro do prazo do aviso
- Correção do convite marcado como "Corrigido:", que agora vai só para quem já tinha recebido a versão anterior
- Descarte das fotos e do CPF ou CNPJ quando o signatário é reiniciado, troca de forma de autenticação ou deixa de ter o número pedido, e duplicação do envelope com a opção mas sem o número digitado
- Cifragem dos e-mails na fila, protegendo os links pessoais de assinatura e os tokens de redefinição de senha
- E-mail de teste de Superadmin › Integrações enviado no mesmo layout dos avisos
- Encaminhamento de /odsign e /orvya de ods.li para as páginas de links
- Imagem de compartilhamento do site refeita, geradores de cabeçalhos do WhatsApp e demonstração das capturas usando a marca oficial
- Novos artigos da central de ajuda sobre selfie com documento e CPF ou CNPJ, atualização da documentação e adição do material da identidade visual v2

## [1.0.5] — 12/11/2026

### Notas da revisão

A versão 1.0.5 traz a central de notificações. Avisos de envelopes, da conta e da plataforma aparecem no sino do app e do Superadmin, com página própria e preferências por tipo. Tokens e webhooks agora ficam juntos em Configurações › API. O visual adota a fonte Museo Sans e os ícones Material Symbols no app, no site, na ajuda e nos e-mails.

A versão corrige a cobrança no Asaas: cada conta tem uma só assinatura em vigor e o próximo vencimento é atualizado. Também protege as fotos do documento pessoal e torna o armazenamento tolerante a falhas do S3.

No deploy, rode as migrações (nova tabela de notificações), reinstale as dependências do front-end e refaça o build. Mantenha o agendador ativo para a varredura e a limpeza dos avisos.

### Alterações realizadas

- Central de notificações com sino no cabeçalho do app e do Superadmin, painel lateral e página Notificações com filtros, marcação de lida e arquivamento
- Avisos de envelopes no sino: documento para você assinar, abertura, assinatura, conclusão, recusa, prazo acabando, expiração, anulação por outra pessoa e convite não entregue pelo WhatsApp ou SMS
- Avisos da conta para administradores: 80% e 100% dos envelopes do mês, cota de WhatsApp ou SMS esgotada, plano ativado, pagamento confirmado e cobrança vencida
- Avisos da plataforma para a equipe do Superadmin: nova conta, plano contratado, conta suspensa, mensagens do Fale conosco, provedor de SMS pausado, modelo de WhatsApp reprovado, certificado do selo vencendo, revisões e trocas de versão terminadas
- Preferências por tipo de aviso em Configurações › Notificações, no app e por e-mail, com o aviso de cobrança vencida sempre ligado
- Varredura de avisos a cada 5 minutos e limpeza dos avisos com mais de 90 dias, sem interromper o fluxo em caso de falha no disparo e com modo só leitura no "acessar como"
- Página Configurações › API com abas Tokens e Webhooks, reunindo os tokens que ficavam em Conta e os webhooks
- Revogação de tokens da API, registro da criação e da revogação no log de atividades e recusa de token de usuário sem conta
- Garantia de uma única assinatura em vigor por conta: a troca de plano e a ativação do pedido pago cancelam as demais, no ODSign e no Asaas
- Correção da assinatura em vigor escondida por pedido cancelado, que não era cancelada na troca de plano e seguia cobrando
- Atualização do próximo vencimento conforme as mensalidades geradas pelo Asaas, em vez de ficar no 1º vencimento
- Mesmo critério de inadimplência na suspensão e na reativação, com os dois eventos registrados no histórico da conta
- Teste de conexão do Asaas pelo endpoint documentado de dados comerciais da conta
- Seleção do plano pelo id ao editar assinatura no Superadmin, evitando pré-selecionar o plano errado quando há nomes repetidos
- Exigência do aceite do termo antes da foto do documento pessoal, limite de resolução da imagem e captura só pelo botão Tirar a foto, com novas dicas na moldura
- Bloqueio das fotos do documento pessoal no "acessar como" do Superadmin
- Remoção das fotos do documento pessoal do armazenamento quando o destinatário sai do envelope
- Validação de região, bucket e endpoint do S3 e exigência do bucket para ativar o armazenamento
- Descarte do rascunho criado pela API quando o armazenamento falha, abertura de Superadmin › Integrações mesmo com o S3 fora do ar e trilha sem visualização de foto não lida
- Continuidade dos lembretes, avisos e expirações quando a conclusão de um envelope falha no agendador
- Troca dos ícones Lucide pelos Material Symbols no app, no site e nos e-mails, com novos ícones de e-mail mais leves
- Adoção da fonte Museo Sans servida pelo próprio app em app, Superadmin, site, central de ajuda, e-mails e trilha em PDF
- Atualização das capturas de tela do site e da central de ajuda, com novos artigos sobre notificações e API
- Correção das datas dos testes de checkout pelo dia de Brasília e atualização da documentação e do material de identidade visual

## [1.0.4] — 11/11/2026

### Notas da revisão

A versão 1.0.4 não traz mudanças de funcionamento, só a atualização do número da versão.

Não há migrações nem configurações novas.

### Alterações realizadas

- Registro da versão 1.0.4 no histórico de versões, com a atualização do número da versão

## [1.0.3] — 11/11/2026

### Notas da revisão

A versão 1.0.3 elimina a etapa de campos: em Preparar, o remetente escolhe a forma de autenticação de cada signatário (link, assinatura manuscrita, token por e-mail, SMS ou WhatsApp, ou documento pessoal fotografado com OCR local). O PDF final recebe a trilha de assinaturas, assinada com o certificado ICP-Brasil quando o selo está ativo.

A contratação ganha página de pagamento própria, com cartão, Pix e boleto. Chegam ainda links curtos em ods.li, telas adaptadas ao celular, a referência interativa da API v1 e o acordo de tratamento de dados (DPA).

No deploy, rode as migrações, reconstrua a imagem Docker (OCR) e configure o domínio ods.li e os dados LEGAL_* no .env.

### Alterações realizadas

- Forma de autenticação por signatário em Preparar, no lugar da etapa de campos: link pessoal, assinatura manuscrita, token por e-mail, SMS ou WhatsApp, ou documento pessoal
- Botão "Enviar para assinatura" no topo de Preparar, que salva e envia na mesma ação, e links antigos da tela de campos levados de volta a Preparar
- Documento pessoal fotografado pela câmera do navegador, frente e verso, com OCR local e QR Code para continuar no celular
- Fotos do documento pessoal guardadas cifradas e visíveis só para o remetente e os administradores, com cada visualização registrada na trilha
- Trilha de assinaturas anexada ao fim do PDF final, assinado com o certificado ICP-Brasil da operadora quando o selo está ativo
- Novos downloads do envelope concluído (documento assinado, original e trilha completa em ZIP), também na API e na assinatura pública
- Exibição do documento assinado na própria página de assinatura após a conclusão, com links dos Termos e da Política de privacidade no termo de uso
- Página de pagamento própria com cartão, Pix (QR Code) e boleto (linha digitável), com o cartão enviado direto ao Asaas sem ser guardado
- Cartão sem resposta do Asaas deixa o pedido aguardando conferência, sem risco de cobrança dupla, e várias recusas seguidas pausam novas tentativas no cartão
- Recebido no mês de Superadmin › Cobranças calculado no fuso de exibição
- Links curtos no domínio ods.li para assinatura e verificação, usados no SMS e no certificado
- Verificação pública com aceite do código curto e sem falha quando o carimbo do tempo está indisponível
- Reforço da segurança do selo: sem busca de intermediárias pelo AIA, cadeia de tamanho limitado, PFX tratado como sensível e sem erro 500 no envio do certificado
- Opção de exibir a marca ICP-Brasil nos PDFs, desligada por padrão, e aviso para ativar a integração do selo após instalar o certificado
- Correção do bloqueio que prendia a nova tentativa de prova e o teste da FreeTSA
- Correções no SMS: resposta inesperada da SMS Mais não gera novo envio, webhook da Comtele restrito aos SMS dela, token do webhook trocável no painel e código sempre em até 160 caracteres
- Adaptação do app e do Superadmin ao celular, com menu lateral recolhível, busca no cabeçalho e tabelas sem rolagem lateral, e visualização de PDF compatível com Safari/iOS
- Referência interativa da API v1 com console de testes e contrato OpenAPI em JSON/YAML para Postman e geradores de SDK
- API com suporte a forma de autenticação, mensagens de erro mais claras e novos guias de integração
- Documentos legais com razão social e CNPJ no rodapé, encarregado nos Termos e na Política de privacidade, novo acordo de tratamento de dados (DPA) e assunto de privacidade no Fale conosco
- Atualização da central de ajuda, do site e da documentação para o novo fluxo, com artigos sobre forma de autenticação, token e documento pessoal, remoção dos artigos sobre campos e capturas de tela refeitas

## [1.0.2] — 11/11/2026

### Notas da revisão

A versão 1.0.2 adiciona o SMS da plataforma (SMS Mais, com Comtele de reserva) para códigos de verificação, envio ao destinatário e lembretes de cobrança. Também traz o cadastro público "Experimente grátis" com confirmação por SMS. A contratação de planos passa a ser online em Plano e cobrança, e o plano só muda após o pagamento.

Envelopes concluídos ganham carimbo do tempo FreeTSA e selo eletrônico ICP-Brasil, conferidos na verificação pública. Com provas emitidas, o download completo vira ZIP. Chegam ainda o site público, a central de ajuda, o novo layout dos e-mails e o catálogo de planos, sem limite de armazenamento e com cota de SMS.

No deploy, rode as migrações, configure os domínios do site e da ajuda, mantenha o agendador ativo e use o MySQL com backup.

### Alterações realizadas

- SMS da plataforma com SMS Mais como provedor principal e Comtele como reserva automática, usada só quando o principal com certeza não aceitou o envio
- Painel Superadmin › SMS com ordem e ativação dos provedores, pausa automática com "Retomar agora", saldos, credenciais, webhooks, textos de cada ação e histórico de envios
- Códigos por SMS na confirmação do celular, na recuperação de senha e na assinatura, com escolha do canal quando WhatsApp e SMS estão disponíveis
- SMS como forma de envio ao destinatário, também pela API, com cota mensal de SMS por plano e por conta
- Cadastro público "Experimente grátis" em três etapas, com a conta criada só após a confirmação do celular por código SMS e acesso pelo login
- Configuração e prévia das etapas do cadastro em Superadmin › Configurações gerais, junto com os links do rodapé dos e-mails
- Contratação online em Configurações › Plano e cobrança, com pedido pendente e plano alterado somente após a confirmação do pagamento
- Lembretes de cobrança por SMS antes do vencimento e em atraso, configuráveis em Superadmin › Cobranças
- Carimbo do tempo FreeTSA (RFC 3161) no contrato final e selo eletrônico ICP-Brasil (PAdES) no certificado de conclusão dos envelopes concluídos
- Envio, validação, substituição e remoção do certificado de selo (.pfx/.p12, selo eletrônico SE-S ou e-CNPJ A1) e teste da FreeTSA em Superadmin › Integrações
- Download combinado em ZIP quando há provas emitidas, com download do carimbo e do pacote também na API e na assinatura pública
- Reprocessamento do carimbo do tempo ou do selo quando a emissão falhar ou ficar pendente
- Verificação pública passa a conferir o carimbo do tempo e o selo eletrônico
- Correção da sobrescrita do PDF final em conclusões simultâneas, com o SHA-256 no caminho do arquivo
- Site público em odsign.com.br com recursos, soluções, preços de Superadmin › Planos, segurança, integrações, perguntas frequentes, Fale conosco e páginas legais
- Central de ajuda em docs.odsign.com.br com artigos por categoria, capturas de tela e busca instantânea
- Catálogo de planos de lançamento, sem limite de armazenamento e com nova cota de SMS
- Campos do site nos planos (exibição pública, ordem, selo, descrição, destaques e texto do botão) e vínculo do plano anual ao mensal correspondente
- Novo layout único dos e-mails conforme a identidade visual, com ícones, detalhes e rodapé com links configuráveis
- Mensagens de WhatsApp e SMS reduzidas ao essencial: códigos, convite (também no reenvio e na correção), até 3 lembretes (o aviso de expiração sai como lembrete) e documento concluído só para quem não tem e-mail; recusa, anulação, expiração, cópia e os avisos ao remetente ficam só no e-mail, e quem recebe por e-mail não recebe mais o convite também no WhatsApp
- Revisão pela IA para as funções novas: FreeTSA e Selo ICP-Brasil em Integrações (a aba SMS Mais usa a revisão do SMS) e a aba Outros módulos em Funcionalidades, com Provas do envelope, Site e central de ajuda, Cadastro público e Contratação online
- Webhook do WhatsApp mais robusto, sem que campos inesperados derrubem os demais status do lote
- Correção da contagem da cota de WhatsApp e aviso na escolha do número quando a integração está desligada
- Sitemap e robots.txt próprios para o site, a central de ajuda e o app, sem indexação das telas logadas
- Stack de produção com MySQL, healthcheck e scripts de backup do banco
- Testes executados sempre em SQLite em memória
- Atualização da documentação de integrações, site e ajuda, backup e estratégia comercial

## [Não lançado]

### Alterações realizadas

- SMS da plataforma pela API da Comtele (Painel Novo e Antigo), exclusivo do Superadmin: conexão em Integrações › SMS, painel Superadmin › SMS (saldo, rota de envio, texto de cada ação, histórico de entregas e respostas) e webhook de status e respostas protegido por token na URL
- Cadastro público "Experimente grátis" (`/cadastro`) no padrão do trial do DocuSign: e-mail, dados e código de 6 dígitos por SMS; a conta só é criada e o acesso só é liberado depois da confirmação do celular; configuração e pré-visualização em Configurações gerais
- SMS como forma de envio do destinatário (com código por SMS para abrir o documento) e cota mensal de SMS por plano e por conta
- Confirmação do celular e recuperação de senha também por SMS, com escolha do canal quando WhatsApp e SMS estão prontos
- Lembretes de cobrança por SMS antes do vencimento (exceto assinaturas no cartão de crédito) e em atraso, configuráveis em Cobranças › Lembretes por SMS
- Mensagens de SMS adaptadas dos modelos do WhatsApp, com remoção de acentos e contagem de partes como a operadora cobra
- SMS Mais como provedor principal do SMS da plataforma e Comtele como reserva automática: a reserva só envia quando a SMS Mais com certeza não aceitou (fora do ar, credencial recusada, sem saldo ou texto acima de 160 caracteres sem SMS longo), e um SMS sem confirmação nunca é reenviado por outro provedor, mas conferido pela consulta da situação
- Superadmin › SMS com os dois provedores: ordem de envio, ligar e desligar, pausa automática com "Retomar agora", saldos, credenciais e webhooks na própria tela, e histórico com o provedor, a reserva, as tentativas e a consulta da situação
- Webhook de entrega da SMS Mais e sincronização de hora em hora dos saldos, das situações sem webhook e das respostas
- Correção: a fila de SMS passa a ler as credenciais na hora do envio (antes guardava as da inicialização e falhava com a rota da Comtele recém-escolhida) e o indicador "SMS no mês" volta a contar os envios

## [1.0.1] — 10/11/2026

### Notas da revisão

A versão 1.0.1 reorganiza o Superadmin em Clientes, Equipe, Configurações e Painel. Ela também adiciona o WhatsApp da plataforma para convites, lembretes e códigos de verificação, integração com o GitHub, foto de perfil, busca global e marca personalizável.

Ver e baixar envelopes segue a regra da listagem. Contatos ganham ordenação e ações em lote com desfazer, e os e-mails ficam em português com versão texto. Cobranças no Asaas, webhooks de saída e armazenamento de documentos ficaram mais seguros contra falhas.

No deploy, defina APP_DISPLAY_TIMEZONE, configure a Cloud API da Meta e mantenha o agendador ativo para refazer conclusões de envelopes de hora em hora.

### Alterações realizadas

- Reorganização do Superadmin em Clientes, Equipe, Configurações e Painel, com contas e usuários unificados em Clientes e a página Sistema integrada ao Painel
- WhatsApp da plataforma (Cloud API da Meta) para convites, lembretes, código de assinatura, recuperação de senha e confirmação de celular
- Cota mensal de WhatsApp por plano e gestão de modelos e ações de mensagem pelo Superadmin
- Restrição de acesso a envelopes: ver, copiar e baixar seguem a mesma regra de visibilidade da listagem
- Cobrança pelo Asaas idempotente, com mapeamento de eventos e status, sem alterações locais quando o Asaas recusa e com mensagens de erro claras
- Indicadores financeiros no painel do Superadmin
- Tratamento de falhas no armazenamento de documentos sem deixar registros apontando para arquivos não gravados
- Nova tentativa automática, de hora em hora, da conclusão de envelopes que falharem
- Webhooks de saída mais seguros, com bloqueio de endereços internos, sem seguir redirecionamentos e sem reenvio de entregas concluídas
- Receptor interno para testar a integração de webhooks
- Revisão de módulos com IA via servidor MCP próprio
- Troca de versão do sistema pelo painel, executada por agentes no host
- Integração com o GitHub e monitoramento de recursos da VPS
- Foto de perfil, busca global e marca personalizável
- Ordenação por coluna e ações em lote com desfazer na lista de contatos
- E-mails de notificação com versão em texto, layout e rodapé em português e proteção dos textos informados por usuários
- Exibição de datas em telas, e-mails, CSV e PDF no fuso configurado em APP_DISPLAY_TIMEZONE, com o banco mantido em UTC
- Aplicação da paleta oficial de cores e padronização de foco, cursor e tooltips
- Novos componentes de interface reutilizáveis: tabela, filtros, cabeçalho de página e avatar de ícone
- Atualização da navegação, layouts e rotas da aplicação
- Atualização da documentação de integrações

## Antes das versões numeradas (10 a 17/11/2026)

Trazido de `docs/pendencias.md` em 18/11/2026: o que estava pronto e verificado e as pendências resolvidas desde então.

### Pronto e verificado

| Item | Como foi verificado |
|---|---|
| Identidade visual v2 (12/11/2026, branch `identidade-visual-v2`): logotipo, favicon, ícones e manifest; Museo 500 tabular nos dados técnicos; componentes (botões, campos, pílulas, cartões, tabelas, canto reto); e-mail v1.1; trilha e comprovante no modelo A4 com o selo novo; carimbo e selo dos campos na TCPDF; marca do Superadmin | testes, vue-tsc, eslint, pint; telas na demo isolada (computador e 390 px); e-mails renderizados; trilha de um envelope de teste (`TrailSampleTest`) comparada página a página com `odsign-trilha-exemplo.pdf` |
| Etapa 1 — 9 documentos + evidências mascaradas (`docs/engenharia-reversa`) | `node scripts/sanitize-evidence.mjs --check` OK |
| Instalação única `/instalar` (404 depois) | teste automatizado + navegador |
| Senha `123456` aceita / 5 caracteres recusada; limite de tentativas no login | teste automatizado |
| Envelope completo: upload PDF → destinatários com ordem → editor (arrastar/redimensionar, autosave) → envio → convite por e-mail → assinatura pelo link sem login (consentimento, adoção estilo/desenho/upload) → PDF final com campos, carimbo de ID e assinaturas → certificado com IP, data/hora, e-mail, SHA-256 → verificação pública por hash | teste automatizado **e** execução real no navegador (Mailpit) |
| Reenviar, anular (motivo), recusar, código de acesso, correção, cópia, modelos (criar/usar), lixeira com Desfazer, pastas, busca/filtros/ordenação/paginação/lote, CSV | testes automatizados (parte) + telas; código de acesso revisado em 11/11/2026 (bloqueio de 15 min após 5 erros por destinatário, novo código exigido quando o remetente troca, confirmação na trilha e no comprovante): `tests/Feature/AccessCodeTest.php`, ver `docs/modulos/access-code.md` |
| Lembretes e expiração (comando agendado) | teste automatizado |
| Multi-tenant (escopo por conta antes do binding) | teste de isolamento |
| Superadmin: painel, contas, usuários (acessar como / voltar), planos, cobranças (local + webhook Asaas + suspensão automática), funcionalidades (usuário > conta > plano > global, backend e frontend), integrações (cifradas/mascaradas), sistema (ações predefinidas), log de atividades | testes automatizados + renderização das 22 telas sem erro |
| API REST própria `/api/v1` com token | teste automatizado |
| Superadmin > Configurações (gerais + Detalhes da VPS com nome do host/DNS editáveis via agente de host) | `tests/Feature/SuperadminSettingsTest.php`; agente testado em simulação (`HOST_AGENT_DRY_RUN`) — **falta instalar o agente na VPS e testar de verdade** |
| Foto de perfil (Meu perfil: clicar no avatar envia/troca, (x) remove; recorte 256×256 JPEG sem EXIF; visível à mesma conta e superadmins) usada em todos os avatares de usuário e no menu do cabeçalho (app e superadmin) | `tests/Feature/AvatarTest.php` |
| WhatsApp da plataforma (Cloud API da Meta, só Superadmin): conexão, números, modelos (criar/editar/excluir/sincronizar/recomendados), modelo de cada ação (com associação automática pelo texto), webhook assinado, confirmação obrigatória do celular, recuperação de senha e código do signatário pelo WhatsApp, convite/lembrete/concluído (só o essencial desde 11/11/2026: sem avisos ao remetente, recusa, anulação, expiração e cópia; só para a forma de envio WhatsApp), cota por plano | `tests/Feature/WhatsAppIntegrationTest.php` (Http simulado) + conexão real analisada (conta Orvya Digital: 12 ações ligadas a modelos aprovados) — **falta**: modelo para as ações de código e envio real de ponta a ponta; excluir na Meta, se quiser, os modelos que ficaram sem ação (reenvio, cópia, recusa, anulação, expiração, `odsign_expiracao` e os do remetente; a tela Modelos mostra "nenhuma ação") (ver `docs/integracoes/whatsapp.md`) |
| SMS da plataforma (só Superadmin; **SMS Mais principal e Comtele de reserva automática** desde 11/11/2026, sem reenvio por outro provedor quando não há confirmação): conexão (Painel Novo ou Antigo), saldo e rotas, texto de cada ação (adaptado do WhatsApp), webhook de status e respostas com token na URL, histórico com código e link mascarados; cadastro público `/cadastro` no padrão do trial do DocuSign (e-mail → dados → código por SMS; conta criada só depois do código); forma de envio SMS com cota por plano (`max_sms_month`) e código do signatário por SMS; confirmação do celular e recuperação de senha também por SMS; lembretes de cobrança por SMS antes do vencimento (exceto cartão) e em atraso | `tests/Feature/SmsIntegrationTest.php` e `SmsProvidersTest.php` (Http simulado), migração aplicada em produção (10/11/2026 22:09, dump antes em `/root/odsign-backups/pre-sms-20261110-2209.sql.gz`) e assets publicados ; colunas `provider`/`attempts` em produção (11/11/2026 01:26, dump antes em `/root/odsign-backups/odsign-20261111-012648-before-smsmais.sql`) — **falta**: token real da SMS Mais (homologação e produção) e webhook no painel dela, chave real da Comtele, rota, webhook no portal e ligar o cadastro público (ver `docs/integracoes/sms.md`) |
| Site público `odsign.com.br` (início, recursos, soluções, planos com comparativo, segurança, integrações, perguntas frequentes, contato, sobre, termos, privacidade, sitemap/robots/Open Graph/JSON-LD) e central de ajuda `docs.odsign.com.br` (75 artigos em 11 categorias, busca, navegação hierárquica, índice, relacionados, capturas reais com dados de demonstração); planos ligados ao Superadmin (campos "Site e contratação"), **anual como seleção inicial** e economia calculada; contratação online (`/contratar` → Configurações › Plano e cobrança → Asaas, plano ativado ao pagar); HTTPS pelo Caddy (11/11/2026) | `tests/Feature/SiteTest.php` e `CheckoutTest.php` (Asaas simulado, integridade de todos os artigos), páginas conferidas em 1440 e 390 px sem rolagem horizontal nem erro de console, certificados emitidos; ver `docs/site-e-ajuda.md` |
| Carimbo do tempo FreeTSA (RFC 3161) no contrato final e selo eletrônico ICP-Brasil (SE-S ou e-CNPJ A1, PAdES AD-RB v1.3) no documento assinado e no comprovante (11/11/2026): Superadmin › Integrações (FreeTSA e Selo ICP-Brasil, upload multipart do .pfx/.p12 com cofre próprio), fila com limite de 1/s e tentativas crescentes, estados e Reprocessar na página do envelope, ZIP no lugar do PDF combinado, verificação pública separando hash, carimbo e selo | `tests/Feature/Proofs/*` (PKI fictícia `DevPki`) + demonstração com a FreeTSA real (`FREETSA_LIVE=1`, `.tsr` validado pelo `openssl ts -verify` com os certificados oficiais) + e-CNPJ A1 da Orvya Digital instalado em produção (11/11/2026, válido até 15/10/2027), um comprovante já selado e a assinatura do documento conferida com o certificado real (cadeia v5 e LCR válidas) — **falta**: conferir o "Aprovado" no VALIDAR do ITI com o documento assinado de um envelope concluído; ver `docs/integracoes/selo-icp-brasil.md` |
| Forma de autenticação e envio sem campos (11/11/2026): Preparar com "Forma de envio" (e-mail, WhatsApp, SMS) e "Forma de autenticação" lado a lado (assinatura manuscrita desenhada, token por SMS, token pelo WhatsApp, documento pessoal), botão "Enviar para assinatura" no topo (salva e envia; a tela de campos saiu do fluxo), folha de assinaturas anexada ao fim do PDF final (coberta pelo SHA-256, carimbo e verificação), comprovante com a forma e as evidências; documento pessoal no padrão do DocuSign ID Verification (câmera só dentro da página, sem galeria nem app de câmera, moldura do cartão, análise ao vivo de bordas/foco/luz/reflexo, captura automática (depois trocada pelo botão "Tirar a foto": hoje a foto nunca sai sozinha), frente e verso, "Continuar no celular" por QR Code) com reconhecimento no próprio servidor (Tesseract `por`, marcadores oficiais, MRZ, lado, foto repetida), fotos cifradas vistas só pelo remetente/admin | `tests/Feature/AuthMethodTest.php` (12 testes; OCR e SMS simulados), calibração do OCR com frentes e versos sintéticos de CNH, RG e CIN (todos reconhecidos com o lado certo, inclusive de cabeça para baixo e desfocados; contrato, cartão de crédito e imagem vazia recusados) e fluxo de ponta a ponta na demonstração isolada com câmera simulada (frente e verso capturados sozinhos, reconhecidos e assinatura concluída), migração aplicada em produção (dump antes em `/root/odsign-backups/pre-auth-method-20261111-1431.sql.gz`), imagem `odsign-php:1.0.2` recriada com `tesseract-ocr`/`tesseract-ocr-por` |
| Trilha de assinaturas no layout da Clicksign e três downloads (11/11/2026): o documento assinado leva no fim a trilha (cabeçalho com logo e fuso, documento, envelope e hash do original, Assinaturas com a assinatura desenhada ou o selo, Log com a linha do tempo, forma de autenticação e IP de cada ação, validade jurídica e Anexos com as fotos do documento pessoal) e cada página do documento tem o carimbo do ID no rodapé; na conclusão, "Documento assinado" (documento + trilha), "Documento original" e "Trilha completa (.zip)"; o comprovante (só no ZIP) usa o mesmo layout com as provas e caiu de ~1,6 MB para ~190 KB (fontes em subconjunto) | `tests/Feature/AuthMethodTest.php` (14 testes, inclusive os três downloads e os envelopes antigos) e fluxo na demonstração isolada (documento pessoal com câmera simulada, PDF baixado rasterizado com a página Anexos) |
| Assinatura digital ICP-Brasil do documento assinado e marca ICP-Brasil (11/11/2026): com o Selo ICP-Brasil ativo, o documento assinado (documento + trilha) é assinado com o certificado da operadora na conclusão, como última operação antes do SHA-256 (carimbo e verificação cobrem o arquivo já assinado), e o bloco de validade da trilha diz "Documento assinado digitalmente com certificado ICP-Brasil" com razão social, CNPJ e AC; a logo oficial do ITI (vertical, sem alterações) só aparece com a opção "Mostrar a marca ICP-Brasil nos PDFs assinados com o certificado" (desligada por padrão; ligada em produção em 11/11/2026) e nunca com credencial de desenvolvimento; se a assinatura falhar, o envelope conclui sem ela e a trilha diz só "eletronicamente" | `tests/Feature/Proofs/DocumentIcpSealTest.php` (4 testes) e assinatura conferida em produção com o e-CNPJ A1 real (geração ~2,2 s, assinatura ~0,4 s, bytes anteriores intactos) |
| Responsividade para celular (12/11/2026): Superadmin com menu lateral recolhível (antes a barra fixa ocupava 256 px), busca global no celular, rodapé e avisos que quebram linha, grades com uma coluna na base, indicadores em duas colunas, tabelas principais (envelopes, modelos, contatos, usuários, contas, usuários clientes, cobranças, assinaturas, equipe, planos, log de atividades, modelos e ações do WhatsApp, ações do SMS) com colunas secundárias escondidas e o essencial sob o nome, e modais/gavetas/cartões com espaçamento menor | auditoria automática a 390 px na demonstração isolada (Playwright): 72 telas e abas do app e do Superadmin sem rolagem lateral e sem coluna de texto espremida; conferência visual por capturas no celular e no desktop (1440 px, sem mudança). Só front (build publicado) |
| Central de notificações (12/11/2026): sino no cabeçalho do app e do Superadmin com contador de novas ("9+", zera ao abrir), painel lateral encostado à direita abaixo do cabeçalho (abas Todas e Não lidas, marcar lida/não lida pela bolinha, arquivar com Desfazer, "Marcar todas como lidas"), página Notificações (Todas, Não lidas, Arquivadas, filtro de categoria, "Arquivar lidas"), Configurações › Notificações (no app e por e-mail, avisos obrigatórios), título da aba com o contador, consulta a cada minuto; 25 tipos em 4 categorias (para você, envelopes enviados, conta e plano, plataforma), com agrupamento e avisos resolvidos sozinhos; expiração agora avisa o remetente; varredura de convites pelo WhatsApp/SMS que não chegaram | `tests/Feature/NotificationCenterTest.php` (14 testes) e conferência visual na demonstração isolada (1440 e 390 px, app e Superadmin, avisos gerados pelos fluxos do `DocsDemoSeeder`); migração aplicada em produção (dump antes em `/root/odsign-backups/pre-notifications-20261112-1136.sql.gz`), assets publicados e fila/agendador reiniciados. Possíveis próximos passos (decisão de produto): notificação do navegador (push) e resumo diário por e-mail; ver `docs/modulos/central-de-notificacoes.md` |
| Configurações › API (12/11/2026): item **API** no menu de Configurações (administradores), no lugar de Webhooks, com as abas **Tokens** e **Webhooks** (`?tab=webhooks`; o antigo `/configuracoes/webhooks` redireciona); os tokens saíram de Configurações › Conta e ganharam janela de criação, aviso com **Copiar**, Último uso ("Nunca usado") e **Revogar** (na hora, sem Desfazer; criar e revogar entram no log de atividades); quadros **Como conectar** (endereço da API e cabeçalho) e **Como funciona** (cabeçalhos, tempo limite e tentativas) com links para a ajuda; eventos do webhook agrupados com a descrição da referência; a API passou a exigir conta (usuário sem conta: 403 na página e 401 no token; antes, um token de Superadmin sem conta alcançaria todas as contas) | `tests/Feature/ApiTokenSettingsTest.php` (5 testes) e `OutboundWebhookTest.php` (rotas novas e endereço antigo); conferência na demonstração isolada a 1440, 1024 e 390 px (criar, copiar, revogar, estado vazio, gaveta, Testar, remetente sem o item, sem erro de console); capturas `api`, `webhooks` e `conta` refeitas; 12 artigos da ajuda e o contrato OpenAPI atualizados; build publicado |
| CPF ou CNPJ antes de assinar e selfie com documento (12/11/2026), depois de pesquisar Clicksign, ZapSign, D4Sign e Autentique: em Preparar, cada signatário tem **Pedir CPF ou CNPJ antes de assinar** (marcado por padrão; na API `require_tax_id`, padrão desligado); ao clicar em **Assinar**, a janela **Digite seu CPF** (teclado de números, pontuação automática, conferência dos dígitos na hora, CNPJ a partir do 12º número e botão para o CNPJ com letras, alfanumérico desde julho de 2026) vem antes da forma de autenticação; o número completo vai para **Assinaturas** na trilha e para a tela do envelope, mascarado no Log, nunca na verificação pública. Nova forma **Selfie com documento** (`auth_selfie`): câmera frontal com a oval do rosto e o retângulo do documento ao lado, imagem espelhada e foto sem espelhar, orientação ao vivo pelo detector de rosto pico em JavaScript (aproxime, afaste, centralize, luz atrás, mostre o documento, reflexo, segure firme), molduras verdes e disparo só pelo botão; o servidor (porte do pico em PHP, mesma cascata) confere o rosto (tamanho, luz, nitidez) e o documento ao lado (bordas do cartão, foto do titular ou texto oficial pelo OCR, quando lê) e guarda a selfie cifrada em `identity_documents` (`side = selfie`), nos Anexos da trilha e em **Ver selfie**; reaproveita a câmera, os erros, o "Continuar no celular" e as regras de privacidade do documento pessoal | `tests/Feature/TaxIdAndSelfieTest.php` (11 testes, selfies desenhadas com GD que o detector reconhece) e a suíte completa; conferência na demonstração isolada com câmera falsa no Chromium a 390 × 844 e 1440 × 900 (CPF vazio, inválido e conferido, CNPJ com letras, introdução, "Aproxime o celular do rosto", "Segure o documento na moldura ao lado do rosto", recusa sem documento, "Tudo certo", selfie aceita, assinatura concluída, trilha com o CPF e a página Anexos, Preparar com a opção, detalhes do envelope com o CPF e **Ver selfie**); migração aplicada em produção (dump antes em `/root/odsign-backups/pre-tax-id-selfie-20261112-1506.sql.gz`). Ajuste depois do primeiro teste real no iPhone (12/11/2026, mesmo dia): câmera frontal em 4:3 com o quadro inteiro na tela, oval maior com folga do lado de fora, rosto aceito até 1,25 vez a oval (antes 1,08, o que obrigava a esticar o braço), documento reconhecido também pela foto do titular e por bordas um pouco para dentro da moldura, e **Abrir a câmera** logo abaixo da escolha do documento (selfie e documento pessoal); conferido com câmera falsa em 4:3, 16:9 e no computador. Detalhes: `docs/modulos/auth-selfie.md` e `docs/modulos/auth-document.md`. Falta (decisão de produto): calibrar os limites da selfie com fotos reais (log "Documento pessoal recusado na assinatura."), capturas da ajuda para as telas novas, CPF esperado informado pelo remetente (conferir com o digitado, como na Autentique), consulta à Receita Federal e prova de vida/comparação facial (serviço pago de terceiros) |
| Aviso e **Preferências de cookies** no site e na central de ajuda (13/11/2026): lista única em `config('site.cookies')` (`App\Support\SiteCookies`); hoje só necessários: o aviso informa, sem pedir consentimento; categoria opcional pede consentimento com aceitar e recusar lado a lado; documentos legais 2.4 (a tabela de cookies na seção 8) | `SiteCookiesTest` (4); suíte completa com 512 testes (511 passando e 1 ignorado), vue-tsc, eslint e pint; conferência na demonstração isolada com os domínios do site e da central (aviso e Preferências de cookies, 390 px). Falta, ao usar um cookie opcional, a prova do consentimento no servidor |
| Site e central de ajuda com as fontes do app e aviso de cookies centralizado (13/11/2026, a seu pedido): Inter no texto e Outfit nos títulos, destaques e preços (600), como no app (`site.css` importa os mesmos `@fontsource`; `.s-display`, `.s-h1`, `.s-h2` e `.s-h3` em Outfit 600; preços com `font-display font-semibold`); a Museo segue nos e-mails e na trilha em PDF, e o `site.css` continua importando `fonts.css` só para o Vite publicar os arquivos que os e-mails usam (nenhuma regra do site usa a família, e o navegador não a baixa); o aviso de cookies virou uma janela centralizada em nanquim, com o logotipo negativo, sobre a página escurecida a 20% (Esc vale como Entendi com só necessários; fechar as Preferências sem escolher traz o aviso de volta) | `SiteCookiesTest` e `SiteTest`; suíte completa com 512 testes (511 passando e 1 ignorado), vue-tsc, eslint e pint; conferência na demonstração isolada (1366 e 390 px) e em produção num navegador (aviso centralizado, Outfit 600 nos títulos, Inter 400 no texto, só Inter e Outfit baixadas; `Vite::asset` da Museo para os e-mails ainda resolve) |
| Menu lateral recolhido e ajustes de interface (13/11/2026): o menu do app e o do Superadmin recolhem para só os ícones no computador (`useSidebar`, escolha guardada no navegador, dica à direita em cada ícone; ícones `PanelLeftClose`/`PanelLeftOpen` no mapa); botões com o rótulo em 500; painel do sino descendo de trás do cabeçalho, com as abas e os botões na mesma linha e sem o título; `http()` manda o token do cookie `XSRF-TOKEN` (o da página ficava velho depois de sair e entrar sem recarregar e dava 419 nos navegadores sem `Sec-Fetch-Site`, como o Safari antes do 16.4) | conferência na demonstração isolada (menu 256 → 72 px e mantido ao navegar, dica, gaveta do celular sem mudança e sem rolagem lateral; envio com `X-XSRF-TOKEN` passando depois de sair e entrar, e o token antigo da página recusado sem `Sec-Fetch-Site`); build publicado |
| Tipografia do app (13/11/2026): Outfit nos títulos, destaques e números grandes (600 em display e títulos, 500 em subtítulos) e Inter no texto, na interface e nos dados (400 no corpo, 500 em rótulos e legendas, algarismos tabulares), pelo build (`@fontsource/inter` e `@fontsource/outfit`, SIL OFL); botões com o rótulo em 14 px, 500, sem caixa-alta nem espaçamento extra. Site, central de ajuda, e-mails e trilha em PDF seguem na Museo Sans | conferência na demonstração isolada a 1366 e 390 px (Outfit 600 nos títulos, Inter nos textos, algarismos tabulares, sem rolagem lateral e sem a Museo carregada no app); build publicado |
| Logotipo inteiro na trilha em PDF (13/11/2026, a seu pedido): o símbolo saía cortado no cabeçalho, nos selos, no rodapé e na certificação (e o pingo do "i" do logotipo também), porque a php-svg-lib do DomPDF (1.0.2, a mais nova, e o `master`) descarta o arco com dx = −dy; `Trail::svg` passa os caminhos por `App\Support\SvgPath`, que troca os arcos pelas curvas de Bézier que a própria biblioteca desenharia, sem mexer nos arquivos oficiais de `public/brand`. O carimbo e o selo dos campos, desenhados pela TCPDF, já saíam certos. Envelopes concluídos antes guardam o PDF como foi assinado (o SHA-256 e as provas valem para aqueles bytes) | `SvgPathTest` (3, um pelo desenhador da própria php-svg-lib); trilha de exemplo (`TrailSampleTest`) rasterizada a 600 dpi antes e depois (cabeçalho, selos, rodapé, certificação e o "i"); suíte completa, vue-tsc, eslint e pint |
| Organização e facilidade de uso do app e do Superadmin (17/11/2026, a seu pedido, a partir da análise com 10 concorrentes e referências de back-office): **falhas corrigidas**: o "Assinar" do app trocava o link e o do convite parava de abrir (agora o link para compartilhar, `Recipient::shareToken`, também no iPhone); qualquer membro da equipe do Superadmin se dava módulos por Funcionalidades (e um ajuste de conta dava a Equipe a todos da conta), sem log; a busca da lista presa a 6 meses; o 2º signatário em paralelo sem "Assinar" e o botão da linha com ações de quem não pode; Corrigir, pagar e cancelar cobrança sem confirmação; 23 ações do log sem rótulo. **App**: menu curto com as situações em pílulas (`UiPills`) e os contadores (`envelopeCounts`); botão de recolher o menu no topo, só com o ícone (recolhido, o de expandir no cabeçalho, antes da busca, como no Superadmin); "1 de 3 · Falta Ana e mais 1"; na página do envelope, Lembrar e **Copiar link de assinatura** por pessoa, Desistir da correção, recusado/expirado com Enviar de novo; Início com soltar o arquivo, **Primeiros passos** e a linha do plano; Preparar com Incluir-me, a função do modelo, erro que leva ao campo e "Restam N envelopes"; recursos fora do plano com cadeado (`PlanLocks`); pastas com Mover no ⋮ e Renomear; Categoria como filtro e coluna do CSV; lembretes ligados por padrão; convite de usuário por e-mail com link para criar a senha (`PasswordLinks`) e "Não sabe a senha atual?"; Configurações com as páginas de cada um antes das da empresa, sem os títulos Pessoal e Empresa (Dados da empresa, Preferências de notificação; o aviso de abertura só na preferência de cada um); Contatos com Enviar documento e Ver envelopes e o ícone de pessoa (`UserRound`, símbolo `person`, preenchido no ativo) no menu, na busca e na lista vazia; Relatórios clicáveis; Modelos em pílulas com Usar como ação principal; Novo envio em massa; glossário (Excluir/Lixeira, Situação, Duplicar, Código, Comprovante). **Assinatura**: sem a janela "Antes de começar" (o termo é aceito ao selecionar Assinar, com a frase e o link ao lado do botão), título "Documento 2 de 3" em cada documento, o original para baixar depois de assinar a sua parte e o convite discreto para conhecer o ODSign (com o cadastro público ligado). **Superadmin**: painel **Hoje** (indicadores e "Precisa de atenção"), busca global com Ctrl+K (CNPJ, CPF e celular pelos dígitos, `accounts.document_digits`), menu numa lista única, sem divisórias nem títulos, com o botão de recolher só com o ícone no topo (recolhido, no cabeçalho antes da busca), cabendo sem rolar a 694 px de altura, página da conta com Ações (trocar plano pela assinatura, cortesia, estender teste ou dias grátis, cobranças com ações e linha do tempo), filtros comerciais em Clientes, WhatsApp e SMS com as mesmas abas (Conexão e Envios com falha), "acessar como" que volta à tela de origem, com motivo e fim em 60 min, Log com Só equipe e filtros por conta e pessoa, Configurações › Sistema com jobs e provas com falha (avisos `platform.proof_failed`, `platform.jobs_failed` e `platform.whatsapp_quality`), "por que este valor" nas funcionalidades e o plano do cadastro em Planos | suíte completa (776 testes), vue-tsc, eslint, pint, build e os testes do núcleo do app do iPhone (fixtures refeitas); conferência na demonstração isolada a 1440 e 390 px (Início, lista, envelope, Preparar, assinatura, Modelos, Usuários e as telas do Superadmin, sem rolagem lateral nem erro de console). **Falta**: revisão jurídica do termo aceito ao selecionar Assinar (antes, janela com caixa de concordar) e da frase do e-mail de convite; refazer as capturas da central de ajuda das telas novas (`scripts/docs-screenshots`); Superadmin › Usuários ainda cria usuário com senha (fora do app de clientes) |
| Megamenus ao passar o mouse (13/11/2026, a seu pedido): no cabeçalho do site, os megamenus abrem ao passar o mouse (120 ms para abrir, 200 ms para fechar ao sair do item e do painel; teclado e toque seguem no clique; a central não tem megamenus) | sem testes, a seu pedido: nem a suíte, nem vue-tsc, eslint e pint, nem conferência na tela (só o build). Falta: rodar a suíte, os tipos e o lint e conferir os megamenus na tela |
| Login em secure.odsign.com.br com Google e código por SMS (13/11/2026, plano e decisões em `docs/estrategia-login.md`): entrar, cadastro e recuperação de senha no endereço próprio do login (`routes/secure.php`, sessão `__Host-odsign_secure`, CSP rígida com nonce, `X-Frame-Options: DENY`), com retorno ao app por código de uso único de 60 s preso ao estado da sessão do app (`LoginHandoffs`, tabela `login_handoffs`); endereços antigos do app (`/login`, `/cadastro`, `/esqueci-senha`, `/redefinir-senha`) redirecionam; cabeçalhos básicos no app (`AppHeaders`) e HSTS no bloco `app.odsign.com.br` do Caddy. **Continuar com o Google** (OAuth com PKCE sem script do Google e sem tokens guardados, vínculo pelo `sub` em `user_identities`, confirmação única em conta já usada, cadastro pelo Google, Superadmin › Integrações › Google, Desvincular em Meu perfil) e **Receber código por SMS** (ação `login_code`, ligada em produção em 13/11/2026; resposta sempre igual, 10 pedidos por conexão e hora). O Superadmin entra só com e-mail e senha e recupera a senha só pelo e-mail. Os SMS de código terminam com `@host #código`. Política de privacidade e Termos 2.5 com o login pelo Google e o código por SMS; artigos da central (Entrar e recuperar a senha, Criar sua conta, Meu perfil, Segurança da conta e o novo Formas de entrar) | `tests/Feature/SecureLoginTest.php`, `GoogleLoginTest.php`, `SmsLoginTest.php` e `LoginMethodsTest.php` (24 testes, Google e SMS simulados) e a suíte completa numa cópia do checkout com as mudanças das outras sessões; migrações aplicadas em produção (dump antes em `/root/odsign-backups/odsign-20261113-1856-pre-login-secure.sql.gz`); certificado do `secure.odsign.com.br` emitido pelo Caddy; em produção, cadeia de redirecionamentos, CSP e cookies conferidos por curl e o login de ponta a ponta no Chromium (Playwright) com um usuário temporário, depois apagado (página protegida → secure. com o estado → senha errada → senha certa → volta à página pedida → sair), sem rolagem lateral em 390 px |
| Desconto e teste grátis nos planos (13/11/2026, a seu pedido): em Superadmin › Planos, **Desconto (%)** (0 a 99, sobre o preço) e **Teste grátis (dias)** (0 = sem teste); plano gratuito não tem nenhum dos dois. O desconto aparece no site, em Plano e cobrança e na página de pagamento (selo, preço com desconto e o de tabela riscado) e vai para o Asaas em todas as renovações; a assinatura guarda o preço de tabela e o desconto, e mudar o desconto depois não altera quem já assina (nas Cobranças do Superadmin, a nova assinatura já traz o desconto do plano). O teste grátis é sem cartão e um por conta, para quem não assina um plano pago: "Testar grátis por X dias" em Plano e cobrança (com confirmação) ou automático no fim do cadastro vindo do botão do plano no site (ou com o plano do cadastro com teste); faixa com os dias que faltam e **Assinar agora**; aviso no sino e por e-mail 3 dias antes; no dia seguinte ao último, a conta volta ao plano gratuito ou, sem nenhum, fica sem envios novos até assinar (`billing:trials`, 09:00 de Brasília). Superadmin vê os testes em Cobranças › Assinaturas e na conta. Também: o valor efetivo da assinatura passou a ser arredondado em centavos. O fim do teste devolve ao Starter só dentro dos dias grátis dele; senão, suspende (ver a linha abaixo). Atenção: hoje a produção não tem plano gratuito (o Starter e os anuais estão na lixeira) nem plano do cadastro escolhido, então o cadastro público está indisponível até escolher um em Configurações gerais (pode ser um plano com teste) | `PlanDiscountTrialTest` (8 testes), `NotificationCenterTest` (avisos novos com e-mail), `SecureLoginTest` (cadastro pelo botão de teste) e a suíte inteira; vue-tsc, eslint e pint; migrações aditivas aplicadas em produção (backup `odsign-20261113-planos-desconto-teste.sql.gz`), build publicado, fila e agendador reiniciados; falta a conferência visual das telas |
| Starter como plano de entrada por 30 dias (13/11/2026, a seu pedido; substitui o "gratuito por 1 mês" da mesma noite): o cadastro cria a conta direto no Starter (Configurações gerais › plano do cadastro, configurado em produção), sem teste automático de outro plano; o plano gratuito vale a duração do próprio plano (campo Duração (dias), 30 no Starter), só no cadastro e uma vez por conta (`accounts.free_until`, nunca refeito). No fim, sem um plano pago, a conta é suspensa aguardando plano: só o administrador entra, e só em Plano e cobrança (pagamento, sair e sino); a API não aceita o token; pagar (ou plano pago/cortesia pelo Superadmin) reativa na hora; o Starter não reativa e voltar a ele suspende de novo. O teste grátis de um plano pago que termina depois dos dias grátis também suspende. Aviso 3 dias antes e no fim (sino e e-mail, `billing:free-plans` às 09:00 de Brasília). O Interno e as contas da operação ou com cortesia ficam de fora. Site ("Grátis por 30 dias"), cadastro, Plano e cobrança, Superadmin (plano e conta) e central de ajuda (Starter, cancelamento e conta suspensa) atualizados. Em produção nenhuma conta de cliente está no gratuito; o cadastro voltou a ficar disponível. Também saiu dos cartões do site o "(somente mensal)" dos planos sem anual | `FreePlanPeriodTest` (5 testes: suspensão, entrada só para contratar, API, reativação pelo pagamento no Asaas, exceções, teste grátis e validação), `NotificationCenterTest`, `SecureLoginTest` (cadastro direto no Starter) e a suíte inteira (561 testes, 560 passando e 1 ignorado); vue-tsc, eslint e pint; build publicado, fila e agendador reiniciados; site conferido em produção |
| Texto sobre ICP-Brasil (13/11/2026, a seu pedido): as perguntas frequentes (site e central de ajuda), a página Segurança do site e os artigos da central (validade jurídica, comprovante, verificação, downloads, glossário, o que é o ODSign e o fluxo da API) passaram a responder direto: **sim**, quando todas as partes assinam, o ODSign assina o documento com o selo ICP-Brasil da própria plataforma, que garante a integridade das assinaturas presentes nele; quem assina não precisa de certificado digital. O selo está ativo em produção (e-CNPJ A1 da Orvya, válido até 15/10/2027, 6 documentos já selados). Os Termos de Uso e o Acordo de tratamento de dados não mudaram (documentos legais versionados; seguem com "quando o recurso está ativo") | `SiteTest` e os testes da central (116); páginas conferidas em produção (/perguntas-frequentes, /seguranca, /recursos/autenticacao) |
| Aviso de cookies branco e sem "Assinatura eletrônica brasileira" (13/11/2026, a seu pedido): o aviso da primeira visita do site e da central passou de nanquim para branco, com sombra, borda leve e o logotipo em cor (o botão Entendi em ultramar; com categoria opcional, Aceitar e Rejeitar continuam com o mesmo peso); o app não mostra esse aviso. Saiu o título "Assinatura eletrônica brasileira" da capa do site e a expressão (e "plataforma brasileira de assinatura eletrônica") da descrição da página inicial, do rodapé, do megamenu, da página Sobre, das perguntas frequentes do site e da central, do artigo O que é o ODSign e da estratégia comercial | `SiteCookiesTest`, `SiteTest`, testes da central; capturas do aviso e da capa em produção; nenhuma ocorrência nas páginas publicadas |
| Texto do site afirmativo (13/11/2026, a seu pedido): o site passou a afirmar sem ressalvas: "Sim" para validade jurídica (MP 2.200-2/2001 e Lei 14.063/2020, com o aceite de cada participante registrado) e para o selo ICP-Brasil da plataforma no documento concluído, com carimbo do tempo; saíram "adequada à maioria dos contratos", "admite... desde que aceitos", "pode", "conforme o plano" nos recursos de autenticação e a pergunta que dizia o que o documento pessoal não faz (agora explica o que ele faz). Entraram o selo ICP-Brasil (faixa de garantias, Segurança, Planos, Sobre, cabeçalho, rodapé e comparativo) e a selfie com documento, liberada para todas as contas e antes ausente do site (recursos, soluções e comparativo). Também saíram frases que contradiziam o Starter ("voltar ao plano gratuito", "a partir do plano gratuito", "conta gratuita"), e o anual só é citado na página inicial quando existe plano anual. Termos, Privacidade e Acordo de tratamento de dados não mudaram | `SiteTest`, `PlanCatalogTest`, `SiteCookiesTest`, `PlanDiscountTrialTest` e `FreePlanPeriodTest` e a suíte inteira; cache de configuração refeito; páginas conferidas em produção (texto e capturas) |
| Marca escrita ODSign (13/11/2026, a seu pedido): "OdSign" virou "ODSign" no código, nos textos do site e da central (todos os artigos), nas telas, no criador dos PDFs, nos e-mails, no contrato da API (`api:spec`), nos scripts e serviços do host, na documentação e no `APP_NAME`; `SiteKit::brand` aceita as duas grafias. No banco, só o histórico da versão 1.0.5 tinha a grafia antiga (cópia antes da troca em `/root/odsign-backups/odsign-20261113-app-releases-antes-odsign.sql.gz`). Ficam como estão os endereços em minúsculas e o `ODSIGN_TOKEN` dos exemplos da API | site, central, API e login no ar sem a grafia antiga; testes |
| Menu do celular em tela cheia (13/11/2026, a seu pedido): o menu do celular do app, do Superadmin e do site abre em tela cheia abaixo do cabeçalho, descendo de trás dele com fade, e sobe ao fechar; fecha com Esc, ao abrir o sino e ao passar para o computador | Playwright em 390 px no site em produção e no app e no Superadmin na demo isolada (abrindo, aberto, fechando, sino e computador) |
| Cancelar plano pelo próprio cliente (13/11/2026, a seu pedido): botão **Cancelar plano** no quadro Plano atual de Configurações › Plano e cobrança (administradores, plano pago com renovação; nunca no "acessar como"), com confirmação que diz o que acontece. A cobrança recorrente é cancelada na hora (a assinatura sai do Asaas com as cobranças em aberto dela; as avulsas ficam) e o plano segue, com todos os recursos, até o vencimento já pago (com a mensalidade vencida, até o dia do cancelamento); a página sempre mostra "Plano cancelado" com a data, e o quadro, "Cancelada · Acesso até". `billing:canceled-plans` (09:00) avisa 3 dias antes e, no dia seguinte ao último, encerra (Starter só com os dias grátis valendo; senão, suspensa até contratar). Avisos no sino e por e-mail (comprovante), na equipe de cobranças, no Superadmin (conta e Cobranças) e na ajuda. Até o último dia, **Desfazer cancelamento** (no aviso) volta a renovação como antes: no Asaas a assinatura fica inativa ao cancelar (não removida) e é reativada com o mesmo cartão; se o Asaas recusar (cartão sem tokenização), entra uma nova com o link para pagar | `PlanCancellationTest` e `NotificationCenterTest` (Asaas simulado: remoção, falha, conferência, mensalidade vencida, fim, gratuito, pagamento tardio, pedido pendente); navegador na demo isolada (botão, janela, mensagem, aviso, celular sem rolagem lateral) |
| Origem do cadastro (14/11/2026, para medir anúncios e links): quem chega ao site ou à central de ajuda com `utm_*` no endereço leva a campanha nos links do site, da central e de cadastro e contratação do app (`resources/js/site/campaign.ts`, só pela URL: sem cookie e sem armazenamento no navegador); o `/cadastro` do site, o `/contratar/{plano}`, o `/cadastro` do app e o desvio do secure. (`RequireLoginState`) levam a UTM e o `ref` (endereço de chegada, só domínio e caminho, menos o próprio app e o login) até a tela do cadastro, que guarda a origem na sessão (`App\Support\SignupOrigin`; vale a última campanha, e uma entrada sem UTM não apaga a anterior) e depois em `signups.origin` (desde a etapa do e-mail, também nos não concluídos) e `accounts.settings.signup.origin`; Superadmin › Clientes mostra **Origem do cadastro** no quadro Plano e assinatura da conta (ex.: "youtube · video · teste-30s · de www.youtube.com") | `tests/Feature/SignupOriginTest.php` (4 testes) e a suíte inteira; em produção: cadeia site → app → secure. conferida com curl (a tela do cadastro abre com a campanha e o ref), etapa do e-mail de um cadastro de teste (`.invalid`, sem SMS, apagado em seguida) gravou a origem, e no Chrome os 9 links de cadastro e contratação e os 86 links internos da página inicial com `?utm_*` saíram com a campanha (o link de entrar do app, não). Documentos legais 2.9 (14/11/2026, a seu pedido): a Política de privacidade ganhou o item **Origem do cadastro** em 3.1 (campanha UTM e endereço de chegada, só domínio e caminho, usados só para medir anúncios e links e não compartilhados com plataformas de anúncios), a finalidade "Medir quais anúncios e links trazem novos clientes" com legítimo interesse (art. 7º, IX) na tabela da seção 4 e, em 8.1, que a campanha passa de uma página para outra só pelo endereço dos links, sem cookie nem armazenamento; a guarda segue as linhas do cadastro (não concluído: 7 dias; conta: enquanto ativa). Não foi tratada como mudança relevante (seção 16, sem e-mail aos administradores): vale só para cadastros novos. Termos e Acordo só mudam a versão | `SignupOriginTest` (o texto da Política 2.9), `LegalContactsTest` na versão 2.9, e as três páginas conferidas em produção ("Versão 2.9 · Vigente desde 14/11/2026") |
| Lint/typecheck/testes | 660 testes (659 passando e 1 ignorado) em 15/11/2026 16:33, com as pastas com Desfazer, o CSV exato dos Relatórios e os avisos fixos do login; antes, 657 testes (656 passando e 1 ignorado) em 15/11/2026 16:21, com a organização visual de todo o aplicativo; antes, 657 testes (656 passando e 1 ignorado) em 15/11/2026 14:49, com a organização dos botões e dos itens novos; antes, 657 testes (656 passando e 1 ignorado) em 15/11/2026 02:35, com a simplificação de enviar, corrigir e assinar; antes, 657 testes (656 passando e 1 ignorado) em 15/11/2026 01:55, com papel, testemunha, rubrica, documentos pedidos, correção em andamento e envio em massa (numa cópia isolada da pasta); antes, 643 testes (642 passando e 1 ignorado) em 14/11/2026 23:00, com os documentos legais 2.9 (origem do cadastro na Política de privacidade); antes, 642 testes (641 passando e 1 ignorado) em 14/11/2026 22:47, com a origem do cadastro (UTM); antes, 638 testes (637 passando e 1 ignorado) em 14/11/2026 21:51, com os documentos legais 2.8 (CPF ou CNPJ de quem assina, agenda de contatos e selfie com documento); antes, 634 testes (633 passando e 1 ignorado) em 14/11/2026 20:15, com os contatos da conta (numa cópia isolada da pasta: o agente de revisão de integração rodava testes ao mesmo tempo no container); antes, 618 testes (617 passando e 1 ignorado) na revisão da integração Google de 14/11/2026 16:36 (registro em `docs/integracoes/google.md`, seção Integridade); antes, 601 testes (600 passando e 1 ignorado) em 14/11/2026 17:37, com os cupons de desconto; antes, 592 testes (591 passando e 1 ignorado) em 14/11/2026 17:00, com a revisão pela IA da integração Google; antes, 583 testes (582 passando e 1 ignorado) em 13/11/2026 23:40, com o cancelamento do plano; antes, 561 testes (560 passando e 1 ignorado) em 13/11/2026 23:10, com o menu do celular em tela cheia e a marca ODSign; antes, 561 testes (560 passando e 1 ignorado) em 13/11/2026 21:10, com o Starter de 30 dias e a suspensão aguardando plano; antes, 561 testes (560 passando e 1 ignorado) em 13/11/2026 20:00, com o plano gratuito só por 1 mês; antes, 556 testes (555 passando e 1 ignorado) em 13/11/2026 19:40, com o desconto e o teste grátis nos planos; antes, 546 testes (545 passando e 1 ignorado) em 13/11/2026 18:50, com o login no secure.odsign.com.br (Google e código por SMS) somado às mudanças das outras sessões; antes, 515 testes (514 passando e 1 ignorado) em 13/11/2026 16:20, com o logotipo inteiro na trilha em PDF (`SvgPathTest`); antes, 512 testes (511 passando e 1 ignorado) em 13/11/2026 16:00, com o aviso e as Preferências de cookies e a Política 2.4; antes, 422 testes (421 passando e 1 ignorado) em 12/11/2026 15:40, com o CPF ou CNPJ antes de assinar e a selfie com documento (`TaxIdAndSelfieTest`); antes, 411 (410 passando e 1 ignorado) em 12/11/2026 11:23, depois da revisão do e-mail (`docs/integracoes/mail.md`); antes, 407 com Configurações › API e a revisão do documento pessoal, com a central de notificações (e, desde a revisão do S3 de 11/11/2026, os da forma de autenticação, da trilha e da assinatura ICP-Brasil do documento) (sempre no SQLite em memória e com `SHORT_DOMAIN=ods.li` fixo: o `phpunit.xml` ignora o cache do `php artisan optimize` e o `TestCase` recusa outro banco — antes de 10/11/2026 18:30 os testes da revisão estavam rodando no MySQL de produção, dentro de transações), vue-tsc, eslint e pint sem erros |
| App do iPhone, fase 1 (14/11/2026, `docs/estrategia-app-ios.md` e `docs/modulos/app-ios.md`): app nativo SwiftUI em `ios/` (Início, Envelopes com filtros e busca, detalhes com assinar agora, reenviar, anular, histórico e arquivos, envio sem campos por Arquivos, câmera, Fotos e "Abrir com", destinatários da agenda e recentes, Notificações, Conta com Face ID e Excluir minha conta); no servidor, login do app com PKCE pelo secure. (`AppLogins`, sem Google e sem cadastro), token do aparelho (`api_tokens.kind`, `user_devices`), API do app `/api/app/*` (fora do contrato v1), push pela Apple (`ApnsClient`, `PushNotifications`, avisos de envelopes do sino), apple-app-site-association e pedido de exclusão (`platform.account_deletion`); CI no GitHub Actions (núcleo no Linux; simulador, capturas e TestFlight no macOS por disparo manual) e assinatura sem Mac (`ios/scripts/asc.php`) | `tests/Feature/MobileAppLoginTest.php`, `MobileAppApiTest.php`, `MobileAppFixturesTest.php` e o novo aviso em `NotificationCenterTest.php`; núcleo `ODSignCore` com 26 testes no Swift 6.2 (Linux) decodificando as respostas reais da API; JWT do push e do App Store Connect conferidos com `openssl_verify`; workflow validado no actionlint; migração aplicada em produção (dump antes em `/root/odsign-backups/odsign-20261113-pre-app-ios.sql.gz`) e login do app de ponta a ponta em produção com usuário temporário `@odsign.invalid`, apagado em seguida (secure. sem Google e sem cadastro, volta por `odsign://` com o código, verificador errado recusado, token, rotas do app no MySQL, token do aparelho barrado na API v1, sair revogando) ; **primeira compilação no macOS em 14/11/2026, verde** (GitHub Actions, Xcode 26.6, [run 43539495566](https://github.com/viniciusluconi/odsign/actions/runs/43539495566): 26 testes do núcleo, 5 de unidade e 3 de interface no iPhone 17 Pro, capturas de 6,3" e 6,9" no artefato `capturas-app-store`; na primeira rodada só um teste de interface e os filtros da lista de Envelopes precisaram de ajuste) — **falta**: conta Apple Developer de organização (D-U-N-S), chaves (API e APNs), app no App Store Connect, TestFlight, conta de demonstração e envio para revisão |
| Preparar, rodapé do app e Configurações › Notificações (14/11/2026, a seu pedido): no cabeçalho do Preparar, o menu de opções (engrenagem com **Opções avançadas** e **Descartar rascunho**) saiu e o botão **Descartar rascunho** (**Descartar modelo** no modelo; no celular, só a lixeira) fica à esquerda de **Enviar para assinatura**, com texto e ícone em vermelho (variante `secondary-danger` do `UiButton`, também na vitrine `Dev/Ui`), desabilitado durante o envio e fora do envelope em correção (que o servidor só elimina depois de anulado); as opções avançadas seguem em **Lembretes e expiração**. O rodapé do app ficou só com o nome e a versão (à esquerda) e **Verificar autenticidade** (à direita), sem o nome da conta e sem o texto da Lei 14.063/2020 e da MP 2.200-2/2001 (a página de assinatura e o site têm rodapés próprios, sem mudança). Em Configurações › Notificações, cada papel vê só os tipos dele (Visualizador 2, Remetente 10, administrador 24, plataforma só Superadmin e pelos módulos), e quem não envia envelopes deixou de ver a frase sobre os destinatários e a nota do e-mail de abertura; 6 artigos da ajuda atualizados | suíte completa, vue-tsc, eslint e pint; conferência na demonstração isolada (Notificações com Visualizador, Remetente e Administrador; Preparar a 1440 e 390 px sem rolagem lateral, rascunho e modelo, **Descartar rascunho** levando à lista com **Desfazer**, o vermelho `danger-600` no texto e no ícone; rodapé a 1440 e 390 px numa linha só, sem rolagem lateral); build publicado. As capturas da ajuda do Preparar recortam as seções, sem o cabeçalho, e não mudaram |
| Revisão pela IA da integração Google (14/11/2026, a seu pedido): Superadmin › Integrações › Google ganha **Revisar integração** (no cabeçalho da aba e no menu da linha da Visão geral, com a coluna Últ. revisão), a mesma revisão das outras integrações (`integration.google` em `App\Services\Review\IntegrationReviewCatalog`), com o escopo do Continuar com o Google: `GoogleOAuth`, `GoogleProfile`, `GoogleLogin`, `GoogleController`, o cadastro e o perfil, `user_identities` e a aba do Superadmin; confere `state` e PKCE, o `id_token`, o vínculo só pelo `sub` com a confirmação da conta já usada, as recusas, a entrada só pelo `LoginHandoffs` e nenhum token guardado; registro de integridade em `docs/integracoes/google.md` | `ModuleReviewTest` (Google na lista da tela, alvo com o escopo e o registro); no app em produção, o catálogo com o Google e nenhum pré-requisito pendente (a primeira revisão ainda não foi iniciada) |
| Cupons de desconto na contratação (14/11/2026, a seu pedido): Superadmin › Planos ganhou as abas **Planos** e **Cupons** (mesma permissão; `/superadmin/planos/cupons`). Cupom com código, desconto só percentual (1 a 95%; valor fixo avaliado e descartado), descrição, validade com data e hora, limite de usos, planos e ciclos e **Cupom ativo**; lixeira com Desfazer. Na página de pagamento, **Tenho um cupom de desconto** confere na hora (código, ativo, vigência, uma vez por conta, plano, ciclo, limite e mínimo de R$ 5,00 por cobrança) e o resumo mostra o desconto do plano e o do cupom em linhas separadas; o link `/contratar/{plano}?cupom=` aplica sozinho. O cupom incide sobre o preço já com o desconto do plano, fica gravado na assinatura e o Asaas recebe o valor final em todas as renovações enquanto plano e ciclo forem mantidos; o uso conta só com o pagamento e o pedido aguardando pagamento segura a vaga por até 7 dias. Avisos: o cupom no "Plano contratado" e o novo **Cupom esgotado** (módulo Planos); log de atividades do cadastro e do uso. Decisões em `docs/estrategia-comercial.md` (seção 6, item 7) e detalhes em `docs/integracoes/asaas.md`. | `CouponTest` (8 testes), `NotificationCenterTest` (aviso novo) e a suíte inteira; vue-tsc, eslint e pint; migração aditiva aplicada em produção (backup `odsign-20261114-cupons.sql.gz`), build publicado, fila e agendador reiniciados. Conferido no Chromium na demonstração isolada (computador, 700 px e 390 px, sem rolagem lateral), com um Asaas simulado na rede interna: cupom criado pela gaveta (erro de código e preenchimento), aplicado na página de pagamento (código inexistente, recusa no mensal e volta sozinho no anual), Pix de R$ 475,32 (Selo Anual com 20% do plano e 15% do cupom), webhook confirmando, página atualizando para Pagamento confirmado, a linha do cupom em Plano e cobrança, Usos 1 / 50 e o aviso no sino com o cupom. A pedido, o bloco do cupom na página de pagamento ficou em destaque (fundo névoa, `accent-100`, raio 8) |
| Apresentação dos planos: só o que muda (14/11/2026, a seu pedido): os cartões do site e de Plano e cobrança deixaram de listar o que todo plano tem (envio de documentos, formas de autenticação, contatos, entrar com o Google e por SMS), agora funcionalidades de base (`FeatureManager::BASE`, sem ajuste por plano no Superadmin). Cada cartão mostra o número de envelopes em destaque e a caixa de destaque **Usuários ilimitados** · **WhatsApp ilimitado**; o topo de `/planos` e da página inicial diz "Usuários e WhatsApp ilimitados em todos os planos" (só enquanto valer para todos os planos à venda). Seções novas: **Incluído em todos os planos** (site e app) e o comparativo só com as diferenças (cabeçalho fixo no computador, coluna fixa no celular, plano em destaque marcado; no app, em **Compare os planos**). Perguntas novas: pago por usuário ou por WhatsApp?, o que conta como envelope, o que acontece quando os envelopes acabam e se quem assina paga. Referência de mercado em `docs/site-e-ajuda.md`; decisão em `docs/estrategia-comercial.md` (seção 6, item 8). | `PlanPresentationTest` (3 testes), `SiteTest` e a suíte inteira; vue-tsc, eslint e pint. Conferido no Chromium na demonstração isolada com os planos da produção (Starter, Team, Business e Corporate): `/planos`, página inicial, Plano e cobrança e o formulário do Superadmin, no computador (1440 px) e no celular (390 px), sem rolagem lateral; cabeçalho do comparativo preso a 72 px |
| Contatos da conta com celular e CPF ou CNPJ (14/11/2026, a seu pedido): em Contatos, **Adicionar contato** pede só o **Nome**, com **E-mail**, **Celular**, **CPF ou CNPJ** (pontuação automática, aceita o CNPJ com letras) e **Empresa** opcionais; saíram **Compartilhar com a conta**, a coluna **Tipo** e as ações em lote de compartilhar e tornar pessoal: a agenda é da conta toda (todos os usuários veem, usam, editam, eliminam e restauram; `contacts.shared` saiu). A lista ganhou as colunas Celular e CPF ou CNPJ, e a pesquisa (também a busca global) acha pelo celular e pelo CPF ou CNPJ. Em Preparar, as sugestões do **Nome** vêm marcadas como **Contato** ou **Envio recente** e trazem o celular (contato sem e-mail vai por WhatsApp ou SMS, quando disponíveis); escolher um contato, ou sair do campo com exatamente o nome de um só contato (o e-mail e o celular vazios vêm dele), liga o destinatário a ele (**Já está nos contatos**, `recipients.contact_id`; outro nome, e-mail ou celular desfaz a ligação; o rascunho reaberto já mostra o contato de mesmo nome), e quem não está ganha **Adicionar aos contatos**, marcada (`recipients.save_contact`). No envio, `ContactBook::remember` cadastra a pessoa ou a liga ao contato de mesmo nome (sem e-mail ou celular diferente), sem duplicar e só completando e-mail e celular; quem envia nunca entra sozinho. Depois da assinatura, o CPF ou CNPJ digitado vai para o contato ligado que ainda não tem número (`ContactBook::signed`, ação do sistema, número mascarado no log de atividades). Migração `2026_11_14_230000` aplicada em produção (backup em `/root/odsign-backups/odsign-2026-11-14-contatos-cpf.sql.gz`; a conta não tinha contatos); build publicado; ajuda (Contatos, Ações em lote, Adicionar destinatários, Forma de envio, Busca global, Glossário) atualizada. | `tests/Feature/ContactBookTest.php` (9 testes: cadastro e validação, log mascarado, pesquisa e sugestões, envio com e sem a opção, contato de mesmo nome, contato de outra conta, sem a funcionalidade, CPF na assinatura e cópia) e `ContactListTest` (2); suíte completa, vue-tsc, eslint e pint |
| Revisão do módulo Contatos (15/11/2026 14:36, `docs/modulos/contacts.md`): a agenda passou a exigir uma conta (usuário sem conta, como o Superadmin da plataforma, não tem tenant, e o escopo por conta não valia: a lista, as sugestões, a edição, a eliminação e o lote alcançavam os contatos de todas as contas, e cadastrar dava erro 500); agora 403 em todas as rotas `contacts.*`, a busca global não traz contatos, o menu esconde **Contatos** e Preparar não sugere nem oferece **Adicionar aos contatos**; a pesquisa "0" filtra; restaurar um contato que já estava ativo não grava outro "restaurado" no log; artigo Contatos da central de ajuda sem a nota de "conforme o plano" (é funcionalidade de base) | `tests/Feature/ContactListTest.php` (2 testes novos e o restaurar de outra conta), php artisan test, pint, vue-tsc, eslint, build, sanitize-evidence |
| Documentos legais 2.8 (14/11/2026, a seu pedido): a Política de privacidade e o Acordo de tratamento de dados passam a cobrir o CPF ou CNPJ que o signatário digita antes de assinar (pedido pelo remetente, conferido só pelos dígitos verificadores, completo no envelope, na API e na trilha que os participantes recebem, parcialmente oculto no histórico) e a agenda de contatos da conta (nome, e-mail, celular, CPF ou CNPJ e empresa, vista por todos os usuários; **Adicionar aos contatos** no envio; a cópia do CPF ou CNPJ para o contato na assinatura; excluídos restauráveis até a eliminação definitiva pelo suporte), como Dados do Cliente, com o cliente como controlador: na Política, o resumo e as seções 1.2, 2, 3.2 (itens novos `#cpf-cnpj` e `#agenda-de-contatos`), 4, 6.3, 9, 10.1 e 12; no Acordo, o resumo, 1.2, 2.1, 3 (finalidade, titulares, categorias e operações), 6.1, 7.3, 10.1 e o item Minimização do Anexo I. Na mesma versão, também a seu pedido, a selfie com documento (desde 12/11/2026, que os documentos legais ainda não citavam): a foto do rosto com o documento pela câmera frontal, o detector de rosto no navegador (enquadramento) e no servidor (a foto tirada), sem reconhecimento facial nem comparação com a foto do documento, as fotos não aceitas fora do armazenamento e as regras das fotos do documento pessoal (na Política, 2, 3.2, 5, 6.3, 9 e 10.1; no Acordo, 1.2, 3, 6.1, 6.3, 7.2, 7.3 e Anexo I). Sem aviso prévio de 30 dias, como recomendado (sem suboperador novo, nada piora e o texto só descreve o que já roda desde 12/11 e 14/11) | `tests/Feature/LegalContactsTest.php` (2 testes), `LegalSelfieTest.php` (2) e a versão nova em `LegalIosAppTest`; as duas páginas conferidas no ar (2.8, vigente desde 14/11/2026); suíte completa e pint |
| Papel na assinatura, testemunhas, rubrica, documentos pedidos, correção em andamento e envio em massa (15/11/2026, a seu pedido; pesquisa da Clicksign, DocuSign, ZapSign, D4Sign e Autentique em `docs/estrategia-concorrencia.md`, itens 1.1–1.4 e 1.6): em Preparar, **Assina como** (até 3 papéis da lista da Clicksign, "Outro" com texto livre, ou aprovar, homologar e acusar recebimento, que trocam o verbo na página, no convite e na trilha; testemunha sempre informa o CPF), **Rubricar todas as páginas** (um clique antes da autenticação; iniciais e data no canto inferior direito de cada página do documento assinado) e **Pedir documentos** (até 10 por pessoa, com sugestões, instrução e obrigatório; quem assina envia PDF, JPG ou PNG antes de assinar, fotos sem EXIF, cifrados; o remetente abre ou baixa na tela do envelope, cada abertura no histórico; a trilha lista nome e SHA-256 em "Documentos enviados pelos participantes"; revisão de 16/11/2026 em `docs/modulos/signer-attachments.md`: sem a funcionalidade, Preparar e o servidor só mantêm ou tiram os pedidos vindos de modelo ou cópia, e o pedido renomeado na correção perde os arquivos enviados para ele). **Correção com assinaturas**: o envelope em curso pode ser corrigido mesmo com assinaturas (quem assinou fica travado, documentos travados, ninguém pendente antes de quem assinou, confirmação **Enviar as correções?** com quem recebe novo convite, cada mudança no histórico, sem contar de novo no limite do mês). **Envio em massa** em Modelos › Envios em massa: planilha CSV de exemplo com as colunas das funções do modelo, conferência linha a linha (Excel em português; linha repetida avisada), um envelope por linha pela fila, página do lote com andamento, relatório CSV, cancelar e anular os em curso, aviso no sino e envelopes filtráveis pelo lote. Funcionalidades `signer_attachments` e `bulk_send` (esta só com Modelos: hoje fora do Team); API v1 com `sign_as`, `initials` e `attachment_requests`; ajuda com 5 artigos novos e 5 atualizados; site com as linhas novas em Incluído em todos os planos e no comparativo. **Falta decidir**: citar os arquivos enviados por quem assina na Política de privacidade e no Acordo de tratamento de dados (hoje cobertos só pelo texto genérico dos dados dos envelopes) | `SignatureRolesAndAttachmentsTest` (5), `CorrectionInProgressTest` (4), `BulkSendTest` (4), o aviso novo em `NotificationCenterTest` e a suíte inteira; vue-tsc, eslint e pint. Na demonstração isolada (1440 e 390 px, sem rolagem lateral nem erro no console): Preparar com papéis, rubrica e documentos pedidos; correção com assinatura (nome travado, confirmação); assinatura de ponta a ponta com o envio do arquivo, o aviso do obrigatório, a rubrica e a confirmação; PDF final rasterizado (rubrica nas 3 páginas; papel, rubrica e documentos na trilha); envio em massa pela fila (2 envelopes) e as páginas do lote. Produção: migração aditiva (backup `/root/odsign-backups/odsign-20261115-papel-rubrica-massa.sql.gz`), build publicado com o manifest por último, fila e agendador reiniciados; trilha e comprovante de um envelope real gerados em memória sem erro e os artigos novos da ajuda no ar |
| Simplicidade para enviar, corrigir e assinar (15/11/2026, a seu pedido: "pensando na experiência visual e na facilidade de enviar e, especialmente, de assinar"): **Preparar** — o cartão do destinatário mostra só nome, forma de envio, **Papel** e forma de autenticação; o antigo campo Tipo entrou no Papel ("Só recebe uma cópia" e "Só visualiza"; "Assinatura presencial" saiu da tela, segue pela API) e os rótulos ficaram "Assina", "Recebe uma cópia" e "Só visualiza" (também na API, no app do iPhone e no histórico da correção); CPF, rubrica, documentos pedidos, código de acesso e mensagem privada ficam em **Mais opções**, com o resumo do que está ligado ("Pede CPF", "Rubrica", "2 documentos pedidos"); no celular, a ordem fica acima dos campos e o X no canto; a janela **Pedir documentos** abre só com as sugestões (um clique em cada), uma linha por documento e a instrução só quando pedida. **Correção** — um aviso só, quem já assinou aparece resumido com o selo **Já assinou** (sem campos desabilitados) e cada documento com **Assinado, não muda**. **Assinatura** — um aviso no topo lista os documentos pedidos (**Enviar agora**) e a barra diz numa frase tudo o que vem depois de Assinar; os documentos que faltam abrem numa janela que segue sozinha para a assinatura; a rubrica deixou de ser um passo: vai na confirmação final (**Rubricar e assinar**, com a prévia das iniciais), registrada no mesmo momento da assinatura (`SigningService::finish` com `initials`; a rota da rubrica avulsa saiu); a frase da confirmação ficou direta ("você assina X eletronicamente como contratante, em nome de…") e o termo de uso junta papel, rubrica e documentos numa frase. Ajuda: 19 artigos revistos. | `SignatureRolesAndAttachmentsTest` (rubrica só com a assinatura, na ordem do histórico), os testes de assinatura, Preparar e correção (66) e a suíte inteira; vue-tsc, eslint e pint; núcleo do app do iPhone (`swift test`) com as fixtures novas. Na demonstração isolada (1440 e 390 px, sem rolagem lateral nem erro no console): Preparar com o resumo e Mais opções, a lista do Papel, a janela dos documentos, a correção com quem já assinou resumido e a confirmação; a assinatura de ponta a ponta (documentos na janela, Continuar, **Rubricar e assinar**), com o histórico "documento enviado › rubricou › assinou" e a rubrica nas 3 páginas do PDF. Produção: build publicado com o manifest por último, fila e agendador reiniciados, sem migração; 6 capturas da ajuda refeitas (destinatários, forma de autenticação, papéis do modelo, detalhes do envelope, assinatura pronta e no celular) |
| Organização dos botões e dos itens novos (15/11/2026, a seu pedido: "melhore a organização dos botões, dos itens adicionados... buscando a facilidade de uso"): **Preparar** — documentos numa lista (nome inteiro, que abre o PDF; ordem e lixeira na linha; a área de envio vira uma faixa depois do primeiro arquivo); cartão do destinatário numa grade de duas colunas alinhadas (Nome · Forma de envio; Papel · Forma de autenticação; no modelo, a função com o nome opcional embaixo), no celular em uma coluna com o e-mail ou o celular embaixo da forma de envio; ajuda da forma de autenticação numa linha; **Adicionar aos contatos** e **Já está nos contatos** foram para **Mais opções**; a cota de WhatsApp e SMS só aparece quando alguém usa o canal; **Lembretes e expiração** saiu de botão no fim dos destinatários para uma linha com o resumo ao lado da Categoria ("Lembretes a cada 3 dias · expira em 30 dias", **Alterar**), e a janela ganhou esse nome (antes "Opções avançadas"). **Correção** — o envelope **A corrigir** tem a pílula própria na lista e no Início (antes aparecia "Aguardando Fulano"), a linha da lista leva a **Corrigir** (antes "Copiar"), a página do envelope mostra **A corrigir** e o botão **Continuar correção** no topo (também no menu), sem o selo "Atual". **Detalhes do envelope** — ícone e texto alinhados no topo (o texto longo quebra no texto, não embaixo do ícone), CPF com ícone, situação embaixo dos dados no celular. **Assinatura no celular** — barra de baixo compacta (a frase e o botão Assinar na largura toda, sem o título) e o botão do cabeçalho some com ela; o fim da página reserva o espaço da barra (o rodapé com Verificar e Privacidade não fica mais escondido) e o rodapé quebra em duas linhas. Campos: a ajuda e o erro (`.ods-help`, `.ods-error`) com entrelinha de 18 px (herdavam 24 px). Ajuda: 7 artigos revistos. | Suíte inteira duas vezes (657 testes: 656 passando e 1 ignorado), vue-tsc, eslint, pint e evidências; na demonstração isolada (1440 e 390 px, sem rolagem lateral nem erro no console): Preparar (documentos, cartões, Mais opções, WhatsApp com a cota, a janela de lembretes), modelo, correção na lista e na página, detalhes do envelope e a assinatura no celular com o rodapé visível. Produção: build publicado com o manifest por último, sem migração nem mudança de PHP, log sem erros; 9 capturas refeitas (documentos, destinatários, mensagem e lembretes, forma de autenticação, papéis do modelo, detalhes do envelope e assinatura no celular; no site, autenticação e detalhes do envelope). |
| Organização visual e facilidade de uso em todo o aplicativo (15/11/2026, a seu pedido: "em todos os ambientes do aplicativo, em todas as páginas... tanto para desktop quanto para celular e tablet"): auditoria de todas as telas em 1440, 768 e 390 px (237 capturas, mais 48 do site e da central de ajuda, que não precisaram de ajuste) e revisão por área. **Kit e layouts** — janelas como folha que sobe da base no celular e rodapés de `UiModal`/`UiDrawer`/`UiCard` com os botões empilhados na largura toda (a ação principal em cima); `UiCard` com `description` e `footer`; paginação com plural certo e escondida na lista vazia; abas com a ativa à vista e borda esmaecida; menus com itens de 40 px e topo com nome e e-mail no menu do usuário (no tablet e no celular, só o avatar no cabeçalho); `.ods-table` em `@layer components` (o `text-right` das colunas de números passou a valer); tabelas que cabem a 1024 e 1280 px com o menu lateral aberto; datas em frases como "11/11/2026 às 10:17"; aviso igual substitui o anterior; `back` no layout do Superadmin para as páginas de detalhe. **App** — Início ("Olá, Mariana", botões e resumo reorganizados), lista e página do envelope (situação em pílula, Baixar/Restaurar conforme o estado, Excluir pasta com confirmação), modelos, envio em massa (ações no rodapé de cada passo), relatórios (o gráfico, que saía vazio, voltou; barras por semana e por mês nos períodos longos), contatos e notificações. **Configurações** — Perfil em 5 cartões com o Salvar no rodapé, fuso com nome amigável, Alterar senha numa janela, Notificações salvando a cada mudança; Conta, Usuários ("3 de 10 usuários do plano", "(você)"), API (Novo token/Novo webhook no topo), Plano e cobrança (cobranças logo abaixo do plano). **Entrar, cadastro, assinatura e verificação** — telas de código unificadas, avisos e estados finais revistos, rubrica com prévia também no documento pessoal e na selfie, "Recusar assinatura", Verificar documento organizado. **Superadmin** — painel, clientes, conta (troca de plano pela gaveta), usuários, equipe, log, cobranças, planos e cupons (cadastros em seções, limites e funcionalidades em texto), funcionalidades, integrações (lista agrupada → página da integração, com Voltar do navegador), configurações gerais, SMS e WhatsApp. Ajuda: 59 artigos revistos para os novos rótulos (e seis que ainda diziam que só dá para corrigir "enquanto ninguém assinou"); 51 capturas da ajuda e do site refeitas. | Cinco agentes por área mais a revisão do coordenador; vue-tsc, eslint, pint e a suíte inteira (657: 656 passando e 1 ignorado); na demonstração isolada, todas as telas de novo nas três larguras sem rolagem lateral nem erro no console, as tabelas medidas a 390/768/1024/1280/1440 px com o menu lateral aberto (nenhuma rolando de lado fora do celular), a assinatura de ponta a ponta no celular (documentos, rubrica, concluído) e o Voltar do navegador em Integrações. Produção: só tela, docs e imagens (sem PHP nem migração), manifest por último |
| Três ajustes de servidor achados na revisão visual (15/11/2026, a seu pedido): **pastas** com Desfazer como o resto do app (a pasta é eliminada de forma reversível e os envelopes continuam ligados a ela, aparecendo em Todos os envelopes; o aviso traz **Desfazer**, rota `folders.restore`; o filtro de uma pasta eliminada volta para Todos; a janela de confirmação saiu); **Exportar CSV dos Relatórios** com exatamente os envelopes contados na tela (`reports.export`: o mesmo período, pela criação, e o mesmo recorte de remetente; antes usava a exportação da lista, pela última alteração e com período aproximado: 7 dias saía com 30, 90 com 6 meses; o CSV de envelopes ficou em `App\Support\EnvelopeCsv`); **avisos do login** fixos no cartão (prop `notice` de `LoginController::show`: o `?aviso=` e o motivo que outro fluxo traz, como a recusa do Google, no lugar do toast que sumia em 6 s). Ajuda: pastas, exportar CSV, relatórios e conta suspensa. | `FolderAndReportExportTest` (3) e os testes do login seguro e do Google com a prop nova; suíte inteira (660: 659 passando e 1 ignorado), pint, vue-tsc e eslint; na demonstração: o aviso continua na tela depois de 7 s, a pasta some do menu e volta com os 7 envelopes no Desfazer, e o CSV dos Relatórios baixa com o período escolhido |
| Documento pessoal aceita qualquer foto (16/11/2026, a seu pedido: "verso da CNH não está sendo reconhecida de maneira alguma... mantenha o método, forma de abertura, forma de tirar fotos etc. idêntico... quero que aceite qualquer foto tirada em qualquer forma"): no log de produção, a frente da CNH passou pelo OCR e o verso foi recusado duas vezes como "não é documento" (pontuação 3 e 0). O servidor (`IdDocumentService::capture`) deixou de conferir luz, foco, enquadramento, tamanho, proporção, o texto impresso (OCR), o lado e a foto repetida: qualquer foto da frente e do verso é aceita, e só o arquivo que não abre como imagem volta (o limite de 30 tentativas por hora continua). A tela de assinatura ficou idêntica, sem build (câmera, moldura, orientações ao vivo e as mensagens "Verificando o documento…", "Frente reconhecida" e "Documento reconhecido"). A forma deixou de depender do Tesseract (Preparar, envio e assinatura). A trilha e o histórico deixaram de dizer "reconhecido como documento de identificação" ("Documento pessoal (CNH): frente e verso fotografados pela câmera do navegador", com o tipo escolhido por quem assina). A selfie com documento segue com as próprias conferências. Ajuda (6 artigos), `docs/modulos/auth-document.md` e `CLAUDE.md` atualizados. **Falta decidir**: a Política de privacidade (5.2 e 5.3) e o Acordo de tratamento de dados (6.3) ainda descrevem o reconhecimento automatizado (OCR) das fotos do documento pessoal; e os detalhes do envelope do remetente ainda dizem "Fotos tiradas pela câmera do navegador e reconhecidas como documento de identificação" (mudar o texto pede build). | `AuthMethodTest` (qualquer foto aceita nos dois lados, inclusive vazia, pequena, em pé, o verso como frente e a mesma foto nos dois lados, sem rodar o OCR; trilha e histórico sem "reconhecido"; documento pessoal oferecido e enviado sem o Tesseract), `TaxIdAndSelfieTest`, `S3StorageTest`, `TrailSampleTest`, `MobileAppFixturesTest` (fixture `me.json` do núcleo do app do iPhone com o documento disponível) e a suíte inteira numa cópia isolada (677: 676 passando e 1 ignorado); vue-tsc, eslint e pint. Produção: só PHP e textos (sem build nem migração), fila e agendador reiniciados, Preparar com o documento disponível, artigo da ajuda no ar e log sem erros |
| API sem e-mail para quem recebe pelo WhatsApp ou SMS (16/11/2026, a seu pedido: "remova também a exigência do e-mail de todo destinatário, quando a assinatura se dá através do envio por WhatsApp ou SMS, sem recusar o envelope"): a tela Preparar e o app do iPhone já dispensavam o e-mail; a API v1 (`POST /api/v1/envelopes`) exigia `recipients[i][email]` de todos e recusava o envelope com 422. Agora o e-mail só é obrigatório para quem recebe por e-mail (o padrão); com `channel=whatsapp` ou `sms`, o `phone` é obrigatório e o e-mail, dispensado, com as mensagens em português. Contrato (`OpenApiSpec`, `docs/openapi.yaml`) e artigos da API (Endpoints da API, Fluxo de assinatura pela API) atualizados. | `AuthMethodTest::test_api_does_not_require_the_email_of_who_receives_by_sms_or_whatsapp` (envio por SMS sem e-mail, com o convite pelo SMS; celular exigido no WhatsApp; e-mail exigido por e-mail, com as mensagens em português), `ApiReferenceTest` e a suíte inteira; contrato novo servido em docs.odsign.com.br/api/openapi.yaml |
| Cantos iguais nos e-mails e na trilha em PDF (17/11/2026, a seu pedido: os quatro cantos de todo objeto com o mesmo raio, só nos e-mails e na trilha): saiu o canto superior esquerdo reto dos modelos. Trilha e comprovante: caixa do hash, quadro de certificação (ICP-Brasil), provas de integridade e cartões dos anexos com raio 8 nos quatro cantos (o fundo da foto acompanha, com 7 em cima), e o ponto da situação redondo; o selo segue só com as linhas de cima e da esquerda. E-mail: botão e caixa de mensagem com raio 10 e os 6 ícones de `public/email` refeitos com raio 12 (`scripts/icons/mail.mjs`); as imagens do e-mail levam `?v=` do conteúdo (`EnvelopeNotification::image`), para o proxy de imagens do Gmail não mostrar o ícone antigo. O app mantém o canto reto | trilha do `TrailSampleTest` (com ICP-Brasil e comprovante) e e-mail de convite renderizados antes e depois e conferidos canto a canto (PDF em 300 dpi pelo Ghostscript, e-mail no Chromium); 776 testes (775 passando e 1 ignorado), pint, vue-tsc e eslint |
| Nome do envelope e do documento assinado (17/11/2026, a seu pedido: "Remova do títulos automáticos dos documentos o texto 'Assine:'... o nome dos documentos assinados para ser o nome do documento original + '-ODSign'"): ao carregar o primeiro documento, o nome sugerido do envelope passou a ser só o nome do arquivo, sem a extensão (era "Assine: contrato.pdf", agora "contrato"; nos modelos segue sem sugestão), e o **Documento assinado** baixa como `<nome do documento original>-ODSign.pdf` (com vários documentos, o primeiro; o `.tsr` do carimbo acompanha, também no ZIP e no LEIA-ME) no app, na página de assinatura, na API e no app do iPhone (`ProofPackage::signedName`). Os nomes saem limpos (`App\Support\Downloads`: sem `\ / : * ? " < > |`, até 120 caracteres) e o `Content-Disposition` leva o nome com acentos em UTF-8 no `filename*`, com a reserva sem acentos no `filename`, sempre entre aspas como antes (o app do iPhone passou a ler o `filename*`). Original, comprovante e trilha completa seguem com o nome do envelope. Central de ajuda (5 artigos) e contrato da API (`api:spec`) atualizados | `DownloadNamesTest` (nome sugerido, segundo documento, nome já escolhido e modelo; download pelo link e pelo remetente com acento e dois-pontos; ZIP e LEIA-ME; cabeçalho seguro contra aspas, "%" e quebra de linha); nomes de 5 envelopes concluídos da produção conferidos só por leitura; 779 testes (778 passando e 1 ignorado), os 26 do núcleo do iPhone no Docker, pint, vue-tsc e eslint |
| Logotipo vertical no menu do app e hover de **Nova pasta** (17/11/2026, a seu pedido: "Ajuste a logotipo do sidebar do app para utilizar o mesmo formato da logotipo do superadmin (logo vertical) e tamanho" e "Ajuste APENAS O BOTÃO DE NOVA PASTA para não usar background em hover, e ajustar a cor do texto (mais claro/mais escuro) no hover"): o menu lateral aberto do app mostra a versão vertical em cor (`public/brand/odsign-vertical-cor.svg`, copiada do manual com a negativa, `AppLogo vertical`) com 120 px de largura, no mesmo lugar e tamanho da do Superadmin (só sem o selo), e o botão de recolher fica no canto de cima, como lá; recolhido segue só o símbolo e, no celular, a horizontal do cabeçalho. **Nova pasta** não tem mais fundo no hover: o texto e o ícone passam de ultramar para nanquim (o mesmo escurecer do botão em ultramar). Com o logotipo maior, o menu de quem é Superadmin (com o link no rodapé) rolava de 3 a 5 px numa tela de 694 px de altura com Envelopes ou Configurações abertos; a seu pedido, o fim da lista ficou com 8 px no computador (eram 16; no celular, igual), e agora sobram 5 px com Configurações aberto e 3 px com Envelopes aberto e 4 pastas (cada pasta a mais ocupa 38 px e volta a rolar) | demo isolada a 1534 × 694, 1440 × 900 e 390 px, aberto e recolhido (logotipo de 120 × 102 px em x 67,5 e y 20, e o do Superadmin, 120 × 135 px em x 68 e y 20; cor e fundo de Nova pasta medidos antes e depois do hover; rolagem do menu medida antes e depois do ajuste); 779 testes (778 passando e 1 ignorado), pint, vue-tsc e eslint; build publicado em produção |
| Mona Sans em tudo (17/11/2026, a seu pedido: "Aplique a font-family `Mona Sans` no app/superadmin/etc arquivos pdf gerados, paginas publicas, website etc"): a Mona Sans (GitHub, SIL OFL) substituiu a Inter e a Outfit no app, no Superadmin, nas páginas de assinatura, no site e na central de ajuda (`@fontsource/mona-sans` 400, 400 itálico, 500, 600 e 700; os pacotes da Inter e da Outfit saíram) e a Museo Sans nos e-mails (os mesmos arquivos do build), na trilha e no comprovante em PDF (TTF oficiais da v2.0.27, com `fontHeightRatio` 1/1,41 e o `vertical-align` do ponto da situação e dos símbolos do selo e do rodapé ajustados, para tudo ficar onde o modelo põe) e no carimbo, nas rubricas e no selo dos campos desenhados pela TCPDF (`monasans400`/`500`/`600`). As fontes da Museo saíram de `resources/fonts` (seguem em `docs/identidade-visual/00-fontes` e no histórico). Também na Mona Sans: a imagem de compartilhamento do site e os cabeçalhos dos modelos do WhatsApp, regerados (vão em mensagens reais e estavam com a logo antiga e a Inter), e o app do iPhone (`brand.php`, `Theme.swift`, `project.yml`; vale a partir do próximo build do CI) | trilha, comprovante, documento assinado e um exemplo com selos nos campos e rubricas gerados antes e depois e comparados a 220 dpi (mesmo número de páginas e mesmas posições); demo isolada: app, Superadmin, página de assinatura, site, central de ajuda e e-mail só com a Mona Sans (fontes carregadas e arquivos baixados) e sem rolagem lateral nova a 390, 1024 e 1280 px; e-mail renderizado em produção apontando para os 4 arquivos; 779 testes (778 passando e 1 ignorado), pint, vue-tsc e eslint; build publicado em produção, workers e agendador reiniciados. O app do iPhone não foi compilado aqui (só no CI do macOS) |
| Revisões de IA no Superadmin (18/11/2026, a seu pedido): item próprio do menu (`/superadmin/revisoes`, módulo `superadmin.system`) com todas as revisões pela IA, antes espalhadas em Funcionalidades (Revisar módulo, Últ. revisão, aba Outros módulos) e Integrações (Revisar integração): abas Interface, Funcionalidades, Superadmin, Outros módulos, Integrações e Histórico (`ReviewCatalog`), indicadores, pílulas, faixa **Revisando agora** com a **fila** (pedir com uma em andamento põe na fila; a próxima começa sozinha quando a atual termina, `ModuleReviewService::startNext`), **Revisão completa** da interface e **Revisar todos** por categoria, gaveta com Cancelar, Tirar da fila e Revisar de novo, aviso do sino abrindo a revisão (`?revisao=`); nova categoria **Interface (UI/UX)** com cinco áreas (`InterfaceReviewCatalog`: componentes e design system, Painel Superadmin, app dos clientes, assinatura e acesso, celular e acessibilidade), prompt próprio de design de produto e frontend e registro em `docs/interface/` | `ModuleReviewTest` (página, fila, revisão completa, histórico, interface e catálogo) e `NotificationCenterTest` (link do aviso), suíte completa verde (783); `vue-tsc`, `eslint`, `pint` e build; telas conferidas na demo isolada (1534 × 694 com o menu aberto e recolhido, 1440 e celular de 390 px, sem rolagem lateral nem erro no console) e em produção pelo navegador, com os dados reais (pendência baixa sem alerta: só alta ou média pede atenção); a primeira revisão completa da interface foi iniciada pela página em 18/11/2026 |

### Pendências resolvidas

- ~~Bug no fluxo de assinatura (anterior ao site): quando o último signatário conclui, `CompletionService` emite link novo para todos e `SigningController::finish` redireciona com o link antigo, que já não vale (404 "Link inválido.").~~ Resolvido: na conclusão o link atual continua valendo até a própria validade (`Recipient::issueToken(keepCurrent: true)`), coberto por `EnvelopeFlowTest::test_last_signer_stays_on_the_same_page_and_sees_the_signed_document` (conferido na revisão do e-mail de 12/11/2026).
- Sem cancelamento/downgrade pelo próprio cliente (é pelo suporte). **Resolvido em 13/11/2026:** Cancelar plano e Desfazer cancelamento em Configurações › Plano e cobrança (`App\Services\Billing\PlanCancellation`, `docs/modulos/contratacao-online.md`).
- Correção de envelope só é permitida enquanto ninguém assinou (regra simplificada). **Resolvido:** desde 15/11/2026 a correção vale com assinaturas: quem já assinou fica como está, cada mudança vai ao histórico, e há Desistir da correção (`docs/modulos/envelopes-send.md`).
- Forma de autenticação (11/11/2026): o reconhecimento do documento pessoal foi calibrado só com imagens sintéticas; acompanhar as fotos reais pelas linhas "Documento pessoal recusado na assinatura." do log (só medidas e motivo, sem imagem nem texto lido) e ajustar `IdDocumentService` (nitidez, luz) e os pesos de `IdDocumentClassifier`. Não há verificação de identidade (rosto, validade, nome): só a presença de um documento de identificação do lado pedido. **Resolvido:** desde 16/11/2026 o servidor aceita qualquer foto da frente e do verso (sem OCR, qualidade, lado nem foto repetida; decisão de produto), então não há reconhecimento a calibrar (`docs/modulos/auth-document.md`).
- Desempenho no Windows (bind mount) é lento (~5 s/req); em Linux/VPS isso some. Em produção use Nginx + PHP-FPM. **Resolvido:** não se aplica: a produção roda na VPS Linux (o servidor do PHP é tratado em `docs/instalacao.md`).
- O container `app` roda o servidor embutido do PHP direto (`php -S` com o `server.php` do Laravel, 4 workers via `PHP_CLI_SERVER_WORKERS`), não o `artisan serve`; ainda assim `MAIL_HOST`/`GOTENBERG_URL` devem estar no `.env`. **Resolvido:** é estado, não pendência: está em "Estado da produção" e em `docs/instalacao.md`.
