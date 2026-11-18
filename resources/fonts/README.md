# Fontes do ODSign

Desde 18/11/2026 (pedido do dono) o ODSign usa uma família só, a **DM Sans** (Colophon Foundry para a Google, SIL Open
Font License 1.1, `OFL-DMSans.txt`), em tudo: app, Superadmin, páginas de assinatura, site, central de ajuda, e-mails,
PDFs gerados (trilha, comprovante, selos e campos preenchidos da TCPDF, PDFs de exemplo), modelo .docx, imagens geradas
(compartilhamento do site e cabeçalhos dos modelos do WhatsApp) e app do iPhone. Nenhuma outra família entra, nem como
reserva: a pilha é sempre `'DM Sans', sans-serif`, e `font-mono` também é a DM Sans. A única exceção são as cinco fontes
manuscritas (`@fontsource/dancing-script`, `great-vibes`, `allura`, `sacramento` e `caveat`), que só desenham a imagem
da assinatura digitada (`resources/js/lib/signature.ts`).

Antes: Museo Sans (18/11/2026, de manhã), Mona Sans (17 e 18/11/2026), Inter e Outfit na web (13 a 17/11/2026) e Museo
Sans nos e-mails e nos PDFs (12 a 17/11/2026).

Origem: os arquivos variáveis do Google Fonts (`google/fonts`, `ofl/dmsans/DMSans[opsz,wght].ttf` e o itálico, versão
4.004), eixos de peso (100 a 1000) e de tamanho óptico (9 a 40).

## Web e e-mails (`web/`)

`DMSans.woff2` e `DMSans-Italic.woff2`: a fonte variável inteira (todos os pesos e o tamanho óptico, que o navegador
ajusta pelo tamanho do texto), recortada para o latino e o latino estendido. Declaradas em `resources/css/fonts.css`,
importado por `resources/css/app.css` e `resources/css/site.css` e publicado com hash pelo Vite (nenhum serviço externo).

O e-mail (`resources/views/mail/envelope.blade.php`) aponta para o mesmo `DMSans.woff2` do build (`Vite::asset` pelo
manifesto); sem o manifesto, ou no cliente que não baixa fontes, fica na sem serifa do cliente.

## PDFs e iPhone (raiz desta pasta)

Instâncias estáticas da variável no tamanho óptico 14 (nomes PostScript `DMSans-Regular`, `-Medium`, `-SemiBold`,
`-Bold` e `-Italic`):

- DomPDF (`resources/views/pdf/certificate.blade.php`): `DMSans-Regular` (normal), `DMSans-Italic` (itálico) e
  `DMSans-SemiBold` (negrito), apelido `Trilha`, e `DMSans-Medium` (dados técnicos, nomes de campo e valores), apelido
  `TrilhaMedia`. Altura da fonte: ascendente 992 e descendente −310 (hhea), 1,302 em; o `PdfService` usa
  `fontHeightRatio` 1/1,302, e as entrelinhas, imagens e `inline-block` do CSS valem o que está escrito. O teste do selo
  (`SealService`) e os PDFs de exemplo das capturas usam os mesmos arquivos.
- App do iPhone: `Regular`, `Medium`, `SemiBold` e `Bold`, copiados para `ios/ODSign/Resources/Fonts` por
  `php ios/scripts/brand.php` (com a licença) e listados em `UIAppFonts` (`ios/project.yml`).

## Páginas do documento na TCPDF (`tcpdf/`)

`dmsans400`, `dmsans500` e `dmsans600` (`.php` + `.z` + `.ctg.z`), geradas dos TTF acima com
`TCPDF_FONTS::addTTFfont(<ttf>, 'TrueTypeUnicode', '', 32, <pasta>)` e renomeadas (o `.php` aponta para os `.z`).
O `PdfService` as carrega com `AddFont('dmsans400', '', <caminho>)` no carimbo do envelope do rodapé de cada página, nas
rubricas, no selo dos campos de assinatura e no texto dos campos preenchidos; os PDFs de exemplo da demonstração
(`DemoSeeder`, `ReviewAccount`) também.

## Imagens geradas

`scripts/site-og` (imagens de compartilhamento do site) e `scripts/whatsapp-headers` (cabeçalhos dos modelos do
WhatsApp) usam `web/DMSans.woff2`; como regerar, nos READMEs de lá.

## Como regerar

Com `fonttools` (num contêiner `python:3.12-slim`, `pip install fonttools brotli`): `varLib.instancer` com
`wght` 400/500/600/700 e `opsz` 14 para os TTF (o itálico em 400), ajustando a tabela `name` para os nomes acima, e
`fontTools.subset` com `flavor='woff2'` e o recorte latino para os WOFF2. Depois, os arquivos da TCPDF como acima.
