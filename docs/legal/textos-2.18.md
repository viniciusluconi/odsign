# Política de privacidade 2.18 (Firebase Authentication)

**Situação:** **publicada em 16/12/2026**, com a revisão do dono, vigente desde o mesmo dia, e o aviso aos administradores enviado no mesmo dia. Sai da 2.17 publicada (`textos-2.17.md`). Só muda a
Política de privacidade. Termos e Acordo ficam como estão: os dados de cadastro e de entrada são do ODSign como
controlador, não Dados do Cliente.

**Arquivos no site** (Hostinger, `.odsign-runtime`):
- `resources/views/site/legal/privacy.blade.php`;
- `app/Support/LegalInfo.php`: `VERSION` 2.18 e `EFFECTIVE` 16/12/2026;
- cópias da 2.17 com o sufixo `.bak-20261216`.

**Por que muda:** a entrada no site e nos apps passa a ser conferida pelo Firebase Authentication, do Google
(`docs/integracoes/firebase-auth.md`).
- A partir da Fase 1, o Google guarda de cada usuário um identificador interno, o e-mail, o nome, o hash da senha e os vínculos com o Google e a Apple.
- A partir da Fase 2, ele recebe o IP e os dados do navegador ou do aparelho a cada entrada.
- A segunda etapa pelo Firebase (Fase 6, com o celular no fator do SMS) pede nova versão antes de ser ligada.

## Mudanças

1. **Resumo:** "o Google confere a entrada na sua conta (Firebase Authentication) e envia alguns códigos por SMS pedidos no site", no lugar de "alguns códigos por SMS pedidos no site são enviados pelo Google".
2. **3.1, Cadastro:** a senha passa a ser "guardada só como hash irreversível, por nós e pelo Google, que confere a senha quando você entra".
3. **3.1, item novo "Entrar na conta (Firebase Authentication)"** (`#entrar-na-conta`), antes de "Entrar com o Google":

   > A entrada no site e nos apps é conferida pelo Firebase Authentication, do Google. Para isso, o Google guarda, de
   > cada usuário do ODSign, um identificador interno da conta, o e-mail (e se ele foi confirmado), o nome, o hash da
   > senha (nunca a senha em si) e, se você usa Continuar com o Google ou Iniciar sessão com a Apple, o identificador
   > dessa conta. Quando você entra, o seu navegador ou o app fala diretamente com o Google, que recebe também o
   > endereço IP, os dados do navegador ou do aparelho e a data e a hora, e devolve a confirmação de quem você é e a
   > sessão. O celular do seu perfil, a empresa, o CPF ou CNPJ e os dados dos envelopes não vão ao Google por essa
   > entrada. A conta continua sob o nosso controle: quando você troca o e-mail ou a senha, sai de todos os lugares ou a
   > conta é excluída, atualizamos ou excluímos o cadastro no Google em seguida. O Google não usa esses dados para
   > publicidade.

4. **3.1, apps para iPhone e Android:** "ou, nas versões que entram pelo Firebase Authentication, a sessão do Google, guardada pelo app nas Chaves do aparelho (no Android, no aparelho)".
5. **4, finalidades:** linha nova "Conferir a senha e as demais formas de entrar e manter a sessão no site e nos apps, pelo Firebase Authentication do Google", com a base legal de execução de contrato (art. 7º, V).
6. **6, compartilhamento, Google (Firebase Authentication e reCAPTCHA):** a finalidade passa a começar por "Conferir a entrada no site e nos apps e manter a sessão: guarda o identificador interno da conta, o e-mail, o nome, o hash da senha e os vínculos com o Google e a Apple, e recebe, a cada entrada, o endereço IP e os dados do navegador ou do aparelho". O texto do SMS continua depois.
7. **7, transferência internacional, a mesma linha:**
   - os dados de entrada entram na lista;
   - na retenção, entra "o cadastro de entrada, enquanto o usuário existir, e é excluído com ele".
8. **8.4, cookies:** "Quando você entra, o app guarda um cookie essencial com a sessão do Firebase Authentication, e o navegador guarda no armazenamento local a sessão do Google usada para renovar a entrada sem pedir a senha de novo; os dois são apagados quando você sai."
9. **9, retenção:** linha nova "Cadastro de entrada no Google (Firebase Authentication): identificador, e-mail, nome, hash da senha e vínculos", com o prazo "Enquanto o usuário existir. Excluído com ele; os registros de uso e de segurança do Google seguem os prazos dos termos dele".

## Aviso aos administradores

A seção 16 da Política promete avisar as mudanças relevantes "antes de entrarem em vigor". Por isso, a Fase 1 (importação
dos usuários) só roda depois do aviso da 2.18 aos administradores, enviado pelo `php artisan legal:notify` com o texto
novo, e com o envio autorizado pelo dono.
