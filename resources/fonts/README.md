# Fontes do ODSign

**Windows 11 no aplicativo e no Superadmin (26/11/2026, pedido do dono).** Lá a interface usa a **Segoe UI Variable**
do próprio Windows (Text no texto, Display nos títulos), chamada pelo nome da família instalada e nunca servida: a
licença da Microsoft não permite distribuir a Segoe. Fora do Windows entra a **Selawik** (`web/selawik/`), a fonte aberta
da Microsoft feita para substituir a Segoe UI, com as mesmas larguras e métricas (SIL Open Font License 1.1, texto em
`web/selawik/OFL.txt`). Os WOFF2 são os da versão 1.01 (github.com/microsoft/Selawik, "Selawik_Release.zip"), sem
alteração: Light (300), Semilight (350), Regular (400), Semibold (600) e Bold (700), cerca de 15 KB cada, com o latim
completo do português (sem o sinal de menos U+2212, que cai na fonte seguinte). Métricas verticais nativas, como no
Windows. As pilhas ficam em `resources/css/tokens.css` (`--win-font-text` e `--win-font-display`), e
`resources/css/workspace.css` as põe no lugar da Amazon Ember dentro de `:root[data-ods-workspace]`.

O resto (assinatura, páginas públicas, e-mails, PDFs e imagens geradas) segue como abaixo.

Desde 25/11/2026 (decisão do dono) o app, o Superadmin, as páginas de assinatura, as páginas públicas, os e-mails, tudo o
que o ODSign gera em PDF e as imagens geradas usam a **Amazon Ember** (Dalton Maag para a Amazon): **Amazon Ember** no texto e **Amazon Ember
Display** nos títulos. Vieram do kit "Amazon Typefaces Complete Font Set" (março de 2020) enviado pelo dono.

**Licença.** O guia do kit (`Amazon-Ember-Licensing-Guidelines.pdf`) libera as fontes às equipes internas da Amazon, e os
arquivos dizem "Modification of this file requires prior written permission from Dalton Maag Ltd." (EULA em
daltonmaag.com/eula). O ODSign não é da Amazon: o dono foi avisado em 25/11/2026, decidiu usar mesmo assim e assumiu o
risco. Para reduzir a modificação, os WOFF2 da web são os do kit, sem alteração; só a Medium foi reempacotada de TTF para
WOFF2 (mesmas tabelas), e a TCPDF converte os TTF para o formato dela, como faz com qualquer fonte.

As fontes do próprio arquivo enviado para assinatura nunca mudam. A Roboto saiu de vez em 25/11/2026 (arquivos e pilhas).
Nenhum arquivo vem de serviço externo: tudo sai desta pasta. As cinco fontes manuscritas
(`@fontsource/dancing-script`, `great-vibes`, `allura`, `sacramento` e `caveat`, importadas em `resources/css/app.css`) só
desenham a assinatura digitada. No iPhone ficam os estilos nativos do SwiftUI com o tamanho de texto escolhido pelo
usuário. O site e a central de ajuda ficam fora deste repositório.

Antes: Inter Tight, Sanchez e Slabo no app, Arial nos e-mails e Arimo nos PDFs (algumas horas de 25/11/2026); SF Pro no
app e Roboto nos e-mails e PDFs (23 a 25/11/2026); Roboto em tudo (22 a 23/11/2026); pilha do sistema na web e DejaVu Sans
nos PDFs (19 a 22/11/2026); antes ainda Commissioner, DM Sans, Museo Sans, Mona Sans, Inter e Outfit
(`docs/design-system.md#tipografia`).

## Web (`web/amazon-ember/`)

Do `amazon_typography_webfonts.zip` do kit, sem alteração: `AmazonEmber_W_Rg` (400), `AmazonEmber_W_RgIt` (400 itálico),
`AmazonEmber_W_SBd` (600), `AmazonEmber_W_Bd` (700), `AmazonEmberDisplay_W_Rg` (400), `AmazonEmberDisplay_W_Md` (500) e
`AmazonEmberDisplay_W_Bd` (700). `AmazonEmber_Md` (500) é o `Ember/Amazon-Ember-Medium.ttf` do kit salvo em WOFF2 com
`fontTools` (o kit não traz a Medium em WOFF2). Juntas, cerca de 420 KB; o navegador só baixa os pesos que a página usa.
Têm algarismos tabulares (`tnum`). O 600 dos títulos (Display) sai na Bold, e os itálicos fora do 400 no oblíquo sintético.
Declarados em `resources/css/fonts.css`, importado por `resources/css/app.css` e publicado com hash pelo Vite. As pilhas
ficam em `resources/css/tokens.css` (`--ods-font-family` com a Amazon Ember e `--ods-font-display` com a Display) e
`resources/js/tokens.json`.

Todas as faces declaram métricas verticais fixas (`line-gap-override: 0%`, `ascent-override: 97.3%` e
`descent-override: 28%`): a ascendente é a do hhea (973 em 1000) e a descendente é a ascendente menos a altura das
maiúsculas (973 − 693 = 280), para o texto ficar centrado na linha, com os ícones, em qualquer sistema. Se trocar os
arquivos, confira o hhea e o `sCapHeight` e recalcule (`docs/design-system.md#tipografia`).

## E-mails

`resources/views/mail/envelope.blade.php` declara no `<head>` a Amazon Ember 400, 500, 600 e 700 (os WOFF2 acima, que o
`vite.config.ts` publica como entradas próprias, pelo `Vite::asset`), e os estilos inline usam
`'Amazon Ember', Arial, Helvetica, sans-serif`. Apple Mail, Mail do iPhone, Outlook no Mac e Thunderbird baixam a fonte;
Gmail e Outlook no Windows mostram a Arial. O tema de `resources/views/vendor/mail/html/themes/default.css` usa a mesma
pilha, sem `@font-face`.

## PDFs gerados (raiz desta pasta)

`AmazonEmber_Rg`, `AmazonEmber_Bd` e `AmazonEmber_RgIt` (`.ttf`): os da pasta `Ember/` do kit, sem alteração.

- DomPDF (`resources/views/pdf/certificate.blade.php`, família `Amazon Ember`): Regular no normal, Bold no negrito e
  Italic no itálico. Altura da fonte: ascendente 973 e descendente −224 em 1000 (hhea), 1,197 em; o `PdfService` usa
  `fontHeightRatio` 1/1,197, e as entrelinhas do CSS valem o que está escrito. O teste do selo (`SealService`) usa a
  Regular. O DomPDF guarda as métricas em `storage/fonts` na primeira vez.
- TCPDF (`tcpdf/`): `amazonember` e `amazonemberb` (`.php` + `.z` + `.ctg.z`), geradas dos TTF acima (copiados como
  `amazonember.ttf` e `amazonemberb.ttf`) com `TCPDF_FONTS::addTTFfont(<ttf>, 'TrueTypeUnicode', '', 32, <pasta>)`.
  `App\Services\Pdf\PdfFont::register()` as registra como a família `amazonember` (normal e `B`) no carimbo do envelope,
  nas rubricas, no selo dos campos de assinatura, no texto dos campos preenchidos e nos PDFs de exemplo da demonstração
  (`DemoSeeder`, `ReviewAccount`). Ficam fora do Pint (`pint.json`).

## Imagens geradas

`scripts/whatsapp-headers` (cabeçalhos dos modelos do WhatsApp, em `public/whatsapp`) usa a Amazon Ember Regular no texto
e a Display Regular e Bold no título, os WOFF2 de `web/amazon-ember`; como regerar, no README de lá.

Os tamanhos e pesos de cada papel estão no [design system](../../docs/design-system.md#tipografia).
