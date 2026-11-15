# Detalhes do envelope: acompanhar, reenviar, corrigir, anular e baixar

## Para que serve
Nesta tela você acompanha um envelope específico. Nela você pode:
- ver quem já assinou e quem ainda falta;
- consultar os dados e o histórico do envelope;
- conferir as provas de integridade;
- baixar os documentos;
- tomar ações como reenviar, corrigir ou anular.

## Onde fica
- Vá em **Envelopes** e clique no envelope desejado.
- Para voltar à lista, use o link **Envelopes**, com a seta, no topo da página.

## Quem pode ver e quem pode alterar
- **Ver e baixar:** só quem enxerga o envelope na lista de Envelopes.
  - Cada usuário vê os envelopes que enviou e os que recebeu.
  - **Administrador** e **visualizador** podem ver todos os envelopes da conta.
- **Alterar** (reenviar, corrigir, anular, eliminar, restaurar, reprocessar provas, ver fotos e arquivos dos signatários): só o **remetente** do envelope ou um **administrador** da conta.
- Um visualizador, ou um remetente que não enviou aquele envelope, consegue ver, mas não alterar.
- Mensagens de bloqueio:
  - "Você não tem acesso a este envelope." significa que a pessoa não enxerga esse envelope na lista. Peça a um administrador ou ao remetente.
  - "Você não tem permissão para alterar este envelope." significa que só o remetente ou um administrador pode fazer essa ação.

## Topo da página
**Situação do envelope**, na primeira linha:
- **Aguardando outras pessoas**: o envelope está em andamento, inclusive durante uma correção. Se houver prazo, aparece também "· Expira em" com a data.
- **Eliminado**: o envelope está na lixeira.
- Nos demais casos aparece o estado do envelope, por exemplo concluído, recusado ou anulado.

**Nome do envelope**: é o título da página.

**De:**
- Mostra o nome do remetente. Clicar no nome abre um e-mail para ele.

**ID**
- Mostra os primeiros caracteres do identificador, seguidos de "…".
- Clicar copia o identificador completo e mostra o aviso "Identificador do envelope copiado.".

## Botões principais
Aparece no máximo um destes botões, conforme a situação:
- **Assinar**: aparece quando é a sua vez de assinar, ou seja, quando você é o destinatário atual. Leva direto para a assinatura.
- **Continuar editando**: aparece em rascunhos, para quem pode alterar. Abre a preparação do envelope.
- **Reenviar**: aparece em envelopes em andamento, para quem pode alterar, mas **não aparece durante uma correção**. Ao reenviar, surge a mensagem "\"[nome do envelope]\" foi reenviado aos destinatários.".

**Mais ações** (botão de três pontinhos):
- Reúne as outras ações, como abrir o histórico e anular.
- As opções mudam conforme o estado do envelope e a sua permissão.
- A criação de modelo a partir do envelope só aparece quando o recurso de modelos está disponível para a conta.

## Avisos no topo
**Envelope anulado**
- Mostra "Motivo:" seguido do motivo informado na anulação.

**Em correção**
- Texto: "Os destinatários não conseguem assinar até você reenviar."
- O link **Continuar correção** volta para a edição.

## Aba Destinatários
O nome da aba mostra a quantidade de destinatários.

**Ordem de assinatura**
- Com a ordem ativada, aparece "Ordem de assinatura ativada" e cada pessoa tem o seu número na ordem.
- A etiqueta **Atual** marca quem está na vez.

**Informações de cada pessoa**, quando houver:
- nome e e-mail;
- celular, com o canal (**SMS** ou **WhatsApp**) e as etiquetas **Código pelo WhatsApp** ou **Código por SMS**;
- forma de autenticação;
- papel, por exemplo "Assina como …";
- CPF ou CNPJ informado. Se ainda não informou: "Vai informar o CPF ou CNPJ antes de assinar";
- rubrica: "Rubrica todas as páginas" ou "Rubricou as páginas em [data]";
- "Documentos pedidos:" com a lista do que foi solicitado;
- "Motivo:" com o motivo, se a pessoa recusou.

**Situação de cada pessoa**, na etiqueta à direita:
- "Convite enviado em [data]"
- "Visualizou em [data]"
- "Assinado em [data]", ou "Cópia enviada em [data]" para quem recebe só cópia
- "Recusou em [data]"

**Fotos e arquivos dos signatários** (só para o remetente ou um administrador):
- **Ver documento pessoal** ou **Ver selfie** mostra as fotos tiradas pela câmera do navegador, com tipo, lado, data e código SHA-256.
  - Na selfie, o sistema detecta o rosto na moldura, mas **não compara o rosto com a foto do documento**.
  - As fotos também vão nos anexos da trilha de assinaturas do documento assinado.
- **Ver o arquivo enviado** ou **Ver os N arquivos enviados** mostra os documentos que a pessoa enviou antes de assinar, com os botões **Abrir** e **Baixar**.
  - Esses arquivos ficam guardados cifrados.
  - A trilha de assinaturas lista o nome e o SHA-256 de cada um.
- Cada visualização, abertura ou download fica registrado no histórico do envelope.

## Aba Detalhes
**Dados do envelope**
- **Nome do envelope**, **Identificador** completo, **De** (nome e e-mail), **Enviado**, **Última alteração**, **Concluído** (quando houver) e **Mensagem**. Sem mensagem, aparece "—".

**Hash SHA-256 do documento assinado**
- Aparece só após a conclusão.
- O link **verificar** abre a verificação pública do documento.

**Provas do envelope** (envelopes concluídos), com dois itens:
- **Carimbo do tempo independente — FreeTSA (RFC 3161)**
- **Selo eletrônico ICP-Brasil do ODSign**

**Situações possíveis de cada prova**
- **Emitido e verificado**, no carimbo, ou **Selado e verificado**, no selo.
  - O carimbo mostra a data de emissão e a série.
  - O selo mostra o emitente, o CNPJ, a data e a AC emissora.
- **Pendente**: aparece "Aguardando emissão", às vezes com "nova tentativa às [hora]".
  - No carimbo, a hora registrada será a da emissão pela FreeTSA. O envelope já está concluído mesmo assim.
- **Falhou**: mostra "Motivo:" e o número de tentativas.
- **Não aplicado**: aparece "A integração não estava ativa quando o envelope foi concluído."

**Reprocessar**
- Aparece para o remetente ou um administrador quando a prova está pendente ou falhou.
- Mensagens de sucesso: "Carimbo do tempo enviado para reprocessamento." ou "Selo eletrônico enviado para reprocessamento."
- Se a prova já tiver sido emitida: "Esta prova já foi emitida e é preservada como está." Nesse caso não há nada a fazer.

**Credencial de desenvolvimento**
- Se aparecer "Credencial de desenvolvimento (fictícia): sem validade jurídica.", a prova foi gerada com uma credencial de teste.

## Aba Histórico
- A aba mostra as 8 atividades mais recentes, das mais novas para as mais antigas.
- **Abrir histórico completo** abre a janela **Histórico do envelope**. A mesma janela também fica no menu **Mais ações**.

**Resumo no topo da janela**
- **Assunto**, **Documentos**, **ID do envelope**, **Destinatários**, **Data de envio**, **Estado**, **Criado em**, **Titular**.
- **Hash SHA-256 (original / assinado)**: os códigos do documento original e do assinado.

**Tabela Atividades**
- Colunas **Hora**, **Usuário** (com a origem e o IP), **Ação**, **Atividade** e **Estado**.

**Botões no rodapé**
- **Imprimir**.
- **Baixar comprovante**: aparece após a conclusão.

## Documentos para baixar (coluna lateral)
**Antes da conclusão**
- Só existe **Documento original**, com a indicação "Ainda não concluído".

**Depois da conclusão**
- **Documento assinado**: "Com a trilha de assinaturas no final".
- **Documento original**: "Como foi enviado, antes das assinaturas".
  - Se o envelope tiver vários documentos, eles vêm juntos em um único PDF, na ordem do envelope.
- **Relatório**: "Comprovante com as provas de integridade", quando disponível.
- **Trilha completa (.zip)**, com:
  - documento assinado e original;
  - comprovante, que vem selado quando houver selo;
  - arquivo do carimbo do tempo (.tsr), com os certificados para verificação, quando emitido;
  - arquivo **LEIA-ME.txt** com os códigos SHA-256 e as instruções de verificação.

Todo download fica registrado no histórico do envelope.

## Provas (coluna lateral, envelopes concluídos)
- **Carimbo FreeTSA** e **Selo ICP-Brasil** aparecem com uma destas indicações: a data de emissão, **Pendente**, **Falhou** ou **Não aplicado**.
- **Ver detalhes** abre a aba Detalhes.

## Outras ações e o que acontece depois
**Anular**
- É preciso informar um motivo de até 200 caracteres. Sem motivo, aparece "Informe o motivo da anulação.".
- Depois de anular:
  - surge a mensagem "\"[nome do envelope]\" foi anulado.";
  - o topo passa a mostrar o aviso **Envelope anulado** com o motivo.

**Corrigir**
- Leva para a preparação, com a mensagem "Faça as correções e envie novamente.".
- Enquanto a correção não é enviada, os destinatários não conseguem assinar.
- Se você salvar e fechar, aparece "Correção salva. Os destinatários só voltam a assinar depois de você enviar as correções.".
- Ao enviar, aparece "Correções enviadas aos destinatários.".
- As alterações feitas na correção entram na trilha do envelope.

**Duplicar**
- Cria uma cópia como rascunho e mostra "Cópia criada como rascunho.".

**Criar modelo a partir do envelope**
- Mostra "Modelo criado a partir do envelope.".

**Eliminar**
- Mostra "Envelope eliminado." com a opção **Desfazer**, e volta para a lista.
- Restaurar mostra "Restaurado.".

## Dúvidas comuns
**"Não aparece o botão Reenviar."**
- O botão só aparece para o remetente ou um administrador.
- Ele também some durante uma correção. Nesse caso, termine a correção e envie.

**"Não consigo ver as fotos do documento ou a selfie."**
- Só o remetente do envelope ou um administrador da conta as vê.

**"Uma prova está pendente."**
- O sistema tenta novamente sozinho e mostra o horário da próxima tentativa.
- Quem pode alterar o envelope também pode clicar em **Reprocessar**.
- No .zip, um carimbo pendente vem indicado. Basta baixar o pacote de novo mais tarde.

**"Como confirmo que o documento não foi alterado?"**
- Use o link **verificar**, ao lado do hash na aba Detalhes.
- Ou siga as instruções do arquivo LEIA-ME.txt, que vem na **Trilha completa (.zip)**.

**"Por que o documento assinado de um envelope antigo veio diferente?"**
- Em envelopes antigos, a trilha pode não estar no final do documento.
- Nesses casos, o **Documento assinado** junta o documento e o comprovante, se ainda não houver prova emitida.
- Se já houver prova emitida, vem só o documento final, e o restante fica no .zip.
