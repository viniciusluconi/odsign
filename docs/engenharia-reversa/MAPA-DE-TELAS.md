# Mapa de telas e rotas — referência observada

Fonte: navegação autenticada na conta própria (plano *Business Pro Trial*, idioma pt-PT, site NA4) em 09–10/11/2026.
Legenda: **[observado]** visto na tela/rede/DOM · **[inferido]** dedução · **[doc]** documentação pública do eSignature REST API v2.1.
Evidências em `evidencias/telas/NN-*.jpeg` (DOM mascarado antes de cada captura).

## Sitemap

```text
/send/home ........................ Início (dashboard pessoal)
/send/documents ................... Acordos (lista de envelopes)
   ?view=agreements|drafts|inprogress|completed|deleted   (pasta)
   &sent=by_me  &search=<texto>  &type=envelopes
/send/documents/details/{envelopeId}[?returnTo=...] ... Detalhes do envelope (abas Destinatários | Detalhes)
   └─ modal "Histórico do envelope" (auditoria + Transferir certificado)
/send/prepare/{envelopeId}?isNew=true ........ Preparar — passo 1 "Configurar envelope"
/send/prepare/{envelopeId}/add-fields ........ Preparar — passo 2 "Adicionar campos" (editor)
/send/prepare-template/{templateId} .......... Criar/editar modelo (mesmo assistente, com nome/descrição e "Função")
/send/templates ................................ Modelos (lista)
/sign/app?site=…&ti=<token>&insession=1 ....... Experiência de assinatura ("Rever e concluir")
/send/reports/dashboards/admin|me ............. Relatórios — painéis
/send/reports/all ............................. Relatórios — catálogo (17)
/send/reports/{tipo}/{id} (ex.: /6/S6) ........ Relatório individual (filtros + executar)
/send/preferences/{general|regional|contacts|notifications|delegation|sending-sections|custom-fields|…}
/admin/admin-dashboard ........................ Admin — descrição geral
/admin/{users|add-user|permission-sets|groups|billing|security-settings|signing-settings|
        sending-settings|reminders-expirations|audit-log|connect|branding-upsell|…}
```

Navegação global [observado]: cabeçalho fixo de 64 px com logotipo, abas **Início · Acordos · Modelos · Relatórios · Admin**, contador do trial ("27 dias restantes" + "Ver planos"), ícones Tarefas, Ajuda e avatar com iniciais (menu: nome, e-mail, nº da conta, *Gerir perfil*, *As minhas preferências*, *Encerrar sessão*). Rodapé: seletor de idioma + links legais.

## Telas

### 1. Início — `/send/home` ([01](evidencias/telas/01-home.jpeg))
- Saudação "Bem-vindo(a) de volta, {nome}" + botão **Iniciar** (menu) e atalhos *Obter assinaturas*, *Assinar documento*, *Utilizar modelo de envelope*.
- Card **Tarefas** (estado vazio: "Ainda não tem nenhuma tarefa").
- **Atividade de acordos**: últimos 4–5 envelopes com assunto, tempo relativo ("Há 3 dias") e estado.
- **Descrição geral**: contadores clicáveis *A aguardar por outras pessoas*, *Expira em breve*, *Concluído* (dados de `reports/dashboard`).
- Estados: carregando (progressbar "A carregar..."), vazio, com dados.

### 2. Acordos (lista) — `/send/documents` ([02](evidencias/telas/02-acordos-lista.jpeg), [15](evidencias/telas/15-lista-apos-envio.jpeg), [24](evidencias/telas/24-lista-aguardando-destinatario.jpeg), [27](evidencias/telas/27-lista-selecao-em-lote.jpeg), [29](evidencias/telas/29-pasta-eliminado.jpeg))
- Barra lateral (280 px, recolhível): **Iniciar agora**, *Todos os acordos*, *Rascunhos*, *Em curso*, *Concluído*, *Eliminado*, *Pastas* (menu ⋯: Adicionar pasta, Encontrar pasta), *PowerForms*, *Enviar em massa* (cadeado = recurso pago).
- Título da pasta (32 px) + "Acesso partilhado" (dropdown de contas delegadas).
- Pesquisa com sugestão "Ver todos os resultados para …" → `?search=`.
- Chips de filtro removíveis: **Data** (=: Últimos 12 meses / 6 meses / 30 dias / 7 dias / 24 horas), **Remetente** (Enviado por mim), **Estado** (A corrigir, Anulado, Concluído, Em curso, Recusado), **Vistas rápidas** (A aguardar por outros, Ação necessária, Expira em breve, Falha na autenticação), **Filtros** (painel: aplicados/disponíveis, Pesquisa avançada).
- Tabela: checkbox, **Nome** (assunto + "Para: destinatários"), **Estado** (ícone + texto, ou barra de progresso + "A aguardar por {nome}" / "É necessário assinar"), **Última alteração** (data + hora), botão de ação primária contextual e menu ⋮. Ícone "Mostrar ou ocultar campos" (seleção de colunas).
- Ação primária por estado [observado]: Concluído → **Transferir**; Anulado/Recusado → **Copiar**; Em curso aguardando outro → **Reenviar**; aguardando o próprio usuário → **Assinar**.
- Seleção em lote → barra com contagem: *Add to folder N envelopes*, *Mais ações* (Transferir propriedade, Exportar como CSV, Eliminar).
- Paginação: 5/10/25/50 por página, anterior/seguinte.

### 3. Detalhes do envelope — `/send/documents/details/{id}` ([06](evidencias/telas/06-envelope-aba-detalhes.jpeg), [25](evidencias/telas/25-detalhes-em-curso-menu.jpeg))
- Cabeçalho: estado ("Concluído", "A aguardar por outras pessoas" + "Expira em dd/mm/aaaa"), assunto (h3), "De: {remetente}", botão *Identificador do envelope* (copiar), ação primária e menu ⋮.
- Abas **Destinatários (N)**: lista por ordem de roteamento (número, nome, e-mail, papel/estado "Assinado em …", "É necessário assinar — Enviado em …", marcador "Atual"), botão "Local da assinatura"; **Detalhes**: nome, ID, de, enviado, última alteração, mensagem, documentos.
- Lateral: miniatura da 1ª página (`page_image?max_width=380`) + nome do documento + nº de páginas.
- Menu ⋮ (concluído): Imprimir, Add to folder, Reencaminhar, Copiar, Guardar como modelo, Histórico, Transferir propriedade, Exportar como CSV, Eliminar.
- Menu ⋮ (em curso): Reenviar, Add to folder, Copiar, Guardar como modelo, **Anular**, Histórico, Transferir propriedade, Exportar como CSV, Eliminar, Transferir, Imprimir. ("Corrigir" não apareceu no plano trial — [inferido] depende de permissão/plano.)

### 4. Histórico do envelope (modal tela cheia) ([05](evidencias/telas/05-historico-envelope.png))
- Grade 2 colunas: Assunto, Documentos anexados, ID, Destinatários, Data de envio, Estado, Data de criação, Data do estado, Fuso horário, Titular, Local.
- Tabela **Atividades**: Hora · Utilizador (+ origem `api:`/`web:` e IP) · Ação · Atividade (frase) · Estado.
- Rodapé: *Imprimir*, *Transferir certificado*.

### 5. Preparar — Configurar envelope — `/send/prepare/{id}` ([07](evidencias/telas/07-preparar-configurar-envelope.jpeg), [08](evidencias/telas/08-preparar-papel-destinatario.jpeg), [09](evidencias/telas/09-preparar-preenchido.jpeg), [13](evidencias/telas/13-preparar-ordem-assinatura.jpeg))
- Cabeçalho simplificado: ✕ (Guardar e fechar), trilho "Configurar envelope > Adicionar campos", Ajuda, ⚙ Opções avançadas, CTA **Seguinte: Adicionar campos**.
- Banner de sugestões ("Reveja 1 sugestão…").
- Seções acordeão: **Adicionar documentos** (dropzone + *Carregar*: Computador, Use a Template, Box, Dropbox, Google Drive, OneDrive; cartão do documento ordenável com menu: Aplicar modelos, Substituir, Transferir, Mudar o nome, Eliminar, Edição rápida, Ver), **Adicionar destinatários** (Sou o único signatário; Definir a ordem de assinatura; cartão por destinatário com ordem, Nome*, E-mail*, papel, Personalizar → código de acesso / mensagem privada; Adicionar destinatário; Menu → Adicionar da lista de contactos), **Adicionar mensagem** (Assunto* 100 car., Mensagem 10 000 car., contadores), Categoria (tipo de acordo), Frequência dos lembretes.
- Modal **Opções avançadas**: Privilégios (assinar em papel; alterar responsabilidade/delegar), Lembretes automáticos, Término (padrão 120 dias, dias personalizados, alerta de expiração), Assinatura responsiva, Comentários.

### 6. Preparar — Adicionar campos (editor) — `/send/prepare/{id}/add-fields` ([10](evidencias/telas/10-editor-campos.jpeg), [11](evidencias/telas/11-editor-campo-assinatura.jpeg), [12](evidencias/telas/12-editor-painel-propriedades.jpeg), [14](evidencias/telas/14-editor-dois-destinatarios.jpeg))
- 3 colunas: **paleta** (seletor de destinatário com cor, biblioteca "Campos Standard", busca), **documento** (SVG com páginas, zoom), **miniaturas** (por documento, menu por página: Rodar, Eliminar, Edição rápida).
- Barra: Alternar funcionalidade global, Edição rápida, Anular/Refazer, Copiar/Colar, Zoom (25–400 %, Ajustar à largura), Linha (riscar), Documentos, Comentário, Ações (Editar mensagem/destinatários/documentos).
- Cabeçalho: ✕, ←, trilho, Pré-visualizar, **Enviar**.

### 7. Experiência de assinatura — `/sign/app` ([17](evidencias/telas/17-assinatura-rever-concluir.jpeg)–[23](evidencias/telas/23-adotar-assinatura-carregar.jpeg))
- Cabeçalho escuro "Rever e concluir" + **Concluir** (split button: Outras ações → Terminar mais tarde, Atribuir a outra pessoa, Anular/Recusar, Imprimir e assinar) + ⋮ (O meu documento, Ver histórico, Ver certificado (PDF), Informações da sessão, Ajuda, Acerca, Denunciar abuso).
- Documento centralizado com carimbo "Envelope ID: …" no topo; etiqueta-guia **Iniciar → Assinar** à esquerda apontando o próximo campo obrigatório; tooltip "Obrigatório - Assinar aqui".
- Barra direita: Resumir (IA), Pesquisar, Ver páginas, Comentário, Transferir, Imprimir, Zoom ±.
- Rodapé fixo "Pronto para terminar?" quando todos os obrigatórios estão preenchidos.
- Modal **Adotar a sua assinatura**: Nome completo*, Iniciais*, abas SELECIONAR ESTILO (pré-visualização "Assinado por:" + ID curto; "Mudar o estilo" com ~8 fontes cursivas) · DESENHAR (canvas, ecrã inteiro) · CARREGAR (GIF/JPG/PNG/BMP até 3 MB); texto de consentimento; **Adotar e assinar** / Cancelar.

### 8. Modelos — `/send/templates` ([30](evidencias/telas/30-modelos-lista.jpeg), [31](evidencias/telas/31-modelo-criar.jpeg), [32](evidencias/telas/32-envelope-a-partir-de-modelo.jpeg))
- Lateral: **Criar modelo**, Os meus modelos, Partilhado comigo, Favoritos, Todos, Eliminado, Pastas, Pastas partilhadas, Modelos de fluxo de trabalho.
- Tabela ordenável: ★ favorito, Nome, Proprietário, Data de criação, Última alteração, Pastas, **Utilizar** + ⋮ (Editar, Mover, Partilhar com pastas, Copiar, Eliminar, Transferir, Histórico, Partilhar com utilizadores, Transferir propriedade).
- "Criar modelo" cria rascunho e abre `/send/prepare-template/{id}` (Nome do modelo, Descrição, mesmas seções; destinatário tem **Função** + nome/e-mail opcionais). Fechar → diálogo "Guardar as suas alterações?" (Rejeitar / Guardar).
- "Utilizar" cria envelope com o modelo aplicado ("1 modelo aplicado").

### 9. Relatórios ([33](evidencias/telas/33-relatorios-painel.jpeg), [34](evidencias/telas/34-relatorio-envelopes.jpeg))
- Painéis: *O meu painel* / *Painel do administrador* (Utilização de envelopes — gráfico 30 dias por estado; Sucesso; Tempo de execução).
- Catálogo (17): Envelope (8), Destinatário (2), Utilização (7), Personalizado (0), Transferências.
- Relatório: filtros (intervalo, tipo de data, estado, remetente), Editar colunas, **Executar relatório**, Guardar como; colunas ID, Assunto, Estado, Remetente, Destinatário, Enviado, Última atividade, Concluído, Tempo de conclusão.

### 10. Preferências do usuário — `/send/preferences/*` ([35](evidencias/telas/35-preferencias-geral.jpeg), [36](evidencias/telas/36-preferencias-notificacoes.jpeg))
- Geral (conta padrão, cartão de identificação, privacidade, log de API, sons), Definições regionais (fuso, 18 formatos de data/hora, idioma), Contactos (livro de endereços + Adicionar contacto), Preferências de notificação (remetente/destinatário — ver `NOTIFICACOES.md`), Delegação, Acesso partilhado, Secções de envio, Campos personalizados, Correspondência de modelos, Origens do documento.

### 11. Admin — `/admin/*` ([37](evidencias/telas/37-admin-descricao-geral.jpeg), [38](evidencias/telas/38-admin-adicionar-utilizador.jpeg))
- Menu: CONTA (Plano e faturação, Perfil de conta, Segurança, Regionais, Imagem de marca, Selos, Atualizações), UTILIZADORES E GRUPOS (Utilizadores, Perfis de permissão, Grupos), ASSINAR E ENVIAR (Assinatura, Envio, E-mail, Transferência de propriedade, Retenção, Lembretes e expiração, Comentários, Campos personalizados), INTEGRAÇÕES (App Center, MCP, Connect/webhooks, Apps e chaves, Uso da API, CORS), AÇÕES DO ACORDO, AUDITORIA (Registos de auditoria, Ações em massa).
- Utilizadores: tabela (Nome/e-mail, Adicionado, Estado, Perfil de permissão, Grupos, Ações), filtros, *Adicionar utilizador* (assistente: e-mail → informações do perfil → segurança → perfil de permissão e grupos), *Baixar usuários*.
- Perfis de permissão padrão: **DS Admin**, **DS Sender**, **DS Viewer**.
- Plano e faturação: uso, dias restantes, plano, ID, site, Fechar conta, histórico.
- Registos de auditoria: data, utilizador, descrição, campo, valor antigo/novo, exportar CSV.
- Connect (webhooks): configurações, chaves, OAuth, publicar, registos.

## Estados de tela comuns
| Estado | Como aparece [observado] |
|---|---|
| Carregando | `progressbar` "A carregar..." / spinner roxo centralizado (assinatura) |
| Vazio | Ilustração + título + frase ("Ainda não tem nenhuma tarefa"; "Sem configurações") |
| Erro | Toast/alerta inline; nenhum erro forçado durante a coleta |
| Sucesso | Toast "Sucesso: {assunto} foi reenviado/anulado/eliminado." |
