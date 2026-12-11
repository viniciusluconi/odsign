# Política de privacidade e Acordo de tratamento de dados 2.14

**Situação:** **publicados em 08/12/2026**, com a autorização do dono para preparar e publicar, vigentes desde o mesmo dia
e sem aviso prévio aos administradores. Substituíram a 2.13. O texto dos Termos de uso não mudou: só a versão e a data no
topo, que são as mesmas para os três. Cópia da 2.13 na Hostinger:
`~/backups-site/odsign-legal-antes-2.14-20261208.tgz`.

## Mudanças

### Política de privacidade

- **Google nos códigos por SMS** (3.1, 3.2, 4, 6.1, 7.1, 7.2 e 8.4): Firebase Authentication e reCAPTCHA recebem o celular
  e as informações técnicas do navegador, com a SMS Mais de reserva.
- **Assistente virtual e chat do app** (resumo, 2, 3.4, 4, 6.1, 7.1, 9 e 12.4): saem, com a Anthropic. A 3.4 passa a tratar
  do suporte pelo WhatsApp e das respostas aos avisos (as do WhatsApp não são guardadas; as do SMS são).
- **Ofertas e Meu perfil › Comunicações** (resumo, 3.1, 4, 6.1, 7.1, 9, 11.2, 12.1 e 13): saem. A seção 13 vira
  "Comunicações e medição de anúncios", com a mesma âncora e a 13.4 no mesmo número.
- **Celular no cadastro** (3.1 e 4): o cadastro confirma só o e-mail; o celular é opcional, em Meu perfil.
- **Documento pessoal** (5.2 a 5.4): sem leitura do texto, só luz, nitidez e forma; a leitura (OCR) é só na selfie.
- **Também acrescentados:** entrar com a Apple, verificação em duas etapas, porta de origem nos registros de acesso,
  DigiCert como reserva da FreeTSA "quando ativada" e o aceite do termo junto ao botão de assinar (12.2).
- **9:** registros antigos de ofertas e do assistente, "se houver", seguem com os prazos de antes.

### Acordo de tratamento de dados

- **7.2, tabela e 8.1:** entra o Google (Firebase Authentication e reCAPTCHA) no código por SMS de quem assina, publicado em
  08/12/2026 e válido **a partir de 07/01/2027** (`LegalInfo::GOOGLE_SMS_SUBPROCESSOR_FROM`, no site). A inclusão da
  Anthropic foi cancelada.
- **1.3, 3, 6.3, 7.3, 8.2 e Anexo I:** os mesmos acertos da Política.

O app segue a data (08/12/2026): até 07/01/2027, o código de quem assina sai só pela SMS Mais
(`LegalInfo::googleSmsSubprocessor`).

## Fora desta versão: depende de decisão

1. **Termos de uso:** 4.1 (confirmar o celular), as formas de autenticação sem a selfie, 9.2 (só a FreeTSA) e 9.3
   (reconhecimento do documento pessoal).
2. **Aviso aos administradores.** A Política (16) promete avisar as mudanças relevantes por e-mail e no app antes da
   vigência; nenhum aviso foi enviado.
3. **Dados antigos.** Não foi conferido no banco de produção se restam conversas do assistente ou autorizações de ofertas.

## Onde fica

Igual à 2.13 (`docs/legal/textos-2.13.md`).
