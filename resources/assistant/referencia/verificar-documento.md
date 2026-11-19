# Verificar um documento assinado

## Para que serve

A página **Verificar documento** confere se um contrato assinado ou um comprovante emitido pelo ODSign é autêntico e não foi alterado. O subtítulo da tela diz: "Confira se um PDF assinado ou um comprovante é autêntico e não foi alterado."

A verificação compara a "impressão digital" do arquivo (o hash SHA-256) com os registros da plataforma. Quando você envia o arquivo, a página também confere o carimbo do tempo ou o selo eletrônico no próprio arquivo.

## Quem pode usar

- A página é pública. Qualquer pessoa pode usá-la, inclusive quem não tem conta no ODSign, como a outra parte do contrato, um advogado ou um auditor.
- Não há restrição por plano nem por perfil (administrador, remetente ou visualizador).
- O link de verificação que acompanha o comprovante abre esta página já com o resultado do contrato.

## Como verificar

Você pode verificar de duas formas.

### 1. Enviar o arquivo (mais completo)

- Clique na área **Enviar o PDF assinado ou o comprovante** e escolha o arquivo.
- Regras do arquivo:
  - aceita apenas PDF;
  - o tamanho máximo é de 30 MB.
- Durante a conferência, a área mostra **Calculando…** e não aceita outro arquivo.
- Ao terminar, o resultado aparece no topo da página.

### 2. Colar o hash

- No campo **Ou cole o hash SHA-256**, cole o código de 64 caracteres. O campo indica "64 caracteres hexadecimais". O hash do contrato final vem impresso no comprovante.
- O botão **Verificar hash** só fica ativo quando o código tem exatamente 64 caracteres.
- Letras maiúsculas ou minúsculas não fazem diferença. Espaços no início e no fim são ignorados.
- Pelo hash, a página confirma o registro e mostra os dados do envelope. Ela não reconfere o carimbo nem o selo sobre o arquivo, porque o arquivo não foi enviado.

Depois de um resultado, a seção **Verificar outro documento** permite repetir a verificação com outro arquivo ou hash.

## O resultado (veredito)

No topo aparece uma das quatro mensagens:

- **Contrato final registrado e íntegro**: o arquivo, ou o hash, é exatamente o contrato final de um envelope concluído no ODSign.
- **Comprovante selado registrado e íntegro**: o arquivo, ou o hash, é exatamente o comprovante selado de um envelope.
- **Selo válido, mas o arquivo não está registrado aqui**: o arquivo tem um selo eletrônico válido, mas não consta entre os contratos finais ou comprovantes registrados no ODSign.
- **Documento não encontrado ou alterado**: nada corresponde ao arquivo. Junto aparece o aviso: "O hash SHA-256 não corresponde a nenhum contrato final nem comprovante selado. Qualquer alteração no arquivo muda o hash."

Só envelopes **concluídos** são verificáveis. Um envelope concluído continua verificável mesmo que tenha sido excluído depois.

## Dados mostrados quando o documento é encontrado

- **Assunto**: o assunto do envelope.
- **Envelope**: o código de identificação do envelope.
- **Concluído em**: a data e hora da conclusão.
- **Assinaturas**: cada pessoa que assinou, com data e hora e o método de assinatura usado. Quem só recebeu cópia não aparece nessa lista.

## Seções de conferência

### Correspondência de hash (SHA-256)

Esta seção sempre aparece e mostra o hash conferido. Os textos possíveis são:

- "O SHA-256 deste arquivo é o do contrato final registrado no envelope e impresso no comprovante."
- "O SHA-256 deste arquivo é o do comprovante selado. Contrato final vinculado:", seguido do hash do contrato final ligado a esse comprovante.
- "Nenhum arquivo registrado com este SHA-256."

### Carimbo do tempo

Aparece quando o documento é encontrado e mostra a situação do carimbo do tempo do envelope.

Se você **enviou o PDF do contrato final** e o envelope tem carimbo emitido, a página confere o carimbo de novo sobre o arquivo:

- Se estiver tudo certo: "Conferido agora: o carimbo da FreeTSA corresponde a este arquivo (assinatura e cadeia válidas)."
- Se houver problema: "Conferido agora:" seguido do motivo.
- Se a conferência estiver fora do ar: "Conferido agora: verificação do carimbo indisponível no momento (arquivo do carimbo ou certificados da FreeTSA inacessíveis no servidor). Tente de novo mais tarde."
  - Como resolver: aguarde e envie o arquivo novamente mais tarde. O registro do contrato continua válido, pois a correspondência de hash é conferida à parte.

Se você verificou **pelo hash** um contrato que tem carimbo, aparece a dica: "Envie o PDF para conferir o carimbo de novo sobre os bytes do arquivo."

### Selo eletrônico ICP-Brasil

Quando você verifica pelo hash, ou envia o contrato final, a página mostra a situação do selo registrada para o envelope.

Quando você **envia o comprovante**, ou outro PDF com selo, aparece **Selo eletrônico ICP-Brasil — conferido agora neste arquivo**. Essa seção traz:

- Se o selo for válido, o texto: "Este selo identifica a empresa que emitiu o comprovante e permite verificar sua integridade. O SHA-256 vincula o comprovante à versão final do contrato."
- Três itens, cada um com indicação de aprovado ou com problema:
  - **Integridade do conteúdo assinado**
  - **Nada acrescentado depois do selo**
  - **Cadeia até uma raiz oficial da ICP-Brasil**
- A linha **Emitente**, com nome, CNPJ, autoridade certificadora (AC) e, quando houver, a data e hora em que o arquivo foi selado.
- O aviso "Credencial de desenvolvimento (fictícia): sem validade jurídica.", quando o selo foi feito com uma credencial de teste.
- Mensagens de erro em vermelho, quando a conferência encontra problemas no selo.

## Erros ao enviar o arquivo

Se o arquivo for recusado, aparece uma mensagem logo abaixo da área de envio. As causas possíveis são:

- nenhum arquivo foi escolhido;
- o arquivo não é PDF;
- o arquivo passa de 30 MB.

Para resolver, envie o PDF original do contrato final ou do comprovante, dentro do limite de tamanho.

## Dúvidas comuns

- **"Meu contrato aparece como não encontrado ou alterado."** O arquivo precisa ser idêntico ao contrato final ou ao comprovante baixado do ODSign. Qualquer mudança altera o hash e impede a correspondência, mesmo que o conteúdo pareça igual. Exemplos: salvar de novo, imprimir em PDF, comprimir, editar, assinar em outro programa ou enviar a versão de antes da assinatura. Baixe novamente o arquivo original e tente de novo. Confira também se o envelope foi concluído.
- **"Qual hash devo colar?"** Use o SHA-256 do contrato final impresso no comprovante.
- **"Enviei o comprovante e apareceu outro hash."** Isso é esperado. O comprovante tem hash próprio, e a página mostra também o hash do contrato final vinculado a ele.
- **"Por que o carimbo do tempo não foi conferido agora?"** Essa conferência só acontece quando você envia o PDF do contrato final, não quando cola o hash.
- **"Por que o selo não foi conferido agora?"** Essa conferência é feita quando você envia o comprovante, ou outro PDF com selo, e não quando envia o contrato final ou cola o hash.
- **"Preciso de conta para verificar?"** Não. A página é aberta a qualquer pessoa.
