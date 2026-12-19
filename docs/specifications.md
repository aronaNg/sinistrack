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
| Sinistres : lister et consulter | tous | tous | tous | uniquement ses dossiers |
| Sinistres : créer, modifier, changer le statut, archiver | oui | oui | non | non |
| Sinistres : changer le gestionnaire | oui | non | non | non |
| Sinistres : historique des statuts | oui | oui | oui | non |
| Notes : lire les notes internes | oui | oui | oui | non |
| Notes : écrire | oui | oui | non | oui (visibles par tous), dossiers affectés |

Les droits sur les expertises (affectations, rapports) et sur les documents seront définis avec la Phase 5.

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

## Sinistres

### Déclaration

- L'administrateur et le gestionnaire déclarent un sinistre pour un client existant et l'un de ses véhicules, auprès d'un assureur.
- Informations : date et lieu du sinistre, type (collision, vol, vandalisme, incendie, catastrophe naturelle, bris de glace, autre), gravité (faible, moyenne, élevée, critique), description, numéro de police, montant estimé des dommages et échéance de traitement (facultatifs).
- La date du sinistre ne peut pas être dans le futur, et l'échéance ne peut pas la précéder.
- Le serveur attribue automatiquement : le numéro de dossier (`CLM-2026-000001`, qui repart de 1 chaque année), le statut initial « Déclaré », la date de déclaration et le gestionnaire (l'utilisateur qui déclare). Aucun de ces champs ne peut être imposé par l'appelant.
- Le client et le véhicule d'un dossier ne peuvent plus être modifiés après la création.

### Cycle de vie

```mermaid
stateDiagram-v2
    [*] --> Declare
    Declare --> EnCoursAnalyse
    EnCoursAnalyse --> AttenteExpertise
    AttenteExpertise --> ExpertisePlanifiee
    ExpertisePlanifiee --> ExpertiseEnCours
    ExpertisePlanifiee --> AttenteExpertise : affectation annulée
    ExpertiseEnCours --> RapportSoumis
    RapportSoumis --> AttenteValidation
    AttenteValidation --> Cloture
    AttenteValidation --> Rejete
    Rejete --> ExpertiseEnCours : correction par l'expert
    Cloture --> [*]
    Annule --> [*]
    note right of Annule : atteignable depuis tout statut non final, avec motif
```

### Matrice des transitions

| Depuis | Vers | Déclenchée par |
|---|---|---|
| Déclaré | En cours d'analyse | gestionnaire, administrateur |
| En cours d'analyse | En attente d'expertise | gestionnaire, administrateur |
| En attente d'expertise | Expertise planifiée | affectation d'un expert (Phase 5) |
| Expertise planifiée | Expertise en cours | début de l'expertise (Phase 5) |
| Expertise planifiée | En attente d'expertise | annulation de l'affectation (Phase 5) |
| Expertise en cours | Rapport soumis | soumission du rapport (Phase 5) |
| Rapport soumis | En attente de validation | gestionnaire, administrateur |
| En attente de validation | Clôturé | gestionnaire, administrateur (**rapport validé obligatoire**) |
| En attente de validation | Rejeté | rejet du rapport (Phase 5) |
| Rejeté | Expertise en cours | correction par l'expert (Phase 5) |
| Tout statut non final | Annulé | gestionnaire, administrateur (**motif obligatoire**) |
| Clôturé, Annulé | aucune | dossier final |

Les transitions marquées « Phase 5 » ne peuvent pas être demandées directement : elles sont effectuées par le processus d'expertise. Les transitions sont contrôlées par le backend : un expert ne peut pas clôturer un dossier, et personne ne peut forcer un statut en dehors de cette matrice. Chaque changement est historisé (statut avant et après, auteur, motif, date) et tracé dans l'audit. Deux changements de statut simultanés sur un même dossier ne peuvent pas se croiser.

### Retard, modification et archivage

- Un dossier est **en retard** lorsque son échéance est dépassée et qu'il n'est ni clôturé ni annulé. Sans échéance, il n'est jamais en retard. Le tableau de bord de la Phase 6 s'appuie sur cette règle.
- Un dossier clôturé ou annulé est en lecture seule : il ne peut plus être modifié, ni changer de statut ou de gestionnaire.
- L'administrateur peut changer le gestionnaire d'un dossier non final. Le nouveau gestionnaire doit être un utilisateur actif de rôle gestionnaire.
- Seul un dossier clôturé ou annulé peut être **archivé**. Les dossiers archivés sont masqués par défaut dans les listes, et peuvent être restaurés.
- Aucun dossier n'est supprimé définitivement.

### Visibilité

- L'administrateur, le gestionnaire et le superviseur voient tous les dossiers. Le superviseur est en lecture seule.
- Un expert ne voit que les dossiers sur lesquels il a une affectation non annulée. Il perd l'accès dès que son affectation est annulée, et tenter d'ouvrir un autre dossier en changeant l'identifiant dans l'adresse est refusé.
- L'expert ne voit ni l'historique des statuts ni les notes internes.

### Recherche et filtres

La liste des sinistres combine une recherche textuelle (numéro de dossier, lieu, numéro de police, nom ou numéro du client, immatriculation du véhicule) et des filtres : statuts, assureur, gestionnaire, expert affecté, type, gravité, période du sinistre, dossiers en retard, dossiers archivés. Elle est triable et paginée.

### Commentaires

- Les notes d'un dossier sont datées et signées. Celles du gestionnaire et de l'administrateur sont internes par défaut ; ils peuvent aussi écrire une note visible par l'expert affecté.
- Un expert affecté peut écrire sur ses dossiers, mais seulement des notes visibles par tous, et ne lit que les notes non internes.
- Le superviseur lit toutes les notes mais n'en écrit pas.

## Modules

1. **Tableau de bord** : sinistres ouverts, en attente d'expertise, en retard, clôturés, montant estimé des dommages, évolution mensuelle.
2. **Sinistres** : création et modification, numéro automatique, recherche multicritère, filtres (statut, date, expert, assureur), historique, archivage, clôture.
3. **Clients et véhicules** : assurés, coordonnées, véhicules multiples par client, historique des sinistres.
4. **Expertises** : affectation, planification, dommages, évaluation des coûts, rapport, validation par un gestionnaire.
5. **Documents** : photos, constats amiables, factures et devis, rapports PDF, catégorisation, téléchargement sécurisé.
6. **Historique et notifications** : journal d'audit, historique des statuts, commentaires internes, notifications d'affectation, de validation et de retard.

Avancement : les modules 2 et 3 et l'historique du module 6 sont livrés côté API ; les modules 4 et 5 et les notifications arrivent en Phase 5 ; le tableau de bord et l'interface en Phase 6.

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
