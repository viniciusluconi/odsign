# Fontes do ODSign

O app e o site definem a pilha do sistema em `resources/css/tokens.css`. Os e-mails repetem a pilha nos estilos inline. No iPhone, os estilos nativos do SwiftUI respeitam o tamanho de texto escolhido pelo usuário.

Os PDFs são gerados no servidor. DomPDF e TCPDF já incluem DejaVu Sans e incorporam os caracteres usados ao arquivo. As assinaturas digitadas são desenhadas com as fontes manuscritas importadas em `resources/css/app.css`.

Os tamanhos e pesos de cada papel estão no [design system](../../docs/design-system.md#tipografia).
