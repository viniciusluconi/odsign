# Assinar um documento recebido

## Para que serve
É a página que o destinatário vê ao abrir o link do documento. Nela ele lê o documento, preenche os campos, confirma a identidade e assina. Também pode recusar a assinatura e, depois da conclusão, baixar os arquivos.

## Onde fica
- Não fica no menu. A pessoa chega pelo link pessoal que recebeu do remetente, pelo canal de envio escolhido: e-mail, WhatsApp ou SMS.
- Não precisa ter conta nem fazer login.
- Os perfis da conta (administrador, remetente, visualizador) não mudam nada nesta página. O que vale é o que o remetente definiu para aquele destinatário.
- Se o link estiver errado, aparece **Link inválido.**
- Se o link venceu, aparece **Este link expirou. Peça ao remetente para reenviar.** A solução é pedir ao remetente que reenvie.

## Barreiras antes de abrir o documento
O remetente pode exigir confirmações antes de mostrar o documento. Quando existem as duas, a ordem é: primeiro o código de acesso, depois o código pelo celular.

**Código de acesso**
- Aparece a tela **Código de acesso**, com o campo **Código** e o botão **Validar**.
- O código é combinado diretamente com o remetente. O ODSign não envia esse código.
- Mensagens de erro:
  - **Código de acesso incorreto.**
  - **Muitas tentativas incorretas. Tente de novo em N min.**: é preciso aguardar o tempo indicado.
- Rodapé da tela: **Não tem o código? Fale com (remetente) (e-mail).**
- Se o remetente trocar o código numa correção, quem já tinha entrado precisa digitar o código novo.

**Código pelo WhatsApp ou por SMS**
- Aparece a tela **Confirme que é você**, com o número parcialmente oculto.
- A pessoa toca em **Enviar código pelo WhatsApp** (ou **Enviar código por SMS**) e recebe um código de 6 dígitos.
- O botão **Validar** só fica ativo com os 6 dígitos digitados. A tela informa a validade: **O código vale por N minutos.**
- O reenvio fica disponível depois de uma contagem regressiva.
- Mensagens de erro:
  - **Não foi possível enviar o código.**
  - **Informe primeiro o código de acesso.**
- Rodapé da tela: **Não reconhece este número? Fale com (remetente) (e-mail).**
- Essa confirmação também é pedida para baixar os arquivos depois da conclusão.
- Se a pessoa abrir o link em outro navegador ou aparelho, a confirmação pode ser pedida de novo.

## O que aparece na tela de assinatura

**Cabeçalho**
- Mostra o assunto do documento.
- Tem o botão principal, que pode ser **Assinar**, **Aprovar**, **Homologar**, **Acusar recebimento** ou **Concluir** (em documentos sem forma de autenticação definida).
- O menu **Outras ações** traz duas opções:
  - **Terminar mais tarde**: mostra **Seu progresso foi salvo. Para continuar, abra o mesmo link que você recebeu.**
  - **Recusar assinatura**.

**Aviso do topo**
- Assunto do documento.
- A frase "**(remetente)** enviou este documento para você…", completada com o papel da pessoa:
  - assinar;
  - assinar como (papel), por exemplo testemunha;
  - aprovar;
  - homologar;
  - confirmar o recebimento;
  - visualizar.
- E-mail do remetente e **Expira em (data)**, quando há prazo.
- A mensagem geral do remetente e, se houver, **Mensagem para você:** com o texto individual.
- **Ao continuar, você aceita o termo de uso de assinatura eletrônica.** O link abre o termo.
- Quando o remetente pediu documentos: **Antes de assinar, envie: (lista).** com o botão **Enviar agora**. Os documentos não obrigatórios aparecem com **(opcional)**. Depois do envio, aparece **Documentos pedidos enviados.** com **Ver ou trocar**.

**Documentos**
- Com mais de um arquivo, cada um aparece como **Documento 1 de N · (nome)**, com o número de páginas.

## Campos no documento
- O botão lateral **Iniciar** leva ao primeiro campo pendente. Depois ele vira **Próximo**, ou **Assinar** quando o próximo campo é de assinatura.
- Ao passar o mouse sobre um campo, aparece **Obrigatório** ou **Opcional**.
- Tipos de campo:
  - **Assinar** e **Rubricar**: abrem a janela de assinatura. Também servem para trocar uma assinatura já adotada.
  - Nome, e-mail e **Data da assinatura**: são preenchidos sozinhos. A data entra no momento da conclusão.
  - Caixa de seleção, lista (**Selecione**), nota e campos de texto, número, **Empresa**, **Cargo**, e-mail e data: são preenchidos pela pessoa.
  - Alguns campos podem estar travados pelo remetente, só para leitura.
- O que a pessoa digita é salvo automaticamente.
- Erros possíveis ao preencher:
  - **Informe um e-mail válido.**
  - **Informe apenas números.**
  - **Informe apenas letras.**
  - **Use o formato dd/mm/aaaa.**
  - **CPF inválido.**
- Se faltar algum campo obrigatório ao concluir, aparece **Preencha os campos obrigatórios: (lista).**

## Barra "Pronto para assinar?"
Quando tudo está preenchido, aparece uma barra no rodapé da página.

- Título: **Pronto para assinar?**, **Pronto para aprovar?**, **Pronto para homologar?**, **Pronto para confirmar o recebimento?** ou **Pronto para terminar?**.
- Uma frase explica os próximos passos. Exemplo: "Leia o documento e selecione Assinar. Depois, você envia o documento pedido, digita seu CPF, rubrica as N páginas e confirma com o código que enviaremos por e-mail."
- **Ao selecionar (botão), você aceita o termo de uso.**
- Se o CPF já foi informado, aparece **CPF (número) · Alterar**.

## O que acontece ao tocar no botão principal
Os passos seguem esta ordem:

1. **Campos obrigatórios**: se faltar algum, a página leva até ele.
2. **Aceite do termo**: é registrado automaticamente nesse momento.
3. **Documentos pedidos** que são obrigatórios.
4. **CPF ou CNPJ**, se o remetente pediu.
5. **Forma de autenticação** escolhida pelo remetente.

Enquanto a assinatura é registrada, aparece **Finalizando a sua assinatura…**.

## Termo de uso de assinatura eletrônica
- A janela **Termo de uso de assinatura eletrônica** é só para leitura e fecha no botão **Fechar**.
- O que o termo explica:
  - a validade da assinatura eletrônica;
  - que ficam registrados o e-mail, o endereço IP, o navegador, a data e a hora de cada ação e o resumo criptográfico do documento;
  - como será a confirmação;
  - o que mais o remetente pediu (papel, rubrica, documentos);
  - que a pessoa pode recusar pelo menu **Outras ações** e pedir uma cópia em papel ao remetente.
- Também traz links para os **Termos de uso** e a **Política de privacidade**, quando estão configurados.
- O termo vale quando a pessoa toca no botão principal ou envia os documentos pedidos. O aceite fica registrado na trilha de assinaturas.

## Documentos pedidos pelo remetente
- A janela se chama **Envie o documento pedido** ou **Envie os documentos pedidos**.
- Regras de envio:
  - formatos aceitos: PDF, JPG ou PNG;
  - tamanho máximo: 10 MB por arquivo;
  - quantidade máxima: 5 arquivos por documento.
- No celular, é possível usar a câmera ou a galeria.
- Botões: **Enviar arquivo** e depois **Enviar mais um**. O ícone **Retirar** remove um arquivo enviado, o que pode ser feito até a assinatura.
- Só o remetente abre os arquivos enviados.
- Quando a janela é aberta pelo botão de assinar, o botão **Continuar** só libera depois de enviados todos os documentos obrigatórios.
- Mensagens de erro:
  - **(arquivo): o arquivo passa de 10 MB.** ou **O arquivo passa de 10 MB. Envie um arquivo menor (fotos do celular costumam ter 2 a 5 MB).**
  - **Envie no máximo 5 arquivos para cada documento.**
  - **Envie o documento em PDF, JPG ou PNG.**
  - **Não foi possível receber o arquivo. Tente de novo; o limite é de 10 MB.**
  - **Aceite o termo de uso de assinatura eletrônica antes de enviar documentos.**
  - **Envie o documento pedido: (nome).**: aparece ao concluir quando falta algum.

## CPF ou CNPJ
- A janela se chama **Digite seu CPF**. Quem assina por uma empresa digita o CNPJ.
- A pontuação aparece sozinha (**Os pontos e o traço aparecem sozinhos**). A janela mostra **Faltam N números** enquanto o número está incompleto e **CPF conferido** / **CNPJ conferido** quando está certo.
- A partir de 12 números, o campo passa a tratar o número como CNPJ.
- Para CNPJ com letras, há o link **O CNPJ tem letras? Usar o teclado com letras**. Para voltar, **Voltar ao teclado de números**.
- O botão **Continuar** só fica ativo com um número válido. O número fica registrado na trilha de assinaturas.
- Depois de informado, pode ser trocado em **Alterar**, na barra do rodapé.
- Mensagens de erro:
  - **CPF inválido. Confira os números e digite de novo.**
  - **CNPJ inválido. Confira os números e digite de novo.**
  - **O CPF tem 11 números. Confira e digite de novo.**
  - **O CNPJ tem 14 caracteres. Confira e digite de novo.**
  - **Não foi possível conferir o número. Tente de novo.**
  - **Informe seu CPF ou CNPJ para assinar.**

## Rubrica das páginas
- Quando o remetente pede rubrica, ela é confirmada junto com a assinatura, sem um passo separado.
- A janela final mostra uma prévia das iniciais com **Rubrica · (data)** e o texto **Suas iniciais vão no canto das N páginas do documento assinado.**
- O botão passa a ser **Rubricar e assinar**.
- Se a rubrica não for confirmada, aparece **Confirme a rubrica das páginas para assinar.**

## Formas de autenticação

**Link pessoal**
- Abre a janela **Confirmar assinatura**, ou **Confirmar aprovação**, **Confirmar homologação** ou **Confirmar recebimento**, conforme o papel.
- O texto diz que, ao confirmar, a pessoa assina eletronicamente em seu próprio nome.
- O botão é **Confirmar e assinar** (ou **Confirmar e aprovar** etc.). Há também **Cancelar**.

**Assinatura manuscrita**
- Abre a janela **Assinatura manuscrita**, onde só é aceito o desenho feito na tela, com o dedo, o mouse ou uma caneta.
- Mensagens de erro:
  - **Desenhe sua assinatura no quadro com o dedo, o mouse ou uma caneta.**
  - **Desenhe sua assinatura para concluir.**

**Código por e-mail, SMS ou WhatsApp**
- Abre a janela **Assinar com código por e-mail** (ou por SMS, ou pelo WhatsApp). O código de 6 dígitos é enviado na hora.
- Ajuda exibida: **O código vale por N minutos.** No e-mail, também: **Não chegou? Confira também a caixa de spam.**
- O reenvio fica disponível depois de uma contagem regressiva.
- O botão **Confirmar e assinar** só fica ativo com os 6 dígitos digitados.
- Rodapé da janela: **Não reconhece este e-mail/número? Fale com (remetente) (e-mail).**
- Mensagens de erro:
  - **Informe o código de 6 dígitos enviado ao seu e-mail.**
  - **Informe o código de 6 dígitos enviado ao seu celular.**
  - Um aviso de código incorreto ou expirado: a pessoa pede um novo pelo reenvio.

**Documento pessoal**
- A pessoa fotografa a frente e o verso de um documento com foto. Isso é explicado em detalhe mais abaixo.

**Selfie com documento**
- A pessoa tira uma foto do rosto segurando o documento. Também é explicado mais abaixo.

**Documentos sem forma de autenticação definida**
- Os campos **Assinar** abrem a janela **Adotar sua assinatura**, com o botão **Adotar e assinar**. O botão principal é **Concluir**.
- Mensagens de erro:
  - **Imagem de assinatura inválida (máx. 3 MB).**
  - **Imagem de assinatura inválida.**

Se a pessoa estiver conectada à própria conta ODSign com o mesmo e-mail do destinatário, a assinatura adotada fica guardada como padrão para as próximas.

## Fotografar o documento pessoal

**Abertura**
- A tela se chama **Fotografe seu documento pessoal**.
- A pessoa escolhe **Qual documento você vai usar?** e toca em **Abrir a câmera**.
- No computador também aparece **Continuar no celular**.
- Há uma caixa de dicas chamada **Dicas para a foto sair na primeira**:
  - usar o documento original, fora do plástico;
  - ficar num lugar iluminado, sem reflexo;
  - usar uma superfície escura;
  - encaixar o documento inteiro na moldura.

**Câmera**
- A tela mostra **Frente do documento** ou **Verso do documento** e o progresso **1 de 2** ou **2 de 2**.
- A moldura fica verde quando o documento está bem enquadrado.
- A foto só é tirada quando a pessoa toca em **Tirar a foto**, nunca de forma automática.
- Botões disponíveis:
  - **Trocar de câmera**, quando o aparelho tem mais de uma;
  - lanterna, quando o aparelho permite.

**Depois de tirar a foto**
1. A tela mostra **Verificando o documento…**.
2. Se a foto for recusada, aparece o motivo e o botão **Tentar de novo**.
3. Quando a frente é aceita, aparece **Frente reconhecida** com **Agora vire o documento para fotografar o verso.** e o botão **Fotografar o verso**.
4. Quando os dois lados são aceitos, aparece **Documento reconhecido**, com as prévias e a opção **Fotografar de novo** em cada lado.
5. A pessoa termina no botão **Concluir assinatura** (ou **Rubricar e assinar** / **Confirmar e aprovar**).

**Regras e mensagens**
- Só vale a câmera da própria página. Não é possível escolher foto da galeria.
- As fotos ficam anexadas à trilha de assinaturas, que as partes recebem.
- Fechar a câmera (no X ou com a tecla Esc) não perde os lados já aceitos.
- Mensagens de erro:
  - **A foto enviada tem resolução maior que a aceita. Fotografe de novo pela câmera desta página.**
  - **Não foi possível enviar a foto. Tente de novo.**
  - **Aceite o termo de uso de assinatura eletrônica antes de fotografar o documento.**
  - **Fotografe a frente e o verso do seu documento pessoal para concluir.**
  - **A verificação de documentos está indisponível no momento. Tente de novo mais tarde.**

## Selfie com documento

**Abertura**
- A tela se chama **Tire uma selfie com seu documento**.
- A pessoa escolhe **Qual documento você vai segurar?** e toca em **Abrir a câmera**. No computador também aparece **Continuar no celular**.
- Há uma caixa de dicas chamada **Dicas para a selfie sair na primeira**:
  - luz à frente do rosto;
  - sem boné nem óculos escuros;
  - braço um pouco dobrado;
  - documento ao lado do rosto, fora do plástico, com a foto virada para a câmera.

**Câmera**
- É usada a câmera da frente. A imagem aparece espelhada na tela, mas a foto enviada não é espelhada.
- A tela mostra duas molduras: **Seu rosto** e **Documento**. Cada uma fica verde quando está bem enquadrada.
- O botão **Trocar o lado do documento** muda a moldura do documento de lado. A troca também acontece sozinha quando o rosto fica do outro lado.
- A pessoa toca em **Tirar a foto**. Durante a análise aparece **Verificando a selfie…**.

**Depois da foto aceita**
- Aparece **Selfie aceita** com o texto **Encontramos seu rosto e o documento na foto. Conclua para registrar sua assinatura.**
- Há a opção **Tirar de novo** e o botão **Concluir assinatura** (ou o equivalente ao papel).

**Mensagens**
- **A foto enviada tem resolução maior que a aceita. Tire a selfie de novo pela câmera desta página.**
- **Aceite o termo de uso de assinatura eletrônica antes de tirar a selfie.**
- **Tire a selfie segurando o seu documento para concluir.**
- **A verificação da selfie está indisponível no momento. Tente de novo mais tarde.**

## Continuar no celular
- A tela **Continue pelo celular** mostra um QR Code e o link pessoal, com o aviso **Este link é pessoal: não compartilhe.**
- A pessoa tira as fotos pelo celular. A página do computador se atualiza sozinha.
- Se a assinatura terminar no celular, o computador passa a mostrar a tela de conclusão com os downloads.
- Para voltar, use **Usar a câmera deste computador**.

## Problemas com a câmera
Se a câmera não abrir, a página mostra o motivo:

| Título exibido | Como resolver |
|---|---|
| **Conexão não segura** | Abrir o link original recebido. |
| **Câmera indisponível neste navegador** | Usar outro navegador ou continuar no celular. |
| **Permita o acesso à câmera** | Seguir as instruções da tela. No iPhone: Ajustes › Safari › Câmera › Permitir, e recarregar a página. No Android: tocar no cadeado ao lado do endereço › Permissões › Câmera › Permitir. No computador: clicar no ícone de câmera na barra de endereço e permitir. |
| **Nenhuma câmera encontrada** | Usar **Continuar no celular**. |
| **A câmera está em uso** | Fechar outros aplicativos ou abas que usam a câmera. |
| **Não foi possível abrir a câmera** | Tocar em **Tentar de novo**. |

Botões disponíveis: **Tentar de novo** e **Continuar no celular**. Este último aparece no computador e, no celular, quando nenhuma câmera é encontrada.

## Recusar a assinatura
- Caminho: **Outras ações** › **Recusar assinatura**.
- A janela **Recusar assinatura** tem o campo **Motivo**, obrigatório, com até 500 caracteres. A ajuda diz: **O remetente recebe o motivo junto com o aviso da recusa.**
- O botão **Recusar** só fica ativo com o motivo escrito. Sem motivo, aparece a dica **Escreva o motivo para recusar.** Se o motivo faltar no envio, aparece **Informe o motivo da recusa.**
- Depois da recusa, o documento não pode mais ser assinado por ninguém. O remetente e os demais destinatários são avisados.

## Telas depois da assinatura e outras situações

| Título | Texto exibido |
|---|---|
| **Pronto! Você concluiu sua parte.** | **Quando todos concluírem, você receberá o documento assinado.** Permite baixar o **Documento original**. |
| **Finalizando o documento…** | Todos assinaram e o documento está sendo gerado. A página se atualiza sozinha. Se demorar, aparece **Está demorando mais que o normal. Você receberá o documento assinado assim que ele ficar pronto.** |
| **Documento concluído** | Mostra os downloads e o documento assinado logo abaixo. |
| **Documento recusado** | **Este documento foi recusado e não pode mais ser assinado.** |
| **Documento anulado** | **O remetente anulou este documento.** Quando há motivo, ele aparece no texto. |
| **Documento expirado** | **O prazo para assinatura terminou. Fale com o remetente.** |
| **Ainda não é a sua vez** | Há outras pessoas antes na ordem de assinatura. A pessoa será avisada quando chegar a vez dela. |
| **Documento em correção** | O remetente está corrigindo o documento. Um novo aviso será enviado quando ele terminar. |

**Downloads disponíveis após a conclusão**
- **Documento assinado**: o documento com a trilha de assinaturas no final. Aparece em destaque.
- **Documento original**: o documento como foi enviado, antes das assinaturas.
- **Trilha completa (.zip)**: documento assinado, original, comprovante e provas de integridade.

As telas finais também mostram o assunto, **Enviado por (remetente)** e o e-mail dele. Para quem não tem conta, pode aparecer **Também precisa colher assinaturas? Experimente o ODSign grátis**.

Se alguém tentar agir num documento que não está mais aberto, aparece **Este documento não está disponível para assinatura.**

## Rodapé
- **Tecnologia ODSign**
- **Verificar documento**: confere a autenticidade de um documento.
- **Privacidade**
- **Assinatura eletrônica · Lei 14.063/2020**

## Dúvidas comuns
- **Fechei a página no meio. Perdi tudo?** Não. Basta abrir o mesmo link de novo. Campos, documentos enviados e fotos aceitas ficam salvos.
- **Não recebi o código.** Confira se o número ou e-mail mostrado na tela está certo. No caso do e-mail, olhe também a caixa de spam. Depois da contagem regressiva, use o reenvio. Se o número ou e-mail não for seu, fale com o remetente.
- **Não sei o código de acesso.** Ele é combinado com o remetente. Peça diretamente a ele.
- **O botão de assinar não faz nada ou me leva a um campo.** Ainda há algum campo obrigatório vazio.
- **Por que o botão diz Aprovar, Homologar ou Acusar recebimento?** O remetente escolheu esse papel para a pessoa.
- **Posso escolher foto da galeria para o documento pessoal ou a selfie?** Não. As fotos são tiradas pela câmera da própria página. Os anexos pedidos pelo remetente, por outro lado, aceitam arquivo ou galeria.
- **Quando recebo o documento assinado?** Quando todos concluírem. Ele chega pelo mesmo canal do convite e também pode ser baixado pelo link.
