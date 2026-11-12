{{--
    Selo de assinatura (docs/identidade-visual/11-assinatura-e-evidencias, medidas de odsign_selo.php): moldura só nas
    linhas de cima e da esquerda (o canto reto do símbolo), rótulo em caixa-alta com o símbolo, assinatura desenhada
    (opcional) sobre a linha de base, nome, método e data · ID. Variáveis: $symbol, $label, $name, $method, $when, $id, $image.
--}}
<div class="selo">
    <div class="selo-t"><img src="{{ $symbol }}" alt="">{{ mb_strtoupper($label) }}</div>
    @if ($image)
        <table class="selo-sig"><tr><td><img src="{{ $image }}" alt="Assinatura de {{ $name }}"></td></tr></table>
    @endif
    <div class="selo-n">{{ $name }}</div>
    <div class="selo-m">{{ $method }}</div>
    <div class="selo-f">{{ $when }}@if ($id) · ID {{ $id }}@endif</div>
</div>
