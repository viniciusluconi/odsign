# Selo eletrônico ICP-Brasil do ODSign

Assinatura digital ICP-Brasil da **empresa operadora** sobre o **documento assinado** (documento + trilha de
assinaturas, aplicada na conclusão, antes do SHA-256) e selo sobre o **comprovante de conclusão** (na fila). Integração
global (tipo `icp_seal`), exclusiva do Superadmin: Superadmin › Integrações › Selo ICP-Brasil. Os participantes
continuam assinando eletronicamente: nenhum deles usa o próprio certificado ICP-Brasil.

## Certificado aceito
Certificado ICP-Brasil de pessoa jurídica **com a chave em software**, do CNPJ da operadora, em arquivo `.pfx`/`.p12`
com senha: **selo eletrônico em software (SE-S)** (Resolução CG ICP-Brasil nº 211/2024, DOC-ICP-04) ou **e-CNPJ A1**.
A Resolução 211 criou o selo eletrônico para substituir o e-CNPJ, mas o A1 segue válido na transição; o perfil aceito
fica gravado no certificado (`profile` = `SE-S` ou `e-CNPJ A1`) e aparece na tela e no histórico. Conferências
(`SealCredentialValidator`), todas exibidas na tela:

| Conferência | Regra |
|---|---|
| Senha | abre o PKCS#12 (extensão do PHP; arquivos com RC2/3DES pelo `openssl pkcs12 -legacy`, senha por variável de ambiente, nada no disco) |
| Chave privada | o arquivo contém a chave e ela corresponde ao certificado |
| CNPJ | `serialNumber` do DN (perfil de selo) ou otherName `2.16.76.1.3.3` = CNPJ salvo em "CNPJ da operadora" |
| Vigência | `notBefore ≤ agora ≤ notAfter` (SE-S e A1 valem no máximo 1 ano: a tela avisa a 30 dias do fim) |
| Perfil (SE-S ou e-CNPJ A1) | `certificatePolicies`: `2.16.76.1.2.201.*` = SE-S e `2.16.76.1.2.1.*` = A1 com CNPJ (e-CNPJ A1) são aceitos. `2.16.76.1.2.202.*` = SE-H e `2.16.76.1.2.2–4.*` = A2–A4 guardam a chave em hardware (HSM, token, cartão), que não sai para um `.pfx`: recusados. A1 sem CNPJ e outras políticas: recusados |
| Uso da chave | digitalSignature ou nonRepudiation |
| Cadeia | até uma raiz oficial em `resources/certs/icp-brasil` (v4, v5, v6, v7, v10, v11, v12, v13 — os selos atuais encadeiam na v12; o e-CNPJ A1 da RFB, na v5); intermediárias ausentes do PFX são buscadas pelo AIA |
| Revogação | LCR de cada nível (folha e ACs), `openssl verify -crl_check_all`; LCR inacessível ou vencida = recusa ("não confirmada") |

Ao **substituir**, o novo certificado passa por todas as conferências e sela um PDF de teste antes de trocar o ativo;
se falhar, o atual continua valendo. Substituir/remover apaga o PFX e a senha do registro antigo (fica só o
histórico público) e **só afeta selagens novas**. Remover desliga a integração. Enviar um certificado não liga a
integração: com ela desligada, a mensagem de sucesso pede para ativá-la. Uma falha inesperada no envio (arquivo com
estrutura estranha, disco, banco) responde "Não foi possível validar este arquivo", sem erro 500 nem detalhes; o log
recebe só o tipo do erro. Com um certificado ativo, o "CNPJ da operadora" não pode ser trocado nem apagado.
Envio: `POST /superadmin/integracoes/selo/certificado` (permissão `superadmin:integrations`, 10/min, até 256 KB,
`.pfx`/`.p12`, senha até 256 caracteres).

## Proteção do arquivo e da senha
- `seal_certificates.pfx_ciphertext`/`password_ciphertext` cifrados (AES-256-GCM) com a chave do cofre do selo:
  `SEAL_VAULT_KEY` (32 bytes base64) ou, sem ela, HKDF da `APP_KEY` com contexto próprio — o `Crypt` genérico do app
  não abre esses valores. Só `SealVault::open` decifra, no processo que sela ou testa.
- Colunas em `$hidden`; a tela mostra só "Senha: Configurada"; a senha nunca volta ao formulário (nem mascarada);
  `SealCredential` não é serializável e oculta a chave em dumps; jobs levam só o ID da prova.
- PFX e senha marcados com `#[\SensitiveParameter]` em toda a cadeia (`SealService::install`,
  `SealCredentialValidator::validate`, `Pkcs12Reader::read`, `SealVault::protect`): não aparecem em rastros de exceção.
- `activity_log` registra o superadmin responsável (`seal_certificate_installed|replaced|removed`) com os metadados
  públicos (razão social, CNPJ, emissor, série, impressão SHA-256, validade, perfil).

## Assinatura do documento assinado (na conclusão)
1. `CompletionService::render`: com `SealService::documentSeal()` (integração ativa, certificado com PFX e senha no
   cofre e dentro da validade), `PdfService::renderFinal($envelope, $completedAt, $icp)` gera o documento com a trilha
   já citando a assinatura e `SealService::sealDocument` aplica o PAdES com o certificado da operadora: mesma
   atualização incremental, perfil e política do comprovante (PA_PAdES_AD_RB v1.3), motivo "Assinatura digital
   ICP-Brasil do documento assinado do envelope {ID}", credencial aberta por `freshCredential` (cofre, vigência,
   cadeia e LCR) e resultado conferido pelo `PadesVerifier` (válido e com a impressão do certificado ativo).
2. É a **última operação antes do SHA-256**: `final_sha256`, o carimbo FreeTSA e a verificação pública cobrem o arquivo
   já assinado, e o leitor de PDF ou o VALIDAR do ITI (validar.iti.gov.br) mostram a assinatura da operadora no
   documento.
3. Trilha: o bloco de validade diz "Documento assinado digitalmente com certificado ICP-Brasil." e "Assinatura digital de
   {razão social} (CNPJ …), certificado emitido por {AC}, aplicada a este PDF como última operação: confira no leitor de
   PDF ou em validar.iti.gov.br.", seguido de como conferir e da nota "As assinaturas dos participantes são eletrônicas
   … (Lei 14.063/2020, MP 2.200-2/2001 art. 10 § 2º); a assinatura digital ICP-Brasil identifica quem emitiu este
   arquivo e garante a sua integridade. Nenhum participante assinou com o próprio certificado ICP-Brasil.". No
   comprovante, o mesmo bloco abre com "Comprovante selado digitalmente com certificado ICP-Brasil." e a prova
   "Contrato final" registra que o documento foi assinado na conclusão, antes do SHA-256.
4. Auditoria: o evento `completed` leva `icp: true` no `meta`, e `document_sealed` ("Documento assinado com certificado
   ICP-Brasil") registra a razão social e o CNPJ ("— credencial de desenvolvimento" com a `DevPki`).
5. **Falha passageira** (LCR ou emissor fora do ar, a janela em que a AC já devia ter publicado a LCR nova): a conclusão espera
   e tenta de novo pela fila (30 s, 2 min e 10 min; `CompleteEnvelope`), com quem assinou vendo "Finalizando o documento…".
   **Falha que fica** (cofre, certificado vencido, cadeia, verificação) ou a passageira que não passou nas quatro tentativas: o
   envelope conclui **sem** a assinatura, a equipe recebe o aviso "O selo do documento de um envelope falhou" no sino
   (`PlatformAlerts::documentNotSealed`, junto com as provas que falharam) e o log registra "Documento assinado concluído sem a
   assinatura ICP-Brasil da operadora.", com o documento gerado de novo sem a menção: o bloco de validade diz só "Documento assinado eletronicamente com validade jurídica". Não há nova
   tentativa depois (o SHA-256 do documento é fixado na conclusão); o comprovante segue para a selagem na fila,
   independente.

As ACs intermediárias conferidas na instalação ficam em `seal_certificates.chain_pem` e entram na cadeia de cada selagem
(22/12/2026): um certificado exportado sem elas não depende de o repositório da AC responder na hora da conclusão.

## Selagem do comprovante
1. Na conclusão, com a integração ativa e um certificado válido, a prova `seal` fica pendente; `SealCompletionCertificate`
   (fila, depois do carimbo) roda `SealService::sealEnvelope`.
2. Reconfere vigência, cadeia e LCR (cache de até 60 min, nunca depois da hora em que a LCR vence; a vencida é baixada de novo; com a AC fora do ar, vale a última baixada, até o vencimento dela, e uma resposta que não é LCR não a substitui),
   gera o comprovante (`PdfService::certificate`: o layout da
   trilha de assinaturas, `resources/views/pdf/certificate.blade.php` no modo `certificate`, com ID do envelope, SHA-256
   do contrato final, assinaturas, método de cada participante, log, anexos e as provas de integridade com o estado real
   do carimbo FreeTSA naquele momento) e aplica o selo **como última operação**: atualização incremental do PDF (bytes originais intactos), selo
   invisível com aparência vazia, DocMDP P=2 em `/Reference`, `SubFilter /ETSI.CAdES.detached`, CMS SHA-256 com
   `content-type`, `message-digest`, `signing-certificate-v2` e `signature-policy-identifier` da
   **PA_PAdES_AD_RB v1.3** (OID `2.16.76.1.7.1.11.1.3`, hash interno lido de
   `resources/certs/icp-brasil-policies/PA_PAdES_AD_RB_v1_3.der`), sem `signing-time` (hora em `/M`).
   `SEAL_SIGNATURE_POLICY=` (vazio) volta ao PAdES baseline B-B sem política.
3. `PadesVerifier` confere o arquivo resultante (integridade, cobertura do arquivo inteiro, perfil, cadeia e a impressão
   do certificado ativo) antes de publicá-lo em `comprovante-selado-{sha16}.pdf`; `envelopes.certificate_path` passa
   a apontar para ele (o sem selo continua guardado em `meta.unsealed_path`).
4. Carimbo e selo são independentes: o comprovante pode ser selado com o carimbo pendente; quando o carimbo chega,
   os bytes do comprovante selado não mudam (a verificação mostra o carimbo atualizado). Falha passageira (AC ou LCR fora
   do ar, LCR vencida que a AC ainda não trocou, disco) = pendente com novas tentativas (30 s, 2, 10, 30 e 60 min);
   revogado/expirado/sem certificado = falha
   com motivo e **Reprocessar** (também numa pendente à espera da próxima tentativa: roda na hora, sem esperar o
   atraso; `ProofManager::retry`, revisão da FreeTSA de 11/11/2026).

## Verificação pública (`verificar.odsign.com.br`)
Com o arquivo enviado (`POST /` no subdomínio da verificação, até 25 MB, **20 por minuto por IP**), o documento assinado é reconhecido pelo
SHA-256 (e o carimbo FreeTSA conferido de novo sobre ele); a assinatura ICP-Brasil dele não é refeita na página (confira
no leitor de PDF ou no VALIDAR do ITI). Um PDF com `/ByteRange` que não seja o contrato final (o comprovante selado)
passa pelo `PadesVerifier` sobre os bytes recebidos: integridade, cobertura do arquivo inteiro, perfil
e cadeia na data declarada do selo. A cadeia é montada **só com os certificados do próprio CMS** (até
`PadesVerifier::MAX_POOL` = 16), sem buscar intermediárias pelo AIA: os endereços viriam de um certificado escolhido
por quem enviou o arquivo (requisição a endereços internos, SSRF). O selo do ODSign já leva as intermediárias, então
os comprovantes emitidos verificam sem rede. A página pública não mostra motivos técnicos de falha das provas.

## Marca ICP-Brasil nos PDFs
Opção "Mostrar a marca ICP-Brasil nos PDFs assinados com o certificado" (Superadmin › Integrações › Selo ICP-Brasil;
credencial `icp_brand`, `SealService::showBrand()`), **desligada por padrão**. Ligada, a logo oficial vertical
(`resources/brand/icp-brasil/icp-brasil-vertical-positiva.svg`, sem alterações; ver o README da pasta) aparece no quadro
"Certificação e validade jurídica" da trilha só quando a assinatura ICP-Brasil foi aplicada (no documento assinado, conforme a opção no momento
da conclusão: o PDF fica como foi gerado; no comprovante, conforme a opção ao gerá-lo) e **nunca** com credencial de
desenvolvimento. O uso da marca exige autorização expressa do ITI (Resolução CG ICP-Brasil nº 82/2010, art. 4º, § 2º):
ligue a opção só com essa autorização. Desligada, o bloco mostra o símbolo do ODSign.

## Testar selo
O botão sela um PDF de exemplo com o certificado ativo (cadeia e LCR conferidas agora), verifica e guarda o arquivo
para download ("PDF do último teste"), para abrir no leitor de PDF ou no VALIDAR do ITI. Os documentos assinados de
envelopes concluídos com o selo ativo também podem ser conferidos assim.

## Credencial de desenvolvimento (sem certificado real)
`php artisan seal:dev-credential` (recusado em produção) gera uma PKI **fictícia** (`DevPki`: raiz, AC, selo com
política `2.999.76.1.2.1` do arco "example", e-CNPJ A1 com política `2.16.76.1.2.1.999`, TSA e LCRs) identificada
como "DESENVOLVIMENTO — FICTÍCIO".
A raiz de desenvolvimento só é âncora com `APP_ENV` diferente de `production`; o comprovante e a verificação mostram
"credencial de desenvolvimento, sem validade jurídica".

**Depende do upload pelo superadmin em produção:** reconhecimento do perfil real (SE-S `2.16.76.1.2.201.n` ou e-CNPJ
A1 `2.16.76.1.2.1.n` da AC emissora), CNPJ real da operadora, cadeia até a AC Raiz oficial (v12 para SE-S, v5 para
o e-CNPJ da RFB) com as intermediárias reais (AIA), consulta às LCRs reais da AC e o resultado "Aprovado" no VALIDAR
do ITI com a política AD-RB v1.3.

## Testes
`tests/Feature/Proofs/*`: senha incorreta (moderno e legado), e-CNPJ A1 aceito, SE-H, A3, A1 sem CNPJ e política
desconhecida recusados, cadeia fora da ICP-Brasil, CNPJ diferente,
revogado, LCR fora do ar, substituição validada antes da troca, remoção, segredos fora de tela/log/auditoria,
Testar selo, selo verificado pelo `openssl cms -verify`, alteração e acréscimo detectados, falha inesperada no envio,
aviso de integração desligada, CNPJ travado com certificado ativo, verificação pública sem AIA e com limite por IP,
selo vencido/removido com motivo e Reprocessar, isolamento dos downloads do comprovante selado. Tudo com a PKI
fictícia `DevPki` e `Http::fake` (LCR, AIA e TSA simuladas); nenhum certificado real nem LCR real.

## Pontos de entrada
- Serviços: `App\Services\Proofs\SealService` (enabled, showBrand, documentSeal, sealDocument, operatorCnpj, install,
  remove, test, sealEnvelope), `CompletionService::render` (assinatura do documento na conclusão),
  `App\Services\Proofs\Seal\*` (`SealVault`, `Pkcs12Reader`, `SealCredential`, `SealCredentialValidator`,
  `CertificateInspector`, `ChainValidator`, `SealPolicies`, `PdfStructure`, `PadesSigner`, `PadesVerifier`, `DevPki`,
  `SealValidationException`), `ProofManager`, `ProofPackage`, `OpenSsl`.
- Fila: `App\Jobs\SealCompletionCertificate` (único por prova, só o ID; `Concerns\ProcessesProof`), `proofs:sweep`.
- Rotas (Superadmin, `superadmin:integrations`): `PUT /superadmin/integracoes/icp_seal` (CNPJ, ativar),
  `POST /superadmin/integracoes/icp_seal/testar`, `POST|DELETE /superadmin/integracoes/selo/certificado`,
  `GET /superadmin/integracoes/selo/teste.pdf`. Uso: o comprovante selado vai na **Trilha completa (.zip)** (`package`,
  na janela **Baixar arquivos** e na tela do signatário) e em **Baixar comprovante** (janela do histórico, `certificate`):
  `GET /envelopes/{id}/baixar/{certificate|package}` (o antigo `combined` vira ZIP quando há prova emitida),
  `POST /envelopes/{id}/provas/seal/reprocessar`, `GET /assinar/{token}/baixar/{kind}`,
  `GET /api/v1/envelopes/{id}/documents/{kind}`, `verificar.odsign.com.br` (`verify.show`/`verify.check`).
- Telas: Superadmin › Integrações › Selo ICP-Brasil (`Superadmin/Integrations.vue`,
  `Components/Superadmin/Proofs/SealCertificatePanel.vue`), página do envelope (`ProofStatus`), verificação pública
  (`Verify.vue`), comprovante (`resources/views/pdf/certificate.blade.php`).

## Integridade

### Revisão de 11/11/2026 12:24 — status: ÍNTEGRO
Conferido: PFX e senha só pelo `SealVault` (AES-256-GCM com chave própria; `Crypt` do app não abre), fora de props,
JSON, auditoria (`activity_log` só com metadados públicos), fila (job leva o ID) e mensagens (senha errada responde só
"Senha incorreta", sem dados do certificado); arquivo enviado lido em memória e descartado; validação completa antes de
aceitar (senha, chave correspondente, CNPJ, vigência, perfil SE-S/e-CNPJ A1, uso da chave, cadeia oficial, LCR de cada
nível; SE-H, A2–A4, A1 sem CNPJ e política desconhecida recusados; raiz e política de desenvolvimento ignoradas em
produção); PAdES com ByteRange `[0 a b c]` cobrindo tudo menos o `<…>` de `/Contents`, atualização incremental,
`content-type`, `message-digest`, `signing-certificate-v2` e `sigPolicyId` da AD-RB v1.3 com hash interno conferido,
arquivo verificado antes de publicar; `subject_sha256 = final_sha256` conferido antes de selar e o publicado em
`certificate_path` é o mesmo do download; prova emitida nunca regravada; rotas do Superadmin com
`superadmin:integrations`, upload com limite e throttle; downloads e Reprocessar isolados por tenant e permissão.

Achados e correções:
1. **Alta — SSRF pela verificação pública** (corrigido). `POST /verificar` (sem login) passava qualquer PDF assinado
   ao `PadesVerifier`, que montava a cadeia buscando pelo AIA as intermediárias ausentes: o servidor fazia requisições
   GET a endereços escolhidos por quem criou o certificado do arquivo (inclusive rede interna), sem limite de
   envios. `ChainValidator::validate` ganhou `$fetchIssuers`; o verificador monta a cadeia só com os certificados do
   CMS (até 16) e a rota ficou com `throttle:20,1`.
2. **Média — falha inesperada no envio do certificado virava erro 500** (corrigido). Só `SealValidationException` era
   tratada; um arquivo com estrutura inesperada, o disco ou o banco davam 500, e o `$pfx` não estava marcado como
   `#[\SensitiveParameter]` em `install`/`validate`/`read` (os bytes podiam ir ao rastro da exceção). Agora o envio
   responde com erro claro (o atual continua ativo), o log recebe só o tipo do erro (sem o INSERT com os segredos
   cifrados) e o PFX está marcado como sensível em toda a cadeia.
3. **Baixa — "validado e ativo para as próximas selagens" com a integração desligada** (corrigido): depois de
   Remover (que desliga o selo), enviar outro certificado não religa a integração, mas a mensagem dizia o contrário.
   Agora ela pede para ativar a integração quando está desligada.
4. **Baixa — CNPJ da operadora podia ser apagado com um certificado ativo** (corrigido): só a troca por outro CNPJ
   era barrada. Agora apagar também é recusado (vazio = `SEAL_OPERATOR_CNPJ` do `.env`, como em `operatorCnpj`).
5. **Baixa — teste frágil fora do selo** (corrigido, só o teste): `AuthMethodTest::test_send_errors_for_token_without_phone_and_unavailable_methods`
   falhava em servidor com Tesseract instalado, porque a disponibilidade fica 10 min em cache antes do `Process::fake`.
   O teste agora limpa `identity.tesseract.available`.
6. Observações (sem mudança): na verificação pública de arquivos de terceiros a cadeia é conferida na data declarada
   em `/M` (o selo não tem carimbo próprio); para os comprovantes do ODSign vale a correspondência com o SHA-256
   registrado. O LEIA-ME do ZIP e o comprovante sem selo mostram o motivo da falha da prova (`last_error`, sem segredos).

Testes novos: `SealAndTimestampIntegrationTest::test_public_verification_never_fetches_issuer_addresses_from_the_uploaded_file`
(falhava antes: buscava `inter.crt` pelo AIA e validava a cadeia; também confere o 429),
`test_unexpected_failure_on_upload_is_a_clear_error_without_details`, `test_upload_message_tells_when_the_seal_integration_is_still_off`,
`test_operator_cnpj_cannot_be_changed_or_cleared_while_a_certificate_is_active`;
`EnvelopeProofsTest::test_expired_or_removed_seal_fails_with_reason_and_can_be_reprocessed` (vencido = falha com
"expirou em", comprovante sem selo publicado, outra conta 404 em Reprocessar e nos downloads web/API, novo certificado
+ Reprocessar sela a mesma versão do contrato; removido com prova pendente = falha "desligada"; comprovantes já
selados intactos e válidos).

Verificações: `php artisan test` (321 aprovados, 1 ignorado: `FreeTsaLiveTest` sem `FREETSA_LIVE=1`),
`vendor/bin/pint --test`, `npx vue-tsc --noEmit`, `npx eslint resources/js`, `vite build`,
`node scripts/sanitize-evidence.mjs --check` — todas passando.
