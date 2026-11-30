# Sauvegardes SQL Server

Petite application web, independante de l'intranet, hebergee sur le serveur de l'intranet
(`https://OUA-NM-INTRANET.neremining.com:8444`). Elle sauvegarde chaque jour les bases des
serveurs SQL Server du reseau.

- Connexion avec le compte Windows, reservee aux membres du groupe AD configure
  (`groupe_autorise`, groupes imbriques compris).
- Serveurs SQL Server : authentification Windows (compte ordinateur `NEREMINING\OUA-NM-INTRANET$`)
  ou compte SQL. Les mots de passe SQL sont chiffres (AES-256-GCM) avec la cle de `config.php`.
- Plans : une base ou toutes les bases utilisateur d'un serveur, une heure par jour (UTC),
  une duree de conservation. Bouton "Sauvegarder maintenant".
- Sauvegarde complete `COPY_ONLY` (ne perturbe pas les sauvegardes deja en place sur le serveur
  SQL), avec `CHECKSUM`, compressee sauf edition Express, puis controlee par `RESTORE VERIFYONLY`.
- Fichiers : `D:\SauvegardesSQL\<serveur>\<base>\<base>_AAAAMMJJ_HHMMSS.bak`. Les fichiers plus
  vieux que la conservation sont supprimes, le plus recent est toujours garde.
- Tableau de bord : etat de chaque plan, alerte si echec ou aucune reussite depuis 36 h,
  historique des 100 dernieres sauvegardes.

Les sauvegardes tournent dans la tache planifiee **Sauvegardes SQL Server** (chaque minute, SYSTEM),
qui lance `bin\worker.php`. Une seule instance a la fois ; les bases passent l'une apres l'autre.

## Installation

Pre-requis sur le serveur de l'intranet :

- PHP deja utilise par l'intranet, avec les extensions `ldap`, `openssl`, `pdo_sqlite` ;
- `sqlcmd` : installer "Microsoft ODBC Driver 17 (ou 18) for SQL Server" puis
  "Microsoft Command Line Utilities for SQL Server" ;
- un disque avec assez de place pour les .bak (par defaut `D:\SauvegardesSQL`).

Dans PowerShell en administrateur, depuis ce dossier :

```powershell
.\Installer-SauvegardesSQL.ps1 -GroupeAutorise 'CN=GG-Admins-IT,OU=Groupes,DC=neremining,DC=com' -ComptesEcriture 'NEREMINING\SRV-SQL01$'
```

Le script copie le code dans `C:\inetpub\sauvegardes-sql`, cree
`C:\ProgramData\SauvegardesSQL\config.php` (cle de chiffrement generee) et la base SQLite, le
dossier et le partage `\\OUA-NM-INTRANET\SauvegardesSQL`, le site IIS (HTTPS avec le certificat de
l'intranet) et la tache planifiee. Relancer le script met a jour le code sans toucher a la
configuration ni aux donnees.

Sauvegardez `C:\ProgramData\SauvegardesSQL\config.php` : sans sa cle, les mots de passe SQL
enregistres sont a ressaisir.

## Droits cote SQL Server

C'est le service SQL Server lui-meme qui ecrit le fichier .bak sur le partage. Deux droits sont
donc necessaires pour chaque serveur SQL :

1. **Ecriture sur le partage** pour le compte de service SQL Server. Le bouton "Tester la
   connexion" de l'interface affiche ce compte quand il est lisible.
   - compte de domaine (ex. `NEREMINING\svc-sql`) : l'ajouter a `-ComptesEcriture` ;
   - compte virtuel ou local (`NT Service\MSSQLSERVER`, `NT AUTHORITY\NETWORK SERVICE`) : sur le
     reseau, c'est le compte ordinateur du serveur SQL qui se presente, ajouter
     `NEREMINING\<NOM-SERVEUR-SQL>$`.

   Pour ajouter un compte apres l'installation, relancer le script avec `-ComptesEcriture`.

2. **Droit de sauvegarder** pour le compte utilise par l'interface : role `db_backupoperator`
   sur chaque base (ou `sysadmin`). Avec l'authentification Windows, creer le login du compte
   ordinateur de l'intranet :

   ```sql
   CREATE LOGIN [NEREMINING\OUA-NM-INTRANET$] FROM WINDOWS;
   -- puis, dans chaque base a sauvegarder :
   CREATE USER [NEREMINING\OUA-NM-INTRANET$] FOR LOGIN [NEREMINING\OUA-NM-INTRANET$];
   ALTER ROLE db_backupoperator ADD MEMBER [NEREMINING\OUA-NM-INTRANET$];
   ```

   Pour un plan "toutes les bases", le login doit aussi voir les bases (`VIEW ANY DATABASE`,
   accorde par defaut). Le plus simple reste `sysadmin` sur un compte dedie.

Le pare-feu doit laisser passer le port SQL (1433 par defaut, ou celui de l'instance nommee et
UDP 1434 pour SQL Browser) du serveur intranet vers les serveurs SQL, et le SMB (445) des
serveurs SQL vers le serveur intranet.

## Restauration

Sur le serveur SQL, dans SQL Server Management Studio ou `sqlcmd`. Le compte de service SQL
Server doit pouvoir lire le partage.

```sql
-- Fichiers contenus dans la sauvegarde (noms logiques pour MOVE) :
RESTORE FILELISTONLY FROM DISK = N'\\OUA-NM-INTRANET\SauvegardesSQL\Sage\PAIE\PAIE_20261201_010000.bak';

-- Restaurer sous un autre nom pour verifier sans toucher a la base en production :
RESTORE DATABASE [PAIE_restauree]
FROM DISK = N'\\OUA-NM-INTRANET\SauvegardesSQL\Sage\PAIE\PAIE_20261201_010000.bak'
WITH MOVE N'PAIE' TO N'D:\SQLData\PAIE_restauree.mdf',
     MOVE N'PAIE_log' TO N'D:\SQLData\PAIE_restauree_log.ldf',
     STATS = 10;
```

Pour remplacer la base existante, utiliser son nom avec `WITH REPLACE` apres avoir arrete
les applications qui l'utilisent.

## Fichiers

| Emplacement | Contenu |
| --- | --- |
| `C:\inetpub\sauvegardes-sql\public` | racine du site IIS |
| `C:\inetpub\sauvegardes-sql\bin\worker.php` | execution des plans (tache planifiee) |
| `C:\ProgramData\SauvegardesSQL\config.php` | configuration et cle de chiffrement |
| `C:\ProgramData\SauvegardesSQL\sauvegardes.sqlite` | serveurs, plans, historique |
| `D:\SauvegardesSQL` | fichiers .bak (partage `SauvegardesSQL`) |

Pour tester en local, `SAUVEGARDES_SQL_CONFIG` peut pointer vers un autre `config.php`.
