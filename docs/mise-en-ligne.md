# FOTT — Mise en ligne : informations reçues du client

Réponses au questionnaire « Informations à nous fournir » (décembre 2026).
Les numéros sont écrits au format affiché ; l'application les stocke en `221XXXXXXXXX`.

## 1. Coordonnées FOTT — reçues

| Information | Valeur | Dans l'application |
|---|---|---|
| Téléphones affichés aux clients | 78 431 95 95 / 76 156 01 56 | `contact_phones` (le 1er est le bouton « Appeler ») |
| WhatsApp | 78 156 01 56 | `contact_whatsapp` |
| Wave / Orange Money (paiements) | 78 431 95 95 | `payment_number` |

Valeurs de départ de `SettingsSeeder` : il ne les écrit que si le réglage n'existe pas encore.
Une base déjà remplie se corrige dans **Réglages** (bureau).

## 2. Offre — confirmée sans changement

Formules (FOTT Essential, Comfort, Privilege), prix, réduction annuelle 20 %, kilo supplémentaire
1 000 FCFA, retour 48 h, 20 collectes par créneau, 2 semaines à l'avance, délai minimum 12 h,
collectes samedi et dimanche 8 h–12 h / 14 h–18 h, quartiers Almadies, Mamelles, Mermoz, Ngor,
Ouakam, Yoff : valeurs déjà présentes dans `SettingsSeeder`, rien à modifier.

## 3. Équipe

| Personne | Téléphone | Rôle |
|---|---|---|
| Stéphane Mancabo | 78 431 95 95 | Administrateur |
| Aminata Mendes | 78 156 01 56 | Coordinatrice |

Comptes créés par `StaffSeeder` (appelé par `php artisan db:seed`), seulement s'ils n'existent pas.
Mot de passe de départ : `STAFF_INITIAL_PASSWORD` dans `.env`, ou, s'il est vide, un mot de passe
aléatoire par compte affiché une seule fois dans la console. Aucun mot de passe dans le code.
**À la mise en ligne** : chacun change son mot de passe dès la première connexion (Équipe).

## 4. Questions

| Question | Réponse |
|---|---|
| 3. Rapporter le linge si le dépassement n'est pas payé ? | « Il paye à la livraison » : oui, le paiement reste « à payer » et est encaissé à la livraison (fonctionnement actuel, rien à changer) — **à confirmer** que la réponse porte bien sur cette question |
| 1. Arrondi du poids | Pas de réponse : on garde les kilos entiers sans arrondi |
| 2. Pause et date « payé jusqu'au » | Pas de réponse : on garde la correction manuelle |
| 4. Politique de confidentialité | Pas de réponse |

## Encore manquant (bloquant pour l'ouverture)

- [ ] Au moins une **blanchisserie partenaire** (nom, téléphone, adresse) — à saisir dans Réglages
- [ ] **Nom de domaine**, qui le gère, hébergeur et budget, destinataire des sauvegardes
- [ ] Texte des **Conditions d'utilisation** (ou accord pour qu'on propose une base)

## Encore manquant (non bloquant)

- [ ] Livreurs (nom, téléphone, quartier, transport)
- [ ] Jours sans collecte déjà connus
- [ ] Réponses aux questions 1, 2 et 4
- [ ] Accord sur les différences avec la maquette
- [ ] Logo vectoriel / haute résolution ; droits sur la photo de la page d'accueil
