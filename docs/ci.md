# Intégration continue

Depuis le 22/11/2026, la CI active `.github/workflows/ci.yml` est exécutée sur **GitHub-hosted Ubuntu 24.04**, avec PHP 8.4 installé par `shivammathur/setup-php@v2`, Composer et les tests existants. Les `push` vers `dev` et `main`, ainsi que les PR vers `dev` et `main`, déclenchent la CI. `ci.yml.stub` reste une archive inactive.

Les runners du mainteneur ne servent plus ces dépôts publics : ils restent réservés à `symsvel-packages` et `symsvel-recipes` (privés). CI et crash-tests restent des validations distinctes.


Le job `windows-bootstrap` sur Windows natif teste le lanceur CMD, doctor, la résolution Composer et les primitives de bootstrap. Il vérifie aussi les ACL NTFS ciblées avec un compte utilisateur distinct. Le parcours d'installation complet et les transactions sont couverts séparément par les CI Back et Tooling. Les jobs Unix existants restent inchangés.

La détection Windows accepte les scripts CMD/BAT présents sur le PATH sans exiger leur bit exécutable POSIX. Composer PHAR est lancé directement par PHP lorsque disponible (Composer-Setup et setup-php), sans interpoler les arguments dans une commande shell.

La suppression du Git upstream sous Windows traite les objets en lecture seule dans ce seul checkout neuf. Le test Windows crée explicitement un objet en lecture seule. Aucun élargissement des ACL NTFS du projet.

Le job Windows crée un compte HTTP local jetable pour vérifier les ACL NTFS ciblées, leur héritage sur un nouveau fichier, le refus des hardlinks avant toute mutation, la préservation de la base SQLite et la répétabilité. L'exécution CLI normale ne crée aucun compte et ne demande pas de privilèges administrateur ; le compte développeur doit pouvoir modifier les DACL ciblées. Les comptes de service/groupes ne sont pas implicitement sélectionnés.

Le processus ACL Windows isole son PSModulePath sur les modules système de Windows PowerShell 5.1, notamment lorsque la CLI est lancée depuis PowerShell 7. Aucun changement de politique d'exécution ni de configuration globale.

Le [run CLI 45873156824](https://github.com/Symsvel-Framework/symsvel-cli/actions/runs/45873156824) est vert, de même que le [CT initial Back sous Windows et SQLite](https://github.com/Symsvel-Framework/symsvel-back/actions/runs/45876116082). La qualification indépendante Windows 11 et le support stable restent à valider.

## CI and dependency maintenance (2026-11-29)

Pushes to `dev` and `main`, pull requests targeting either branch (opened, synchronize, reopened), and manual dispatch run the existing QA. Feature-branch pushes no longer duplicate PR checks; superseded executions of the same ref are cancelled. A dev-to-main promotion may intentionally validate both the dev commit and the PR merge ref. Release, deployment and runner responsibilities are unchanged.

Dependabot configuration targets `dev` for weekly grouped version updates. Major upgrades require an explicit compatibility review; No automatic merge. The config becomes active on the default branch; confirm group acceptance and first run after promotion. Security updates use the default branch and are not constrained by the version-update PR limit. Coordinate bot PRs with the one-open-PR-per-repository rule; never close a security update merely to satisfy that rule. CI and local CT remain distinct gates.
