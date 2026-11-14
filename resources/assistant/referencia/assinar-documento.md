# Assinar um documento recebido

## Para que serve
É a página que abre quando o destinatário clica no link do e-mail de assinatura. Nela, ele lê o documento, preenche os campos, confirma a identidade e assina. Também pode recusar a assinatura ou baixar o documento depois que todos assinarem.

## Onde fica
- Não fica em nenhum menu. A página abre pelo **link pessoal enviado por e-mail** ao destinatário.
- Não precisa de conta nem de login no ODSign.
- O link é pessoal e não deve ser compartilhado.
- Os perfis da conta (administrador, remetente, visualizador) não se aplicam aqui. Quem age na página é o destinatário dono do link.
- Quando o destinatário foi incluído só para **visualizar**, o aviso no topo diz "enviou este documento para você visualizar". Ele conclui a parte dele sem precisar preencher campos obrigatórios.

## Problemas ao abrir o link
- **"Link inválido."**: o link está incompleto ou não existe. Peça ao cliente que abra o link direto do e-mail, sem cortes.
- **"Este link expirou. Peça ao remetente para reenviar."**: o remetente precisa reenviar o documento.

## Antes de ver o documento: confirmações pedidas pelo remetente
Quando o remetente exigiu proteções, elas aparecem nesta ordem e o documento só abre depois de todas.

### Código de acesso
- Tela **Código de acesso**, com o texto: "[remetente] protegeu este documento. Digite o código combinado com o remetente."
- Digite no campo **Código** e clique em **Validar**.
- O ODSign não envia esse código: ele é combinado diretamente com o remetente.
- Erros:
  - **"Código de acesso incorreto."**: confira o código com o remetente.
  - **"Muitas tentativas incorretas. Tente de novo em X min."**: aguarde o tempo indicado e tente de novo.
- O código pode ser pedido outra vez em outro navegador ou aparelho.
- Se o remetente trocou o código numa correção, é preciso digitar o novo.

### Confirmação pelo WhatsApp ou por SMS
- Tela **Confirme que é você**: "[remetente] pediu uma confirmação extra. Enviaremos um código pelo WhatsApp (ou por SMS) para [número parcialmente oculto]."
- Clique em **Enviar código pelo WhatsApp** ou **Enviar código por SMS**.
- Digite o **Código de 6 dígitos** e clique em **Validar**. O botão só fica ativo com os 6 números.
- A tela informa o prazo: "O código vale por X minutos."
- **Reenviar código** só fica disponível depois da contagem "Reenviar em X s".
- Se o número estiver errado, a tela orienta: "Não reconhece este número? Fale com [remetente] ([e-mail])." O número só pode ser corrigido pelo remetente.
- Erros:
  - **"Não foi possível enviar o código."**: tente reenviar mais tarde.
  - **"Informe primeiro o código de acesso."**: valide antes o código de acesso.
- Essas confirmações também são pedidas para baixar o documento depois de concluído.

## Termo inicial (Antes de começar)
- Na primeira abertura aparece a janela **Antes de começar**, com o **Termo de uso de assinatura eletrônica**. Ela não pode ser fechada sem aceitar.
- O termo informa:
  - que serão registrados e-mail, endereço IP, navegador, data e hora de cada ação e o resumo criptográfico do documento;
  - como será a assinatura, conforme a forma escolhida pelo remetente;
  - quando o remetente pediu, que o CPF ou CNPJ será solicitado;
  - que é possível recusar pelo menu **Outras ações** e pedir uma cópia em papel ao remetente.
- Quando disponíveis, o termo traz links para **Termos de uso** e **Política de privacidade**.
- Para seguir, marque **Concordo em usar registros e assinaturas eletrônicas.** e clique em **Continuar**.
- Sem esse aceite não é possível informar CPF ou CNPJ nem enviar fotos de documento ou selfie.

## A tela de assinatura
- No topo aparece **Revisar e concluir**, o botão **Assinar** (ou **Concluir** em documentos sem forma de autenticação) e o menu **Outras ações** (três pontos).
- Um quadro mostra quem enviou, a mensagem do envelope e, se houver, a **Mensagem para você:**.
- A primeira vez que o destinatário abre o documento pode gerar um aviso ao remetente de que ele visualizou.

### Campos no documento (quando houver)
- O botão lateral **Iniciar** leva ao primeiro campo obrigatório. Depois ele vira **Próximo**, ou **Assinar** quando o próximo campo é de assinatura.
- Ao passar o mouse, cada campo mostra **Obrigatório** ou **Opcional**, ou a dica definida pelo remetente.
- Tipos de campo:
  - **Assinar** e **Rubricar**: abrem a janela de assinatura. Clicar numa assinatura já aplicada permite trocá-la.
  - **Nome, e-mail e Data da assinatura**: são preenchidos automaticamente. A data entra no momento da conclusão.
  - **Caixa de seleção**, **lista** (opção **Selecione**), **nota**, **texto**, **número**, **Empresa** e **Cargo**: são preenchidos pelo destinatário.
  - **Campos somente leitura**: não podem ser alterados.
- Erros de preenchimento:
  - **"Informe um e-mail válido."**
  - **"Informe apenas números."**
  - **"Informe apenas letras."**
  - **"Use o formato dd/mm/aaaa."**
  - **"CPF inválido."**
- Ao concluir com campos faltando: **"Preencha os campos obrigatórios: [lista]."** Preencha os campos citados e tente de novo.

### Janela de assinatura (Adotar sua assinatura)
- Abre ao clicar num campo **Assinar** ou **Rubricar**.
- A assinatura adotada é aplicada de uma vez em todos os campos de assinatura e rubrica do destinatário.
- Na forma **Assinatura manuscrita**, a janela tem esse título e aceita só o desenho feito na tela.
- Antes do botão, a janela mostra o texto de concordância: a assinatura (e as iniciais, quando pedidas) passam a ser a representação eletrônica da assinatura do destinatário.
- Botões: **Cancelar** e **Adotar e assinar**, ou **Assinar** quando a janela foi aberta pelo botão principal.
- Erros:
  - **"Desenhe sua assinatura no quadro com o dedo, o mouse ou uma caneta."**: na manuscrita, é obrigatório desenhar.
  - **"Imagem de assinatura inválida (máx. 3 MB)."** ou **"Imagem de assinatura inválida."**: use outra imagem ou desenhe.
- Se o destinatário estiver logado no ODSign com o mesmo e-mail, a assinatura fica guardada como padrão para as próximas vezes.

### Barra "Pronto para assinar?"
- Aparece no rodapé quando os campos estão completos. Explica o próximo passo de acordo com a forma de autenticação.
- Se o CPF ainda não foi informado, a barra avisa: "Antes, você vai digitar o seu CPF."
- Se o CPF ou CNPJ já foi informado, ele aparece na barra com o link **Alterar**.
- Durante o envio aparece "Finalizando a sua assinatura…".

## CPF ou CNPJ (quando o remetente pede)
- Ao clicar em **Assinar**, abre a janela **Digite seu CPF**: "[remetente] pede o seu CPF para confirmar a assinatura. Se você assina por uma empresa, digite o CNPJ."
- Como funciona o campo:
  - a pontuação é colocada sozinha ("Os pontos e o traço aparecem sozinhos");
  - com 12 números ou mais, o campo passa a ser **CNPJ**;
  - enquanto falta algo, aparece "Faltam X números" ou "Faltam X caracteres";
  - quando o número está correto, aparece **CPF conferido** ou **CNPJ conferido**.
- Para CNPJ com letras, use **O CNPJ tem letras? Usar o teclado com letras**. Para voltar, use **Voltar ao teclado de números**.
- O número fica registrado na trilha de assinaturas.
- Clique em **Continuar** (ativo só com número válido) ou **Cancelar**.
- Erros:
  - **"CPF inválido. Confira os números e digite de novo."** ou **"CNPJ inválido. Confira os números e digite de novo."**
  - **"O CPF tem 11 números. Confira e digite de novo."** ou **"O CNPJ tem 14 caracteres. Confira e digite de novo."**
  - **"Digite seu CPF ou CNPJ."** ou **"Informe seu CPF ou CNPJ para assinar."**
  - **"Aceite o termo de uso de assinatura eletrônica antes de informar o CPF ou CNPJ."**
  - **"Não foi possível conferir o número. Tente de novo."**

## Formas de autenticação (definidas pelo remetente)

### Link pessoal
- Ao clicar em **Assinar**, abre **Confirmar assinatura**: o destinatário assina eletronicamente com o próprio nome.
- Clique em **Confirmar e assinar**.

### Assinatura manuscrita
- Ao clicar em **Assinar**, abre o quadro para desenhar a assinatura.
- Ao confirmar, a assinatura é concluída.
- Se faltar o desenho: **"Desenhe sua assinatura para concluir."**

### Token por e-mail, por SMS ou pelo WhatsApp
- Ao clicar em **Assinar**, abre **Assinar com token por e-mail** (ou **por SMS** ou **pelo WhatsApp**). O código de 6 dígitos é enviado automaticamente ao destino parcialmente oculto.
- Digite o **Código de 6 dígitos** e clique em **Confirmar e assinar**.
- A janela informa "O código vale por X minutos." No e-mail, acrescenta: "Não chegou? Confira também a caixa de spam."
- **Reenviar código** fica disponível depois da contagem "Reenviar em X s".
- Erros:
  - **"Informe o código de 6 dígitos enviado ao seu e-mail."** ou **"…enviado ao seu celular."**
  - Mensagens de código incorreto ou expirado aparecem no próprio campo: peça um novo código.
- Se o e-mail ou o número não forem do destinatário, só o remetente pode corrigir.

### Documento pessoal (frente e verso)
- Ao clicar em **Assinar**, abre **Fotografe seu documento pessoal**.
- Escolha o tipo em **Qual documento você vai usar?** e clique em **Abrir a câmera**.
- No computador, também aparece **Continuar no celular**.
- Dicas mostradas na tela:
  - use o documento original, fora do plástico;
  - fique num lugar iluminado, sem reflexo;
  - use uma superfície escura e encaixe o documento inteiro na moldura.
- Na câmera:
  - aparece **Frente do documento** (1 de 2) e depois **Verso do documento** (2 de 2);
  - a moldura fica verde quando o documento está bem enquadrado;
  - **Tirar a foto** fica disponível com o documento enquadrado ou após alguns segundos tentando. A foto nunca é tirada sozinha;
  - também há **Trocar de câmera**, **Ligar a lanterna** (se o aparelho permitir) e **Fechar a câmera**.
- Depois de "Verificando o documento…":
  - se a foto não for aceita, aparece o motivo e o botão **Tentar de novo**;
  - com a frente aceita, aparece **Frente reconhecida** e o botão **Fotografar o verso**.
- No fim aparece **Documento reconhecido**. Cada lado tem **Fotografar de novo**. Clique em **Concluir assinatura**.
- Só vale a foto tirada pela câmera da página. Não há envio de imagem da galeria.
- Lados já aceitos ficam guardados mesmo se a janela for fechada.
- Erros:
  - **"A verificação de documentos está indisponível no momento. Tente de novo mais tarde."**
  - **"Não foi possível enviar a foto. Tente de novo."**
  - **"A foto enviada tem resolução maior que a aceita. Fotografe de novo pela câmera desta página."**
  - **"Aceite o termo de uso de assinatura eletrônica antes de fotografar o documento."**
  - **"Fotografe a frente e o verso do seu documento pessoal para concluir."**

### Selfie com documento
- Ao clicar em **Assinar**, abre **Tire uma selfie com seu documento**.
- Escolha o tipo em **Qual documento você vai segurar?** e clique em **Abrir a câmera**. A câmera usada é a frontal.
- Dicas mostradas na tela:
  - fique com luz à frente, sem boné nem óculos escuros;
  - segure o documento ao lado do rosto, com a foto dele virada para a câmera.
- Na câmera:
  - há duas molduras, **Seu rosto** (oval) e **Documento**. Cada uma fica verde quando bem enquadrada;
  - as molduras trocam de lado sozinhas, ou pelo botão **Trocar o lado do documento**;
  - também há **Trocar de câmera** e **Tirar a foto**.
- Depois de "Verificando a selfie…", aparece **Selfie aceita**. É possível usar **Tirar de novo**. Para terminar, clique em **Concluir assinatura**.
- Erros:
  - **"A verificação da selfie está indisponível no momento. Tente de novo mais tarde."**
  - **"A foto enviada tem resolução maior que a aceita. Tire a selfie de novo pela câmera desta página."**
  - **"Aceite o termo de uso de assinatura eletrônica antes de tirar a selfie."**
  - **"Tire a selfie segurando o seu documento para concluir."**
  - **"Não foi possível enviar a foto. Tente de novo."**

### Continuar no celular (documento e selfie)
- A tela **Continue pelo celular** mostra um QR Code e o link pessoal. O aviso diz: "Este link é pessoal: não compartilhe."
- Faça as fotos no celular. A página do computador se atualiza sozinha quando terminar, inclusive se a assinatura for concluída pelo celular.
- Para voltar, use **Usar a câmera deste computador**.

### Câmera que não abre
| Título na tela | Como resolver |
|---|---|
| **Permita o acesso à câmera** | Libere a câmera nas permissões. **iPhone:** Ajustes › Safari › Câmera › Permitir e recarregue a página. **Android:** cadeado ao lado do endereço › Permissões › Câmera › Permitir. **Computador:** ícone de câmera na barra de endereço. |
| **A câmera está em uso** | Feche outros aplicativos ou abas que estejam usando a câmera. |
| **Nenhuma câmera encontrada** | Use **Continuar no celular**. |
| **Conexão não segura** | Use **Tentar de novo** ou **Continuar no celular** (quando aparecer). |
| **Câmera indisponível neste navegador** | Use **Tentar de novo** ou **Continuar no celular** (quando aparecer). |
| **Não foi possível abrir a câmera** | Use **Tentar de novo** ou **Continuar no celular** (quando aparecer). |

## Outras ações
- **Terminar mais tarde**: mostra "Seu progresso foi salvo. Use o mesmo link do e-mail para continuar." Os campos são salvos à medida que são preenchidos.
- **Recusar assinar**: abre **Recusar assinatura**.
  - Preencha o **Motivo** (obrigatório, até 500 caracteres) e clique em **Recusar**.
  - O documento passa a ficar recusado e não pode mais ser assinado por ninguém.
  - O remetente e os demais destinatários são avisados.
  - Sem motivo: **"Informe o motivo da recusa."**

## Situações da página depois de assinar
| Título na tela | O que significa |
|---|---|
| **Pronto! Você concluiu sua parte.** | Falta alguém assinar. O documento final chega por e-mail quando todos assinarem. |
| **Finalizando o documento…** | Todos assinaram e a página se atualiza sozinha. Se demorar, aparece "Está demorando mais que o normal. Você receberá o documento assinado assim que ele ficar pronto." |
| **Documento concluído** | Os downloads ficam disponíveis e o documento assinado aparece abaixo. |
| **Documento recusado** | Não pode mais ser assinado. |
| **Documento anulado** | O remetente anulou o documento. A tela mostra o motivo. |
| **Documento expirado** | "O prazo para assinatura terminou. Fale com o remetente." |
| **Ainda não é a sua vez** | Há uma ordem de assinatura. Um e-mail chega quando for a vez do destinatário. |
| **Documento em correção** | O remetente está corrigindo. Aguarde um novo e-mail. |

Downloads disponíveis em **Documento concluído**:
- **Documento assinado**: o documento com a trilha de assinaturas no final.
- **Documento original**: o documento como foi enviado, antes das assinaturas.
- **Trilha completa (.zip)**: documento assinado, original, comprovante e provas de integridade.

Se aparecer **"Este documento não está disponível para assinatura."**, o documento mudou de situação (por exemplo, concluído, recusado, anulado ou expirado). Recarregue a página.

## Rodapé
- **Verificar documento**: abre a verificação de autenticidade.
- **Privacidade**: aparece quando disponível.
- Texto fixo: "Assinatura eletrônica · Lei 14.063/2020".

## Dúvidas comuns
- **"Não recebi o código."**
  - Confira o número ou e-mail parcialmente oculto mostrado na tela.
  - No e-mail, veja também o spam.
  - Aguarde a contagem e use **Reenviar código**.
  - Se o destino estiver errado, só o remetente pode corrigir.
- **"Pediu o código de acesso de novo."**: isso acontece em outro navegador ou aparelho, ou se o remetente trocou o código.
- **"Quero trocar minha assinatura."**: clique num campo já assinado para abrir a janela de novo.
- **"Digitei o CPF errado."**: use **Alterar** na barra inferior antes de concluir.
- **"Recusei sem querer."**: a recusa não pode ser desfeita pela página. O remetente precisa enviar um novo documento.
