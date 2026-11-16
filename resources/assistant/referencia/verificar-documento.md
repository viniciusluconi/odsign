# Verificar um documento assinado

## Para que serve
A página **Verificar documento** confere se um PDF assinado ou um comprovante emitido pela ODSign é autêntico e se não foi alterado. Na tela aparece o subtítulo: "Confira se um PDF assinado ou um comprovante é autêntico e não foi alterado."

A verificação reconhece dois tipos de arquivo:
- o **contrato final**, que é a versão final de um envelope concluído;
- o **comprovante selado**, que tem selo eletrônico.

## Onde fica e quem pode usar
- É uma página pública. Não precisa fazer login nem ter conta, e não depende de plano ou de perfil (administrador, remetente ou visualizador). Qualquer pessoa com o arquivo ou o hash consegue verificar.
- Quem abre um link de verificação do documento, inclusive o link curto, já vê o resultado na hora, sem enviar nada.
- Atenção: quem tiver o arquivo ou o hash vê o assunto do envelope, o código do envelope e os nomes de quem assinou.

## Como verificar
Há duas formas.

**1. Enviar o arquivo**
- Clique na área **Enviar o PDF assinado ou o comprovante** e escolha o arquivo.
- A verificação começa assim que o arquivo é escolhido. Não há botão de confirmar.
- Durante o processamento aparece **Calculando…**.
- Regras:
  - só aceita PDF;
  - o arquivo é obrigatório;
  - o tamanho máximo é 30 MB.
- Se o arquivo não cumprir essas regras, uma mensagem de erro aparece logo abaixo da área de envio. Para resolver, envie um PDF de até 30 MB.
- Enviar o arquivo dá a conferência mais completa: o carimbo do tempo e o selo são conferidos "agora", direto sobre o arquivo enviado.

**2. Colar o hash**
- Cole o código no campo **Ou cole o hash SHA-256**. O texto de exemplo do campo é "64 caracteres hexadecimais".
- O botão **Verificar hash** só fica ativo com exatamente 64 caracteres. Espaços no início e no fim são ignorados.
- Tanto faz usar letras maiúsculas ou minúsculas.

Depois de um resultado, a seção **Verificar outro documento** permite repetir o processo com outro arquivo ou hash.

## Resultado principal
Aparece um quadro verde, se o documento for válido, ou vermelho, se não for, com uma destas frases:

| Frase | Significado |
|---|---|
| **Contrato final registrado e íntegro** | O arquivo é exatamente o contrato final de um envelope concluído. |
| **Comprovante selado registrado e íntegro** | O arquivo é exatamente o comprovante selado de um envelope. |
| **Selo válido, mas o arquivo não está registrado aqui** | O PDF tem uma assinatura ou selo digital válido, mas não corresponde a nenhum documento registrado na ODSign. |
| **Documento não encontrado ou alterado** | Nenhum contrato final ou comprovante tem esse hash. |

Quando o resultado não é válido, aparece também: "O hash SHA-256 não corresponde a nenhum contrato final nem comprovante selado. Qualquer alteração no arquivo muda o hash."

## Dados do envelope (quando válido)
- **Assunto**
- **Envelope**: o código do envelope.
- **Concluído em**: data de conclusão.
- **Assinaturas**: nome de cada pessoa que assinou, data da assinatura e método usado. Quem só recebeu cópia não aparece.

A verificação continua funcionando mesmo que o envelope tenha sido excluído da conta depois de concluído.

## Correspondência de hash (SHA-256)
Este quadro aparece sempre e mostra o hash conferido, com uma destas mensagens:
- "O SHA-256 deste arquivo é o do contrato final registrado no envelope e impresso no comprovante."
- "O SHA-256 deste arquivo é o do comprovante selado. Contrato final vinculado:", seguido do hash do contrato final.
- "Nenhum arquivo registrado com este SHA-256."

## Carimbo do tempo
- Quando o documento é válido, aparece a situação do carimbo do tempo registrado no envelope.
- Se o arquivo enviado for o contrato final e o envelope tiver carimbo emitido, o carimbo é conferido de novo sobre o arquivo:
  - quando está tudo certo: "Conferido agora: o carimbo da FreeTSA corresponde a este arquivo (assinatura e cadeia válidas)."
  - quando há um problema: "Conferido agora:", seguido do motivo.
- Se aparecer "Conferido agora: verificação do carimbo indisponível no momento (arquivo do carimbo ou certificados da FreeTSA inacessíveis no servidor). Tente de novo mais tarde.", o problema é temporário e não do documento. Oriente a pessoa a tentar mais tarde.
- Se a verificação foi feita pelo hash do contrato final, aparece: "Envie o PDF para conferir o carimbo de novo sobre os bytes do arquivo." Para uma conferência completa, envie o próprio PDF.

## Selo eletrônico
- Ao verificar pelo hash, o quadro mostra a situação do selo registrada no envelope.
- Ao enviar o comprovante, ou qualquer PDF com assinatura digital que não seja o contrato final, aparece o quadro **Selo eletrônico ICP-Brasil — conferido agora neste arquivo**.
- Quando o selo é válido, aparece: "Este selo identifica a empresa que emitiu o comprovante e permite verificar sua integridade. O SHA-256 vincula o comprovante à versão final do contrato."
- O quadro lista três conferências:
  - **Integridade do conteúdo assinado**
  - **Nada acrescentado depois do selo**
  - **Cadeia até uma raiz oficial da ICP-Brasil**
- Cada conferência tem um ícone:
  - verde: aprovado;
  - vermelho: reprovado;
  - cinza: não foi possível determinar.
- Também aparecem os dados do emitente: **Emitente**, **CNPJ**, **AC** (autoridade certificadora) e, quando houver, a data em que foi **selado em**.
- Se aparecer "Credencial de desenvolvimento (fictícia): sem validade jurídica.", o selo foi feito com uma credencial de teste e não tem valor jurídico.
- Se houver falhas no selo, elas aparecem listadas em vermelho.

## Dúvidas comuns
- **"Documento não encontrado ou alterado" com um arquivo que recebi.** Qualquer alteração muda o hash. Por exemplo: salvar de novo, imprimir em PDF, comprimir ou assinar em outra ferramenta. A verificação só reconhece o contrato final de envelopes concluídos e o comprovante selado. O documento original enviado para assinatura e envelopes ainda não concluídos não são reconhecidos. Oriente a baixar de novo a versão final ou o comprovante e verificar esse arquivo.
- **"Selo válido, mas o arquivo não está registrado aqui".** A assinatura digital do PDF é válida, mas o documento não foi registrado na ODSign. Ele pode ter sido assinado em outro serviço ou ser outra versão.
- **O botão Verificar hash não funciona.** O hash precisa ter exatamente 64 caracteres. Confira se o código foi copiado inteiro.
- **Por que a página não mostra o motivo técnico de uma falha do carimbo ou do selo?** A página pública não exibe esses detalhes. Quem tem acesso à conta encontra os detalhes na página do envelope.
- **O arquivo enviado vai para algum envelope?** Não. Ele é usado apenas para calcular o hash e conferir as provas.
