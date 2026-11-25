# app/Actions — la logique métier de FOTT

Une classe = une opération métier. Les contrôleurs ne contiennent pas de règle : ils valident la
requête, appellent une Action, puis redirigent avec un message.

```
Contrôleur Blade (V1) ─┐
                       ├──► Action ──► Modèles + journal (audit_logs)
Route /api (V2 livreur)┘
```

En V2, l'application livreur appellera **les mêmes Actions** depuis des routes `/api` :
rien n'est à réécrire.

## Convention

- Nom au verbe, en anglais : `RegisterClient`, `RecordPayment`, `RequestPickup`…
- Une méthode publique `handle(...)` avec des paramètres typés (modèles, enums, entiers).
  Elle reçoit **l'acteur** (`Client`, `Staff`, plus tard `Courier`) quand l'action le demande.
- Dépendances par le constructeur (ex. `App\Support\Settings`), résolues par le conteneur :
  `app(RecordPayment::class)->handle(...)`.
- Tout dans une transaction (`DB::transaction`) quand plusieurs tables changent.
- Une règle métier non respectée lève une `Illuminate\Validation\ValidationException`
  avec un message en français, affichable tel quel dans le formulaire.
- Toute action sensible écrit une ligne dans le journal : `AuditLog::record($action, $acteur, $objet, $motif)`.
  Une **correction manuelle** (poids, étape, réglage, statut) exige un motif.
- Montants en FCFA entiers, poids en kilos entiers. Aucune valeur métier écrite en dur :
  lire `Settings` (prix du kilo en plus, capacité des créneaux…) et le prix **figé** de l'abonnement.
- Chaque Action a son test de fonctionnalité dans `tests/Feature/Actions/`.

## Actions prévues

| Lot | Action | Rôle |
|---|---|---|
| 1 | `RegisterClient` | Inscription : client + abonnement « à payer » au prix figé |
| 1 | `RequestLoginCode` / `VerifyLoginCode` | Retrouver mon espace : code à 6 chiffres, 15 min, 5 essais |
| 1 | `RequestPickup` | Demander une collecte (abonnement actif, passages restants, capacité du créneau, jours fermés) |
| 1 | `CancelPickup` | Annuler une collecte |
| 1 | `ReportIncident` | Signaler un problème |
| 2 | `RecordPayment` → `ActivateSubscription` | Paiement manuel (Wave, Orange Money, espèces), l'abonnement démarre |
| 2 | `AssignCourier` | Attribuer un livreur (une collecte ou en groupe) |
| 2 | `AdvanceCycleStep` | Faire avancer le linge d'une étape |
| 2 | `RecordWeight` | Saisir le poids, calculer le dépassement, créer le paiement « à payer » |
| 2 | `ConfirmDeliveryByCall` | Résultat de l'appel : confirmé, pas de réponse, contesté |
| 2 | `ResolveIncident` | Résoudre un problème |
| 3 | `ChangeSubscriptionStatus`, `UpdatePlan`, `UpdateRules`… | Gestion et Réglages (avec motif) |
