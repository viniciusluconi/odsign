# Preparar e enviar um envelope

## Para que serve
Nesta tela você monta o envelope: adiciona os documentos, escolhe quem participa e como cada pessoa recebe e confirma a assinatura, escreve a mensagem e envia. A mesma tela também é usada para:
- **Montar um modelo.** O título da etapa é **Modelo**.
- **Corrigir um envelope já enviado.** O título da etapa é **Correção do envelope**.

## Onde fica
- A tela abre quando você começa um envelope ou um modelo, ou quando usa a opção **Corrigir** de um envelope em curso.
- Em **Contatos › Enviar documento**, o envelope já abre com o contato como primeiro destinatário.
- Os documentos só podem ser adicionados, reordenados ou eliminados pelo **administrador** da conta ou por quem criou o envelope.

## Barra superior
- **Enviar para assinatura** salva e envia de uma vez. No celular, o botão aparece como **Enviar**.
- **Salvar modelo** aparece no lugar do botão de envio quando você monta um modelo (**Salvar** no celular).
- **Enviar correções** aparece no lugar do botão de envio durante uma correção.
- **Descartar rascunho** ou **Descartar modelo** apaga o que está sendo preparado e volta para a lista. Logo depois aparece a opção **Desfazer**. Esse botão não aparece numa correção.
- Fechar a tela guarda o rascunho, sem enviar.

## Avisos no topo
- **Corrigindo um envelope enviado**: "Ninguém consegue assinar enquanto a correção está aberta." Quando alguém já assinou, o aviso completa que quem já assinou fica como está e, se for o caso, que os documentos também ficam. Ao enviar as correções, quem ainda não assinou recebe um novo convite.
- **Limite do mês**: aparece quando restam 3 envelopes ou menos no mês.
  - Os títulos são **Restam N envelopes neste mês**, **Resta 1 envelope neste mês** ou **Os envelopes do mês acabaram**.
  - O administrador vê "Veja os planos em Configurações › Plano e cobrança."
  - As demais pessoas veem "Fale com o administrador da conta."
  - Esse aviso não aparece em modelos nem em correções.
- **Não foi possível enviar**: mostra as pendências apontadas no envio. A lista está mais abaixo, na seção de erros.

## Só no modelo
- **Nome do modelo**: obrigatório, até 150 caracteres.
- **Descrição (opcional)**: até 1.000 caracteres.

## Adicionar documentos
- Arraste os arquivos para a área indicada ou clique em **Carregar**. Dá para enviar vários de uma vez.
- **Formatos aceitos:** PDF e imagens (PNG, JPG). Arquivos de texto (DOC, DOCX, ODT, RTF, TXT) só entram quando o plano inclui a conversão de Word. Sem ela, a tela indica "Word no plano …".
- **Tamanho:** até 25 MB por arquivo.
- Todo arquivo vira PDF. Cada linha mostra o nome (clique para abrir), o número de páginas e o tamanho.
- Com mais de um documento, use **Mover para cima** e **Mover para baixo** para mudar a ordem.
- **Eliminar** tira o documento de vez.
- Se o **Assunto** estiver vazio, ele é preenchido sozinho com o nome do documento, sem a extensão (de "Contrato.pdf", por exemplo, vem "Contrato"). Isso não acontece em modelos.
- Ao concluir o carregamento, aparece **Documento adicionado.** ou **Documentos adicionados.**

**Erros ao carregar:**
- **"nome do arquivo: arquivo acima de 25 MB."** Reduza o arquivo ou divida em partes.
- **"Não foi possível ler o arquivo …. Confira se ele abre no computador, salve de novo como PDF e envie outra vez."** O arquivo pode estar corrompido ou protegido.

**Correção com assinaturas:**
- Os documentos aparecem como **Assinado, não muda**.
- Para trocar um documento, anule o envelope e envie uma cópia corrigida.

## Adicionar destinatários
- **Sou o único signatário**: deixa só você na lista e desliga a ordem de assinatura. Não aparece em modelos.
- **Definir a ordem de assinatura**: mostra o campo **Ordem** em cada pessoa, de 1 a 50.
  - Quem tem o mesmo número assina ao mesmo tempo.
  - Ao desmarcar, todos passam a assinar ao mesmo tempo.
- **Adicionar destinatário** inclui mais uma pessoa.
- **Incluir-me** coloca você na lista com os seus dados. Você nunca é adicionado aos contatos.
- O **X** do cartão remove a pessoa. Ele só aparece quando há mais de uma.

### Campos de cada pessoa
- **Nome** (obrigatório): ao digitar, aparecem sugestões dos contatos da agenda e de envios recentes. Escolher uma sugestão preenche nome, e-mail e celular.
- **No modelo**, os campos são outros:
  - **Função** (obrigatória, ex.: Cliente, Testemunha).
  - **Nome (opcional)**.
  - Num envelope criado a partir do modelo, a função aparece no topo do cartão.
- **Forma de envio**: **E-mail**, **WhatsApp** ou **SMS**.
  - WhatsApp e SMS só aparecem quando estão disponíveis e incluídos no plano.
  - Com e-mail, informe o endereço. Com WhatsApp ou SMS, informe o celular com DDD.
  - O convite, os lembretes e os avisos vão pela forma de envio escolhida.
- **Papel**: como a pessoa participa. O padrão é **Assinar**. As opções são:
  - **Qualificações** (ex.: testemunha). Use **Adicionar papel** para somar até 3 qualificações.
  - **Outro papel**: escreva qual no campo "Qual papel? Ex.: Síndico" (até 60 caracteres).
  - **Ações**: aprovar, homologar ou acusar recebimento. Elas trocam o botão de assinar pela ação e ficam sozinhas, sem outros papéis.
  - **Só recebe uma cópia** ou **Só visualiza**: a pessoa não assina.
  - O papel aparece para quem assina e na trilha de assinaturas.
  - Testemunhas sempre informam o CPF. Pela Lei 14.620/2023, testemunhas são dispensáveis no título executivo eletrônico, mas continuam aceitas.
- **Forma de autenticação**: só para quem assina. A assinatura vai para a trilha de assinaturas anexada ao fim do documento, sem precisar posicionar campos. As opções são:
  - **Link pessoal**: "Assina pelo link pessoal, sem outra confirmação."
  - **Assinatura manuscrita** (padrão): "Desenha a assinatura na tela, com o dedo ou o mouse."
  - **Token por e-mail**: código de 6 dígitos por e-mail. Só funciona com envio por e-mail e aparece como "(só com envio por e-mail)".
  - **Token por SMS ou WhatsApp**: código de 6 dígitos. Se a forma de envio for e-mail, aparece um campo para o celular que recebe o token. Se for pelo celular, o token vai para o mesmo número do convite.
  - **Documento pessoal**: "Fotografa a frente e o verso de um documento com foto."
  - **Selfie com documento**: "Tira uma selfie segurando um documento com foto."
  - Uma forma indisponível aparece como "(indisponível)". O motivo está na dica ⓘ: fora do plano, ainda não ativada na plataforma ou limite mensal atingido.

### Mais opções
Clique em **Mais opções** para abrir os itens abaixo e em **Menos opções** para recolher. Com a área fechada, um resumo mostra o que está ligado: Pede CPF, Rubrica, documentos pedidos, Código de acesso e Mensagem privada.

- **Pedir CPF ou CNPJ antes de assinar**:
  - Vem marcado por padrão e o número vai para a trilha de assinaturas.
  - Desmarque para quem não tem CPF, como um estrangeiro.
  - Para testemunhas, fica sempre marcado.
- **Rubricar todas as páginas**: as iniciais saem no canto de cada página do documento assinado.
- **Documentos pedidos**: depende do plano. Sem ele, aparece "Pedir documentos a quem assina faz parte do plano …". Para usar:
  1. Clique em **Pedir documentos (RG, comprovante…)** ou em **Alterar documentos pedidos**.
  2. Na janela, escolha entre as **Sugestões** ou clique em **Outro documento**. O limite é de 10 documentos.
  3. Em cada documento, ajuste o nome (até 80 caracteres) e a opção **Obrigatório**. Use **Adicionar instrução** para um texto de até 200 caracteres.
  4. Clique em **Salvar documentos** ou em **Cancelar**.
  - A pessoa envia os arquivos antes de assinar, em PDF, JPG ou PNG.
  - Só você e os administradores da conta abrem esses arquivos.
  - Se o plano não inclui o recurso, os pedidos que vieram de um modelo ou de uma cópia podem ser mantidos ou tirados, mas não editados.
- **Código de acesso**: depende do plano. Sem ele, aparece "O código de acesso faz parte do plano …".
  - O destinatário precisa digitar o código para abrir o documento. Combine o código com ele.
  - Aceita até 50 caracteres.
  - Deixar o campo vazio mantém o código atual. **Remover código** apaga o código.
  - Se o plano não permite definir ou trocar o código, ainda é possível removê-lo.
- **Mensagem privada (opcional)**: até 1.000 caracteres. Só essa pessoa vê, no convite e na página de assinatura.
- **Já está nos contatos** ou **Adicionar aos contatos**:
  - **Adicionar aos contatos** vem marcado e, no envio, coloca a pessoa na agenda da conta.
  - Não aparece em modelos nem para você mesmo.
  - Trocar o nome ou digitar outro e-mail ou celular desfaz a ligação com o contato.
  - Se você digitar exatamente o nome de um único contato, ele é ligado sozinho e os dados que faltavam são completados.

### Cota de WhatsApp e SMS
Quando alguém recebe o convite ou o token por esses canais, a tela mostra o uso do mês:
- **WhatsApp**: "WhatsApp do seu plano: X de Y mensagens usadas neste mês". Quando esgota, os avisos seguem só por e-mail.
- **SMS**: "SMS do seu plano: X de Y usados neste mês". Quando esgota, novos envios por SMS ficam indisponíveis até o próximo mês.

## Adicionar mensagem
- **Assunto**: obrigatório no envelope, até 100 caracteres.
- **Mensagem**: até 10.000 caracteres.
- **Categoria**: escolha na lista.
- **Lembretes e expiração**: mostra um resumo, como "Lembretes a cada 2 dias · expira em 120 dias". Clique em **Alterar** para abrir a janela:
  - **Lembretes automáticos**: dependem do plano. Quem ainda não assinou recebe um lembrete pela forma de envio, até assinar ou recusar.
    - **Primeiro após (dias)**: de 1 a 60.
    - **Repetir a cada (dias)**: de 1 a 60.
  - **Prazo de validade**: depois do prazo, os destinatários não conseguem ver nem assinar.
    - **Expira após (dias)**: de 1 a 365, contados a partir do envio.
    - **Avisar antes (dias)**: de 0 a 60. O valor 0 desliga o aviso.
  - Clique em **Concluir** para fechar.
  - Os valores iniciais vêm dos padrões da conta em **Configurações › Conta**.

## O que acontece ao enviar
- O envelope é enviado e o prazo de validade começa a contar.
- Recebem o convite as pessoas da primeira ordem, ou todas, se não houver ordem definida.
- As próximas pessoas recebem o convite na vez delas.
- O envio conta no limite de envelopes do mês. A correção não conta de novo.

## Correção de um envelope enviado
- Quem já assinou, concluiu ou recusou aparece resumido, sem campos, com o selo **Já assinou**, **Já concluiu** ou **Recusou**. Essas pessoas não mudam.
- Ninguém pendente pode ficar antes, na ordem, de quem já assinou.
- Ao clicar em **Enviar correções**, abre a janela **Enviar as correções?**:
  - Ela lista quem recebe um novo convite agora. O link anterior deixa de valer.
  - Quem vem depois na ordem recebe o convite na sua vez.
  - Se todos os que ficaram já assinaram, o envelope é concluído com essas assinaturas.
  - Clique em **Enviar correções** para confirmar ou em **Voltar** para continuar editando.
- Trocar o e-mail, o celular, a forma de envio, o papel de participação ou a ordem de alguém já convidado gera um novo convite para essa pessoa.
- Cada mudança fica registrada no histórico do envelope.

## Erros e como resolver
Se houver campos com problema, aparece **Revise os campos destacados.** A tela abre a seção e leva você ao primeiro campo com erro.

**Documentos e campos gerais**

| Mensagem | Como resolver |
|---|---|
| "Adicione pelo menos um documento." | Carregue um arquivo. |
| "Informe o assunto." | Preencha o **Assunto**. |
| "Dê um nome ao modelo." | Preencha o **Nome do modelo**. |

**Destinatários**

| Mensagem | Como resolver |
|---|---|
| "Adicione pelo menos um destinatário." | Inclua uma pessoa. |
| "Informe a função (ex.: Cliente)." | Preencha a **Função** (só no modelo). |
| "Informe o nome." | Preencha o **Nome**. |
| "Informe um e-mail válido." | Corrija o e-mail. |
| "Informe o celular com DDD." | Corrija o celular. |
| "Informe o celular que recebe o token." | Preencha o celular ao lado da forma de autenticação. |
| "Informe o celular de … para o token de assinatura." | Preencha o celular ao lado da forma de autenticação. |
| "Escreva o papel desta pessoa." | Preencha "Qual papel?". |
| "Preencha nome e e-mail (ou celular) válidos de todos os destinatários." | Confira os dados de cada pessoa. |
| "Escolha a forma de autenticação de …." | Selecione uma forma de autenticação para a pessoa. |

**Formas de autenticação**

| Mensagem | Como resolver |
|---|---|
| "… está indisponível: …" | Escolha outra **Forma de autenticação**. |
| "O token por e-mail exige o e-mail como forma de envio." | Use o e-mail como forma de envio ou outra autenticação. |

**WhatsApp e SMS**

| Mensagem | Como resolver |
|---|---|
| "O envio pelo WhatsApp não está disponível. Use o e-mail como forma de envio." | Troque a **Forma de envio** para **E-mail**. |
| "O envio por SMS não está disponível. Use o e-mail como forma de envio." | Troque a **Forma de envio** para **E-mail**. |
| "O limite mensal de SMS do seu plano não comporta os convites deste envelope. …" | Use o e-mail ou fale com o administrador. |

**Plano e situação do envelope**

| Mensagem | Como resolver |
|---|---|
| "Limite de N envelopes por mês do seu plano atingido." | Aguarde o próximo mês ou o administrador revê o plano em **Configurações › Plano e cobrança**. |
| "Seu teste grátis terminou." ou "Os dias grátis da conta terminaram." | Um administrador precisa contratar um plano em **Configurações › Plano e cobrança**. |
| "Este envelope já foi enviado." | O envelope já saiu e não precisa ser enviado de novo. |
| "Envelope enviado não pode ser alterado. Use "Corrigir"." | Abra a correção pelo envelope. |

## Dúvidas comuns
- **Preciso posicionar campos de assinatura?** Não. A assinatura vai para a trilha de assinaturas anexada ao fim do documento.
- **Por que não aparece WhatsApp ou SMS na forma de envio?** O canal não está disponível ou não está incluído no plano.
- **Posso trocar um documento depois que alguém assinou?** Não. Anule o envelope e envie uma cópia corrigida.
- **Fechei a tela sem enviar. Perdi tudo?** Não. O rascunho fica guardado.
