# Assinatura e acesso

> **Histórico, não use para mexer nas telas.** A área foi revista até novembro de 2026, antes do Material 3 (04/12/2026), do
> menu lateral atual e dos nomes de hoje. As regras em vigor estão em [`docs/design-system.md`](../design-system.md).

Área `ui.signing` das Revisões de IA (Superadmin › Revisões de IA › Interface; ver `docs/interface/README.md`). Revisão de
interface (UI/UX) transversal ao produto: as telas públicas, de quem assina sem conta e de quem entra no ODSign,
principalmente no celular de 390 px.

## O que a área cobre

- **Assinatura**: `resources/js/Pages/Signing/Show.vue` (abrir o convite, código de acesso, código pelo WhatsApp ou SMS
  antes do documento, aviso do topo, campos, barra de baixo, termo de uso, janelas da forma de autenticação, recusa e as
  situações finais com os downloads) e os componentes de `resources/js/Components/Signing`: `TaxIdDialog.vue` (CPF ou
  CNPJ), `SignerRequests.vue` (documentos pedidos), `IdDocumentCapture.vue` (documento pessoal), `SelfieCapture.vue`
  (selfie com documento), `CameraErrorPanel.vue`, `CaptureHandoff.vue` (continuar no celular), `InitialsNote.vue`
  (rubrica na confirmação final), `CaptureCard.vue`, `DocTypeChoice.vue`, `CaptureTips.vue` e `SigningGate.vue` (o
  passo antes do documento, desde 20/11/2026); mais `resources/js/Components/SignatureAdopt.vue` (também em Meu perfil).
- **Câmera**: `resources/js/lib/idCapture.ts`, `selfieCapture.ts` e `faceDetect.ts`, só a interface em volta. A tela, a
  moldura e as mensagens do documento pessoal são iguais de propósito (decisão de produto de 16/11/2026 no `CLAUDE.md`):
  nada disso mudou. Na conferência mínima de 02/12/2026 (`docs/modulos/auth-document.md`), a moldura passou a medir o
  desfoque como o servidor, a foto sai do quadro mais nítido de uma rajada e a foto recusada no computador ganhou o
  **Continuar no celular** ao lado do **Tentar de novo**.
- **Verificar documento**: `resources/js/Pages/Verify.vue`.
- **Acesso**: `resources/js/Pages/Auth` (`Login.vue`, `LoginCode.vue`, `GoogleConfirm.vue`, `Signup.vue`,
  `ForgotPassword.vue`, `PasswordCode.vue`, `ResetPassword.vue` e `VerifyPhone.vue`), `Components/Auth`
  (`LoginAlternatives.vue` e o novo `OrDivider.vue`), `Components/Signup` (`SignupBackdrop.vue`,
  `SignupIllustration.vue`), `Pages/OAuth/Authorize.vue` e `Error.vue` e os layouts `Layouts/AuthLayout.vue` e
  `Layouts/FocusLayout.vue`.
- **Fluxos**: assinar com e sem código, CPF, documentos pedidos, rubrica, documento pessoal e selfie; aprovar ou acusar
  recebimento; recusar; baixar o documento assinado; verificar um documento; entrar (senha, Google e código por SMS);
  criar a conta; recuperar e criar a senha; confirmar o celular; autorizar um aplicativo.

## Padrões e componentes adotados

| Padrão | Componente | Onde |
|---|---|---|
| Cartão de um passo | `Layouts/AuthLayout.vue` | entrar, código, senha, celular, Google, Verificar, OAuth |
| Código de 6 dígitos | `Components/ui/UiCodeInput.vue` (novo) | código por SMS do login, recuperação pelo celular, confirmar o celular, cadastro, Google, código pelo celular antes do documento e o código da assinatura |
| Reenviar o código | `Components/ui/UiResendButton.vue` (novo) + `composables/useCountdown.ts` (novo) | os mesmos sete lugares: "Reenviar em N s", "Enviando…", "Reenviar código", com 44 px de toque; desde 20/11/2026 sobre o `UiButton variant="link"` |
| Confirmar o código e reenviar | `Components/ui/UiCodeSubmit.vue` (novo, 25/11/2026) | o botão de envio na largura toda com a dica `codeHint`, e a linha do reenviar com o link ao lado (slot `aside`): código por SMS do login, recuperação pelo celular, confirmar o celular, cadastro, Google e o código pelo celular antes do documento; o código na hora de assinar segue na janela, com o botão no rodapé |
| Confirmar o código desabilitado | `Components/ui/UiTooltip.vue` + `codeHint` em `resources/js/lib/validation.ts` | "Digite os 6 dígitos do código." nos sete botões que esperam o código completo |
| Passo antes do documento | `Components/Signing/SigningGate.vue` (novo, 20/11/2026) | código de acesso e código pelo WhatsApp ou SMS: cartão sob o cabeçalho escuro, ícone de 32, título de 20 e o contato do remetente no pé |
| Link de texto | `Components/ui/UiButton.vue` `variant="link"` (área de 40 px pela `.ods-hit`; `min-h-11` ao lado do reenviar) | Esqueci minha senha, Experimente grátis, Voltar para o login, Entrar com a senha, Receber o link por e-mail, Usar outro número, Sair, Alterar celular, Usar um endereço de e-mail diferente, Entrar (cadastro, `external`), Entrar com outra conta (OAuth), Enviar agora e Alterar o CPF (assinatura), teclado com letras do CNPJ, Fotografar de novo e Tirar de novo; os links dentro de frases (termos, privacidade, site) seguem como `<a>` com "(abre em outra aba)" em `sr-only` |
| Para onde o código foi | `Components/ui/UiAlert.vue` com `tone="accent"` e `icon` (novo) | SMS, WhatsApp e Google nas telas de código e na confirmação do Google |
| Outras formas de entrar | `Components/Auth/LoginAlternatives.vue` + `OrDivider.vue` (novo) | Google (`UiButton external`, ida a outro domínio) e código por SMS conforme `login.google`/`login.sms`; o divisor "ou" também na recuperação de senha e na confirmação do Google |
| Janela (folha no celular) | `Components/ui/UiModal.vue` | termo, assinatura, confirmação do link, código, documentos pedidos, CPF e recusa; rodapé [Cancelar] [Principal] |
| Botão desabilitado com a dica | `Components/ui/UiTooltip.vue` | Recusar sem o motivo; Continuar dos documentos pedidos (o que falta ou "Espere o envio do arquivo terminar.") e do CPF ("Digite o CPF completo para continuar."); os botões do código; desde 25/11/2026 também Criar/Salvar senha (o erro da senha ou da confirmação), Enviar código da confirmação do celular (o motivo: "acessar como", envio indisponível, celular vazio ou inválido) e Verificar hash ("Cole os 64 caracteres do hash SHA-256." ou "Espere a verificação do PDF terminar.") |
| E-mail dentro de uma frase | `[overflow-wrap:anywhere]` (nunca `break-all`) | quebra só quando o endereço não cabe na linha: aviso da assinatura, telas de código, confirmação do Google, cadastro e o "Bem-vindo(a) de volta" |
| Link pequeno fora do kit | `.ods-hit` de `resources/css/app.css` | o "termo de uso" do aviso e da barra da assinatura, os links do rodapé da assinatura, o "Experimente o ODSign grátis" da página final e o "conheça a plataforma" de Verificar: 40 px de toque sem mudar o desenho |
| Câmera fora do vídeo | `Components/Signing/CaptureCard.vue`, `DocTypeChoice.vue`, `CaptureTips.vue` (novos) | introdução, conclusão, erro e continuar no celular do documento pessoal e da selfie, com o mesmo visual de antes |
| Foco das câmeras | `composables/useDialogFocus.ts` (o mesmo do `UiModal`) em `Components/Signing/IdDocumentCapture.vue` e `SelfieCapture.vue` (desde 27/11/2026) | a janela de tela cheia leva o foco ao abrir, gira o Tab dentro dela, guarda o foco a cada passo (introdução, câmera, conclusão) e devolve o foco a quem abriu; a câmera que termina de abrir depois de a janela fechar é desligada na hora |
| Espaço da barra fixa | `Pages/Signing/Show.vue` (`ResizeObserver`, desde 27/11/2026) | o fim da página reserva a altura medida da barra de baixo (a frase dos passos, a do termo e o CPF), para ela nunca cobrir o fim do documento nem o rodapé; até medir, a reserva fixa de antes (`pb-44 sm:pb-36`) |
| Rubrica | `Components/Signing/InitialsNote.vue` | na janela final de cada forma de autenticação, nunca num passo à parte |
| Situação | `Components/ui/UiBadge.vue` | "Assinado" da ilustração do cadastro; o plano na autorização de aplicativo |
| Datas | `resources/js/lib/format.ts` | `formatDateTime` na lista de detalhes de Verificar e no "até" do plano em OAuth |
| Foco | `resources/css/app.css` | halo único; agora também no rótulo de envio de arquivo com o campo `sr-only` (Verificar, Carregar assinatura, Preparar) |

Regras da área que já estavam no código e foram conferidas: o termo é aceito ao selecionar Assinar (sem a janela "Antes
de começar"), com a frase e o link ao lado do botão; a frase da barra diz tudo o que vem depois (documentos, CPF, rubrica
e a forma de autenticação); os passos abrem só quando faltam e seguem sozinhos (`finish` → documentos pedidos → CPF →
forma de autenticação); a rubrica vai na confirmação final ("Rubricar e assinar"); no celular, a barra é compacta e o
botão principal fica só nela; o documento pessoal só pela câmera da página; "Excluir", "Situação", "Código" e
"Comprovante" no glossário.

## Integridade

### Revisão de 27/11/2026 22:53

**Status: íntegro.**

**Achados**

1. Acessibilidade das câmeras: as janelas de tela cheia do documento pessoal (`IdDocumentCapture.vue`) e da selfie
   (`SelfieCapture.vue`) se declaravam `role="dialog"` com `aria-modal`, mas não levavam o foco ao abrir, não prendiam o
   Tab (pelo teclado se chegava ao cabeçalho e ao documento por trás) e não devolviam o foco ao Assinar ao fechar; a cada
   passo (Abrir a câmera, Tirar de novo, Fotografar o verso) o botão usado sumia e o foco caía no início da página.
2. Celular de 390 px: a barra fixa de baixo da assinatura reservava um espaço fixo (`pb-44`, 176 px). Com a frase dos
   passos longa (documentos pedidos, CPF, rubrica e código), a frase do termo e a linha do CPF, a barra passa disso e
   cobria o fim do último documento e o rodapé (Verificar documento, Privacidade).
3. Envio em dobro: o Enter repetido no código da janela de assinar (ou o toque duplo no botão final) mandava a conclusão
   duas vezes; o carregamento aparecia, mas nada impedia o segundo envio.
4. Câmera ligada sem tela: fechar a janela (Fechar ou Esc) enquanto a câmera ainda abria (Abrir a câmera, Tirar de novo,
   Fotografar de novo) deixava a câmera chegar depois, ligada, sem ninguém para desligá-la.
5. Detalhes: as mensagens de reserva do envio do código pelo WhatsApp e por SMS antes do documento ("Não foi possível
   enviar o código.") não diziam o que fazer; o "Verificar documento" do rodapé da assinatura com o caminho escrito à mão
   (`/verificar`) no lugar da rota; a página de erro da conexão de aplicativo (`OAuth/Error.vue`) com a única saída
   ("Ir para o início") como botão secundário.

**Correções**

- Câmeras: o `useDialogFocus` do kit (o mesmo do `UiModal`) na janela, com `tabindex="-1"` e o Tab preso no `keydown`;
  a cada passo, o foco volta para a janela quando o botão usado some; a câmera que termina de abrir com a janela já
  fechada é desligada na hora. O vídeo, a moldura, as mensagens e o visual das duas câmeras não mudaram (o foco na
  própria janela não mostra o halo, pela regra `[role='dialog'][tabindex='-1']` do `app.css`).
- `Signing/Show.vue`: a altura da barra de baixo medida por `ResizeObserver` e reservada no fim da página (a reserva fixa
  fica só até a primeira medida); `submitFinish` ignora um segundo envio enquanto o primeiro não termina; "Tente de novo
  em instantes." nas duas mensagens de reserva; `route('verify.show')` no rodapé.
- `OAuth/Error.vue`: "Ir para o início" como ação principal, como o "Receber outro link" do link vencido da senha.

Conferido sem mudança: o termo aceito ao selecionar Assinar (sem a janela "Antes de começar"), com a frase e o link ao
lado do botão; a frase do aviso e da barra com tudo o que vem depois; os passos que só abrem quando faltam e seguem
sozinhos (documentos pedidos → CPF → forma de autenticação) até a confirmação final com a rubrica; a barra compacta com o
botão principal só nela no celular; o nome de quem enviou e o assunto no cabeçalho em todas as situações; as janelas como
folha no celular com [Cancelar] [Principal]; os botões desabilitados com a dica; o `LoginAlternatives` com o Google
(`UiButton external`) e o código por SMS conforme as funcionalidades; os links para outro endereço por `<a>` ou
`UiButton external`; o `UiCodeSubmit` nas seis telas de código; o glossário. A tela, a moldura e as mensagens do
documento pessoal seguem como na decisão de 16/11/2026.

**Verificações executadas** — `vue_tsc`, `eslint` e `build` passaram; `php_tests` e `pint` rodam na conclusão. Nenhum
arquivo PHP, rota, prop do Inertia, permissão, texto jurídico nem regra de negócio mudou. A responsividade em 390 px e em
1534 × 694 foi conferida pelo código; teclado virtual, câmera física e o iPhone com a barra de gestos seguem pedindo
conferência no aparelho.

**Para decidir**

- **Aviso de conclusão para o leitor de tela**: depois de assinar, a página troca para a situação final ("Pronto! Você
  concluiu sua parte.") e o foco cai no início da página, sem anunciar o resultado. Levar o foco ao título (ou anunciar
  numa região viva já presente) muda o comportamento de todas as situações finais.
- Seguem os itens anteriores: o foco com halo contínuo na página de assinatura (fora do `.ods-auth`), a moldura dos
  passos (`SigningGate`, `CaptureCard` e o cartão do `AuthLayout`), o `viewport-fit=cover` (também para os controles de
  baixo das câmeras), a `.ods-hit` de 40 px contra os 44 px pedidos na assinatura, Iniciar/Próximo dos envelopes antigos,
  o tamanho do escudo do veredito de Verificar, "Guardar e fechar" e os campos do documento em 9–10 px.

### Revisão de 25/11/2026 09:09

**Status: íntegro.**

**Achados**

1. Padrão repetido no lugar de um componente: o botão que confirma o código (desabilitado até os 6 dígitos, com o
   `UiTooltip` e o `codeHint`) e a linha do `UiResendButton` com o link ao lado estavam montados à mão em seis telas
   (`LoginCode.vue`, `PasswordCode.vue`, `VerifyPhone.vue`, `Signup.vue`, `GoogleConfirm.vue` e o código pelo celular de
   `Signing/Show.vue`), cada uma com as próprias classes da linha.
2. Celular de 390 px: os e-mails dentro das frases com `break-all` (`LoginCode`, `PasswordCode`, os dois de
   `GoogleConfirm` e o "E-mail da conta" do cadastro) quebravam no meio mesmo quando cabiam na linha seguinte; o e-mail
   do "Bem-vindo(a) de volta" do cadastro não quebrava, e um endereço longo alargava o cartão além da tela.
3. Botões desabilitados sem a dica: Criar senha/Salvar senha (`ResetPassword.vue`), Enviar código da confirmação do
   celular (`VerifyPhone.vue`, quatro motivos possíveis) e Verificar hash (`Verify.vue`).
4. Área de toque: o "termo de uso" do aviso e da barra fixa da assinatura (texto de 12 px, cerca de 16 px de altura, ao
   lado do botão principal), os links do rodapé da assinatura (Tecnologia, Verificar documento, Privacidade), o
   "Experimente o ODSign grátis" da página final e o "conheça a plataforma" de Verificar, sem a `.ods-hit`.
5. Alinhamento de ícones: ícones de 18 px com `mt-0.5` ao lado de texto de 14 px (a escala pede `mt-px`) no aviso dos
   documentos pedidos da assinatura, nas dicas das câmeras (`CaptureTips.vue`) e em cinco linhas de Verificar.

**Correções**

- `resources/js/Components/ui/UiCodeSubmit.vue` (novo): o botão de envio com a dica e a linha do reenviar, com o link no
  slot `aside`; as seis cópias trocadas, com os mesmos textos, variantes (o secundário do Google, o `lg` do cadastro) e
  carregamentos. O código na hora de assinar segue na janela, com o botão no rodapé (outro arranjo). A vitrine
  (`Pages/Dev/Ui.vue`) mostra o componente.
- `[overflow-wrap:anywhere]` nos seis e-mails; `UiTooltip` com o motivo nos três botões; `.ods-hit` nos seis links;
  `mt-px` nos ícones de 18. Nada mudou na câmera (vídeo, moldura e mensagens do documento pessoal e da selfie): só o
  alinhamento dos ícones das dicas, no cartão de antes da câmera.
- Documentação: `docs/design-system.md` (linha "Código de 6 dígitos") e `docs/interface/componentes-e-design-system.md`
  com o `UiCodeSubmit`.

Conferido sem mudança: o termo aceito ao selecionar Assinar (sem a janela "Antes de começar"), a frase da barra com o que
vem depois, os passos que só abrem quando faltam e seguem sozinhos até a confirmação final com a rubrica, a barra fixa
compacta com o botão principal só nela no celular, o nome de quem enviou e o assunto no cabeçalho em todas as situações,
o `LoginAlternatives` com o Google (`UiButton external`) e o código por SMS conforme as funcionalidades, os links para
outro endereço por `<a>` ou `UiButton external` e o glossário.

**Verificações executadas** — `vue_tsc`, `eslint` e `build` passaram; `php_tests` e `pint` rodam na conclusão. Nenhum
arquivo PHP, rota, prop do Inertia, permissão, texto jurídico nem regra de negócio mudou. A responsividade em 390 px e em
1534 × 694 foi conferida pelo código; teclado virtual, câmera física e o iPhone com a barra de gestos seguem pedindo
conferência no aparelho.

**Para decidir**

- **Foco da página de assinatura**: desde 23/11/2026 o app, o Superadmin e as páginas `.ods-auth` (entrar, cadastro,
  Verificar) usam a borda de foco com o halo contínuo (`resources/css/workspace.css`); a página de assinatura
  (`Signing/Show.vue`, com as janelas, o CPF e o código) não é `.ods-auth` e segue com o anel separado da borda do
  `app.css`. Levar o mesmo foco a ela pede incluir a página no seletor (sem o fundo do `.ods-auth`) e muda o visual de
  toda a assinatura.
- Seguem os itens anteriores: a moldura dos passos (`SigningGate`, `CaptureCard` e o cartão do `AuthLayout`), o
  `viewport-fit=cover`, a `.ods-hit` de 40 px contra os 44 px pedidos na assinatura, Iniciar/Próximo dos envelopes
  antigos, o tamanho do escudo do veredito de Verificar, "Guardar e fechar" e os campos do documento em 9–10 px.

### Revisão de 22/11/2026 23:17

**Achados e correções**

- Em `resources/js/Pages/Signing/Show.vue`, retomar uma assinatura com o desenho já salvo ou concluir um envelope antigo podia confirmar a rubrica sem mostrar as iniciais. Quando a rubrica está pendente, a página reutiliza a confirmação final. `resources/js/Components/Signing/InitialsNote.vue` também expõe as iniciais e a data ao leitor de tela.
- Na mesma página, a correção do CPF após uma tentativa de conclusão fecha a confirmação anterior. O aviso de anexos lista os obrigatórios que faltam e distingue os opcionais disponíveis dos enviados. Caixas de seleção de campos somente leitura respeitam essa condição.
- Em `resources/js/Pages/Verify.vue`, a consulta pelo hash aceitava qualquer sequência de 64 caracteres. O campo `resources/js/Components/ui/UiInput.vue` explica o formato hexadecimal. A validação também se aplica ao envio por teclado, e `resources/js/Components/ui/UiButton.vue` indica o carregamento. A consulta e o envio do PDF aguardam um ao outro.

**Verificações executadas** — `vue_tsc`, `eslint` e `build` passaram. A revisão de layout foi feita pelo código. Teclado virtual, câmera física e dimensões renderizadas em 390 px e 1534 × 694 não foram testados em aparelho ou navegador.

**Status** — Correções verificadas no frontend. A validação final do projeto ocorre no encerramento.

**Para decidir** — Permanecem as decisões de produto registradas em 20/11 sobre as molduras, a área segura, os alvos de toque do kit e os envelopes antigos.

### Revisão de 20/11/2026 21:12

**Status: íntegro.**

**Achados**

1. Hierarquia e identidade visual:
   - o botão principal do cabeçalho da assinatura (`resources/js/Pages/Signing/Show.vue`) era o secundário (fundo
     branco) com o texto branco forçado: com campos pendentes (envelopes antigos), o "Assinar" ficava branco sobre branco;
     pronto, o `hover:!bg-white/10` vencia o `!bg-accent-600` e o botão ultramar ficava transparente ao passar o mouse;
     ele também não mostrava o carregamento do aceite do termo (só a barra de baixo mostrava);
   - os ícones dos downloads da página final em 24 px numa linha de duas linhas de texto (a escala pede 20).
2. Padrões copiados no lugar de um componente:
   - o cartão do código de acesso e o do código pelo WhatsApp ou SMS, com o mesmo markup duas vezes em `Show.vue`;
   - links de texto escritos à mão (`text-accent-600 hover:underline`), sem a área de toque do kit: Esqueci minha senha,
     Experimente grátis, Voltar para o login (3 telas), Entrar com a senha, Receber o link por e-mail, Usar outro número,
     Sair, Cancelar e voltar ao perfil, Entrar, Usar um endereço de e-mail diferente (2) e Alterar celular do cadastro,
     Entrar com outra conta (OAuth), Enviar agora e Alterar o CPF (assinatura), o teclado com letras do CNPJ
     (`TaxIdDialog.vue`), Fotografar de novo (`IdDocumentCapture.vue`, 12 px, cerca de 16 px de altura) e Tirar de novo
     (`SelfieCapture.vue`); o `UiResendButton` com o próprio estilo, em 400, ao lado dos links em 600.
3. Estados:
   - botões desabilitados sem a dica: Continuar dos documentos pedidos e do CPF e os sete botões que esperam o código de
     6 dígitos (entrar por SMS, recuperar a senha, confirmar o celular, cadastro, Google, código pelo celular e código da
     assinatura);
   - sem carregamento: Entrar com outra conta, Sair, Voltar para o login da confirmação do Google, Usar outro e-mail e
     Alterar celular do cadastro, Enviar agora (aceite do termo) e Fotografar/Tirar de novo (abrindo a câmera).
4. Acessibilidade e celular:
   - o erro da janela da assinatura (`SignatureAdopt.vue`) e o do envio em Verificar sem `role="alert"`;
   - links para outra aba (termos, privacidade, site) sem o "(abre em outra aba)" que o resto do app lê;
   - "Alterar" do CPF sem dizer o quê ao leitor de tela; "Fotografar de novo" sem dizer qual lado;
   - a barra fixa de baixo sem a margem da área segura (a do `FocusLayout`); o e-mail do remetente no aviso com
     `break-all` (quebrava no meio da palavra mesmo cabendo).

**Correções**

- `resources/js/Components/Signing/SigningGate.vue` (novo) nos dois passos antes do documento, com os mesmos textos e
  medidas.
- Cabeçalho: `accent` quando pronto, o contorno branco transparente com campos pendentes e o carregamento do termo
  (`signBusy`); "Enviar agora" com o próprio carregamento, sem acender o do Assinar.
- Todos os links de texto acima pelo `UiButton variant="link"` (`min-h-11` ao lado do reenviar; `external` no Entrar do
  cadastro, que segue como página inteira); `UiResendButton` sobre o mesmo link, com o "Reenviar em N s" em grafite.
- `codeHint` em `resources/js/lib/validation.ts` com o `UiTooltip` nos sete botões de código; dicas no Continuar dos
  documentos pedidos (o que falta ou "Espere o envio do arquivo terminar.") e do CPF.
- Carregamento nos links listados; ícones dos downloads em 20; `role="alert"` nos dois erros; "(abre em outra aba)" em
  `sr-only` nos links da assinatura, do cadastro, de OAuth e de Verificar; `aria-label` em "Alterar o CPF" e
  "Fotografar a frente/o verso de novo"; a barra de baixo com `pb-[max(0.75rem,env(safe-area-inset-bottom))]`; o
  e-mail com `[overflow-wrap:anywhere]`.
- A câmera (vídeo, moldura e mensagens do documento pessoal e da selfie) não mudou; só os links da confirmação final.
- Documentação: `docs/design-system.md` e `docs/interface/componentes-e-design-system.md` (o reenviar como link do kit e
  o `codeHint`).

**Verificações executadas** — `vue_tsc`, `eslint` e `build` passaram (duas rodadas); `php_tests` com 825 testes aprovados
e 1 ignorado; `pint` nos 546 arquivos. Nenhum arquivo PHP, rota, prop do Inertia, permissão, texto jurídico nem regra de
negócio mudou. A responsividade em 390 px e em 1534 × 694 foi conferida pelo código (classes e larguras); teclado
virtual, câmera física e o iPhone com a barra de gestos ainda pedem conferência no aparelho.

**Para decidir**

- **Moldura dos passos** (atualiza o item de 17/11): os dois passos da assinatura agora são o `SigningGate`; falta
  decidir se o `CaptureCard` das câmeras e o cartão do `AuthLayout` (com o logotipo em cima) passam a usar a mesma moldura.
- **`viewport-fit=cover`** em `resources/views/app.blade.php`: sem ele o `env(safe-area-inset-bottom)` das barras fixas
  (assinatura e Preparar) vale 0 e o Safari reserva a faixa da barra de gestos sozinho; com ele, as barras ocupariam a
  tela toda e a margem passaria a valer. Muda todas as telas.
- **Área de toque do link do kit**: a `.ods-hit` dá 40 px; a assinatura pede 44 px. Subir a `.ods-hit` para 44 px
  vale para o app e o Superadmin inteiros (e pede o `gap-3` entre vizinhos).
- Seguem os itens anteriores: Iniciar/Próximo dos envelopes antigos, o tamanho do escudo do veredito de Verificar,
  "Guardar e fechar" e os campos do documento em 9–10 px.

### Revisão de 19/11/2026 20:39

**Achados e correções**

- Em `resources/js/Pages/Signing/Show.vue`, o remetente desaparecia ao rolar. O cabeçalho agora mantém o assunto e o nome juntos. O aviso inicial usa a mesma frase da barra para explicar os próximos passos.
- Ao retomar uma assinatura com as duas fotos do documento já aceitas, era possível concluir sem ver a rubrica pendente. A página agora abre a confirmação existente de `resources/js/Components/Signing/IdDocumentCapture.vue`, com as iniciais e a ação final, sem pedir novas fotos.
- Em `resources/js/Components/Signing/SignerRequests.vue`, retirar um arquivo podia coincidir com outro envio ou retirada. Os controles agora aguardam a operação em andamento. Retirar usa `resources/js/Components/ui/UiButton.vue`, com área mínima de 44 × 44 px e indicador de carregamento no arquivo escolhido.
- Em `resources/js/Components/Signing/CaptureCard.vue`, a centralização podia deixar o início de um cartão alto fora da área de rolagem. O cartão de documento ou selfie agora se alinha ao topo quando falta altura.
- Em `resources/js/Pages/Auth/Signup.vue`, tentar começar com o e-mail vazio interrompia o cadastro sem explicar o motivo. O campo agora apresenta a mensagem de `resources/js/lib/validation.ts`.

**Verificações executadas** — `vue_tsc`, `eslint` e `build` passaram na rodada intermediária. O Pint passou nos 546 arquivos e a suíte PHP passou com 825 testes aprovados e um ignorado. A responsividade em 390 px e em 1534 × 694 foi avaliada por inspeção do código. O comportamento com teclado virtual e câmera física ainda requer validação em aparelho.

**Status** — Revisão de código íntegra, sujeita à repetição das verificações no encerramento.

**Para decidir** — Permanecem os itens da revisão de 17/11, incluindo a posição de Iniciar/Próximo em envelopes antigos com campos.

### Revisão de 17/11/2026 22:44

**Status: íntegro.**

**Achados**

1. Padrões copiados no lugar de um componente:
   - o campo "Código de 6 dígitos" (`inputmode`, `one-time-code`, `maxlength`, os dígitos grandes e o filtro só de
     números) escrito à mão em 7 lugares: entrar por SMS, recuperação pelo celular, confirmar o celular, cadastro,
     confirmação do Google e, na assinatura, o código pelo celular antes do documento e o código na hora de assinar;
   - o link "Reenviar em N s / Reenviar código" e o cronômetro (`setInterval` + `onMounted`/`onBeforeUnmount` + `watch`)
     nos mesmos 7 lugares, com textos diferentes durante o envio (só a assinatura mostrava "Enviando…");
   - a caixa de destaque com o ícone do canal (`rounded-canto bg-accent-100 p-3`) em 4 telas de código, ao lado do
     `UiAlert` do kit;
   - o divisor "ou" escrito em 3 lugares (outras formas de entrar, recuperação de senha, confirmação do Google);
   - o cartão com o Fechar, a escolha do documento e as dicas copiados entre o documento pessoal e a selfie;
   - os downloads da página final em duas listas (os três do concluído e o original de quem já assinou), com o mesmo
     markup duas vezes;
   - a pílula "Assinado" da ilustração do cadastro à mão, no lugar do `UiBadge`.
2. Clareza e simplicidade:
   - o cabeçalho da assinatura dizia "Revisar e concluir" enquanto se assina: ao rolar, o documento saía da tela (o aviso
     do topo, com o assunto e quem enviou, rola junto);
   - a frase do termo aparecia duas vezes ao mesmo tempo (no aviso do topo e na barra de baixo) quando a barra estava à
     vista;
   - Recusar ficava desabilitado sem dizer por quê, e o campo Motivo não dizia que o remetente recebe o texto;
   - na recuperação de senha, "Receber código pelo WhatsApp/por SMS" ficavam desabilitados sem o e-mail, sem dica (o
     "Receber código por SMS" do login fica ativo e o servidor diz no campo o que falta), e o carregamento não aparecia
     no botão escolhido;
   - no Entrar com o e-mail já preenchido (vindo do cadastro ou do código por SMS), o foco ia para o e-mail, não para a
     senha.
3. Identidade visual e tipografia:
   - os títulos do cadastro em 32 px também no celular (o h1 é 24/32 abaixo do `sm`);
   - `SignatureAdopt` com raio 4 (`rounded-sm`) nas opções de estilo, no quadro do desenho e no envio da imagem, a borda
     do quadro em `ink-300` (abaixo de 3:1) e o Limpar escrito à mão;
   - "Tecnologia ODSign" fixo no rodapé da assinatura, enquanto o resto da página usa o nome de Configurações gerais;
   - os ícones das permissões na autorização de aplicativo em `ink-500` (cor de situação neutra) e desalinhados
     (`mt-0.5` com texto de 14 px).
4. Formatação: datas com a barra " | " fora de tabela em Verificar (Concluído em, data de cada assinatura) e no "até" do
   plano em OAuth.
5. Acessibilidade:
   - campos do documento sem rótulo do remetente lidos pelo nome interno em inglês ("text", "number", "company",
     "title");
   - o link de reenviar e os links ao lado dele com cerca de 20 px de altura no celular;
   - o envio de arquivo por rótulo com o campo `sr-only` (Verificar, Carregar assinatura) sem foco visível pelo teclado
     e, em Verificar, sem `relative` no rótulo (o `sr-only` podia alargar a página);
   - o erro do celular na confirmação do código sem `role="alert"`; a linha tracejada do quadro de assinatura e o
     separador do `FocusLayout` lidos como conteúdo.

**Correções**

- Kit: `UiCodeInput` e `UiResendButton` (novos), `composables/useCountdown.ts` (novo) e o `icon` no `UiAlert` (o ícone do
  canal no lugar do da situação, sem preencher; o ícone agora `aria-hidden`).
- As 7 cópias do código e do reenviar trocadas (`LoginCode`, `PasswordCode`, `VerifyPhone`, `Signup`, `GoogleConfirm` e
  as duas da assinatura), com "Enviando…" durante o envio em todas e 44 px de toque (os links ao lado também); as 4
  caixas de destaque → `UiAlert accent` com o `icon`; `Components/Auth/OrDivider.vue` nos 3 divisores.
- Câmeras: `CaptureCard`, `DocTypeChoice` e `CaptureTips` no documento pessoal e na selfie, com o mesmo markup, os mesmos
  ids e textos (nada da moldura nem das mensagens mudou).
- Assinatura: o assunto do documento no cabeçalho em todas as situações (com a dica quando cortado); a frase do termo
  só na barra quando ela está à vista; os downloads numa lista só (o assinado em destaque, linhas de 56 px); rótulos dos
  campos em português; Recusar com `UiTooltip` ("Escreva o motivo para recusar.") e a ajuda do Motivo; o nome do app no
  rodapé.
- Recuperação de senha com os botões do celular sempre ativos (o servidor valida o e-mail) e o carregamento no botão
  escolhido; Entrar com o foco na senha quando o e-mail já vem preenchido.
- Cadastro com os títulos em 24/32 no celular e 32/40 do `sm`; a pílula da ilustração → `UiBadge success`.
- `SignatureAdopt`: raio 8, borda `ink-500` no quadro, Limpar pelo `UiButton ghost sm`, o envio da imagem com o realce
  ao passar o mouse de Verificar.
- `formatDateTime` em Verificar e em OAuth; ícones das permissões em `ink-700`, sem a margem; `relative` no envio de
  Verificar; o halo do foco no rótulo do envio de arquivo pelo `app.css` (uma regra só, sem `focus:` nos componentes);
  `role="alert"` no erro do celular; `aria-hidden` na linha tracejada e no separador.
- Documentação: `docs/design-system.md` e `docs/interface/componentes-e-design-system.md` com o
  código de 6 dígitos e o `icon` do `UiAlert`; a vitrine (`Pages/Dev/Ui.vue`) com o `UiAlert` com ícone, o
  `UiCodeInput` e o `UiResendButton`.

**Verificações executadas**: `vue-tsc --noEmit`, `eslint resources/js`, `vite build` e `php artisan test` (783
passando, 1 ignorado), todos passando; `vendor/bin/pint --test` e `sanitize-evidence --check` na conclusão. Nenhum
arquivo PHP, rota, prop do Inertia, permissão, texto jurídico nem regra de negócio mudou.

**Para decidir**

- **Moldura dos passos antes do documento**: o código de acesso e o código pelo celular da assinatura, o `CaptureCard`
  das câmeras e o cartão do `AuthLayout` repetem a mesma caixa (`rounded-lg border p-6 sm:p-8`, ícone de 32, título de
  20). Um `UiStepCard` juntaria os três, mas os portões da assinatura ficam sob o cabeçalho escuro e o `AuthLayout` tem o
  logotipo em cima: escolher o padrão antes.
- **Botão "Iniciar/Próximo"**: a seta fixa à esquerda (`clip-path`, `bg-brand-900`, a 120 px do topo) dos envelopes
  antigos com campos fica sobre o documento no celular. Levá-la para a barra de baixo, como o Assinar, mudaria o fluxo
  dos envelopes com campos.
- **Veredito de Verificar**: a caixa de "Contrato final registrado e íntegro" é um `UiAlert` escrito à mão, com o escudo
  de 24 que o design system pede para o resultado da verificação (o `UiAlert` usa 20). Um `size` no `UiAlert` ou manter a
  exceção.
- **"Guardar e fechar"** no `FocusLayout` (Preparar): no Brasil o mais comum é "Salvar e fechar", mas o nome está nos
  artigos da central de ajuda (no site: `envelopes/criar-envelope` e os de modelos); trocar pede atualizar os
  artigos junto.
- **Campos do documento em 9–10 px**: os rótulos "Assinar"/"Rubricar" dentro do PDF seguem a escala da página (mínimo de
  9 px); aumentar muda a posição sobre o documento.
