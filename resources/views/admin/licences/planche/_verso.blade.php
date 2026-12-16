{{-- Verso : sans fond ni cadre (le décalage recto/verso de l'imprimante reste invisible).
     Nom et n° du disciple en tête : chaque dos se rattache à son recto. --}}
<div class="card-box back">
    <div class="back-ref ellipsis">N° {{ $c['reference'] }}</div>
    <div class="back-title"><small></small>GRADES<small></small></div>
    <div class="back-owner ellipsis">{{ $c['prenom'] }} {{ mb_strtoupper($c['nom']) }}</div>
    @include('admin.licences.planche._grades')
</div>
