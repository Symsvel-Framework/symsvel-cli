# SymSvel CLI

<!-- symsvel-brand:start -->
<p align="center">
  <a href="https://symsvel.com/"><img src="https://raw.githubusercontent.com/Symsvel-Framework/symsvel-tooling/07264829c404bcaecf1d8ce25c6a71e5beab2ae9/resources/documentation/theme/mark.png" alt="SymSvel Framework" width="48"></a>
  &nbsp;&nbsp;
  <a href="https://doc.symsvel.com/"><img src="https://raw.githubusercontent.com/Symsvel-Framework/symsvel-tooling/07264829c404bcaecf1d8ce25c6a71e5beab2ae9/resources/documentation/theme/zeko.webp" alt="Zeko, le gecko SymSvel" width="88"></a>
</p>
<p align="center"><a href="https://symsvel.com/">Site officiel</a> · <a href="https://doc.symsvel.com/">Documentation développeur</a></p>
<!-- symsvel-brand:end -->

**Votre point d'entrée dans SymSvel Framework.** Créez un projet Symfony avec les interfaces SvelteKit de votre choix, puis développez votre code métier.

> SymSvel est en cours de développement. Utilisation à vos risques et périls.

## Suivre les mises à jour

Sur [symsvel-releases](https://github.com/Symsvel-Framework/symsvel-releases), choisissez **Watch → Custom → Releases → Apply**. Des ruptures restent possibles avant la validation prévue avec Symfony 8.4 LTS en novembre 2027.

En terminal interactif, après une commande réussie (hors version et finalisation du setup), la CLI consulte un index public commun au maximum une fois par 24 h par cache utilisateur, même après un échec réseau. Elle compare localement sa version et les paquets Composer SymSvel stables installés dans le projet courant. Le squelette Back et les interfaces sont suivis via les annonces. Une version plus récente peut nécessiter une migration ou une modification des contraintes Composer.

Aucun identifiant de projet, chemin ni inventaire de dépendances n’est envoyé. GitHub reçoit une requête HTTPS standard. Aucun changement automatique. Pour désactiver la vérification, définissez `SYMSVEL_NO_UPDATE_CHECK=1`. Elle est désactivée en CI. Le cache se trouve dans `symsvel/versions.json` sous XDG_CACHE_HOME, LOCALAPPDATA ou ~/.cache.

## 1. Prérequis

PHP 8.4+, Composer 2, Git, Node.js, npm et Python 3 (venv et pip). Préparez PostgreSQL, MySQL, MariaDB ou SQLite, ainsi que le pilote PDO correspondant. Symfony CLI est facultative. Aucun Docker imposé.

### Systèmes pris en charge

macOS et Linux sont les parcours validés. Windows natif a passé le CT automatisé d'installation initiale avec SQLite sur `dev` le 26 novembre 2026, sans WSL2 ni Docker. Le CT indépendant et le support stable restent à valider ; WSL2 n'est pas encore qualifié. Consultez le [guide de préparation Windows](https://github.com/Symsvel-Framework/symsvel-back/blob/dev/docs/guides/01-getting-started/01a-windows.md).

## 2. Installer la CLI (macOS / Linux)

~~~bash
mkdir -p "$HOME/.local/bin"
git clone --branch main https://github.com/Symsvel-Framework/symsvel-cli.git "$HOME/.local/symsvel-cli"
composer --working-dir="$HOME/.local/symsvel-cli" install --no-interaction --no-plugins --no-scripts
chmod +x "$HOME/.local/symsvel-cli/bin/symsvel"
ln -s "$HOME/.local/symsvel-cli/bin/symsvel" "$HOME/.local/bin/symsvel"
export PATH="$HOME/.local/bin:$PATH"
symsvel doctor
~~~

Ajoutez la ligne export à votre configuration de shell. Corrigez les prérequis signalés avant de continuer.

### Windows natif (qualification en cours, branche dev)

Dans PowerShell, après installation des prérequis documentés :

~~~powershell
git clone --branch dev https://github.com/Symsvel-Framework/symsvel-cli.git "$HOME\symsvel-cli"
composer --working-dir="$HOME\symsvel-cli" install --no-interaction --no-plugins --no-scripts
$env:Path = "$HOME\symsvel-cli\bin;$env:Path"
symsvel doctor
~~~

Si la CLI est déjà installée, ne la clonez pas de nouveau. Depuis son dossier (adaptez le chemin si nécessaire) :

~~~powershell
cd "$HOME\symsvel-cli"
git switch dev
git pull --ff-only
composer install --no-interaction --no-plugins --no-scripts
$env:Path = "$HOME\symsvel-cli\bin;$env:Path"
symsvel doctor
~~~

`symsvel update` met à jour le framework d'un projet, pas la CLI.

Ajoutez le dossier bin au PATH utilisateur pour les prochains terminaux. Utilisez le Composer-Setup officiel (composer.bat à côté de composer.phar), Git, Node/npm et un vrai Python accessible via python.exe. Le lanceur natif `symsvel.cmd` ne nécessite pas de modifier la politique d'exécution PowerShell. Avec `bin` dans le PATH et `.CMD` dans PATHEXT, utilisez `symsvel` comme sous macOS/Linux ; en cas de problème de résolution, vérifiez `Get-Command symsvel` et utilisez `symsvel.cmd` explicitement. La création initiale avec SQLite a passé la CI ; la maintenance complète reste à qualifier. Le Setup intégré tourne sous le compte CLI ; aucune ACL NTFS n'est modifiée automatiquement. Pour un serveur HTTP exécuté sous un autre compte utilisateur Windows activé, lancez `symsvel permissions:fix --http-user='MACHINE\utilisateur'` depuis le projet. Seuls `backend/var/cache` et `backend/var/log` reçoivent les droits Modify héritables des deux comptes ; groupes, compte système, liens et chemins redirigés sont refusés. La commande ne modifie pas les ACL de la base, des secrets ou du reste du projet. Les ACL et leur héritage ont passé la CI avec un second compte Windows ; l'accès HTTP effectif sous ce compte reste à valider.

## 3. Créer un projet

~~~bash
mkdir catalogue
cd catalogue
symsvel create-project --components=all
~~~

| Option | Composants |
| --- | --- |
| bo | Backend + BO |
| app | Backend + BO + App |
| front | Backend + BO + Front |
| all | Backend + BO + App + Front |

Le Setup local s'ouvre dans le navigateur. Il configure les origines HTTP, la base et le premier administrateur, puis construit les interfaces. Préparez vos hôtes virtuels locaux ; Back doit pointer vers backend/public et les interfaces statiques vers leur build.

Pour reprendre une installation interrompue : symsvel setup.

Le canal stable est recommandé sur les systèmes déjà validés. Ajoutez `--dev` seulement pour expérimenter les branches de développement. Sous Windows, utilisez pour l'instant la CLI `dev` et `symsvel create-project --components=all --dev` dans un nouveau dossier vide, avec SQLite ; ne créez pas de projet métier avant qualification stable.

## 4. Développer et maintenir

Vous pouvez écrire du code Symfony et SvelteKit dans votre projet ou créer un module métier.

~~~bash
symsvel make:module catalogue --scopes=back,bo
symsvel update
~~~

Avec le Tooling intégrant la mise à jour globale, `symsvel update` couvre Back, les dépendances Composer et les interfaces installées, en respectant les modifications locales et le canal du projet. La qualification réelle est en cours sur `dev`.

With the global-update Tooling, `symsvel update` covers Back, Composer dependencies and installed interfaces while respecting local changes and the project channel. Real qualification is ongoing on `dev`.

FR : avec Tooling compatible, `symsvel recovery:status` consulte un marqueur de transaction de développement interrompue ; `symsvel recovery:finalize` permet son acquittement explicite uniquement après vérification opérateur. Voir la procédure de récupération (qualification draft, pas de restauration automatique).

EN: with compatible Tooling, `symsvel recovery:status` inspects an interrupted development transaction; `symsvel recovery:finalize` explicitly acknowledges it only after operator verification. See the recovery procedure (draft qualification, no automatic restore).

La [référence des commandes](docs/reference/commandes.md) précise les variantes. Après l'installation, ouvrez dev-doc/site/index.html pour parcourir les guides du framework. Les guides Prise en main sont aussi disponibles dans le [dépôt Back](https://github.com/Symsvel-Framework/symsvel-back/tree/main/docs/guides).

## Mainteneurs

FR — Le verrou CLI utilise `symfony/http-client` 8.1.15 comme Back. Après une mise à jour ciblée, vérifier le verrou avec `composer validate --no-check-publish` puis `composer audit --locked`.

EN — The CLI lock pins `symfony/http-client` 8.1.15 like Back. After a targeted update, check the lock with `composer validate --no-check-publish` then `composer audit --locked`.


Les notes de conception, historiques de CT et procédures internes sont conservés dans [docs/maintainer](docs/maintainer/). Ils ne font pas partie du guide d'utilisation.

## Licence MIT et contributions

Ce dépôt est distribué sous [licence MIT](LICENSE). Le code peut être utilisé, modifié et redistribué, y compris dans des projets commerciaux ou propriétaires, dans les conditions de cette licence (notamment la conservation de la notice de copyright et de licence).

**Contribuer :** créer un fork, puis proposer une pull request vers `dev` lorsque cette branche existe, sinon vers la branche par défaut. Expliquer la modification et fournir les tests et la documentation concernés. Les mainteneurs conservent la maîtrise des revues, des validations (CI et crash-tests), de l'intégration et des releases officielles. Une PR ne garantit pas son acceptation.

**Versions officielles :** seules les versions diffusées par l'organisation [Symsvel-Framework](https://github.com/Symsvel-Framework) sont officielles. Les forks sont libres sous MIT, mais ne doivent pas être présentés comme officiellement approuvés par les mainteneurs. Cette distinction n'ajoute aucune restriction aux droits accordés par la licence MIT sur le code.

## Participer et soutenir le projet

SymSvel est un projet en cours de développement. Pour contribuer, proposer une amélioration ou échanger avec le mainteneur : **[xavier@xavier-tezza.fr](mailto:xavier@xavier-tezza.fr)**.

SymSvel vous est utile et vous souhaitez me remercier ? **Offrez-moi une bière ! 🍺** (lien PayPal à compléter avant l'ouverture publique).


## Documents natif (qualification dev) / Native Documents (dev qualification)

FR : le manifeste natif du Back détermine les packages obligatoires, notamment Documents pour toutes les variantes (BO seul compris). La CLI ne maintient aucune liste parallèle et délègue une transaction unique à Tooling. Le Setup provisionne le dossier persistant storage à côté de backend, et qualifie l'identité et le volume. Ne pas précréer le stockage sous un autre compte. permissions:fix reste limité à var/cache et var/log ; aucune ACL documentaire ni réparation récursive. Exécuter les traitements documentaires CLI avec l'identité PHP propriétaire du volume. Pour une installation de qualification, utiliser un nouveau dossier vide et le canal --dev après validation de la distribution Flex et des CI intégrées ; les fichiers métier persistants ne doivent jamais être placés dans un répertoire déployé. La CLI délègue la préparation locale à Tooling ; aucune nouvelle commande utilisateur n'est requise. Les tests de délégation couvrent bo, front, app et all. Aucune promotion stable dans cette passe.

EN: Back's native manifest determines mandatory packages, including Documents for every variant (BO-only included). CLI maintains no parallel list and delegates one transaction to Tooling. Setup provisions the storage sibling of backend and qualifies the identity and volume. Do not pre-create storage as a different account. permissions:fix remains limited to var/cache and var/log; no document ACL or recursive repair. Run document CLI operations under the PHP identity owning the volume. For qualification, use a new empty workspace and --dev after Flex distribution and integrated CI have passed; persistent business files must never be placed in a deployed directory. CLI delegates local preparation to Tooling; no new user command is required. Delegation tests cover bo, front, app and all. No stable promotion in this pass.

### PHP fileinfo / Extension PHP fileinfo

FR : Documents requiert ext-fileinfo sur PHP CLI et PHP HTTP pour détecter le MIME réel. `symsvel doctor` affiche ce prérequis et `create-project` refuse de créer le dossier s'il manque. Sous Windows, activer `extension=fileinfo` dans le php.ini utilisé (vérifier `php --ini` et `php --ri fileinfo`), avec la DLL fournie par la même distribution PHP. Ne pas ignorer cette exigence Composer. Les CI CLI Linux et Windows activent explicitement fileinfo.

EN: Documents requires ext-fileinfo on CLI and HTTP PHP for actual MIME detection. `symsvel doctor` reports it and `create-project` refuses to create the destination if missing. On Windows enable `extension=fileinfo` in the active php.ini (check `php --ini` and `php --ri fileinfo`), using the DLL from the same PHP distribution. Never ignore this Composer requirement. Linux and Windows CLI CI explicitly enable fileinfo.

### Identité documentaire locale / Local document identity

FR : sur macOS/Linux, create-project et setup délèguent la préparation du stockage à Tooling avant l'ouverture du navigateur. La CLI réutilise la détection du compte PHP-FPM (SYMSVEL_HTTP_USER en cas d'ambiguïté). Si le compte diffère, une autorisation sudo ponctuelle peut être demandée dans le terminal ; seul le chown système des quatre dossiers natifs neufs/vides est privilégié, puis le probe physique s'exécute sous le compte HTTP. Aucun PHP root, aucune ACL documentaire partagée, aucune opération récursive. Si l'autorisation est refusée, relancer symsvel setup ; les fichiers du projet sont conservés. Un stockage existant non vide n'est jamais transféré. Les traitements documentaires CLI utilisent le compte écrivain. Windows et les anciennes versions stables sans le contrat Tooling/Back conservent le parcours précédent.

EN: on macOS/Linux, create-project and setup delegate storage preparation to Tooling before opening the browser. CLI reuses PHP-FPM account detection (SYMSVEL_HTTP_USER if ambiguous). With a separate account, explicit sudo authorization may be requested in the terminal; only system chown of the four new/empty native directories is privileged, then the physical probe runs as the HTTP account. No root PHP, shared document ACL or recursive operation. If authorization is refused, resume with symsvel setup; project files are preserved. Existing nonempty storage is never transferred. Document CLI operations use the writing account. Windows and older stable versions without the Tooling/Back contract retain their previous flow.


### Optional public modules / Modules optionnels publics

`symsvel create-project --components=all` presents a dynamic checklist from the matching public Satis catalogue in an interactive terminal. Use Up/Down and Space, then Enter, before project creation (numeric fallback on unsupported terminals and native Windows), or `--modules=brevo,google-login` for explicit selection, `--modules=none` to skip. The native baseline is installed first; a separate guarded optional transaction runs before Setup. See [command reference](docs/reference/commandes.md).

FR : la sélection dynamique des modules publics est proposée en terminal interactif, sur le canal choisi. Avant création : Haut/Bas, Espace, Entrée (sélection numérique en secours et sous Windows natif), ou utiliser `--modules=brevo,google-login` pour automatiser la sélection, `--modules=none` pour l'ignorer. La transaction native reste réservée au socle ; une seconde transaction protégée installe les modules publics choisis avant Setup. Voir la [référence des commandes](docs/reference/commandes.md).


FR / EN : les dépendances Symfony de la CLI sont installées séparément du projet avec `composer install --no-interaction --no-plugins --no-scripts` depuis le dossier CLI. La première sélection prépare automatiquement un vendor absent. / CLI Symfony dependencies are installed separately from the project with the same command in the CLI checkout; first selection automatically prepares a missing vendor.

## Préparation des permissions runtime / Runtime permissions preparation

FR : avant de créer le projet, la CLI vérifie l'identité PHP HTTP détectable. Un seul compte PHP-FPM est sélectionné automatiquement si aucun processus Apache non privilégié n’a un autre UID. En cas d’ambiguïté, create-project et setup proposent le compte PHP du vhost par sélection explicite (flèches ou choix numérique), avec le dernier choix confirmé comme suggestion si son nom et son UID sont encore détectés. Sans terminal, définir `SYMSVEL_HTTP_USER` avant la commande. Cette variable est prioritaire. Le compte sélectionné est réutilisé pour les ACL et le stockage. Une liste de processus ne prouve pas le SAPI d'un vhost : indiquer explicitement le compte si le candidat FPM ne correspond pas au projet. En absence de worker détecté, le parcours CLI seul reste possible, mais l'accès HTTP externe n'est pas qualifié. Les racines cache/log sont créées avant Composer même dans ce cas. Une erreur de préparation ACL interrompt désormais l'installation au lieu de poursuivre ; le dossier éventuellement créé est conservé. La CLI initialise ses dépendances Symfony natives avant cette étape, même sans module facultatif. Aucun chmod global ni changement des droits documentaires. La conservation des ACL après Composer nécessite le Back corrigé ; les anciens Back stables restent inchangés.

EN: before project creation, the CLI checks the detectable PHP HTTP identity. A single PHP-FPM account is selected automatically only when no non-root Apache worker has a different UID. In ambiguous cases create-project and setup offer explicit virtual-host PHP account selection (arrow keys or numeric choice), suggesting the last confirmed choice only if its name and UID are still detected. In unattended mode set `SYMSVEL_HTTP_USER` before running the command. This explicit override takes precedence. The chosen account is reused for ACLs and storage. A process list does not prove a virtual host's SAPI: explicitly configure the account if the FPM candidate does not match the project. Without detected workers, CLI-only setup remains possible, but external HTTP access is unqualified. Cache/log roots are created before Composer even in that case. ACL preparation failure now stops installation rather than continuing; any already created directory is retained. The CLI initializes its native Symfony dependencies before this step, even without optional modules. No global chmod or document permission change. ACL preservation after Composer requires the corrected Back; older stable Back versions are unchanged.


FR : sur macOS/Linux, la CLI propose les comptes détectés avec leur origine (Apache/PHP-FPM) et une saisie manuelle pour un autre compte. Le choix reste à confirmer ; aucun compte réel n'est présélectionné au premier passage. La préférence utilisateur `$XDG_CONFIG_HOME/symsvel/http-account.json` (par défaut `~/.config/symsvel/http-account.json`) est privée, locale à la machine et ne contient que le nom et l'UID du dernier compte confirmé. Une préférence absente, invalide ou non concordante est ignorée ; si l'enregistrement échoue, l'installation peut continuer. Aucun compte n'est sélectionné automatiquement depuis la préférence, notamment en mode non interactif. Les paramètres explicites `SYMSVEL_HTTP_USER` et les comptes uniques conservent leur priorité et ne modifient pas cette préférence. Aucun changement de droits, transfert documentaire, ni modification du projet via la préférence. La supprimer réinitialise la suggestion. Le Setup affiche toujours l'identité choisie ; la liste de processus ne prouve pas le SAPI d'un vhost.

EN: on macOS/Linux, the CLI offers detected accounts with their origin (Apache/PHP-FPM) and manual entry for another account. Confirmation remains required; no real account is preselected on the first run. The private, machine-local user preference `$XDG_CONFIG_HOME/symsvel/http-account.json` (default `~/.config/symsvel/http-account.json`) contains only the name and UID of the last confirmed account. Missing, invalid or mismatched preferences are ignored; setup can continue if saving fails. No account is automatically selected from the preference, including in unattended mode. Explicit `SYMSVEL_HTTP_USER` and unique accounts retain priority and do not modify this preference. No permission change, document handoff or project mutation is performed by the preference. Removing it resets the suggestion. Setup still displays the selected identity; a process list does not prove a virtual host's SAPI.
