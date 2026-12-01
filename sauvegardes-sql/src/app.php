<?php

declare(strict_types=1);

date_default_timezone_set('UTC');

function config(string $cle): mixed
{
    static $config = null;
    if ($config === null) {
        $fichier = getenv('SAUVEGARDES_SQL_CONFIG') ?: 'C:\\ProgramData\\SauvegardesSQL\\config.php';
        if (! is_file($fichier)) {
            throw new RuntimeException("Configuration introuvable : $fichier");
        }
        $config = require $fichier;
    }

    return $config[$cle] ?? null;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }
    $pdo = new PDO('sqlite:'.config('base'), null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA journal_mode = WAL; PRAGMA busy_timeout = 10000; PRAGMA foreign_keys = ON;');
    $pdo->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS serveurs (
            id INTEGER PRIMARY KEY,
            nom TEXT NOT NULL UNIQUE,
            hote TEXT NOT NULL,
            auth TEXT NOT NULL,
            utilisateur TEXT,
            mot_de_passe TEXT,
            confiance_certificat INTEGER NOT NULL DEFAULT 0,
            cree_le TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS plans (
            id INTEGER PRIMARY KEY,
            serveur_id INTEGER NOT NULL REFERENCES serveurs(id) ON DELETE CASCADE,
            base TEXT NOT NULL,
            heure TEXT NOT NULL,
            retention_jours INTEGER NOT NULL,
            actif INTEGER NOT NULL DEFAULT 1,
            dernier_jour TEXT,
            dernier_lancement TEXT,
            demande_par TEXT,
            demande_le TEXT
        );
        CREATE TABLE IF NOT EXISTS executions (
            id INTEGER PRIMARY KEY,
            plan_id INTEGER,
            serveur_nom TEXT NOT NULL,
            base TEXT NOT NULL,
            statut TEXT NOT NULL,
            debut TEXT NOT NULL,
            fin TEXT,
            fichier TEXT,
            taille INTEGER,
            message TEXT,
            declenchee_par TEXT NOT NULL
        );
        CREATE INDEX IF NOT EXISTS executions_plan ON executions(plan_id, base, id);
        CREATE TABLE IF NOT EXISTS echecs_connexion (ip TEXT NOT NULL, le TEXT NOT NULL);
        SQL);

    // Chaque serveur garde ses sauvegardes sur son disque (dossier) et en recoit d'un autre
    // sur son partage ; copie_vers designe le serveur qui garde la copie des siennes.
    $colonnes = ['serveurs' => ['dossier' => 'TEXT', 'partage' => 'TEXT', 'copie_vers' => 'INTEGER'], 'executions' => ['copie' => 'TEXT']];
    foreach ($colonnes as $table => $ajouts) {
        $existantes = array_column($pdo->query("PRAGMA table_info($table)")->fetchAll(), 'name');
        foreach (array_diff_key($ajouts, array_flip($existantes)) as $colonne => $type) {
            $pdo->exec("ALTER TABLE $table ADD COLUMN $colonne $type");
        }
    }

    return $pdo;
}

function requete(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    return $stmt;
}

function maintenant(): string
{
    return date('Y-m-d H:i:s');
}

function chiffrer(string $clair): string
{
    $iv = random_bytes(12);
    $chiffre = openssl_encrypt($clair, 'aes-256-gcm', base64_decode(config('cle')), OPENSSL_RAW_DATA, $iv, $tag);

    return base64_encode($iv.$tag.$chiffre);
}

function dechiffrer(string $valeur): string
{
    $brut = base64_decode($valeur);
    $clair = openssl_decrypt(substr($brut, 28), 'aes-256-gcm', base64_decode(config('cle')), OPENSSL_RAW_DATA, substr($brut, 0, 12), substr($brut, 12, 16));
    if ($clair === false) {
        throw new RuntimeException('Mot de passe SQL illisible : la cle de chiffrement a change ? Ressaisissez-le.');
    }

    return $clair;
}

/**
 * Lance sqlcmd sur le serveur. Le mot de passe passe par SQLCMDPASSWORD, jamais sur la ligne de commande.
 *
 * @return array{0: int, 1: string} code de sortie, sortie standard et erreurs
 */
function sqlcmd(array $serveur, string $sql, ?int $delai = null): array
{
    $commande = [config('sqlcmd'), '-S', $serveur['hote'], '-d', 'master', '-b', '-x', '-l', '15', '-h', '-1', '-W', '-f', '65001', '-Q', $sql];
    if ($delai !== null) {
        array_push($commande, '-t', (string) $delai);
    }
    if ($serveur['confiance_certificat']) {
        $commande[] = '-C';
    }
    $env = getenv();
    unset($env['SQLCMDPASSWORD']);
    if ($serveur['auth'] === 'sql') {
        array_push($commande, '-U', $serveur['utilisateur']);
        $env['SQLCMDPASSWORD'] = dechiffrer((string) $serveur['mot_de_passe']);
    } else {
        $commande[] = '-E';
    }

    $processus = proc_open($commande, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $tubes, null, $env);
    if (! is_resource($processus)) {
        throw new RuntimeException('Impossible de lancer sqlcmd : '.config('sqlcmd'));
    }
    $sortie = stream_get_contents($tubes[1]);
    fclose($tubes[1]);

    return [proc_close($processus), trim((string) $sortie)];
}

function sqlcmdOuErreur(array $serveur, string $sql, ?int $delai = null): string
{
    [$code, $sortie] = sqlcmd($serveur, $sql, $delai);
    if ($code !== 0) {
        throw new RuntimeException($sortie !== '' ? $sortie : "sqlcmd a echoue (code $code).");
    }

    return $sortie;
}

/** @return list<string> */
function basesUtilisateur(array $serveur): array
{
    $sortie = sqlcmdOuErreur($serveur, 'SET NOCOUNT ON; SELECT name FROM sys.databases WHERE database_id > 4 AND state = 0 AND source_database_id IS NULL ORDER BY name;', 60);

    return array_values(array_filter(array_map('trim', preg_split('/\R/', $sortie)), 'strlen'));
}

function nomDossier(string $nom): string
{
    return trim((string) preg_replace('/[^A-Za-z0-9_.-]+/', '_', $nom), '._') ?: 'sans_nom';
}

function litteralSql(string $texte): string
{
    return "N'".str_replace("'", "''", $texte)."'";
}

function chemin(string $dossier, string ...$parties): string
{
    return rtrim($dossier, '\\/').'\\'.implode('\\', $parties);
}

/**
 * Sauvegarde COPY_ONLY (ne casse pas la chaine de sauvegardes des DBA) dans $dossier, vu par le
 * serveur SQL lui-meme (disque local ou partage d'un autre serveur), verifiee par RESTORE VERIFYONLY.
 * Le dossier est cree par SQL Server (xp_create_subdir, role sysadmin).
 *
 * @return array{fichier: string, taille: int|null}
 */
function sauvegarderBase(array $serveur, string $base, bool $compression, string $dossier, string $horodatage): array
{
    $fichier = chemin($dossier, nomDossier($base).'_'.$horodatage.'.bak');
    $cheminSql = litteralSql($fichier);
    $baseSql = '['.str_replace(']', ']]', $base).']';
    $options = 'COPY_ONLY, CHECKSUM, INIT'.($compression ? ', COMPRESSION' : '');
    $sortie = sqlcmdOuErreur($serveur, (string) preg_replace('/\s+/', ' ', 'EXEC master.dbo.xp_create_subdir '.litteralSql($dossier).";
        BACKUP DATABASE $baseSql TO DISK = $cheminSql WITH $options;
        RESTORE VERIFYONLY FROM DISK = $cheminSql WITH CHECKSUM;
        SET NOCOUNT ON;
        SELECT TOP 1 CAST(COALESCE(s.compressed_backup_size, s.backup_size) AS bigint)
        FROM msdb.dbo.backupset s JOIN msdb.dbo.backupmediafamily f ON f.media_set_id = s.media_set_id
        WHERE f.physical_device_name = $cheminSql ORDER BY s.backup_set_id DESC;"));
    $lignes = array_values(array_filter(array_map('trim', preg_split('/\R/', $sortie)), 'strlen'));
    $derniere = end($lignes);

    return ['fichier' => $fichier, 'taille' => $derniere !== false && ctype_digit($derniere) ? (int) $derniere : null];
}

/**
 * Supprime, sur le serveur SQL, les .bak de $dossier plus vieux que la retention (xp_delete_file).
 * Appelee juste apres une sauvegarde reussie : la plus recente est donc toujours gardee.
 */
function purger(array $serveur, string $dossier, int $jours): ?string
{
    $limite = date('Y-m-d\TH:i:s', time() - $jours * 86400);
    try {
        sqlcmdOuErreur($serveur, 'EXEC master.dbo.xp_delete_file 0, '.litteralSql($dossier).", N'bak', N'$limite', 0;", 300);

        return null;
    } catch (Throwable $e) {
        return 'Nettoyage impossible dans '.$dossier.' : '.$e->getMessage();
    }
}

function executerPlan(array $plan, string $declencheePar): void
{
    $serveur = requete('SELECT * FROM serveurs WHERE id = ?', [$plan['serveur_id']])->fetch();
    $partenaire = $serveur['copie_vers'] ? (requete('SELECT * FROM serveurs WHERE id = ?', [$serveur['copie_vers']])->fetch() ?: null) : null;
    $debut = maintenant();
    requete('UPDATE plans SET dernier_lancement = ? WHERE id = ?', [$debut, $plan['id']]);
    try {
        if (blank($serveur['dossier'])) {
            throw new RuntimeException('Dossier des sauvegardes non renseigne pour ce serveur.');
        }
        $compression = trim(sqlcmdOuErreur($serveur, "SET NOCOUNT ON; SELECT CAST(SERVERPROPERTY('EngineEdition') AS int);", 60)) !== '4';
        $bases = $plan['base'] === '*' ? basesUtilisateur($serveur) : [$plan['base']];
    } catch (Throwable $e) {
        requete('INSERT INTO executions (plan_id, serveur_nom, base, statut, debut, fin, message, declenchee_par) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$plan['id'], $serveur['nom'], $plan['base'], 'erreur', $debut, maintenant(), $e->getMessage(), $declencheePar]);

        return;
    }

    foreach ($bases as $base) {
        requete('INSERT INTO executions (plan_id, serveur_nom, base, statut, debut, declenchee_par) VALUES (?, ?, ?, ?, ?, ?)',
            [$plan['id'], $serveur['nom'], $base, 'en_cours', maintenant(), $declencheePar]);
        $id = (int) db()->lastInsertId();
        $horodatage = date('Ymd_His');
        $notes = [];
        try {
            $resultat = sauvegarderBase($serveur, $base, $compression, chemin($serveur['dossier'], nomDossier($base)), $horodatage);
        } catch (Throwable $e) {
            requete('UPDATE executions SET statut = ?, fin = ?, message = ? WHERE id = ?', ['erreur', maintenant(), $e->getMessage(), $id]);

            continue;
        }
        $notes[] = purger($serveur, chemin($serveur['dossier'], nomDossier($base)), (int) $plan['retention_jours']);

        // Copie croisee : le serveur SQL ecrit une seconde sauvegarde sur le partage du serveur partenaire.
        $statut = 'ok';
        $copie = null;
        if ($partenaire) {
            $sousDossier = 'Copie-'.nomDossier($serveur['nom']);
            try {
                if (blank($partenaire['partage']) || blank($partenaire['dossier'])) {
                    throw new RuntimeException('dossier ou partage non renseigne pour ce serveur.');
                }
                $copie = sauvegarderBase($serveur, $base, $compression, chemin($partenaire['partage'], $sousDossier, nomDossier($base)), $horodatage)['fichier'];
                $notes[] = purger($partenaire, chemin($partenaire['dossier'], $sousDossier, nomDossier($base)), (int) $plan['retention_jours']);
            } catch (Throwable $e) {
                $statut = 'erreur';
                array_unshift($notes, 'Sauvegarde locale OK, copie vers '.$partenaire['nom'].' impossible : '.$e->getMessage());
            }
        }
        requete('UPDATE executions SET statut = ?, fin = ?, fichier = ?, copie = ?, taille = ?, message = ? WHERE id = ?',
            [$statut, maintenant(), $resultat['fichier'], $copie, $resultat['taille'], implode("\n", array_filter($notes)) ?: null, $id]);
    }
}

function blank(mixed $valeur): bool
{
    return $valeur === null || trim((string) $valeur) === '';
}

/** @return array{etat: string, dernier_ok: string|null} etat : ok, erreur, en_cours, retard, jamais */
function etatPlan(array $plan): array
{
    $dernierOk = requete("SELECT MAX(fin) FROM executions WHERE plan_id = ? AND statut = 'ok'", [$plan['id']])->fetchColumn() ?: null;
    $statuts = $plan['dernier_lancement']
        ? requete('SELECT statut FROM executions WHERE plan_id = ? AND debut >= ?', [$plan['id'], $plan['dernier_lancement']])->fetchAll(PDO::FETCH_COLUMN)
        : [];

    $etat = match (true) {
        in_array('en_cours', $statuts, true) => 'en_cours',
        in_array('erreur', $statuts, true) => 'erreur',
        $dernierOk === null => 'jamais',
        $plan['actif'] && strtotime($dernierOk) < time() - (int) config('alerte_heures') * 3600 => 'retard',
        default => 'ok',
    };

    return ['etat' => $etat, 'dernier_ok' => $dernierOk];
}

function tailleLisible(?int $octets): string
{
    if ($octets === null) {
        return '-';
    }
    foreach (['o', 'Ko', 'Mo', 'Go'] as $unite) {
        if ($octets < 1024 || $unite === 'Go') {
            return round($octets, 1).' '.$unite;
        }
        $octets /= 1024;
    }
}
