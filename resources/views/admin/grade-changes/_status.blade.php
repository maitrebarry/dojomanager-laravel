@php $map = ['EN_ATTENTE' => ['warning text-dark', 'fa-hourglass-half'], 'ACCEPTEE' => ['success', 'fa-check'], 'REFUSEE' => ['danger', 'fa-xmark'], 'ANNULEE' => ['secondary', 'fa-rotate-left']]; @endphp
<span class="badge bg-{{ $map[$statut][0] ?? 'secondary' }}"><i class="fas {{ $map[$statut][1] ?? 'fa-circle' }} me-1"></i>{{ __('messages.grade_governance.status_' . $statut) }}</span>
@if(!empty($used))<span class="badge text-bg-light border ms-1"><i class="fas fa-check-double me-1"></i>{{ __('messages.grade_governance.used') }}</span>@endif
