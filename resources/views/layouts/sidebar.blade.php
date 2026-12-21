@php
    /**
     * Copie fidèle de dojo-frontend/src/components/Sidebar.jsx :
     * chaque entrée est filtrée par permission ET (optionnellement) par rôle.
     * Rôles en vocabulaire Laravel : superadmin / federation (=ADMIN Spring) / ligue / maitre.
     * Le superadmin voit tout ($u->canSeeMenu court-circuite pour lui).
     */
    $u = Auth::user();
    $menu = fn (?string $perm, ?array $roles = null) => $u && $u->canSeeMenu($perm, $roles);

    $showMensualite = $menu(null, ['maitre']);
    $showCotisations = $menu('COTISATION_MANAGE', ['federation', 'ligue']);
    $showFinances = $showMensualite || $showCotisations;
@endphp
<aside class="col-md-3 col-lg-2 d-md-block sidebar" id="sidebar" style="background-color: var(--sidebar-bg); min-height: calc(100vh - 56px);">
    <div class="position-sticky pt-3">
        <button type="button" id="sidebarCollapseBtn" class="sidebar-collapse-btn" aria-label="{{ __('messages.menu_toggle') }}">
            <i class="fas fa-chevron-left"></i>
        </button>
        <nav class="nav flex-column">

            @if($menu('DASHBOARD_VIEW'))
                <a class="nav-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}">
                    <i class="fas fa-home"></i> <span class="nav-text">{{ __('messages.dashboard') }}</span>
                </a>
            @endif

            @if($menu('DISCIPLE_READ', ['maitre']))
                <a class="nav-link {{ request()->routeIs('admin.disciples.*') ? 'active' : '' }}" href="{{ route('admin.disciples.index') }}">
                    <i class="fas fa-user-check"></i> <span class="nav-text">{{ __('messages.disciples.title') }}</span>
                </a>
            @endif

            @if($menu('DISCIPLE_READ', ['maitre', 'federation', 'ligue']))
                <a class="nav-link {{ request()->routeIs('admin.licences.atelier') ? 'active' : '' }}" href="{{ route('admin.licences.atelier') }}">
                    <i class="fas fa-id-card-clip"></i> <span class="nav-text">{{ __('messages.licence_atelier.menu') }}</span>
                </a>
            @endif

            {{-- Seulement le maître d'une salle mère (des salles en dérivent, rattachées par la ligue). --}}
            @if($menu(null, ['maitre']) && $u?->salle_id && \App\Models\Salle::find($u->salle_id)?->isMere())
                <a class="nav-link {{ request()->routeIs('admin.salles-derivees.*') ? 'active' : '' }}" href="{{ route('admin.salles-derivees.index') }}">
                    <i class="fas fa-sitemap"></i> <span class="nav-text">{{ __('messages.salles_derivees.menu') }}</span>
                </a>
            @endif

            @if($menu(null, ['federation', 'ligue']))
                <a class="nav-link {{ request()->routeIs('admin.salles-arbre.*') ? 'active' : '' }}" href="{{ route('admin.salles-arbre.index') }}">
                    <i class="fas fa-sitemap"></i> <span class="nav-text">{{ __('messages.salles_arbre.menu') }}</span>
                </a>
            @endif

            @if($menu(null, ['federation', 'ligue']))
                <a class="nav-link {{ request()->routeIs('admin.salles-meres.*') ? 'active' : '' }}" href="{{ route('admin.salles-meres.index') }}">
                    <i class="fas fa-house-flag"></i> <span class="nav-text">{{ __('messages.salles_meres.menu') }}</span>
                </a>
                <a class="nav-link {{ request()->routeIs('admin.bureau-ligue.*') ? 'active' : '' }}" href="{{ route('admin.bureau-ligue.index') }}">
                    <i class="fas fa-people-group"></i> <span class="nav-text">{{ __('messages.bureau_ligue.menu') }}</span>
                </a>
            @endif

            @if($menu('DISCIPLE_READ', ['federation', 'ligue']))
                <a class="nav-link {{ request()->routeIs('admin.pratiquants.*') ? 'active' : '' }}" href="{{ route('admin.pratiquants.index') }}">
                    <i class="fas fa-users"></i> <span class="nav-text">{{ __('messages.pratiquants.menu') }}</span>
                </a>
            @endif

            @if($menu('DISCIPLE_READ', ['federation', 'ligue']))
                @php $pendingGrades = \App\Models\GradeChangeRequest::visibleTo($u)->where('statut', 'EN_ATTENTE')->count(); @endphp
                <a class="nav-link {{ request()->routeIs('admin.grade-changes.*') ? 'active' : '' }}" href="{{ route('admin.grade-changes.index') }}">
                    <i class="fas fa-ranking-star"></i> <span class="nav-text">{{ __('messages.grade_governance.menu') }}</span>
                    @if($pendingGrades)<span class="badge bg-warning text-dark ms-1">{{ $pendingGrades }}</span>@endif
                </a>
            @endif

            @if($menu('CEINTURESNOIRES_READ', ['federation', 'ligue']))
                <a class="nav-link {{ request()->routeIs('admin.ceintures-noires.*') ? 'active' : '' }}" href="{{ route('admin.ceintures-noires.index') }}">
                    <i class="fas fa-medal"></i> <span class="nav-text">{{ __('messages.ceintures_noires.title') }}</span>
                </a>
            @endif

            @if($menu('COMPETITION_MANAGE', ['federation', 'ligue']))
                <a class="nav-link {{ request()->routeIs('admin.competitions.*') ? 'active' : '' }}" href="{{ route('admin.competitions.index') }}">
                    <i class="fas fa-trophy"></i> <span class="nav-text">{{ __('messages.competitions.title') }}</span>
                </a>
            @endif

            @if($menu('COMPETITION_MANAGE', ['federation', 'ligue']))
                <a class="nav-link {{ request()->routeIs('admin.selections.*') ? 'active' : '' }}" href="{{ route('admin.selections.index') }}">
                    <i class="fas fa-people-group"></i> <span class="nav-text">{{ __('messages.selections.menu') }}</span>
                </a>
            @endif

            @if($menu(null, ['ligue']))
                <a class="nav-link {{ request()->routeIs('admin.courriers.*') ? 'active' : '' }}" href="{{ route('admin.courriers.index') }}">
                    <i class="fas fa-envelope"></i> <span class="nav-text">{{ __('messages.courriers.menu') }}</span>
                </a>
            @endif

            @if($menu('PASSAGEGRADES_READ'))
                <a class="nav-link {{ request()->routeIs('admin.grade-passages.*') || request()->routeIs('admin.grade-passage-tariffs.*') ? 'active' : '' }}" href="{{ route('admin.grade-passages.soumission') }}">
                    <i class="fas fa-award"></i> <span class="nav-text">{{ __('messages.grade_passages.title') }}</span>
                </a>
            @endif

            @if($showFinances)
                <div class="nav-section-title">{{ __('messages.nav.finances') }}</div>
                @if($showMensualite)
                    <a class="nav-link {{ request()->routeIs('admin.mensualites.*') ? 'active' : '' }}" href="{{ route('admin.mensualites.index') }}">
                        <i class="fas fa-calendar"></i> <span class="nav-text">{{ __('messages.cotisations.title') }}</span>
                    </a>
                    <a class="nav-link {{ request()->routeIs('admin.cartes-salle.*') ? 'active' : '' }}" href="{{ route('admin.cartes-salle.index') }}">
                        <i class="fas fa-id-card"></i> <span class="nav-text">{{ __('messages.cartes_salle.menu') }}</span>
                    </a>
                @endif
                @if($showCotisations)
                    <a class="nav-link {{ request()->routeIs('admin.cotisations-annuelles.*') ? 'active' : '' }}" href="{{ route('admin.cotisations-annuelles.index') }}">
                        <i class="fas fa-wallet"></i> <span class="nav-text">{{ __('messages.cotisations_annuelles.title') }}</span>
                    </a>
                    <a class="nav-link {{ request()->routeIs('admin.licences-regionales.*') ? 'active' : '' }}" href="{{ route('admin.licences-regionales.index') }}">
                        <i class="fas fa-id-card"></i> <span class="nav-text">{{ __('messages.licences_regionales.menu') }}</span>
                    </a>
                @endif
            @endif

            @if($menu('PARAMETRES_READ'))
                <div class="nav-section-title">{{ __('messages.nav.administration') }}</div>
                <a class="nav-link {{ request()->routeIs('admin.settings') || request()->routeIs('admin.permissions.*') || request()->routeIs('admin.users.*') || request()->routeIs('admin.federations.*') || request()->routeIs('admin.ligues.*') || request()->routeIs('admin.salles.*') || request()->routeIs('admin.grades.*') || request()->routeIs('admin.maitres.*') ? 'active' : '' }}" href="{{ route('admin.settings') }}">
                    <i class="fas fa-cog"></i> <span class="nav-text">{{ __('messages.settings') }}</span>
                </a>
            @endif

            {{-- Manuel d'utilisation : visible par tous les utilisateurs connectés, sans restriction de permission. --}}
            @auth
                <a class="nav-link {{ request()->routeIs('admin.documentation*') ? 'active' : '' }}" href="{{ route('admin.documentation') }}">
                    <i class="fas fa-book"></i> <span class="nav-text">{{ __('messages.documentation.title') }}</span>
                </a>
            @endauth

        </nav>
    </div>
</aside>
