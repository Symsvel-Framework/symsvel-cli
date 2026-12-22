# SymSvel CLI

> [!IMPORTANT]
> **SymSvel commence ici.** La **CLI est le point d'entrée unique** pour créer un projet, choisir ses composants, installer les modules et gérer les mises à jour. Les autres dépôts de l'organisation sont des composants techniques, pas des procédures d'installation alternatives.

> [!WARNING]
> **SymSvel est en cours de développement.** Interfaces, API et procédures peuvent évoluer ou présenter des anomalies. **Utilisation à vos risques et périls.**

Point d'entrée autonome des projets SymSvel (PHP 8.4+, Composer, Git ; Node.js/npm pour les interfaces SvelteKit ; Python 3 pour construire automatiquement la documentation développeur locale avec MkDocs). La CLI orchestre les commandes utilisateur ; **le Tooling conserve les moteurs d'installation, synchronisation et transaction**. Le Setup Wizard local en deux phases est coordonné entre CLI, Tooling, Back et modules natifs. Les crash-tests XT du 11/11/2026 ont validé le parcours d'installation et les migrations natives sous PostgreSQL et MySQL ; les autres parcours de maintenance et les autres SGBD restent à valider séparément.

## Bilan CT XT multi-SGBD du 11 novembre 2026

Les crash-tests d'installation sur le workspace XT vierge ont abouti avec **PostgreSQL, MySQL, SQLite et MariaDB**. Le parcours validé comprend la création/configuration de la base, l'exécution des migrations natives Doctrine Schema (Admins, Roles, ACLs, Users), la création du premier administrateur, les builds Svelte et le routing. Pour MariaDB, le contrôle SQL a confirmé les tables `doctrine_migration_versions`, `symsvel_acl_rules`, `symsvel_admins`, `symsvel_roles` et `symsvel_users`, ainsi qu'un administrateur activé avec le rôle `ROLE_DEV`. Ne pas publier d'identifiants ni de hashes issus des CT.

**Incident de CT distinct du fonctionnement multi-SGBD :** une tentative a été perturbée par un terminal de Setup précédent resté ouvert pendant la recréation du workspace. Les états `running` et `recovering` observés dans le nouveau workspace et le refus du bootstrap ne constituent pas une preuve de défaut Doctrine ou MariaDB. L'interaction exacte entre processus n'a pas été tracée ; la protection contre deux installations concurrentes reste à auditer, sans modification architecturale décidée à ce stade. Pour les prochains CT, arrêter tous les processus de Setup avant de supprimer/recréer XT.

**Périmètre de validation :** ces résultats valident l'installation initiale et les contrôles fonctionnels mentionnés, pas les parcours `require/update/remove`, les rollbacks, le canal stable via Satis, la 2FA ou l'i18n. Avant publication : vérifier les CI sur les commits de release, les versions et dépendances inter-dépôts, les documents et les parcours de maintenance encore requis. Le suivi npm temporaire doit être traité explicitement avant release.

## Installation locale de la CLI

```bash
chmod +x bin/symsvel
ln -s "$(pwd)/bin/symsvel" /usr/local/bin/symsvel
symsvel doctor
```

Le dossier de destination doit exister et être accessible en écriture. La distribution publique des composants SymSvel vise une installation sans jeton GitHub de lecture. L'accès aux dépôts d'infrastructure privés reste réservé aux mainteneurs ; avant l'ouverture publique des composants, une authentification GitHub peut encore être nécessaire.

## Créer un projet

```bash
symsvel doctor
symsvel create-project --components=all
# Derniers commits de développement, pour maintenance et crash-tests :
symsvel create-project --components=all --dev
```

`--components=bo|app|front|all` installe le BO et les interfaces supplémentaires demandées. Symfony est installé dans `backend/` ; `bo/`, `app/` et `front/` sont ses dossiers frères. La création délègue l'installation au Tooling et démarre le Setup Wizard local. Une création partielle n'est pas effacée automatiquement.

Le site MkDocs local est construit depuis les véritables sources développeur du Back,
des interfaces, de Core, de Tooling et des modules installés. Un second build a lieu
après l'installation des modules natifs, avant l'ouverture du Setup Wizard. Pour
actualiser ensuite les pages : `symsvel documentation:build-dev`. Cette opération
ne publie aucun guide privé `admin` ou `user` et n'exporte rien vers le VPS.

Le canal est choisi **à la création** et écrit dans `backend/.symsvel/project.json` : `stable` par défaut, `dev` avec `--dev`. Il est indépendant de `APP_ENV`. Les commandes de maintenance exigent une provenance valide et ne déduisent pas automatiquement un canal pour un ancien projet. Le canal `dev` récupère `dev-dev` pour Back, Core et Tooling lors de la création ; les modules natifs utilisent également `dev-dev` (branche Git `dev`). Pour les packages SymSvel ajoutés sans contrainte explicite, la maintenance conserve le canal de provenance ; une contrainte fournie par l'utilisateur est conservée. Voir [le contrat de provenance et le protocole XT](docs/reference/provenance.md).

## Maintenance sélective

```bash
symsvel require symsvel-framework/module-test-back
symsvel update symsvel-framework/module-test-back
symsvel remove symsvel-framework/module-test-back
symsvel update bo
```

Les opérations de packages utilisent le **lanceur transactionnel Composer du Tooling**, sans réimplémentation dans la CLI. Les commandes Composer natives ne sont pas interceptées. `symsvel update bo|app|front` utilise le cycle de vie natif des interfaces : analyse des fichiers gérés, préservation des modifications locales non conflictuelles, refus des collisions. Ce parcours est distinct de `symsvel update <package>` et de la commande Symfony globale `symsvel:update`.

Le canal `dev` ne garantit pas à lui seul que GitHub/Satis est accessible : les tests d'intégration réseau réels font partie des crash-tests XT. Les restaurations BDD ne sont garanties que lorsque le checkpoint est effectivement disponible, notamment avec PostgreSQL ou SQLite. Voir [la documentation transactionnelle du Tooling](https://github.com/Symsvel-Framework/symsvel-tooling/blob/main/docs/composer-transactions.md).

La commande `symsvel update back` met à jour le squelette natif du backend via Tooling, avec contrôle de provenance, détection de conflits et rollback transactionnel. Elle ne fait aucun merge Git dans le projet. Voir la [référence](docs/reference/commandes.md).

## Setup et génération de modules

```bash
symsvel setup
symsvel setup:finalize
symsvel make:module catalogue --vendor=acme --scopes=back,bo,app
```

Le Setup Wizard configure le projet localement après l'installation des composants. Le ModuleMaker est implémenté dans Tooling et partagé avec la CLI. Depuis un workspace SymSvel, les modules sont générés dans `modules/<nom>`, jamais dans `vendor/`. `--workspace=<chemin>` permet de choisir une destination. Le scope `back` est toujours inclus.

## Références et validation

- [Commandes](docs/reference/commandes.md)
- [Fichiers et registres](docs/reference/fichiers.md)
- [Provenance et crash-tests XT](docs/reference/provenance.md)

Avant toute release CLI : tests, CI, documentation et crash-tests XT des parcours concernés, notamment maintenance sélective, retrait et rollbacks. **Une CI verte ne remplace pas les crash-tests XT après merge sur les branches concernées.**


### Setup local en deux phases

`create-project` prépare les sources et modules sans build Svelte. Le Setup local s'effectue ensuite en deux écrans : configuration projet, domaine local et connexion au **SGBD choisi** (détection de version serveur lorsque disponible), création de la base et migrations Composer ; puis création directe du premier administrateur par le module Admins, sans staging de mot de passe. Les builds statiques BO/App/Front interviennent uniquement après les migrations et la vérification de l'administrateur. La finalisation est relançable après un échec. Les CT PostgreSQL et MySQL sont validés au 11/11/2026 pour l'installation et les migrations natives. MariaDB et SQLite ne sont pas encore validés par ces CT. i18n et 2FA restent des chantiers distincts.

### Correctif CT XT : synchronisation et builds

Pendant `create-project`, la synchronisation explicite `scripts/symsvel-module-sync.php` reste sous `SYMSVEL_DEFER_BUILDS=1`, comme les opérations Composer et l'installation des modules natifs. Le hook Composer du backend peut lancer des builds hors de ce contexte ; la CLI ne doit donc jamais restaurer la variable avant la dernière synchronisation initiale. Les builds initiaux sont réservés à `symsvel:setup:complete`. Régression couverte dans `tests/smoke.php` ; parcours initial validé sur XT pour PostgreSQL et MySQL ; les régressions futures nécessitent de nouveaux CT.

### Wizard local sans jeton

`symsvel create-project` ouvre le Setup sur `127.0.0.1` sans jeton ni saisie de secret temporaire. `symsvel setup` reprend également un état `database_ready` après une erreur de finalisation, sans réinstaller ni relancer les migrations. Le formulaire est réservé au loopback ; le contrôle CSRF des actions POST reste assuré côté Back. Le code CLI ne doit ni lire `.symsvel/setup-token` ni afficher de jeton.

Lors du lancement du Wizard, la CLI résout `npm` depuis son `PATH` et transmet `SYMSVEL_SETUP_NPM` ainsi que l'environnement au serveur PHP local. Aucun chemin Node/Homebrew n'est codé en dur.

### Diagnostic temporaire npm du Setup (09/11/2026)

Pendant le crash-test local, le parcours Setup ajoute des traces dans `.symsvel/npm-trace.log` à la racine du workspace. Les étapes CLI, contrôleur et Tooling journalisent l'horodatage, le PID, le chemin npm et le PATH utiles au diagnostic ; Tooling journalise également la commande de build choisie et son code de sortie. Aucun secret ni environnement complet n'est journalisé. Ces traces sont temporaires, réservées au diagnostic local ; leur retrait constitue un nettoyage à vérifier avant release. Ne pas publier ce journal.

## Intégration continue GitHub-hosted (22/11/2026)

Les workflows de ce dépôt public s'exécutent sur **GitHub-hosted Ubuntu 24.04**, avec les dépendances installées dans chaque job (plus de runner Docker local). Le workflow actif est `.github/workflows/ci.yml`. Les contrôles syntaxiques PHP et les smoke-tests CLI sont conservés. Les publications GitHub Release par tag exécutent aussi leurs workflows sur GitHub-hosted.

Les runners auto-hébergés du mainteneur restent réservés à `symsvel-packages` et `symsvel-recipes` (privés). Les CI et les crash-tests locaux sont des validations distinctes.


## Licence MIT et contributions

Ce dépôt est distribué sous [licence MIT](LICENSE). Le code peut être utilisé, modifié et redistribué, y compris dans des projets commerciaux ou propriétaires, dans les conditions de cette licence (notamment la conservation de la notice de copyright et de licence).

**Contribuer :** créer un fork, puis proposer une pull request vers `dev` lorsque cette branche existe, sinon vers la branche par défaut. Expliquer la modification et fournir les tests et la documentation concernés. Les mainteneurs conservent la maîtrise des revues, des validations (CI et crash-tests), de l'intégration et des releases officielles. Une PR ne garantit pas son acceptation.

**Versions officielles :** seules les versions diffusées par l'organisation [Symsvel-Framework](https://github.com/Symsvel-Framework) sont officielles. Les forks sont libres sous MIT, mais ne doivent pas être présentés comme officiellement approuvés par les mainteneurs. Cette distinction n'ajoute aucune restriction aux droits accordés par la licence MIT sur le code.

## Participer et soutenir le projet

SymSvel est un projet en cours de développement. Pour contribuer, proposer une amélioration ou échanger avec le mainteneur : **[xavier@xavier-tezza.fr](mailto:xavier@xavier-tezza.fr)**.

SymSvel vous est utile et vous souhaitez me remercier ? **Offrez-moi une bière ! 🍺** (lien PayPal à compléter avant l'ouverture publique).

## Permissions runtime locales (25/11/2026)

Lors d'un `create-project`, la CLI prépare des ACL nominatives sur `backend/var/cache` et `backend/var/log` **avant** le premier `composer install` (donc avant le warmup Symfony). Elle détecte un unique compte de worker PHP-FPM actif, distinct du compte CLI ; un master root n'est jamais sélectionné. Sur un poste de développement individuel, on peut définir `SYMSVEL_HTTP_USER` avant la création pour sélectionner explicitement le compte du projet. En cas de plusieurs pools, de serveur arrêté, de détection non disponible ou d'ACL refusée, la CLI affiche un diagnostic ; aucune élévation automatique de privilèges ni ouverture globale des droits n'est tentée.

Pour un projet existant, depuis le workspace ou le backend :

```bash
symsvel permissions:fix --http-user=COMPTE_HTTP
```

Remplacer `COMPTE_HTTP` par le véritable utilisateur du pool PHP du projet. Sans option, la commande utilise `SYMSVEL_HTTP_USER` ou la détection PHP-FPM. macOS utilise `chmod +a` et Linux `setfacl` (paquet système `acl`, à installer si nécessaire). L'extension PHP POSIX est requise pour cette opération. Les ACL de répertoires sont héritables par les nouveaux fichiers et sous-répertoires, notamment lors des warmups et `cache:clear`. Les ACL existantes ne sont pas supprimées ; si le compte CLI ne possède pas les fichiers à réparer, l'opération peut échouer et nécessite une intervention ciblée de l'administrateur local. Exécuter la CLI comme développeur, jamais root. Aucun changement de `.env.local`, secrets, base SQLite, métadonnées privées ou autre dossier `var` ; les liens symboliques et fichiers à liens physiques multiples sont refusés. Les droits des ancêtres du workspace doivent permettre l'accès HTTP. Ne pas utiliser sur un serveur partagé ou de production : la politique de droits de l'hébergeur reste indépendante (ADR 0006).

Régression : CT stable du 25/11/2026, Twig incapable de créer `var/cache/dev/twig/7d` lors du mail de confirmation App ; correction manuelle des ACL validée par le mainteneur. La CI vérifie le partage réel avec deux comptes sur Linux et macOS, l'héritage et l'exclusion de SQLite. Un nouveau CT de zéro, avec envoi de mail et mise à jour, reste nécessaire avant publication.

**Limites des ACL et régression CI :** macOS accorde également `writeattr` pour les dates des fichiers et `search,delete_child` aux répertoires. Sous Linux, le masque POSIX hérité est limité par le mode demandé lors de la création ou par un `chmod` ultérieur : les répertoires créés en `0777` par Symfony/Twig héritent des droits nominatifs, tandis qu'un mode explicite `0755` peut retirer l'écriture partagée. La CLI ne modifie ni l'umask global ni les modes imposés par une application ; `permissions:fix` répare les entrées existantes accessibles au propriétaire. Les tests couvrent la modification d'un fichier existant, la publication atomique et l'invalidation d'un cache, les logs et le cas restrictif Linux.

**Second CT macOS (25/11/2026) :** le champ `comm` de `ps` affichait un titre de processus tronqué (`php-fpm: pool ww`) et empêchait la détection automatique. La CLI utilise désormais `ps -axww -o uid= -o args=` et identifie les titres complets des workers, en excluant le master et les UID root. Le test reprend les titres constatés sur Homebrew et couvre la détection automatique jusqu'à la pose réelle des ACL avec une sortie `ps` contrôlée, sur les deux OS. Un CT réel reste requis pour confirmer la détection sur la machine du mainteneur.

## Promotion stable 0.4.0 / Stable promotion 0.4.0

FR : la version annoncée par `symsvel --version` et le test smoke correspondent au tag `v0.4.0`. La publication reste conditionnée aux CI de `main`, à la promotion du Back/Tooling et au catalogue stable. Le canal `--dev` reste réservé au développement et à la qualification locale du framework.

EN: the advertised CLI version and smoke test match tag `v0.4.0`. Publication requires green main CI, promoted Back/Tooling and the stable catalogue. The `--dev` channel remains for framework development and local qualification.

## Promotion stable 0.5.0 / Stable promotion 0.5.0

FR : la sélection du compte HTTP local est proposée lorsque nécessaire et mémorisée pour éviter une configuration manuelle répétée. Une valeur explicite de `SYMSVEL_HTTP_USER` reste prioritaire. La publication du tag nécessite la CI verte, la promotion du Back/Tooling et le catalogue stable.

EN: local HTTP account selection is offered when needed and remembered to avoid repetitive manual configuration. An explicit `SYMSVEL_HTTP_USER` value retains priority. Publishing the tag requires green CI, promoted Back/Tooling and the stable catalogue.
