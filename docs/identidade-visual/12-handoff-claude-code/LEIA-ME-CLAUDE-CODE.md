# ODSign · Identidade visual v2 — handoff para o app

Este documento é o ponto de partida para aplicar no app tudo o que mudou na identidade do ODSign:
logotipo novo, tipografia Museo Sans, selo de assinatura, trilha de evidências em PDF, template de
e-mail e logos do painel SuperAdmin. Os caminhos abaixo são relativos a esta pasta
(`ODSign-identidade-visual/12-handoff-claude-code/`). Mantenha a estrutura da pasta
`ODSign-identidade-visual` ao copiá-la para o repositório (sugestão: `docs/identidade-visual/`).

## Como trabalhar

1. **Levantamento.** Antes de editar, localize no código onde o app usa: arquivos de logo e favicon,
   ícones do app/PWA, fontes (Plus Jakarta Sans, Geist Mono ou outras), cores fixas, templates de
   e-mail, a geração do PDF da trilha de assinaturas (TCPDF) e o painel SuperAdmin.
2. **Plano.** Proponha as mudanças em etapas (marca → tokens e fontes → componentes → e-mails →
   trilha em PDF → SuperAdmin) e confirme antes de começar.
3. **Implementação.** Uma etapa por vez, em uma branch própria. Não mude regras de negócio, fluxos de
   assinatura, textos jurídicos nem a ordem das operações no PDF (a assinatura digital ICP-Brasil da
   plataforma continua sendo a última operação).
4. **Verificação.** Rode os testes existentes e gere uma trilha de um envelope de teste para comparar,
   página a página, com `../11-assinatura-e-evidencias/modelo-pdf/odsign-trilha-exemplo.pdf`.

## O que mudou

| Item | Antes | Agora |
|---|---|---|
| Tipografia | Plus Jakarta Sans + Geist Mono | Museo Sans em tudo (dados técnicos com algarismos tabulares) |
| Logotipo | Desenhado sobre Plus Jakarta Sans | Redesenhado sobre Museo Sans 700; símbolo e pingo em gota mantidos |
| Selo de assinatura | Caixa azul-clara com barra lateral | Selo próprio: canto reto (linhas de cima e da esquerda), quase monocromático |
| Trilha de evidências | Layout atual da TCPDF | Novo modelo A4 de 3 páginas, com a marca oficial ICP-Brasil |
| E-mail | Template v1.0 | Template v1.1 com Museo Sans e logo nova |
| SuperAdmin | Logo anterior + selo | Mesmo sistema com o logotipo novo |

As cores não mudaram.

## Mapa de arquivos

| O quê | Onde |
|---|---|
| Fontes Museo Sans, 100 a 900 + itálicos: WOFF2 (web), TTF, arquivos prontos da TCPDF e OTF originais | `../00-fontes/` (veja o `LEIA-ME.txt` de lá) |
| Logo horizontal (cor, negativo, nanquim, branco · SVG e PNG) | `../01-horizontal/` |
| Logo vertical | `../02-vertical/` |
| Símbolo (ultramar, nanquim, branco, luz) | `../03-simbolo/` |
| Logotipo sem símbolo | `../04-logotipo/` |
| Logos do SuperAdmin (horizontal e vertical × 4 cores) | `../05-superadmin/` |
| Favicon e ícones do app | `../06-icone-app/` |
| Imagens de perfil para redes sociais | `../07-redes-sociais/` |
| Template de e-mail (Handlebars), exemplo e imagens | `../08-email/` |
| Selo, modelo da trilha (HTML/PDF), código TCPDF, marca ICP-Brasil | `../11-assinatura-e-evidencias/` (veja o `LEIA-ME.txt` de lá) |
| Tokens (CSS e JSON) | `design-tokens/tokens.css`, `design-tokens/tokens.json` |
| Pranchas do canvas (imagens de referência) | `referencias/01-logo-principal.png` … `referencias/11-selo-variacoes.png` |

## Cores

| Token | Hex | Uso |
|---|---|---|
| Ultramar | `#2F4BE3` | Símbolo, ações, links |
| Nanquim | `#0E132F` | Logotipo, textos, fundos escuros |
| Luz | `#8EA5FD` | Símbolo e destaques sobre Nanquim |
| Névoa | `#E9EEFF` | Superfícies e estados selecionados |
| Grafite | `#575D6F` | Texto secundário e legendas |
| Selo | `#098356` | Status assinado e válido |

Apoio: `#DDE3FF` (texto sobre Ultramar), `#C9D2FA` (texto sobre Nanquim), `#2A3046` (texto corrido),
`#3C4258` (texto secundário em documentos), `#E4E3E4` (linhas da interface), `#F0EEF4` (linhas de
tabela), `#DADCE3` e `#F4F5F9` (linhas e fundo de destaque da trilha). Proporção de uso: 60% branco,
25% Nanquim, 10% Ultramar, 5% cores de apoio. Contraste: branco sobre Ultramar 6,5:1; branco sobre
Nanquim 18,2:1; Luz sobre Nanquim 7,8:1; branco sobre Selo 4,8:1. Veja `referencias/04-paleta.png`.

## Marca

- **Versões.** Horizontal em cor é a preferencial, sobre fundos claros. Negativo (símbolo em Luz,
  logotipo branco) sobre fundos escuros. Nanquim para uma cor só. Branco sobre Ultramar e imagens
  escuras. Vertical para espaços quadrados ou estreitos. Símbolo sozinho para avatar, favicon e ícone.
- **Proporções.** Unidade x = altura do símbolo ÷ 4. Símbolo 4x, altura das maiúsculas 3x, espaço
  entre símbolo e logotipo 1,5x. Área de proteção: 2x livres em volta.
- **Tamanho mínimo.** Horizontal com 96 px (24 mm) de largura; símbolo com 16 px (6 mm).
- **Não fazer.** Distorcer, girar, trocar as cores, aplicar sombras ou efeitos, redesenhar o
  logotipo com a fonte (use sempre os arquivos). Veja `referencias/03-construcao-e-uso.png`.
- **Web.** Prefira os SVG. Os PNG servem para e-mail e lugares que não aceitam SVG.
- **Ícones** (`../06-icone-app/`): `favicon.svg` (troca para Luz no modo escuro), `favicon.ico` (48 px),
  `favicon-32.png`, `apple-touch-icon.png` (180 px), `icon-192.png` e `icon-512.png` (manifest PWA),
  `odsign-app-icon-1024.png`, `odsign-app-icon-escuro-1024.png` e `odsign-app-icon-loja-1024.png`.

```html
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="icon" href="/favicon.ico" sizes="48x48">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<link rel="manifest" href="/site.webmanifest"> <!-- icons: icon-192.png, icon-512.png -->
<meta name="theme-color" content="#2F4BE3">
```

## Tipografia

- **Museo Sans** é a única família. Pesos: 300 para textos, 500 para destaques, 700 para títulos,
  900 para números de impacto.
- **Escala.** Display 56/64 · 700 · −2% · Título 32/40 · 700 · −1% · Corpo 16/26 · 300 ·
  Legenda 13/20 · 500 · Rótulo 12/16 · 700 · caixa-alta · +10%.
- **Dados técnicos** (códigos, hashes, IDs, datas): Museo Sans 500 com
  `font-variant-numeric: tabular-nums`. Substitui a Geist Mono.
- **Pesos antigos.** Se o CSS atual usa 400/600/800, o `tokens.css` mapeia por faixa de peso:
  400 → 300, 500 → 500, 600 a 800 → 700, 900 → 900. Em código novo, use os pesos 300/500/700/900.
- **Arquivos** (conversão autorizada pelo ODSign). Web: `../00-fontes/woff2/` (o `tokens.css` já
  aponta para eles). PDF: `../00-fontes/tcpdf/`, fontes prontas para a TCPDF (`museosans300`,
  `museosans500`, `museosans700` etc.; itálicos com sufixo `i`). TrueType em `../00-fontes/ttf/` e
  os OTF originais na raiz de `../00-fontes/`.

## Componentes (referência: `referencias/06-aplicacoes.png`)

- **Canto reto.** O canto superior esquerdo reto do símbolo é o traço da marca: use
  `border-radius: 0 r r r` em selos, marcadores numerados, caixas de destaque e no botão do e-mail.
- **Barra superior.** 64 px de altura, logo horizontal com 112 × 24 px, links de 14 px (ativo em
  Ultramar 700, inativos em Grafite 500), linha inferior `#E4E3E4`.
- **Botão principal.** Fundo Ultramar, texto branco 14 px 700, altura 40 px, padding 0 16 px,
  raio 8 px. No e-mail, o botão é Luz com texto Nanquim 15 px 700 e canto reto (`0 10px 10px 10px`).
- **Status.** Pílula (raio 999 px), 12 px 700, padding 4 × 10 px: Assinado (Selo, texto branco),
  Aguardando N de M (Névoa, texto Ultramar), Rascunho (`#F0EFF0`, texto Grafite).
- **Tabelas.** Linhas de 52 px, divisória `#F0EEF4`, título da seção 16 px 700.
- **Cartões.** Borda 1 px `#E4E3E4`, raio 10 px, sem sombra.
- **Marcadores numerados.** 22 a 26 px, Ultramar com número branco 700, canto reto.

## Trilha de evidências (PDF)

**Fonte da verdade:** `../11-assinatura-e-evidencias/modelo-pdf/odsign-trilha-modelo.html` (CSS em
px a 96 px/pol.: mm = px × 0,2646; pt de fonte = px × 0,75) e o PDF/PNG ao lado. Todos os dados do
modelo são fictícios.

**Em todas as páginas.** A4. Margens laterais de 72 px (19 mm); cabeçalho a 52 px (13,8 mm) do topo
com o logo horizontal em cor (20 px / 5,3 mm de altura) à esquerda e, à direita, "Trilha de
assinaturas" (8,6 pt, 700) e "Gerada em DD/MM/AAAA às HH:MM:SS · GMT −03:00 (Brasília) · vX.Y.Z"
(7,5 pt, Grafite), com linha `#DADCE3` abaixo. Rodapé com linha acima: símbolo de 10 px + "ODSign ·
Envelope {id}" à esquerda e "Página X de Y da trilha" à direita (7,1 pt, Grafite).

**Página 1 · documento e assinaturas.** Rótulo "DOCUMENTO", nome do arquivo (16,5 pt, 700), linha de
status (marcador Selo + "Concluído · N de N assinaturas"), grade com Envelope, Remetente, Conta,
Páginas ("N do documento + Y desta trilha"), Criado em e Concluído em. Caixa `#F4F5F9` com canto reto:
hash SHA-256 do documento original, texto de verificação e QR Code (19 mm) para
`https://app.odsign.com.br/verificar` (na TCPDF: `write2DBarcode(..., 'QRCODE,M', ...)`). Seção
"Assinaturas" (título 11,25 pt 700 com linha Nanquim de 1,5 px): para cada signatário, à esquerda
nome, papel · contato e as linhas Autenticação, Assinou em, IP e Navegador; à direita, o selo.

**Página 2 · histórico e certificação.** Tabela "Histórico do envelope" (data e hora · evento, com
o nome do participante em 700 · IP alinhado à direita). Seção "Certificação e validade jurídica":
quadro com borda `#DADCE3` e canto reto, com a marca oficial ICP-Brasil (vertical positiva, 62 px /
16,4 mm de largura, `../11-assinatura-e-evidencias/marca-icp-brasil/icp-brasil-vertical-positiva.svg`),
o título "Documento assinado digitalmente com certificado ICP-Brasil" e as linhas Titular,
Certificado emitido por, Aplicada em, Carimbo do tempo e Como verificar. Abaixo, os textos jurídicos
**iguais aos do PDF atual**.

**Página 3 · anexos de autenticação.** Por signatário: fotos do documento (frente e verso) com tipo,
SHA-256 abreviado e data da captura; imagem da assinatura desenhada, quando houver.

**Paginação.** Cabeçalho e rodapé em todas as páginas. O bloco de cada signatário não se divide entre
páginas; o histórico pode continuar na página seguinte, com o título junto da primeira linha; os anexos
começam em página nova. "Y" é o total de páginas da trilha.

**Selo do signatário** (`../11-assinatura-e-evidencias/tcpdf/odsign_selo.php`, testado na TCPDF
6.11.4): `odsign_selo($pdf, $x, $y, $dados)` desenha o selo e devolve a altura em mm;
`odsign_selo_linha()` faz a versão de uma linha para o rodapé das páginas do documento. Rótulo
"Assinado eletronicamente", ou "Assinado digitalmente" quando o signatário usa o próprio certificado
ICP-Brasil. Texto do método: "Código por SMS", "Código por WhatsApp", "Código por e-mail",
"Documento pessoal fotografado", "Assinatura desenhada na tela" (com a imagem), "Certificado digital
ICP-Brasil"; vários métodos na mesma linha ("Código por WhatsApp e documento pessoal"). Medidas e
variações: `referencias/10-selo-anatomia.png` e `referencias/11-selo-variacoes.png`.

**Implementação sugerida na TCPDF.** Subclasse com `Header()`/`Footer()` para cabeçalho e rodapé;
fontes prontas de `../00-fontes/tcpdf/` (copie para a pasta de fontes da TCPDF ou carregue com
`AddFont('museosans700', '', '.../museosans700.php')`); `ImageSVG` para logo,
símbolo e marca ICP-Brasil; `RoundedRect($x, $y, $w, $h, $r, '1110')` para as caixas com canto reto
(na TCPDF a ordem dos cantos é superior direito, inferior direito, inferior esquerdo, superior
esquerdo). Use os mesmos dados que a trilha atual já registra.

## E-mail

`../08-email/odsign-email-base.html` é o layout único de todos os e-mails (variáveis Handlebars
documentadas no topo do arquivo). Versão 1.1: fonte Museo Sans por `@font-face` quando a variável
opcional `url_fontes` aponta para os WOFF2 hospedados (copie `../00-fontes/woff2/` para o servidor;
Segoe UI, Helvetica e Arial ficam como reserva) e
logo nova em `img/odsign-logo-email.png` (296 × 65, exibida com 148 px). Mantenha os textos atuais de
cada modelo. Exemplo preenchido: `../08-email/exemplo-documento-concluido.html`; prévia:
`../08-email/preview-email.png`; regras: `referencias/09-email.png`.

## SuperAdmin

Use `../05-superadmin/`: horizontal em cor na barra superior clara; vertical negativa na barra lateral
escura. Mínimos: horizontal com 32 px de altura (cerca de 270 px de largura); vertical com 120 px de
largura. Veja `referencias/08-superadmin.png`.

## Critérios de aceite

- [ ] Logo, favicon e ícones novos em todas as telas, no manifest, nos e-mails, na trilha e no SuperAdmin.
- [ ] Nenhuma referência a Plus Jakarta Sans ou Geist Mono no app.
- [ ] Cores e raios vindos dos tokens, sem hex soltos novos.
- [ ] Trilha de um envelope de teste igual ao modelo (estrutura, tipografia, selo, marca ICP-Brasil ≥ 5 mm).
- [ ] Textos jurídicos e ordem das operações do PDF inalterados.
- [ ] Testes existentes passando.

## Depende de decisão do ODSign

- Aval do jurídico para exibir a marca ICP-Brasil na trilha (o manual de uso da marca do ITI define
  cores e tamanhos, mas não diz quem pode usá-la).
