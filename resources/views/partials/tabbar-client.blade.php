{{-- Barre d'onglets du client, en bas de l'écran sur téléphone (comme une application). --}}
@php
    $path = '/'.request()->path();
    $tabs = [
        ['/client', 'home', 'Accueil', $path === '/client'],
        ['/client/collecte', 'bag', 'Collecte', str_starts_with($path, '/client/collecte')],
        ['/client/profil', 'user', 'Profil', str_starts_with($path, '/client/profil')],
    ];
@endphp
<nav class="tabbar" aria-label="Menu">
@foreach ($tabs as [$href, $icon, $label, $on])
  <a href="{{ $href }}" class="{{ $on ? 'on' : '' }}" @if ($on) aria-current="page" @endif><x-icon :name="$icon" :size="24" /><span>{{ $label }}</span></a>
@endforeach
</nav>
