# Fontes do ODSign

Desde 17/11/2026 o ODSign usa uma família só, a **Mona Sans** (GitHub, github.com/github/mona-sans), no app, no
Superadmin, nas páginas de assinatura, no site, na central de ajuda, nos e-mails, nos PDFs gerados, nas imagens geradas
(compartilhamento do site e cabeçalhos dos modelos do WhatsApp) e no app do iPhone. Antes: Inter e Outfit na web (de 13
a 17/11/2026) e Museo Sans nos e-mails e nos PDFs (até 17/11/2026; os arquivos saíram do repositório e seguem no
histórico do git e em `docs/identidade-visual/00-fontes`).

| Peso | Uso |
|---|---|
| 400 (Regular) | texto corrido (`font-normal`) |
| 500 (Medium) | rótulos, legendas, subtítulos e dados técnicos com algarismos tabulares (`font-medium`) |
| 600 (SemiBold) | títulos, display e ênfases (`font-semibold`); negrito da trilha e dos selos em PDF |
| 700 (Bold) | ênfases fortes (`font-bold`); títulos e botão dos e-mails |

## Web e e-mails

Pacote npm `@fontsource/mona-sans` 5.3.0 (os arquivos do Google Fonts, recortados por alfabeto: latino, latino
estendido e vietnamita), importado por `resources/css/app.css` e `resources/css/site.css` nos pesos 400, 400 itálico,
500, 600 e 700 e publicado com hash pelo Vite (nenhum serviço externo). Peso novo = import novo nos dois arquivos.

O e-mail (`resources/views/mail/envelope.blade.php`) aponta para os arquivos latinos 400, 500, 600 e 700 do mesmo build
(`Vite::asset` pelo manifesto): se um desses pesos sair dos imports, o e-mail cai no fallback (`'Segoe UI'`, Helvetica,
Arial).

## PDFs (raiz desta pasta)

TTF estáticos oficiais da versão 2.0.27, do `mona-sans-static-v2.0.27.zip` em github.com/github/mona-sans/releases
(SHA-256 do zip `aa44edb86d4848f071ff0b36bbb79041eacf23f5b6ea9b2ff65463e35281b4c3`), sem nenhuma alteração:

- `MonaSans-Regular.ttf` (normal), `MonaSans-Italic.ttf` (itálico) e `MonaSans-SemiBold.ttf` (negrito), apelido
  `Trilha`, e `MonaSans-Medium.ttf` (dados técnicos, nomes de campo e valores), apelido `TrilhaMedia`, em
  `resources/views/pdf/certificate.blade.php`. O DomPDF só registra `format('truetype')` e só conhece normal e negrito
  por família, por isso o 500 tem apelido próprio.
- Altura da fonte no DomPDF: ascendente 1090 e descendente −320 (tabela hhea), 1,41 em. O `PdfService` usa
  `fontHeightRatio` 1/1,41 para as entrelinhas do CSS valerem o que está escrito (com a Museo Sans eram 1,2 em e 1/1,2).
  Imagens e `inline-block` com `vertical-align` em comprimento são posicionados pela altura inteira da fonte, não pela
  linha de base: os valores da trilha somam 0,21 × o corpo do texto para ficarem onde o modelo põe.

## Páginas do documento na TCPDF (`tcpdf/`)

`monasans400`, `monasans500` e `monasans600` (`.php` + `.z` + `.ctg.z`), geradas pela própria TCPDF a partir dos TTF
acima (Regular, Medium e SemiBold), sobre cópias chamadas `monasans400.ttf`, `monasans500.ttf` e `monasans600.ttf` (o
nome do arquivo vira o nome da fonte):

```php
TCPDF_FONTS::addTTFfont('/tmp/x/monasans400.ttf', 'TrueTypeUnicode', '', 32, resource_path('fonts/tcpdf').'/');
```

Usadas pelo `PdfService` no carimbo do envelope do rodapé de cada página (o "selo em linha"), nas rubricas e no selo dos
campos de assinatura, carregadas com `AddFont('monasans400', '', <caminho>)`. Substituem as antigas Museo Sans 300, 500
e 700, na mesma ordem.

## App do iPhone e imagens geradas

- `ios/ODSign/Resources/Fonts`: os arquivos latinos 400, 500, 600 e 700 do `@fontsource/mona-sans`, desempacotados de
  WOFF para TTF (as mesmas tabelas) por `php ios/scripts/brand.php`, com a licença ao lado.
- `scripts/site-og` (imagem de compartilhamento do site) e `scripts/whatsapp-headers` (cabeçalhos dos modelos do
  WhatsApp): os arquivos latinos 300 (título) e 500 (destaque e texto) do `@fontsource/mona-sans`; como regerar, nos
  READMEs de lá.

## Licença

SIL Open Font License 1.1, com o nome reservado "Mona" (`LICENSE-MonaSans.txt`, a do pacote oficial; o
`@fontsource/mona-sans` traz a mesma). Permite usar, incorporar em PDFs e distribuir com o software; os arquivos não
podem ser vendidos sozinhos, e uma versão modificada da fonte não pode usar o nome reservado. Os documentos gerados com
ela (PDFs, imagens) não ficam sujeitos à licença.
