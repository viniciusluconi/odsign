# Detalhes do envelope: acompanhar, reenviar, corrigir, anular e baixar

## Para que serve
Nesta tela você acompanha um envelope: quem já assinou e quem ainda falta, o histórico de atividades e as provas de integridade. Também é aqui que você baixa os documentos e reenvia, corrige, anula ou elimina o envelope.

## Onde fica
- Em **Envelopes**, clique no envelope desejado.
- Para voltar à lista, use o link **Envelopes** no topo da página.

## Quem pode ver e quem pode alterar
- **Ver e baixar:** só quem enxerga o envelope na lista de Envelopes. Ter o link não é suficiente.
  - O remetente vê os envelopes que enviou e os que recebeu.
  - O administrador e o visualizador podem ver os envelopes de toda a conta.
- **Alterar** (reenviar, corrigir, anular, eliminar, restaurar e reprocessar provas): só o **administrador** da conta ou a **pessoa que enviou** o envelope. O **visualizador** pode ver e baixar, mas não alterar.
- **Fotos do documento pessoal ou selfie** dos signatários: visíveis apenas para o remetente do envelope ou para o administrador.
- Mensagens de permissão:
  - "**Você não tem acesso a este envelope.**": a pessoa não enxerga esse envelope. Peça a um administrador da conta ou ao remetente.
  - "**Você não tem permissão para alterar este envelope.**": só o remetente ou um administrador pode fazer essa ação.

## Cabeçalho
- **Status:**
  - **Aguardando outras pessoas**: o envelope foi enviado, visualizado ou está em correção.
  - **Eliminado**: o envelope foi eliminado.
  - Nos demais casos, aparece o estado do envelope (por exemplo, concluído, recusado ou anulado).
- Se o envelope estiver em andamento e tiver prazo, aparece **· Expira em** seguido da data.
- Logo abaixo ficam o nome do envelope e **De:** com o nome do remetente.
- **ID** mostra o início do identificador. Clique nele para copiar o identificador completo. Aparece o aviso "**Identificador do envelope copiado.**"

## Botões principais
Aparece no máximo um destes botões, conforme a situação:

- **Assinar**: aparece quando é a sua vez de assinar, ou seja, você é o destinatário atual. O botão abre a tela de assinatura.
- **Continuar editando**: aparece em rascunhos, para quem pode alterar o envelope. O botão leva à preparação do envelope.
- **Reenviar**: aparece para envelopes em andamento, para quem pode alterar o envelope.
  - Não aparece enquanto o envelope está em correção.
  - Após reenviar, aparece a mensagem "**"[nome do envelope]" foi reenviado aos destinatários.**"

O botão de três pontinhos (**Mais ações**) reúne as demais opções. Elas variam conforme o estado do envelope e a sua permissão. Veja a seção "Ações do menu Mais ações".

## Avisos no topo
- **Envelope anulado**: mostra **Motivo:** com a justificativa informada na anulação.
- **Em correção**: mostra "Os destinatários não conseguem assinar até você reenviar." e o link **Continuar correção**, que leva à tela de preparação.

## Aba Destinatários
A aba mostra a quantidade de destinatários no título. Para cada pessoa aparece:

- **Ordem de assinatura:** quando está ativada, aparece **Ordem de assinatura ativada** e o número da ordem de cada pessoa.
- **Nome e e-mail.** O selo **Atual** indica de quem é a vez agora.
- **Telefone**, com o canal (**SMS** ou **WhatsApp**). Os selos **Código pelo WhatsApp** ou **Código por SMS** indicam que a pessoa recebe um código por esse canal.
- **Forma de autenticação** escolhida. Se a pessoa enviou fotos, aparece o link **Ver documento pessoal** ou **Ver selfie**.
- **CPF ou CNPJ** informado. Se for obrigatório e ainda não tiver sido preenchido, aparece "Vai informar o CPF ou CNPJ antes de assinar".
- **Motivo:** aparece em vermelho quando a pessoa recusou.
- **Situação** da pessoa:
  - **Recusou em** [data]
  - **Assinado em** [data], ou **Cópia enviada em** [data] para quem só recebe cópia
  - **Visualizou em** [data]
  - [tipo do destinatário] **— enviado em** [data]
  - Apenas o tipo do destinatário, quando ainda não foi enviado

### Ver documento pessoal / selfie
- A janela tem o título **Documento pessoal de [nome]** ou **Selfie com documento de [nome]**.
- Cada foto mostra o lado (frente, verso ou selfie), o tipo de documento, a data e o código SHA-256.
- As fotos também vão nos anexos da trilha de assinaturas do documento assinado.
- Na selfie, o sistema detecta o rosto na moldura, mas **não compara o rosto com a foto do documento**.
- **Cada visualização fica registrada no histórico do envelope.**

## Aba Detalhes
- **Campos:** **Nome do envelope**, **Identificador** (completo), **De**, **Enviado**, **Última alteração**, **Concluído** (quando houver) e **Mensagem**.
- **Hash SHA-256 do documento assinado:** aparece após a conclusão, com o link **verificar** para conferir a autenticidade do documento.
- **Provas do envelope:** aparecem em envelopes concluídos que têm provas. São duas:
  - **Carimbo do tempo independente — FreeTSA (RFC 3161)**
  - **Selo eletrônico ICP-Brasil do ODSign**

### Situações de cada prova
- **Emitido e verificado** (carimbo) ou **Selado e verificado** (selo):
  - O carimbo mostra a data de emissão e a série.
  - O selo mostra o emitente, o CNPJ, a data e a AC emissora.
- **Pendente**: aparece "Aguardando emissão", às vezes com o horário da nova tentativa.
  - No carimbo, aparece também: "O envelope já está concluído; a hora do carimbo será a da emissão pela FreeTSA."
- **Falhou**: mostra **Motivo:** e o número de tentativas.
- **Não aplicado**: aparece "A integração não estava ativa quando o envelope foi concluído."
- Se aparecer "Credencial de desenvolvimento (fictícia): sem validade jurídica.", a prova não tem valor jurídico.

### Reprocessar uma prova
- O botão **Reprocessar** aparece em provas pendentes ou com falha, para o remetente do envelope ou para o administrador.
- Mensagens:
  - Sucesso: "**Carimbo do tempo enviado para reprocessamento.**" ou "**Selo eletrônico enviado para reprocessamento.**"
  - "**Esta prova já foi emitida e é preservada como está.**": a prova já está emitida e não pode ser refeita.

## Aba Histórico
- Mostra as 8 atividades mais recentes.
- O botão **Abrir histórico completo** abre a janela **Histórico do envelope**, com:
  - **Assunto**, **Documentos**, **ID do envelope**, **Destinatários**, **Data de envio**, **Estado**, **Criado em**, **Titular** e **Hash SHA-256 (original / assinado)**.
  - A tabela **Atividades**, com as colunas **Hora**, **Usuário** (com a origem e o IP), **Ação**, **Atividade** e **Estado**.
- Botões da janela:
  - **Imprimir**
  - **Baixar comprovante**: aparece quando o envelope já tem documento final.
- O histórico registra também cada download e cada visualização de documento pessoal.

## Área Documentos (lateral)
**Antes da conclusão** só existe o **Documento original**, com a indicação "Ainda não concluído".

**Depois da conclusão** aparecem:
- **Documento assinado**: "Com a trilha de assinaturas no final".
- **Documento original**: "Como foi enviado, antes das assinaturas". Se o envelope tiver vários documentos, eles vêm juntos num único PDF, na ordem do envelope.
- **Relatório**: "Comprovante com as provas de integridade". Aparece quando existe comprovante.
- **Trilha completa (.zip)**: reúne o documento assinado, o original, o comprovante (selado, quando houver), o carimbo do tempo (.tsr) com os certificados públicos para verificação e um arquivo **LEIA-ME.txt** com instruções de verificação.

Cada download fica registrado no histórico. Se aparecer "**O certificado ainda não está disponível.**", o comprovante ainda não foi gerado. Tente novamente mais tarde.

### Provas (lateral)
- Em envelopes concluídos com provas, a lateral mostra **Carimbo FreeTSA** e **Selo ICP-Brasil**.
- Cada um traz a situação: a data de emissão, **Pendente**, **Falhou** ou **Não aplicado**.
- O link **Ver detalhes** abre a aba Detalhes.

## Ações do menu Mais ações
As opções mostradas dependem do estado do envelope e da sua permissão.

- **Anular:** pede o motivo da anulação. O motivo é obrigatório e tem até 200 caracteres.
  - Sem motivo, aparece "**Informe o motivo da anulação.**"
  - Após anular, aparece "**"[nome do envelope]" foi anulado.**" e o aviso **Envelope anulado** passa a aparecer no topo.
- **Corrigir:** leva à tela de preparação com a mensagem "**Faça as correções e envie novamente.**"
  - Enquanto o envelope está em correção, os destinatários não conseguem assinar.
  - Ao enviar novamente, aparece "**Correções enviadas aos destinatários.**"
- **Fazer cópia:** cria um rascunho a partir do envelope, com a mensagem "**Cópia criada como rascunho.**"
- **Salvar como modelo:** aparece se o seu plano inclui modelos. Mensagem: "**Modelo criado a partir do envelope.**"
- **Eliminar:** mostra "**Envelope eliminado.**" com a opção **Desfazer**. Se você eliminar a partir desta tela, o sistema volta para a lista de Envelopes.
- **Restaurar:** recupera um envelope eliminado, com a mensagem "**Restaurado.**"
- **Histórico:** abre o histórico completo.

## Dúvidas comuns
- **Por que não aparece o botão Assinar?** Ainda não é a sua vez (ordem de assinatura), você já assinou ou o envelope não está aguardando a sua assinatura.
- **Por que não aparece Reenviar?** Você não é o remetente nem administrador, o envelope não está em andamento ou está em correção. Nesse último caso, use **Continuar correção** e envie novamente.
- **Não vejo o documento pessoal do signatário.** Só o remetente do envelope e o administrador da conta veem essas fotos.
- **O carimbo está Pendente.** O sistema tenta novamente sozinho. O remetente ou o administrador também pode usar **Reprocessar**. Baixe a **Trilha completa (.zip)** de novo depois que o carimbo for emitido.
- **Como provar que o documento não foi alterado?** Use o link **verificar** ao lado do hash em **Detalhes**, ou siga as instruções do LEIA-ME que vem na **Trilha completa (.zip)**.
- **O documento assinado não tem a trilha no final.** Em envelopes antigos, a trilha fica no comprovante.
  - Nesses envelopes, enquanto não houver prova emitida, o **Documento assinado** já vem junto com o comprovante.
  - Com prova emitida, os arquivos não são juntados para preservar a prova. Nesse caso, baixe a **Trilha completa (.zip)**.
