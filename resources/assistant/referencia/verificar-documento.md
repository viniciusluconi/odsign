# Verificar documento

## Para que serve e onde acessar

A página pública **Verificar documento** traz a orientação: **Confira se um PDF assinado ou um comprovante é autêntico e não foi alterado.** Você pode acessá-la pelo link de verificação do documento, sem entrar na conta. Se o link já identificar o contrato, a página abre com o resultado.

Não é necessário passar por um menu da conta. A consulta é a mesma para administrador, remetente, visualizador e quem não tem conta. Não há restrição de plano indicada para verificar um documento.

## Como verificar

- **Pelo arquivo:** selecione **Enviar o PDF assinado ou o comprovante** e escolha um PDF de até 30 MB. A verificação começa automaticamente. Enquanto aparece **Calculando…**, não é possível selecionar outro arquivo. Ao terminar, a página mostra o SHA-256 calculado e o resultado. Se aparecer um erro abaixo da área de envio, confira se selecionou um arquivo PDF dentro do limite e tente novamente.
- **Pelo hash:** no campo **Ou cole o hash SHA-256**, cole o código completo, conforme a indicação **64 caracteres hexadecimais**, e selecione **Verificar hash**. O botão só fica disponível quando há 64 caracteres, desconsiderados os espaços no início e no fim. O código deve conter apenas números de 0 a 9 e letras de A a F, maiúsculas ou minúsculas. Ter o comprimento correto habilita o botão, mas não garante uma correspondência.

A consulta pelo hash verifica se **o código** está registrado. Para saber se **o PDF que você tem** corresponde ao registro, envie o arquivo. O envio também permite conferir o carimbo ou o selo no próprio PDF, quando aplicável.

## Como interpretar o resultado

O quadro **Correspondência de hash (SHA-256)** mostra o código consultado. O título do resultado indica o que foi encontrado:

- **Contrato final registrado e íntegro** — **O SHA-256 deste arquivo é o do contrato final registrado no envelope e impresso no comprovante.**
- **Comprovante selado registrado e íntegro** — **O SHA-256 deste arquivo é o do comprovante selado. Contrato final vinculado:**. Em seguida, aparece o hash do contrato final. O contrato e o comprovante são arquivos diferentes; cada um tem seu próprio hash.
- **Selo válido, mas o arquivo não está registrado aqui** — o selo do PDF enviado passou na conferência, mas o hash do arquivo não corresponde a um contrato final nem a um comprovante selado registrado. Um selo válido, por si só, não confirma o registro.
- **Documento não encontrado ou alterado** — não houve correspondência. Isso, por si só, não distingue um arquivo alterado de um arquivo que não está registrado.

Nos dois resultados sem registro, aparecem **Nenhum arquivo registrado com este SHA-256.** e **O hash SHA-256 não corresponde a nenhum contrato final nem comprovante selado. Qualquer alteração no arquivo muda o hash.** Se você colou o código, confira se o copiou por inteiro. Se enviou um PDF, tente com a versão final do contrato ou com o comprovante selado, sem alterações.

## Dados do envelope

Quando há correspondência, a página mostra **Assunto**, **Envelope** (identificador) e **Concluído em** (data e hora de conclusão). Quando há assinaturas a listar, **Assinaturas** mostra o nome de cada pessoa que assinou, a data, a hora e o método de assinatura. Quem recebeu apenas uma cópia não aparece nessa lista.

## Carimbo do tempo

Quando há registro, a página mostra a situação do carimbo. Se você consultou pelo hash de um contrato final que tem carimbo emitido, aparece **Envie o PDF para conferir o carimbo de novo sobre os bytes do arquivo.** Para fazer essa conferência, envie o PDF do contrato final, não o comprovante.

Se a conferência for bem-sucedida, aparece **Conferido agora: o carimbo da FreeTSA corresponde a este arquivo (assinatura e cadeia válidas).** Caso contrário, a página mostra **Conferido agora:** seguido do motivo. Se a mensagem for **Conferido agora: verificação do carimbo indisponível no momento (arquivo do carimbo ou certificados da FreeTSA inacessíveis no servidor). Tente de novo mais tarde.**, repita o envio mais tarde. Essa indisponibilidade não desfaz a correspondência de hash já encontrada.

## Selo eletrônico

Quando há registro, mas o selo não foi conferido no próprio arquivo, a página mostra sua situação registrada. Quando o selo é conferido no PDF enviado, aparece **Selo eletrônico ICP-Brasil — conferido agora neste arquivo**, com um resultado para cada item:

- **Integridade do conteúdo assinado** — indica se o conteúdo protegido pelo selo permanece íntegro.
- **Nada acrescentado depois do selo** — indica se o selo cobre o arquivo inteiro, sem acréscimos posteriores.
- **Cadeia até uma raiz oficial da ICP-Brasil** — indica se a credencial do selo está vinculada a uma raiz oficial da ICP-Brasil.

Com selo válido, a página explica: **Este selo identifica a empresa que emitiu o comprovante e permite verificar sua integridade. O SHA-256 vincula o comprovante à versão final do contrato.** O **Emitente:** é a empresa que emitiu o comprovante, não a lista de pessoas que assinaram o contrato. Quando disponíveis, aparecem também **CNPJ**, **AC** (autoridade certificadora) e a data e hora após **selado em**.

Se alguma conferência falhar, observe o item sinalizado e as mensagens exibidas abaixo dele. Em caso de falha de integridade ou de acréscimo após o selo, confira se enviou o comprovante original, sem alterações. Se aparecer **Credencial de desenvolvimento (fictícia): sem validade jurídica.**, não considere essa credencial um selo com validade jurídica.

## Depois da consulta

Em **Verificar outro documento**, você pode selecionar outro PDF ou colar outro hash e fazer uma nova consulta. Quando disponível, o link **conheça a plataforma** no rodapé abre o site da plataforma em outra aba.
