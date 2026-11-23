# Envelopes: Preparar, envio, assinatura e correção (`envelopes.send`)

O fluxo de envio e de assinatura: a tela Preparar (documentos, destinatários, forma de envio e de autenticação), o envio,
a página de assinatura, a correção com assinaturas, os modelos, o envio em massa e os links curtos. A trilha de
assinaturas, os downloads e as provas ficam em [provas-do-envelope.md](provas-do-envelope.md); o documento pessoal e a
selfie, em [auth-document.md](auth-document.md) e [auth-selfie.md](auth-selfie.md).

## Pontos de entrada

- **Funcionalidade** `envelopes.send` (de base, `FeatureManager::BASE`): o portão `send` (`AppServiceProvider`) exige o
  perfil que envia (`User::canSend`: administrador, remetente ou Superadmin) e a funcionalidade. As telas escondem o
  envio do Visualizador e de quem está sem a funcionalidade (`has('envelopes.send')` no Início, Envelopes, Modelos e Contatos).
- **Rotas web** (`routes/web.php`): `envelopes.store` (rascunho, com arquivos soltos no Início ou com um contato),
  `envelopes.prepare` (tela Preparar), `envelopes.update` (salvar; `send` salva e envia; `close` guarda ou descarta o
  rascunho vazio), `envelopes.send`, `envelopes.resend`, `envelopes.void`, `envelopes.correct`,
  `envelopes.correct.cancel`, `envelopes.recipients.remind`, `envelopes.recipients.link`, `envelopes.sign-now`,
  `envelopes.duplicate`, `documents.store|reorder|destroy`.
- **API v1** `POST /api/v1/envelopes` (com `send`) e `POST /api/v1/envelopes/{id}/send` (`EnvelopeApiController`);
  **app do iPhone** `POST /api/app/envelopes/{id}/send` (`Mobile\EnvelopeController`).
- **Telas**: `Pages/Envelopes/Prepare.vue`, `Show.vue` e `Index.vue`; o "Assinar" também no `Home.vue`.
- **Serviços**: `EnvelopeService` (rascunho, documentos, destinatários, `sendErrors`, `send`, `activateRoutingOrder`,
  reenvio, lembrete, correção, anulação, cópia), `BulkSend` e o job `SendEnvelopeBatch` (envio em massa),
  `ContactBook::remember` (agenda depois do envio), `Notifier::invitation` (convites).

## Regras importantes

- Só o remetente e os administradores da conta alteram, enviam, corrigem ou anulam (`authorizeManage`); ver, copiar e
  baixar seguem a visibilidade da lista (`Envelope::visibleTo`). O isolamento entre contas vem do tenant
  (`BelongsToAccount`), e os contatos e destinatários informados são sempre conferidos na conta ou no envelope.
- O envio confere tudo antes (`sendErrors`) e conta no limite do mês (a correção não conta de novo). A troca para
  "enviado" é atômica e fica na mesma transação da gravação: o mesmo envelope sai uma vez só, sem trilha nem webhook
  `envelope.sent` em dobro (23/11/2026).
- **Assinar** (página do envelope, lista, Início e iPhone) só com o envelope em curso (`sent`/`delivered`) e na vez da
  pessoa: anulado, expirado, recusado ou em correção, o destinatário continua "Enviado", mas o botão não aparece e o
  `envelopes.sign-now` volta com o aviso, sem emitir de novo o link para compartilhar já revogado (23/11/2026).

## Modelos

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Modelos são `envelopes` com `is_template = true` (reusa a tela Preparar). Destinatário de modelo usa `role_name`.

## Envio sem campos, formas de autenticação e CPF

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Envio sem campos: Preparar tem "Forma de envio" e "Forma de autenticação" lado a lado e o botão do topo "Enviar para assinatura" salva e envia (`update` com `send`; quem envia e tem a primeira vez de assinar, por "Sou o único signatário" ou **Incluir-me**, segue direto para a página de assinatura pelo link para compartilhar; fechar um rascunho em que nada foi feito apaga-o, sem "Rascunho salvo"; soltar o arquivo no Início cria o envelope já com ele, `envelopes.store` com `files`, mesma regra de `App\Support\DocumentUploads`); a tela de campos saiu do fluxo (`envelopes.editor` só redireciona; os campos de envelopes antigos e da API ficam no `EnvelopeService::syncFields`, e a rota web `envelopes.fields` saiu em 18/11/2026). Forma de autenticação em `recipients.auth_method` (`link` link pessoal, só o acesso pelo link + "Confirmar e assinar" | `signature` manuscrita só desenhada | `email` token de 6 dígitos por e-mail na hora de assinar, `EmailCodes`/`email_codes`, enviado na hora por `Notifier::signingCode`, só com forma de envio e-mail | `sms`/`whatsapp` token de 6 dígitos na hora de assinar, ação `signing_code` | `document` frente e verso pela câmera | `selfie` selfie com documento pela câmera frontal: oval do rosto e retângulo do documento ao lado, orientação ao vivo pelo detector pico (`resources/js/lib/faceDetect.ts`/`selfieCapture.ts` e, no servidor, `App\Services\Identity\FaceDetector`, mesma cascata `resources/identity/facefinder.bin`), foto em `identity_documents` com `side = selfie`, chave `auth_selfie`, detalhes em `docs/modulos/auth-selfie.md`); null = destinatário antigo/API sem `auth_method`, que exige campo de assinatura. CPF ou CNPJ antes de assinar: `recipients.require_tax_id` (por signatário, marcado em Preparar; na API padrão desligado; nulo = não pergunta) e `tax_id` (sem pontuação; `App\Support\TaxId` e `resources/js/lib/taxId.ts`, com o CNPJ alfanumérico), janela `TaxIdDialog` antes da forma de autenticação, número completo na trilha e mascarado no log.

## Documento pessoal (resumo)

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Documento pessoal: câmera só pela página (`resources/js/lib/idCapture.ts`, getUserMedia, nunca `<input type="file">`); desde 16/11/2026 o servidor aceita qualquer foto da frente e do verso (sem OCR, qualidade, lado nem foto repetida: o reconhecimento recusava o verso da CNH), com a tela, a moldura e as mensagens ("Frente reconhecida", "Documento reconhecido") iguais de propósito (decisão de produto: não volte o reconhecimento nem mude a tela sem nova decisão), e o OCR local Tesseract da imagem Docker (`App\Services\Identity`) fica só como extra na selfie; fotos cifradas em `identity_documents`, vistas pelo remetente/admin (cada visualização na trilha) e anexadas à página Anexos da trilha, como na Clicksign. Detalhes: `docs/modulos/auth-document.md`.

## Papel, testemunha, rubrica, documentos pedidos, correção e envio em massa

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Papel, testemunha, rubrica, documentos pedidos, correção em andamento e envio em massa (15/11/2026, itens 1.1–1.4 e 1.6 de `docs/estrategia-concorrencia.md`): **papel** em `recipients.sign_as` (até 3 códigos de `Recipient::SIGN_AS`, os mesmos da Clicksign; "Outro" com `sign_as_label`; aprovar, homologar e acusar recebimento vão sozinhos e trocam o verbo da página, do convite e da trilha por `signKind`/`signedSentence`), e testemunha sempre informa o CPF (`requiresTaxId`). **Rubrica** em `recipients.initials`: confirmada na mesma janela da assinatura ("Rubricar e assinar", `SigningService::finish` com `initials`, `initialed_at`; nunca um passo à parte nem sozinha), e o `PdfService::initials` desenha as iniciais e a data (fuso de quem enviou) no canto inferior direito de cada página, ao lado do selo em linha. **Documentos pedidos** em `recipients.attachment_requests` (até 10, ids estáveis por `SignerAttachments::normalize`; funcionalidade `signer_attachments`): PDF, JPG ou PNG de até 10 MB, 5 por pedido, fotos sem EXIF (`ImageMetadata::strip`), cifrados em `recipient_attachments`; os obrigatórios antes de assinar, numa janela que abre ao assinar (`SignerRequests`) e segue para a assinatura; só o remetente e os administradores abrem, nunca no "acessar como", cada abertura no histórico; a trilha lista nome e SHA-256 em "Documentos enviados pelos participantes". **Correção com assinaturas**: quem já assinou fica como está (o servidor ignora, Preparar trava), os documentos não mudam (`assertDocumentsEditable`), ninguém pendente fica antes da ordem de quem assinou, cada mudança vai ao histórico (`correction_started`, `recipient_corrected`, `recipient_added`, `recipient_removed`, `envelope_corrected`), **Corrigir** pede confirmação e **Desistir da correção** volta o envelope a ficar em curso enquanto nada foi mudado (`EnvelopeService::canCancelCorrection`, `correction_canceled`) e reenviar as correções não conta de novo no limite do mês. **Envio em massa** (`bulk_send`, que depende de `templates` por `FeatureManager::REQUIRES`; menu Modelos › Envios em massa): planilha CSV de exemplo com as colunas das funções do modelo, lida por `BulkSend` (Excel em português: ponto e vírgula e Windows-1252; até 500 linhas e 2 MB; conferência linha a linha sem enviar, guardada 30 min), lote em `envelope_batches`/`envelope_batch_rows`, um envelope por linha pela fila (`SendEnvelopeBatch`, blocos de 15 sob trava; `envelopes.batch_id` e o filtro `?lote=`), limite do plano conferido antes e durante, aviso `envelope.batch_done`, cancelar e anular os em curso (`VoidEnvelopeBatch`, blocos de 100).

## Coordenadas de campos

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Coordenadas de campos (envelopes antigos e API): pontos PDF, origem superior esquerda (mesma convenção do pdf.js escala 1).

## Links curtos da assinatura

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Links curtos da assinatura: domínio próprio `ods.li` (`SHORT_DOMAIN`, `routes/short.php`, só redireciona para o app), montados por `App\Support\ShortLink` (nunca encurtador de terceiros nem Sqids). Link pessoal = o próprio token aleatório de 11 caracteres (`Recipient::TOKEN_LENGTH`, 65 bits; guardado só como hash) em `ods.li/{token}`; o link para compartilhar (**Copiar link de assinatura** na página do envelope e o "Assinar" do app e do iPhone) é `Recipient::shareToken`: sempre o mesmo enquanto vale (HMAC da chave do app com `share_nonce`, só o hash em `share_token_hash`, até o prazo do envelope), ao lado do link do convite, que continua valendo, e revogado com ele (`token_hash` nulo), saindo diferente depois; cada cópia fica na trilha (`link_shared`); verificação = `ods.li/v/{código}` (60 bits iniciais do `final_sha256` em base62, resolvido em `VerifyController`). SMS e certificado usam o curto; e-mail segue em `APP_URL/assinar/`; os modelos aprovados do WhatsApp seguem em `APP_URL/s/{{1}}`. Detalhes: `docs/instalacao.md`.

## Integridade

### Revisão de 23/11/2026 10:19 — íntegro

Revisados: rotas web, da API v1 e do app do iPhone ligadas ao envio; `EnvelopeController` (lista, criação, Preparar,
salvar e enviar, enviar, reenviar, anular, corrigir, desistir da correção, lembrar, link para compartilhar, assinar
agora, cópia, exclusão), `DocumentController`, `EnvelopeService` (rascunho, destinatários, conferência e envio, vez da
ordem, reenvio, correção, anulação, cópia, limite do mês), `Recipient`/`Envelope`, `BulkSend`/`SendEnvelopeBatch`,
`ProcessEnvelopeSchedules` e as telas `Prepare.vue`, `Show.vue` e `Index.vue`. Autorização (remetente ou administrador;
portão `send` com o perfil e a funcionalidade), isolamento entre contas (tenant no route model binding; contatos e
destinatários conferidos na conta e no envelope) e validação de entrada estavam corretos, com exceção dos achados abaixo.

Achados e correções:

1. **"Assinar" em envelope que não aceita mais assinatura (média, corrigido).** A anulação e a expiração revogam o link,
   mas o destinatário continua "Enviado". A página do envelope (`can.sign_now`) e o `envelopes.sign-now` olhavam só o
   destinatário: o botão aparecia em envelopes anulados, expirados, recusados e em correção. Na correção, o botão
   tomava o lugar de "Continuar correção" para quem envia e também assina. E o `sign-now` voltava a emitir o link para
   compartilhar já revogado. Agora as duas telas exigem o envelope em curso (`sent`/`delivered`), como o app do iPhone
   (`pendingFor`) e o Início. O `sign-now` volta com o aviso, sem link, e a lista não oferece "Assinar" em correção
   (`Index.vue`).
2. **Envio em dobro (média, corrigido).** Dois pedidos ao mesmo tempo (clique duplo, nova tentativa pela API) passavam
   pela conferência da situação e registravam o envio duas vezes na trilha, com dois webhooks `envelope.sent`. Agora
   a troca para "enviado" em `EnvelopeService::send` é atômica (`UPDATE … WHERE status = <anterior>`) e fica na mesma
   transação da gravação. O segundo pedido recebe "Este envelope já foi enviado.".
3. **Ordem dos documentos com id que não é número (baixa, corrigido).** `documents.reorder` aceitava qualquer valor em
   `ids`, e no PostgreSQL um texto comparado à chave inteira dava erro 500. Agora `ids.*` precisa ser inteiro (422).
   Em Preparar, se a nova ordem não for salva, a lista volta à ordem anterior e mostra o erro (antes, a tela mostrava
   uma ordem que não estava salva e a falha passava em silêncio).
4. **Código morto (baixa, corrigido).** A permissão de envio era conferida duas vezes em `EnvelopeController::update`.
   A segunda conferência saiu e o bloco de envio passou a usar a variável `$send`.

Testes: `tests/Feature/EnvelopeSendIntegrityTest.php` cobre o "Assinar" em correção, depois da anulação e depois da
expiração (sem botão e sem link emitido de novo), o envio único com um segundo pedido sobre o rascunho já lido e a
validação e a autorização da ordem dos documentos.

Verificações executadas: `php artisan test` (suíte completa), `vendor/bin/pint --test`, `npx vue-tsc --noEmit`,
`npx eslint resources/js` e `vite build`, todas passando.

Status: **íntegro**.
