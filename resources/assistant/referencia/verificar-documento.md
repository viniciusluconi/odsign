# Verificar documento

A página pública **Verificar documento** permite conferir se um arquivo corresponde ao contrato final ou ao comprovante selado registrado no ODSign. Se você enviar o PDF, também é possível conferir o carimbo do tempo ou o selo eletrônico no próprio arquivo, quando disponível.

## Onde acessar e quem pode usar

Abra o link público de verificação. Se o link já identificar o documento, a página abrirá com o resultado; caso contrário, você poderá enviar o PDF ou colar o hash. Não há caminho pelo menu indicado para esta área.

Não é necessário entrar na conta. A consulta não distingue administrador, remetente e visualizador, e não há restrição por plano indicada nesta página.

## Como verificar

- **Com o arquivo:** selecione **Enviar o PDF assinado ou o comprovante** e escolha um PDF de até 30 MB. A verificação começa assim que você seleciona o arquivo, sem precisar apertar outro botão. Enquanto aparece **Calculando…**, aguarde o resultado. Se aparecer um erro abaixo da área de envio, confira se selecionou um arquivo PDF dentro do limite e tente novamente.
- **Sem o arquivo:** no campo **Ou cole o hash SHA-256**, cole o hash completo e selecione **Verificar hash**. A orientação é **Use os 64 caracteres do hash, com números de 0 a 9 e letras de A a F.** Letras minúsculas também são aceitas. Se o botão não habilitar, confira a quantidade de caracteres e se há espaços no meio do hash. Aguarde o fim de uma verificação antes de iniciar outra.

O hash funciona como a impressão digital do arquivo. Consultá-lo informa se ele está registrado; isso não confere novamente o conteúdo de um PDF que você não enviou.

## Como interpretar o resultado

Em **Correspondência de hash (SHA-256)**, a página mostra o hash consultado. O aviso no topo indica o que foi encontrado:

- **Contrato final registrado e íntegro** — **O SHA-256 deste arquivo é o do contrato final registrado no envelope e impresso no comprovante.**
- **Comprovante selado registrado e íntegro** — **O SHA-256 deste arquivo é o do comprovante selado. Contrato final vinculado:** é seguido pelo hash do contrato. Os dois hashes identificam arquivos diferentes: um é do comprovante; o outro, do contrato ao qual ele se refere.
- **Documento não encontrado ou alterado** — não houve correspondência. Isso, por si só, não prova que o arquivo foi alterado. Confira se usou o PDF final ou o comprovante selado, e não outra versão. Se colou o hash, confira a cópia ou tente enviar o PDF.
- **Selo válido, mas o arquivo não está registrado aqui** — o selo do PDF enviado passou na conferência, mas o hash não corresponde a um arquivo registrado. Se a intenção é confirmar o registro no ODSign, verifique o contrato final ou o comprovante selado correspondente.

Nos dois últimos casos, aparecem **O hash SHA-256 não corresponde a nenhum contrato final nem comprovante selado. Qualquer alteração no arquivo muda o hash.** e **Nenhum arquivo registrado com este SHA-256.**

## Dados exibidos quando há correspondência

- **Assunto** — assunto do envelope.
- **Envelope** — identificador do envelope.
- **Concluído em** — data e hora da conclusão.
- **Assinaturas** — quando houver assinaturas concluídas, a lista mostra o nome de quem assinou, a data e hora e o método de assinatura.

## Carimbo do tempo

Quando o registro é encontrado, a página apresenta a situação do carimbo do tempo. Se você consultou pelo hash e o contrato final tem carimbo emitido, aparece a orientação **Envie o PDF para conferir o carimbo de novo sobre os bytes do arquivo.** Para fazer essa conferência, envie o PDF do contrato final, não o comprovante.

- Se a conferência passar, aparece **Conferido agora: o carimbo da FreeTSA corresponde a este arquivo (assinatura e cadeia válidas).**
- Se não passar, **Conferido agora:** é seguido do motivo. Em caso de indisponibilidade, a mensagem é **Conferido agora: verificação do carimbo indisponível no momento (arquivo do carimbo ou certificados da FreeTSA inacessíveis no servidor). Tente de novo mais tarde.** Nesse caso, repita o envio mais tarde; a indisponibilidade não desfaz a correspondência de hash já encontrada.

## Selo eletrônico

Na consulta de um registro, a página mostra a situação do selo. Se você enviar um PDF com selo detectado e ele não for o contrato final registrado, o bloco **Selo eletrônico ICP-Brasil — conferido agora neste arquivo** mostra o resultado de três verificações:

- **Integridade do conteúdo assinado** — se o conteúdo protegido pelo selo permanece íntegro.
- **Nada acrescentado depois do selo** — se o selo cobre todo o arquivo, sem acréscimos posteriores.
- **Cadeia até uma raiz oficial da ICP-Brasil** — se a credencial do emitente está vinculada a uma raiz oficial da ICP-Brasil.

Quando o selo é válido, aparece **Este selo identifica a empresa que emitiu o comprovante e permite verificar sua integridade. O SHA-256 vincula o comprovante à versão final do contrato.** A empresa indicada em **Emitente:** não é a lista de pessoas que assinaram o contrato. Quando disponíveis, a mesma linha mostra **CNPJ**, **AC** (autoridade certificadora) e a data e hora após **selado em**.

Se alguma verificação falhar, consulte o item sinalizado e as mensagens abaixo dele. Para descartar o envio de uma versão modificada, repita a consulta com o comprovante original. Se aparecer **Credencial de desenvolvimento (fictícia): sem validade jurídica.**, não considere essa credencial como um selo com validade jurídica.

## Depois da consulta

Em **Verificar outro documento**, você pode selecionar outro PDF ou consultar outro hash. Quando disponível, o link **conheça a plataforma** no rodapé abre o site da plataforma em outra aba.
