<?php

namespace App\Support;

use App\Enums\ActorType;
use App\Enums\CycleStep;
use App\Enums\IncidentCategory;
use App\Enums\IncidentStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Models\AuditLog;
use App\Models\Cycle;
use App\Models\Incident;
use App\Models\Payment;
use App\Models\Staff;
use App\Models\Subscription;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Dépassement de forfait : une seule règle pour la pesée, la correction du poids et la résolution d'un refus.
 *
 * Dépassement = poids pesé − kilos restants de la période du passage (autres passages non annulés).
 * Prix du kilo figé sur le passage à la première pesée (overage_price_per_kg).
 * - accord du client : paiement « depassement » à « a_payer » (montant ajusté tant qu'il n'est pas reçu) ;
 * - refus : pas de paiement, problème « refus » ouvert (le lavage est bloqué tant qu'il est ouvert) ;
 * - plus de dépassement : paiements « a_payer » → « annule », refus ouvert résolu automatiquement.
 * Un paiement déjà « recu » n'est jamais modifié ni remboursé : l'écart est journalisé et affiché au bureau.
 *
 * À appeler DANS une transaction où l'abonnement (niveau 1) puis le passage (niveau 2) sont déjà verrouillés.
 * Elle verrouille ensuite les paiements du passage (niveau 4) puis ses problèmes (niveau 5).
 */
class Overage
{
    public function __construct(private Settings $settings) {}

    /** Kilos restants dans la période du passage, sans compter ce passage. */
    public function remainingKg(Subscription $subscription, Cycle $cycle): int
    {
        $period = $subscription->periodAt($cycle->pickup_date);
        if (! $period) {
            return 0;
        }
        $used = (int) $subscription->cycles()
            ->where('id', '!=', $cycle->id)
            ->where('step', '!=', CycleStep::Cancelled)
            ->whereBetween('pickup_date', [$period->start->toDateString(), $period->end->toDateString()])
            ->sum('weight_kg');

        return max(0, $subscription->quota_kg - $used);
    }

    /**
     * Applique un poids pesé. $accepted : réponse du client si dépassement (null = pas encore demandée).
     *
     * @return array{over: int, price: int} kilos en plus et prix du kilo figé
     */
    public function apply(Staff $staff, Subscription $subscription, Cycle $cycle, int $weighed, ?bool $accepted, bool $closeRefusal = true): array
    {
        $price = $cycle->overage_price_per_kg ?? $this->settings->int('overage_price_per_kg', 1000);
        $over = max(0, $weighed - $this->remainingKg($subscription, $cycle));

        // Une correction garde l'accord déjà donné ; sinon, il faut la réponse du client.
        if ($over > 0 && $accepted === null) {
            $accepted = $cycle->overage_accepted === true ? true : null;
        }
        if ($over > 0 && $accepted === null) {
            throw ValidationException::withMessages(['accord' => 'Dépassement de '.$over.' kg ('.Money::fcfa($over * $price).') : indiquez la réponse du client.']);
        }

        $cycle->fill([
            'weighed_kg' => $weighed,
            'weight_kg' => $weighed,
            'overage_price_per_kg' => $price,
            'overage_kg' => $over,
            'overage_accepted' => $over > 0 ? $accepted : null,
            'overage_accepted_at' => $over > 0 && $accepted ? ($cycle->overage_accepted_at ?? now()) : null,
        ])->save();

        $payments = Payment::where('cycle_id', $cycle->id)->where('type', PaymentType::Overage)->orderBy('id')->lockForUpdate()->get();

        if ($over > 0 && $accepted) {
            $this->setDue($staff, $cycle, $payments, $over * $price);
            if ($closeRefusal) {
                $this->resolveRefusal($staff, $cycle, 'Le client accepte le dépassement.');
            }
        } else {
            $this->setDue($staff, $cycle, $payments, 0);
            if ($over > 0) {
                $this->openRefusal($staff, $cycle, $over, $price);
            } else {
                $this->resolveRefusal($staff, $cycle, 'Plus de dépassement après pesée ou correction du poids.');
            }
        }

        return ['over' => $over, 'price' => $price];
    }

    /**
     * Fixe le montant dû pour le dépassement. Paiement « a_payer » : ajusté, ou « annule » à 0.
     * Paiement déjà « recu » : jamais touché ; l'écart éventuel est journalisé.
     *
     * @param  Collection<int, Payment>  $payments  déjà verrouillés
     */
    public function setDue(Staff $staff, Cycle $cycle, $payments, int $due): void
    {
        $received = (int) $payments->where('status', PaymentStatus::Received)->sum('amount');
        $pending = $payments->where('status', PaymentStatus::Due);

        if ($received > 0) {
            foreach ($pending as $p) {
                $p->update(['status' => PaymentStatus::Cancelled]);
                AuditLog::record('Dépassement annulé', $staff, $p, 'Un paiement a déjà été reçu');
            }
            if ($received !== $due) {
                AuditLog::record('Écart sur dépassement', $staff, $cycle, 'Rien n’est remboursé automatiquement', ['reçu' => $received, 'dû' => $due]);
            }

            return;
        }

        if ($due === 0) {
            foreach ($pending as $p) {
                $p->update(['status' => PaymentStatus::Cancelled]);
                AuditLog::record('Dépassement annulé', $staff, $p, 'Dépassement tombé à 0');
            }

            return;
        }

        $current = $pending->first();
        if ($current) {
            if ($current->amount !== $due) {
                $before = $current->amount;
                $current->update(['amount' => $due]);
                AuditLog::record('Dépassement ajusté', $staff, $current, null, ['avant' => $before, 'après' => $due]);
            }
            foreach ($pending->slice(1) as $extra) {
                $extra->update(['status' => PaymentStatus::Cancelled]);
            }

            return;
        }

        $payment = Payment::create([
            'client_id' => $cycle->client_id,
            'subscription_id' => $cycle->subscription_id,
            'cycle_id' => $cycle->id,
            'type' => PaymentType::Overage,
            'amount' => $due,
            'status' => PaymentStatus::Due,
        ]);
        AuditLog::record('Dépassement facturé', $staff, $payment, 'Accord du client', ['kg' => $cycle->overage_kg, 'prix_kg' => $cycle->overage_price_per_kg]);
    }

    /** Écart entre ce qui a été reçu et ce qui est dû (positif : trop reçu). Null s'il n'y a rien à signaler. */
    public static function gap(Cycle $cycle, $payments): ?int
    {
        $received = (int) $payments->where('status', PaymentStatus::Received)->sum('amount');
        if ($received === 0) {
            return null;
        }
        $due = $cycle->overage_accepted ? $cycle->overageAmount() : 0;

        return $received !== $due ? $received - $due : null;
    }

    private function openRefusal(Staff $staff, Cycle $cycle, int $over, int $price): void
    {
        $open = Incident::where('cycle_id', $cycle->id)->where('category', IncidentCategory::Refused)
            ->where('status', IncidentStatus::Open)->orderBy('id')->lockForUpdate()->first();
        if ($open) {
            return;
        }
        $incident = Incident::create([
            'cycle_id' => $cycle->id,
            'client_id' => $cycle->client_id,
            'category' => IncidentCategory::Refused,
            'description' => 'Dépassement refusé : '.$over.' kg ('.Money::fcfa($over * $price).').',
            'reported_by_type' => ActorType::Staff,
            'reported_by_id' => $staff->id,
        ]);
        AuditLog::record('Dépassement refusé', $staff, $incident, 'Réponse du client', ['kg' => $over]);
    }

    private function resolveRefusal(Staff $staff, Cycle $cycle, string $resolution): void
    {
        $open = Incident::where('cycle_id', $cycle->id)->where('category', IncidentCategory::Refused)
            ->where('status', IncidentStatus::Open)->orderBy('id')->lockForUpdate()->get();
        foreach ($open as $incident) {
            $incident->update(['status' => IncidentStatus::Resolved, 'resolution' => $resolution, 'resolved_by' => $staff->id, 'resolved_at' => now()]);
            AuditLog::record('Problème résolu', $staff, $incident, $resolution);
        }
    }
}
