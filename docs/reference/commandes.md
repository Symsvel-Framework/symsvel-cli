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
