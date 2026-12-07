# Termos de uso, Política de privacidade e Acordo de tratamento de dados 2.13

**Situação:** **publicados em 07/12/2026**, com a aprovação do dono, vigentes desde o mesmo dia e sem aviso prévio aos
administradores. Substituíram a 2.12. Corrigem só o que deixou de existir no produto; não incluem fornecedor nem dado
novo. Cópias da 2.12 ao lado dos arquivos do site, com o final `.bak-20261207`.

## Mudanças

### Termos de uso, 1.1

- Antes: "disponível em odsign.com.br, app.odsign.com.br, secure.odsign.com.br (login), odsign.com.br/ajuda e no domínio
  curto dos links de assinatura, e oferecida por…"
- Depois: "disponível em odsign.com.br, app.odsign.com.br, verificar.odsign.com.br (verificação de documentos),
  odsign.com.br/ajuda e nos apps para iPhone e Android, e oferecida por…"

### Política de privacidade

- **6.1:** "SMS Mais e Comtele" vira "SMS Mais".
- **8.4:** "O aplicativo, o endereço de login e as páginas de assinatura usam…" vira "O aplicativo, inclusive no login, e
  as páginas de assinatura usam…".
- **9, envelopes e contatos:** "até ele pedir a eliminação" vira "até ele excluir no app ou pedir a eliminação. A exclusão
  no app é definitiva, e o arquivo excluído sai das cópias de segurança em até 90 dias."

### Acordo de tratamento de dados

- **6.1**, depois: "Pelo app, o Controlador pode consultar e baixar envelopes, corrigir rascunhos, anular envelopes em
  curso, excluir envelopes e consultar, corrigir e excluir os contatos da agenda. A exclusão é definitiva e não pode ser
  desfeita: a do envelope inclui os documentos, as evidências e as fotos de documentos pessoais e selfies, e o envelope em
  curso precisa ser anulado antes. A eliminação que o Controlador não puder fazer pelo app é feita pela Operadora, a
  pedido dele, pelo suporte, em até 15 dias."
- **7.2, tabela:** sai a linha da Comtele; na SMS Mais, sai "(provedor principal)".
- **10.1**, depois: "Enquanto a Conta estiver ativa, os documentos e as evidências ficam guardados até o Controlador
  excluí-los no app ou pedir a eliminação: é ele quem define por quanto tempo precisa guardar cada envelope. Envelopes e
  contatos excluídos no app não passam por lixeira nem podem ser restaurados, por isso o Controlador deve baixar antes o
  que precisar guardar. Depois da exclusão, um arquivo sai das cópias de segurança em até 90 dias; as cópias do banco de
  dados são mantidas por até 35 dias."

Conferido no código: `App\Services\Erasure` (a pasta do envelope inclui `identity/`, com as fotos) e `docs/backup.md`.

## Fora desta versão: depende de decisão

1. **Anthropic no chat de ajuda.** O Acordo (7.2) e a Política (3.4) dizem que, antes de 13/12/2026, o assistente não manda
   à Anthropic o assunto nem os nomes. A integração está ligada na produção e `HelpTools` manda assunto, nomes e e-mails
   dos destinatários sem máscara. Até 07/12/2026 havia 3 conversas, nenhuma de cliente. Os e-mails dos destinatários não
   estão no texto nem para depois dessa data. O dono manteve o
   chat ligado em 07/12/2026. Falta decidir: pausar o chat, mascarar esses dados ou publicar o texto que os descreve.
2. **Google (Firebase) nos códigos por SMS.** Recebe o celular no cadastro, na confirmação do celular e no código de quem
   assina, e não está nos textos; a Política (6.1) diz que não enviamos ao Google outros dados. Para quem assina, o Acordo
   pede 30 dias de aviso; nenhum código de signatário passou por ele até 07/12/2026 e nenhum plano à venda tem SMS. Texto
   sugerido em `docs/relatorios/2026-12-firebase-privacidade.md`.
3. **Assistente no WhatsApp.** Saiu em 01/12/2026, e os textos ainda o descrevem (Política: resumo, 3.4, 4, 6.1, 7.1 e
   12.4; Acordo: 1.3, 7.2, 8.1 e Anexo I).
4. **Documento pessoal.** A Política (5.2) fala em leitura do texto da foto (OCR) e os Termos (9.3) em conferir se é um
   documento de identificação; desde 16/11/2026 o texto não é lido, e a conferência é só de luz, forma e nitidez.

## Onde fica

- Site (Hostinger, `.odsign-runtime`): `resources/views/site/legal` e `VERSION` e `EFFECTIVE` em
  `app/Support/LegalInfo.php`.
- App: `VERSION` e `EFFECTIVE` em `app/Support/LegalInfo.php`.
