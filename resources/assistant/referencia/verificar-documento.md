# Verificar documento

## Para que serve e como acessar

A página **Verificar documento** é pública. Você pode acessá-la pelo link de verificação, sem entrar na conta nem navegar pelo menu do aplicativo. Se o link já identificar o documento, a página abre com o resultado da consulta.

A verificação é a mesma para quem não tem conta e para os perfis administrador, remetente e visualizador. Não há restrição de plano nessa página.

## Verificar pelo PDF

1. Selecione **Enviar o PDF assinado ou o comprovante** e escolha o arquivo. Use o PDF do contrato final ou do comprovante selado, de até 30 MB.
2. A verificação começa assim que você escolhe o arquivo. Enquanto aparece **Calculando…**, aguarde: não é possível enviar outro arquivo nem iniciar uma consulta por hash ao mesmo tempo.
3. A página calcula o SHA-256 do PDF e mostra se ele corresponde a um arquivo registrado. Com o PDF, também pode conferir o carimbo do tempo ou o selo no próprio arquivo.

Se o arquivo for recusado, o aviso aparece logo abaixo da área de envio. Confira se selecionou um arquivo em formato PDF e se ele está dentro do limite de tamanho.

## Verificar pelo hash, sem enviar o PDF

No campo **Ou cole o hash SHA-256**, cole o código completo e selecione **Verificar hash**. A orientação do campo é **Use os 64 caracteres do hash, com números de 0 a 9 e letras de A a F.** Letras minúsculas também são aceitas; espaços antes ou depois do código são ignorados.

Se **Verificar hash** estiver desabilitado, confira a dica:

- **Cole os 64 caracteres do hash SHA-256.** Confira se o código está completo, sem espaços no meio nem caracteres fora do formato indicado.
- **Espere a verificação do PDF terminar.** Aguarde o resultado do envio antes de consultar o hash.

A consulta por hash informa se **o código** está registrado. Ela não examina o PDF que você tem em mãos. Para conferir esse arquivo específico, use a opção de envio.

## Entender o resultado

A seção **Correspondência de hash (SHA-256)** mostra o hash consultado ou calculado. O título do resultado indica o que foi encontrado:

- **Contrato final registrado e íntegro** — **O SHA-256 deste arquivo é o do contrato final registrado no envelope e impresso no comprovante.**
- **Comprovante selado registrado e íntegro** — a seção informa **O SHA-256 deste arquivo é o do comprovante selado. Contrato final vinculado:** e mostra o hash do contrato. São dois arquivos distintos: o hash do comprovante não precisa ser igual ao do contrato.
- **Selo válido, mas o arquivo não está registrado aqui** — o selo foi validado no PDF enviado, mas o hash do arquivo não corresponde a um contrato final ou comprovante selado registrado. Um selo válido, por si só, não confirma esse registro.
- **Documento não encontrado ou alterado** — não foi localizada uma correspondência. Isso não prova, por si só, que houve alteração. Se consultou por hash, confira o código; se enviou um PDF, confira se é a versão final do contrato ou o comprovante selado.

Nos dois últimos casos, a página informa **O hash SHA-256 não corresponde a nenhum contrato final nem comprovante selado. Qualquer alteração no arquivo muda o hash.** Na seção de correspondência aparece **Nenhum arquivo registrado com este SHA-256.**

## Dados do documento registrado

Quando há correspondência, a página apresenta:

- **Assunto** — assunto do envelope.
- **Envelope** — identificador do envelope.
- **Concluído em** — data e hora da conclusão.
- **Assinaturas** — quando houver assinaturas a listar, mostra o nome de cada pessoa que assinou, a data e hora e o método de assinatura.

## Carimbo do tempo

Para um documento registrado, a página mostra a situação do carimbo do tempo. Se você enviar o PDF do contrato final e houver um carimbo emitido, a página também o confere naquele arquivo.

- **Conferido agora: o carimbo da FreeTSA corresponde a este arquivo (assinatura e cadeia válidas).** O carimbo foi confirmado no PDF enviado.
- **Envie o PDF para conferir o carimbo de novo sobre os bytes do arquivo.** Há um carimbo emitido para o contrato, mas ele não foi conferido no arquivo nesta consulta. Selecione **Enviar o PDF assinado ou o comprovante** e escolha o contrato final.
- **Conferido agora: verificação do carimbo indisponível no momento (arquivo do carimbo ou certificados da FreeTSA inacessíveis no servidor). Tente de novo mais tarde.** Repita o envio mais tarde. Essa indisponibilidade não desfaz a correspondência de hash.
- Em outros casos de falha, a página mostra **Conferido agora:** seguido do motivo da verificação. Leia esse motivo separadamente do resultado do registro.

## Selo eletrônico do comprovante

Se o documento estiver registrado e não houver uma nova conferência do selo no arquivo, a página mostra a situação registrada do selo. Quando o selo é examinado no PDF enviado, aparece **Selo eletrônico ICP-Brasil — conferido agora neste arquivo**, com o resultado de três verificações:

- **Integridade do conteúdo assinado** — se o conteúdo protegido pelo selo permanece íntegro.
- **Nada acrescentado depois do selo** — se o selo cobre o arquivo inteiro, sem acréscimos posteriores.
- **Cadeia até uma raiz oficial da ICP-Brasil** — se a credencial do emitente está vinculada a uma raiz oficial da ICP-Brasil.

Quando o selo é válido, a página explica: **Este selo identifica a empresa que emitiu o comprovante e permite verificar sua integridade. O SHA-256 vincula o comprovante à versão final do contrato.**

Quando disponíveis, **Emitente:**, **CNPJ** e **AC** identificam a empresa emitente e a autoridade certificadora; **selado em** indica a data e hora do selo. O emitente do selo não é a lista de pessoas que assinaram o contrato: essa lista fica em **Assinaturas**.

Se alguma verificação falhar, consulte os itens sinalizados e as mensagens exibidas abaixo deles. Se aparecer **Credencial de desenvolvimento (fictícia): sem validade jurídica.**, não trate essa credencial como um selo com validade jurídica.

## Depois da consulta

Em **Verificar outro documento**, você pode escolher outro PDF ou consultar outro hash. Quando disponível, o link **conheça a plataforma**, no rodapé, abre o site da plataforma em outra aba.
