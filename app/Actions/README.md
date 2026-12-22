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

## Actions

| Lot | Action | Rôle | État |
|---|---|---|---|
| 1 | `RegisterClient` | Inscription : client + abonnement « à payer » au prix figé ; pas de doublon de numéro ; quartier desservi | ✅ |
| 1 | `RequestLoginCode` / `VerifyLoginCode` | Retrouver mon espace : code à 6 chiffres, 15 min, 5 essais, limites par numéro et par IP. **Désactivé pour l'instant** (routes retirées) | ⏸ |
| 1 | `AuthenticateClient` | Connexion client : téléphone + mot de passe, 5 échecs par numéro en 15 min ; avant paiement → page /paiement (lien Wave) | ✅ |
| 3 | `SetClientPassword` | Le bureau donne un nouveau mot de passe au client (oubli) ; journalisé sans le mot de passe | ✅ |
| 1 | `RequestPickup` | Demander une collecte (abonnement actif, période, créneau, capacité sous verrou) | ✅ |
| 1 | `CancelPickup` | Annuler une collecte « planifie » avant son créneau ; le passage est rendu | ✅ |
| 1 | `ReportIncident` | Signaler un problème (client) | ✅ |
| 1 | `UpdateClientInfo` | Mes infos | ✅ |
| 1 | `ExpireSubscriptions` | Tâche de nuit : abonnements dont « payé jusqu'au » est passé → expiré | ✅ |
| 1→2a | `RecordPayment` → `ActivateSubscription` | Premier paiement reçu (verrou : un double clic = un paiement), l'abonnement démarre | ✅ |
| 2a | `RenewSubscription` | Renouvellement (formule et durée au choix) : lendemain de « payé jusqu'au », ou jour du paiement si terminé | ✅ |
| 2a | `AuthenticateStaff` | Connexion du bureau (5 échecs / 15 min par numéro, IP large) | ✅ |
| 2a | `AssignCourier` | Attribuer un livreur (une collecte ou en groupe, passages terminés ignorés) | ✅ |
| 2b | `RecordWeight` | Pesée → « récupéré » ; dépassement avec accord (paiement a_payer) ou refus (problème ouvert) | ✅ |
| 2b | `AdvanceCycleStep` | « Étape suivante » (une ligne ou la sélection) ; étape vue obligatoire : un double clic = une étape | ✅ |
| 2b | `ConfirmDeliveryByCall` | Confirmé → livré ; pas de réponse ; il conteste → problème | ✅ |
| 2b | `CorrectWeight`, `CorrectCycleStep` | Corrections motivées et journalisées (avant / après) | ✅ |
| 2b | `ResolveIncident` | Résolution ; refus de dépassement : accepte / seulement le forfait / geste commercial | ✅ |
| 2b | `RecordOveragePayment` | Encaisser un dépassement | ✅ |
| 3 | `ChangeSubscriptionStatus` | Pause, reprise, résiliation, classer sans suite (motif) | ✅ |
| 3 | `CorrectSubscriptionEnd` | Corriger « payé jusqu'au » (motif, sans chevauchement) | ✅ |
| 3 | `ManageCourier` | Ajouter, désactiver (motif), réactiver un livreur | ✅ |
| 3 | `ManageSettings` | Formules, règles, quartiers, blanchisseries, jours sans collecte | ✅ |
| 3 | `ManageTeam` | Comptes du bureau ; dernier administrateur protégé | ✅ |

## Ordre des verrous (règle unique, à respecter dans toute nouvelle Action)

Quand une transaction verrouille plusieurs lignes (`lockForUpdate`), elle les prend **toujours dans cet ordre**,
et, à un même niveau, **par id croissant** :

1. les **abonnements** du client (`subscriptions`) ;
2. les **passages** (`cycles`) ;
3. le **créneau** (`pickup_slots`, ligne créée avant la transaction par `insertOrIgnore`) ;
4. les **paiements** (`payments`) ;
5. les **problèmes** (`incidents`).

On peut sauter un niveau, jamais revenir en arrière (ex. : passage puis abonnement est interdit).
Les verrous sont les **premières lectures** de la transaction : en REPEATABLE READ (MySQL), une lecture
ordinaire faite avant figerait une vue périmée. Les codes de connexion (`login_codes`) sont une table à part,
jamais verrouillée avec les autres.

| Action | Verrous pris |
|---|---|
| `RequestPickup` | 1 abonnements actifs du client (par id) → 3 créneau |
| `CancelPickup` | 2 le passage |
| `AssignCourier` | 2 le passage (en groupe : un à la fois, par id) |
| `RecordPayment` | 1 l'abonnement payé |
| `RenewSubscription` | 1 tous les abonnements du client (par id) |
| `RecordWeight`, `CorrectWeight` | 1 l'abonnement du passage → 2 le passage → 4 ses paiements → 5 ses problèmes (`App\Support\Overage`) |
| `AdvanceCycleStep` | 2 le passage (en groupe : un à la fois, par id) |
| `ConfirmDeliveryByCall` | 2 le passage (le problème « contesté » est créé ensuite) |
| `CorrectCycleStep` | 2 le passage → 4 ses paiements |
| `ResolveIncident` | 1 l'abonnement (refus) → 2 le passage → 4 paiements → 5 problèmes ; sans passage : 5 le problème |
| `RecordOveragePayment` | 4 le paiement |
| `ChangeSubscriptionStatus` | 1 l'abonnement |
| `CorrectSubscriptionEnd` | 1 tous les abonnements du client (par id) |
| `ManageTeam::update` | `staff` (table à part) : administrateurs actifs par id, puis la personne modifiée |
| `ManageCourier`, `ManageSettings` | aucun verrou explicite (une ligne de réglage à la fois) |
| `LoginCode::issue` | `login_codes` du numéro seulement |
| `ExpireSubscriptions`, `ActivateSubscription`, `RegisterClient`, `UpdateClientInfo`, `ReportIncident`, `VerifyLoginCode` | aucun verrou explicite |

Les tests de concurrence MySQL (`--group=mysql`) vérifient les cas sensibles.

## Règles transverses (hors Actions)

- Période de forfait : `Subscription::periodAt()` et `usageIn()`.
- Créneaux proposés : `App\Support\PickupSlots` (même règle à l'affichage et à la validation).
- Page Aujourd'hui du bureau : `App\Support\OfficeToday` (cartes, compteurs, « (N) » du titre).
- Dépassement : `App\Support\Overage` (une seule règle pour la pesée, la correction et la résolution d'un refus).
- Téléphones : `App\Support\Phone::normalize()`, seule fonction de normalisation.
