# Identidade visual do ODSign (v2)

Logotipos, ícones, modelos de e-mail e de PDF, campanhas e o handoff para o código. As regras que o app segue estão em
`docs/design-system.md` (cores, marca, tipografia, ícones e celular); os arquivos oficiais usados pelo app ficam em
`public/brand` e nunca são redesenhados com a fonte.

| Pasta | O que tem |
|---|---|
| `00-fontes` | Museo Sans, a fonte do pacote original da marca (OTF, WOFF2, TTF e TCPDF), fora de uso desde 18/11/2026: o ODSign usa a Google Sans Flex nas telas, a Inter nos e-mails e a Arial nos PDFs (`resources/fonts/README.md`) |
| `01-horizontal` a `04-logotipo` | logotipo horizontal, vertical, símbolo e versões |
| `05-superadmin` | o selo SUPERADMIN da barra lateral |
| `06-icone-app` | ícone do app do iPhone |
| `07-redes-sociais` | avatares e capas |
| `08-email` | o template de e-mail (v1.1) e exemplos |
| `09-campanha-inicial`, `10-reel`, `13-youtube`, `14-trailer` | campanha de lançamento, vídeos e canal |
| `11-assinatura-e-evidencias` | o modelo A4 da trilha de assinaturas e do comprovante |
| `12-handoff-claude-code` | o handoff para o código (tokens e referências) |

## ODSign e Orvya (decisão de 01/12/2026)

O ODSign e o Orvya são produtos independentes da mesma empresa, a Orvya Digital. Não há regra de separação entre eles
(a de 18/11/2026 saiu): podem dividir servidor, infraestrutura e contas (Google Ads, Google Play, Codemagic). A marca
do ODSign continua própria (logotipos de `public/brand`). No produto, o Orvya segue como um aplicativo conectado pela
conexão OAuth 2.0, API v1 e webhooks, como qualquer outro. Os dados legais da pessoa jurídica (razão social, CNPJ e endereço) aparecem só onde a lei pede
(documentos legais, rodapé do site, titular do selo ICP-Brasil e vendedor da App Store), lidos de `App\Support\LegalInfo`,
nunca escritos nos modelos e materiais de marca, que usam "[Razão social da empresa responsável]" ou o nome do produto.
