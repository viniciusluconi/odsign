# Verificar um documento assinado

## Para que serve
A página **Verificar documento** confirma se um PDF assinado (o contrato final) ou um comprovante emitido pela ODSign é autêntico e não foi alterado. Na tela aparece: "Confira se um PDF assinado ou um comprovante é autêntico e não foi alterado."

## Onde fica e quem pode usar
- É uma página pública de verificação. Qualquer pessoa que tenha o arquivo ou o hash pode usá-la, sem distinção de perfil (administrador, remetente ou visualizador).
- Quem abre um link de verificação de um documento chega à página com o hash já preenchido e o resultado já exibido.

## Formas de verificar

### 1. Enviar o arquivo (recomendado)
- Clique na área **Enviar o PDF assinado ou o comprovante** e escolha o arquivo.
- Só são aceitos arquivos PDF, com até 30 MB.
- O envio começa assim que o arquivo é escolhido. Enquanto o sistema processa, a área mostra **Calculando…**.
- Com o arquivo em mãos, o sistema confere de novo, naquele momento, o carimbo do tempo e o selo sobre o próprio arquivo enviado.
- Se houver problema com o arquivo, por exemplo um formato diferente de PDF, um arquivo acima de 30 MB ou nenhum arquivo, aparece uma mensagem em vermelho logo abaixo da área de envio. Para resolver, envie o PDF original, com até 30 MB.

### 2. Colar o hash
- No campo **Ou cole o hash SHA-256** (dica no campo: "64 caracteres hexadecimais"), cole o código do documento.
- O botão **Verificar hash** só fica ativo quando o código tem exatamente 64 caracteres. Espaços no início e no fim são ignorados, e letras maiúsculas ou minúsculas tanto faz.
- Nessa forma, a página mostra a situação registrada do documento, mas não reconfere o carimbo sobre o arquivo. No caso do contrato final com carimbo emitido, aparece a dica: "Envie o PDF para conferir o carimbo de novo sobre os bytes do arquivo."

## Resultados possíveis (título do quadro)
- **Contrato final registrado e íntegro**: o arquivo é exatamente o contrato final de um envelope concluído.
- **Comprovante selado registrado e íntegro**: o arquivo é exatamente o comprovante selado emitido pela ODSign.
- **Selo válido, mas o arquivo não está registrado aqui**: o PDF tem uma assinatura eletrônica válida, mas não corresponde a nenhum contrato final nem comprovante registrado na ODSign.
- **Documento não encontrado ou alterado**: aparece com o texto "O hash SHA-256 não corresponde a nenhum contrato final nem comprovante selado. Qualquer alteração no arquivo muda o hash."

## O que aparece quando o documento é válido
- **Assunto:** o assunto do envelope.
- **Envelope:** o código de identificação do envelope.
- **Concluído:** a data de conclusão.
- A lista de quem assinou, no formato "✓ Nome — data · método de assinatura". Quem só recebeu cópia não aparece nessa lista.

## Detalhes da verificação

### Correspondência de hash (SHA-256)
- Contrato final: "O SHA-256 deste arquivo é o do contrato final registrado no envelope e impresso no comprovante."
- Comprovante: "O SHA-256 deste arquivo é o do comprovante selado. Contrato final vinculado:" seguido do hash do contrato final ao qual o comprovante se refere.
- Não encontrado: "Nenhum arquivo registrado com este SHA-256."
- O hash verificado sempre aparece logo abaixo.

### Carimbo do tempo
Aparece só quando o documento é válido e mostra a situação do carimbo registrado. Se você enviou o contrato final, aparece também uma das conferências feitas no momento:
- "Conferido agora: o carimbo da FreeTSA corresponde a este arquivo (assinatura e cadeia válidas)."
- "Conferido agora:" seguido do motivo da falha. Se o motivo for "verificação do carimbo indisponível no momento (arquivo do carimbo ou certificados da FreeTSA inacessíveis no servidor). Tente de novo mais tarde.", trata-se de uma indisponibilidade temporária. Nesse caso, basta repetir a verificação mais tarde.

### Selo eletrônico
- **Verificação por hash**: quando o documento é válido, a página mostra a situação do selo registrado.
- **Envio de um comprovante ou de outro PDF assinado**: aparece o quadro **Selo eletrônico ICP-Brasil — conferido agora neste arquivo**.
  - Quando o selo é válido, o quadro explica que o selo identifica a empresa que emitiu o comprovante e que o SHA-256 vincula o comprovante à versão final do contrato.
  - O quadro traz três itens conferidos:
    - **Integridade do conteúdo assinado**
    - **Nada acrescentado depois do selo**
    - **Cadeia até uma raiz oficial da ICP-Brasil**
  - Também mostra a linha "Emitente:" com o nome, o CNPJ, a autoridade certificadora (AC) e a data em que o arquivo foi selado.
  - Se aparecer "Credencial de desenvolvimento (fictícia): sem validade jurídica.", o selo é de teste e não tem valor legal.
  - Eventuais problemas encontrados aparecem em vermelho no final do quadro.

### Como ler os ícones
- Verde com ✓: item confirmado.
- Vermelho com alerta: item com falha.
- Cinza: item não conferido ou não aplicável.

## Dúvidas comuns
- **"Meu documento assinado deu 'não encontrado ou alterado'."** Qualquer mudança no arquivo altera o hash, como salvar de novo, imprimir como PDF, comprimir ou editar. Use o arquivo exatamente como foi baixado da ODSign. O documento original enviado para assinatura também não confere, porque só o contrato final de um envelope **concluído** fica registrado.
- **"O envelope ainda não terminou."** A verificação só reconhece contratos finais de envelopes concluídos.
- **"O envelope foi excluído da conta. Ainda verifica?"** Sim. O contrato final de um envelope concluído continua verificável.
- **"Qual arquivo devo enviar: o contrato ou o comprovante?"** Os dois funcionam. O contrato final confere o carimbo do tempo, e o comprovante confere o selo eletrônico e mostra a qual contrato final está vinculado.
- **"O botão Verificar hash não funciona."** Ele só fica ativo com exatamente 64 caracteres. Confira se o código foi copiado inteiro.
- **"Por que o motivo técnico de uma falha não aparece?"** A página pública não mostra detalhes técnicos de falha do carimbo ou do selo. Quem tem acesso ao envelope encontra essas informações na página do envelope.
- **Privacidade:** quem tem o arquivo ou o hash consegue ver o assunto, o código do envelope, os nomes de quem assinou, as datas e os métodos de assinatura.
