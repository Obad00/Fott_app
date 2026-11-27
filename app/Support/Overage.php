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
 * L'accord du client porte sur un MONTANT : overage_accepted_kg = kilos en plus acceptés.
 * - Dépassement qui augmente au-delà de l'accord : la réponse du client est redemandée pour la différence.
 *   Il accepte → l'accord passe au nouveau dépassement ; il refuse → problème « refus » (lavage bloqué).
 * - Dépassement qui baisse ou reste égal : l'accord est conservé.
 * Montant dû = min(dépassement, kilos acceptés) × prix. Ce qui est déjà « recu » est déduit : il ne reste
 * « a_payer » que la différence (paiement complémentaire, même si le premier est déjà reçu). Trop reçu : rien
 * n'est remboursé automatiquement, l'écart est journalisé et affiché. Un paiement n'est jamais supprimé.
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
     * Applique un poids pesé. $answer : réponse du client pour la part du dépassement non encore acceptée
     * (null = pas encore demandée).
     *
     * @return array{over: int, price: int, accepted_kg: int}
     */
    public function apply(Staff $staff, Subscription $subscription, Cycle $cycle, int $weighed, ?bool $answer, bool $closeRefusal = true): array
    {
        $price = $cycle->overage_price_per_kg ?? $this->settings->int('overage_price_per_kg', 1000);
        $over = max(0, $weighed - $this->remainingKg($subscription, $cycle));
        $acceptedKg = (int) $cycle->overage_accepted_kg;
        $extra = $over - $acceptedKg;

        if ($extra > 0 && $answer === null) {
            throw ValidationException::withMessages(['accord' => $acceptedKg === 0
                ? 'Dépassement de '.$over.' kg ('.Money::fcfa($over * $price).') : indiquez la réponse du client.'
                : 'Le dépassement passe à '.$over.' kg, soit '.$extra.' kg de plus que l’accord du client ('.$acceptedKg.' kg). Indiquez sa réponse pour la différence ('.Money::fcfa($extra * $price).').']);
        }
        $refusedExtra = $extra > 0 && $answer === false;
        if ($extra > 0 && $answer === true) {
            $acceptedKg = $over;
        }

        $cycle->fill([
            'weighed_kg' => $weighed,
            'weight_kg' => $weighed,
            'overage_price_per_kg' => $price,
            'overage_kg' => $over,
            'overage_accepted_kg' => $acceptedKg,
            'overage_accepted' => $over > 0 ? ! $refusedExtra : null,
            'overage_accepted_at' => $acceptedKg > 0 ? ($extra > 0 && $answer === true ? now() : $cycle->overage_accepted_at ?? now()) : null,
        ])->save();

        $payments = Payment::where('cycle_id', $cycle->id)->where('type', PaymentType::Overage)->orderBy('id')->lockForUpdate()->get();
        $this->setDue($staff, $cycle, $payments, min($over, $acceptedKg) * $price);

        if ($refusedExtra) {
            $this->openRefusal($staff, $cycle, $extra, $price, $acceptedKg);
        } elseif ($closeRefusal) {
            $this->resolveRefusal($staff, $cycle, match (true) {
                $over === 0 => 'Plus de dépassement après pesée ou correction du poids.',
                $extra > 0 && $answer === true => 'Le client accepte le dépassement.',
                default => 'Dépassement ramené dans la limite de l’accord du client ('.$acceptedKg.' kg).',
            });
        }

        return ['over' => $over, 'price' => $price, 'accepted_kg' => $acceptedKg];
    }

    /**
     * Fixe le montant total dû pour le dépassement. Ce qui est déjà « recu » est déduit ; il reste au plus
     * UN paiement « a_payer » pour la différence (ajusté ou créé), les autres passent à « annule ».
     * Trop reçu : écart journalisé, rien n'est remboursé.
     *
     * @param  Collection<int, Payment>  $payments  déjà verrouillés
     */
    public function setDue(Staff $staff, Cycle $cycle, $payments, int $due): void
    {
        $received = (int) $payments->where('status', PaymentStatus::Received)->sum('amount');
        $pending = $payments->where('status', PaymentStatus::Due)->values();
        $target = $due - $received;

        if ($target < 0) {
            AuditLog::record('Écart sur dépassement', $staff, $cycle, 'Rien n’est remboursé automatiquement', ['reçu' => $received, 'dû' => $due]);
            $target = 0;
        }

        $keep = $target > 0 ? $pending->first() : null;
        foreach ($pending as $p) {
            if (! $keep || $p->id !== $keep->id) {
                $p->update(['status' => PaymentStatus::Cancelled]);
                AuditLog::record('Dépassement annulé', $staff, $p, $target === 0 ? 'Plus rien à payer pour ce dépassement' : 'Remplacé');
            }
        }

        if ($keep) {
            if ($keep->amount !== $target) {
                $before = $keep->amount;
                $keep->update(['amount' => $target]);
                AuditLog::record('Dépassement ajusté', $staff, $keep, null, ['avant' => $before, 'après' => $target]);
            }

            return;
        }

        if ($target > 0) {
            $payment = Payment::create([
                'client_id' => $cycle->client_id,
                'subscription_id' => $cycle->subscription_id,
                'cycle_id' => $cycle->id,
                'type' => PaymentType::Overage,
                'amount' => $target,
                'status' => PaymentStatus::Due,
            ]);
            AuditLog::record($received > 0 ? 'Dépassement complémentaire facturé' : 'Dépassement facturé', $staff, $payment,
                'Accord du client', ['kg_acceptés' => $cycle->overage_accepted_kg, 'prix_kg' => $cycle->overage_price_per_kg, 'déjà_reçu' => $received]);
        }
    }

    /** Montant dû pour le dépassement : kilos acceptés (au plus le dépassement) × prix figé. */
    public static function due(Cycle $cycle): int
    {
        return min($cycle->overage_kg, $cycle->overage_accepted_kg) * (int) $cycle->overage_price_per_kg;
    }

    /** Écart entre ce qui est reçu ou à payer et ce qui est dû (positif : trop reçu). Null s'il n'y a rien à signaler. */
    public static function gap(Cycle $cycle, $payments): ?int
    {
        $received = (int) $payments->where('status', PaymentStatus::Received)->sum('amount');
        if ($received === 0) {
            return null;
        }
        $pending = (int) $payments->where('status', PaymentStatus::Due)->sum('amount');
        $gap = $received + $pending - self::due($cycle);

        return $gap !== 0 ? $gap : null;
    }

    private function openRefusal(Staff $staff, Cycle $cycle, int $extra, int $price, int $acceptedKg): void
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
            'description' => $acceptedKg > 0
                ? 'Hausse du dépassement refusée : '.$extra.' kg de plus ('.Money::fcfa($extra * $price).'), accord limité à '.$acceptedKg.' kg.'
                : 'Dépassement refusé : '.$extra.' kg ('.Money::fcfa($extra * $price).').',
            'reported_by_type' => ActorType::Staff,
            'reported_by_id' => $staff->id,
        ]);
        AuditLog::record('Dépassement refusé', $staff, $incident, 'Réponse du client', ['kg_refusés' => $extra, 'kg_acceptés' => $acceptedKg]);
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
