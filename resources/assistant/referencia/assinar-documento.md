# Assinar um documento recebido

## Para que serve
É a página que o destinatário abre pelo link pessoal recebido por e-mail. Nela ele:
- lê o documento e preenche os campos;
- envia os documentos que o remetente pediu e informa o CPF ou CNPJ;
- confirma a assinatura pela forma de autenticação escolhida pelo remetente;
- pode recusar a assinatura;
- depois que todos assinam, baixa o documento final.

## Onde fica e quem acessa
- Não há caminho no menu. A página abre pelo link do e-mail e não exige login nem conta no ODSign.
- O link é pessoal: cada destinatário tem o seu e não deve compartilhá-lo.
- Os perfis da conta (administrador, remetente, visualizador) não se aplicam aqui. O que vale é o papel que o remetente deu à pessoa no envelope: assinar, assinar como testemunha ou outro papel, aprovar, homologar, confirmar o recebimento ou apenas visualizar.
- Quem está logado no ODSign com o mesmo e-mail do destinatário vê a assinatura padrão já sugerida. A assinatura adotada também fica salva como padrão para usos futuros.
- Ao abrir o documento pela primeira vez, o remetente pode ser avisado de que a pessoa visualizou.

**Problemas com o link:**
- **"Link inválido."**: o link está incompleto ou não existe. Peça para copiar o link inteiro do e-mail ou peça um novo ao remetente.
- **"Este link expirou. Peça ao remetente para reenviar."**: só o remetente pode reenviar.

## Etapas de proteção antes de abrir o documento
Quando o remetente configurou alguma proteção, o documento só aparece depois dela. A ordem é sempre esta: primeiro o código de acesso, depois o código pelo WhatsApp ou por SMS.

### Código de acesso
- Tela **Código de acesso**: "{remetente} protegeu este documento. Digite o código combinado com o remetente."
- Preencha o campo **Código** e selecione **Validar**.
- **"Código de acesso incorreto."**: confira o código com o remetente. O ODSign não sabe nem envia esse código.
- **"Muitas tentativas incorretas. Tente de novo em X min."**: espere o tempo indicado e tente de novo.
- O código vale para a sessão do navegador. Em outro aparelho ou navegador, pode ser pedido de novo. Se o remetente trocar o código numa correção, será preciso digitar o novo.

### Confirmação pelo WhatsApp ou por SMS
- Tela **Confirme que é você**: "{remetente} pediu uma confirmação extra. Enviaremos um código…" para o número exibido parcialmente oculto.
- Selecione **Enviar código pelo WhatsApp** ou **Enviar código por SMS**.
- Digite o **Código de 6 dígitos** e selecione **Validar**. O botão só fica ativo com os 6 dígitos.
- A tela informa por quantos minutos o código vale.
- Para pedir outro, aguarde a contagem **Reenviar em X s** e selecione **Reenviar código**.
- Se o código estiver incorreto ou expirado, aparece uma mensagem de erro. Peça um novo código.
- **"Não foi possível enviar o código."**: tente reenviar mais tarde.
- **"Informe primeiro o código de acesso."**: o código de acesso vem antes desta etapa.
- **Não reconhece este número?**: a tela mostra o nome e o e-mail do remetente. Só ele pode corrigir o número.
- Essa confirmação também é pedida para baixar o documento depois de concluído.

## Termo de uso (primeiro acesso)
A janela **Antes de começar** abre sozinha e não pode ser fechada sem resposta. Ela mostra o **Termo de uso de assinatura eletrônica**, que informa:
- a validade da assinatura eletrônica (MP nº 2.200-2/2001);
- o que fica registrado: e-mail, endereço IP, navegador, data e hora de cada ação e o resumo criptográfico (SHA-256) do documento, que constam no certificado de conclusão;
- como será a confirmação da assinatura (link, desenho, código, foto do documento ou selfie);
- se haverá CPF, rubrica, papel ("assinar como") ou documentos pedidos;
- que a recusa pode ser feita a qualquer momento pelo menu **Outras ações**, com pedido de cópia em papel ao remetente;
- quando disponíveis, os links **Termos de uso** e **Política de privacidade**.

Para seguir, marque **Concordo em usar registros e assinaturas eletrônicas.** e selecione **Continuar**. Sem esse aceite, não é possível enviar documentos, informar CPF, fotografar o documento nem rubricar. As mensagens começam com "Aceite o termo de uso de assinatura eletrônica antes de…".

## A tela de assinatura
**Topo da página:**
- título **Revisar e concluir**;
- botão da ação: **Assinar**, ou o verbo escolhido pelo remetente, como **Aprovar** ou **Homologar**. Em envelopes antigos sem forma de autenticação, o botão é **Concluir**;
- menu de três pontos (**Outras ações**), com:
  - **Terminar mais tarde**: mostra "Seu progresso foi salvo. Use o mesmo link do e-mail para continuar.";
  - **Recusar assinar**.

**Quadro de informações:**
- "{remetente} ({e-mail}) enviou este documento para você assinar / aprovar / homologar / confirmar o recebimento / visualizar";
- a mensagem do envelope e, se houver, **Mensagem para você:**;
- se houver documentos pedidos: "Antes de assinar, envie: …" (os opcionais aparecem como "(opcional)"), com o link **Enviar agora**. Depois do envio, aparece "Documentos pedidos enviados." com **Ver ou trocar**.

### Campos no documento
- O botão lateral **Iniciar** / **Próximo** / **Assinar** leva ao próximo campo obrigatório pendente.
- Ao passar o mouse, cada campo indica **Obrigatório** ou **Opcional**.
- Tipos de campo:
  - **Assinar** e **Rubricar**: abrem a janela de assinatura. Em um campo já assinado, o clique permite trocar a assinatura;
  - nome, e-mail e **Data da assinatura**: preenchidos automaticamente ao concluir;
  - caixa de seleção;
  - lista (**Selecione**);
  - nota;
  - texto, número, **Empresa** e **Cargo**.
- O preenchimento é salvo sozinho.
- Mensagens de validação: **"Informe um e-mail válido."**, **"Informe apenas números."**, **"Informe apenas letras."**, **"Use o formato dd/mm/aaaa."**, **"CPF inválido."**.
- Com obrigatório faltando: **"Preencha os campos obrigatórios: …"**.

### Barra "Pronto para assinar?"
- O título varia: **Pronto para aprovar?**, **Pronto para homologar?**, **Pronto para confirmar o recebimento?** ou **Pronto para terminar?**.
- Uma frase resume os passos seguintes.
- Se o CPF ou CNPJ já foi informado, ele aparece com **Alterar**.

## O que acontece ao selecionar Assinar
Os passos seguem esta ordem, e cada um só aparece se for necessário:
1. Campos obrigatórios pendentes: a página leva até eles.
2. Documentos pedidos pelo remetente.
3. CPF ou CNPJ.
4. Forma de autenticação, junto com a rubrica das páginas quando pedida.

### Documentos pedidos
- Janela **Envie o documento pedido** ou **Envie os documentos pedidos**.
- Formatos: PDF, JPG ou PNG, até 10 MB por arquivo e até 5 arquivos por documento. Só o remetente abre os arquivos.
- Botões **Enviar arquivo** e **Enviar mais um**. O **X** ao lado de um arquivo retira esse arquivo, o que pode ser feito até assinar.
- **Continuar** só fica ativo quando todos os obrigatórios foram enviados. **Cancelar** ou **Fechar** saem da janela.
- Erros:
  - **"{arquivo}: o arquivo passa de 10 MB."** ou **"O arquivo passa de 10 MB. Envie um arquivo menor (fotos do celular costumam ter 2 a 5 MB)."**: reduza o arquivo ou fotografe com menor resolução;
  - **"Envie no máximo 5 arquivos para cada documento."**: retire algum arquivo antes de enviar outro;
  - **"Envie o documento em PDF, JPG ou PNG."**: converta o arquivo para um desses formatos;
  - **"Não foi possível receber o arquivo. Tente de novo; o limite é de 10 MB."**: tente enviar de novo;
  - **"Envie o documento pedido: …"**: falta um obrigatório.

### CPF ou CNPJ
- Janela **Digite seu CPF**: "{remetente} pede o seu CPF para confirmar a assinatura. Se você assina por uma empresa, digite o CNPJ."
- A pontuação entra sozinha ("Os pontos e o traço aparecem sozinhos"). Com mais de 11 números, o campo passa a ser CNPJ.
- Dicas na tela: "Faltam N números". Com o número certo: **CPF conferido** ou **CNPJ conferido**.
- Para CNPJ com letras (emitido desde julho de 2026), use **O CNPJ tem letras? Usar o teclado com letras**. Para voltar, **Voltar ao teclado de números**.
- **Continuar** só fica ativo com um número válido. O número fica registrado na trilha de assinaturas.
- Erros:
  - **"CPF inválido. Confira os números e digite de novo."** ou **"CNPJ inválido. Confira os números e digite de novo."**;
  - **"O CPF tem 11 números. Confira e digite de novo."** ou **"O CNPJ tem 14 caracteres. Confira e digite de novo."**;
  - **"Digite seu CPF ou CNPJ."**, **"Informe seu CPF ou CNPJ para assinar."**;
  - **"Não foi possível conferir o número. Tente de novo."**.

### Rubrica das páginas
- Quando o remetente pede, ela não é um passo separado. A janela final mostra a prévia das iniciais com "Rubrica · {data}" e o aviso "Suas iniciais vão no canto da(s) página(s) do documento assinado".
- O botão passa a ser **Rubricar e assinar**. Sem rubrica, ele é **Confirmar e assinar**, ou o verbo correspondente, como **Confirmar e aprovar**.
- Se faltar a confirmação: **"Confirme a rubrica das páginas para assinar."**.

## Formas de autenticação (escolhidas pelo remetente)

### Link pessoal
- Janela **Confirmar assinatura**, ou **Confirmar: aprovar** e equivalentes.
- Texto: "Ao confirmar, você assina {documento} eletronicamente…, em nome de {nome}."
- Botões **Cancelar** e **Confirmar e assinar**.

### Assinatura manuscrita
- Janela **Assinatura manuscrita**. Aqui só vale desenhar na tela: estilo pronto ou imagem carregada não são aceitos.
- O botão conclui a assinatura em seguida.
- Erros:
  - **"Desenhe sua assinatura no quadro com o dedo, o mouse ou uma caneta."**;
  - **"Desenhe sua assinatura para concluir."**.

### Assinatura pelos campos (envelopes sem forma definida)
- Janela **Adotar sua assinatura**, com **Cancelar** e **Adotar e assinar**.
- Erros: **"Imagem de assinatura inválida (máx. 3 MB)."** e **"Imagem de assinatura inválida."**. Use outra imagem ou desenhe a assinatura.

### Token por e-mail, SMS ou WhatsApp
- Janela **Assinar com token por e-mail / por SMS / pelo WhatsApp**. O código é enviado ao abrir a janela.
- Digite o **Código de 6 dígitos** e selecione **Confirmar e assinar**.
- A janela informa a validade em minutos. No e-mail, aparece também: "Não chegou? Confira também a caixa de spam."
- Botão de envio: **Enviar código**, **Enviando…**, **Reenviar em X s** e **Reenviar código**.
- Erros:
  - **"Informe o código de 6 dígitos enviado ao seu e-mail."** ou **"…ao seu celular."**;
  - código incorreto ou expirado: peça um novo;
  - **"Este documento não usa token de assinatura."**.
- **Não reconhece este e-mail/número?**: fale com o remetente, cujo nome e e-mail aparecem na janela.

### Documento pessoal (frente e verso)
- Tela **Fotografe seu documento pessoal**. Escolha em **Qual documento você vai usar?** e selecione **Abrir a câmera**.
- No computador também aparece **Continuar no celular**.
- A foto é tirada só pela câmera da página, sem galeria.
- Dicas na tela: documento original, fora do plástico, local iluminado sem reflexo, sobre superfície escura e inteiro na moldura.
- Na câmera:
  - **Frente do documento** / **Verso do documento** ("1 de 2");
  - a moldura fica verde quando o documento está bem enquadrado;
  - **Tirar a foto** é sempre manual e libera com o documento enquadrado ou após alguns segundos;
  - **Trocar de câmera** e **Ligar a lanterna** (quando o aparelho permite).
- Depois da foto:
  - **Verificando o documento…**;
  - se recusada, aparece o motivo e **Tentar de novo**;
  - frente aceita: **Frente reconhecida**, "Agora vire o documento para fotografar o verso." e **Fotografar o verso**.
- No fim: **Documento reconhecido**, **Fotografar de novo** em cada lado e **Concluir assinatura**.

### Selfie com documento
- Tela **Tire uma selfie com seu documento**. Escolha em **Qual documento você vai segurar?** e selecione **Abrir a câmera**, que usa a câmera da frente.
- Dicas na tela: luz à frente, sem boné nem óculos escuros, documento ao lado do rosto com a foto virada para a câmera.
- Na câmera:
  - molduras **Seu rosto** (oval) e **Documento**;
  - **Trocar o lado do documento**, que também troca sozinho conforme a posição do rosto;
  - **Trocar de câmera** e **Tirar a foto**;
  - a imagem aparece espelhada, mas a foto enviada não.
- Depois da foto: **Verificando a selfie…**. Se aceita, aparece **Selfie aceita**, com **Tirar de novo** e **Concluir assinatura**.

### Mensagens das formas com foto
- **"A verificação de documentos está indisponível no momento. Tente de novo mais tarde."** (ou "…da selfie…").
- **"Não foi possível enviar a foto. Tente de novo."**.
- **"A foto enviada tem resolução maior que a aceita. Fotografe de novo pela câmera desta página."** (na selfie: "Tire a selfie de novo…").
- **"Fotografe a frente e o verso do seu documento pessoal para concluir."** e **"Tire a selfie segurando o seu documento para concluir."**.
- As fotos são anexadas à trilha de assinaturas, que as partes recebem.

### Continuar no celular
- Tela **Continue pelo celular**: QR Code e link curto, com o aviso "Este link é pessoal: não compartilhe."
- A página do computador se atualiza sozinha quando as fotos ou a assinatura terminam no celular.
- **Usar a câmera deste computador** volta para a câmera do computador.

### Câmera que não abre
| Título | O que fazer |
|---|---|
| **Permita o acesso à câmera** | iPhone: Ajustes › Safari › Câmera › Permitir e recarregar. Android: cadeado ao lado do endereço › Permissões › Câmera › Permitir. Computador: ícone de câmera na barra de endereço. |
| **A câmera está em uso** | Fechar outros apps ou abas que usam a câmera. |
| **Nenhuma câmera encontrada** | Usar **Continuar no celular**. |
| **Conexão não segura**, **Câmera indisponível neste navegador**, **Não foi possível abrir a câmera** | **Tentar de novo**, trocar de navegador ou usar **Continuar no celular** (no computador). |

## Depois de assinar
- Enquanto a assinatura é registrada, aparece **Finalizando a sua assinatura…**.
- **Pronto! Você concluiu sua parte.**: o documento final chega por e-mail quando todos assinarem.
- **Finalizando o documento…**: todos assinaram e a página se atualiza sozinha por alguns minutos. Se demorar, aparece "Está demorando mais que o normal…" e o documento é enviado assim que ficar pronto.
- **Documento concluído**: a página mostra o documento assinado e três downloads:
  - **Documento assinado**: com a trilha de assinaturas no final;
  - **Documento original**: como foi enviado;
  - **Trilha completa (.zip)**: assinado, original, comprovante e provas de integridade.
- Cada download fica registrado.

## Recusar assinatura
- Pelo menu **Outras ações** › **Recusar assinar**.
- Na janela **Recusar assinatura**, preencha **Motivo** (obrigatório, até 500 caracteres) e selecione **Recusar**.
- O remetente e os demais destinatários são avisados, e o documento não pode mais ser assinado por ninguém.
- Sem motivo: **"Informe o motivo da recusa."**.

## Outras situações que aparecem no link
- **Documento recusado**: "Este documento foi recusado e não pode mais ser assinado."
- **Documento anulado**: mostra o motivo informado pelo remetente.
- **Documento expirado**: "O prazo para assinatura terminou. Fale com o remetente."
- **Ainda não é a sua vez**: há uma ordem de assinatura, e a pessoa recebe um e-mail quando chegar a vez dela.
- **Documento em correção**: o remetente está ajustando o documento. Aguarde um novo e-mail.
- **"Este documento não está disponível para assinatura."**: o documento mudou de situação. Recarregue a página.
- **"Informe o código de acesso."**, **"Confirme o código enviado pelo WhatsApp."** ou **"Confirme o código enviado por SMS."**: a proteção precisa ser feita de novo, por exemplo em outro navegador.

## Dúvidas comuns
- **Fechei a página no meio. Perdi tudo?** Não. Campos e arquivos ficam salvos. Basta abrir o mesmo link do e-mail.
- **Não recebi o código.** Aguarde a contagem e reenvie. No e-mail, confira o spam. Se o número ou o e-mail estiver errado, só o remetente pode corrigir.
- **Posso usar foto da galeria?** Não. Nas formas com foto, a imagem é tirada pela câmera da página. Os documentos pedidos, por outro lado, são enviados como arquivo.
- **Como confiro se um documento é autêntico?** Pelo link **Verificar documento**, no rodapé da página.
