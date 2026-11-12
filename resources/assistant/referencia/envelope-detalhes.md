# Detalhes do envelope

## Para que serve
É a página de um envelope específico. Nela você:
- acompanha quem já assinou, visualizou ou recusou;
- consulta os dados e o histórico do envelope;
- baixa os documentos e as provas;
- reenvia, corrige, anula, copia ou elimina o envelope.

## Onde fica
- No menu **Envelopes**, clique no envelope desejado.
- Para voltar à lista, use o link **Envelopes** no topo da página.

## Quem pode ver e quem pode alterar
- **Ver, baixar e fazer uma cópia:** quem enxerga o envelope na lista de envelopes.
  - O remetente vê os envelopes que enviou e os que recebeu.
  - O administrador e o visualizador podem ver os envelopes de toda a conta.
- **Alterar** (reenviar, corrigir, anular, eliminar, restaurar, reprocessar provas e ver o documento pessoal dos signatários): só o administrador da conta ou o remetente que enviou o envelope.
- Mensagens de bloqueio:
  - "Você não tem acesso a este envelope.": o envelope não está visível para você. Peça acesso a um administrador ou ao remetente.
  - "Você não tem permissão para alterar este envelope.": você pode ver o envelope, mas a ação é exclusiva do remetente ou de um administrador.

## Cabeçalho
- **Status do envelope:**
  - **Aguardando outras pessoas**: o envelope está em andamento, inclusive durante uma correção.
  - **Eliminado**: o envelope foi eliminado.
  - Nos demais casos, aparece o estado atual, por exemplo concluído ou recusado.
  - Se o envelope estiver em andamento e tiver prazo, aparece também "· Expira em" seguido da data.
- **Nome do envelope** (assunto).
- **De:** nome do remetente. Ao clicar, abre um e-mail para ele.
- **ID** com os 8 primeiros caracteres. Clique para copiar o identificador completo. A confirmação é "Identificador do envelope copiado." O ID completo também aparece na aba **Detalhes**.

## Botões principais
Aparece apenas um destes botões, conforme a situação:
- **Assinar**: aparece quando chegou a sua vez de assinar, ou seja, você é o destinatário atual. Abre a tela de assinatura.
- **Continuar editando**: aparece em rascunhos, para quem pode alterar o envelope. Leva à preparação do envelope.
- **Reenviar**: aparece em envelopes em andamento que não estão em correção, para quem pode alterar o envelope. Envia o envelope de novo aos destinatários. A confirmação é "**"[assunto]" foi reenviado aos destinatários.**"

## Menu de mais ações (ícone de três pontos)
As opções do menu variam conforme o estado do envelope, o seu perfil e o seu plano. As ações disponíveis são:
- **Corrigir** (remetente ou administrador):
  - Leva à preparação com a mensagem "Faça as correções e envie novamente."
  - Enquanto o envelope estiver em correção, aparece o aviso **Em correção**: "Os destinatários não conseguem assinar até você reenviar."
  - Para retomar a correção, use o link **Continuar correção**.
  - Ao enviar, a confirmação é "Correções enviadas aos destinatários."
- **Anular** (remetente ou administrador):
  - Abre uma janela que pede o motivo. O motivo é obrigatório e aceita até 200 caracteres.
  - Se o motivo ficar em branco, aparece "Informe o motivo da anulação."
  - A confirmação é "**"[assunto]" foi anulado.**"
  - Depois disso, a página mostra o aviso **Envelope anulado** com "Motivo:" e o texto informado.
- **Fazer uma cópia** (qualquer pessoa que vê o envelope): cria um novo rascunho e abre a preparação. A confirmação é "Cópia criada como rascunho."
- **Salvar como modelo**:
  - Só está disponível quando o plano inclui modelos.
  - Cria um modelo a partir do envelope. A confirmação é "Modelo criado a partir do envelope."
- **Histórico**: abre o histórico completo, descrito mais abaixo.
- **Eliminar** (remetente ou administrador):
  - A confirmação é "Envelope eliminado." com o botão **Desfazer**.
  - Se a exclusão for feita a partir desta página, você volta para a lista de envelopes.
  - Na eliminação em lote pela lista, envelopes em andamento não são eliminados. O aviso é "em curso não foram alterados (anule antes)".
- **Restaurar** (para envelopes eliminados): a confirmação é "Restaurado."

## Aba **Destinatários**
- O número ao lado do nome da aba é a quantidade de destinatários.
- Se a ordem de assinatura estiver ligada, aparece "Ordem de assinatura ativada" e o número da ordem ao lado de cada pessoa.
- Para cada destinatário, a lista mostra:
  - o nome, com o selo **Atual** se for a vez dessa pessoa;
  - o e-mail;
  - o telefone, quando houver, com o canal **WhatsApp** ou **SMS**;
  - os selos **Código pelo WhatsApp** ou **Código por SMS**, se essa verificação estiver ativa para a pessoa;
  - a forma de autenticação escolhida;
  - o link **Ver documento pessoal**, quando houver fotos do documento (só para o remetente ou um administrador);
  - "Motivo:" com o texto informado, se a pessoa recusou.
- Situação de cada destinatário:
  - "Recusou em [data]"
  - "Assinado em [data]", ou "Cópia enviada em [data]" para quem só recebe cópia
  - "Visualizou em [data]"
  - "[tipo] — enviado em [data]"
  - Apenas o tipo do destinatário, quando o envelope ainda não foi enviado a ele.

### Documento pessoal do signatário
- A janela **Documento pessoal de [nome]** mostra as fotos tiradas pela câmera do navegador e reconhecidas como documento de identificação.
- Cada foto vem com o lado (frente ou verso), o tipo de documento, a data e o código SHA-256.
- As mesmas fotos também vão nos anexos da trilha de assinaturas do documento assinado.
- Cada visualização fica registrada no histórico do envelope, por exemplo: "[usuário] visualizou a frente do documento pessoal de [nome]".

## Aba **Detalhes**
- Campos sempre exibidos: **Nome do envelope**, **Identificador** (completo), **De**, **Enviado**, **Última alteração** e **Mensagem** (aparece "—" se não houver mensagem).
- **Concluído**: aparece só quando o envelope foi concluído.
- **Hash SHA-256 do documento assinado**: aparece depois da conclusão, com o link **verificar**, que abre a verificação pública do documento.
- **Provas do envelope** aparecem em envelopes concluídos que têm provas. Veja a seção abaixo.

## Provas (carimbo do tempo e selo)
São duas provas:
- **Carimbo do tempo independente — FreeTSA (RFC 3161)**: atesta que aquela versão do documento já existia na data e hora indicadas. Mostra:
  - "Emitido pela FreeTSA em" seguido da data;
  - a **Série**.
- **Selo eletrônico ICP-Brasil do ODSign**: identifica a empresa que emitiu o comprovante e permite verificar a integridade do comprovante. Mostra:
  - **Emitente**, **CNPJ**, "Selado em" e **AC emissora**.

Estado de cada prova:
- **Emitido e verificado** (carimbo) ou **Selado e verificado** (selo): a prova foi emitida.
- **Pendente**: aparece "Aguardando emissão", às vezes com o horário da próxima tentativa. No carimbo, a página informa que o envelope já está concluído e que a hora do carimbo será a da emissão pela FreeTSA.
- **Falhou**: aparece "Motivo:" com a causa, a quantidade de tentativas e a data da última tentativa.
- **Não aplicado**: aparece "A integração não estava ativa quando o envelope foi concluído."

Como reprocessar:
- O botão **Reprocessar** aparece para o remetente ou um administrador quando a prova está pendente ou falhou.
- A confirmação é "Carimbo do tempo enviado para reprocessamento." ou "Selo eletrônico enviado para reprocessamento."
- Se a prova já tiver sido emitida, aparece "Esta prova já foi emitida e é preservada como está." Nesse caso não há nada a fazer.

Outros pontos:
- Na lateral, o bloco **Provas** resume as duas provas como **Carimbo FreeTSA** e **Selo ICP-Brasil**, com a data de emissão, **Pendente**, **Falhou** ou **Não aplicado**. O link **Ver detalhes** leva à aba **Detalhes**.
- Se aparecer "Credencial de desenvolvimento (fictícia): sem validade jurídica.", a prova não tem valor legal. Procure o suporte.

## Aba **Histórico**
- Mostra as 8 atividades mais recentes, da mais nova para a mais antiga.
- O botão **Abrir histórico completo** abre a janela **Histórico do envelope**, com:
  - **Assunto**, **Documentos**, **ID do envelope**, **Destinatários**, **Data de envio**, **Estado**, **Criado em** e **Titular**;
  - **Hash SHA-256 (original / assinado)**;
  - a tabela **Atividades**, com as colunas **Hora**, **Usuário** (com a origem e o IP), **Ação**, **Atividade** e **Estado**.
- Botões da janela:
  - **Imprimir**;
  - **Baixar comprovante**, que aparece depois da conclusão.

## Documentos e downloads (lateral)
- Em **Documentos**, cada arquivo aparece com o nome, o número de páginas e o tamanho. Clique para abrir o arquivo em outra aba.
- Antes da conclusão, só é possível baixar o **Documento original** ("Ainda não concluído").
- Depois da conclusão, os downloads disponíveis são:
  - **Documento assinado**: o documento com a trilha de assinaturas no final.
  - **Documento original**: como foi enviado, antes das assinaturas. Se o envelope tiver vários documentos, eles vêm juntos em um único PDF, na ordem do envelope.
  - **Relatório**: o comprovante com as provas de integridade. Aparece quando o comprovante está disponível.
  - **Trilha completa (.zip)**: reúne o documento assinado, o original, o comprovante (selado, quando houver selo), o carimbo do tempo (.tsr) com os certificados para verificação, e um arquivo LEIA-ME. O LEIA-ME traz os códigos SHA-256, as instruções de verificação e o link de verificação on-line.
- Todo download fica registrado no histórico do envelope.
- Se aparecer "O certificado ainda não está disponível." ou "O carimbo do tempo ainda não foi emitido.", aguarde e tente de novo mais tarde.

## Dúvidas comuns
- **Não aparece o botão Assinar.** O botão só aparece quando é a sua vez na ordem de assinatura e o envelope foi enviado para o seu e-mail.
- **Não aparece o botão Reenviar.** O botão não aparece:
  - em envelopes em correção (termine a correção e envie);
  - em envelopes concluídos, anulados ou rascunhos;
  - para quem não é o remetente nem administrador.
- **O carimbo do tempo está "Pendente".** A emissão é tentada automaticamente. Se o carimbo ainda estiver pendente quando você baixar a trilha completa, o LEIA-ME orienta a baixar o pacote de novo mais tarde. O remetente ou um administrador pode usar **Reprocessar**.
- **O documento assinado não tem a trilha no final.** Isso acontece em envelopes mais antigos:
  - Enquanto o envelope não tiver provas emitidas, o download **Documento assinado** junta o documento e o comprovante em um único PDF.
  - Se já houver carimbo ou selo emitido, o documento sai sem o comprovante, porque juntar os arquivos invalidaria as provas. Nesse caso, o comprovante completo está na **Trilha completa (.zip)**.
- **Não vejo o "Ver documento pessoal".** O link só aparece para o remetente ou um administrador, e apenas quando o signatário enviou fotos do documento.
- **Como conferir se o documento é autêntico?** Use o link **verificar**, ao lado do Hash SHA-256 na aba **Detalhes**, ou siga as instruções do LEIA-ME da trilha completa.
