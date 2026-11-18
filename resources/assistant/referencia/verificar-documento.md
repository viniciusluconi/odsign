# Verificar um documento assinado

## Para que serve
A página **Verificar documento** confirma se um PDF assinado (contrato final) ou um comprovante emitido pela ODSign é autêntico e não foi alterado. O subtítulo da página diz: "Confira se um PDF assinado ou um comprovante é autêntico e não foi alterado."

## Quem pode usar e como chegar
- A página é pública. Qualquer pessoa pode usar, sem login. Ela não depende de perfil (administrador, remetente ou visualizador).
- Há três formas de chegar:
  - abrir o link de verificação do documento, inclusive o link curto, que já mostra o resultado;
  - acessar a página e enviar o arquivo;
  - acessar a página e colar o hash.

## Formas de verificar

### 1. Enviar o arquivo
- Clique na área **Enviar o PDF assinado ou o comprovante** e escolha o arquivo.
- A verificação começa assim que o arquivo é escolhido. Não há botão de confirmar. Enquanto o arquivo é processado, aparece **Calculando…**.
- Regras do arquivo:
  - só é aceito PDF;
  - o tamanho máximo é 30 MB.
- Se houver problema com o arquivo (nenhum arquivo, formato diferente de PDF ou tamanho acima do limite), uma mensagem de erro aparece logo abaixo da área de envio. Para resolver, envie um PDF de até 30 MB.
- Vantagem desta forma: o carimbo do tempo ou o selo são conferidos de novo, na hora, sobre o próprio arquivo enviado.

### 2. Colar o hash SHA-256
- Cole o código no campo **Ou cole o hash SHA-256**. O exemplo dentro do campo diz "64 caracteres hexadecimais".
- O botão **Verificar hash** só fica ativo quando o código tem exatamente 64 caracteres. Espaços no início e no fim são ignorados.
- Letras maiúsculas ou minúsculas no hash dão o mesmo resultado.

Depois de um resultado, a página mostra **Verificar outro documento**, com as mesmas duas opções.

## Resultado: o veredito
No topo aparece uma faixa verde (válido) ou vermelha (não válido) com uma destas frases:
- **Contrato final registrado e íntegro**: o arquivo ou hash é o contrato final de um envelope concluído na ODSign.
- **Comprovante selado registrado e íntegro**: o arquivo ou hash é o comprovante selado de um envelope.
- **Selo válido, mas o arquivo não está registrado aqui**: o arquivo tem um selo eletrônico válido, mas não corresponde a nenhum contrato final nem comprovante registrado na ODSign.
- **Documento não encontrado ou alterado**: vem acompanhado do texto "O hash SHA-256 não corresponde a nenhum contrato final nem comprovante selado. Qualquer alteração no arquivo muda o hash."

A verificação continua funcionando mesmo se o envelope tiver sido excluído depois de concluído.

## Dados do envelope (quando válido)
- **Assunto**: o assunto do envelope.
- **Envelope**: o código de identificação do envelope.
- **Concluído em**: a data e a hora da conclusão.
- **Assinaturas**: o nome de cada pessoa que assinou, com data, hora e método de assinatura. Destinatários que só recebem cópia não aparecem nessa lista.

## Os blocos de conferência
Cada bloco tem um ícone que indica o resultado:
- verde: conferido e ok;
- vermelho: houve falha;
- cinza: não se aplica ou não foi conferido.

### Correspondência de hash (SHA-256)
O bloco mostra o hash conferido e uma destas mensagens:
- "O SHA-256 deste arquivo é o do contrato final registrado no envelope e impresso no comprovante."
- "O SHA-256 deste arquivo é o do comprovante selado. Contrato final vinculado:", seguido do hash do contrato final.
- "Nenhum arquivo registrado com este SHA-256."

### Carimbo do tempo
- Quando o documento é válido, aparece a situação do carimbo do tempo registrado para o envelope.
- Se você enviou o PDF do contrato final e o envelope tem carimbo emitido, ele é conferido na hora. O resultado é uma destas mensagens:
  - "Conferido agora: o carimbo da FreeTSA corresponde a este arquivo (assinatura e cadeia válidas)."
  - "Conferido agora:", seguido do motivo da falha.
- Se a conferência não puder ser feita no momento, aparece: "Conferido agora: verificação do carimbo indisponível no momento (arquivo do carimbo ou certificados da FreeTSA inacessíveis no servidor). Tente de novo mais tarde." Para resolver, aguarde e envie o arquivo novamente mais tarde.
- Se você verificou pelo hash, pode aparecer a dica: "Envie o PDF para conferir o carimbo de novo sobre os bytes do arquivo."

### Selo eletrônico
- Se você verificou pelo hash, ou enviou o contrato final, aparece a situação do selo registrado para o envelope.
- Se você enviou um PDF com selo (por exemplo, o comprovante), aparece o bloco **Selo eletrônico ICP-Brasil — conferido agora neste arquivo**, com três itens:
  - **Integridade do conteúdo assinado**
  - **Nada acrescentado depois do selo**
  - **Cadeia até uma raiz oficial da ICP-Brasil**
- Se o selo estiver válido, o bloco também mostra o texto: "Este selo identifica a empresa que emitiu o comprovante e permite verificar sua integridade. O SHA-256 vincula o comprovante à versão final do contrato."
- Também mostra a linha **Emitente**, com o nome da empresa, o CNPJ, a autoridade certificadora (AC) e a data e hora em que o documento foi selado.
- Possíveis avisos:
  - "Credencial de desenvolvimento (fictícia): sem validade jurídica." Esse selo não tem valor legal. Se aparecer em um documento real, oriente o cliente a falar com o suporte.
  - Mensagens de erro em vermelho, quando alguma conferência do selo falha.
- Esta página pública não mostra os motivos técnicos de falha do carimbo ou do selo. Quem tem acesso ao envelope encontra esses detalhes na página do próprio envelope.

## Dúvidas comuns
- **"Assinei, mas aparece Documento não encontrado ou alterado."** Algumas causas possíveis:
  - o arquivo foi modificado, por exemplo editado, salvo de novo, comprimido, "impresso em PDF" ou assinado em outro programa. Qualquer mudança altera o hash;
  - o arquivo não é a versão final do contrato;
  - o envelope ainda não foi concluído. Só contratos de envelopes concluídos são reconhecidos.

  Para resolver, use o arquivo final original, sem reabrir nem salvar de novo.
- **Hash ou envio do arquivo, qual usar?** As duas formas confirmam se o documento está registrado. Enviar o arquivo também refaz na hora a conferência do carimbo (no contrato final) ou do selo (no comprovante).
- **"Selo válido, mas o arquivo não está registrado aqui."** O selo do arquivo é válido, mas o documento não corresponde a nenhum contrato final nem comprovante registrado na ODSign.
- **O botão Verificar hash não ativa.** O código precisa ter exatamente 64 caracteres. Confira se nada ficou faltando ou sobrando ao copiar.
- **Uma pessoa do envelope não aparece em Assinaturas.** Só aparecem as pessoas que assinaram. Quem apenas recebe cópia não é listado.
