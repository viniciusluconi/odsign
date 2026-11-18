# Fontes do ODSign

Desde 18/11/2026 o ODSign usa a **Museo Sans** (Jos Buivenga, exljbris), a fonte da identidade visual, no app, no
Superadmin, nas páginas de assinatura, no site, na central de ajuda, nos e-mails, nos PDFs gerados (trilha, comprovante e
selos da TCPDF) e nas imagens geradas (compartilhamento do site e cabeçalhos dos modelos do WhatsApp). O app do iPhone
segue na Mona Sans (abaixo). Antes: Mona Sans em tudo (17 e 18/11/2026), Inter e Outfit na web (13 a 17/11/2026) e
Museo Sans nos e-mails e nos PDFs (12 a 17/11/2026).

Origem: os OTF originais de 2008 (contornos CFF) do pacote da marca, em `docs/identidade-visual/00-fontes` (pesos 100,
300, 500, 700 e 900, cada um com itálico; 379 caracteres, latino completo). Só entram os pesos usados:

| Arquivo | Peso no CSS | Uso |
|---|---|---|
| `MuseoSans-300` | 300–400 | texto corrido (`font-normal`) e `font-light` |
| `MuseoSans-500` | 500 | rótulos, legendas, subtítulos e dados técnicos com algarismos tabulares (`font-medium`) |
| `MuseoSans-700` | 600–700 | títulos, display, botões e ênfases (`font-semibold`, `font-bold`); negrito da trilha e dos selos |

Cada arquivo cobre uma faixa de pesos do CSS para não haver negrito sintético (a família não tem 400 nem 600).

## Web e e-mails (`web/`)

WOFF2 de 300, 500 e 700, normal e itálico (o mesmo OTF, só recompactado), declarados em `resources/css/fonts.css`,
importado por `resources/css/app.css` e `resources/css/site.css` e publicado com hash pelo Vite (nenhum serviço externo).

O e-mail (`resources/views/mail/envelope.blade.php`) aponta para os mesmos arquivos do build (`Vite::asset` pelo
manifesto); sem o manifesto, fica no fallback (`'Segoe UI'`, Helvetica, Arial).

## PDFs (raiz desta pasta)

- `MuseoSans-300.ttf` (normal), `MuseoSans-300-Italic.ttf` (itálico) e `MuseoSans-700.ttf` (negrito), apelido `Trilha`,
  e `MuseoSans-500.ttf` (dados técnicos, nomes de campo e valores), apelido `TrilhaMedia`, em
  `resources/views/pdf/certificate.blade.php`. Convertidas de CFF para TrueType (glyf) sem mudar métricas nem glifos,
  porque o DomPDF só registra `format('truetype')`.
- Altura da fonte no DomPDF: ascendente 940 e descendente −260 (tabela hhea), 1,2 em, a mesma do modelo da trilha. O
  `PdfService` usa `fontHeightRatio` 1/1,2 e as entrelinhas, imagens e `inline-block` do CSS valem o que está escrito.

## Páginas do documento na TCPDF (`tcpdf/`)

`museosans300`, `museosans500` e `museosans700` (`.php` + `.z` + `.ctg.z`, as mesmas do pacote da marca em
`docs/identidade-visual/00-fontes/tcpdf`), carregadas pelo `PdfService` com `AddFont('museosans300', '', <caminho>)` no
carimbo do envelope do rodapé de cada página (o "selo em linha"), nas rubricas e no selo dos campos de assinatura.

## Imagens geradas

`scripts/site-og` (imagens de compartilhamento do site) e `scripts/whatsapp-headers` (cabeçalhos dos modelos do
WhatsApp) usam `web/MuseoSans-300.woff2` (título) e `web/MuseoSans-500.woff2` (destaque e texto); como regerar, nos
READMEs de lá.

## App do iPhone

`ios/ODSign/Resources/Fonts` continua com a Mona Sans (SIL OFL, convertida por `php ios/scripts/brand.php` a partir do
pacote npm `@fontsource/mona-sans`, que fica no `package.json` só para isso): a licença da Museo Sans registrada abaixo
cobre web, e-mail e PDF gerado no servidor, não a fonte embutida num aplicativo. Trocar no iPhone pede a licença de app
da exljbris.

## Licença

O uso depende da licença comercial da exljbris mantida pela operadora (web, e-mail e PDF gerado no servidor).
**Não use arquivos tirados do kit da Adobe Fonts** (Typekit: `typekit.com/eulas` no campo de licença dos metadados, tabelas
`DYNA`/`GDYN`): a licença da Adobe Fonts não permite hospedar os arquivos no próprio servidor nem embuti-los em PDFs
gerados pelo servidor, e esses arquivos vêm recortados (os de 18/11/2026 tinham 212 caracteres). Nem os da Befonts (uso
pessoal).
