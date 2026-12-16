# Spécifications fonctionnelles

## Présentation

Sinistrack centralise la gestion des sinistres automobiles entre compagnies d'assurance et cabinets d'expertise. Il évite la dispersion des dossiers, les pertes d'information et les doublons, et il apporte de la visibilité sur l'avancement des expertises ainsi qu'une traçabilité complète des actions.

Scénario type : un assuré déclare un sinistre. Un gestionnaire ouvre le dossier, vérifie les informations, affecte un expert automobile. L'expert réalise l'expertise et transmet son rapport. Le gestionnaire le consulte, le valide, puis clôture le dossier.

## Rôles

| Rôle | Responsabilités |
|---|---|
| Administrateur | Configuration, utilisateurs, permissions, supervision |
| Gestionnaire | Création, traitement, affectation et clôture des sinistres |
| Expert automobile | Consultation de ses missions, expertise, rapports |
| Lecteur / Superviseur | Consultation des dossiers et des tableaux de bord |

Les autorisations sont contrôlées côté backend. Masquer un bouton dans React n'est jamais une protection.

### Droits actuels

| Ressource | Administrateur | Gestionnaire | Superviseur | Expert |
|---|---|---|---|---|
| Utilisateurs | tout | non | non | non |
| Clients et véhicules : consulter | oui | oui | oui | non |
| Clients et véhicules : créer, modifier | oui | oui | non | non |
| Clients et véhicules : supprimer | oui | non | non | non |

Les droits sur les sinistres, les expertises et les documents seront définis avec leurs phases.

## Gestion des utilisateurs

- Seul l'administrateur crée, modifie, active ou désactive un compte.
- Un administrateur ne peut pas désactiver son propre compte ni changer son propre rôle, pour ne pas se verrouiller hors de la plateforme.
- Un compte expert est créé avec son profil professionnel (numéro d'inscription obligatoire). Le rôle expert ne peut être ni attribué ni retiré après la création dans la version actuelle.
- Un compte désactivé perd immédiatement l'accès, y compris sur une session déjà ouverte, et ses jetons d'API sont révoqués. Il n'est jamais supprimé : l'historique et l'audit restent cohérents.
- Le mot de passe respecte une politique minimale : 12 caractères, majuscules, minuscules et chiffres.
- La réinitialisation du mot de passe se fait par lien envoyé par email, valable 60 minutes et à usage unique. Un compte désactivé ne peut pas réinitialiser son mot de passe.
- La demande de réinitialisation donne toujours la même réponse, que l'adresse soit enregistrée ou non, afin de ne pas révéler quels comptes existent.
- Après une réinitialisation, les sessions ouvertes et les jetons d'API de l'utilisateur sont invalidés.
- Toute création, modification, connexion, déconnexion et réinitialisation de mot de passe est tracée dans le journal d'audit.

## Clients et véhicules

- Les clients (assurés) et leurs véhicules sont consultables par l'administrateur, le gestionnaire et le superviseur. Ils sont créés et modifiés par l'administrateur et le gestionnaire. L'expert n'y a pas accès : il verra l'assuré et le véhicule de ses missions depuis la fiche sinistre.
- Un numéro client (`CLI-000001`…) est attribué automatiquement par le serveur à la création et ne peut pas être modifié ni choisi.
- Un client peut posséder plusieurs véhicules. Un véhicule peut changer de propriétaire : l'administrateur ou le gestionnaire le transfère à un autre client, et l'historique conserve l'ancien et le nouveau propriétaire.
- Une immatriculation (ou un VIN) ne peut exister qu'une fois sur la plateforme, quelle que soit sa saisie (majuscules, espaces, tirets). Les véhicules supprimés logiquement continuent de bloquer leur immatriculation.
- La recherche est multicritère et tolérante : plusieurs mots possibles, chacun devant correspondre à au moins un champ. Un client se retrouve par son nom, ses coordonnées, son numéro ou l'immatriculation d'un de ses véhicules, avec ou sans tirets.
- Un client ou un véhicule rattaché à un sinistre ne peut pas être supprimé. Sinon, seul l'administrateur peut le supprimer, de façon logique : l'historique reste cohérent. Supprimer un client supprime aussi ses véhicules.
- Le journal d'audit ne copie pas les données personnelles d'un client : il ne garde que son numéro et le nom des champs modifiés.
- La suppression logique n'est pas un effacement au sens du RGPD : une procédure d'anonymisation reste à définir.
- La détection des doublons de clients (même identité, même adresse) n'est pas encore en place.

## Modules

1. **Tableau de bord** : sinistres ouverts, en attente d'expertise, en retard, clôturés, montant estimé des dommages, évolution mensuelle.
2. **Sinistres** : création et modification, numéro automatique, recherche multicritère, filtres (statut, date, expert, assureur), historique, archivage, clôture.
3. **Clients et véhicules** : assurés, coordonnées, véhicules multiples par client, historique des sinistres.
4. **Expertises** : affectation, planification, dommages, évaluation des coûts, rapport, validation par un gestionnaire.
5. **Documents** : photos, constats amiables, factures et devis, rapports PDF, catégorisation, téléchargement sécurisé.
6. **Historique et notifications** : journal d'audit, historique des statuts, commentaires internes, notifications d'affectation, de validation et de retard.

## Cycle de vie d'un sinistre

```mermaid
stateDiagram-v2
    [*] --> Declare
    Declare --> EnCoursAnalyse
    EnCoursAnalyse --> AttenteExpertise
    AttenteExpertise --> ExpertisePlanifiee
    ExpertisePlanifiee --> ExpertiseEnCours
    ExpertiseEnCours --> RapportSoumis
    RapportSoumis --> AttenteValidation
    AttenteValidation --> Cloture
    AttenteValidation --> Rejete
    Rejete --> ExpertiseEnCours : correction par l'expert
    Cloture --> [*]
    Annule --> [*]
```

L'annulation, avec justification, reste possible tant que le dossier n'est pas clôturé. Les transitions sont contrôlées par le backend : un expert ne peut pas clôturer un dossier. La matrice précise des transitions et des rôles autorisés sera définie en Phase 4 et documentée ici.

## Critères de réussite

- Un utilisateur ne voit et ne fait que ce que son rôle autorise.
- Un gestionnaire crée et suit un sinistre.
- Un expert reçoit une mission et produit un rapport.
- Un gestionnaire valide ou rejette un rapport.
- Les documents sont stockés et téléchargés de façon sécurisée.
- Chaque changement est historisé.
- Le tableau de bord affiche des données réelles issues de MySQL.
- Les principaux parcours sont couverts par des tests automatisés.
- L'application démarre avec Docker Compose et s'installe grâce au README seul.
