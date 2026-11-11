# Histórico de versões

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

