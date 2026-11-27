@php
    $pill = match ($status) {
        \App\Enums\SubscriptionStatus::Active => ['pill-ok', 'Abonné'],
        \App\Enums\SubscriptionStatus::Unpaid => ['pill-warn', 'À payer'],
        \App\Enums\SubscriptionStatus::Paused => ['pill-info', 'En pause'],
        \App\Enums\SubscriptionStatus::Expired => ['pill-muted', 'Terminé'],
        \App\Enums\SubscriptionStatus::Cancelled => ['pill-muted', 'Résilié'],
        \App\Enums\SubscriptionStatus::NoFollowUp => ['pill-muted', 'Sans suite'],
        default => ['pill-muted', '—'],
    };
@endphp
<span class="pill {{ $pill[0] }}">{{ $pill[1] }}</span>
