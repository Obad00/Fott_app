{{-- Barre d'onglets du bureau, en bas de l'écran sur téléphone. « Plus » ouvre Partenaires et Réglages (admin), Mon profil, Sortir. Journal : depuis Réglages. --}}
@php
    $path = '/'.request()->path();
    $current = match (true) {
        str_starts_with($path, '/coord/cycle') => '/coord/suivi',
        str_starts_with($path, '/coord/client') => '/coord/clients',
        str_starts_with($path, '/coord/reglages'), str_starts_with($path, '/coord/journal') => '/coord/reglages',
        default => $path,
    };
    $tabs = [['/coord', 'home', 'Aujourd’hui'], ['/coord/suivi', 'washer', 'Suivi'], ['/coord/clients', 'user', 'Clients'], ['/coord/livreurs', 'truck', 'Livreurs']];
    $more = [];
    if (auth('staff')->user()?->can('manage-settings')) {
        $more[] = ['/coord/partenaires', 'users', 'Partenaires'];
        $more[] = ['/coord/reglages', 'gear', 'Réglages'];
    }
    $more[] = ['/coord/profil', 'user', 'Mon profil'];
    $moreOn = in_array($current, array_column($more, 0), true);
@endphp
<nav class="tabbar" aria-label="Menu">
@foreach ($tabs as [$href, $icon, $label])
  <a href="{{ $href }}" class="{{ $current === $href ? 'on' : '' }}" @if ($current === $href) aria-current="page" @endif><x-icon :name="$icon" :size="24" /><span>{{ $label }}</span></a>
@endforeach
  <details class="tab-more">
    <summary class="{{ $moreOn ? 'on' : '' }}"><x-icon name="menu" :size="24" /><span>Plus</span></summary>
    <div class="tab-sheet">
@foreach ($more as [$href, $icon, $label])
      <a href="{{ $href }}" class="{{ $current === $href ? 'on' : '' }}"><x-icon :name="$icon" :size="20" /><span>{{ $label }}</span></a>
@endforeach
      <form method="post" action="/deconnexion">@csrf<button type="submit"><x-icon name="logout" :size="20" /><span>Sortir</span></button></form>
    </div>
  </details>
</nav>
