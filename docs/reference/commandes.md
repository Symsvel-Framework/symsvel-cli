# Commandes SymSvel CLI

La CLI orchestre les opérations locales ; Composer et Tooling exécutent les opérations techniques.

| Commande | Utilisation |
| --- | --- |
| symsvel doctor | Vérifier les prérequis |
| symsvel --version | Afficher la version |
| symsvel create-project --components=all | Créer le projet |
| symsvel setup | Reprendre le Setup |
| symsvel setup:finalize | Finaliser la configuration locale |
| symsvel make:module NOM --scopes=back,bo | Créer un module métier |
| symsvel module:migrate NOM | Générer les migrations source du module |
| symsvel require PACKAGE [CONTRAINTE] | Installer un package |
| symsvel update | Mettre à jour Back, Composer et les interfaces installées |
| symsvel update PACKAGE | Mettre à jour un package Composer et synchroniser ses effets |
| symsvel update back | Actualiser le squelette Symfony |
| symsvel update bo / app / front | Actualiser une interface (un argument par commande) |
| symsvel remove PACKAGE | Retirer un module facultatif |
| symsvel recovery:status | Consulter une transaction de développement interrompue / Inspect an interrupted development transaction |
| symsvel recovery:finalize --transaction=ID --writers-stopped --verified-workspace [--verified-database] | Acquitter après vérification / Acknowledge after verification |
| symsvel documentation:build-dev | Reconstruire le site développeur local |
| symsvel documentation:sync | Mettre à jour la documentation privée |
| symsvel permissions:fix | Réparer les ACL locales cache/log |

Pour toutes les options, utilisez symsvel --help.

## Mise à jour globale / Global update

**FR :** avec Tooling intégrant la transaction globale, `symsvel update` sans argument vérifie les sources natives de Back et des interfaces BO/App/Front présentes sur le canal du projet, puis met à jour toutes les dépendances Composer. Les fichiers natifs sont comparés à la provenance installée, pas à l'historique Git du projet. Les personnalisations non conflictuelles sont préservées ; un conflit bloque la transaction. Les builds nécessaires sont déclenchés une seule fois après synchronisation, migrations et traductions. Un échec entraîne le rollback des sources, dépendances, reçus de migrations, BDD et artefacts sauvegardés ; les checkpoints restent disponibles si la récupération est incomplète. Les interfaces absentes ne sont pas installées. À exécuter en développement uniquement.

**EN:** with Tooling providing the global transaction, argument-free `symsvel update` checks native Back and installed BO/App/Front sources on the project channel, then updates all Composer dependencies. Native files are compared with installed provenance, not project Git history. Non-conflicting customizations are preserved; conflicts block the transaction. Required builds run once after synchronization, migrations and translations. Failure rolls back sources, dependencies, migration receipts, database and backed-up artifacts; checkpoints remain available if recovery is incomplete. Missing interfaces are not installed. Run in development only.

FR : les commandes ciblées restent disponibles. `symsvel update back` actualise le squelette Back et résout les dépendances nécessaires ; `symsvel update app`, `bo` ou `front` ciblent une interface (ou l'installent si elle est absente). `symsvel update PACKAGE` reste une mise à jour Composer ciblée, avec ses synchronisations et builds induits. Pour une installation antérieure au nouveau lanceur, exécuter d'abord `symsvel update symsvel-framework/tooling`, puis `symsvel update`. Sur dev, qualification réelle en cours ; ne pas assimiler cette documentation à une annonce stable.

EN: targeted commands remain available. `symsvel update back` updates the Back skeleton and resolves required dependencies; `symsvel update app`, `bo` or `front` target one interface (or install it if missing). `symsvel update PACKAGE` remains a targeted Composer update, with required synchronization and builds. For installations predating the new launcher, first run `symsvel update symsvel-framework/tooling`, then `symsvel update`. Real dev qualification is ongoing; this is not a stable release announcement.

## Canaux

Le canal stable est choisi par défaut. L'option --dev lors de la création sélectionne les branches de développement. Ce choix est conservé dans le projet, indépendamment de APP_ENV. N'ajoutez pas --dev à update ou require.

## Permissions locales (CLI 0.3.1+)

Sur macOS/Linux, la CLI prépare les ACL de cache et logs pour le compte PHP-FPM détecté avant l'installation. Lorsque plusieurs comptes sont présents ou si le serveur est arrêté, indiquez celui de votre projet :

~~~bash
symsvel permissions:fix --http-user=COMPTE
~~~

Vous pouvez aussi définir SYMSVEL_HTTP_USER avant create-project. Linux nécessite setfacl (paquet acl), PHP doit disposer de POSIX. Les ACL ne remplacent pas les droits de traversée des répertoires parents. Si des fichiers appartiennent à un autre utilisateur, une intervention ciblée de l'administrateur local peut être nécessaire. N'exécutez pas la CLI en root et n'utilisez pas chmod 777.

## Documentation

Après l'installation, ouvrez dev-doc/site/index.html. Pour la reconstruire, lancez symsvel documentation:build-dev.

Pour les procédures internes et les historiques, consultez [les notes de maintenance](../maintainer/).

### Distribution SymSvel

Le canal stable utilise `https://packages.symsvel.com`. En `--dev`, la CLI retire ce dépôt Satis du projet initial pour privilégier les sources GitHub de développement ; le catalogue de développement est accessible sur `https://packages-dev.symsvel.com`.

### Technical output language

The CLI emits its own help, progress and error diagnostics in English, independently of the project locale. Commands, options, exit codes and setup URLs are unchanged. Output from external programs is not translated. Tests cover the English diagnostics on supported platforms.


FR : en Setup local POSIX avec un compte PHP-FPM distinct, définir SYMSVEL_HTTP_USER si la détection est ambiguë. La finalisation Documents vérifie le propriétaire du stockage ; transférer uniquement le volume neuf et vide au compte HTTP avec l'administrateur système et qualifier le probe sous ce compte. permissions:fix ne change pas les droits documentaires.

EN: on local POSIX Setup with a separate PHP-FPM account, set SYMSVEL_HTTP_USER when detection is ambiguous. Documents completion checks storage ownership; coordinate transfer of only a new empty volume to the HTTP account with the system administrator and qualify the probe under that account. permissions:fix does not change document permissions.


FR : la préparation automatique locale du stockage est intégrée à create-project et setup sur POSIX. Autoriser ponctuellement le transfert si le terminal le demande ; après refus, reprendre avec symsvel setup. Aucun transfert de données existantes, aucune ACL partagée. Les versions antérieures et Windows conservent le parcours précédent.

EN: automatic local storage preparation is integrated into create-project and setup on POSIX. Explicitly authorize the handoff if prompted in the terminal; after refusal, resume with symsvel setup. No existing data transfer or shared ACL. Older versions and Windows retain their previous flow.


## Modules optionnels publics / Public optional modules

FR : `create-project` propose les modules publics compatibles avant toute création du projet. Sur macOS/Linux avec un terminal ANSI compatible : Haut/Bas, Espace, Entrée ; Ctrl+C annule avant création. Les autres consoles (dont Windows natif) conservent la sélection numérique. Toutes les cases sont initialement décochées. `--modules=brevo,google-login` sélectionne explicitement les slugs ; `--modules=none` ou un terminal non interactif sans sélection conserve le socle seul sans accès réseau de découverte. Un catalogue indisponible déclenche un avertissement et poursuit avec le socle en mode interactif ; une sélection explicite non vérifiable ou incompatible échoue avant la transaction. Le catalogue du canal stable/dev est consulté en lecture seule par son index Satis natif et ses includes vérifiés. Le plus récent enregistrement stable ou dev-dev doit déclarer `extra.symsvel-module.catalogue` (`schema: 1`, `name` et `description` FR/EN, `requiresAny` liste de scopes alternatifs, vide si aucun prérequis). Seuls les modules explicitement déclarés optionnels dans le catalogue sont proposés ; le manifeste natif du Back effectivement sélectionné reste l'autorité et est revérifié avant la transaction. Les libellés de sélection utilisent les mécanismes natifs Symfony Translation avec fallback EN et la langue du terminal ; l'entrée utilise Symfony Console. Les modules natifs sont installés et synchronisés par le bootstrap natif existant. Une seconde transaction, limitée aux modules publics sélectionnés et gardée par Tooling, intervient uniquement après succès du socle et avant Setup ; GitHub VCS reste le resolver du canal dev. La publication Satis doit être effective pour voir les métadonnées. Aucun module optionnel n'est activé automatiquement dans les Settings.

EN: `create-project` offers compatible public modules before creating the project. On compatible macOS/Linux ANSI terminals: Up/Down, Space, Enter; Ctrl+C cancels before creation. Other consoles (including native Windows) retain numeric selection. All choices start unchecked. `--modules=brevo,google-login` explicitly selects slugs; `--modules=none` or a noninteractive terminal without a selection installs only the baseline without discovery network access. An unavailable catalogue warns and continues with the baseline interactively; unverifiable or incompatible explicit selections fail before the transaction. The stable/dev Satis index and its verified includes provide read-only discovery. The latest stable or dev-dev record must declare `extra.symsvel-module.catalogue` (`schema: 1`, EN/FR `name` and `description`, `requiresAny` list of alternative scopes, empty if unrestricted). Only modules explicitly opting in to optional discovery are offered; the selected Back native manifest remains authoritative and is checked before the transaction. Selection text uses native Symfony Translation with EN fallback and terminal locale, and input uses Symfony Console. Native packages are installed and synchronized using the existing native bootstrap. A second Tooling-guarded transaction for selected public modules runs only after successful native installation and before Setup; GitHub VCS remains the dev resolver. Satis publication must have completed for metadata to be visible. Optional features are not automatically enabled in Settings.


FR : le format de découverte reconnaît le nom Satis natif `include/all$<sha1>.json` (ainsi que la variante sans signe dollar). Le test utilise le nom natif et vérifie l'empreinte avant lecture des données.

EN: discovery accepts the native Satis `include/all$<sha1>.json` name (and the variant without a dollar sign). The fixture uses the native name and verifies the digest before reading package metadata.

FR : le fixture de catalogue utilise littéralement le caractère dollar Satis, sans modifier la règle de découverte.

EN: the catalogue fixture preserves the literal Satis dollar character without changing discovery policy.


FR : les composants Symfony Console, HttpClient et Translation sont des dépendances Composer de la CLI, indépendantes du projet. Installer avec `composer install --no-interaction --no-plugins --no-scripts` dans le dossier CLI lors de l'installation/mise à jour. Pour les installations existantes, la CLI prépare automatiquement son vendor manquant à la première sélection ; `--modules=none` et les exécutions non interactives sans sélection ne le chargent pas. Le mode clavier POSIX restaure le TTY et le curseur après confirmation, annulation et exception. La CI teste un véritable pseudo-terminal sur macOS/Linux ainsi que le traitement des sélections et les dictionnaires sous Windows.

EN: Symfony Console, HttpClient and Translation are CLI-owned Composer dependencies, independent of the project. Run `composer install --no-interaction --no-plugins --no-scripts` in the CLI directory when installing/upgrading. Existing installations automatically prepare a missing CLI vendor on first selection; `--modules=none` and noninteractive runs without a selection do not load it. POSIX keyboard mode restores the TTY and cursor after confirmation, cancellation and exceptions. CI exercises a real pseudo-terminal on macOS/Linux and selection/dictionary logic on Windows.

FR : les versions de la CLI sont verrouillées par son propre composer.lock, généré par Composer en CI. Les vérifications Composer validate/audit et les tests de terminal font partie de la CI/release. Le test d'exclusion des modules natifs charge explicitement les dépendances CLI.

EN: CLI dependencies are pinned by its own Composer-generated composer.lock. Composer validate/audit and terminal checks are part of CI/release. The native exclusion fixture explicitly loads CLI dependencies.

FR : les diagnostics du test PTY distinguent les attributs avant/après en cas d'échec de restauration. EN: PTY failure diagnostics identify before/after attributes without weakening the assertion.

FR : sur Darwin, le retour au mode canonique positionne transitoirement PENDIN, état du noyau documenté par stty/termios. Une seconde restauration stty ne supprime pas cet état. La qualification exige l'égalité de tous les autres attributs, puis une saisie canonique réelle avec écho et l'égalité intégrale du snapshot après lecture. Les instructions tiennent sur deux lignes et le compteur n'utilise pas le séparateur de pluriels du traducteur Symfony.

EN: Darwin temporarily sets the kernel-managed PENDIN state on return to canonical mode, as documented by stty/termios. Reapplying stty does not clear it. Qualification requires equality of all other attributes, then a real canonical input with echo and full snapshot equality after the read. Key instructions span two lines and the position counter avoids Symfony's plural separator.


FR : les deux transactions gardent `SYMSVEL_DEFER_BUILDS=1` ; la synchronisation finale et la documentation précèdent le Setup, qui exécute les migrations du graphe complet. En cas d'échec de la seconde passe, le socle est conservé et le Setup n'est pas ouvert. Une ancienne version stable de Tooling qui ne fournit pas le garde-fou facultatif est refusée explicitement au lieu de contourner le bootstrap natif.

EN: both transactions retain `SYMSVEL_DEFER_BUILDS=1`; final synchronization and documentation precede Setup, which runs migrations for the complete graph. If the second stage fails, the baseline is retained and Setup is not opened. Older stable Tooling without the optional guard is explicitly refused instead of bypassing native bootstrap.

## Préparation des permissions runtime / Runtime permissions preparation

FR : avant de créer le projet, la CLI vérifie l'identité PHP HTTP détectable. Un seul compte PHP-FPM est sélectionné automatiquement si aucun processus Apache non privilégié n’a un autre UID. En cas d’ambiguïté, create-project et setup proposent le compte PHP du vhost par sélection explicite (flèches ou choix numérique), avec le dernier choix confirmé comme suggestion si son nom et son UID sont encore détectés. Sans terminal, définir `SYMSVEL_HTTP_USER` avant la commande. Cette variable est prioritaire. Le compte sélectionné est réutilisé pour les ACL et le stockage. Une liste de processus ne prouve pas le SAPI d'un vhost : indiquer explicitement le compte si le candidat FPM ne correspond pas au projet. En absence de worker détecté, le parcours CLI seul reste possible, mais l'accès HTTP externe n'est pas qualifié. Les racines cache/log sont créées avant Composer même dans ce cas. Une erreur de préparation ACL interrompt désormais l'installation au lieu de poursuivre ; le dossier éventuellement créé est conservé. La CLI initialise ses dépendances Symfony natives avant cette étape, même sans module facultatif. Aucun chmod global ni changement des droits documentaires. La conservation des ACL après Composer nécessite le Back corrigé ; les anciens Back stables restent inchangés.

EN: before project creation, the CLI checks the detectable PHP HTTP identity. A single PHP-FPM account is selected automatically only when no non-root Apache worker has a different UID. In ambiguous cases create-project and setup offer explicit virtual-host PHP account selection (arrow keys or numeric choice), suggesting the last confirmed choice only if its name and UID are still detected. In unattended mode set `SYMSVEL_HTTP_USER` before running the command. This explicit override takes precedence. The chosen account is reused for ACLs and storage. A process list does not prove a virtual host's SAPI: explicitly configure the account if the FPM candidate does not match the project. Without detected workers, CLI-only setup remains possible, but external HTTP access is unqualified. Cache/log roots are created before Composer even in that case. ACL preparation failure now stops installation rather than continuing; any already created directory is retained. The CLI initializes its native Symfony dependencies before this step, even without optional modules. No global chmod or document permission change. ACL preservation after Composer requires the corrected Back; older stable Back versions are unchanged.


## Récupération transactionnelle de développement / Development transaction recovery (draft)

FR : nécessite une version compatible de Tooling. Depuis la racine du projet (backend standard) ou directement depuis le dossier `backend`, `symsvel recovery:status` délègue au lanceur transactionnel existant. Le verrou Tooling exige actuellement le nom `backend` ; un nom personnalisé n’est pas pris en charge par cette récupération. La CLI ne remonte pas dans les dossiers parents et refuse deux lanceurs possibles ; aucun démarrage du noyau Symfony, aucune installation Composer, aucune lecture de provenance. Le lanceur et son autoload Tooling doivent rester utilisables. Si le runtime est endommagé ou la version incompatible, préserver les preuves et procéder au diagnostic manuel, sans mise à jour du workspace interrompu ni effacement du verrou. Statut : 0 = aucun marqueur ; 1 = interruption ou erreur ; 2 = utilisation invalide (codes de Tooling transmis tels quels).

Arrêter tous les écrivains du workspace et de la BDD, y compris les descendants, workers et cron ; examiner les journaux/checkpoints et vérifier ou restaurer manuellement le workspace et la base. Résoudre les journaux bloquants. Un SHA-256 conforme ne certifie pas la restauration. Seulement après vérification réelle, exécuter `symsvel recovery:finalize --transaction=ID --writers-stopped --verified-workspace --verified-database` avec l'identifiant affiché. La dernière confirmation est requise lorsqu'un journal BDD associé existe. La commande acquitte uniquement le marqueur exact, ne restaure rien et conserve les preuves. Ne jamais contourner le verrou. La livraison production et ses procédures sont indépendantes.

EN: requires compatible Tooling. From the project root (standard backend) or directly from the `backend` directory, `symsvel recovery:status` delegates to the existing transaction launcher. The Tooling guard currently requires the name `backend`; custom names are not supported by this recovery path. The CLI never searches parent directories and rejects ambiguous launchers; no Symfony kernel, Composer installation or provenance lookup. The launcher and its Tooling autoload must remain usable. If runtime is damaged or incompatible, retain evidence for manual diagnosis; do not update the interrupted workspace or remove its lock. Status: 0 = no marker; 1 = interruption or error; 2 = invalid usage (Tooling exit codes passed through unchanged).

Stop all workspace and database writers, including descendants, workers and cron; inspect journals/checkpoints and manually verify or restore workspace and database. Resolve blocking journals. Matching SHA-256 is not proof of recovery. Only after actual verification run `symsvel recovery:finalize --transaction=ID --writers-stopped --verified-workspace --verified-database` with the displayed ID. The last confirmation is mandatory for associated database evidence. The command acknowledges only the exact marker, restores nothing and preserves evidence. Never bypass the lock. Production delivery and recovery remain separate.

FR/EN: [Tooling transaction recovery contract / contrat de récupération Tooling](https://github.com/Symsvel-Framework/symsvel-tooling/blob/audit/transaction-hardening/docs/qualite/transactions.md). Qualification CI, Back assemblé et CT opérateur en cours / CI, assembled Back and operator crash-test qualification pending.

FR : les tests interprocessus de récupération identifient le backend par une preuve de fixture lue relativement au dossier courant, indépendamment de la représentation textuelle des chemins Windows ; arguments, locale et codes de sortie sont vérifiés séparément. Aucun changement de sélection du backend en production.

EN: recovery subprocess tests identify the backend through fixture evidence read relative to the working directory, independently of Windows path spelling; arguments, locale and exit codes are checked separately. No change to runtime backend selection.

## Diagnostics transactionnels / Transaction diagnostics (draft)

FR : les erreurs propres à la CLI lors de require/update/remove et recovery disposent d’identifiants stables `cli.*` et utilisent la langue du terminal (LC_ALL, LC_MESSAGES, LANG ; fallback EN). La CLI ne reproduit plus les arguments arbitraires de ces opérations dans son annonce de lancement ; les arguments sont transmis sans modification autre que les règles de canal déjà existantes. Les codes de sortie et les diagnostics Tooling sont conservés selon le contrat existant (recovery transmet le code exact ; les autres commandes renvoient 1 en cas d’échec). Les sorties brutes des outils externes peuvent toujours contenir des informations sensibles. Aucun Composer install n’est déclenché pour traduire un diagnostic. Les autres commandes historiques conservent leurs messages actuels.

EN: CLI-owned require/update/remove and recovery failures have stable `cli.*` identifiers and use the terminal locale (LC_ALL, LC_MESSAGES, LANG; EN fallback). Launch announcements no longer repeat arbitrary transaction arguments; arguments are forwarded unchanged except for existing channel rules. Exit codes and Tooling diagnostics follow the existing contract (recovery returns the exact child status; other commands return 1 on failure). Raw external output can still contain sensitive information. Translating a diagnostic never triggers Composer install. Other historical commands retain their current messages.

## doctor — Documents

FR — Depuis un projet contenant le worker Documents à son emplacement Composer standard, le diagnostic indique la compatibilité du système et les API de PHP CLI local. Contrôle informatif sans lancement du worker ni changement du code de sortie. Il ne valide ni le pool HTTP, ni les huit limites de déploiement, ni les codecs. Sur macOS 64 bits, la présence de DarwinAddressSpace distingue le moteur adapté des installations Linux seules.

EN — In a project with the Documents worker in its standard Composer location, doctor reports platform compatibility and local PHP CLI APIs. This advisory check never launches the worker or changes the exit code. It does not validate the HTTP pool, eight deployment limits or codecs. On 64-bit macOS the DarwinAddressSpace file distinguishes the updated worker from Linux-only installations.


FR : sur macOS/Linux, la CLI propose les comptes détectés avec leur origine (Apache/PHP-FPM) et une saisie manuelle pour un autre compte. Le choix reste à confirmer ; aucun compte réel n'est présélectionné au premier passage. La préférence utilisateur `$XDG_CONFIG_HOME/symsvel/http-account.json` (par défaut `~/.config/symsvel/http-account.json`) est privée, locale à la machine et ne contient que le nom et l'UID du dernier compte confirmé. Une préférence absente, invalide ou non concordante est ignorée ; si l'enregistrement échoue, l'installation peut continuer. Aucun compte n'est sélectionné automatiquement depuis la préférence, notamment en mode non interactif. Les paramètres explicites `SYMSVEL_HTTP_USER` et les comptes uniques conservent leur priorité et ne modifient pas cette préférence. Aucun changement de droits, transfert documentaire, ni modification du projet via la préférence. La supprimer réinitialise la suggestion. Le Setup affiche toujours l'identité choisie ; la liste de processus ne prouve pas le SAPI d'un vhost.

EN: on macOS/Linux, the CLI offers detected accounts with their origin (Apache/PHP-FPM) and manual entry for another account. Confirmation remains required; no real account is preselected on the first run. The private, machine-local user preference `$XDG_CONFIG_HOME/symsvel/http-account.json` (default `~/.config/symsvel/http-account.json`) contains only the name and UID of the last confirmed account. Missing, invalid or mismatched preferences are ignored; setup can continue if saving fails. No account is automatically selected from the preference, including in unattended mode. Explicit `SYMSVEL_HTTP_USER` and unique accounts retain priority and do not modify this preference. No permission change, document handoff or project mutation is performed by the preference. Removing it resets the suggestion. Setup still displays the selected identity; a process list does not prove a virtual host's SAPI.
