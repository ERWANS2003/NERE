# Mise en production de l'intranet par SSH

Procedure suivie par les agents (Claude Code ou autre) et par l'equipe IT pour publier une
version de l'intranet sur le serveur de production.

| | |
| --- | --- |
| Serveur | `OUA-NM-INTRANET` (192.168.10.206), Windows Server, IIS |
| Application | `C:\inetpub\wwwroot\itsm-nere-mining` (depot Git, branche `main`) |
| URL | https://OUA-NM-INTRANET.neremining.com |
| SSH | utilisateur `KARMADMIN`, cle `~/.ssh/nere_intranet_ed25519` (pas de mot de passe) |
| Poste autorise | le pare-feu du serveur n'ouvre le port 22 qu'au poste 192.168.10.27 |

Les variables `NERE_SSH_HOTE`, `NERE_SSH_UTILISATEUR` et `NERE_SSH_CLE` remplacent ces valeurs
si besoin. La mise en place de SSH est decrite dans `scripts/ssh/Activer-SSH-Serveur.ps1`.

## Deploiement automatique a chaque push sur main

Le workflow `.github/workflows/deploiement.yml` met en production chaque push sur `main` :

1. sur GitHub (machine Ubuntu) : `composer install`, `npm ci`, `npm run build`, tests Pest.
   Si un test echoue, rien n'est deploye ;
2. sur le serveur, par le runner auto-heberge (label `intranet`, service Windows sous SYSTEM,
   dans `C:\actions-runner`) : `scripts/deploiement/serveur/Deployer-Depuis-Runner.ps1`
   (sauvegarde de la base, `git fetch` + fast-forward jusqu'au commit pousse, migrations,
   remplacement de `public\build` par le build de GitHub, caches ; les 5 derniers anciens builds
   sont gardes), puis `Verifier-Production.ps1` (vues, erreurs Laravel, planificateur,
   SentinelOne, `/login`). Le job echoue et GitHub previent par e-mail si un controle echoue.

Un seul deploiement a la fois : un push arrive pendant un deploiement attend son tour. Le
deploiement se relance a la main depuis l'onglet Actions (« Run workflow »). L'historique et les
journaux de chaque deploiement sont dans l'onglet Actions du depot.

**Installation du runner** (une fois, par un administrateur, sur le serveur, en administrateur) :
`scripts\deploiement\serveur\Installer-Runner.ps1`. Il telecharge le runner officiel, verifie son
SHA256 et demande le jeton d'enregistrement (GitHub : Settings > Actions > Runners > New
self-hosted runner). Le serveur doit pouvoir joindre `github.com` en HTTPS.

**Securite, depot public** : un runner auto-heberge execute ce que les workflows lui donnent.
Dans GitHub, Settings > Actions > General > « Fork pull request workflows from outside
collaborators », choisir **Require approval for all outside collaborators**, pour qu'une pull
request d'un inconnu ne puisse pas lancer de code sur le serveur. Rendre le depot prive est
encore plus sur (il faudra alors donner au serveur un acces en lecture pour `git fetch`).

## Regles a respecter

1. **Pousser sur main = mettre en production.** Un agent ne pousse sur `main` qu'apres un
   accord explicite de l'utilisateur pour la mise en production (« deploie »). Une approbation
   ne vaut que pour ce deploiement. Le deploiement manuel ci-dessous reste disponible si le
   runner est arrete.
2. **Tests verts avant** : `LDAP_ENABLED=false php vendor/bin/pest --parallel`.
3. **Seul ce qui est committe et pousse part** : le serveur fait `git pull` de `origin/main`.
   Ne jamais committer `.claude/`, `docs/*.docx`, `send_test_email.php`, `test_smtp_socket.php`,
   ni `.env`, `.pfx` ou cles privees.
4. **Sauvegarde de la base avant toute modification** : le script s'arrete si elle echoue.
5. **Jamais deux envois en parallele** : deux envois du build ecrivent dans le meme fichier et
   le corrompent (le controle SHA256 le detecte, il suffit de relancer).
6. **Aucun secret dans les sorties** : ne pas afficher le `.env`, les mots de passe (base, SMTP,
   LDAP), les cles VAPID ni les communautes SNMP. Pour lire une valeur, afficher seulement si
   elle est renseignee.
7. **Ne pas toucher aux donnees du serveur** (comptes, tickets, supervision...) sans avoir montre
   la liste a l'utilisateur et obtenu son accord. Pas de reglage persistant du serveur (pare-feu,
   IIS, `php.ini`, taches planifiees) sans accord.
8. **SentinelOne** protege le serveur. Ne jamais chercher a le contourner. S'il bloque ou met en
   quarantaine quelque chose, s'arreter et prevenir l'utilisateur (voir « Incidents »).

## Deploiement manuel en une commande (si le runner est arrete)

Depuis la racine du depot, dans Git Bash, sur `main` a jour et pousse :

```bash
bash scripts/deploiement/deployer.sh
```

Le script :

1. verifie la branche, que `main` = `origin/main`, et qu'aucun autre envoi n'est en cours ;
2. lance `npm run build` et compresse `public/build` ;
3. envoie le zip en morceaux base64 (une commande SSH par morceau), le reconstitue sur le
   serveur et compare le SHA256 : en cas d'ecart, rien n'est modifie ;
4. sur le serveur (`scripts/deploiement/distant/deployer.ps1`) : sauvegarde de la base par la
   tache « Backup ITSM Nere Mining » (code 0 exige), `git pull --ff-only`, `migrate --force`,
   remplacement de `public\build` (l'ancien reste en `public\build-avant-<date>`),
   `view:clear` et `optimize` ;
5. verifications (`distant/verifier.ps1`) : vues compilees, cache des routes, erreurs Laravel
   et evenements SentinelOne depuis le debut, etat du planificateur, fichiers suivis supprimes,
   codes HTTP de `/login` (200) et `/intranet` (302).

Verifications seules, sans toucher au code ni aux donnees (seul le cache des vues est
recompile) : `bash scripts/deploiement/deployer.sh --verifier`.

Pour lancer un autre script PowerShell sur le serveur : `bash scripts/deploiement/distant.sh mon-script.ps1`.
Pour un script PHP ponctuel, l'ecrire dans `storage\app`, le lancer avec `C:\PHP\php.exe`
(apres `$env:OPENSSL_CONF = 'C:\PHP\extras\ssl\openssl.cnf'`), puis le supprimer.

## Lire le resultat

- `sauvegarde base ... : resultat 0` puis `ok` : la mise en production est faite.
- `Nothing to migrate.` est normal quand il n'y a pas de migration.
- Planificateur : juge sur son temoin (dernier passage il y a 5 min au plus = OK), pas sur le
  code de retour Windows de la tache, qui varie quand un passage est encore en cours.
- « Fichiers suivis supprimes » : `scripts/https/poste/Installer-Intranet-NERE.exe` manque
  volontairement (retire du serveur le 30/11/2026 apres une alerte SentinelOne, avec accord).
  Tout autre fichier liste est anormal.
- Une erreur `routes-v7.php` introuvable juste pendant `optimize` peut venir du planificateur
  qui tourne au meme moment : relancer `--verifier` une minute apres ; si elle ne revient pas,
  c'etait passager.
- Rendre compte a l'utilisateur : commit deploye, sauvegarde faite, resultats des controles,
  dossier `public\build-avant-<date>` pour revenir en arriere, et ce qui n'a pas ete verifie
  (par exemple les pages connectees). Lui conseiller Ctrl+F5.

## Revenir en arriere

Seulement avec l'accord de l'utilisateur.

- **Affichage (CSS/JS)** : sur le serveur, renommer `public\build` puis remettre
  `public\build-avant-<date>` a sa place, puis `php artisan view:clear`.
- **Code** : revenir au commit precedent avec un commit de retour (`git revert`) pousse sur
  `main`, puis redeployer. Une migration deja passee se defait avec `php artisan migrate:rollback`
  seulement si elle est reversible et apres accord.
- **Donnees** : restauration de la sauvegarde, voir `docs/SAUVEGARDE.md`.

## Incidents connus

- **SSH refuse** (`Connection refused` ou delai) : le service `sshd` a pu etre arrete, par
  exemple par SentinelOne. Demander a l'utilisateur de lancer `Start-Service sshd` sur le serveur.
- **Erreur 500 apres une intervention de SentinelOne** : il a pu supprimer des fichiers suivis.
  `--verifier` les liste (« fichiers suivis supprimes »). Les restaurer avec
  `git checkout HEAD -- <fichiers>` apres sauvegarde et accord de l'utilisateur, puis lui
  conseiller de signaler l'evenement a l'equipe securite.
- **Pas d'acces Internet depuis le build** : `npm run build` se fait sur le poste, jamais sur le
  serveur (pas de Node en production).
