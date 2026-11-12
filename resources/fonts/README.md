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

`MuseoSans-300.ttf` (normal, como o `font-normal` da web), `MuseoSans-300-Italic.ttf` (itálico) e `MuseoSans-700.ttf` (negrito), apelido `Trilha`
em `resources/views/pdf/certificate.blade.php`. Convertidas de CFF para TrueType (glyf) com fontTools, sem mudar
métricas nem glifos, porque o DomPDF só registra `format('truetype')` e embute a fonte como TrueType.

## Licença

O uso depende da licença comercial da exljbris mantida pela operadora (web, e-mail e PDF gerado no servidor).
Não use arquivos tirados do kit da Adobe Fonts (`typekit.com/eulas` nos metadados) nem os da Befonts (uso pessoal).
