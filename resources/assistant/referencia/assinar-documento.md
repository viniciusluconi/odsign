# Assinar um documento recebido

## Para que serve
É a página que a pessoa abre pelo link que recebeu do remetente. Nela ela pode ler o documento, preencher os campos, enviar documentos pedidos e assinar. Também pode aprovar, homologar ou acusar recebimento, conforme o que o remetente pediu. Depois de concluído, é nela que se baixa o documento.

- **Não precisa de conta nem de login.** Basta abrir o link pessoal recebido. Os avisos chegam pela forma de envio que o remetente escolheu: e-mail, WhatsApp ou SMS.
- Tudo o que a página pede é definido pelo remetente ao preparar o envio: código de acesso, código pelo celular, CPF/CNPJ, rubrica, documentos pedidos, papel na assinatura e forma de autenticação.
- Os perfis da conta (administrador, remetente, visualizador) não se aplicam aqui. Quem assina é o destinatário, pelo link.

## Antes de abrir: código de acesso
Aparece quando o remetente protegeu o documento com um código combinado.
- Tela **Código de acesso**, com a frase "*[Remetente]* protegeu este documento. Digite o código combinado com o remetente."
- Campo **Código** (até 50 caracteres) e botão **Validar**.
- Rodapé: "Não tem o código? Fale com *[remetente]* (*[e-mail]*)."
- Erros:
  - "**Código de acesso incorreto.**": confira com o remetente e digite de novo.
  - "**Muitas tentativas incorretas. Tente de novo em X min.**": aguarde o tempo indicado. Se continuar sem o código, fale com o remetente.
- O código pode ser pedido de novo se o remetente trocá-lo numa correção, ou ao abrir o link em outro navegador ou aparelho.

## Antes de abrir: confirmação pelo WhatsApp ou SMS
Aparece quando o remetente pediu uma confirmação extra pelo celular. Se houver também código de acesso, ele vem primeiro.
- Tela **Confirme que é você**: "*[Remetente]* pediu uma confirmação extra. Enviaremos um código pelo WhatsApp / por SMS para *[número parcialmente oculto]*."
- Botão **Enviar código pelo WhatsApp** ou **Enviar código por SMS**.
- Depois do envio:
  - Aparece o campo do código de 6 dígitos, com o prazo de validade abaixo dele ("O código vale por X minutos.").
  - **Validar** só fica ativo com os 6 dígitos.
  - O botão de reenviar libera após um tempo de espera.
- Rodapé: "Não reconhece este número? Fale com *[remetente]*." Só o remetente pode corrigir o número.
- Erros:
  - "**Não foi possível enviar o código.**": tente de novo em instantes.
  - "**Informe primeiro o código de acesso.**": volte e digite o código de acesso.
  - Código incorreto ou expirado: aparece uma mensagem abaixo do campo. Use o reenviar e digite o novo código.
- Essa confirmação também é exigida para baixar o documento depois de concluído.

## A tela do documento
**Cabeçalho (fixo no topo)**
- Mostra o assunto do documento.
- Botão principal com a ação pedida: **Assinar**, **Aprovar**, **Homologar** ou **Acusar recebimento**. Em envios antigos, sem forma de autenticação, aparece **Concluir**.
- Menu **Outras ações** (⋮), com:
  - **Terminar mais tarde**
  - **Recusar assinatura**

**Aviso do topo**
- O assunto e a frase "*[Remetente]* enviou este documento para você *assinar* / *assinar como [papel]* (ex.: testemunha) / *aprovar* / *homologar* / *confirmar o recebimento* / *visualizar*".
- O e-mail do remetente e, se houver prazo, "**Expira em** *[data]*".
- A mensagem do envio e, se houver, **Mensagem para você:** com uma mensagem individual.
- O link do **termo de uso de assinatura eletrônica**.
- Os documentos pedidos, se houver (veja abaixo).

**Documento e rodapé**
- Com mais de um documento, cada um tem o título "Documento 1 de N · *[nome]*" e o número de páginas.
- Rodapé: **Verificar documento**, **Privacidade** e "Assinatura eletrônica · Lei 14.063/2020".

## Campos no documento (quando o remetente colocou)
**Navegação**
- Um botão à esquerda leva de campo em campo: **Iniciar**, depois **Próximo**, ou **Assinar** quando o próximo campo pendente é de assinatura.
- Ao passar o mouse, cada campo mostra **Obrigatório**, **Opcional** ou a dica do remetente.

**Tipos de campo**
- **Assinar** / **Rubricar**: abre a janela de adotar assinatura. Também serve para trocar uma assinatura já adotada.
- Nome, e-mail e "Data da assinatura": são preenchidos sozinhos ao concluir.
- Caixa de seleção, lista (**Selecione**), texto, número, nota, **Empresa** e **Cargo**.
- Alguns campos podem estar só para leitura.

**Salvamento e erros**
- O que a pessoa digita é salvo automaticamente.
- Mensagens de validação:
  - "**Informe um e-mail válido.**"
  - "**Informe apenas números.**"
  - "**Informe apenas letras.**"
  - "**Use o formato dd/mm/aaaa.**"
  - "**CPF inválido.**"
- Ao tentar concluir com algo faltando, a página leva ao próximo campo pendente. Se o erro vier na conclusão, aparece "**Preencha os campos obrigatórios: …**".

## Janela de adotar a assinatura
- Título **Adotar sua assinatura**. Na forma "assinatura manuscrita", o título é **Assinatura manuscrita** e só é possível desenhar.
- Já vem com o nome e as iniciais da pessoa.
- Botões:
  - **Cancelar**
  - **Adotar e assinar**, ou diretamente **Assinar** / **Rubricar e assinar** quando a janela foi aberta pelo botão principal.
- Ao selecionar o botão, a pessoa concorda que a assinatura (e as iniciais, quando pedidas) valem como sua representação eletrônica.
- Quem está logado no ODSign com o mesmo e-mail do destinatário:
  - já encontra a assinatura salva;
  - a nova assinatura adotada fica como padrão.
- Erros:
  - "**Desenhe sua assinatura no quadro com o dedo, o mouse ou uma caneta.**" / "**Desenhe sua assinatura para concluir.**": na manuscrita, é preciso desenhar, não vale estilo pronto nem imagem.
  - "**Imagem de assinatura inválida (máx. 3 MB).**" / "**Imagem de assinatura inválida.**": use outra imagem ou desenhe.

## Barra "Pronto para assinar?"
- Aparece no rodapé quando os campos obrigatórios estão preenchidos.
- O título acompanha a ação: **Pronto para assinar?**, **Pronto para aprovar?**, **Pronto para homologar?**, **Pronto para confirmar o recebimento?** ou **Pronto para terminar?**
- Uma frase resume os próximos passos. Exemplo: "Leia o documento e selecione Assinar. Depois, você envia o documento pedido, digita seu CPF, rubrica as 3 páginas e confirma com o código que enviaremos por SMS."
- Mostra o CPF/CNPJ já informado, com **Alterar**.
- No celular, o botão principal fica só nesta barra.

## Termo de uso de assinatura eletrônica
- O termo é aceito ao selecionar o botão principal ou ao enviar os documentos pedidos. A frase fica ao lado do botão: "Ao selecionar Assinar, você aceita o termo de uso."
- O link abre a janela **Termo de uso de assinatura eletrônica**, só para leitura, com o botão **Fechar**. Ela explica:
  - a validade da assinatura eletrônica;
  - os dados registrados: e-mail, IP, navegador, data e hora e o resumo do documento;
  - a forma de autenticação, o CPF, a rubrica e os documentos pedidos;
  - que é possível recusar pelo menu "Outras ações" e pedir uma cópia em papel ao remetente;
  - os links de **Termos de uso** e **Política de privacidade**, quando existem.
- O aceite fica registrado na trilha de assinaturas.
- Mensagens quando o termo ainda não foi aceito: "**Aceite o termo de uso de assinatura eletrônica antes de…**" (assinar, enviar documentos, informar o CPF ou CNPJ, fotografar o documento ou tirar a selfie). Para resolver, selecione o botão principal, que aceita o termo e segue.

## Ordem dos passos ao selecionar Assinar
1. Campos obrigatórios pendentes: a página leva até eles.
2. Aceite do termo.
3. Documentos pedidos obrigatórios.
4. CPF ou CNPJ, se pedido.
5. A forma de autenticação escolhida pelo remetente. A rubrica, quando pedida, vai junto na janela final.

## Documentos pedidos pelo remetente
**No aviso do topo**
- Enquanto falta enviar: "Antes de assinar, envie: *[lista, com (opcional) nos não obrigatórios]*", com **Enviar agora**.
- Depois de enviado: "Documentos pedidos enviados.", com **Ver ou trocar**.

**Na janela de envio**
- Título **Envie o documento pedido** / **Envie os documentos pedidos**.
- Regras:
  - formatos PDF, JPG ou PNG;
  - até 10 MB por arquivo;
  - até 5 arquivos por documento;
  - só o remetente abre os arquivos.
- Botões:
  - **Enviar arquivo** e, depois do primeiro, **Enviar mais um**. No celular, dá para usar a câmera ou a galeria.
  - **Retirar** (X), para remover um arquivo. Funciona até a assinatura.
  - **Continuar**: aparece quando a janela foi aberta pelo botão principal e só fica ativo com os obrigatórios enviados.
  - **Cancelar** / **Fechar**.

**Erros**
- "**_[arquivo]_: o arquivo passa de 10 MB.**" e "**O arquivo passa de 10 MB. Envie um arquivo menor (fotos do celular costumam ter 2 a 5 MB).**"
- "**Envie no máximo 5 arquivos para cada documento.**": retire um arquivo antes de enviar outro.
- "**Envie o documento em PDF, JPG ou PNG.**"
- "**Não foi possível receber o arquivo. Tente de novo; o limite é de 10 MB.**"
- "**Envie o documento pedido: …**" / "**Envie os documentos pedidos: …**": a janela reabre para completar o envio.

## CPF ou CNPJ
- Janela **Digite seu CPF**: "*[Remetente]* pede o seu CPF para confirmar a assinatura. Se você assina por uma empresa, digite o CNPJ."
- Como o campo funciona:
  - a pontuação entra sozinha;
  - com mais de 11 números, o campo vira **CNPJ**.
- Mensagens de ajuda: "Os pontos e o traço aparecem sozinhos", "Faltam N números" e, quando o número confere, "CPF conferido" ou "CNPJ conferido".
- **O CNPJ tem letras? Usar o teclado com letras** / **Voltar ao teclado de números**.
- **Continuar** só fica ativo com um número válido. Também há **Cancelar**.
- O número fica registrado na trilha de assinaturas. Para trocar, use **Alterar** na barra de baixo.
- Erros:
  - "**CPF inválido. Confira os números e digite de novo.**"
  - "**CNPJ inválido. Confira os números e digite de novo.**"
  - "**O CPF tem 11 números. Confira e digite de novo.**"
  - "**O CNPJ tem 14 caracteres. Confira e digite de novo.**"
  - "**Digite seu CPF ou CNPJ.**" / "**Informe seu CPF ou CNPJ para assinar.**"
  - "**Não foi possível conferir o número. Tente de novo.**"

## Formas de autenticação

### Link pessoal
- Abre uma janela de confirmação. O título acompanha a ação: **Confirmar assinatura**, **Confirmar aprovação**, **Confirmar homologação** ou **Confirmar recebimento**.
- Texto: "Ao confirmar, você assina *[documento]* eletronicamente, em nome de *[nome]*…"
- Botões **Cancelar** e **Confirmar e assinar** (ou **Rubricar e assinar**, **Confirmar e aprovar** etc.).

### Assinatura manuscrita
- Abre a janela **Assinatura manuscrita** para desenhar na tela.
- O botão da janela já conclui a assinatura.

### Código por e-mail, SMS ou WhatsApp
- Janela "*[Ação]* com código por e-mail / por SMS / pelo WhatsApp". O código de 6 dígitos é enviado ao abrir a janela.
- Abaixo do campo aparece a validade. No e-mail, também: "Não chegou? Confira também a caixa de spam."
- O botão de reenviar libera após um tempo de espera.
- O botão final (**Confirmar e assinar** ou equivalente) só fica ativo com os 6 dígitos.
- Rodapé: "Não reconhece este e-mail / este número? Fale com *[remetente]*."
- Erros:
  - "**Informe o código de 6 dígitos enviado ao seu e-mail.**" / "**…ao seu celular.**"
  - Código incorreto ou expirado: aparece a mensagem no campo. Reenvie e digite o novo código.

### Documento pessoal (frente e verso)
**Introdução**
- Tela **Fotografe seu documento pessoal**, com a escolha **Qual documento você vai usar?**
- Botões **Abrir a câmera** e, no computador, **Continuar no celular**.
- **Dicas para a foto sair na primeira**:
  - documento original, fora do plástico;
  - lugar iluminado, sem reflexo;
  - superfície escura, documento inteiro na moldura.

**Na câmera**
- Indicação **Frente do documento** "1 de 2". A moldura fica verde quando o documento está bem enquadrado.
- Botões:
  - **Tirar a foto**: a foto só sai quando a pessoa toca.
  - **Trocar de câmera**.
  - Lanterna, quando o aparelho tem.
  - **Fechar a câmera**.
- "Verificando o documento…": se a foto não for aceita, aparece o motivo e **Tentar de novo**.
- **Frente reconhecida** → "Agora vire o documento para fotografar o verso." → **Fotografar o verso**.

**Final**
- **Documento reconhecido**, com as duas fotos e **Fotografar de novo** em cada uma.
- Botão **Concluir assinatura** (ou **Rubricar e assinar** / **Confirmar e aprovar**…).
- As fotos são tiradas só pela câmera da página e anexadas à trilha de assinaturas que as partes recebem.

### Selfie com documento
**Introdução**
- Tela **Tire uma selfie com seu documento**, com a escolha **Qual documento você vai segurar?**
- **Abrir a câmera** / **Continuar no celular**.
- **Dicas para a selfie sair na primeira**: luz à frente, sem boné nem óculos escuros, documento ao lado do rosto com a foto virada para a câmera.

**Na câmera (frontal)**
- Molduras **Seu rosto** (oval) e **Documento** (retângulo). Cada uma fica verde quando está bem enquadrada.
- Botões:
  - Trocar o lado do documento (dica **Documento do outro lado**). As molduras também trocam sozinhas quando o rosto fica do outro lado.
  - **Trocar de câmera**.
  - **Tirar a foto**.
- "Verificando a selfie…".

**Final**
- **Selfie aceita**, com **Tirar de novo** e **Concluir assinatura** (ou equivalente).

### Mensagens das fotos
- "**Não foi possível enviar a foto. Tente de novo.**"
- "**A foto enviada tem resolução maior que a aceita. Fotografe de novo pela câmera desta página.**" (ou "Tire a selfie de novo…").
- "**Fotografe a frente e o verso do seu documento pessoal para concluir.**" / "**Tire a selfie segurando o seu documento para concluir.**"
- "**A verificação de documentos está indisponível no momento. Tente de novo mais tarde.**" / "**A verificação da selfie está indisponível no momento. Tente de novo mais tarde.**"

### Problemas com a câmera
| Título na tela | Como resolver |
|---|---|
| **Permita o acesso à câmera** | iPhone: Ajustes › Safari › Câmera › Permitir, e recarregue a página. Android: cadeado ao lado do endereço › Permissões › Câmera › Permitir. Computador: ícone de câmera na barra de endereço. |
| **A câmera está em uso** | Feche outros aplicativos ou abas que usam a câmera. |
| **Nenhuma câmera encontrada** | Use **Continuar no celular**. |
| **Câmera indisponível neste navegador** / **Conexão não segura** / **Não foi possível abrir a câmera** | Tente outro navegador ou siga pelo celular. |

- Opções: **Tentar de novo** e **Continuar no celular**. No celular, esta última só aparece quando não há câmera.

### Continuar no celular
- Tela **Continue pelo celular**, com QR Code e o link pessoal ("Este link é pessoal: não compartilhe.").
- A página do computador se atualiza sozinha quando as fotos terminam no celular.
- **Usar a câmera deste computador** volta para a câmera do computador.
- Fechar a câmera não perde as fotos já aceitas.

## Rubrica de todas as páginas
- Quando o remetente pede, a rubrica vai junto com a assinatura, sem passo à parte.
- A janela final mostra uma prévia das iniciais com "Rubrica · *[data]*" e a frase "Suas iniciais vão no canto das N páginas do documento assinado."
- O botão passa a ser **Rubricar e assinar** (ou **Rubricar e aprovar** etc.).
- Erro: "**Confirme a rubrica das páginas para assinar.**": conclua pela janela final, que mostra a rubrica.

## Depois de concluir
Durante o envio aparece "**Finalizando a sua assinatura…**". Depois, a página mostra a situação:

| Título | Texto |
|---|---|
| **Pronto! Você concluiu sua parte.** | "Quando todos concluírem, você receberá o documento assinado." Já é possível baixar o **Documento original**. |
| **Finalizando o documento…** | Todos assinaram e o documento assinado está sendo gerado. A página se atualiza sozinha por alguns minutos. Se demorar: "Está demorando mais que o normal. Você receberá o documento assinado assim que ele ficar pronto." |
| **Documento concluído** | Downloads disponíveis e o documento assinado exibido na própria página. |
| **Documento recusado** | "Este documento foi recusado e não pode mais ser assinado." |
| **Documento anulado** | "O remetente anulou este documento." Com o motivo, quando houver. |
| **Documento expirado** | "O prazo para assinatura terminou. Fale com o remetente." |
| **Ainda não é a sua vez** | Há ordem de assinatura. A pessoa recebe um aviso quando chegar a vez dela. |
| **Documento em correção** | O remetente está corrigindo. Um novo aviso chega quando ele terminar. |

**Downloads do documento concluído**
- **Documento assinado**: com a trilha de assinaturas no final. É o download em destaque.
- **Documento original**: como foi enviado, antes das assinaturas.
- **Trilha completa (.zip)**: documento assinado, original, comprovante e provas de integridade.

**Outras informações da tela final**
- O assunto, "Enviado por *[remetente]*" e o e-mail dele.
- Para quem não está logado numa conta, pode aparecer o convite "Também precisa colher assinaturas? **Experimente o ODSign grátis**".

## Terminar mais tarde
- Em **Outras ações** › **Terminar mais tarde**, aparece: "Seu progresso foi salvo. Para continuar, abra o mesmo link que você recebeu."
- Os campos preenchidos e os arquivos enviados ficam guardados.

## Recusar assinatura
- Em **Outras ações** › **Recusar assinatura**, abre a janela de mesmo nome: "O remetente e os demais destinatários serão avisados e o documento não poderá mais ser assinado."
- Campo **Motivo**: obrigatório, até 500 caracteres. O remetente recebe o motivo junto com o aviso.
- O botão **Recusar** fica bloqueado sem motivo (dica "Escreva o motivo para recusar."). Também há **Cancelar**.
- Erro: "**Informe o motivo da recusa.**"
- A recusa encerra o documento para todos. Não dá para desfazer pela página. Para assinar depois, a pessoa precisa de um novo envio do remetente.

## Outras mensagens possíveis
- "**Link inválido.**": o link está incompleto ou não existe mais. Peça um novo envio ao remetente.
- "**Este link expirou. Peça ao remetente para reenviar.**"
- "**Este documento não está disponível para assinatura.**": o documento já foi concluído, recusado, anulado, expirou, está em correção ou não é a vez da pessoa. Recarregue a página para ver a situação.
- "**Informe o código de acesso.**", "**Confirme o código enviado pelo WhatsApp.**", "**Confirme o código enviado por SMS.**": recarregue a página e faça a confirmação pedida.

## Dúvidas comuns
- **Preciso criar conta?** Não. O link pessoal basta.
- **Posso assinar pelo celular?** Sim. A página se adapta, e o botão principal fica na barra de baixo.
- **O código não chegou.** Espere o botão de reenviar liberar. No e-mail, confira o spam. Se o número ou e-mail mostrado não for seu, só o remetente pode corrigir.
- **O botão Continuar/Validar não ativa.** O código precisa ter 6 dígitos. No CPF/CNPJ, o número precisa ser válido. Nos documentos pedidos, todos os obrigatórios precisam estar enviados.
- **Posso mandar a foto do documento pela galeria?** Não. Na verificação de documento pessoal e na selfie, a foto é tirada pela câmera da página. A galeria só vale para os documentos pedidos.
- **Assinei, mas não recebi o documento assinado.** Ele só sai quando todos concluírem. Até lá, dá para baixar o original pelo mesmo link.
- **Abri o link e pediu o código de novo.** Isso acontece em outro navegador ou aparelho, ou se o remetente trocou o código.
- **Como confiro se um documento é autêntico?** Pelo link **Verificar documento**, no rodapé da página.
