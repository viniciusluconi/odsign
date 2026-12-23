# Fontes do ODSign

Desde 23/12/2026 o app, o Superadmin, as páginas de assinatura e as páginas públicas usam a **Google Sans Flex** (Google,
fonte variável, SIL Open Font License 1.1: uso e distribuição livres, inclusive comercial), com a **Roboto Mono** (Apache
2.0) nos códigos. Vêm dos pacotes `@fontsource-variable/google-sans-flex` (corte `wght`) e `@fontsource/roboto-mono` (400),
importados em `resources/css/fonts.css` e publicados com hash pelo Vite: tudo sai do próprio app.

O app do Android usa a mesma família, na TTF variável oficial do repositório google/fonts, sem alteração
(`android/app/src/main/res/font/google_sans_flex.ttf`). O app do iPhone usa a SF Pro do sistema, com o Dynamic Type, desde
05/12/2026 (`docs/modulos/app-ios.md`).

Os e-mails seguem com a **Inter** (Rasmus Andersson, <https://github.com/rsms/inter>, versão 4.1),
desta pasta, no texto e nos títulos; de 27/11 a 04/12/2026 ela também era a fonte do app, com a **Inter Display** nos títulos.
Vieram do `Inter-4.1.zip` da página de versões oficial (SHA-256
`9883fdd4a49d4fb66bd8177ba6625ef9a64aa45899767dde3d36aa425756b11e`).

Tudo o que o ODSign gera em PDF usa a **Arial** desde 02/12/2026 (antes, de 27/11 a 02/12/2026, a Inter): veja
[PDFs gerados](#pdfs-gerados-raiz-desta-pasta).

**Licença.** Inter: SIL Open Font License 1.1 (`OFL-Inter.txt`, o `LICENSE.txt` da versão): uso, incorporação em PDF e
distribuição livres, inclusive comercial; os arquivos estão sem alteração (a TCPDF converte os TTF para o formato dela,
como faz com qualquer fonte).

As fontes do próprio arquivo enviado para assinatura nunca mudam. A Amazon Ember saiu de vez em 27/11/2026 (arquivos e
pilhas). Nenhum arquivo vem de serviço externo: tudo sai desta pasta ou dos pacotes do npm. As cinco fontes manuscritas
(`@fontsource/dancing-script`, `great-vibes`, `allura`, `sacramento` e `caveat`, importadas em `resources/css/app.css`) só
desenham a assinatura digitada. O site e a central de ajuda ficam fora deste repositório.

Antes: HubSpot Sans na web, com a licença assumida pelo dono (16 a 23/12/2026); Google Sans Flex na web (04 a 16/12/2026); Inter no app (27/11 a 04/12/2026); Amazon Ember (Display nos títulos) em tudo, com a licença assumida pelo dono (25 a 27/11/2026); Inter Tight,
Sanchez e Slabo no app, Arial nos e-mails e Arimo nos PDFs (algumas horas de 25/11/2026); SF Pro no app e Roboto nos
e-mails e PDFs (23 a 25/11/2026); Roboto em tudo (22 a 23/11/2026); pilha do sistema na web e DejaVu Sans nos PDFs (19 a
22/11/2026); antes ainda Commissioner, DM Sans, Museo Sans, Mona Sans, Inter e Outfit
(`docs/design-system.md#tipografia`).

## Inter (`web/inter/`), só nos e-mails

Os WOFF2 estáticos da pasta `web/` da versão, sem alteração, cerca de 110 KB cada, com algarismos tabulares (`tnum`). Os
e-mails usam quatro: `Inter-Regular` (400), `Inter-Medium` (500), `Inter-SemiBold` (600) e `Inter-Bold` (700). A
`Inter-Italic` e as quatro `InterDisplay-*` são de quando a Inter era a fonte do app e não entram mais em nenhum lugar. A Inter
não está em `resources/css/fonts.css`: as pilhas das telas são `--font-family` (Google Sans Flex) e `--font-family-mono` (Roboto
Mono), em `resources/css/tokens.css`, e a dos e-mails fica no próprio modelo.

As faces declaram métricas verticais fixas (`line-gap-override: 0%`, `ascent-override: 96.875%` e
`descent-override: 24.121%`): a ascendente é a do hhea (1984 em 2048) e a descendente é a ascendente menos a altura das
maiúsculas (1984 − 1490 = 494, que na Inter coincide com a descendente do arquivo), para o texto ficar centrado na linha,
com os ícones, em qualquer sistema. Se trocar os arquivos, confira o hhea e o `sCapHeight` e recalcule
(`docs/design-system.md#tipografia`).

## E-mails

`resources/views/mail/envelope.blade.php` declara no `<head>` a Inter 400, 500, 600 e 700 (os WOFF2 acima, que o
`vite.config.ts` publica como entradas próprias, pelo `Vite::asset`), e os estilos inline usam
`'Inter', Arial, Helvetica, sans-serif`. Apple Mail, Mail do iPhone, Outlook no Mac e Thunderbird baixam a fonte; Gmail e
Outlook no Windows mostram a Arial. O tema de `resources/views/vendor/mail/html/themes/default.css` usa a mesma pilha, sem
`@font-face`.

## PDFs gerados (raiz desta pasta)

`Arial-Regular`, `Arial-Bold` e `Arial-Italic` (`.ttf`, Monotype, versão 2.82, do pacote `ttf-mscorefonts-installer` do Ubuntu), sem
alteração, desde 02/12/2026. **Licença**: a Arial não é livre; o uso e a incorporação nos PDFs do ODSign são com a
licença assumida pelo dono, como foi com a Amazon Ember.

- DomPDF (`resources/views/pdf/certificate.blade.php`, família `Arial`): Regular no normal, Bold no negrito e Italic no
  itálico. Altura da fonte: ascendente 1854 e descendente −434 em 2048 (hhea), 1,117 em; o `PdfService` usa
  `fontHeightRatio` 2048/2288, e as entrelinhas do CSS valem o que está escrito. O teste do selo (`SealService`) usa a
  Regular. O DomPDF guarda as métricas em `storage/fonts` na primeira vez.
- TCPDF (`tcpdf/`): `odsarial` e `odsarialb` (`.php` + `.z` + `.ctg.z`), geradas dos TTF acima (copiados como
  `odsarial.ttf` e `odsarialb.ttf`) com `TCPDF_FONTS::addTTFfont(<ttf>, 'TrueTypeUnicode', '', 32, <pasta>)`. O nome não
  é `arial` porque a TCPDF troca essa família pela Helvetica embutida, que não é incorporada.
  `App\Services\Pdf\PdfFont::register()` as registra como a família `odsarial` (normal e `B`) no carimbo do envelope,
  na data das rubricas, na assinatura dos campos, no texto dos campos preenchidos e nos PDFs de exemplo da demonstração
  (`DemoSeeder`, `ReviewAccount`). Ficam fora do Pint (`pint.json`).

## Ms Madi (`web/ms-madi/`), só no nome da rubrica

`MsMadi-Regular.ttf` (Robert Leuschke, SIL Open Font License 1.1, `OFL-MsMadi.txt`), do repositório oficial google/fonts
(`ofl/msmadi`), sem alteração (SHA-256 `08dfe959077490d11a4dd0d3097b48daafdecef821e290c973cd1893595cc208`), desde 23/12/2026.

- PDF: `tcpdf/odsmsmadi` (`.php` + `.z` + `.ctg.z`), gerada do TTF, copiado como `odsmsmadi.ttf`, do mesmo jeito que a Arial.
  `PdfFont::rubric` mede a tinta de cada nome (GD) e acha o tamanho que cabe em 27 × 10 pt.
- Tela: `@font-face` em `resources/css/fonts.css`, só na prévia da rubrica (`InitialsNote.vue`), baixada quando ela aparece.

Os tamanhos e pesos de cada papel estão no [design system](../../docs/design-system.md#tipografia).
