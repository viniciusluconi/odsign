# Fontes do ODSign

Desde 22/11/2026 (pedido do dono) o ODSign usa a **Roboto** (Google, SIL Open Font License 1.1, `OFL-Roboto.txt`) no
app, no Superadmin, nas páginas de assinatura, nos e-mails, nas imagens geradas e nos PDFs gerados. Nenhum arquivo vem de
serviço externo: tudo sai desta pasta. As cinco fontes manuscritas (`@fontsource/dancing-script`, `great-vibes`,
`allura`, `sacramento` e `caveat`, importadas em `resources/css/app.css`) só desenham a assinatura digitada. No iPhone,
por ora, ficam os estilos nativos do SwiftUI com o tamanho de texto escolhido pelo usuário. O site e a central de ajuda
ficam fora deste repositório.

Antes: pilha do sistema na web e DejaVu Sans nos PDFs (19 a 22/11/2026); antes ainda Commissioner, DM Sans, Museo Sans,
Mona Sans, Inter e Outfit (`docs/design-system.md#tipografia`).

## Web e e-mails (`web/`)

`Roboto-latin-normal.woff2`, `Roboto-latin-ext-normal.woff2`, `Roboto-latin-italic.woff2` e
`Roboto-latin-ext-italic.woff2`: o arquivo variável do Google Fonts pelo Fontsource (`@fontsource-variable/roboto` 5.3.0,
arquivos `roboto-<recorte>-wght-<estilo>.woff2`, só o eixo de peso, de 100 a 900). Declarados em `resources/css/fonts.css`,
importado por `resources/css/app.css` e publicado com hash pelo Vite. A pilha fica em `resources/css/tokens.css`
(`--ods-font-family`) e `resources/js/tokens.json`.

O e-mail (`resources/views/mail/envelope.blade.php`) aponta para o mesmo `Roboto-latin-normal.woff2` do build
(`Vite::asset` pelo manifesto); sem o manifesto, ou no cliente que não baixa fontes, fica a próxima da pilha.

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
