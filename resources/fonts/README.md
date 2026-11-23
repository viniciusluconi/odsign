# Fontes do ODSign

Desde 23/11/2026 (pedido do dono) o app, o Superadmin, as páginas de assinatura e as páginas públicas usam a **SF Pro**
(Apple): **SF Pro Text** no corpo e nos controles e **SF Pro Display** nos títulos e números grandes. Os e-mails, as
imagens geradas e os PDFs gerados seguem na **Roboto** (Google, SIL Open Font License 1.1, `OFL-Roboto.txt`), da decisão
de 22/11/2026. Nenhum arquivo vem de serviço externo: tudo sai desta pasta. As cinco fontes manuscritas
(`@fontsource/dancing-script`, `great-vibes`, `allura`, `sacramento` e `caveat`, importadas em `resources/css/app.css`) só
desenham a assinatura digitada. No iPhone, por ora, ficam os estilos nativos do SwiftUI (a própria SF Pro do sistema) com
o tamanho de texto escolhido pelo usuário. O site e a central de ajuda ficam fora deste repositório.

Antes: Roboto em tudo (22 a 23/11/2026); pilha do sistema na web e DejaVu Sans nos PDFs (19 a 22/11/2026); antes ainda
Commissioner, DM Sans, Museo Sans, Mona Sans, Inter e Outfit (`docs/design-system.md#tipografia`).

## Web (`web/sf-pro/`)

Arquivos estáticos do kit "SF Pro — kit web (WOFF2)" enviado pelo dono em 23/11/2026, recorte `woff2-latin` (latim
completo: português, o latino estendido dos nomes, pontuação, R$ e €): `SF-Pro-Text-Regular`, `-RegularItalic`,
`-Medium`, `-Semibold`, `-SemiboldItalic` e `-Bold`, e `SF-Pro-Display-Regular`, `-Semibold` e `-Bold` (`.woff2`, cerca de
80 KB cada; o navegador baixa só os pesos usados na tela). Declarados em `resources/css/fonts.css`, importado por
`resources/css/app.css` e publicado com hash pelo Vite. As pilhas ficam em `resources/css/tokens.css`
(`--ods-font-family` e `--ods-font-display`) e `resources/js/tokens.json`. Para outro peso, copie o arquivo do mesmo kit e
declare a face em `fonts.css`.

**Licença:** os arquivos dizem "Your use of the San Francisco font is subject to the terms of the applicable iOS Software
License Agreement". A Apple licencia a SF Pro para interfaces das plataformas Apple; servi-la como fonte web a todos os
clientes foi decisão do dono, ciente disso, em 23/11/2026. Não reutilize estes arquivos no site, na central de ajuda, nos
e-mails ou nos PDFs sem nova decisão.

Todas as faces declaram métricas verticais fixas (`ascent-override: 95.2148%`, `descent-override: 24.7559%`,
`line-gap-override: 0%`): a ascendente é a do hhea (1950 em 2048) e a descendente é a ascendente menos a altura das
maiúsculas (1950 − 1443 = 507 em 2048), para o texto ficar centrado na linha, com os ícones, em qualquer sistema. Se trocar
os arquivos, confira o hhea e o `sCapHeight` e recalcule (`docs/design-system.md#tipografia`).

## E-mails (`web/`)

`Roboto-latin-normal.woff2`: o arquivo variável do Google Fonts pelo Fontsource (`@fontsource-variable/roboto` 5.3.0,
`roboto-latin-wght-normal.woff2`, eixo de peso de 100 a 900). Entrada própria do Vite (`vite.config.ts`) para seguir no
manifesto: o e-mail (`resources/views/mail/envelope.blade.php`) aponta para ele por `Vite::asset`, com as métricas fixas
da Roboto (`ascent-override: 92.7734%`, `descent-override: 21.6797%`, 1900 e 444 em 2048); sem o manifesto, ou no cliente
que não baixa fontes, fica a próxima da pilha. `Roboto-latin-ext-normal`, `Roboto-latin-italic` e
`Roboto-latin-ext-italic` ficaram da Roboto no app (22 a 23/11/2026) e não são carregados.

## PDFs (raiz desta pasta)

`Roboto-Regular`, `Roboto-Bold` e `Roboto-Italic` (nomes PostScript iguais aos dos arquivos): instâncias de `google/fonts`
`ofl/roboto/Roboto[wdth,wght].ttf` e `Roboto-Italic[wdth,wght].ttf` com `fontTools.varLib.instancer` (wdth 100; wght 400
e 700; o itálico em wght 400), com a tabela `name` e o `usWeightClass` ajustados.

- DomPDF (`resources/views/pdf/certificate.blade.php`, família `Roboto`): Regular no normal, Bold no negrito e Italic no
  itálico. Altura da fonte: ascendente 1900 e descendente −500 em 2048 (hhea), 1,1719 em; o `PdfService` usa
  `fontHeightRatio` 1/1,1719, e as entrelinhas do CSS valem o que está escrito. O teste do selo (`SealService`) usa a
  Regular. O DomPDF guarda as métricas em `storage/fonts` na primeira vez.

## Páginas do documento na TCPDF (`tcpdf/`)

`roboto` e `robotob` (`.php` + `.z` + `.ctg.z`), geradas dos TTF acima com
`TCPDF_FONTS::addTTFfont(<ttf>, 'TrueTypeUnicode', '', 32, <pasta>)`. `App\Services\Pdf\Roboto::register()` as registra
como a família `roboto` (normal e `B`) no carimbo do envelope, nas rubricas, no selo dos campos de assinatura, no texto dos
campos preenchidos e nos PDFs de exemplo da demonstração (`DemoSeeder`, `ReviewAccount`). Ficam fora do Pint (`pint.json`).

## Imagens geradas

`scripts/whatsapp-headers` (cabeçalhos dos modelos do WhatsApp) usa `web/Roboto-latin-normal.woff2`; como regerar, no
README de lá.

## Como regerar

Com `fonttools` (num contêiner `python:3.12-slim`, `pip install fonttools`): `varLib.instancer` como acima. Os WOFF2 vêm
prontos do Fontsource. Depois, os arquivos da TCPDF como acima.

Os tamanhos e pesos de cada papel estão no [design system](../../docs/design-system.md#tipografia).
