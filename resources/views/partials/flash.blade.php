{{-- Messages en haut d'écran, comme la maquette : vert (flash-ok) ou rouge avec toutes les erreurs (flash-bad). --}}
@if (session('status'))
<div class="flash flash-ok" role="status"><x-icon name="check" /><p>{{ session('status') }}</p></div>
@endif
@if ($errors->any())
<div class="flash flash-bad" role="alert"><x-icon name="alert" /><div>@foreach ($errors->all() as $message)<p>{{ $message }}</p>@endforeach @if ($errors->has('registered'))<p><a href="/retrouver">Retrouver mon espace</a></p>@endif</div></div>
@endif
