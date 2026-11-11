# Selo eletrônico ICP-Brasil do ODSign

Selo eletrônico da **empresa operadora** sobre o comprovante de conclusão. Integração global (tipo `icp_seal`),
exclusiva do Superadmin: Superadmin › Integrações › Selo ICP-Brasil.

## Certificado aceito
Certificado de **selo eletrônico em software (SE-S)** da ICP-Brasil (Resolução CG ICP-Brasil nº 211/2024, DOC-ICP-04),
do CNPJ da operadora, em arquivo `.pfx`/`.p12` com senha. Conferências (`SealCredentialValidator`), todas exibidas
na tela:

| Conferência | Regra |
|---|---|
| Senha | abre o PKCS#12 (extensão do PHP; arquivos com RC2/3DES pelo `openssl pkcs12 -legacy`, senha por variável de ambiente, nada no disco) |
| Chave privada | o arquivo contém a chave e ela corresponde ao certificado |
| CNPJ | `serialNumber` do DN (perfil de selo) ou otherName `2.16.76.1.3.3` = CNPJ salvo em "CNPJ da operadora" |
| Vigência | `notBefore ≤ agora ≤ notAfter` (SE-S vale no máximo 1 ano: a tela avisa a 30 dias do fim) |
| Política SE-S | `certificatePolicies` com OID `2.16.76.1.2.201.*`. `2.16.76.1.2.202.*` = SE-H (chave em HSM, recusado). `2.16.76.1.2.1–4.*` = e-CNPJ comum: recusado com "o perfil exigido é de selo eletrônico" |
| Uso da chave | digitalSignature ou nonRepudiation |
| Cadeia | até uma raiz oficial em `resources/certs/icp-brasil` (v4, v5, v6, v7, v10, v11, v12, v13 — os selos atuais encadeiam na v12); intermediárias ausentes do PFX são buscadas pelo AIA |
| Revogação | LCR de cada nível (folha e ACs), `openssl verify -crl_check_all`; LCR inacessível = recusa ("não confirmada") |

Ao **substituir**, o novo certificado passa por todas as conferências e sela um PDF de teste antes de trocar o ativo;
se falhar, o atual continua valendo. Substituir/remover apaga o PFX e a senha do registro antigo (fica só o
histórico público) e **só afeta selagens novas**. Remover desliga a integração.

## Proteção do arquivo e da senha
- `seal_certificates.pfx_ciphertext`/`password_ciphertext` cifrados (AES-256-GCM) com a chave do cofre do selo:
  `SEAL_VAULT_KEY` (32 bytes base64) ou, sem ela, HKDF da `APP_KEY` com contexto próprio — o `Crypt` genérico do app
  não abre esses valores. Só `SealVault::open` decifra, no processo que sela ou testa.
- Colunas em `$hidden`; a tela mostra só "Senha: Configurada"; a senha nunca volta ao formulário (nem mascarada);
  `SealCredential` não é serializável e oculta a chave em dumps; jobs levam só o ID da prova.
- `activity_log` registra o superadmin responsável (`seal_certificate_installed|replaced|removed`) com os metadados
  públicos (razão social, CNPJ, emissor, série, impressão SHA-256, validade, perfil).

## Selagem do comprovante
1. Na conclusão, com a integração ativa e um certificado válido, a prova `seal` fica pendente; `SealCompletionCertificate`
   (fila, depois do carimbo) roda `SealService::sealEnvelope`.
2. Reconfere vigência, cadeia e LCR (cache de 60 min), gera o comprovante com ID do envelope, SHA-256 do contrato
   final, trilha de aceite por participante (método de cada um) e o estado real do carimbo FreeTSA naquele momento,
   e aplica o selo **como última operação**: atualização incremental do PDF (bytes originais intactos), selo
   invisível com aparência vazia, DocMDP P=2 em `/Reference`, `SubFilter /ETSI.CAdES.detached`, CMS SHA-256 com
   `content-type`, `message-digest`, `signing-certificate-v2` e `signature-policy-identifier` da
   **PA_PAdES_AD_RB v1.3** (OID `2.16.76.1.7.1.11.1.3`, hash interno lido de
   `resources/certs/icp-brasil-policies/PA_PAdES_AD_RB_v1_3.der`), sem `signing-time` (hora em `/M`).
   `SEAL_SIGNATURE_POLICY=` (vazio) volta ao PAdES baseline B-B sem política.
3. `PadesVerifier` confere o arquivo resultante (integridade, cobertura do arquivo inteiro, perfil, cadeia e a impressão
   do certificado ativo) antes de publicá-lo em `comprovante-selado-{sha16}.pdf`; `envelopes.certificate_path` passa
   a apontar para ele (o sem selo continua guardado em `meta.unsealed_path`).
4. Carimbo e selo são independentes: o comprovante pode ser selado com o carimbo pendente; quando o carimbo chega,
   os bytes do comprovante selado não mudam (a verificação mostra o carimbo atualizado). Falha passageira (LCR fora
   do ar, disco) = pendente com novas tentativas (30 s, 2, 10, 30 e 60 min); revogado/expirado/sem certificado = falha
   com motivo e **Reprocessar**.

## Testar selo
O botão sela um PDF de exemplo com o certificado ativo (cadeia e LCR conferidas agora), verifica e guarda o arquivo
para download ("PDF do último teste"), para abrir no leitor de PDF ou no VALIDAR do ITI.

## Credencial de desenvolvimento (sem SE-S real)
`php artisan seal:dev-credential` (recusado em produção) gera uma PKI **fictícia** (`DevPki`: raiz, AC, selo com
política `2.999.76.1.2.1` do arco "example", e-CNPJ comum, TSA e LCRs) identificada como "DESENVOLVIMENTO — FICTÍCIO".
A raiz de desenvolvimento só é âncora com `APP_ENV` diferente de `production`; o comprovante e a verificação mostram
"credencial de desenvolvimento, sem validade jurídica".

**Depende do upload pelo superadmin em produção:** reconhecimento do perfil SE-S real (OID `2.16.76.1.2.201.n` da AC
emissora), CNPJ real da operadora, cadeia até a AC Raiz v12 oficial com as intermediárias reais (AIA), consulta às
LCRs reais da AC e o resultado "Aprovado" no VALIDAR do ITI com a política AD-RB v1.3.

## Testes
`tests/Feature/Proofs/*`: senha incorreta (moderno e legado), e-CNPJ comum, cadeia fora da ICP-Brasil, CNPJ diferente,
revogado, LCR fora do ar, substituição validada antes da troca, remoção, segredos fora de tela/log/auditoria,
Testar selo, selo verificado pelo `openssl cms -verify`, alteração e acréscimo detectados.
