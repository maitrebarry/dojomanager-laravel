{{-- Logo de la fédération (taekwondo), sinon les initiales de la discipline. --}}
@if($logoSrc && ($c['discipline']['key'] ?? '') === 'taekwondo')
    <img src="{{ $logoSrc }}" alt="">
@else
    <b>{{ mb_strtoupper(mb_substr($c['discipline']['label'] ?? 'DM', 0, 3)) }}</b>
@endif
