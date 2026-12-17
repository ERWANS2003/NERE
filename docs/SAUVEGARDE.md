# Sauvegarde et restauration de l'intranet

## Sauvegarde automatique

Chaque nuit à 2 h, la tâche planifiée **Backup ITSM Néré Mining** (compte SYSTEM)
lance `scripts\sauvegarde\Sauvegarder-Intranet.ps1`. Le script produit
`C:\Backups\ITSM\intranet_AAAAMMJJ_HHmmss.zip`, qui contient :

| Élément | Contenu |
| --- | --- |
| `base.dump` | base PostgreSQL `itsm_nere_mining` (format `pg_dump -F c`) |
| `storage-app\` | fichiers déposés : pièces jointes des tickets et des annonces |
| `env.txt` | copie du `.env` (avec `APP_KEY` et les mots de passe) |

- Les archives de plus de 14 jours sont supprimées.
- Le dossier `C:\Backups\ITSM` est réservé aux administrateurs et à SYSTEM, car il contient le `.env`.
- L'état de la dernière sauvegarde s'affiche dans **Admin > Santé du serveur**. Il passe en rouge après 36 h sans sauvegarde réussie.

Pour lancer une sauvegarde à la main, dans PowerShell en administrateur sur le serveur :

```powershell
powershell -ExecutionPolicy Bypass -File C:\inetpub\wwwroot\itsm-nere-mining\scripts\sauvegarde\Sauvegarder-Intranet.ps1
```

## Copie hors du serveur

Par défaut, les sauvegardes restent sur le disque du serveur : si ce disque est perdu,
elles le sont aussi. Le lecteur `E:` ne suffit pas, car c'est une partition du même
disque virtuel que `C:`.

Pour copier chaque archive sur un partage réseau, ajoutez `-Copie` aux arguments de la
tâche planifiée. Le compte ordinateur du serveur (`NEREMINING\OUA-NM-INTRANET$`, utilisé
par SYSTEM sur le réseau) doit avoir le droit d'écriture sur ce partage.

```
-NoProfile -ExecutionPolicy Bypass -File "C:\inetpub\wwwroot\itsm-nere-mining\scripts\sauvegarde\Sauvegarder-Intranet.ps1" -Copie "\\serveur\sauvegardes\intranet"
```

La même durée de conservation (14 jours) s'applique à la copie. La page Santé indique
si une copie est configurée.

### Copie croisée intranet / site web (partages prêts, copie pas encore active)

Les deux serveurs doivent se garder mutuellement une copie de leurs sauvegardes. Les
partages sont créés, mais le 30/11/2026 l'accès réseau du compte SYSTEM (compte
ordinateur) d'un serveur à l'autre est refusé par Active Directory : « The target
account name is incorrect » de l'intranet vers le site, « The user name or password is
incorrect » du site vers l'intranet. Il faut d'abord corriger les comptes ordinateurs
`OUA-NM-INTRANET$` et `OUA-NM-WEBSITE$` (SPN `cifs/...` en double ou mot de passe
machine désynchronisé, à vérifier par l'administrateur AD), puis ajouter `-Copie` aux
deux tâches :

| Sauvegarde | Archive locale | Copie sur l'autre serveur |
| --- | --- | --- |
| Intranet (`OUA-NM-INTRANET`) | `C:\Backups\ITSM` | `\\OUA-NM-WEBSITE.neremining.com\SauvegardesIntranet$` (`C:\Backups\Copie-Intranet`) |
| Site web (`OUA-NM-WEBSITE`) | `C:\Backups\Site` | `\\OUA-NM-INTRANET.neremining.com\SauvegardesSite$` (`C:\Backups\Copie-Site`) |

Chaque partage (masqué, `$`) n'accorde l'écriture qu'au compte ordinateur de l'autre
serveur ; le dossier est réservé aux administrateurs et à SYSTEM.

## Sauvegarde du site web

Sur `OUA-NM-WEBSITE` (192.168.10.202), la tâche **Backup Site Nere Mining** (SYSTEM,
chaque nuit à 2 h 30) lance `C:\Scripts\Sauvegarde\Sauvegarder-Site.ps1`, copie de
`scripts\sauvegarde\Sauvegarder-Intranet.ps1` avec :

```
-App "C:\inetpub\wwwroot\nere_website" -Destination "C:\Backups\Site" -Prefixe site
```

(plus `-Copie "\\OUA-NM-INTRANET.neremining.com\SauvegardesSite$"` une fois la copie croisée réparée).

### État affiché dans l'intranet

Le serveur du site envoie lui-même l'état de sa sauvegarde à l'intranet, toutes les heures, en
HTTPS (`POST /api/sauvegarde-site/etat`, protégé par un jeton). Aucun partage réseau ni copie
croisée n'est nécessaire. L'état s'affiche dans **Supervision réseau > Sauvegardes** :
dernière archive, taille, nombre d'archives, résultat de la tâche et espace libre.
**Santé du serveur** alerte si la dernière sauvegarde a plus de 36 h ou si la tâche a échoué.

Installation (une fois) :

1. Sur l'intranet, le jeton est la valeur `SAUVEGARDE_SITE_JETON` du `.env`
   (une copie est déposée dans `C:\Install\etat-site\jeton.txt`, lisible par les administrateurs).
2. Copier `scripts\sauvegarde\site\Envoyer-Etat-Site.ps1` et `Installer-Etat-Site.ps1` sur
   `OUA-NM-WEBSITE`, dans un même dossier.
3. Y lancer `Installer-Etat-Site.ps1` dans PowerShell en administrateur et coller le jeton.
   Le script crée la tâche **NERE - Etat sauvegarde site** (SYSTEM, toutes les heures à h20)
   et fait un premier envoi. Le résultat du dernier envoi est dans
   `C:\Scripts\Sauvegarde\etat-site.log`.

Le certificat HTTPS de l'intranet est auto-signé : le script n'accepte que lui, par son
empreinte (`-Empreinte`, valeur par défaut dans `Installer-Etat-Site.ps1`). Au renouvellement
du certificat (expiration le 26/10/2028), relancer l'installeur avec la nouvelle empreinte.
Installé sur `OUA-NM-WEBSITE` le 10/12/2026.

Tant que le site n'a rien envoyé, la commande `intranet:etat-sauvegarde-site` (chaque heure)
relève à la place les archives reçues par copie croisée dans `C:\Backups\Copie-Site`.

L'archive `site_AAAAMMJJ_HHmmss.zip` contient la base `nere_website_db`, `storage\app`
(images et documents du site) et le `.env`. Son état est écrit dans
`C:\inetpub\wwwroot\nere_website\storage\app\sauvegarde-statut.json`. La restauration suit
les mêmes étapes que ci-dessous, avec le dossier et la base du site. Après une modification
de `Sauvegarder-Intranet.ps1`, recopiez-le sur le serveur web.

## Jobs Veeam (OUA-NM-SQL)

Veeam Backup & Replication 13 (édition **Community**, gratuite), installé sur `OUA-NM-SQL`
(192.168.10.203), sauvegarde les machines virtuelles de Ouaga (intranet, site, serveur de
fichiers, SQL) et les lecteurs partagés. L'édition Community n'ouvre pas l'API REST de Veeam
(réponse « License restrictions apply ») : c'est `OUA-NM-SQL` qui envoie l'état de ses jobs.

Chaque heure (à h25), la tâche **NERE - Etat Veeam** (SYSTEM) de `OUA-NM-SQL` lance
`C:\Scripts\Veeam\Envoyer-Etat-Veeam.ps1` avec PowerShell 7 (le module Veeam 13 l'exige). Le
script lit les jobs avec le module PowerShell de Veeam et les envoie en HTTPS à l'intranet
(`POST /api/veeam/etat`, protégé par le jeton `VEEAM_JETON` du `.env`). Le script n'accepte que
le certificat de l'intranet, par son empreinte. Résultat du dernier envoi :
`C:\Scripts\Veeam\etat-veeam.log`.

L'état s'affiche dans **Supervision réseau > Sauvegardes**. **Santé du serveur** alerte si un
job actif est en échec, si un job planifié n'a pas tourné depuis 36 h, ou si `OUA-NM-SQL` n'a
plus rien envoyé depuis 3 h.

Installation (une fois) : sur l'intranet, mettre un jeton aléatoire dans `VEEAM_JETON`
(`php artisan config:cache`), puis copier `scripts\sauvegarde\veeam\Envoyer-Etat-Veeam.ps1` et
`Installer-Etat-Veeam.ps1` sur `OUA-NM-SQL` et y lancer `Installer-Etat-Veeam.ps1` en
administrateur (il demande le jeton). Installé le 14/12/2026.

Avec une édition payante de Veeam, l'intranet peut aussi lire l'API REST lui-même
(`intranet:etat-veeam`, compte « Veeam Backup Viewer » saisi avec
`scripts\sauvegarde\veeam\Configurer-Veeam.ps1`).

## Restauration depuis l'intranet

Dans **Supervision réseau > Sauvegardes**, le bouton **Restaurer** de l'intranet ou du site web
(super administrateurs seulement, mot de passe redemandé) ouvre une page où l'on choisit :

- l'archive (les 14 dernières nuits, plus les sauvegardes de sécurité) ;
- les éléments : base de données, fichiers déposés, `.env` (seulement s'il a été perdu ; l'actuel est
  gardé en `.env.avant-restauration-<date>`) ;
- une sauvegarde de sécurité de l'état actuel avant de restaurer (cochée par défaut ; si elle
  échoue, rien n'est modifié).

Il faut taper `RESTAURER` pour confirmer. L'application ne restaure rien elle-même (elle n'a pas
accès à `C:\Backups`) : elle dépose une demande dans `storage\app\restauration`, exécutée par une
tâche planifiée SYSTEM. Une demande non prise en charge en 30 minutes n'est plus exécutée ; tant
qu'elle n'a pas démarré, elle peut être annulée. L'opération (`scripts\sauvegarde\Restaurer-Sauvegarde.ps1`) :
extraction de l'archive, sauvegarde de sécurité, `artisan down`, `pg_restore --clean` en une seule
transaction (en cas d'erreur la base reste intacte), remise de `storage\app`, `optimize`, `artisan up`.
L'état et le journal s'affichent sur la page de restauration. La demande est notée dans le journal
d'audit et dans `storage\logs` (le journal d'audit est dans la base : il revient à la date de l'archive).

Installation (une fois) :

- **Intranet** : sur OUA-NM-INTRANET, en administrateur :
  ```powershell
  powershell -ExecutionPolicy Bypass -File C:\inetpub\wwwroot\itsm-nere-mining\scripts\sauvegarde\Installer-Restauration-Intranet.ps1
  ```
  Tâche **NERE - Restauration intranet** (SYSTEM, chaque minute), qui lance
  `Traiter-Restauration-Intranet.ps1` depuis le dépôt.
- **Site web** : copier `scripts\sauvegarde\Restaurer-Sauvegarde.ps1`,
  `scripts\sauvegarde\site\Traiter-Restauration-Site.ps1` et `Installer-Restauration-Site.ps1` dans
  un même dossier de OUA-NM-WEBSITE, puis y lancer `Installer-Restauration-Site.ps1` en
  administrateur. Prérequis : `Installer-Etat-Site.ps1` déjà installé (même jeton) et
  `C:\Scripts\Sauvegarde\Sauvegarder-Site.ps1` présent. Tâche **NERE - Restauration site**
  (SYSTEM, toutes les 2 minutes) : elle envoie la liste des archives à l'intranet
  (`POST /api/sauvegarde-site/restauration`) et reçoit la demande en attente. Journal :
  `C:\Scripts\Sauvegarde\restauration-site.log`.

## Restauration manuelle

Sur le serveur, en administrateur. L'opération remplace les données actuelles.

1. Extraire l'archive voulue, par exemple dans `C:\Install\restauration`.
2. Mettre le site en maintenance :
   ```powershell
   cd C:\inetpub\wwwroot\itsm-nere-mining
   C:\PHP\php.exe artisan down
   ```
3. Restaurer la base. `pg_restore` demande le mot de passe `DB_PASSWORD` du `.env` :
   ```powershell
   & 'C:\Program Files\PostgreSQL\18\bin\pg_restore.exe' -h 127.0.0.1 -U <DB_USERNAME> -d itsm_nere_mining --clean --if-exists C:\Install\restauration\base.dump
   ```
4. Remettre les fichiers déposés :
   ```powershell
   robocopy C:\Install\restauration\storage-app C:\inetpub\wwwroot\itsm-nere-mining\storage\app /E
   ```
5. Si le `.env` a été perdu, le recopier depuis `env.txt`. Sans le bon `APP_KEY`,
   les sessions sont perdues et les valeurs chiffrées deviennent illisibles.
6. Relancer le site :
   ```powershell
   C:\PHP\php.exe artisan optimize
   C:\PHP\php.exe artisan up
   ```
