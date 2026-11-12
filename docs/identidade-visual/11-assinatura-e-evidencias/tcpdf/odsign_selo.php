<?php
/**
 * ODSign · Selo de assinatura para TCPDF (testado na 6.11.4)
 *
 * odsign_selo()        selo completo, usado na trilha de evidências ao lado de cada signatário
 * odsign_selo_linha()  selo em uma linha, para o rodapé das páginas do documento
 *
 * As medidas seguem o modelo desenhado a 96 px por polegada (1 px = 0,2646 mm).
 * Unidade da TCPDF: milímetros (padrão do construtor new TCPDF('P', 'mm', 'A4')).
 *
 * Fontes: use os arquivos já convertidos para a TCPDF em 00-fontes/tcpdf (museosans300, museosans500,
 * museosans700 e os demais pesos). Copie-os para a pasta de fontes da TCPDF (K_PATH_FONTS) ou registre
 * com ->AddFont('museosans700', '', '/caminho/00-fontes/tcpdf/museosans700.php').
 * Itálicos: museosans300i etc., usados com SetFont('museosans300', 'I').
 * Os TTF de origem estão em 00-fontes/ttf, para gerar de novo com TCPDF_FONTS::addTTFfont().
 */

const ODSIGN_PX = 25.4 / 96;

/**
 * Desenha o selo completo com o canto superior esquerdo em ($x, $y) e devolve a altura usada (mm).
 *
 * $dados = [
 *   'rotulo'     => 'Assinado eletronicamente',  // 'Assinado digitalmente' quando o signatário usa o próprio certificado ICP-Brasil
 *   'nome'       => 'Renata Okada',
 *   'metodo'     => 'Documento pessoal fotografado',
 *   'data'       => '10/11/2026 10:48:12',
 *   'id'         => '9F9F7FE6F0E4',
 *   'assinatura' => null,                         // opcional: caminho da imagem desenhada na tela (.png transparente ou .svg)
 *   'mono'       => false,                        // true: símbolo em Nanquim, para impressão a uma cor
 * ];
 * $opcoes = ['largura' => mm, 'fontes' => ['300' => ..., '500' => ..., '700' => ...], 'simbolo' => caminho, 'simbolo_nanquim' => caminho]
 */
function odsign_selo(TCPDF $pdf, float $x, float $y, array $dados, array $opcoes = []): float
{
    $px = ODSIGN_PX;
    $largura = $opcoes['largura'] ?? 252 * $px;                       // 66,7 mm
    $fonte = ($opcoes['fontes'] ?? []) + ['300' => 'museosans300', '500' => 'museosans500', '700' => 'museosans700'];
    $simbolo = !empty($dados['mono'])
        ? ($opcoes['simbolo_nanquim'] ?? __DIR__ . '/odsign-simbolo-nanquim.svg')
        : ($opcoes['simbolo'] ?? __DIR__ . '/odsign-simbolo.svg');
    $nanquim = [14, 19, 47];
    $grafite = [87, 93, 111];
    $texto2  = [60, 66, 88];
    $linhaBase = [201, 205, 216];

    $borda = 1.5 * $px;                       // moldura: 1,5 px
    $xt = $x + 12 * $px;                      // recuo do texto: 12 px
    $wt = $largura - 12 * $px;
    $estado = [$pdf->getCellPaddings(), $pdf->getCellHeightRatio()];
    $pdf->setCellPaddings(0, 0, 0, 0);

    // 1 · rótulo: símbolo de 12 px + texto em caixa-alta (700, 8,5 px, espacejamento +10%)
    $cy = $y + $borda + 9 * $px;
    $pdf->ImageSVG($simbolo, $xt, $cy, 12 * $px, 12 * $px);
    $pdf->SetFont($fonte['700'], '', 8.5 * 0.75);
    $pdf->setFontSpacing(0.85 * $px);
    $pdf->SetTextColorArray($grafite);
    $pdf->SetXY($xt + 18 * $px, $cy);
    $pdf->Cell($wt - 18 * $px, 12 * $px, mb_strtoupper($dados['rotulo'] ?? 'Assinado eletronicamente', 'UTF-8'), 0, 0, 'L', false, '', 0, false, 'T', 'M');
    $pdf->setFontSpacing(0);
    $cy += 12 * $px;

    // 2 · assinatura desenhada (opcional): até 42 px de altura, sobre uma linha de base de 1 px
    if (!empty($dados['assinatura']) && is_file($dados['assinatura'])) {
        $cy += 4 * $px;
        $caixaW = $wt - 12 * $px;
        $caixaH = 42 * $px;
        [$iw, $ih] = odsign_proporcao_imagem($dados['assinatura']);
        $h = $caixaH;
        $w = $ih > 0 ? $h * $iw / $ih : $caixaW;
        if ($w > $caixaW) { $w = $caixaW; $h = $w * $ih / $iw; }
        $topo = $cy + $caixaH - $h;           // alinhada à esquerda e embaixo, sobre a linha
        if (preg_match('/\.svg$/i', $dados['assinatura'])) {
            $pdf->ImageSVG($dados['assinatura'], $xt, $topo, $w, $h);
        } else {
            $pdf->Image($dados['assinatura'], $xt, $topo, $w, $h, '', '', '', true, 300);
        }
        $cy += $caixaH + 1 * $px;
        $pdf->SetLineStyle(['width' => 1 * $px, 'cap' => 'butt', 'join' => 'miter', 'dash' => 0, 'color' => $linhaBase]);
        $pdf->Line($xt, $cy + 0.5 * $px, $xt + $caixaW, $cy + 0.5 * $px);
        $cy += 1 * $px;
    }

    // 3 · nome do signatário (700, 14 px, entrelinha 18 px)
    $cy += 6 * $px;
    $pdf->SetFont($fonte['700'], '', 14 * 0.75);
    $pdf->setCellHeightRatio(18 / 14);
    $pdf->SetTextColorArray($nanquim);
    $pdf->MultiCell($wt, 18 * $px, $dados['nome'] ?? '', 0, 'L', false, 1, $xt, $cy, true, 0, false, false, 0, 'T');
    $cy = $pdf->GetY();

    // 4 · método de autenticação (300, 10,5 px, entrelinha 14 px)
    $cy += 1 * $px;
    $pdf->SetFont($fonte['300'], '', 10.5 * 0.75);
    $pdf->setCellHeightRatio(14 / 10.5);
    $pdf->SetTextColorArray($texto2);
    $pdf->MultiCell($wt, 14 * $px, $dados['metodo'] ?? '', 0, 'L', false, 1, $xt, $cy, true, 0, false, false, 0, 'T');
    $cy = $pdf->GetY();

    // 5 · data e hora + ID (500, 9,5 px, entrelinha 12 px)
    $cy += 5 * $px;
    $pdf->SetFont($fonte['500'], '', 9.5 * 0.75);
    $pdf->setCellHeightRatio(12 / 9.5);
    $pdf->SetTextColorArray($grafite);
    $pdf->MultiCell($wt, 12 * $px, trim(($dados['data'] ?? '') . ' · ID ' . ($dados['id'] ?? '')), 0, 'L', false, 1, $xt, $cy, true, 0, false, false, 0, 'T');
    $cy = $pdf->GetY() + 1 * $px;

    // moldura: só as linhas de cima e da esquerda (o canto reto do símbolo)
    $altura = $cy - $y;
    $pdf->SetLineStyle(['width' => $borda, 'cap' => 'butt', 'join' => 'miter', 'dash' => 0, 'color' => $nanquim]);
    $pdf->Line($x, $y + $borda / 2, $x + $largura, $y + $borda / 2);
    $pdf->Line($x + $borda / 2, $y, $x + $borda / 2, $y + $altura);

    $pdf->setCellPaddings($estado[0]['L'], $estado[0]['T'], $estado[0]['R'], $estado[0]['B']);
    $pdf->setCellHeightRatio($estado[1]);
    return $altura;
}

/**
 * Selo em uma linha: "Assinado eletronicamente por Nome · data · ID". Devolve [largura, altura] em mm.
 */
function odsign_selo_linha(TCPDF $pdf, float $x, float $y, array $dados, array $opcoes = []): array
{
    $px = ODSIGN_PX;
    $fonte = ($opcoes['fontes'] ?? []) + ['300' => 'museosans300', '700' => 'museosans700'];
    $simbolo = $opcoes['simbolo'] ?? __DIR__ . '/odsign-simbolo.svg';
    $rotulo = ($dados['rotulo'] ?? 'Assinado eletronicamente') . ' por ';
    $resto = ' · ' . ($dados['data'] ?? '') . ' · ID ' . ($dados['id'] ?? '');
    $tam = 9 * 0.75;
    $estado = $pdf->getCellPaddings();
    $pdf->setCellPaddings(0, 0, 0, 0);

    $pdf->SetFont($fonte['300'], '', $tam);
    $w1 = $pdf->GetStringWidth($rotulo);
    $w3 = $pdf->GetStringWidth($resto);
    $pdf->SetFont($fonte['700'], '', $tam);
    $w2 = $pdf->GetStringWidth($dados['nome'] ?? '');

    $ty = $y + 1 * $px + 4 * $px;             // borda de 1 px + respiro de 4 px
    $tx = $x + 1 * $px + 7 * $px;
    $pdf->ImageSVG($simbolo, $tx, $ty + 1 * $px, 10 * $px, 10 * $px);
    $tx += 16 * $px;
    $pdf->SetTextColor(60, 66, 88);
    $pdf->SetFont($fonte['300'], '', $tam);
    $pdf->SetXY($tx, $ty);
    $pdf->Cell($w1, 12 * $px, $rotulo, 0, 0, 'L', false, '', 0, false, 'T', 'M');
    $pdf->SetTextColor(14, 19, 47);
    $pdf->SetFont($fonte['700'], '', $tam);
    $pdf->Cell($w2, 12 * $px, $dados['nome'] ?? '', 0, 0, 'L', false, '', 0, false, 'T', 'M');
    $pdf->SetTextColor(60, 66, 88);
    $pdf->SetFont($fonte['300'], '', $tam);
    $pdf->Cell($w3, 12 * $px, $resto, 0, 0, 'L', false, '', 0, false, 'T', 'M');

    $largura = ($tx - $x) + $w1 + $w2 + $w3 + 10 * $px;
    $altura = 1 * $px + 4 * $px + 12 * $px + 1 * $px;
    $pdf->SetLineStyle(['width' => 1 * $px, 'cap' => 'butt', 'join' => 'miter', 'dash' => 0, 'color' => [14, 19, 47]]);
    $pdf->Line($x, $y + 0.5 * $px, $x + $largura, $y + 0.5 * $px);
    $pdf->Line($x + 0.5 * $px, $y, $x + 0.5 * $px, $y + $altura);
    $pdf->setCellPaddings($estado['L'], $estado['T'], $estado['R'], $estado['B']);
    return [$largura, $altura];
}

/** Largura e altura proporcionais de um PNG/JPG (getimagesize) ou de um SVG (viewBox). */
function odsign_proporcao_imagem(string $arquivo): array
{
    if (preg_match('/\.svg$/i', $arquivo)) {
        $svg = (string) file_get_contents($arquivo);
        if (preg_match('/viewBox="\s*[-\d.]+[\s,]+[-\d.]+[\s,]+([\d.]+)[\s,]+([\d.]+)\s*"/', $svg, $m)) {
            return [(float) $m[1], (float) $m[2]];
        }
        return [4, 1];
    }
    $info = @getimagesize($arquivo);
    return $info ? [(float) $info[0], (float) $info[1]] : [4, 1];
}
