# Detalhes do envelope: acompanhar, reenviar, corrigir, anular e baixar

## Para que serve
Nesta tela você acompanha um envelope: quem já assinou, quem falta, o que aconteceu e quando, e baixa os documentos. As ações disponíveis dependem da situação do envelope e do seu perfil.

## Onde fica
- Vá a **Envelopes** e clique no envelope desejado.
- Para voltar à lista, use o link **Envelopes** no topo da tela.

## Quem pode ver e quem pode alterar
- **Ver e baixar:** só quem enxerga o envelope na lista de envelopes.
  - Cada pessoa vê os envelopes que enviou e os que recebeu.
  - Administradores e visualizadores podem ver os envelopes de toda a conta.
- **Alterar** (reenviar, corrigir, anular, eliminar, restaurar, reprocessar provas): só o remetente do envelope ou um administrador da conta.
- **Fotos do documento pessoal e arquivos enviados por quem assina:** só o remetente do envelope e os administradores da conta.
- **Fazer uma cópia** do envelope: qualquer pessoa que tenha acesso a ele.
- **Salvar como modelo:** qualquer pessoa que tenha acesso ao envelope, se o plano da conta incluir modelos.
- Mensagens de bloqueio:
  - "Você não tem acesso a este envelope.": a pessoa não enxerga esse envelope na lista. Peça ao remetente ou a um administrador.
  - "Você não tem permissão para alterar este envelope.": a pessoa pode ver o envelope, mas não é o remetente nem administrador. Peça a um deles para fazer a alteração.

## Topo da tela
- **Situação** em destaque:
  - **Aguardando outras pessoas**: o envelope foi enviado e ainda falta alguém assinar.
  - Situação de correção: o envelope está sendo corrigido.
  - **Eliminado**: o envelope foi para a lixeira.
  - Nos demais casos, aparece a situação atual, por exemplo concluído ou anulado.
- **Expira em [data]**: aparece enquanto o envelope está em andamento e tem prazo de expiração.
- **Nome do envelope** e **De:** com o nome do remetente.
- **ID** com os primeiros caracteres do identificador. Clique nele (**Copiar identificador**) para copiar o identificador completo. Aparece o aviso "Identificador do envelope copiado.".

## Botão principal (um por situação)
Aparece no máximo um botão principal, conforme a situação:
- **Assinar**: aparece quando é a sua vez de assinar, ou seja, você é o destinatário atual. O botão abre a assinatura.
- **Continuar editando**: aparece em rascunhos, para quem pode alterar. Leva de volta à preparação do envelope.
- **Continuar correção**: aparece em envelopes em correção, para quem pode alterar.
- **Reenviar**: aparece em envelopes em andamento, fora da correção, para quem pode alterar. O convite é enviado de novo e aparece a mensagem "\"[nome do envelope]\" foi reenviado aos destinatários.".
- **Baixar**: aparece em envelopes concluídos e baixa o documento assinado.
- **Restaurar**: aparece em envelopes eliminados, para quem pode alterar. Aparece a mensagem "Restaurado.".

## Menu ⋮ (Mais ações)
O botão de três pontos reúne as outras ações. As opções variam conforme a situação do envelope, o seu perfil e o plano:
- **Ver o histórico completo** do envelope.
- **Corrigir:** o envelope entra em correção e você vai para a preparação com o aviso "Faça as correções e envie novamente.".
  - Enquanto estiver em correção, a tela mostra o aviso **Em correção**: "Ninguém consegue assinar até as correções serem enviadas."
  - Se você salvar e fechar sem enviar, aparece "Correção salva. Os destinatários só voltam a assinar depois de você enviar as correções."
  - Ao enviar as correções, aparece "Correções enviadas aos destinatários."
  - Se alguém já assinou, os documentos do envelope ficam travados na correção.
- **Anular:** é preciso informar o motivo, com até 200 caracteres.
  - Sem motivo, aparece o erro "Informe o motivo da anulação.".
  - Depois de anular, aparece "\"[nome do envelope]\" foi anulado." e a tela passa a mostrar o aviso **Envelope anulado** com o motivo informado.
- **Fazer uma cópia:** cria um novo rascunho e mostra "Cópia criada como rascunho.".
- **Salvar como modelo** (quando o plano inclui modelos): cria o modelo e mostra "Modelo criado a partir do envelope.".
- **Eliminar:** mostra "Envelope eliminado." com a opção **Desfazer**.
  - Envelopes em andamento precisam ser anulados antes de serem eliminados.
  - Na eliminação de vários envelopes de uma vez pela lista, os que estão em andamento são ignorados e aparece "… em curso não foram alterados (anule antes).".

## Aba Destinatários
- O número ao lado do nome da aba indica quantos destinatários o envelope tem.
- **Ordem de assinatura ativada**: aparece quando a ordem está ligada. Cada pessoa mostra o seu número na ordem.
- O selo **Atual** marca quem está na vez de assinar.
- Informações de cada destinatário, quando existirem:
  - E-mail e celular, com o canal de envio (**SMS** ou **WhatsApp**).
  - Selos **Código pelo WhatsApp** ou **Código por SMS**, quando há código de confirmação.
  - Forma de autenticação. Quem pode alterar o envelope vê também o link **Ver documento pessoal** ou **Ver selfie**.
  - Papel na assinatura, por exemplo "Assina como …".
  - CPF ou CNPJ. Se ainda não foi informado, aparece "Informa o CPF ou CNPJ antes de assinar".
  - Rubrica: **Rubrica todas as páginas**, ou "Rubricou as páginas em [data e hora]" depois que a pessoa rubricou.
  - **Documentos pedidos:** com a lista dos documentos solicitados. Quem pode alterar o envelope vê o link **Ver o arquivo enviado** ou **Ver os N arquivos enviados**.
  - **Motivo:** o motivo da recusa, quando a pessoa recusou.
- Situação de cada destinatário:
  - "Convite enviado em …"
  - "Visualizou em …"
  - "Assinado em …" ou, para quem só recebe cópia, "Cópia enviada em …"
  - "Recusou em …"

### Janela de documento pessoal ou selfie
- Mostra as fotos tiradas pela câmera do navegador, com o lado do documento, o tipo, a data e o SHA-256 de cada foto.
- Na selfie, o sistema detecta o rosto na moldura, mas não compara o rosto com a foto do documento.
- As fotos também vão nos anexos da trilha de assinaturas do documento assinado.
- Cada visualização fica registrada no histórico do envelope.

### Janela "Documentos enviados por [nome]"
- Lista os arquivos que a pessoa enviou antes de assinar, com nome, tamanho, data e SHA-256.
- Use **Abrir** para ver o arquivo ou **Baixar** para salvá-lo.
- Os arquivos ficam guardados cifrados. Cada abertura ou download fica registrado no histórico.

## Aba Detalhes
- Mostra **Nome do envelope**, **Identificador**, **De**, **Enviado**, **Última alteração**, **Concluído** (quando houver) e **Mensagem**.
- **Hash SHA-256 do documento assinado**: aparece depois da conclusão, com o link **verificar** para conferir o documento.
- **Provas do envelope** (envelopes concluídos):
  - **Carimbo do tempo independente — FreeTSA (RFC 3161)**: atesta que aquela versão do documento já existia na data e hora indicadas.
  - **Selo eletrônico ICP-Brasil do ODSign**: identifica a empresa emitente do comprovante e permite verificar a integridade.
- Situações possíveis de cada prova:
  - **Emitido e verificado** (carimbo) ou **Selado e verificado** (selo): mostra os dados da emissão.
  - **Pendente**: mostra "Aguardando emissão" e o horário da próxima tentativa, quando houver. No carimbo, o envelope já está concluído; a hora do carimbo será a da emissão.
  - **Falhou**: mostra o motivo e o número de tentativas.
  - **Não aplicado**: "A integração não estava ativa quando o envelope foi concluído."
- **Reprocessar**: aparece para quem pode alterar o envelope, em provas que ainda não foram emitidas.
  - Ao reprocessar, aparece "Carimbo do tempo enviado para reprocessamento." ou "Selo eletrônico enviado para reprocessamento.".
  - Se a prova já tiver sido emitida, aparece "Esta prova já foi emitida e é preservada como está.". Nesse caso não há nada a fazer.
- O aviso "Credencial de desenvolvimento (fictícia): sem validade jurídica." indica que a prova foi emitida com uma credencial de teste.

## Aba Histórico
- Mostra as 8 atividades mais recentes, da mais nova para a mais antiga.
- **Abrir histórico completo** abre a janela **Histórico do envelope**:
  - Dados gerais: **Assunto**, **Documentos**, **ID do envelope**, **Destinatários**, **Data de envio**, **Estado**, **Criado em**, **Titular** e **Hash SHA-256 (original / assinado)**.
  - **Atividades**: tabela com **Hora**, **Usuário** (com a origem e o IP), **Ação**, **Atividade** e **Estado**. No celular aparecem só a hora e a atividade; na impressão aparecem todas as colunas.
  - **Imprimir** imprime o histórico.
  - **Baixar comprovante** aparece depois da conclusão.

## Quadro Documentos (lateral)
- **Antes da conclusão:** só aparece **Documento original**, com a indicação "Ainda não concluído".
- **Depois da conclusão:**
  - **Documento assinado**: o documento com a trilha de assinaturas no final.
  - **Documento original**: como foi enviado, antes das assinaturas. Se o envelope tem vários documentos, eles saem juntos num único PDF, na ordem do envelope.
  - **Relatório**: o comprovante com as provas de integridade, quando disponível.
  - **Trilha completa (.zip)**: reúne o documento assinado, o original, o comprovante (selado, se houver selo), o carimbo do tempo (.tsr, se emitido) e um arquivo LEIA-ME com instruções de verificação.
- Cada download fica registrado no histórico do envelope.

## Quadro Provas (lateral, envelopes concluídos)
- Mostra **Carimbo FreeTSA** e **Selo ICP-Brasil**.
- A situação de cada um aparece como a data de emissão, **Pendente**, **Falhou** ou **Não aplicado**.
- **Ver detalhes** leva à aba **Detalhes**.

## Dúvidas comuns
- **Não vejo o botão Reenviar ou Corrigir.** Só o remetente do envelope ou um administrador vê esses botões. **Reenviar** também não aparece enquanto o envelope está em correção.
- **Ninguém consegue assinar.** Verifique se o envelope está **Em correção**. Os destinatários só voltam a assinar depois que as correções forem enviadas.
- **Não consigo eliminar um envelope em andamento.** Anule o envelope primeiro e depois elimine.
- **Eliminei sem querer.** Use **Desfazer** logo após eliminar. Depois disso, abra o envelope eliminado e clique em **Restaurar**; é preciso ser o remetente ou administrador.
- **O carimbo ou o selo está Pendente ou Falhou.** Quem pode alterar o envelope pode clicar em **Reprocessar** na aba **Detalhes**. A trilha completa (.zip) pode ser baixada de novo depois que a prova for emitida.
- **Não vejo as fotos do documento pessoal nem os arquivos enviados.** Elas são visíveis apenas para o remetente do envelope e para os administradores da conta.
