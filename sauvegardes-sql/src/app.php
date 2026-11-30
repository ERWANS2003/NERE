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

/**
 * Sauvegarde COPY_ONLY (ne casse pas la chaine de sauvegardes des DBA), verifiee par RESTORE VERIFYONLY.
 *
 * @return array{fichier: string, taille: int|null, dossier: string}
 */
function sauvegarderBase(array $serveur, string $base, bool $compression): array
{
    $relatif = nomDossier($serveur['nom']).DIRECTORY_SEPARATOR.nomDossier($base);
    $dossier = rtrim(config('dossier_local'), '\\/').DIRECTORY_SEPARATOR.$relatif;
    if (! is_dir($dossier) && ! mkdir($dossier, 0777, true) && ! is_dir($dossier)) {
        throw new RuntimeException("Impossible de creer le dossier $dossier");
    }
    $nomFichier = nomDossier($base).'_'.date('Ymd_His').'.bak';
    $cible = rtrim(config('dossier_partage'), '\\/').'\\'.$relatif.'\\'.$nomFichier;

    $cheminSql = "N'".str_replace("'", "''", $cible)."'";
    $baseSql = '['.str_replace(']', ']]', $base).']';
    $options = 'COPY_ONLY, CHECKSUM, INIT'.($compression ? ', COMPRESSION' : '');
    sqlcmdOuErreur($serveur, "BACKUP DATABASE $baseSql TO DISK = $cheminSql WITH $options; RESTORE VERIFYONLY FROM DISK = $cheminSql WITH CHECKSUM;");

    $local = $dossier.DIRECTORY_SEPARATOR.$nomFichier;
    clearstatcache();

    return ['fichier' => $cible, 'taille' => is_file($local) ? filesize($local) : null, 'dossier' => $dossier];
}

/** Supprime les .bak plus vieux que la retention, en gardant toujours le plus recent. */
function purger(string $dossier, int $jours): int
{
    $fichiers = glob($dossier.DIRECTORY_SEPARATOR.'*.bak') ?: [];
    usort($fichiers, fn ($a, $b) => filemtime($b) <=> filemtime($a));
    $supprimes = 0;
    foreach (array_slice($fichiers, 1) as $fichier) {
        if (filemtime($fichier) < time() - $jours * 86400 && unlink($fichier)) {
            $supprimes++;
        }
    }

    return $supprimes;
}

function executerPlan(array $plan, string $declencheePar): void
{
    $serveur = requete('SELECT * FROM serveurs WHERE id = ?', [$plan['serveur_id']])->fetch();
    $debut = maintenant();
    requete('UPDATE plans SET dernier_lancement = ? WHERE id = ?', [$debut, $plan['id']]);
    try {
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
        try {
            $resultat = sauvegarderBase($serveur, $base, $compression);
            $purges = purger($resultat['dossier'], (int) $plan['retention_jours']);
            requete('UPDATE executions SET statut = ?, fin = ?, fichier = ?, taille = ?, message = ? WHERE id = ?',
                ['ok', maintenant(), $resultat['fichier'], $resultat['taille'], $purges ? "$purges ancienne(s) sauvegarde(s) supprimee(s)" : null, $id]);
        } catch (Throwable $e) {
            requete('UPDATE executions SET statut = ?, fin = ?, message = ? WHERE id = ?', ['erreur', maintenant(), $e->getMessage(), $id]);
        }
    }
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
