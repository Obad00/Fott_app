{{-- Pesée ou correction du poids. $action : URL ; $withReason : correction (motif obligatoire). --}}
<form method="post" action="{{ $action }}" class="inl">@csrf
  <input name="weight" inputmode="numeric" value="{{ $value ?? '' }}" required aria-label="Poids (kg)" placeholder="kg" size="4">
  <select name="accord" aria-label="Réponse du client s’il y a un dépassement"><option value="">Si dépassement : réponse du client ?</option><option value="oui">Le client accepte</option><option value="non">Le client refuse</option></select>
  @if (! empty($withReason))<input name="reason" placeholder="Motif" required aria-label="Motif">@endif
  <button class="btn btn-sm btn-dark" type="submit">{{ ! empty($withReason) ? 'Corriger' : 'Peser' }}</button></form>
