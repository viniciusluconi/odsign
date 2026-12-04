# Fontes do ODSign

Desde 04/12/2026 (redesenho no Material Design 3, `docs/design-system.md`) o app, o Superadmin, as páginas de
assinatura, as páginas públicas e os apps do iPhone e do Android usam a **Google Sans Flex** (Google, fonte variável com
os eixos opsz, wdth, wght, ROND e slnt), com a **Roboto Mono** nos códigos. Na web vêm dos pacotes
`@fontsource-variable/google-sans-flex` (corte `wght`) e `@fontsource/roboto-mono` (400), importados em
`resources/css/fonts.css` e servidos pelo próprio app; nos apps, a TTF variável oficial do repositório google/fonts, sem
alteração (`ios/ODSign/Resources/Fonts/GoogleSansFlex.ttf` com `OFL-GoogleSansFlex.txt` e
`android/app/src/main/res/font/google_sans_flex.ttf`). Licença: SIL Open Font License 1.1, uso e distribuição livres,
inclusive comercial.

Os e-mails e as imagens geradas seguem com a **Inter** (Rasmus Andersson, <https://github.com/rsms/inter>, versão 4.1),
desta pasta: **Inter** no texto e **Inter Display** nos títulos; de 27/11 a 04/12/2026 ela também era a fonte do app.
Vieram do `Inter-4.1.zip` da página de versões oficial (SHA-256
`9883fdd4a49d4fb66bd8177ba6625ef9a64aa45899767dde3d36aa425756b11e`).

Tudo o que o ODSign gera em PDF usa a **Arial** desde 02/12/2026 (antes, de 27/11 a 02/12/2026, a Inter): veja
[PDFs gerados](#pdfs-gerados-raiz-desta-pasta).

**Licença.** Inter: SIL Open Font License 1.1 (`OFL-Inter.txt`, o `LICENSE.txt` da versão): uso, incorporação em PDF e
distribuição livres, inclusive comercial; os arquivos estão sem alteração (a TCPDF converte os TTF para o formato dela,
como faz com qualquer fonte).

As fontes do próprio arquivo enviado para assinatura nunca mudam. A Amazon Ember saiu de vez em 27/11/2026 (arquivos e
pilhas). Nenhum arquivo vem de serviço externo: tudo sai desta pasta. As cinco fontes manuscritas
(`@fontsource/dancing-script`, `great-vibes`, `allura`, `sacramento` e `caveat`, importadas em `resources/css/app.css`) só
desenham a assinatura digitada. No iPhone, a Google Sans Flex segue o tamanho de texto escolhido pelo usuário (Dynamic Type). O site e a central de ajuda ficam fora deste repositório.

Antes: Inter no app (27/11 a 04/12/2026); Amazon Ember (Display nos títulos) em tudo, com a licença assumida pelo dono (25 a 27/11/2026); Inter Tight,
Sanchez e Slabo no app, Arial nos e-mails e Arimo nos PDFs (algumas horas de 25/11/2026); SF Pro no app e Roboto nos
e-mails e PDFs (23 a 25/11/2026); Roboto em tudo (22 a 23/11/2026); pilha do sistema na web e DejaVu Sans nos PDFs (19 a
22/11/2026); antes ainda Commissioner, DM Sans, Museo Sans, Mona Sans, Inter e Outfit
(`docs/design-system.md#tipografia`).

## Web (`web/inter/`)

Os WOFF2 estáticos da pasta `web/` da versão, sem alteração: `Inter-Regular` (400), `Inter-Italic` (400 itálico),
`Inter-Medium` (500), `Inter-SemiBold` (600), `Inter-Bold` (700), `InterDisplay-Regular` (400), `InterDisplay-Medium`
(500), `InterDisplay-SemiBold` (600) e `InterDisplay-Bold` (700), cerca de 110 KB cada; o navegador só baixa os pesos que
a página usa. Têm algarismos tabulares (`tnum`). Os itálicos fora do 400 saem no oblíquo sintético. Declarados em
`resources/css/fonts.css`, importado por `resources/css/app.css` e publicado com hash pelo Vite. As pilhas ficam em
`resources/css/tokens.css` (`--ods-font-family` com a Inter e `--ods-font-display` com a Display) e
`resources/js/tokens.json`.

Todas as faces declaram métricas verticais fixas (`line-gap-override: 0%`, `ascent-override: 96.875%` e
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
  nas rubricas, na assinatura dos campos, no texto dos campos preenchidos e nos PDFs de exemplo da demonstração
  (`DemoSeeder`, `ReviewAccount`). Ficam fora do Pint (`pint.json`).

## Imagens geradas

`scripts/whatsapp-headers` (cabeçalhos dos modelos do WhatsApp, em `public/whatsapp`) usa a Inter Regular no texto e a
Display Regular e Bold no título, os WOFF2 de `web/inter`; como regerar, no README de lá. As imagens publicadas ainda são
as da Amazon Ember até a próxima geração.

Os tamanhos e pesos de cada papel estão no [design system](../../docs/design-system.md#tipografia).
