# Fontes do ODSign

Desde 18/11/2026 (pedido do dono, no fim do dia) o ODSign usa uma família só, a **PP Fraktion** (Juri Zaech para a
Pangram Pangram), em tudo o que este repositório gera: app, Superadmin, páginas de assinatura, e-mails, PDFs gerados
(trilha, comprovante, selos e campos preenchidos da TCPDF, PDFs de exemplo), imagens geradas (cabeçalhos dos modelos do
WhatsApp) e app do iPhone. O site e a central de ajuda ficam fora deste repositório e trocam à parte. A **Fraktion Sans**
é o texto todo; a **Fraktion Mono**, da mesma família, só o código (`font-mono`). Nenhuma outra família entra, nem como
reserva: a pilha é sempre `'PP Fraktion Sans', sans-serif` (em código, `'PP Fraktion Mono', monospace`). A única exceção
são as cinco fontes manuscritas (`@fontsource/dancing-script`, `great-vibes`, `allura`, `sacramento` e `caveat`), que só
desenham a imagem da assinatura digitada (`resources/js/lib/signature.ts`).

Antes: DM Sans (18/11/2026, à tarde), Museo Sans (18/11/2026, de manhã), Mona Sans (17 e 18/11/2026), Inter e Outfit na
web (13 a 17/11/2026) e Museo Sans nos e-mails e nos PDFs (12 a 17/11/2026).

Licença: comercial, da Pangram Pangram, do dono do ODSign (informada por ele em 18/11/2026). O pacote recebido veio da
Befonts, com um arquivo de licença de uso pessoal, que por isso não entra aqui. Os arquivos vieram em OTF (contornos
CFF), com a Sans em Light (300) e Bold (700) e a Mono em Regular e Bold, todos com itálico, e cobrem o português inteiro
(acentos, ç, ª/º, aspas, travessão, R$).

## Pesos

O código segue com os pesos do design system: 400 no texto, 500 em rótulos, 600 em títulos e botões, 700 em ênfases. Como
a família tem dois pesos, o 400 e o 500 saem na Light e o 600 e o 700 na Bold: na web pelas faixas do `@font-face` (`100
550` e `551 1000`, sem negrito falso), nos PDFs pelos arquivos escolhidos abaixo e no iPhone pelos nomes do `Theme.swift`.
Com os outros pesos (Regular, Medium, Semibold), basta trocar os arquivos e as faixas, sem mexer nos componentes.

Os algarismos da Fraktion já têm a mesma largura (576 em 1000): a família não traz o recurso `tnum`, e o `tabular-nums`
dos dados não muda nada, mas as colunas de números continuam alinhadas.

## Web e e-mails (`web/`)

`PPFraktionSans-Light.woff2`, `-LightItalic`, `-Bold`, `-BoldItalic` e `PPFraktionMono-Regular.woff2`, `-RegularItalic`,
`-Bold`, `-BoldItalic`: os OTF recortados para o latino e o latino estendido, com todos os recursos OpenType. Declaradas
em `resources/css/fonts.css`, importado por `resources/css/app.css` e publicado com hash pelo Vite (nenhum serviço externo).

O e-mail (`resources/views/mail/envelope.blade.php`) aponta para os mesmos `PPFraktionSans-Light.woff2` e
`PPFraktionSans-Bold.woff2` do build (`Vite::asset` pelo manifesto); sem o manifesto, ou no cliente que não baixa fontes,
fica na sem serifa do cliente.

## PDFs e iPhone (raiz desta pasta)

`PPFraktionSans-Light.ttf`, `-LightItalic.ttf`, `-Bold.ttf` e `-BoldItalic.ttf`: os OTF convertidos para contornos
TrueType (o DomPDF e a TCPDF não leem CFF), com os nomes PostScript de origem (`PPFraktionSans-Light` etc.).

- DomPDF (`resources/views/pdf/certificate.blade.php`): `Light` (normal), `LightItalic` (itálico) e `Bold` (negrito),
  apelido `Trilha`, e a `Light` também como `TrilhaMedia` (o papel do 500: dados técnicos, nomes de campo e valores).
  Altura da fonte para o DomPDF: ascendente 1006, descendente −194 e lineGap 286 (hhea) em 1000, 1,486 em (o php-font-lib
  grava o lineGap como `FontHeightOffset`, e o Cpdf soma; a DM Sans tinha lineGap 0); o `PdfService` usa `fontHeightRatio`
  1/1,486, e as entrelinhas, imagens e `inline-block` do CSS valem o que está escrito. O teste do selo (`SealService`) usa
  a Light.
- App do iPhone: os quatro TTF, copiados para `ios/ODSign/Resources/Fonts` por `php ios/scripts/brand.php` e listados em
  `UIAppFonts` (`ios/project.yml`).

## Páginas do documento na TCPDF (`tcpdf/`)

`ods400`, `ods500` e `ods600` (`.php` + `.z` + `.ctg.z`), com o nome pelo papel do peso (hoje Light, Light e Bold),
gerados dos TTF acima por `php scripts/fonts/tcpdf.php` (`TCPDF_FONTS::addTTFfont(<ttf>, 'TrueTypeUnicode', '', 32,
<pasta>)` e os arquivos renomeados, com o `.php` apontando para os `.z`). O `PdfService` os carrega com `AddFont('ods400',
'', <caminho>)` no carimbo do envelope do rodapé de cada página, nas rubricas, no selo dos campos de assinatura e no texto
dos campos preenchidos; os PDFs de exemplo da demonstração (`DemoSeeder`, `ReviewAccount`) também.

## Imagens geradas

`scripts/whatsapp-headers` (cabeçalhos dos modelos do WhatsApp, `public/whatsapp/*.png`) usa `web/PPFraktionSans-Light.woff2`
e `-Bold.woff2`; como regerar, no README de lá.

## Como regerar

`scripts/fonts/convert.py`, com `fonttools` num contêiner `python:3.12-slim` (comando no topo do arquivo):

- TTF: `cu2qu` sobre os contornos CFF (`TTGlyphPen` + `Cu2QuPen`, erro máximo de 1 unidade, sentido invertido), trocando
  `CFF ` por `glyf`/`loca` e refazendo `maxp` e `post`, como o `otf2ttf` dos exemplos do fontTools;
- WOFF2: `fontTools.subset` com `flavor='woff2'`, todos os recursos (`layout_features=['*']`) e o recorte latino e latino
  estendido do Google Fonts (a lista está no script).

Depois, `php scripts/fonts/tcpdf.php` para a TCPDF.

## Transição

`DMSans-*.ttf`, `OFL-DMSans.txt` e `tcpdf/dmsans*` ficam só até o app do iPhone (`ios/scripts/brand.php`) e o
`DemoSeeder` trocarem para a Fraktion (18/11/2026); o app, os e-mails e os PDFs não usam mais a DM Sans.
