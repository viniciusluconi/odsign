# Fontes do ODSign

Museo Sans de Jos Buivenga (exljbris), a partir dos OTF originais de 2008 (contornos CFF). O pacote recebido tem
100, 300, 500, 700 e 900 com itálicos; só entram os pesos usados.

## Web e e-mails (`web/`)

WOFF2 (o mesmo OTF, só recompactado com fontTools) de 300, 500 e 700, normal e itálico. Declarados em
`resources/css/fonts.css`, cada arquivo cobrindo uma faixa de pesos do CSS para não haver negrito sintético:

| Arquivo | `font-weight` no CSS | Classes |
|---|---|---|
| `MuseoSans-300` | 300–400 | `font-light`, `font-normal` (texto corrido) |
| `MuseoSans-500` | 500 | `font-medium` |
| `MuseoSans-700` | 600–700 | `font-semibold`, `font-bold` |

O e-mail (`resources/views/mail/envelope.blade.php`) aponta para os mesmos arquivos do build (`Vite::asset`).

## Trilha em PDF (raiz desta pasta)

`MuseoSans-300.ttf` (normal, como o `font-normal` da web), `MuseoSans-300-Italic.ttf` (itálico) e `MuseoSans-700.ttf`
(negrito), apelido `Trilha`, e `MuseoSans-500.ttf` (dados técnicos, nomes de campo e valores), apelido `TrilhaMedia`,
em `resources/views/pdf/certificate.blade.php`. O DomPDF só registra `format('truetype')` e só conhece normal e negrito
por família, por isso o 500 tem apelido próprio. 300 e 700 foram convertidas de CFF para TrueType (glyf) com fontTools,
sem mudar métricas nem glifos; o 500 vem de `docs/identidade-visual/00-fontes/ttf` (conversão autorizada pelo ODSign).

## Páginas do documento na TCPDF (`tcpdf/`)

`museosans300`, `museosans500` e `museosans700` (`.php` + `.z` + `.ctg.z`), prontas para a TCPDF, de
`docs/identidade-visual/00-fontes/tcpdf`. Usadas pelo `PdfService` no carimbo do envelope do rodapé de cada página (o
"selo em linha") e no selo dos campos de assinatura, carregadas com `AddFont('museosans300', '', <caminho>)`.

## Licença

O uso depende da licença comercial da exljbris mantida pela operadora (web, e-mail e PDF gerado no servidor).
Não use arquivos tirados do kit da Adobe Fonts (`typekit.com/eulas` nos metadados) nem os da Befonts (uso pessoal).
