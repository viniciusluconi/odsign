# Verificar um documento assinado

## Para que serve
A página **Verificar documento** confirma se um PDF assinado ou um comprovante é autêntico e não foi alterado. Ela confere três pontos:
1. **Correspondência de hash (SHA-256):** se o arquivo é exatamente o contrato final ou o comprovante selado que estão registrados no ODSign.
2. **Carimbo do tempo:** a prova de data e hora emitida pela FreeTSA.
3. **Selo eletrônico ICP-Brasil:** o selo que identifica a empresa que emitiu o comprovante.

## Onde fica e quem pode usar
- É uma página pública. Não é preciso ter conta nem fazer login. Qualquer pessoa pode usar, por exemplo um signatário, um advogado ou a outra parte do contrato.
- Abrir o link de verificação do comprovante leva direto a esta página, com o resultado já exibido.
- Não há diferença por plano nem por perfil (administrador, remetente ou visualizador).

## Formas de verificar

### 1. Enviar o arquivo (recomendado)
- Clique na área **Enviar o PDF assinado ou o comprovante** e escolha o arquivo.
- O envio começa sozinho logo depois da escolha. Enquanto o sistema processa, a área mostra **Calculando…**.
- São aceitos apenas arquivos **PDF**, com até **30 MB**.
- Quando você envia o arquivo, o carimbo do tempo e o selo são conferidos de novo, na hora, sobre o próprio arquivo enviado. É a verificação mais completa.

### 2. Colar o hash
- No campo **Ou cole o hash SHA-256**, cole o código. O exemplo dentro do campo diz **64 caracteres hexadecimais**.
- O botão **Verificar hash** só fica disponível quando o código tem exatamente 64 caracteres. Espaços no começo ou no fim são ignorados, e tanto faz usar letras maiúsculas ou minúsculas.
- Essa forma confirma que o registro existe, mas não confere o carimbo nem o selo sobre o arquivo.

## Resultados possíveis

### Resultados positivos (faixa verde)
- **Contrato final registrado e íntegro:** o arquivo é a versão final do contrato, depois que todos assinaram.
- **Comprovante selado registrado e íntegro:** o arquivo é o comprovante selado do envelope.

Nos dois casos aparecem:
- **Assunto**
- **Envelope** (o código de identificação)
- **Concluído** (data de conclusão)
- A lista de quem assinou, no formato "✓ Nome — data · forma de assinatura". Destinatários que só receberam cópia não aparecem.

O documento continua verificável mesmo que o envelope tenha sido excluído da conta depois de concluído.

### Resultados negativos (faixa vermelha)
- **Documento não encontrado ou alterado**, com a explicação: "O hash SHA-256 não corresponde a nenhum contrato final nem comprovante selado. Qualquer alteração no arquivo muda o hash."
- **Selo válido, mas o arquivo não está registrado aqui:** o PDF enviado tem um selo eletrônico válido, mas não corresponde a nenhum contrato ou comprovante registrado no ODSign.

## Detalhes da verificação

### Correspondência de hash (SHA-256)
Esse quadro mostra o hash do arquivo e uma das seguintes mensagens:
- "O SHA-256 deste arquivo é o do contrato final registrado no envelope e impresso no comprovante."
- "O SHA-256 deste arquivo é o do comprovante selado. Contrato final vinculado:", seguido do hash do contrato final.
- "Nenhum arquivo registrado com este SHA-256."

### Carimbo do tempo
- Mostra a situação do carimbo do tempo do envelope.
- Se você enviou o contrato final, aparece uma conferência feita na hora:
  - **"Conferido agora: o carimbo da FreeTSA corresponde a este arquivo (assinatura e cadeia válidas)."** significa que está tudo certo.
  - **"Conferido agora:"** seguido de um motivo significa que a conferência falhou e o motivo é informado.
- Se a verificação foi feita pelo hash, pode aparecer: **"Envie o PDF para conferir o carimbo de novo sobre os bytes do arquivo."** Para isso, envie o arquivo do contrato final.

### Selo eletrônico
- Na verificação pelo hash, ou quando o arquivo enviado é o contrato final, aparece a situação do selo registrada no envelope.
- Quando você envia o comprovante, ou outro PDF com selo, aparece o quadro **Selo eletrônico ICP-Brasil — conferido agora neste arquivo**. Ele traz três itens:
  - **Integridade do conteúdo assinado**
  - **Nada acrescentado depois do selo**
  - **Cadeia até uma raiz oficial da ICP-Brasil**
- Se o selo for válido, aparece a explicação: "Este selo identifica a empresa que emitiu o comprovante e permite verificar sua integridade. O SHA-256 vincula o comprovante à versão final do contrato."
- **Emitente:** mostra o nome, o CNPJ, a autoridade certificadora (AC) e a data do selo.
- O aviso **"Credencial de desenvolvimento (fictícia): sem validade jurídica."** indica que o selo foi feito com uma credencial de teste e não vale juridicamente.
- Se houver falhas, elas aparecem em vermelho abaixo dos itens.

### Significado dos ícones
- ✔ verde: conferido e aprovado.
- ⚠ vermelho: conferido e com problema.
- ➖ cinza: não conferido.

A página pública não mostra motivos técnicos de falha das provas. Quem tem acesso ao envelope encontra esses detalhes na página do envelope.

## Mensagens de erro e como resolver
- **Erro abaixo da área de envio:** o arquivo não foi aceito. Confira se é um PDF e se tem até 30 MB.
- **Botão "Verificar hash" não habilita:** o código não tem 64 caracteres. Copie o hash completo, sem cortar nenhum caractere.
- **"Conferido agora: verificação do carimbo indisponível no momento (arquivo do carimbo ou certificados da FreeTSA inacessíveis no servidor). Tente de novo mais tarde."** É uma indisponibilidade temporária e não significa que o documento foi alterado. Tente de novo mais tarde.

## Dúvidas comuns
- **"Meu documento aparece como não encontrado ou alterado. Por quê?"**
  - Qualquer mudança no arquivo muda o hash, mesmo que o conteúdo pareça igual. Isso acontece, por exemplo, ao salvar de novo, comprimir, editar, imprimir em PDF ou escanear.
  - Use o arquivo original baixado do ODSign.
  - Apenas o contrato final (depois de todas as assinaturas) e o comprovante selado são reconhecidos. Versões anteriores à conclusão do envelope não aparecem.
- **"Envio o contrato ou o comprovante?"**
  - Os dois funcionam.
  - O contrato final permite conferir o carimbo do tempo na hora.
  - O comprovante permite conferir o selo eletrônico na hora e mostra a qual contrato final ele está vinculado.
- **"Onde encontro o hash do contrato?"** Ele aparece impresso no comprovante. Ao enviar o arquivo, a página também mostra o hash calculado.
- **"Preciso de conta para verificar?"** Não. A página é aberta a qualquer pessoa.
