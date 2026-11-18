# Fontes do ODSign

Desde 18/11/2026 (pedido do dono) o ODSign usa uma família só, a **Commissioner** (Kostas Bartsokas, SIL Open Font
License 1.1, `OFL-Commissioner.txt`), em tudo: app, Superadmin, páginas de assinatura, site, central de ajuda, e-mails,
PDFs gerados (trilha, comprovante, selos e campos preenchidos da TCPDF, PDFs de exemplo), modelo .docx, imagens geradas
(compartilhamento do site e cabeçalhos dos modelos do WhatsApp) e app do iPhone. Pilha `'Commissioner', sans-serif`, e
`font-mono` também é ela. A única exceção são as cinco fontes manuscritas (`@fontsource/dancing-script`, `great-vibes`,
`allura`, `sacramento` e `caveat`), que só desenham a imagem da assinatura digitada (`resources/js/lib/signature.ts`).

Antes: TASA Orbiter na interface e DM Sans no resto (18/11/2026, à tarde), DM Sans em tudo (18/11/2026), Museo Sans
(18/11/2026, de manhã), Mona Sans (17 e 18/11/2026), Inter e Outfit na web (13 a 17/11/2026) e Museo Sans nos e-mails e
nos PDFs (12 a 17/11/2026).

## Web e e-mails (`web/`)

`Commissioner-latin.woff2` e `Commissioner-latin-ext.woff2`: o arquivo variável do Google Fonts pelo Fontsource
(`@fontsource-variable/commissioner` 5.3.0, só o eixo de peso, 100 a 900, normal), nos recortes latino e latino
estendido. Declaradas em `resources/css/fonts.css`, importado por `resources/css/app.css` e publicado com hash pelo Vite
(nenhum serviço externo). O site (na Hostinger) tem cópias dos mesmos arquivos.

O e-mail (`resources/views/mail/envelope.blade.php`) aponta para o mesmo `Commissioner-latin.woff2` do build
(`Vite::asset` pelo manifesto); sem o manifesto, ou no cliente que não baixa fontes, fica na sem serifa do cliente.

## PDFs e iPhone (raiz desta pasta)

`Commissioner-Regular`, `-Medium`, `-SemiBold`, `-Bold` e `-Italic` (nomes PostScript iguais aos dos arquivos):
instâncias de `google/fonts` `ofl/commissioner/Commissioner[FLAR,VOLM,slnt,wght].ttf` com
`fontTools.varLib.instancer` (wght 400/500/600/700, FLAR 0, VOLM 0, slnt 0; o itálico em wght 400 e slnt −12).

- DomPDF (`resources/views/pdf/certificate.blade.php`): `Regular` (normal), `Italic` (itálico) e `SemiBold` (negrito),
  apelido `Trilha`, e `Medium` (dados técnicos, nomes de campo e valores), apelido `TrilhaMedia`. Altura da fonte:
  ascendente 2034 e descendente −412 em 2000 (hhea), 1,223 em; o `PdfService` usa `fontHeightRatio` 1/1,223, e as
  entrelinhas, imagens e `inline-block` do CSS valem o que está escrito. O teste do selo (`SealService`) usa os mesmos.
- App do iPhone: `Regular`, `Medium`, `SemiBold` e `Bold`, copiados para `ios/ODSign/Resources/Fonts` por
  `php ios/scripts/brand.php` (com a licença) e listados em `UIAppFonts` (`ios/project.yml`).

## Páginas do documento na TCPDF (`tcpdf/`)

`commissioner400`, `commissioner500` e `commissioner600` (`.php` + `.z` + `.ctg.z`), geradas dos TTF acima com
`TCPDF_FONTS::addTTFfont(<ttf>, 'TrueTypeUnicode', '', 32, <pasta>)` e renomeadas pelo peso (o `.php` aponta para os
`.z`). O `PdfService` as carrega com `AddFont('commissioner400', '', <caminho>)` no carimbo do envelope do rodapé de cada
página, nas rubricas, no selo dos campos de assinatura e no texto dos campos preenchidos; os PDFs de exemplo da
demonstração (`DemoSeeder`, `ReviewAccount`) também.

## Imagens geradas

`scripts/whatsapp-headers` (cabeçalhos dos modelos do WhatsApp) e o `scripts/site-og` do site (imagens de
compartilhamento) usam `web/Commissioner-latin.woff2`; como regerar, nos READMEs de lá.

## Como regerar

Com `fonttools` (num contêiner `python:3.12-slim`, `pip install fonttools`): `varLib.instancer` como acima, ajustando a
tabela `name` (família, subfamília e PostScript `Commissioner-<Peso>`) e o `usWeightClass`. Os WOFF2 vêm prontos do
Fontsource. Depois, os arquivos da TCPDF como acima.
