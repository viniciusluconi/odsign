# Histórico de versões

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

