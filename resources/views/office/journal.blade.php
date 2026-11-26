{{-- /coord/journal — ajout V1 : journal complet, filtrable (objet, acteur, dates). Administrateur et Coordinateur. --}}
@php use App\Support\Dates; @endphp
@extends('layouts.app', ['bodyClass' => 'wide', 'brandHref' => '/coord'])

@section('title', 'Journal · FOTT')

@section('header')
  @include('office._header')
@endsection

@section('content')
      @include('partials.flash')
      <div class="page-head"><div><p class="eyebrow">{{ $logs->total() }} ligne{{ $logs->total() > 1 ? 's' : '' }}</p><h1>Journal</h1></div></div>
      <form method="get" class="inl search">
        <select name="objet" aria-label="Objet"><option value="">Tous les objets</option>@foreach (\App\Http\Controllers\Office\JournalController::SUBJECTS as $k => $l)<option value="{{ $k }}" @selected(($filters['objet'] ?? '') === $k)>{{ $l }}</option>@endforeach</select>
        <select name="acteur" aria-label="Acteur"><option value="">Tous les acteurs</option><option value="client" @selected(($filters['acteur'] ?? '') === 'client')>Clients</option><option value="systeme" @selected(($filters['acteur'] ?? '') === 'systeme')>Système</option><option value="staff" @selected(($filters['acteur'] ?? '') === 'staff')>Tout le bureau</option>@foreach ($team as $m)<option value="staff:{{ $m->id }}" @selected(($filters['acteur'] ?? '') === 'staff:'.$m->id)>{{ $m->name }}</option>@endforeach</select>
        <input type="date" name="du" value="{{ $filters['du'] ?? '' }}" aria-label="Du"><input type="date" name="au" value="{{ $filters['au'] ?? '' }}" aria-label="Au">
        <button class="btn btn-sm btn-dark" type="submit">Filtrer</button></form>
      <div class="table mt"><table><thead><tr><th>Quand</th><th>Action</th><th>Par</th><th>Objet</th><th>Motif</th></tr></thead><tbody>
        @forelse ($logs as $log)<tr><td class="nw">{{ Dates::when($log->created_at) }}</td><td><b>{{ $log->action }}</b></td><td>{{ $log->actorName() }}</td>
          <td>{{ \App\Http\Controllers\Office\JournalController::SUBJECTS[$log->subject_type ?? 'aucun'] ?? $log->subject_type }}@if ($log->subject_type === 'cycle') · <a href="/coord/cycle/{{ $log->subject_id }}">voir</a>@elseif ($log->subject_type === 'client') · <a href="/coord/client/{{ $log->subject_id }}">voir</a>@endif</td><td>{{ $log->reason }}</td></tr>
        @empty<tr><td colspan="5">Aucune ligne.</td></tr>@endforelse</tbody></table></div>
      @if ($logs->hasPages())<p class="fine">@if ($logs->previousPageUrl())<a href="{{ $logs->previousPageUrl() }}">← Plus récent</a>@endif @if ($logs->nextPageUrl()) <a href="{{ $logs->nextPageUrl() }}">Plus ancien →</a>@endif</p>@endif
@endsection
