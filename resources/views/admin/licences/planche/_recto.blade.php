{{-- Recto de la carte de salle. Le fond (SVG) et la place de chaque élément dépendent du modèle (.m-…). --}}
<div class="card-box front">
    <img class="fond" src="{{ $decor }}" alt="">
    <div class="side-label">LICENCE DE SALLE</div>
    <div class="club-logo">@include('admin.licences.planche._logo')</div>
    <div class="club">
        <small class="ellipsis">Licence de salle · {{ $c['discipline']['label'] ?? '' }}</small>
        <strong class="ellipsis">{{ $c['salle'] ? mb_strtoupper($c['salle']) : 'LICENCE' }}</strong>
        <em class="ellipsis">{{ $c['ligue'] }}</em>
    </div>
    <div class="card-photo">
        @if($c['photo'])<img src="{{ $c['photo'] }}" alt="">@else<span>{{ mb_strtoupper(mb_substr($c['prenom'], 0, 1) . mb_substr($c['nom'], 0, 1)) }}</span>@endif
    </div>
    <div class="ident">
        <span class="ellipsis">{{ $c['prenom'] }}</span>
        <strong class="ellipsis">{{ mb_strtoupper($c['nom']) }}</strong>
    </div>
    <div class="grade-pill ellipsis">{{ $c['grade'] ?: '—' }}</div>
    <div class="infos">
        <div><label>Né(e) le</label><b>{{ $c['birth_date'] ?: '—' }}{{ $c['birth_place'] ? ' à ' . $c['birth_place'] : '' }}</b></div>
        <div><label>Sexe</label><b>{{ $c['gender'] ?: '—' }}</b></div>
        <div><label>Tél.</label><b>{{ $c['phone'] ?: '—' }}</b></div>
        <div><label>Adresse</label><b>{{ $c['adresse'] ?: '—' }}</b></div>
    </div>
    <div class="ref ellipsis">N° {{ $c['reference'] }}</div>
    <div class="motto ellipsis">Courtoisie · Loyauté · Persévérance</div>
    <div class="maitre">
        @if(!empty($c['signature']))<img src="{{ $c['signature'] }}" alt="">@endif
        <span>Le maître</span>
        <b class="ellipsis">{{ $c['signer_name'] ?: '' }}</b>
    </div>
</div>
