{{-- En-tête du bureau (maquette : bur_auj_1). Partenaires et Réglages : Administrateur seulement. Journal : ouvert depuis Réglages. --}}
@php
    $menu = ['/coord' => 'Aujourd’hui', '/coord/suivi' => 'Suivi', '/coord/clients' => 'Clients', '/coord/livreurs' => 'Livreurs'];
    if (auth('staff')->user()?->can('manage-settings')) {
        $menu['/coord/partenaires'] = 'Partenaires';
        $menu['/coord/reglages'] = 'Réglages';
    }
    $path = '/'.request()->path();
    $current = match (true) {
        str_starts_with($path, '/coord/cycle') => '/coord/suivi',
        str_starts_with($path, '/coord/client') => '/coord/clients',
        str_starts_with($path, '/coord/journal') => '/coord/reglages',
        default => $path,
    };
@endphp
  <nav class="snav" aria-label="Menu">@foreach ($menu as $href => $label)<a href="{{ $href }}" class="{{ $current === $href ? 'on' : '' }}">{{ $label }}</a>@endforeach</nav>
  <div class="out me"><a href="/coord/profil" class="link" @if ($current === '/coord/profil') aria-current="page" @endif><x-icon name="user" :size="18" /> Mon profil</a>
  <form method="post" action="/deconnexion">@csrf<button type="submit" class="link"><x-icon name="logout" :size="18" /> Sortir</button></form></div>
