# Histórico de versões

## [1.0.13] — 17/11/2026

### Notas da revisão

A 1.0.13 reorganiza o Superadmin e melhora o dia a dia das contas. O Superadmin ganha o painel Hoje, a busca global, o módulo Atendimento e a página Configurações › Sistema. WhatsApp e SMS ganham as abas Conexão e Envios com falha. O "acessar como" passa a pedir motivo e termina sozinho após 60 minutos.

Nos envelopes, chegam ações em lote, Lembrar, Desistir da correção, um link fixo para compartilhar e contadores no menu. A tela inicial traz Primeiros passos, e os recursos fora do plano aparecem com cadeado. O convite de usuário passa a enviar um link para criar a senha. As ofertas pelo WhatsApp vão a todos, exceto a quem pediu para parar.

O deploy inclui seis migrações. Confira as permissões da equipe no novo módulo Atendimento.

### Alterações realizadas

- Painel Hoje no Superadmin, com busca global, sinais das contas, explicação de onde vem cada funcionalidade e conferência de permissões por módulo reforçada
- Módulo Atendimento no Superadmin para as conversas e o assistente de IA, sem acesso às credenciais das Integrações, com filas de triagem e resumo da conta na conversa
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
- Dicas e ofertas pelo WhatsApp para todos, exceto quem pediu para parar, com o pedido valendo para o número e registrado como prova, e e-mail ainda dependente do aceite
- E-mail de abertura do documento dependente só da preferência da pessoa e telas renomeadas para Preferências de notificação e Dados da empresa
- Download do original por quem já assinou e convite para conhecer o ODSign depois da assinatura
- Correção da conexão de aplicativos pelo Superadmin que é administrador de uma conta
- Padronização dos termos "excluir" e "código" nas mensagens, na central de ajuda e na base do assistente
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
- Atualização dos artigos da central de ajuda sobre documento pessoal, forma de autenticação, documentos pedidos, correção e segurança, e da referência do assistente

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
- Atualização da referência do assistente a partir das telas atuais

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
- Atualização da central de ajuda e da referência do assistente, com artigos novos sobre papel, rubrica, documentos pedidos e envio em massa, e capturas de tela refeitas

## [1.0.8] — 14/11/2026

### Notas da revisão

A 1.0.8 traz cupons de desconto e transforma Contatos em agenda da conta. Os cupons ficam em Superadmin › Planos › Cupons, com validade, limite de usos, planos e ciclos, e valem em todas as renovações. Os contatos passam a ser de toda a conta, com celular e CPF ou CNPJ, e se ligam aos destinatários em Preparar.

Os planos mostram só o que muda entre eles, e o Superadmin exibe a origem do cadastro, com a campanha UTM e o endereço de chegada. O login com o Google e as operações git do painel ficaram mais seguros, e os documentos legais passam à versão 2.9.

No deploy, rode as migrações de cupons, contatos e origem do cadastro. Antes de cada envio à Apple, renove a conta de revisão com php artisan ios:review-account.

### Alterações realizadas

- Cupons de desconto na contratação online, cadastrados em Superadmin › Planos › Cupons com validade, limite de usos, planos e ciclos
- Aplicação do cupom na página de pagamento ou pelo link ?cupom=, com o desconto valendo em todas as renovações do plano
- Oferta de cupons liberados pelo assistente de IA e aviso à equipe quando um cupom se esgota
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
- Atualização da central de ajuda e da referência do assistente sobre contatos, cupons, planos e capturas de tela
- Registro da primeira compilação do app iOS no GitHub Actions e atualização das pendências do app
- Agenda de publicações do Instagram e plano do canal do YouTube na documentação de marketing

## [1.0.7] — 13/11/2026

### Notas da revisão

A 1.0.7 amplia o acesso e o atendimento. O login ganha endereço próprio, com entrada pelo Google ou por código SMS. O Superadmin continua entrando só por e-mail. Chega o app do iPhone, com avisos de envelopes por push. O Atendimento passa a reunir o WhatsApp e os chats do app e do site, todos respondidos pelo assistente de IA.

Os planos ganham desconto, dias de teste e um período grátis que suspende a conta ao fim. O cliente pode cancelar a renovação e manter o plano até o fim do período pago. O site pede consentimento de cookies, e a gravação do resultado na entrega de webhooks foi corrigida.

No deploy, rode as migrações e configure AUTH_DOMAIN e o login com Google. Revise também o Caddy e o docker-compose e suba o worker da fila própria da IA.

### Alterações realizadas

- Lançamento do app do iPhone, com login seguro e avisos de envelopes por notificação push
- Login em endereço próprio, com entrada pelo Google ou por código SMS e abertura da sessão do app por repasse de uso único
- Restrição do Superadmin à entrada e à recuperação de senha somente por e-mail
- Novo Atendimento, que reúne as conversas do WhatsApp e os chats do app e do site, todos respondidos pelo assistente de IA
- Registro de leads vindos do chat do site e medição do custo do assistente de IA no Atendimento
- Processamento do assistente de IA em fila própria, com nova tentativa quando a conversa está travada
- Identificação de contatos do WhatsApp sem número pelo BSUID
- Desconto percentual e dias de teste grátis nos planos
- Período grátis no plano gratuito de entrada, com suspensão da conta ao fim até a contratação de um plano
- Cancelamento da renovação pelo cliente, com o plano mantido até o fim do período pago
- Aviso de consentimento de cookies no site
- Atualização das páginas legais, que passam a citar a Anthropic como suboperadora
- Correção da gravação do resultado na entrega de webhooks e tempo limite próprio para o envio
- Inclusão do painel Ajuda no layout do app e nova organização da barra lateral
- Ajustes de layout em campos, cartões, avisos e telas de envelopes e assinatura
- Atualização da central de ajuda e dos guias sobre login, planos, Atendimento e app do iPhone
- Avaliação automatizada das respostas do assistente de IA, para comparar versões das instruções
- Padronização da grafia ODSign em serviços e scripts
- Atualização das dependências do PHP e do front-end

## [1.0.6] — 12/11/2026

### Notas da revisão

A versão 1.0.6 aplica a identidade visual v2: logotipo, favicon e ícones oficiais, botões em caixa-alta, situação em pílula, e-mails no template v1.1 e a nova trilha de assinaturas com selo. O logotipo e o favicon antes enviados no Superadmin deixam de valer.

Chegam a autenticação por selfie com documento (recurso auth_selfie, conforme o plano), o pedido de CPF ou CNPJ antes de assinar e, no Chat do WhatsApp, arquivos, emojis, modelos, contatos e respostas rápidas. Os lembretes passam a contar a partir do último convite.

No deploy, rode as migrações e refaça o build do front-end. Mantenha a fila ativa para baixar os arquivos recebidos pelo WhatsApp. Recarregue também o Caddy, que agora encaminha /odsign e /orvya de ods.li.

### Alterações realizadas

- Nova forma de autenticação Selfie com documento, pela câmera frontal, com detecção do rosto na página e no servidor, conferência do documento ao lado, liberação conforme o plano e cada visualização da foto registrada na trilha
- Pedido de CPF ou CNPJ antes de assinar, marcado por signatário em Preparar e ligado por padrão, com conferência dos dígitos, suporte ao CNPJ alfanumérico e número completo na trilha de assinaturas
- Opção de CPF ou CNPJ e forma de autenticação por selfie na API, com o número informado na resposta e na documentação da API
- Envio de arquivos (imagem, vídeo, áudio e documento), emojis e respostas rápidas com atalho "/" no Chat do WhatsApp do Superadmin
- Nova conversa no Chat do WhatsApp com número ou contato da agenda (usuários, cadastros públicos e signatários) e envio de modelo aprovado para começar ou retomar a conversa depois das 24 h
- Contatos com nome salvo pela equipe, arquivos recebidos baixados e guardados cifrados (a Meta guarda só 7 dias), confirmação de leitura e aviso de "digitando" no Chat do WhatsApp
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
- Avisos da plataforma para a equipe do Superadmin: nova conta, plano contratado, conta suspensa, mensagens do WhatsApp e do Fale conosco, provedor de SMS pausado, modelo de WhatsApp reprovado, certificado do selo vencendo, revisões e trocas de versão terminadas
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
- Simplificação da lista do chat do WhatsApp no Superadmin, sem filtros, com o assistente de IA no topo e as cores da paleta
- Atualização das capturas de tela do site e da central de ajuda, com novos artigos sobre notificações e API e novas referências do assistente de IA
- Correção das datas dos testes de checkout pelo dia de Brasília e atualização da documentação e do material de identidade visual

## [1.0.4] — 11/11/2026

### Notas da revisão

A versão 1.0.4 amplia o conhecimento do assistente de IA do Chat com duas novas referências. A primeira trata dos avisos automáticos por e-mail, WhatsApp e SMS: quem recebe cada aviso e quando, códigos de verificação, cota do plano e erros comuns. A segunda trata dos planos: cartões mensal e anual, limites de usuários, envelopes, WhatsApp e SMS, funcionalidades incluídas e contratação online.

Com isso, o assistente passa a responder dúvidas frequentes sobre esses temas, como por que um signatário não recebeu mensagem no celular, por que um link antigo parou de funcionar ou por que o plano ainda não mudou após o pagamento.

Não há migrações nem configurações novas. A mudança só tem efeito onde o assistente de IA estiver ativado.

### Alterações realizadas

- Nova referência do assistente de IA sobre avisos por e-mail, WhatsApp e SMS: quem recebe cada aviso e quando, códigos de verificação, cota do plano e erros comuns
- Nova referência do assistente de IA sobre planos: cartões mensal e anual, limites de usuários, envelopes, WhatsApp e SMS, funcionalidades incluídas e contratação online
- Respostas do assistente a dúvidas frequentes, como signatário sem mensagem no celular, link antigo que parou de funcionar e plano que não mudou após o pagamento
- Encaminhamento ao suporte quando a dúvida sobre planos envolver mensagens de limite atingido, caminho no menu ou permissões por perfil

## [1.0.3] — 11/11/2026

### Notas da revisão

A versão 1.0.3 elimina a etapa de campos: em Preparar, o remetente escolhe a forma de autenticação de cada signatário (link, assinatura manuscrita, token por e-mail, SMS ou WhatsApp, ou documento pessoal fotografado com OCR local). O PDF final recebe a trilha de assinaturas, assinada com o certificado ICP-Brasil quando o selo está ativo.

A contratação ganha página de pagamento própria, com cartão, Pix e boleto. O WhatsApp ganha jornadas, Chat e assistente de IA. Chegam ainda links curtos em ods.li, telas adaptadas ao celular, a referência interativa da API v1 e o acordo de tratamento de dados (DPA).

No deploy, rode as migrações, reconstrua a imagem Docker (OCR) e configure o domínio ods.li e os dados LEGAL_* no .env. Jornadas e assistente de IA vêm desligados.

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
- Jornadas de relacionamento e boas-vindas pelo WhatsApp em número dedicado, com orçamento, grupo de controle e resultados por etapa, desligadas por padrão
- Chat em Superadmin › WhatsApp, no lugar da aba Mensagens, com tudo o que foi enviado e recebido, respostas da equipe e opções de assumir ou devolver a conversa
- Assistente de IA no Chat, desligado por padrão, que responde com base nas referências do produto e na central de ajuda e confirma a identidade por código no e-mail antes de falar de dados da conta
- Registro do aceite de dicas, novidades e ofertas, com aviso no app e opção em Meu perfil › Comunicações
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

A versão 1.0.1 reorganiza o Superadmin em Clientes, Equipe, Configurações e Painel. Ela também adiciona o WhatsApp da plataforma para convites, lembretes e códigos de verificação, integrações com Anthropic e GitHub, foto de perfil, busca global e marca personalizável.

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
- Integração com a Anthropic para revisão de módulos com IA via servidor MCP próprio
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

