{{-- Maquette : pub_ret.html (numéro) et pub_ret_code.html (code). Écarts V1 : pas de WhatsApp, FOTT transmet le code. --}}
@extends('layouts.app', ['bodyClass' => 'narrow', 'brandHref' => '/', 'back' => $phone ? '/retrouver?changer=1' : '/'])

@section('title', 'Retrouver mon espace · FOTT')

@section('content')
      <section class="sheet">
        <p class="eyebrow">Déjà inscrit</p>
        <h1>Retrouver mon espace</h1>
        @include('partials.flash')
@if (! $phone)
        <form method="post" action="/retrouver" class="form">@csrf
            <div class="field @error('phone') bad @enderror"><label for="f-phone">Votre téléphone</label>
  <input id="f-phone" name="phone" type="tel" value="{{ old('phone') }}" placeholder="77 123 45 67" autocomplete="tel" inputmode="tel" required @error('phone') aria-invalid="true" @enderror maxlength="120">
  </div>
            <button class="btn btn-primary btn-xl" type="submit"><x-icon name="chat" /><span>Demander mon code</span></button></form>
@else
        <div class="note"><x-icon name="chat" /><p>Si ce numéro est inscrit, FOTT vous contacte au <b>{{ phone_display($phone) }}</b> avec votre code.</p></div>
          <form method="post" action="/retrouver/code" class="form">@csrf<input type="hidden" name="phone" value="{{ $phone }}">
            <div class="field code @error('code') bad @enderror"><label for="f-code">Code reçu</label>
  <input id="f-code" name="code" type="text" value="" placeholder="123456" autocomplete="one-time-code" inputmode="numeric" required @error('code') aria-invalid="true" @enderror maxlength="6">
  </div>
            <button class="btn btn-primary btn-xl" type="submit"><x-icon name="check" /><span>Entrer</span></button></form>
          @if ($mainPhone)<p class="fine center">Pas de code ? Appelez le {{ phone_display($mainPhone) }}.</p>@endif
@endif
      </section>
@endsection
