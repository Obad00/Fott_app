{{-- Barre d'onglets de /paiement (téléphone). Le client n'est pas encore connecté : pas d'onglets de l'espace client. --}}
@php
    $settings = app(\App\Support\Settings::class);
    $phone = $settings->get('contact_phones', [])[0] ?? null;
    $whatsapp = $settings->get('contact_whatsapp');
@endphp
<nav class="tabbar" aria-label="Menu">
  <a href="/paiement" class="on" aria-current="page"><x-icon name="cash" :size="24" /><span>Paiement</span></a>
  <a href="/connexion" class=""><x-icon name="key" :size="24" /><span>Connexion</span></a>
@if ($phone)
  <a href="{{ phone_tel($phone) }}" class=""><x-icon name="phone" :size="24" /><span>Appeler</span></a>
@endif
@if ($whatsapp)
  <a href="{{ \App\Support\Phone::whatsappLink($whatsapp) }}" class="" rel="noopener"><x-icon name="chat" :size="24" /><span>WhatsApp</span></a>
@endif
</nav>
