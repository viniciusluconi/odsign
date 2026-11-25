# Fontes do ODSign

Desde 25/11/2026 (pedido do dono) o app, o Superadmin, as páginas de assinatura e as páginas públicas usam a **Inter
Tight** (Google Fonts, SIL Open Font License 1.1, `OFL-InterTight.txt`), uma família só no corpo e nos títulos. Os
e-mails usam a **Arial** do sistema de quem lê, e a trilha de assinaturas e o comprovante (DomPDF) usam a **Arimo** (SIL
OFL 1.1, `OFL-Arimo.txt`), a versão aberta da Arial, com as mesmas larguras, que pode ser incorporada ao PDF. As páginas
do documento (TCPDF: carimbo, rubricas, selo e texto dos campos), o PDF de teste do selo e as imagens geradas seguem na
**Roboto** (SIL OFL 1.1, `OFL-Roboto.txt`). Nenhum arquivo vem de serviço externo:
tudo sai desta pasta. As cinco fontes manuscritas (`@fontsource/dancing-script`, `great-vibes`, `allura`, `sacramento` e
`caveat`, importadas em `resources/css/app.css`) só desenham a assinatura digitada. No iPhone ficam os estilos nativos do
SwiftUI com o tamanho de texto escolhido pelo usuário. O site e a central de ajuda ficam fora deste repositório.

Antes: SF Pro no app e Roboto nos e-mails e PDFs (23 a 25/11/2026); Roboto em tudo (22 a 23/11/2026); pilha do sistema
na web e DejaVu Sans nos PDFs (19 a 22/11/2026); antes ainda Commissioner, DM Sans, Museo Sans, Mona Sans, Inter e Outfit
(`docs/design-system.md#tipografia`).

## Web (`web/inter-tight/`)

`InterTight-latin-normal.woff2` e `InterTight-latin-italic.woff2`: os arquivos variáveis de `google/fonts`
(`ofl/intertight/InterTight[wght].ttf` e `InterTight-Italic[wght].ttf`, eixo de peso de 100 a 900), recortados com
`pyftsubset` para o latim com o latino estendido dos nomes, pontuação, R$ e € (`U+0000-024F`, `U+0259`, `U+02B0-036F`,
`U+1E00-1EFF`, `U+2000-206F`, `U+20A0-20C0`, `U+2100-215F`, `U+2190-21FF`, `U+2212`, `U+2215`, `U+FEFF`, `U+FFFD`),
todos os recursos tipográficos mantidos (`tnum` dos algarismos tabulares), em WOFF2 (cerca de 130 KB cada; o navegador
baixa o itálico só quando aparece). Declarados em `resources/css/fonts.css`, importado por `resources/css/app.css` e
publicado com hash pelo Vite. As pilhas ficam em `resources/css/tokens.css` (`--ods-font-family` e `--ods-font-display`,
as duas com a Inter Tight) e `resources/js/tokens.json`.

As duas faces declaram métricas verticais fixas (`ascent-override: 96.875%`, `descent-override: 24.1211%`,
`line-gap-override: 0%`): a ascendente é a do hhea (1984 em 2048) e a descendente é a ascendente menos a altura das
maiúsculas (1984 − 1490 = 494 em 2048, igual à do hhea), para o texto ficar centrado na linha, com os ícones, em qualquer
sistema. Se trocar os arquivos, confira o hhea e o `sCapHeight` e recalcule (`docs/design-system.md#tipografia`).

## E-mails

Sem arquivo de fonte: a pilha `Arial, Helvetica, sans-serif` nos estilos inline (`resources/views/mail/envelope.blade.php`
e o tema de `resources/views/vendor/mail/html/themes/default.css`). A Arial tem 400 e 700: os textos em 500 e 600 do
layout saem no regular e no negrito.

## Trilha e comprovante (raiz desta pasta)

`Arimo-Regular`, `Arimo-Bold` e `Arimo-Italic` (nomes PostScript iguais aos dos arquivos): instâncias de `google/fonts`
`ofl/arimo/Arimo[wght].ttf` e `Arimo-Italic[wght].ttf` com `fontTools.varLib.instancer` (wght 400 e 700; o itálico em
400), com a tabela `name`, o `usWeightClass`, o `fsSelection` e o `macStyle` ajustados e sem a `STAT`.

- DomPDF (`resources/views/pdf/certificate.blade.php`, família `Arimo`): Regular no normal, Bold no negrito e Italic no
  itálico. Altura da fonte: ascendente 1854 e descendente −434 em 2048 (hhea), 1,1172 em; o `PdfService` usa
  `fontHeightRatio` 1/1,1172, e as entrelinhas do CSS valem o que está escrito. O DomPDF guarda as métricas em
  `storage/fonts` na primeira vez.

## Roboto (páginas do documento, teste do selo e imagens)

- `Roboto-Regular`, `Roboto-Bold` e `Roboto-Italic` (raiz): instâncias de `google/fonts` `ofl/roboto/Roboto[wdth,wght].ttf`
  e `Roboto-Italic[wdth,wght].ttf` com `fontTools.varLib.instancer` (wdth 100; wght 400 e 700; o itálico em 400). O PDF
  de exemplo do teste do selo (`SealService`) usa a Regular.
- `tcpdf/`: `roboto` e `robotob` (`.php` + `.z` + `.ctg.z`), geradas desses TTF com
  `TCPDF_FONTS::addTTFfont(<ttf>, 'TrueTypeUnicode', '', 32, <pasta>)`. `App\Services\Pdf\Roboto::register()` as
  registra como a família `roboto` (normal e `B`) no carimbo do envelope, nas rubricas, no selo dos campos de assinatura,
  no texto dos campos preenchidos e nos PDFs de exemplo da demonstração (`DemoSeeder`, `ReviewAccount`). Ficam fora do
  Pint (`pint.json`).
- `web/Roboto-latin-normal.woff2`: o arquivo variável do Fontsource (`@fontsource-variable/roboto` 5.3.0), usado por
  `scripts/whatsapp-headers` (cabeçalhos dos modelos do WhatsApp; como regerar, no README de lá). `Roboto-latin-ext-normal`,
  `Roboto-latin-italic` e `Roboto-latin-ext-italic` ficaram da Roboto no app (22 a 23/11/2026) e não são carregados.

## Como regerar

Num contêiner `python:3.12-slim` com `pip install fonttools brotli`: `pyftsubset` (web) e `varLib.instancer` (TTF) como
acima. Depois, os arquivos da TCPDF no contêiner do app.

Os tamanhos e pesos de cada papel estão no [design system](../../docs/design-system.md#tipografia).
