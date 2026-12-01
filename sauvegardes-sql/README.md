# Sauvegardes SQL Server

Petite application web, independante de l'intranet, hebergee sur le serveur de l'intranet
(`https://OUA-NM-INTRANET.neremining.com:8444`). Elle sauvegarde chaque jour les bases des
serveurs SQL Server du reseau. L'etat des plans s'affiche aussi dans l'intranet
(Supervision reseau > Sauvegardes) et les echecs remontent dans Sante du serveur.

- Connexion avec le compte Windows, reservee aux membres du groupe AD configure
  (`groupe_autorise`, groupes imbriques compris).
- Serveurs SQL Server : authentification Windows (compte ordinateur `NEREMINING\OUA-NM-INTRANET$`)
  ou compte SQL. Les mots de passe SQL sont chiffres (AES-256-GCM) avec la cle de `config.php`.
- Plans : une base ou toutes les bases utilisateur d'un serveur, une heure par jour (UTC),
  une duree de conservation. Bouton "Sauvegarder maintenant".
- Sauvegarde complete `COPY_ONLY` (ne perturbe pas les sauvegardes deja en place sur le serveur
  SQL), avec `CHECKSUM`, compressee sauf edition Express, puis controlee par `RESTORE VERIFYONLY`.
- Tableau de bord : etat de chaque plan, alerte si echec ou aucune reussite depuis 36 h,
  historique des 100 dernieres sauvegardes.

## Ou vont les fichiers : sur chaque serveur, avec copie croisee

Les .bak ne passent pas par le serveur de l'intranet : chaque serveur SQL les ecrit lui-meme.

1. **Sauvegarde locale** dans le dossier du serveur (reglage "Dossier sur ce serveur SQL") :
   `<dossier>\<base>\<base>_AAAAMMJJ_HHMMSS.bak`.
2. **Copie croisee** : le meme serveur SQL refait la sauvegarde sur le partage du serveur choisi
   dans "Copie de ses sauvegardes sur" : `<partage du partenaire>\Copie-<serveur>\<base>\...`.
   Exemple en boucle : SQL-02 vers SQL-03, SQL-03 vers THALIA, THALIA vers SQL-02.
3. Apres chaque sauvegarde reussie, les .bak plus vieux que la conservation sont supprimes dans
   les deux dossiers (`xp_delete_file`) ; la sauvegarde qui vient d'etre faite reste toujours.

Une copie en echec met le plan en "Echec" (la sauvegarde locale est gardee et indiquee dans le
message). Les sauvegardes tournent dans la tache planifiee **Sauvegardes SQL Server** (chaque
minute, SYSTEM), qui lance `bin\worker.php`. Une seule instance a la fois ; les bases passent
l'une apres l'autre.

## Installation sur le serveur de l'intranet

Pre-requis :

- PHP deja utilise par l'intranet, avec les extensions `ldap`, `openssl`, `pdo_sqlite` ;
- `sqlcmd` : installer "Microsoft ODBC Driver 17 (ou 18) for SQL Server" puis
  "Microsoft Command Line Utilities for SQL Server".

Dans PowerShell en administrateur, depuis ce dossier :

```powershell
.\Installer-SauvegardesSQL.ps1 -GroupeAutorise 'CN=GG-Admins-IT,OU=Groupes,DC=neremining,DC=com'
```

Le script copie le code dans `C:\inetpub\sauvegardes-sql`, cree
`C:\ProgramData\SauvegardesSQL\config.php` (cle de chiffrement generee) et la base SQLite, le site
IIS (HTTPS avec le certificat de l'intranet) et la tache planifiee. Relancer le script met a jour
le code sans toucher a la configuration ni aux donnees.

Sauvegardez `C:\ProgramData\SauvegardesSQL\config.php` : sans sa cle, les mots de passe SQL
enregistres sont a ressaisir.

## A preparer sur chaque serveur SQL

1. **Un dossier** sur un disque avec assez de place, par exemple `E:\SauvegardesSQL`.
2. **Un partage** de ce dossier pour les copies des autres serveurs, par exemple
   `SauvegardesSQL$` (le `$` le masque dans le voisinage reseau). Droits de partage et NTFS :
   modification pour le compte de service SQL Server de chaque serveur qui y depose ses copies.
   - compte de domaine (ex. `NEREMINING\svc-sql`) : ce compte ;
   - compte virtuel ou local (`NT Service\MSSQLSERVER`, `NT SERVICE\MSSQL$INSTANCE`) : sur le
     reseau, c'est le compte ordinateur qui se presente, donc `NEREMINING\<SERVEUR-SQL>$`.

   Le bouton "Tester la connexion" de l'interface affiche le compte de service de chaque serveur.
3. **Le droit `sysadmin`** pour le compte utilise par l'interface : il sauvegarde toutes les
   bases, cree les dossiers (`xp_create_subdir`) et supprime les anciens fichiers
   (`xp_delete_file`). Avec l'authentification Windows :

   ```sql
   CREATE LOGIN [NEREMINING\OUA-NM-INTRANET$] FROM WINDOWS;
   ALTER SERVER ROLE sysadmin ADD MEMBER [NEREMINING\OUA-NM-INTRANET$];
   -- SQL Server 2008 / 2008 R2 :
   -- EXEC sp_addsrvrolemember 'NEREMINING\OUA-NM-INTRANET$', 'sysadmin';
   ```

Pare-feu : le port SQL de chaque instance (1433, ou son port dynamique pour une instance nommee,
et UDP 1434 pour SQL Browser) doit etre ouvert depuis le serveur de l'intranet ; le SMB (445)
doit etre ouvert entre les serveurs SQL qui se copient leurs sauvegardes.

## Restauration

Sur le serveur SQL, dans SQL Server Management Studio ou `sqlcmd`, depuis la sauvegarde locale ou
depuis la copie chez le serveur partenaire (le compte de service SQL Server doit pouvoir lire le
fichier).

```sql
-- Fichiers contenus dans la sauvegarde (noms logiques pour MOVE) :
RESTORE FILELISTONLY FROM DISK = N'E:\SauvegardesSQL\PAIE\PAIE_20261201_010000.bak';

-- Restaurer sous un autre nom pour verifier sans toucher a la base en production :
RESTORE DATABASE [PAIE_restauree]
FROM DISK = N'E:\SauvegardesSQL\PAIE\PAIE_20261201_010000.bak'
WITH MOVE N'PAIE' TO N'D:\SQLData\PAIE_restauree.mdf',
     MOVE N'PAIE_log' TO N'D:\SQLData\PAIE_restauree_log.ldf',
     STATS = 10;
```

Si le serveur est perdu, restaurer sur un autre serveur depuis la copie :
`\\<partenaire>\SauvegardesSQL$\Copie-<serveur>\PAIE\...`.

Pour remplacer la base existante, utiliser son nom avec `WITH REPLACE` apres avoir arrete
les applications qui l'utilisent.

## Fichiers sur le serveur de l'intranet

| Emplacement | Contenu |
| --- | --- |
| `C:\inetpub\sauvegardes-sql\public` | racine du site IIS |
| `C:\inetpub\sauvegardes-sql\bin\worker.php` | execution des plans (tache planifiee) |
| `C:\ProgramData\SauvegardesSQL\config.php` | configuration et cle de chiffrement |
| `C:\ProgramData\SauvegardesSQL\sauvegardes.sqlite` | serveurs, plans, historique |

Pour tester en local, `SAUVEGARDES_SQL_CONFIG` peut pointer vers un autre `config.php`.
