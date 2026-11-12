<?php
/**
 * Gera exemplo-selos.pdf com as variações do selo ODSign (dados fictícios).
 * uso: php exemplo-selos.php [vendor/autoload.php] [pasta das fontes da TCPDF]
 * As fontes já convertidas para a TCPDF ficam em 00-fontes/tcpdf (padrão deste exemplo).
 */
require $argv[1] ?? __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/odsign_selo.php';
$pastaFontes = $argv[2] ?? __DIR__ . '/../../00-fontes/tcpdf';

$pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);
$pdf->SetMargins(0, 0, 0);
$pdf->SetAutoPageBreak(false);
$pdf->SetTitle('ODSign · selos de assinatura (exemplo)');
foreach (['museosans300', 'museosans500', 'museosans700'] as $f) {
    $pdf->AddFont($f, '', $pastaFontes ? "$pastaFontes/$f.php" : '');
}
$pdf->SetFont('museosans300', '', 9);
$pdf->AddPage();
$px = ODSIGN_PX;

$pdf->SetFont('museosans700', '', 15 * 0.75);
$pdf->SetTextColor(14, 19, 47);
$pdf->Text(19, 16, 'Selo de assinatura ODSign · variações');

$selos = [
    ['rotulo' => 'Assinado eletronicamente', 'nome' => 'Thiago Mendes', 'metodo' => 'Código por SMS', 'data' => '10/11/2026 09:40:41', 'id' => '4C2E9A71B05D'],
    ['rotulo' => 'Assinado eletronicamente', 'nome' => 'Carlos Eduardo Lima', 'metodo' => 'Código por WhatsApp', 'data' => '10/11/2026 11:02:55', 'id' => '1D7B3F08C6A2'],
    ['rotulo' => 'Assinado eletronicamente', 'nome' => 'Renata Okada', 'metodo' => 'Documento pessoal fotografado', 'data' => '10/11/2026 10:48:12', 'id' => '9F9F7FE6F0E4'],
    ['rotulo' => 'Assinado digitalmente', 'nome' => 'Paulo Henrique Souza', 'metodo' => 'Certificado digital ICP-Brasil · e-CPF A3', 'data' => '10/11/2026 15:20:09', 'id' => 'B3C9E0F27A41'],
    ['rotulo' => 'Assinado eletronicamente', 'nome' => 'Carlos Eduardo Lima', 'metodo' => 'Assinatura desenhada na tela', 'data' => '10/11/2026 11:02:55', 'id' => '1D7B3F08C6A2', 'assinatura' => __DIR__ . '/assinatura-exemplo.svg'],
    ['rotulo' => 'Assinado eletronicamente', 'nome' => 'Renata Okada', 'metodo' => 'Documento pessoal fotografado', 'data' => '10/11/2026 10:48:12', 'id' => '9F9F7FE6F0E4', 'mono' => true],
];
$x0 = 19; $col = 66.7 + 12; $y = 28;
foreach (array_chunk($selos, 2) as $linha) {
    $alt = 0;
    foreach ($linha as $i => $d) {
        $alt = max($alt, odsign_selo($pdf, $x0 + $i * $col, $y, $d));
    }
    $y += $alt + 12;
}
odsign_selo_linha($pdf, $x0, $y + 2, ['nome' => 'Renata Okada', 'data' => '10/11/2026 10:48', 'id' => '9F9F7FE6F0E4']);
$pdf->Output(__DIR__ . '/exemplo-selos.pdf', 'F');
echo "ok\n";
