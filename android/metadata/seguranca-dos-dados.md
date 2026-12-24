# Segurança dos dados (Play Console › Conteúdo do app › Segurança dos dados)

Respostas do formulário, iguais às da privacidade do iPhone (`ios/metadata/privacidade.md`) e ao que o app faz. Revisar
com o encarregado (DPO) e com a Política de privacidade (2.18, de 16/12/2026, que já fala dos apps do iPhone e do Android) antes
de enviar.

**O app coleta ou compartilha dados do usuário?** Sim (coleta). **Compartilha com terceiros?** Não (o ODSign trata os
dados como operador do cliente; prestadores que processam em nome do ODSign não contam como compartilhamento).

**Os dados são criptografados em trânsito?** Sim (só HTTPS; texto puro desligado). **O usuário pode pedir a exclusão?**
Sim: Configurações › Excluir minha conta no app e pela web (link da página de exclusão: `https://odsign.com.br/privacidade`,
decisão do dono em 30/11/2026; a política precisa explicar o pedido de exclusão também para o Android e pela web).
**Criação de contas:** o app permite criar conta (desde o login nativo de 30/11/2026: e-mail confirmado por
código, nome, sobrenome, empresa opcional e senha, ou a conta Google; sem celular desde 07/12/2026) e entrar com e-mail e senha, com o Google ou com o celular confirmado e um código (1.6.0). Revisar
estas respostas e a Política de privacidade com o dono antes do próximo envio.

| Tipo de dado (categoria do Google) | Coletado | Compartilhado | Opcional | Finalidade |
|---|---|---|---|---|
| Informações pessoais › Nome | Sim | Não | Não (é a conta) | Funcionalidade do app, gerenciamento da conta |
| Informações pessoais › Endereço de e-mail | Sim | Não | Não | Funcionalidade do app, gerenciamento da conta |
| Informações pessoais › Número de telefone (celular de Meu perfil, também para entrar; destinatários com WhatsApp ou SMS; fora do cadastro desde 07/12/2026, a partir da próxima versão do app) | Sim | Não | Sim | Funcionalidade do app, gerenciamento da conta |
| Informações pessoais › Outras informações (CPF ou CNPJ dos contatos da conta, na tela Contatos, desde a 1.4.0) | Sim | Não | Sim | Funcionalidade do app |
| Fotos e vídeos › Fotos (fotos e digitalizações escolhidas viram o documento enviado) | Sim | Não | Sim | Funcionalidade do app |
| Arquivos e documentos (documentos enviados para assinatura) | Sim | Não | Não | Funcionalidade do app |
| IDs do dispositivo ou outros (token do push, só com o push ligado) | Sim | Não | Sim | Funcionalidade do app |

Não coletados: localização, contatos (o seletor do Android entrega só o e-mail ou o celular escolhido, que vira
destinatário; os contatos digitados na tela Contatos são os da conta no ODSign: conferir se entram também em Contatos),
histórico de navegação, informações financeiras, saúde, mensagens, áudio, atividade no app para análise,
diagnóstico e identificadores de publicidade. O app não tem anúncios nem SDK de análise; o Firebase só é iniciado com o
push ligado e só para as notificações.

**Outras declarações:** sem anúncios; público-alvo 18 anos ou mais; app não destinado a crianças; sem compras no app; não
é app de governo nem financeiro; permissões: internet, notificações e biometria (o desbloqueio fica no aparelho).
**Classificação do conteúdo (IARC):** Utilitários/produtividade, sem violência, sexo, linguagem, drogas, apostas,
interação entre usuários nem compartilhamento de localização: classificação Livre.
