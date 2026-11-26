{{-- En-tête du bureau (maquette : bur_auj_1). Menu : seulement les pages qui existent. --}}
@php
    $menu = ['/coord' => 'Aujourd’hui', '/coord/suivi' => 'Suivi'];
    $path = '/'.request()->path();
    $current = str_starts_with($path, '/coord/cycle') ? '/coord/suivi' : $path;
@endphp
  <nav class="snav" aria-label="Menu">@foreach ($menu as $href => $label)<a href="{{ $href }}" class="{{ $current === $href ? 'on' : '' }}">{{ $label }}</a>@endforeach</nav>
  <form method="post" action="/deconnexion" class="out">@csrf<button type="submit" class="link"><x-icon name="logout" :size="18" /> Sortir</button></form>
