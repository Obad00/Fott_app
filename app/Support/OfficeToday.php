<?php

namespace App\Support;

use App\Enums\CallResult;
use App\Enums\CycleStep;
use App\Enums\IncidentStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\SubscriptionStatus;
use App\Models\Client;
use App\Models\Cycle;
use App\Models\Incident;
use App\Models\Laundry;
use App\Models\LoginCode;
use App\Models\Payment;
use App\Models\Subscription;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Page « Aujourd'hui » du bureau : ce qu'il y a à faire, les compteurs, et le nombre affiché
 * dans le titre de l'onglet (« (3) Aujourd'hui · FOTT »). Sert aussi à la route JSON /coord/etat.
 */
class OfficeToday
{
    /** Fenêtre des abonnements à renouveler : se terminent dans 7 jours, ou terminés depuis 7 jours au plus. */
    public const RENEWAL_DAYS = 7;

    /** @return Collection<int, Subscription> abonnements « à payer » (nouveaux inscrits) */
    public function unpaid(): Collection
    {
        return Subscription::with(['client.quartier', 'plan'])
            ->where('status', SubscriptionStatus::Unpaid)
            ->orderBy('created_at')->orderBy('id')
            ->get();
    }

    /**
     * Abonnements qui se terminent dans les 7 jours, ou terminés depuis 7 jours au plus,
     * dont le client n'a pas déjà un abonnement suivant (renouvelé ou à payer).
     *
     * @return Collection<int, Subscription>
     */
    public function renewals(): Collection
    {
        $today = CarbonImmutable::today();

        return Subscription::with(['client', 'plan'])
            ->whereIn('status', [SubscriptionStatus::Active, SubscriptionStatus::Expired])
            ->whereBetween('ends_on', [$today->subDays(self::RENEWAL_DAYS)->toDateString(), $today->addDays(self::RENEWAL_DAYS)->toDateString()])
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('subscriptions as next')
                ->whereColumn('next.client_id', 'subscriptions.client_id')
                ->whereColumn('next.id', '>', 'subscriptions.id')
                ->whereIn('next.status', [SubscriptionStatus::Active->value, SubscriptionStatus::Unpaid->value]))
            ->orderBy('ends_on')
            ->get();
    }

    /** @return Collection<int, Cycle> collectes prévues sans livreur */
    public function toAssign(): Collection
    {
        return Cycle::with('client.quartier')
            ->where('step', CycleStep::Planned)
            ->whereNull('courier_id')
            ->orderBy('pickup_date')->orderBy('slot')->orderBy('id')
            ->get();
    }

    /**
     * Codes « Retrouver mon espace » encore valables (le plus récent par numéro), avec le client.
     *
     * @return Collection<int, array{code: LoginCode, client: ?Client}>
     */
    public function loginCodes(): Collection
    {
        $codes = LoginCode::query()->pending()->orderByDesc('id')->get()->unique('phone')->values();
        $clients = Client::whereIn('phone', $codes->pluck('phone'))->get()->keyBy('phone');

        return $codes->map(fn (LoginCode $c) => ['code' => $c, 'client' => $clients[$c->phone] ?? null]);
    }

    /** @return Collection<int, Incident> problèmes ouverts, du plus ancien au plus récent */
    public function incidents(): Collection
    {
        return Incident::with(['client', 'cycle'])
            ->where('status', IncidentStatus::Open)
            ->orderBy('created_at')->orderBy('id')
            ->get();
    }

    /** @return Collection<int, Cycle> livraisons à confirmer par appel (« Il conteste » sort de la carte) */
    public function toConfirm(): Collection
    {
        return Cycle::with('client')
            ->where('step', CycleStep::DroppedOff)
            ->where(fn ($q) => $q->whereNull('call_result')->orWhere('call_result', '!=', CallResult::Disputed))
            ->orderBy('dropped_off_at')->orderBy('id')
            ->get();
    }

    /** @return Collection<int, Payment> dépassements à encaisser */
    public function overages(): Collection
    {
        return Payment::with(['client', 'cycle'])
            ->where('type', PaymentType::Overage)
            ->where('status', PaymentStatus::Due)
            ->orderBy('created_at')->orderBy('id')
            ->get();
    }

    /** @return Collection<int, Payment> paiements reçus aujourd'hui (bloc « Payés aujourd'hui ») */
    public function paidToday(): Collection
    {
        return Payment::with(['client', 'subscription.plan', 'verifier'])
            ->where('status', PaymentStatus::Received)
            ->where('paid_at', '>=', CarbonImmutable::today())
            ->orderByDesc('paid_at')
            ->get();
    }

    /**
     * Réglages indispensables encore vides (numéros FOTT, blanchisserie active). Affiché à l'Administrateur.
     *
     * @return list<string>
     */
    public function missingSetup(): array
    {
        $settings = app(Settings::class);
        $missing = [];
        if (! $settings->get('contact_phones')) {
            $missing[] = 'téléphones FOTT';
        }
        if (! $settings->get('contact_whatsapp')) {
            $missing[] = 'WhatsApp FOTT';
        }
        if (! $settings->get('payment_number')) {
            $missing[] = 'numéro Wave / Orange Money';
        }
        if (! Laundry::active()->exists()) {
            $missing[] = 'une blanchisserie active';
        }

        return $missing;
    }

    /** @return array{subscribers: int, inProgress: int, weekend: int} */
    public function kpis(): array
    {
        $today = CarbonImmutable::today();
        $saturday = $today->isWeekend() ? ($today->isSaturday() ? $today : $today->subDay()) : $today->next('Saturday');

        return [
            'subscribers' => Subscription::active()
                ->where('starts_on', '<=', $today->toDateString())->where('ends_on', '>=', $today->toDateString())
                ->distinct()->count('client_id'),
            'inProgress' => Cycle::whereIn('step', [CycleStep::PickedUp, CycleStep::AtLaundry, CycleStep::OutForDelivery, CycleStep::DroppedOff])->count(),
            'weekend' => Cycle::where('step', CycleStep::Planned)
                ->whereBetween('pickup_date', [$saturday->toDateString(), $saturday->addDay()->toDateString()])->count(),
        ];
    }

    /**
     * Tout ce qu'affiche la page, et le nombre de choses à faire (titre de l'onglet).
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        $data = [
            'codes' => $this->loginCodes(),
            'incidents' => $this->incidents(),
            'toConfirm' => $this->toConfirm(),
            'overages' => $this->overages(),
            'unpaid' => $this->unpaid(),
            'renewals' => $this->renewals(),
            'toAssign' => $this->toAssign(),
            'paidToday' => $this->paidToday(),
            'kpis' => $this->kpis(),
        ];
        $data['todo'] = $data['codes']->count() + $data['incidents']->count() + $data['toConfirm']->count()
            + $data['unpaid']->count() + $data['overages']->count() + $data['renewals']->count() + $data['toAssign']->count();

        return $data;
    }

    /** Empreinte de l'état (pour recharger la page quand quelque chose change). Aucune donnée personnelle. */
    public function fingerprint(array $data): string
    {
        return substr(sha1(json_encode([
            $data['codes']->map(fn ($c) => $c['code']->id)->all(),
            $data['incidents']->pluck('id')->all(),
            $data['toConfirm']->map(fn ($c) => $c->id.':'.$c->called_at?->timestamp)->all(),
            $data['overages']->map(fn ($p) => $p->id.':'.$p->amount)->all(),
            $data['unpaid']->pluck('id')->all(),
            $data['renewals']->pluck('id')->all(),
            $data['toAssign']->pluck('id')->all(),
            $data['paidToday']->pluck('id')->all(),
            $data['kpis'],
        ])), 0, 16);
    }
}
