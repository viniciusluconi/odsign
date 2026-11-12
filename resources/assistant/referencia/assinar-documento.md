# Assinar um documento recebido

## Para que serve
É a página que o destinatário abre pelo link recebido por e-mail para revisar, preencher e assinar um documento enviado pelo ODSign. Também mostra a situação do documento (aguardando, concluído, recusado etc.) e permite baixar o documento final.

- O destinatário **não precisa ter conta nem fazer login**. O acesso é pelo link pessoal.
- Os perfis da conta (administrador, remetente, visualizador) não se aplicam aqui. Quem decide como a pessoa assina é o remetente, ao enviar o documento.
- Destinatários que só precisam **visualizar** veem "enviou este documento para você visualizar" e apenas concluem, sem preencher campos obrigatórios.

## Onde fica
- Pelo link do e-mail de assinatura. Não há caminho no menu do app.
- No topo aparece o assunto do documento. Durante a assinatura, o título muda para **Revisar e concluir**.
- No rodapé ficam:
  - **Verificar documento**
  - **Privacidade** (quando disponível)
  - o aviso "Assinatura eletrônica · Lei 14.063/2020"

## Problemas com o link
- **"Link inválido."**: o link está incompleto ou não existe mais. Peça ao remetente para reenviar.
- **"Este link expirou. Peça ao remetente para reenviar."**: o remetente precisa reenviar o convite.

## Etapas de confirmação antes de abrir o documento
O remetente pode exigir confirmações extras. Enquanto elas não forem feitas, o documento fica fechado. Quando há mais de uma, a ordem é: código de acesso primeiro, depois o código pelo celular.

### Código de acesso
- Tela **Código de acesso**: "{Remetente} protegeu este documento. Digite o código combinado com o remetente."
- Preencha o campo **Código** e toque em **Validar**.
- Erros:
  - **"Código de acesso incorreto."**: confira o código com o remetente. O ODSign não informa esse código.
  - **"Muitas tentativas incorretas. Tente de novo em X min."**: aguarde o tempo indicado e tente de novo.
- Se o remetente trocar o código numa correção, será preciso informar o novo.
- Ao abrir o link em outro navegador ou aparelho, o código pode ser pedido de novo.

### Confirmação pelo WhatsApp ou por SMS
- Tela **Confirme que é você**: "{Remetente} pediu uma confirmação extra. Enviaremos um código pelo WhatsApp (ou por SMS) para {número parcialmente oculto}."
- Toque em **Enviar código pelo WhatsApp** ou **Enviar código por SMS**.
- Digite o **Código de 6 dígitos**. O botão **Validar** só fica ativo com os 6 dígitos.
- A tela informa a validade: "O código vale por N minutos."
- Para pedir outro, use **Reenviar código**. Antes de liberar, o botão mostra "Reenviar em X s".
- Essa confirmação também é exigida para ver e baixar o documento depois de concluído.
- Erros:
  - **"Não foi possível enviar o código."** (ou outra mensagem do envio): tente de novo após alguns instantes.
  - **"Informe primeiro o código de acesso."**: faça antes a etapa do código de acesso.
  - Código errado ou vencido: aparece uma mensagem no campo. Peça um novo código com **Reenviar código**.
- "Não reconhece este número? Fale com {remetente} ({e-mail})": somente o remetente pode corrigir o número.

## Termo de uso (Antes de começar)
No primeiro acesso aparece a janela **Antes de começar**, com o **Termo de uso de assinatura eletrônica**. O termo informa que:
- a assinatura eletrônica feita na plataforma é aceita como válida;
- ficam registrados o e-mail, o endereço IP, o navegador, a data e hora de cada ação e o resumo criptográfico (SHA-256) do documento, que constam no certificado de conclusão;
- a pessoa pode recusar a qualquer momento pelo menu "Outras ações" e pedir uma cópia em papel ao remetente;
- há links para **Termos de uso** e **Política de privacidade**, quando disponíveis.

O termo também explica a forma de assinatura escolhida pelo remetente. Para continuar, marque **Concordo em usar registros e assinaturas eletrônicas.** e toque em **Continuar**. A janela não pode ser fechada sem aceitar.

## A tela de assinatura
- No alto aparece "{Remetente} ({e-mail}) enviou este documento para você assinar". Abaixo podem aparecer:
  - a mensagem do envelope;
  - a **Mensagem para você:**, uma mensagem individual do remetente.
- O botão-guia à esquerda leva ao próximo campo obrigatório pendente. Ele aparece como **Iniciar**, depois **Próximo** e, quando o próximo campo é de assinatura, **Assinar**.
- Ao passar o dedo ou o mouse sobre um campo, aparece **Obrigatório**, **Opcional** ou uma dica do remetente.
- Topo da página:
  - botão **Assinar** (ou **Concluir** em documentos sem forma de assinatura definida);
  - menu **Outras ações** (⋮), com **Terminar mais tarde** e **Recusar assinar**.

### Tipos de campo
| Campo | Como funciona |
|---|---|
| **Assinar** / **Rubricar** | Abre a janela para adotar a assinatura. Depois de adotada, ela é aplicada em todos os campos de assinatura e rubrica da pessoa. Tocar num campo já assinado permite trocar a assinatura. |
| Nome, e-mail e **Data da assinatura** | Preenchidos automaticamente. A data é gravada no momento da conclusão. |
| Caixa de seleção | Marcar ou desmarcar. |
| Lista | Escolher uma opção em **Selecione**. |
| Texto, número, nota, **Empresa**, **Cargo** | Digitação livre, com limite de caracteres quando o remetente definiu. |
| Campos somente leitura | Não podem ser alterados. |

- O que a pessoa preenche é salvo automaticamente ao sair do campo.
- Mensagens de validação que podem aparecer:
  - **"Informe um e-mail válido."**
  - **"Informe apenas números."**
  - **"Informe apenas letras."**
  - **"Use o formato dd/mm/aaaa."**
  - **"CPF inválido."**

### Adotar a assinatura
- A janela se chama **Adotar sua assinatura**. Na assinatura manuscrita, chama-se **Assinatura manuscrita** e só permite desenhar.
- Botões: **Cancelar** e **Adotar e assinar**. Quando a janela foi aberta pelo botão **Assinar** do final, o botão é **Assinar** e já conclui.
- Erros:
  - **"Imagem de assinatura inválida (máx. 3 MB)."** / **"Imagem de assinatura inválida."**: use outra imagem ou desenhe a assinatura.
  - **"Desenhe sua assinatura no quadro com o dedo, o mouse ou uma caneta."**: na assinatura manuscrita não vale estilo pronto nem imagem.
- Se a pessoa estiver logada no ODSign com o mesmo e-mail do destinatário, a assinatura fica guardada como padrão para os próximos documentos.

## Concluir a assinatura
Com tudo preenchido, aparece a barra **Pronto para assinar?** (ou **Pronto para terminar?**) com o botão **Assinar**/**Concluir**. O que acontece em seguida depende da forma escolhida pelo remetente:

- **Link pessoal**: abre **Confirmar assinatura**. Toque em **Confirmar e assinar**.
- **Assinatura manuscrita**: abre o quadro para desenhar a assinatura, que conclui em seguida.
- **Token por e-mail, SMS ou WhatsApp**:
  - abre **Assinar com token por e-mail / por SMS / pelo WhatsApp** e o código de 6 dígitos é enviado na hora;
  - digite o código e toque em **Confirmar e assinar**;
  - o botão de reenvio mostra **Enviando…**, "Reenviar em X s", **Reenviar código** ou **Enviar código**;
  - por e-mail aparece também: "Não chegou? Confira também a caixa de spam."
- **Documento pessoal**: abre a câmera para fotografar a frente e o verso (veja abaixo).

Durante o envio aparece "Finalizando a sua assinatura…".

Erros possíveis:
- **"Preencha os campos obrigatórios: …"**: use **Próximo** para ir até os campos que faltam.
- **"Informe o código de 6 dígitos enviado ao seu e-mail."** / **"…ao seu celular."**: digite o código.
- Código incorreto ou vencido: aparece uma mensagem no campo. Peça outro com **Reenviar código**.
- **"Fotografe a frente e o verso do seu documento pessoal para concluir."**
- **"A verificação de documentos está indisponível no momento. Tente de novo mais tarde."**
- **"Este documento não está disponível para assinatura."**: o documento mudou de situação (por exemplo, foi anulado ou expirou). Recarregue a página.
- **"Informe o código de acesso."** / **"Confirme o código enviado pelo WhatsApp."** / **"Confirme o código enviado por SMS."**: faça a etapa de confirmação pendente.

## Fotografar o documento pessoal
1. Tela **Fotografe seu documento pessoal**. Escolha **Qual documento você vai usar?** e siga as dicas:
   - usar o original, fora do plástico;
   - ficar em lugar iluminado, sem reflexo;
   - apoiar o documento numa superfície escura.
2. Toque em **Abrir a câmera**. No computador há também **Continuar no celular**.
3. Na câmera aparecem **Frente do documento** (1 de 2) e depois **Verso do documento** (2 de 2).
   - Encaixe o documento na moldura. Ela fica verde quando o enquadramento está bom.
   - Toque no botão redondo **Tirar a foto**. Ele é liberado quando o documento está enquadrado ou após alguns segundos.
   - Também há botões para **Trocar de câmera** e para ligar ou desligar a lanterna, quando o aparelho permite.
4. Aparece "Verificando o documento…". Se a foto não for aceita, surge uma orientação em vermelho e o botão **Tentar de novo**.
5. Com a frente aceita, aparece **Frente reconhecida**: "Agora vire o documento para fotografar o verso." Toque em **Fotografar o verso** ou aguarde, porque a câmera segue sozinha.
6. Com os dois lados aceitos, aparece **Documento reconhecido**. É possível **Fotografar de novo** qualquer lado. Toque em **Concluir assinatura**.

Outras informações:
- A foto é tirada só pela câmera do navegador. Não é possível escolher imagem da galeria.
- Os lados já aceitos ficam guardados, mesmo que a janela seja fechada.
- As fotos são anexadas à trilha de assinaturas do documento assinado, que as partes recebem.
- **Continue pelo celular**: aponte o celular para o QR Code ou abra o link mostrado nele. A página do computador se atualiza sozinha quando as fotos terminarem. Para voltar, use **Usar a câmera deste computador**. O link é pessoal e não deve ser compartilhado.

Problemas com a câmera:
- **Conexão não segura** ou **Câmera indisponível neste navegador**: use outro navegador atualizado ou **Continuar no celular**.
- **Permita o acesso à câmera**:
  - iPhone: Ajustes › Safari › Câmera › Permitir, e recarregue a página;
  - Android: toque no cadeado ao lado do endereço › Permissões › Câmera › Permitir;
  - computador: clique no ícone de câmera na barra de endereço e permita.
- **Nenhuma câmera encontrada**: use **Continuar no celular**.
- **A câmera está em uso**: feche outros aplicativos ou abas que estejam usando a câmera e tente de novo.
- **Não foi possível abrir a câmera** / **"Não foi possível enviar a foto. Tente de novo."**: toque em **Tentar de novo**.

## Terminar mais tarde
Em **Outras ações › Terminar mais tarde** aparece: "Seu progresso foi salvo. Use o mesmo link do e-mail para continuar." Os campos preenchidos continuam salvos.

## Recusar assinar
- Em **Outras ações › Recusar assinar** abre a janela **Recusar assinatura**: "O remetente e os demais destinatários serão avisados e o documento não poderá mais ser assinado."
- O **Motivo** é obrigatório, com até 500 caracteres. Sem motivo aparece **"Informe o motivo da recusa."**
- Toque em **Recusar**. O documento passa a **Documento recusado** para todos.

## Situações do documento
| Tela | O que significa |
|---|---|
| **Pronto! Você concluiu sua parte.** | Quando todos assinarem, a pessoa recebe o documento final por e-mail. |
| **Finalizando o documento…** | Todos assinaram e o documento está sendo gerado. A página se atualiza sozinha. Se passar de alguns minutos, aparece "Está demorando mais que o normal. Você receberá o documento assinado assim que ele ficar pronto." |
| **Documento concluído** | Mostra os downloads e o documento assinado logo abaixo. |
| **Documento recusado** | Não pode mais ser assinado. |
| **Documento anulado** | O remetente anulou o documento. O motivo aparece na tela. |
| **Documento expirado** | "O prazo para assinatura terminou. Fale com o remetente." |
| **Ainda não é a sua vez** | Há uma ordem de assinatura. A pessoa recebe um e-mail quando chegar a vez dela. |
| **Documento em correção** | O remetente está corrigindo o documento. Aguarde um novo e-mail. |

Downloads disponíveis no documento concluído:
- **Documento assinado**: o documento com a trilha de assinaturas no final.
- **Documento original**: o documento como foi enviado, antes das assinaturas.
- **Trilha completa (.zip)**: documento assinado, original, comprovante e provas de integridade.

## Dúvidas comuns
- **Não recebi o código.**
  - Aguarde o contador e use **Reenviar código**.
  - No e-mail, confira a caixa de spam.
  - Se o número ou e-mail mostrado estiver errado, só o remetente pode corrigir.
- **Errei o código de acesso várias vezes.** Aguarde o tempo informado na mensagem e confirme o código com o remetente.
- **Posso assinar depois?** Sim. Use **Terminar mais tarde** e volte pelo mesmo link.
- **A moldura ficou verde, mas a foto não saiu.** A foto nunca é tirada sozinha: toque no botão redondo **Tirar a foto**.
- **Comecei a fotografar no computador e quero usar o celular.** Use **Continuar no celular**. Os lados já aceitos são mantidos.
- **Posso trocar a assinatura?** Sim, antes de concluir: toque num campo já assinado.
- **O remetente fica sabendo que abri?** A abertura fica registrada no histórico do documento. O remetente pode receber um aviso, conforme a configuração da conta dele.
