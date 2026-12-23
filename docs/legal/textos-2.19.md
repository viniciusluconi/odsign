# Textos legais 2.19: proposta de Termos de uso, Política de privacidade e Acordo de tratamento de dados

**Situação:** proposta de 22/12/2026, **aprovada pelo dono em 23/12/2026 e não publicada**. Falta a leitura do advogado nos pontos marcados
e o nome do encarregado de dados. Sai da
2.18 (`textos-2.18.md`). Nada muda no site nem no app até a publicação.

**Arquivos no site** (fora deste repositório): `resources/views/site/legal/terms.blade.php`, `privacy.blade.php` e
`dpa.blade.php`, e `app/Support/LegalInfo.php` (`VERSION` 2.19 e `EFFECTIVE`). Antes de trocar, cópias da 2.18 com o sufixo
`.bak-<data>`.

**Arquivos no app**, no mesmo dia: `app/Support/LegalInfo.php` (`VERSION` e `EFFECTIVE`) e `app/Console/Commands/LegalNotify.php`
(o aviso aos administradores, parte D).

**Como ler:** cada item traz a seção, o texto atual do site, o texto novo e o motivo. "Depende de decisão" quer dizer que há mais de
um texto possível, e só um deles entra. Os links dentro dos trechos ficam como estão.

**Por que muda:** os nomes e os recursos mudaram desde a última versão (Preencher com IA, Assinatura na tela, documento pessoal pelo
WhatsApp, cancelamento pelo próprio cliente, app do Android), a central de ajuda deixa de ter endereço próprio, e os três textos
passam a descrever melhor os dados tratados e os prazos.

**Ordem para publicar:** o advogado revisa; o nome do encarregado entra; o aviso sai 30 dias antes de a versão
valer; os dois `LegalInfo` mudam no mesmo dia.

### Decisões de 23/12/2026: a redação que vale

Onde o item traz mais de um texto, entra o desta tabela.

| Item | O que vale |
|---|---|
| A1, A13, B2 | O texto novo. A ajuda passa a ser páginas do site |
| A4 | A redação com o "uso justo". O Plano gratuito segue sem limite mensal de WhatsApp e SMS (última decisão de 23/12/2026) |
| A7, A9 | O texto novo |
| A8 | O texto atual não muda. O aplicativo passa a seguir a mesma regra: 15 dias, aviso por e-mail antes, só o envio para |
| A15, A18, C8 | A redação "se o hash ficar guardado": do documento excluído ficam o SHA-256 e a data da conclusão, por 10 anos |
| B17 | A redação com o prazo de 30 dias. As fotos de quem não assinou são apagadas sozinhas |
| B22, hash | Não muda: até 10 anos após a conclusão |
| B22, cobrança | Não muda: 5 anos. Da conta excluída ficam só o valor, a data e o CPF ou CNPJ de quem pagou |
| B26 | O texto novo. **Falta o nome e o e-mail do encarregado** |

**Para o advogado olhar também:** a frase do arrependimento (A10), que agora aparece na janela Cancelar plano, com a data e o caminho; e o
rascunho de Preparar, em que o que faltou salvar fica na própria aba do navegador de quem envia até o servidor confirmar (B21).

---

## A. Termos de uso

### A1. Seção 1.1: endereços do serviço (depende de decisão)

**Atual:**

> 1.1. Estes Termos de uso (os "Termos") regulam a contratação e o uso da plataforma ODSign (o "Serviço"), disponível em odsign.com.br, app.odsign.com.br, verificar.odsign.com.br (verificação de documentos), odsign.com.br/ajuda e nos apps para iPhone e Android, e oferecida por ORVYA DIGITAL LTDA, inscrita no CNPJ sob o nº 69.553.603/0001-17, com sede em Rua Cuiabá, 4624, Centro, Cascavel/PR, CEP 85805-025 ("ORVYA DIGITAL LTDA", "nós").

**Novo:**

> 1.1. Estes Termos de uso (os "Termos") regulam a contratação e o uso da plataforma ODSign (o "Serviço"), disponível em odsign.com.br, app.odsign.com.br, verificar.odsign.com.br (verificação de documentos) e nos apps para iPhone e Android, e oferecida por ORVYA DIGITAL LTDA, inscrita no CNPJ sob o nº 69.553.603/0001-17, com sede em Rua Cuiabá, 4624, Centro, Cascavel/PR, CEP 85805-025 ("ORVYA DIGITAL LTDA", "nós").

**Motivo:** a ajuda, quando voltar, fica dentro de `odsign.com.br`, que o texto já cita.

### A2. Seção 1.2: versão aceita (rever com o advogado)

**Atual:**

> 1.2. Ao criar uma conta, contratar um plano, usar a API ou continuar usando o Serviço depois de uma atualização destes Termos, o Cliente concorda com estes Termos, com a Política de privacidade e com o Acordo de tratamento de dados, que fazem parte deles. Quem aceita em nome de uma empresa declara ter poderes para vinculá-la.

**Novo:**

> 1.2. Ao criar uma conta, contratar um plano, usar a API ou continuar usando o Serviço depois de uma atualização destes Termos, o Cliente concorda com estes Termos, com a Política de privacidade e com o Acordo de tratamento de dados, que fazem parte deles. No cadastro, guardamos a versão aceita, com a data e a hora. Quando a Conta é criada por outro sistema conectado ao ODSign, o aceite é pedido no cadastro desse sistema. Quem aceita em nome de uma empresa declara ter poderes para vinculá-la.

**Motivo:** o cadastro passa a guardar também a versão aceita (PR de privacidade desta revisão).

### A3. Seção 2, Forma de autenticação

**Atual:**

> Forma de autenticação: o meio escolhido pelo Cliente para o Signatário confirmar a assinatura (link pessoal, assinatura manuscrita desenhada, token de 6 dígitos por e-mail, SMS ou WhatsApp, fotos do documento pessoal, selfie com documento ou assinatura pelo WhatsApp).

**Novo:**

> Forma de autenticação: o meio escolhido pelo Cliente para o Signatário confirmar a assinatura (link pessoal, assinatura na tela, código de 6 dígitos por e-mail, SMS ou WhatsApp, fotos do documento pessoal, selfie com documento ou assinatura pelo WhatsApp). O Cliente também pode exigir um código de acesso, combinado com o Signatário, para abrir o documento.

**Motivo:** os nomes são os da tela desde 08/12/2026, e o código de acesso não era citado.

### A4. Seção 3.2: uso justo (depende de decisão)

**Atual:**

> 3.2. As funcionalidades e os limites de cada Plano (por exemplo, envelopes por mês, usuários e mensagens de WhatsApp e SMS) são os publicados na página de planos no momento da contratação ou da renovação. O armazenamento dos documentos não tem limite de espaço.

**Novo, se o dono mantiver o "uso justo":**

> 3.2. As funcionalidades e os limites de cada Plano (por exemplo, envelopes por mês, usuários e mensagens de WhatsApp e SMS) são os publicados na página de planos no momento da contratação ou da renovação. O armazenamento dos documentos não tem limite de espaço. Quando o Plano traz WhatsApp ou SMS ilimitado, os convites, códigos, lembretes e avisos dos envelopes da Conta não têm cota mensal. Isso vale para o uso normal de quem envia documentos para assinar (uso justo): não vale para reenvios repetidos à mesma pessoa sem necessidade nem para usar o ODSign como canal de mensagens. Se isso acontecer, falamos com o Administrador antes de limitar os envios.

**Novo, se o dono desistir do "uso justo":** o texto atual não muda, e a frase `"Ilimitado" está sujeito a uso justo.` sai da página de planos e dos 7 artigos da central que a repetem.

**Motivo:** a página de planos fala em uso justo, e o texto passa a explicar o que é.

### A5. Seção 3.4: só o Preencher com IA

**Atual:**

> 3.4. Envio com IA. Quando um Usuário escolhe Enviar com IA ou Preencher com IA, o documento é lido por inteligência artificial fornecida pela Anthropic, só para sugerir quem assina, com os dados que o documento traz. As sugestões podem conter erros: o Usuário confere e corrige os Destinatários, os contatos e os papéis antes de enviar, e o envio continua sendo uma escolha dele, nos termos da seção 8. O uso é limitado, a cada mês, a uma vez e meia o limite de envelopes do Plano, e o Administrador pode desligar as opções com IA para toda a Conta em Configurações. O envio sem IA continua disponível, e o documento não é usado para treinar modelos de inteligência artificial.

**Novo:**

> 3.4. Preencher com IA. Quando um Usuário escolhe Preencher com IA, o documento é lido por inteligência artificial fornecida pela Anthropic, só para sugerir quem assina, com os dados que o documento traz. As sugestões podem conter erros: o Usuário confere e corrige os Destinatários, os contatos e os papéis antes de enviar, e o envio continua sendo uma escolha dele, nos termos da seção 8. O uso é limitado, a cada mês, a uma vez e meia o limite de envelopes do Plano, e o Administrador pode desligar essa opção para toda a Conta em Configurações › Dados da empresa. O Usuário sempre pode preencher os Destinatários à mão, e o documento não é usado para treinar modelos de inteligência artificial.

**Motivo:** o botão Enviar com IA saiu em 12/12/2026. O limite e a opção de desligar não mudam.

### A6. Seção 4.2: conta Apple

**Atual:**

> 4.2. O Cliente é responsável pela guarda das senhas, dos códigos e dos tokens da API, pelo acesso às contas Google e aos celulares que os seus Usuários usam para entrar, e por todas as ações realizadas com o acesso dos seus Usuários. O Administrador da Conta define quem tem acesso e com qual perfil, e deve retirar o acesso de quem deixar de precisar dele.

**Novo:** só a troca de `às contas Google e aos celulares` por `às contas Google e Apple e aos celulares`.

**Motivo:** o app para iPhone aceita Iniciar sessão com a Apple, como a Política já conta (3.1).

### A7. Seção 5.1: o plano gratuito tem prazo (depende de decisão)

**Atual:**

> 5.1. O Plano gratuito pode ser usado sem custo, dentro dos seus limites, e pode ter as funcionalidades e os limites alterados mediante aviso com antecedência mínima de 30 dias.

**Novo:**

> 5.1. O Plano gratuito vale no cadastro, uma vez por Conta, pelo prazo publicado na página de planos (hoje, 365 dias), e não é renovado. Nesse prazo, ele pode ser usado sem custo, dentro dos seus limites. Os Administradores recebem um aviso 3 dias antes do fim. Depois do último dia, sem um Plano pago, a Conta para de enviar até contratar um, e os documentos continuam disponíveis para consultar e baixar. As funcionalidades e os limites do Plano gratuito podem mudar, com aviso de pelo menos 30 dias.

**Motivo:** o texto passa a dizer que o Plano gratuito tem prazo e o que acontece no fim.

### A8. Seção 5.5: atraso (depende de decisão) (rever com o advogado)

**Atual:**

> 5.5. Em caso de atraso, o valor devido pode ser acrescido de multa de 2%, juros de mora de 1% ao mês, calculados por dia, e atualização pelo IPCA. Cobranças vencidas há mais de 15 dias podem levar à suspensão do envio de novos envelopes, precedida de aviso por e-mail. O acesso para consultar e baixar os documentos é mantido durante a suspensão, e tudo volta ao normal após a quitação.

**Novo:** o texto atual não muda.

**Motivo:** depois da decisão do dono, o aplicativo e o texto seguem a mesma regra.

### A9. Seção 6.1: o cliente cancela sozinho (depende de decisão)

**Atual:**

> 6.1. O Cliente pode cancelar o Plano pago ou voltar ao Plano gratuito a qualquer momento, pelo suporte (Fale conosco). O cancelamento interrompe as próximas renovações e produz efeito no fim do ciclo já pago, até quando as funcionalidades do Plano continuam disponíveis. Não há multa por cancelamento.

**Novo:**

> 6.1. O Administrador pode cancelar o Plano pago a qualquer momento, em Configurações › Plano e cobrança, ou pelo Fale conosco. A cobrança recorrente para na hora, e o Plano continua, com todas as funcionalidades, até o fim do ciclo já pago. Até esse dia, o cancelamento pode ser desfeito no mesmo lugar. Depois dele, a Conta volta ao Plano gratuito, se os dias grátis dela ainda estiverem valendo; se não, para de enviar até contratar um Plano, e os documentos continuam disponíveis para consultar e baixar. Não há multa por cancelamento.

**Motivo:** o próprio administrador cancela e desfaz o cancelamento desde 13/11/2026.

### A10. Seção 6.3: arrependimento de 7 dias (rever com o advogado)

**Atual:**

> 6.3. Direito de arrependimento. Quem contrata como consumidor, nos termos do Código de Defesa do Consumidor, pode desistir da contratação em até 7 dias contados da contratação, pelo Fale conosco, com a devolução imediata e integral do valor pago, atualizado, pelo mesmo meio de pagamento (art. 49 do CDC). No cartão de crédito, pedimos o estorno ao processador de pagamentos no mesmo dia (Decreto 7.962/2013, art. 5º).

**Novo:** só a troca de `pelo Fale conosco` por `pelo Fale conosco ou em Configurações › Plano e cobrança`, **depois** que o app oferecer isso.

**Motivo:** desistir pelo mesmo lugar em que se contrata.

### A11. Seção 9.2: duas autoridades de carimbo do tempo

**Atual (última frase):**

> O carimbo do tempo é emitido por autoridade de carimbo do tempo independente (FreeTSA), a partir apenas do hash do documento.

**Novo:**

> O carimbo do tempo é emitido por autoridade de carimbo do tempo independente (a FreeTSA ou, quando ela não responde, a DigiCert), a partir apenas do hash do documento.

**Motivo:** a DigiCert é a reserva desde 07/12/2026, como a Política e o Acordo já dizem.

### A12. Seção 9.3: o que a foto prova

**Atual:**

> 9.3. A forma de autenticação por documento pessoal confere se as imagens enviadas são de um documento de identificação; ela não confirma, por consulta a bases oficiais ou por biometria, que a pessoa que assina é a titular do documento.

**Novo:**

> 9.3. Na autenticação por documento pessoal, o Serviço confere só a foto: se há luz, se está nítida e se tem a forma de um documento. Na selfie com documento, confere também se há um rosto e um documento na imagem. O Serviço não diz se o documento é verdadeiro e não confirma, por consulta a bases oficiais ou por biometria, que a pessoa que assina é a titular dele. Quem enviou pode ver as fotos e conferir a identidade.

**Motivo:** desde 02/12/2026 a conferência é só de luz, forma e nitidez, como a Política (5.2) já descreve.

### A13. Seção 15.3: suporte (depende de decisão)

**Atual:**

> 15.3. O suporte é prestado pelos canais indicados no app e no site, conforme o Plano. A central de ajuda traz o passo a passo de cada funcionalidade.

**Novo:**

> 15.3. O suporte é prestado pelo Fale conosco e pelo e-mail contato@odsign.com.br, em todos os Planos. A ajuda, em odsign.com.br/ajuda, traz o passo a passo de cada funcionalidade.

**Motivo:** o suporte é o mesmo em todos os planos.

### A14. Seção 18.1: encerrar pelo app

**Atual:**

> 18.1. O contrato vale por prazo indeterminado, enquanto houver uma Conta ativa. O Cliente pode encerrá-lo a qualquer momento, cancelando o Plano e pedindo o encerramento da Conta pelo suporte.

**Novo:**

> 18.1. O contrato vale por prazo indeterminado, enquanto houver uma Conta ativa. O Cliente pode encerrá-lo a qualquer momento, cancelando o Plano e pedindo o encerramento da Conta pelo Fale conosco ou, nos apps para iPhone e Android, em Excluir minha conta.

**Motivo:** o pedido pelos apps existe, e a Política já fala dele (11.2).

### A15. Seção 18.3: o que sobra depois de encerrar (depende de decisão) (rever com o advogado)

**Atual:**

> 18.3. Encerrada a Conta, o Cliente terá 30 dias para baixar os documentos e as evidências, mediante pedido ao suporte. Depois disso, os dados serão eliminados nos prazos da Política de privacidade e do Acordo de tratamento de dados, ressalvados os registros que precisamos manter por obrigação legal ou para o exercício regular de direitos, como o hash e as evidências mínimas que permitem a verificação pública dos documentos concluídos.

**Novo, se o hash ficar guardado depois da exclusão:**

> 18.3. Pedido o encerramento, o Cliente tem 30 dias para baixar os documentos e as evidências. Depois disso, a exclusão é definitiva: os dados são eliminados nos prazos da Política de privacidade e do Acordo de tratamento de dados, ressalvados os registros que precisamos manter por obrigação legal ou para o exercício regular de direitos, como o hash dos documentos concluídos, que permite a verificação pública.

**Novo, se nada ficar guardado:**

> 18.3. Pedido o encerramento, o Cliente tem 30 dias para baixar os documentos e as evidências. Depois disso, a exclusão é definitiva: os dados são eliminados nos prazos da Política de privacidade e do Acordo de tratamento de dados, ressalvados os registros que precisamos manter por obrigação legal. Os documentos excluídos deixam de aparecer na verificação pública.

**Motivo:** o texto fica igual ao que acontece com os dados depois do encerramento.

### A16. Seção 19.1: quando o termo é aceito

**Atual:**

> 19.1. Quem recebe um documento pelo ODSign não precisa criar conta nem contratar nada. Para assinar, é preciso aceitar o termo de uso de assinatura eletrônica exibido na abertura do documento, que integra estes Termos no que se refere ao Signatário, ou, na assinatura pelo WhatsApp, confirmar no formulário do WhatsApp que leu o documento e concorda em assiná-lo.

**Novo:**

> 19.1. Quem recebe um documento pelo ODSign não precisa criar conta nem contratar nada. Para assinar, é preciso aceitar o termo de uso de assinatura eletrônica, que fica num link junto ao botão de assinar e integra estes Termos no que se refere ao Signatário. O aceite acontece ao selecionar esse botão ou ao enviar os documentos pedidos pelo remetente. Na assinatura pelo WhatsApp, o aceite é a confirmação, no formulário do WhatsApp, de que a pessoa leu o documento e concorda em assiná-lo.

**Motivo:** o termo fica no link ao lado do botão de assinar, como a Política (12.2) já diz.

### A17. Seção 19.6: foto do documento pelo WhatsApp

**Atual:**

> 19.6. Assinatura pelo WhatsApp. Quando o remetente escolhe essa forma, o Signatário recebe o documento numa conversa com o número oficial do ODSign no WhatsApp e pode assiná-lo pelo botão Assinar, informando o CPF e confirmando que leu o documento e concorda em assiná-lo, ou recusá-lo pelo botão Recusar. O toque, a confirmação, o CPF, o número do WhatsApp, o nome do perfil, a data e a hora entram na trilha de assinaturas, e o documento assinado volta na conversa. Ao assinar assim, o Signatário admite o WhatsApp como meio de manifestação da sua vontade, com os efeitos do item 19.3. O acesso ao WhatsApp do número indicado funciona como a credencial do Signatário: não permita que outra pessoa use a conversa.

**Novo:** depois de `ou recusá-lo pelo botão Recusar.`, entra:

> Se o remetente também pedir o documento pessoal, o Signatário escolhe o tipo do documento e tira a foto dele pela câmera do próprio WhatsApp, e a foto vai para os anexos da trilha.

**Motivo:** desde 12/12/2026 o documento pessoal também pode ser pedido na assinatura pelo WhatsApp.

### A18. Seção 19.7: guardar a cópia (depende de decisão)

**Atual:**

> 19.7. Depois da conclusão, o Signatário recebe o link para baixar o documento assinado (ou, na assinatura pelo WhatsApp, o próprio documento na conversa), e qualquer pessoa pode verificar a sua autenticidade na página de verificação pública.

**Novo, se o hash ficar guardado depois da exclusão:** no fim, entra `Baixe e guarde a sua cópia: o link deixa de funcionar se o remetente excluir o envelope.`

**Novo, se nada ficar guardado:** no fim, entra `Baixe e guarde a sua cópia: o link e a verificação deixam de funcionar se o remetente excluir o envelope.`

**Motivo:** quem assinou fica sabendo que é bom guardar a própria cópia.

---

## B. Política de privacidade

### B1. Resumo: WhatsApp, IA e quem recebe dados

**Atual:**

> Não lemos nem guardamos o que você escreve ao nosso número do WhatsApp. A única exceção é a assinatura pelo WhatsApp: só os botões Assinar e Recusar e a confirmação com o CPF.

**Novo:**

> Não lemos nem guardamos o que você escreve ao nosso número do WhatsApp. Na assinatura pelo WhatsApp, recebemos só os botões Assinar e Recusar, a confirmação com o CPF e, se o remetente pedir, a foto do documento. Fora dela, guardamos por 24 horas só o registro de que o seu número escreveu, em código e sem a mensagem.

**Atual:**

> Se você escolher enviar com IA, o documento que você anexou é lido por uma inteligência artificial da Anthropic, dos Estados Unidos, para sugerir quem assina. O envio sem IA continua disponível, e nenhum documento vai para a IA sem a sua escolha.

**Novo:**

> Se você escolher Preencher com IA, o documento que você anexou é lido por uma inteligência artificial da Anthropic, dos Estados Unidos, para sugerir quem assina. Você sempre pode preencher à mão, e nenhum documento vai para a IA sem a sua escolha.

**Atual:**

> Os documentos ficam no Brasil. O WhatsApp, quando usado, envolve a Meta (na assinatura pelo WhatsApp, ela também recebe o documento e o CPF digitado), o envio com IA envolve a Anthropic, e o Google confere a entrada na sua conta (Firebase Authentication) e envia alguns códigos por SMS pedidos no site: essas empresas podem tratar dados no exterior.

**Novo:**

> Os documentos ficam no Brasil. O WhatsApp, quando usado, envolve a Meta (na assinatura pelo WhatsApp, ela também recebe o documento, o CPF digitado e, se o remetente pedir, a foto do documento pessoal), o Preencher com IA envolve a Anthropic, e o Google confere a entrada na sua conta (Firebase Authentication) e envia alguns códigos por SMS pedidos no site: essas empresas podem tratar dados no exterior.

**Motivo:** os mesmos de B10, B11 e B13, abaixo.

### B2. Seções 1.1, 1.2, 2, 3.3 e 8: a central de ajuda (depende de decisão)

A central sai do ar, e a ajuda, se voltar, fica dentro do site. Trocas pequenas, só nas palavras:

| Seção | Atual | Novo |
|---|---|---|
| 1.1 | `no site (odsign.com.br), na central de ajuda (ajuda.odsign.com.br), no aplicativo (app.odsign.com.br)` | `no site (odsign.com.br), no aplicativo (app.odsign.com.br)` |
| 1.2 | `os visitantes do site e da central de ajuda; e quem fala conosco pelos nossos canais.` | `os visitantes do site; e quem fala conosco pelos nossos canais.` |
| 2 | `Visitas ao site e à central de ajuda e mensagens do Fale conosco e do suporte` | `Visitas ao site e mensagens do Fale conosco e do suporte` |
| 8.1 | `Eles fazem o site e a central de ajuda funcionarem, não servem para publicidade` | `Eles fazem o site funcionar, não servem para publicidade` |
| 8.2 | `O site e a central de ajuda não usam cookies de medição de audiência.` | `O site não usa cookies de medição de audiência.` |

**Motivo:** a central deixa de ter endereço próprio.

### B3. Seção 3.1, Origem do cadastro

**Atual:**

> Origem do cadastro: no cadastro (Experimente grátis), a campanha do link que trouxe você (os parâmetros UTM, como o nome do anúncio) e o endereço da página de onde você chegou ao cadastro, só o domínio e o caminho, sem o restante do endereço. Quando o link vem de um anúncio do Google, guardamos também o código do clique que o Google coloca no endereço (gclid). Esses dados servem para sabermos quais anúncios e links trazem novos clientes. Só o código do clique vai ao Google, como explicado na seção 13.4; os demais dados da origem não são compartilhados com plataformas de anúncios.

**Novo:**

> Origem do cadastro: no cadastro (Experimente grátis), a campanha do link que trouxe você (os parâmetros UTM, como o nome do anúncio), a primeira página que você abriu, a data e a hora dessa visita, o site de onde você veio (só o domínio) e a página de onde você chegou ao cadastro, só o domínio e o caminho, sem o restante do endereço. Se o link tiver o código de um parceiro, de uma indicação ou de um cupom, guardamos esse código. Quando o link vem de um anúncio do Google, guardamos também o código do clique que o Google coloca no endereço (gclid). Nos links de outras plataformas, guardamos só o nome da plataforma. Se você responder a "Conte sobre você" no Início, guardamos o ramo da empresa e como você conheceu o ODSign. Esses dados servem para sabermos quais anúncios e links trazem novos clientes. Só o código do clique vai ao Google, como explicado na seção 13.4; os demais dados da origem não são compartilhados com plataformas de anúncios.

**Motivo:** o texto passa a citar tudo o que o cadastro guarda sobre a origem.

### B4. Seção 3.1, item novo: conta criada por outro sistema

**Novo, depois de Origem do cadastro:**

> Conta criada por outro sistema: alguns sistemas conectados ao ODSign criam a conta do ODSign junto com o cadastro deles (hoje, só o Orvya, que também é da ORVYA DIGITAL LTDA). Nesse caso, recebemos desse sistema o nome, o e-mail, o nome da empresa e o código da sua conta nele, e ele fica conectado à conta criada. O administrador pode desconectar esse sistema quando quiser, em Configurações › API e automações.

**Motivo:** explica as contas criadas junto com o cadastro de outro sistema, desde 09/12/2026.

### B5. Seção 3.1, Entrar na conta (Firebase Authentication)

**Atual:**

> Entrar na conta (Firebase Authentication): a entrada no site e nos apps é conferida pelo Firebase Authentication, do Google. Para isso, o Google guarda, de cada usuário do ODSign, um identificador interno da conta, o e-mail (e se ele foi confirmado), o nome, o hash da senha (nunca a senha em si) e, se você usa Continuar com o Google ou Iniciar sessão com a Apple, o identificador dessa conta. Quando você entra, o seu navegador ou o app fala diretamente com o Google, que recebe também o endereço IP, os dados do navegador ou do aparelho e a data e a hora, e devolve a confirmação de quem você é e a sessão. O celular do seu perfil, a empresa, o CPF ou CNPJ e os dados dos envelopes não vão ao Google por essa entrada. A conta continua sob o nosso controle: quando você troca o e-mail ou a senha, sai de todos os lugares ou a conta é excluída, atualizamos ou excluímos o cadastro no Google em seguida. O Google não usa esses dados para publicidade.

**Novo:**

> Entrar na conta (Firebase Authentication): a entrada no site e nos apps é conferida pelo Firebase Authentication, do Google. Para isso, o Google guarda, de cada usuário do ODSign, um identificador interno da conta, o e-mail (e se ele foi confirmado), o nome, o hash da senha e, se você usa Continuar com o Google ou Iniciar sessão com a Apple, o identificador dessa conta. Quando você entra com a senha, os nossos servidores enviam ao Google, por conexão criptografada, o e-mail e a senha digitada, só para a conferência: o que fica guardado é o hash, nunca a senha. O Google devolve a confirmação de quem você é e a sessão. Nessa conferência, quem fala com o Google são os nossos servidores: ele não recebe o seu endereço IP nem os dados do seu navegador ou aparelho. O celular do seu perfil, a empresa, o CPF ou CNPJ e os dados dos envelopes não vão ao Google por essa entrada. A conta continua sob o nosso controle: quando você troca o e-mail ou a senha, sai de todos os lugares ou a conta é excluída, atualizamos ou excluímos o cadastro no Google em seguida. O Google não usa esses dados para publicidade.

**Motivo:** na versão que foi ao ar, a conferência é feita pelos servidores do ODSign, e não pelo navegador.

### B6. Seção 3.1, Uso e segurança

**Atual:**

> Uso e segurança: registros de acesso (endereço IP e porta de origem, data e hora, e a forma de entrar: senha, Google, Apple ou código por SMS), ações realizadas na conta, códigos de acesso enviados por SMS (guardados só como hash), a chave da verificação em duas etapas (cifrada) e os códigos de recuperação dela (só como hash), quando você a ativa, tokens da API (guardados só como hash) e o histórico de entregas dos webhooks.

**Novo:** só a troca de `códigos de acesso enviados por SMS (guardados só como hash)` por `códigos enviados por e-mail, WhatsApp ou SMS (guardados só como hash)`.

**Motivo:** os códigos também vão por e-mail e pelo WhatsApp.

### B7. Seção 3.2, Evidências da assinatura

**Atual:**

> Evidências da assinatura: endereço IP, navegador e sistema, data e hora de cada etapa (envio, abertura, aceite do termo, códigos, assinatura, recusa e downloads), forma de envio e de autenticação, códigos de verificação (guardados sem o valor original), imagem da assinatura manuscrita, quando desenhada, e o hash SHA-256 dos documentos.

**Novo:**

> Evidências da assinatura: endereço IP, navegador e sistema, data e hora de cada etapa (envio, abertura, aceite do termo, códigos, assinatura, recusa e downloads), forma de envio e de autenticação, códigos de verificação e código de acesso (guardados sem o valor original), imagem da assinatura, quando desenhada na tela, e o hash SHA-256 dos documentos.

**Motivo:** o nome na tela é Assinatura na tela, e o código de acesso não era citado.

### B8. Seção 3.2, item novo: documentos pedidos a quem assina

**Novo, depois de Documento pessoal e selfie:**

> Documentos pedidos a quem assina: quando o remetente pede, quem assina envia outros arquivos antes de assinar, como RG, comprovante de residência ou certidão, em PDF, JPG ou PNG. Guardamos esses arquivos cifrados e retiramos das fotos os dados ocultos, como o local onde foram tiradas. Só o remetente e os administradores da conta dele podem abri-los, e cada abertura fica registrada na trilha. Os arquivos não vão para o documento assinado: a trilha mostra só o nome e o hash de cada um. Não conferimos o conteúdo deles.

**Motivo:** a Política passa a descrever os documentos pedidos a quem assina.

### B9. Seção 3.2, Documento pessoal e selfie

**Atual:**

> Documento pessoal e selfie: quando o remetente escolhe uma dessas formas de autenticação, as fotos da frente e do verso do documento de identificação ou a selfie com o documento ao lado do rosto, e o resultado da conferência das imagens (veja a seção 5).

**Novo:**

> Documento pessoal e selfie: quando o remetente escolhe uma dessas formas de autenticação, as fotos da frente e do verso do documento de identificação (na assinatura pelo WhatsApp, só do lado com a foto) ou a selfie com o documento ao lado do rosto, e o resultado da conferência das imagens (veja a seção 5).

**Motivo:** pelo WhatsApp é uma foto só, desde 12/12/2026.

### B10. Seção 3.2, Preencher com IA

**Atual:**

> Envio com IA: só quando quem envia escolhe Enviar com IA ou Preencher com IA, enviamos à Anthropic o arquivo do documento do envelope (nos documentos longos, só as primeiras e as últimas páginas). A IA devolve sugestões de quem assina: nome, CPF ou CNPJ, celular, e-mail, papel e o trecho do documento de onde saiu cada um. Guardamos só essas sugestões, até serem aplicadas na tela ou até o envelope ser enviado ou excluído, e nunca guardamos o texto lido. A Anthropic não usa esses documentos para treinar os modelos dela. A IA pode errar, e quem envia confere tudo antes de enviar. O administrador da conta pode desligar as opções com IA em Configurações.

**Novo:**

> Preencher com IA: só quando quem envia escolhe Preencher com IA, enviamos à Anthropic o arquivo do documento do envelope (nos documentos longos, só as primeiras e as últimas páginas). A IA devolve sugestões de quem assina: nome, CPF ou CNPJ, celular, e-mail, papel e o trecho do documento de onde saiu cada um. Guardamos só essas sugestões, até serem aplicadas na tela ou até o envelope ser enviado ou excluído, e nunca guardamos o texto lido. A Anthropic não usa esses documentos para treinar os modelos dela. A IA pode errar, e quem envia confere tudo antes de enviar. O administrador da conta pode desligar essa opção em Configurações › Dados da empresa.

A âncora `#envio-com-ia` continua a mesma, para os links não quebrarem.

**Motivo:** o Enviar com IA saiu em 12/12/2026.

### B11. Seção 3.2, Assinatura pelo WhatsApp

**Atual:**

> Assinatura pelo WhatsApp: quando o remetente escolhe essa forma, o documento é enviado a quem assina numa mensagem do nosso número oficial do WhatsApp, com os botões Assinar e Recusar. Ao tocar em Assinar, a pessoa informa o CPF e confirma que leu o documento e concorda em assiná-lo, num formulário do próprio WhatsApp; o documento assinado volta na conversa. Dessa conversa, guardamos só a identificação da mensagem, a data e a hora do toque e da confirmação, o número do WhatsApp (ou o identificador fornecido pela Meta), o nome do perfil, o botão escolhido, o CPF e o aceite, que vão para a trilha de assinaturas. Textos livres, fotos, áudios e outros arquivos enviados ao número são descartados sem leitura.

**Novo:**

> Assinatura pelo WhatsApp: quando o remetente escolhe essa forma, o documento é enviado a quem assina numa mensagem do nosso número oficial do WhatsApp, com os botões Assinar e Recusar. Ao tocar em Assinar, a pessoa informa o CPF e confirma que leu o documento e concorda em assiná-lo, num formulário do próprio WhatsApp; o documento assinado volta na conversa. Se o remetente também pedir o documento pessoal, a pessoa escolhe o tipo do documento e tira a foto dele pela câmera do WhatsApp, nesse mesmo formulário. A foto passa pela Meta até chegar aos nossos servidores e segue as regras da seção 5. Dessa conversa, guardamos só a identificação da mensagem, a data e a hora do toque e da confirmação, o número do WhatsApp (ou o identificador fornecido pela Meta), o nome do perfil, o botão escolhido, o CPF, o aceite e, quando pedida, a foto do documento, que vão para a trilha de assinaturas. Todo o resto que for enviado ao número, como textos, outras fotos e áudios, é descartado sem leitura.

**Motivo:** a foto do documento também pode ser tirada no formulário do WhatsApp.

### B12. Seção 3.3: as somas de visitas do site

**Atual:**

> Site e central de ajuda: dados técnicos da conexão (endereço IP, navegador, página acessada, data e hora), usados para entregar as páginas e proteger o serviço. Não usamos cookies nem ferramentas de rastreamento de publicidade ou de medição de audiência.

**Novo:**

> Site: dados técnicos da conexão (endereço IP, navegador, página acessada, data e hora), usados para entregar as páginas e proteger o serviço. Contamos as visitas e os cliques nos botões só em somas por dia (página, campanha e site de origem), sem cookie, sem guardar o endereço IP nem o navegador e sem identificar ninguém. Não usamos cookies nem ferramentas de terceiros para publicidade ou medição de audiência.

**Motivo:** o texto passa a contar as somas de visitas do próprio ODSign, que não identificam ninguém.

### B13. Seção 3.4: o que fica de quem escreve ao WhatsApp

**Atual:**

> WhatsApp: o nosso número do WhatsApp serve só para enviar convites, códigos, lembretes e avisos, e não tem atendimento. Não lemos nem guardamos o que você escrever a ele: textos, fotos, áudios e documentos são descartados ao chegar. A única exceção são os botões e a confirmação da assinatura pelo WhatsApp (seção 3.2). Para falar conosco, use o Fale conosco.

**Novo:**

> WhatsApp: o nosso número do WhatsApp serve só para enviar convites, códigos, lembretes e avisos, e não tem atendimento. Não lemos nem guardamos o que você escrever a ele: textos, fotos, áudios e documentos são descartados ao chegar. A exceção é o que você envia na assinatura pelo WhatsApp (seção 3.2). Quando alguém escreve ao número, guardamos por 24 horas só o número, transformado em código (hash), e a hora, para saber que a conversa está aberta e poder mandar o próximo aviso como mensagem comum. Para falar conosco, use o Fale conosco.

**Motivo:** explica o registro de 24 horas usado para saber que a conversa está aberta.

### B14. Seção 4: finalidades

Três trocas na tabela, só nas palavras:

| Atual | Novo |
|---|---|
| `Sugerir os destinatários de um envelope a partir do documento, quando quem envia escolhe Enviar com IA ou Preencher com IA` | `Sugerir os destinatários de um envelope a partir do documento, quando quem envia escolhe Preencher com IA` |
| `Medir quais anúncios e links trazem novos clientes, pela origem do cadastro` | `Medir quais anúncios e links trazem novos clientes, pela origem do cadastro e pelas somas de visitas do site` |
| `Tratar os dados dos envelopes e da agenda de contatos em nome do cliente` | `Tratar os dados dos envelopes, dos documentos pedidos a quem assina e da agenda de contatos em nome do cliente` |

E uma linha nova: `Saber se a conversa pelo WhatsApp está aberta, pelo número (em código) de quem escreveu nas últimas 24 horas | Legítimo interesse (art. 7º, IX)`. Rever com o advogado.

### B15. Seção 5.1: a câmera do WhatsApp

**Atual (primeira frase):**

> 5.1. Quando o remetente escolhe a autenticação por documento pessoal, o signatário fotografa a frente e o verso de um documento oficial com foto pela câmera do navegador.

**Novo:**

> 5.1. Quando o remetente escolhe a autenticação por documento pessoal, o signatário fotografa a frente e o verso de um documento oficial com foto pela câmera do navegador ou, na assinatura pelo WhatsApp, só o lado com a foto, pela câmera do WhatsApp.

**Motivo:** o mesmo de B11.

### B16. Seção 5.2: como a selfie é conferida hoje

**Atual (trecho):**

> Na selfie, um detector de rosto confere se há um rosto de frente e um documento ao lado: no navegador, para orientar o enquadramento, e nos nossos servidores, na foto tirada. Só na selfie, uma leitura automática do texto da imagem (OCR) também confere se o que aparece é um documento de identificação. O texto lido não é guardado: ficam só o resultado da conferência, o tipo de documento reconhecido e quais termos oficiais impressos nesse tipo de documento foram encontrados.

**Novo:**

> Na selfie, um detector confere se há um rosto e um documento na foto: no navegador, para orientar o enquadramento, e nos nossos servidores, na foto tirada. Só na selfie, uma leitura automática do texto da imagem (OCR) ajuda a reconhecer o documento, e a foto não é recusada por falta dela. O texto lido não é guardado: ficam só o resultado da conferência e, quando reconhecidos, o tipo de documento e quais termos oficiais impressos nele foram encontrados.

**Motivo:** desde 22/12/2026, o que decide é o rosto e o documento na foto; a leitura do texto só ajuda.

### B17. Seção 5.4: por quanto tempo as fotos ficam (depende de decisão)

**Atual:**

> 5.4. As fotos, inclusive a selfie, ficam guardadas cifradas, só o remetente e os administradores da conta dele podem vê-las (e cada visualização fica registrada na trilha) e são incluídas nos Anexos de autenticação da trilha de assinaturas do documento assinado, que os participantes do envelope recebem.

**Novo, se o dono definir o prazo de 30 dias:** no fim, entra `Elas ficam guardadas enquanto o envelope existir. Quando ele termina sem a assinatura (recusado, anulado ou vencido), são apagadas 30 dias depois, e a trilha continua dizendo que a conferência aconteceu.`

**Novo, se o prazo não mudar:** no fim, entra `Elas ficam guardadas enquanto o envelope existir.`

**Motivo:** o texto passa a dizer por quanto tempo as fotos ficam.

### B18. Seção 6.1: tabela de fornecedores

| Linha | Atual | Novo |
|---|---|---|
| Hostinger (depende de decisão) | `Hospedagem dos servidores do aplicativo, do banco de dados e da central de ajuda (Libredesk), operada por nós` | `Hospedagem do site e dos servidores do aplicativo e do banco de dados` |
| Meta (WhatsApp) (depende de decisão) | `Mensagens pelo WhatsApp, quando essa forma é usada: convites, códigos, lembretes e avisos dos envelopes e da conta e, na assinatura pelo WhatsApp, o documento, os botões e a confirmação com o CPF (seção 3.2)` | `Mensagens pelo WhatsApp, quando essa forma é usada: convites, códigos, lembretes e avisos dos envelopes e da conta e, na assinatura pelo WhatsApp, o documento, os botões, a confirmação com o CPF e, quando pedida, a foto do documento pessoal (seção 3.2). As mensagens saem do nosso número na plataforma comercial da Meta ou de um número comum do WhatsApp, também nosso; pelo número comum não há assinatura pelo WhatsApp` |
| Google (Firebase Authentication e reCAPTCHA) | `guarda o identificador interno da conta, o e-mail, o nome, o hash da senha e os vínculos com o Google e a Apple, e recebe, a cada entrada, o endereço IP e os dados do navegador ou do aparelho.` | `guarda o identificador interno da conta, o e-mail, o nome, o hash da senha e os vínculos com o Google e a Apple, e recebe, na entrada com a senha, o e-mail e a senha digitada, só para a conferência.` |
| Anthropic | `Ler o documento do envelope e sugerir quem assina, só quando quem envia escolhe Enviar com IA ou Preencher com IA (seção 3.2).` | `Ler o documento do envelope e sugerir quem assina, só quando quem envia escolhe Preencher com IA (seção 3.2).` |

**Motivo:** os mesmos de B5, B10 e B11.

### B19. Seção 6, item novo: sistemas conectados

**Novo, como item 6.3** (os atuais 6.3 e 6.4 passam a 6.4 e 6.5):

> 6.3. Sistemas conectados à conta. Quando um administrador conecta outro sistema ao ODSign (por um token da API, um webhook ou o botão Conectar), esse sistema passa a receber os dados dos envelopes que a permissão alcança e, se puder, a criar e enviar envelopes em nome de quem autorizou. A escolha é do cliente, e o uso dos dados nesse sistema segue a política dele. O administrador vê e desconecta os sistemas em Configurações › API e automações.

**Motivo:** explica o que um sistema conectado recebe e quem controla a conexão.

### B20. Seção 7.1: tabela da transferência internacional

| Linha | Atual | Novo |
|---|---|---|
| Meta (WhatsApp), dados | `na assinatura pelo WhatsApp, também o arquivo do documento, os toques nos botões e o CPF digitado na confirmação` | `na assinatura pelo WhatsApp, também o arquivo do documento, os toques nos botões, o CPF digitado na confirmação e, quando pedida, a foto do documento pessoal` |
| Meta (WhatsApp), duração | `O arquivo do documento enviado na assinatura pelo WhatsApp fica disponível na Meta por até 30 dias` | `O arquivo do documento enviado na assinatura pelo WhatsApp fica disponível na Meta por até 30 dias, e a foto do documento pessoal, por até 20 dias` |
| Apple (notificações) | `antes de 14/12/2026, só o tipo do aviso (como "Destinatário assinou"); a partir de 14/12/2026, também o assunto do envelope e o nome de quem agiu, dados em que atuamos` | `o tipo do aviso (como "Destinatário assinou"), o assunto do envelope e o nome de quem agiu, dados em que atuamos` |
| Google (Firebase), dados | `para conferir a entrada e manter a sessão; o número do celular, o endereço IP e os dados do navegador` | `para conferir a entrada e manter a sessão, além da senha digitada na entrada, só para a conferência; nos códigos por SMS, o número do celular, o endereço IP e os dados do navegador` |
| Anthropic, dados | `O arquivo do documento escolhido no envio com IA` | `O arquivo do documento escolhido no Preencher com IA` |
| Anthropic, duração | `O que os sistemas de segurança da Anthropic sinalizarem podem ficar guardadas por até 2 anos, e as classificações de segurança delas, por até 7 anos, ou pelo prazo que a lei exigir` | `O que os sistemas de segurança da Anthropic sinalizarem pode ficar guardado por até 2 anos, e as classificações de segurança, por até 7 anos, ou pelo prazo que a lei exigir` |

**Motivo:** a foto pelo WhatsApp, a data da Apple, que já passou, e um acerto de concordância. Os prazos da Anthropic e da Meta são conferidos na data da publicação.

### B21. Seção 8.4: o que fica no navegador

**Atual (trecho):**

> Quando você entra, o app guarda um cookie essencial com a sessão do Firebase Authentication, e o navegador guarda no armazenamento local a sessão do Google usada para renovar a entrada sem pedir a senha de novo; os dois são apagados quando você sai.

**Novo:**

> Quando você entra, o app guarda um cookie essencial com a sessão do Firebase Authentication, apagado quando você sai. O navegador guarda, só nele, o tema, o tamanho do texto, o menu recolhido e os últimos itens que você abriu pela busca. Enquanto você prepara um envelope, o que ainda não foi salvo fica só na aba aberta, até o servidor confirmar ou a aba ser fechada.

**Motivo:** o texto passa a dizer o que o navegador guarda hoje.

### B22. Seção 9: prazos

| Dados | Atual | Novo |
|---|---|---|
| Hash dos documentos concluídos (depende de decisão) | `Até 10 anos após a conclusão (prazo prescricional geral, art. 205 do Código Civil), para a verificação pública e o exercício regular de direitos` | Se ficar guardado: não muda. Se não: `Enquanto o envelope existir. Excluído o envelope, o documento deixa de aparecer na verificação pública` |
| Dados de cobrança e fiscais | `5 anos, ou o prazo maior exigido pela legislação tributária` | Se ficarem guardadas aqui: não muda. Se não: `5 anos, ou o prazo maior exigido pela legislação tributária, no processador de pagamentos (Asaas) e nos documentos fiscais` |
| Envelopes, documentos, evidências... | `Envelopes, documentos, evidências, fotos de documento pessoal, selfies e contatos da agenda` | `Envelopes, documentos, evidências, fotos de documento pessoal, selfies, documentos pedidos a quem assina e contatos da agenda` |

**Linhas novas:**

| Dados | Prazo |
|---|---|
| Registro das mensagens enviadas por WhatsApp e SMS (celular, assunto e situação da entrega) | 1 ano; as de um envelope em andamento, até ele terminar |
| Entregas de webhook | 90 dias |
| Registro de atividades da conta (quem fez o quê, fora da trilha dos envelopes) | 1 ano |
| Códigos de verificação (guardados só como hash, com o e-mail ou o celular) | Apagados em até 30 dias |
| Número de quem escreveu ao nosso WhatsApp (em código) e a hora | 24 horas |
| Avisos do sino no app | 90 dias |

**Motivo:** a tabela passa a dizer o prazo de cada registro. Os prazos novos são os que o aplicativo aplica desde a decisão de 23/12/2026.

### B23. Seção 11.2: Excluir minha conta nos apps

**Atual (trecho):**

> Nos apps para iPhone e Android, em Conta › Excluir minha conta, você pede a exclusão da sua conta e dos seus dados pessoais, confirmada pelo seu e-mail em até 15 dias

**Novo:**

> Nos apps para iPhone e Android, em Configurações › Excluir minha conta (nas versões anteriores, em Conta), você pede a exclusão da sua conta e dos seus dados pessoais, confirmada pelo seu e-mail em até 15 dias

**Motivo:** nos apps novos, o pedido fica em Configurações.

### B24. Seções 12.1 e 12.4

**Atual (12.1, última frase):**

> A tela depois da assinatura e o e-mail de documento concluído podem trazer só um convite para criar uma conta.

**Novo:**

> A tela depois da assinatura pode trazer só um convite para criar uma conta.

**Atual (12.4, última frase):**

> Não lemos nem guardamos o que você responder pelo WhatsApp (veja a seção 3.4), exceto, na assinatura pelo WhatsApp, os botões Assinar e Recusar e a confirmação com o CPF (seção 3.2).

**Novo:**

> Não lemos nem guardamos o que você responder pelo WhatsApp (veja a seção 3.4), exceto, na assinatura pelo WhatsApp, os botões Assinar e Recusar, a confirmação com o CPF e, quando pedida, a foto do documento (seção 3.2).

**Motivo:** o convite saiu do e-mail em 07/12/2026 e só existe na tela. A segunda frase segue B11.

### B26. Seção 15: encarregado (depende de decisão) (rever com o advogado)

**Atual:**

> Encarregado pelo tratamento de dados pessoais (DPO): pelo canal de privacidade (Fale conosco, assunto "Privacidade e proteção de dados").

**Novo:**

> Encarregado pelo tratamento de dados pessoais (DPO): [NOME], pelo e-mail [E-MAIL] ou pelo canal de privacidade (Fale conosco, assunto "Privacidade e proteção de dados").

**Motivo:** a Política passa a trazer o nome e o contato do encarregado.

### B27. Seções 3.1, 4 e 9: Indique e ganhe (rever com o advogado)

**Novo, na seção 3.1, depois de Origem do cadastro:**

> Indique e ganhe: a conta pode ter um link de indicação. Quando alguém cria uma conta por esse link, guardamos a ligação entre as duas contas (a que indicou e a que se cadastrou) e a situação da indicação, para dar às duas o mês grátis depois do primeiro pagamento. Para ninguém indicar a si mesmo, comparamos, no cadastro e nesse pagamento, o CPF ou CNPJ, os e-mails (também o domínio, quando é próprio) e os celulares das duas contas e dos usuários delas. Quem indicou vê só quantas contas se cadastraram e quantas pagaram, nunca o nome nem o e-mail de quem se cadastrou.

**Linha nova na tabela da seção 4 (finalidades):** `Dar o mês grátis do Indique e ganhe às duas contas e impedir que alguém indique a si mesmo | Execução de contrato (art. 7º, V) e, na comparação das contas, legítimo interesse (art. 7º, IX)`.

**Linha nova na tabela da seção 9 (prazos):** `Indicações do Indique e ganhe (a ligação entre as duas contas e a situação) | Enquanto as duas contas existirem`.

**Motivo:** o programa existe desde 02/12/2026, e o texto só citaria o código da indicação (B3). Nenhum dado novo é pedido: a
comparação usa os que as contas já têm.

---

## C. Acordo de tratamento de dados

### C1. Seção 1.2: o que são Dados do Cliente

**Atual (trecho):**

> os registros e as evidências de cada envelope, as imagens da assinatura manuscrita, os contatos da agenda da Conta e, quando o Controlador escolhe essa forma de autenticação, as fotos dos documentos pessoais e as selfies com documento dos Signatários.

**Novo:**

> os registros e as evidências de cada envelope, as imagens da assinatura desenhada na tela, os contatos da agenda da Conta, os arquivos que o Controlador pedir aos Signatários antes de assinar e, quando o Controlador escolhe essa forma de autenticação, as fotos dos documentos pessoais e as selfies com documento dos Signatários.

**Motivo:** o Acordo passa a citar os documentos pedidos a quem assina.

### C2. Seção 2.1: instruções

**Atual (trecho):**

> o pedido de leitura do documento pela inteligência artificial (Enviar com IA ou Preencher com IA), o pedido de CPF ou CNPJ, a validade, os lembretes, os contatos da agenda e a opção Adicionar aos contatos, os webhooks e as exclusões).

**Novo:**

> o pedido de leitura do documento pela inteligência artificial (Preencher com IA), o pedido de CPF ou CNPJ e de outros documentos, a validade, os lembretes, os contatos da agenda e a opção Adicionar aos contatos, os webhooks, os sistemas conectados à Conta e as exclusões).

**Motivo:** o Enviar com IA saiu, e faltavam os documentos pedidos e os sistemas conectados.

### C3. Seção 3: detalhes do tratamento

| Linha | Atual | Novo |
|---|---|---|
| Finalidade | `sugerir os Destinatários a partir do documento, quando um Usuário escolhe o envio com IA` | `sugerir os Destinatários a partir do documento, quando um Usuário escolhe Preencher com IA, receber os documentos que o Controlador pedir aos Signatários` |
| Categorias de dados | `imagem da assinatura manuscrita; na assinatura pelo WhatsApp, o número do WhatsApp (ou o identificador fornecido pela Meta), o nome do perfil, os toques nos botões e a confirmação com o CPF;` | `imagem da assinatura desenhada na tela; os arquivos pedidos aos Signatários (por exemplo, documento de identificação, comprovante de residência ou certidão); na assinatura pelo WhatsApp, o número do WhatsApp (ou o identificador fornecido pela Meta), o nome do perfil, os toques nos botões e a confirmação com o CPF;` |
| Dados sensíveis | `As fotos de documentos de identidade, inclusive nas selfies, podem exibir` | `As fotos e os arquivos com documentos de identidade, inclusive nas selfies, podem exibir` |
| Dados sensíveis | `na selfie, um detector confere só se há um rosto de frente e um documento ao lado, sem identificar a pessoa` | `na selfie, um detector confere só se há um rosto e um documento na foto, sem identificar a pessoa` |

**Motivo:** os mesmos de C1 e B16.

### C4. Seção 6.3: decisão automatizada na selfie

**Atual (trecho):**

> na selfie, o rosto de frente e o documento de identificação ao lado dele, com a leitura automática do texto da imagem (OCR), que não é guardado.

**Novo:**

> na selfie, um rosto e um documento na foto, com a ajuda da leitura automática do texto da imagem (OCR), que não é guardado.

**Motivo:** o mesmo de B16.

### C5. Seção 7.2: histórico dos suboperadores (rever com o advogado)

**Atual:** o parágrafo inteiro, com cinco históricos de datas.

**Novo:**

> 7.2. A inclusão ou a substituição de suboperador que trate Dados do Cliente será publicada nesta página, com aviso aos Administradores por e-mail, com antecedência mínima de 30 dias. O Controlador pode se opor por motivo razoável ligado à proteção de dados, pelo Fale conosco; se não houver solução, pode cancelar o Plano sem multa, com reembolso proporcional do período pago e não usado. A tabela abaixo mostra desde quando cada suboperador trata Dados do Cliente.

E a tabela ganha a coluna **Desde**:

| Suboperador | Desde |
|---|---|
| AWS, Hostinger, Hostinger (e-mail) e SMS Mais | a data de cada contratação, com o dono |
| Meta Platforms (WhatsApp) | mensagens: a data da contratação; assinatura pelo WhatsApp: 11/12/2026; foto do documento pessoal: **a data em que a 2.19 passar a valer** |
| Google (Firebase Authentication e reCAPTCHA) | 07/01/2027 |
| Apple (APNs) | 14/12/2026 |
| Google (Firebase Cloud Messaging) | 30/11/2026 |
| Anthropic | 11/12/2026 |

**Motivo:** a tabela com a coluna Desde substitui o histórico em parágrafo, que ficou difícil de ler.

### C6. Tabela da seção 7

| Suboperador | Coluna | Atual | Novo |
|---|---|---|---|
| Meta Platforms (WhatsApp Business Platform) (depende de decisão) | Dados | `na assinatura pelo WhatsApp, também o arquivo do documento (disponível na Meta por até 30 dias), os toques nos botões e o CPF digitado na confirmação` | `na assinatura pelo WhatsApp, também o arquivo do documento (disponível na Meta por até 30 dias), os toques nos botões, o CPF digitado na confirmação e, quando o Controlador pede, a foto do documento pessoal (disponível na Meta por até 20 dias)` |
| Meta (depende de decisão) | Nome | `Meta Platforms (WhatsApp Business Platform)` | `Meta Platforms (WhatsApp, pela plataforma comercial ou por um número comum da Operadora)` |
| Apple (serviço de notificações da Apple, APNs), a partir de 14/12/2026 | Nome | `Apple (serviço de notificações da Apple, APNs), a partir de 14/12/2026` | `Apple (serviço de notificações da Apple, APNs)` |
| Anthropic | Para quê | `Ler o documento e sugerir os Destinatários do envelope, só quando um Usuário da Conta escolhe Enviar com IA ou Preencher com IA` | `Ler o documento e sugerir os Destinatários do envelope, só quando um Usuário da Conta escolhe Preencher com IA` |

**Motivo:** os mesmos de B11, B18 e B20.

### C7. Seção 8.1: transferência internacional

Trocas dentro do parágrafo:

| Atual | Novo |
|---|---|
| `também o arquivo do documento e o CPF digitado na confirmação;` | `também o arquivo do documento, o CPF digitado na confirmação e, quando pedida, a foto do documento pessoal;` |
| `Quando um Usuário da Conta escolhe enviar com IA, o arquivo do documento é transmitido à Anthropic` | `Quando um Usuário da Conta escolhe Preencher com IA, o arquivo do documento é transmitido à Anthropic` |
| `A partir de 14/12/2026, quando um Usuário da Conta permite as notificações do app para iPhone` | `Quando um Usuário da Conta permite as notificações do app para iPhone` |

**Motivo:** os mesmos.

### C8. Seções 10.2 e 10.3 (depende de decisão)

**Atual (10.3):**

> 10.3. A Operadora pode manter, mesmo depois da eliminação, apenas o necessário para cumprir obrigação legal ou regulatória e para o exercício regular de direitos em processos (art. 16 da LGPD), como o hash dos documentos concluídos e os registros mínimos que permitem a verificação pública da autenticidade e a defesa em eventual disputa, com acesso restrito, por até 10 anos após a conclusão (art. 205 do Código Civil). Nesses registros, a Operadora atua como controladora.

**Novo, se o hash ficar guardado depois da exclusão:** o texto atual não muda.

**Novo, se nada ficar guardado:**

> 10.3. A Operadora pode manter, mesmo depois da eliminação, apenas o necessário para cumprir obrigação legal ou regulatória e para o exercício regular de direitos em processos (art. 16 da LGPD). Os documentos eliminados deixam de aparecer na verificação pública, e o Controlador avisa os Signatários, se for o caso.

**Motivo:** o texto fica igual ao que acontece com os dados depois da exclusão.

### C9. Anexo I: medidas de segurança

**Atual (Controle de acesso, trecho):**

> confirmação do e-mail no cadastro, verificação em duas etapas opcional por aplicativo autenticador, acesso administrativo interno restrito por módulos

**Novo:**

> confirmação do e-mail no cadastro, verificação em duas etapas opcional por aplicativo autenticador ou por código no WhatsApp, e obrigatória para a equipe da Operadora, entrada conferida pelo Firebase Authentication, do Google, com o encerramento da sessão em todos os aparelhos, acesso administrativo interno restrito por módulos

**Atual (App para iPhone):**

> App para iPhone: cada aparelho entra com um código de acesso próprio, guardado no servidor só como hash e no iPhone nas Chaves do aparelho, que deixa de valer quando o Usuário sai do app ou depois de 180 dias sem uso; desbloqueio opcional por Face ID ou Touch ID, conferido pelo próprio iPhone.

**Novo:**

> Apps para iPhone e Android: cada aparelho entra com um acesso próprio, guardado no servidor só como hash e, no aparelho, nas Chaves do iPhone ou criptografado com uma chave do Android Keystore, que deixa de valer quando o Usuário sai do app ou depois de 180 dias sem uso; desbloqueio opcional pela biometria, conferido pelo próprio aparelho.

**Atual (Criptografia em repouso, trecho):**

> fotos de documentos pessoais e selfies cifradas pela aplicação;

**Novo:**

> fotos de documentos pessoais, selfies e arquivos pedidos aos Signatários cifrados pela aplicação;

**Motivo:** faltavam o código pelo WhatsApp, a entrada pelo Firebase, o app para Android e os arquivos pedidos.

---

## D. Aviso aos administradores, junto com a publicação

`app/Support/LegalInfo.php`: `VERSION = '2.19'` e `EFFECTIVE` com a data de vigência.

`app/Console/Commands/LegalNotify.php`: o texto que sai para os administradores. Proposta:

> **SUMMARY:** Textos atualizados: Preencher com IA, documentos pedidos a quem assina, foto do documento pelo WhatsApp e regras do plano gratuito e do cancelamento.
>
> **LINES:**
> 1. Publicamos a versão 2.19 dos Termos de uso, da Política de privacidade e do Acordo de tratamento de dados do ODSign. Ela passa a valer em [DATA].
> 2. Nos Termos: o plano gratuito vale 365 dias, uma vez por conta, e o administrador pode cancelar o plano pago em Configurações › Plano e cobrança e desfazer até o último dia.
> 3. Na Política e no Acordo: contamos como guardamos os arquivos que você pede a quem assina e a foto do documento tirada pelo WhatsApp, que passa pela Meta.
> 4. A descrição da entrada na conta ficou mais clara: quem fala com o Google são os nossos servidores. O Google não recebe o seu endereço IP nem os dados do seu navegador nessa conferência.
> 5. Se não concordar com alguma mudança, você pode cancelar o plano antes de [DATA], sem multa. Dúvidas: canal de privacidade, na Política.

---

## E. Termo de uso de assinatura, mostrado a quem assina

Fica no aplicativo (`resources/js/Pages/Signing/Show.vue`), no link junto ao botão de assinar.

### E1. O que fica registrado (rever com o advogado)

**Atual:**

> Registraremos seu e-mail, endereço IP, navegador, data e hora de cada ação e o resumo criptográfico (SHA-256) do documento, que constarão no comprovante de conclusão.

**Novo:**

> Registraremos seu e-mail ou celular, endereço IP, navegador, data e hora de cada ação e o resumo criptográfico (SHA-256) do documento, que constarão na trilha de assinaturas e no comprovante de conclusão.

**Motivo:** quem recebe pelo WhatsApp pode não ter e-mail no envelope, e a trilha vai anexada ao documento assinado.

### E2. Quem abre os documentos pedidos

**Atual (trecho):**

> que só o remetente abre

**Novo:**

> que só o remetente e os administradores da conta dele abrem

**Motivo:** é quem tem acesso, como a janela de envio dos documentos já diz.
