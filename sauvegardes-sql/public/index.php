<?php

declare(strict_types=1);

require __DIR__.'/../src/app.php';

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; form-action 'self'");

$https = ! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_name('sauvegardes_sql');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'secure' => $https]);
session_start();

if (isset($_SESSION['vu_le']) && $_SESSION['vu_le'] < time() - 1800) {
    $_SESSION = [];
    session_regenerate_id(true);
}
$_SESSION['vu_le'] = time();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

function e(mixed $valeur): string
{
    return htmlspecialchars((string) $valeur, ENT_QUOTES, 'UTF-8');
}

function csrf(): string
{
    return '<input type="hidden" name="csrf" value="'.e($_SESSION['csrf']).'">';
}

function rediriger(string $page = 'accueil', array $params = []): never
{
    header('Location: index.php?'.http_build_query(['p' => $page] + $params), true, 303);
    exit;
}

function flash(string $type, string $message, string $details = ''): void
{
    $_SESSION['flash'] = compact('type', 'message', 'details');
}

function afficher(string $titre, string $contenu): never
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    $utilisateur = $_SESSION['utilisateur'] ?? null;
    ?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($titre) ?> - Sauvegardes SQL Server</title>
<meta name="theme-color" content="#a82a26">
<link rel="icon" type="image/png" href="favicon.png">
<link rel="stylesheet" href="style.css">
<script src="app.js" defer></script>
</head>
<body class="<?= $utilisateur ? '' : 'page-connexion' ?>">
<?php if ($utilisateur) { ?>
<header>
    <div class="barre">
        <a class="marque" href="index.php"><img src="logo.png" width="127" height="126" alt=""> <span>Sauvegardes SQL Server</span></a>
        <form method="post" action="index.php?p=deconnexion"><?= csrf() ?><span class="utilisateur"><?= e($utilisateur) ?></span> <button class="lien">Se deconnecter</button></form>
    </div>
</header>
<?php } ?>
<main>
    <?php if ($flash) { ?>
        <div class="flash <?= e($flash['type']) ?>"><?= e($flash['message']) ?><?php if ($flash['details'] !== '') { ?><pre><?= e($flash['details']) ?></pre><?php } ?></div>
    <?php } ?>
    <?= $contenu ?>
</main>
</body>
</html>
<?php
    exit;
}

/** Bind AD avec le compte saisi puis verification de l'appartenance (y compris imbriquee) au groupe autorise. */
function connexionAd(string $login, string $motDePasse): ?string
{
    $sam = preg_replace('/^.*\\\\|@.*$/', '', trim($login));
    if ($motDePasse === '' || ! preg_match('/^[A-Za-z0-9._-]{1,64}$/', (string) $sam)) {
        return null;
    }
    $derniereErreur = 'Aucun controleur de domaine configure.';
    foreach (config('ldap_hotes') as $hote) {
        $ldap = ldap_connect('ldap://'.$hote.':'.config('ldap_port'));
        ldap_set_option($ldap, LDAP_OPT_PROTOCOL_VERSION, 3);
        ldap_set_option($ldap, LDAP_OPT_REFERRALS, 0);
        ldap_set_option($ldap, LDAP_OPT_NETWORK_TIMEOUT, 5);
        if (config('ldap_starttls') && ! @ldap_start_tls($ldap)) {
            $derniereErreur = "StartTLS refuse par $hote.";

            continue;
        }
        if (! @ldap_bind($ldap, config('ldap_domaine').'\\'.$sam, $motDePasse)) {
            if (ldap_errno($ldap) === 49) {
                return null;
            }
            $derniereErreur = "$hote : ".ldap_error($ldap);

            continue;
        }
        $filtre = sprintf('(&(sAMAccountName=%s)(memberOf:1.2.840.113556.1.4.1941:=%s))',
            ldap_escape($sam, '', LDAP_ESCAPE_FILTER), ldap_escape(config('groupe_autorise'), '', LDAP_ESCAPE_FILTER));
        $resultat = @ldap_search($ldap, config('ldap_base_dn'), $filtre, ['displayName']);
        $entrees = $resultat ? ldap_get_entries($ldap, $resultat) : ['count' => 0];
        ldap_unbind($ldap);

        return $entrees['count'] > 0 ? ($entrees[0]['displayname'][0] ?? $sam) : null;
    }
    throw new RuntimeException('Active Directory injoignable. '.$derniereErreur);
}

$page = (string) ($_GET['p'] ?? 'accueil');
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($post && ! hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
    http_response_code(419);
    flash('erreur', 'Session expiree, recommencez.');
    rediriger(isset($_SESSION['utilisateur']) ? 'accueil' : 'connexion');
}

// ---------------------------------------------------------------- Connexion
if (! isset($_SESSION['utilisateur'])) {
    if ($page === 'connexion' && $post) {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        requete('DELETE FROM echecs_connexion WHERE le < ?', [date('Y-m-d H:i:s', time() - 900)]);
        if (requete('SELECT COUNT(*) FROM echecs_connexion WHERE ip = ?', [$ip])->fetchColumn() >= 5) {
            flash('erreur', 'Trop de tentatives. Reessayez dans 15 minutes.');
            rediriger('connexion');
        }
        try {
            $nom = connexionAd((string) ($_POST['login'] ?? ''), (string) ($_POST['mot_de_passe'] ?? ''));
        } catch (RuntimeException $e) {
            flash('erreur', $e->getMessage());
            rediriger('connexion');
        }
        if ($nom === null) {
            requete('INSERT INTO echecs_connexion (ip, le) VALUES (?, ?)', [$ip, maintenant()]);
            flash('erreur', 'Identifiants incorrects ou compte non autorise.');
            rediriger('connexion');
        }
        requete('DELETE FROM echecs_connexion WHERE ip = ?', [$ip]);
        session_regenerate_id(true);
        $_SESSION['utilisateur'] = $nom;
        rediriger();
    }
    if ($page !== 'connexion') {
        rediriger('connexion');
    }
    afficher('Connexion', '
        <form method="post" action="index.php?p=connexion" class="carte connexion">
            <img class="embleme" src="logo.png" width="127" height="126" alt="Embleme NERE">
            <p class="surtitre">NERE Mining - Informatique</p>
            <h1>Sauvegardes SQL Server</h1>
            <p class="aide">Compte Windows du domaine, reserve aux administrateurs IT.</p>
            '.csrf().'
            <label>Identifiant <input name="login" autocomplete="username" required autofocus></label>
            <label>Mot de passe <input type="password" name="mot_de_passe" autocomplete="current-password" required></label>
            <button class="large">Se connecter</button>
        </form>');
}

$utilisateur = $_SESSION['utilisateur'];

// ---------------------------------------------------------------- Actions
if ($post) {
    $id = (int) ($_POST['id'] ?? 0);
    switch ($page) {
        case 'deconnexion':
            $_SESSION = [];
            session_regenerate_id(true);
            rediriger('connexion');

        case 'serveur':
            $nom = trim((string) $_POST['nom']);
            $hote = trim((string) $_POST['hote']);
            $auth = $_POST['auth'] === 'sql' ? 'sql' : 'windows';
            $utilisateurSql = trim((string) ($_POST['utilisateur'] ?? ''));
            $motDePasse = (string) ($_POST['mot_de_passe'] ?? '');
            $dossier = rtrim(trim((string) ($_POST['dossier'] ?? '')), '\\');
            $partage = rtrim(trim((string) ($_POST['partage'] ?? '')), '\\');
            $copieVers = (int) ($_POST['copie_vers'] ?? 0) ?: null;
            $partenaire = $copieVers ? requete('SELECT * FROM serveurs WHERE id = ?', [$copieVers])->fetch() : null;
            $existant = $id ? requete('SELECT * FROM serveurs WHERE id = ?', [$id])->fetch() : null;
            $erreur = match (true) {
                $nom === '' || mb_strlen($nom) > 100 => 'Nom obligatoire (100 caracteres maximum).',
                ! preg_match('/^[A-Za-z0-9._\\\\,:-]{1,200}$/', $hote) => 'Serveur invalide. Exemples : SRV-SQL01, SRV-SQL01\\SAGE, 10.226.70.40,1433.',
                ! preg_match('/^[A-Za-z]:\\\\[^"*?<>|]*$/', $dossier.'\\') => 'Dossier des sauvegardes invalide. Exemple : E:\\SauvegardesSQL (sur le serveur SQL).',
                $partage !== '' && ! preg_match('/^\\\\\\\\[^\\\\"*?<>|]+\\\\[^"*?<>|]+$/', $partage) => 'Partage invalide. Exemple : \\\\KAR-SQL-03\\SauvegardesSQL$',
                $copieVers !== null && ($copieVers === $id || ! $partenaire) => 'Serveur de copie invalide.',
                $partenaire && blank($partenaire['partage']) => 'Le serveur de copie '.$partenaire['nom'].' n\'a pas de partage : renseignez-le d\'abord.',
                $auth === 'sql' && $utilisateurSql === '' => 'Utilisateur SQL obligatoire.',
                $auth === 'sql' && $motDePasse === '' && empty($existant['mot_de_passe']) => 'Mot de passe SQL obligatoire.',
                (bool) requete('SELECT 1 FROM serveurs WHERE nom = ? AND id <> ?', [$nom, $id])->fetchColumn() => 'Un serveur porte deja ce nom.',
                default => null,
            };
            if ($erreur) {
                flash('erreur', $erreur);
                rediriger('serveur', $id ? ['id' => $id] : []);
            }
            $secret = $auth !== 'sql' ? null : ($motDePasse !== '' ? chiffrer($motDePasse) : $existant['mot_de_passe']);
            $valeurs = [$nom, $hote, $auth, $auth === 'sql' ? $utilisateurSql : null, $secret, isset($_POST['confiance_certificat']) ? 1 : 0, $dossier, $partage ?: null, $copieVers];
            if ($existant) {
                requete('UPDATE serveurs SET nom = ?, hote = ?, auth = ?, utilisateur = ?, mot_de_passe = ?, confiance_certificat = ?, dossier = ?, partage = ?, copie_vers = ? WHERE id = ?', [...$valeurs, $id]);
            } else {
                requete('INSERT INTO serveurs (nom, hote, auth, utilisateur, mot_de_passe, confiance_certificat, dossier, partage, copie_vers, cree_le) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$valeurs, maintenant()]);
                $id = (int) db()->lastInsertId();
            }
            flash('ok', 'Serveur enregistre. Testez la connexion avant de creer un plan.');
            rediriger('serveur', ['id' => $id]);

        case 'serveur_tester':
            $serveur = requete('SELECT * FROM serveurs WHERE id = ?', [$id])->fetch() ?: rediriger();
            try {
                $infos = sqlcmdOuErreur($serveur, "SET NOCOUNT ON; SELECT CAST(@@SERVERNAME AS nvarchar(128)) + ' | ' + CAST(SERVERPROPERTY('Edition') AS nvarchar(128)) + ' | ' + CAST(SERVERPROPERTY('ProductVersion') AS nvarchar(128));", 30);
                $bases = basesUtilisateur($serveur);
                [$code, $comptes] = sqlcmd($serveur, "SET NOCOUNT ON; SELECT servicename + ' : ' + service_account FROM sys.dm_server_services;", 30);
                $partenaire = $serveur['copie_vers'] ? requete('SELECT * FROM serveurs WHERE id = ?', [$serveur['copie_vers']])->fetch() : null;
                $cibles = $serveur['dossier'].($partenaire ? ' et '.$partenaire['partage'] : '');
                $details = "Serveur : $infos\n\nBases utilisateur (".count($bases).") :\n  ".(implode("\n  ", $bases) ?: '(aucune)')
                    ."\n\nCompte(s) de service SQL Server, qui doivent pouvoir ecrire dans $cibles :\n  "
                    .($code === 0 ? str_replace("\n", "\n  ", $comptes) : '(non lisible avec ce compte : droit VIEW SERVER STATE requis)');
                flash('ok', 'Connexion reussie.', $details);
            } catch (Throwable $e) {
                flash('erreur', 'Connexion impossible.', $e->getMessage());
            }
            rediriger('serveur', ['id' => $id]);

        case 'serveur_supprimer':
            requete('DELETE FROM serveurs WHERE id = ?', [$id]);
            flash('ok', 'Serveur et plans associes supprimes. Les fichiers .bak deja produits sont conserves.');
            rediriger();

        case 'plan':
            $serveurId = (int) $_POST['serveur_id'];
            $base = isset($_POST['toutes']) ? '*' : trim((string) $_POST['base']);
            $heure = (string) $_POST['heure'];
            $retention = (int) $_POST['retention_jours'];
            $erreur = match (true) {
                ! requete('SELECT 1 FROM serveurs WHERE id = ?', [$serveurId])->fetchColumn() => 'Serveur inconnu.',
                $base === '' || mb_strlen($base) > 128 => 'Nom de base obligatoire (128 caracteres maximum).',
                ! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $heure) => 'Heure invalide.',
                $retention < 1 || $retention > 3650 => 'Conservation entre 1 et 3650 jours.',
                default => null,
            };
            if ($erreur) {
                flash('erreur', $erreur);
                rediriger('plan', $id ? ['id' => $id] : []);
            }
            $valeurs = [$serveurId, $base, $heure, $retention, isset($_POST['actif']) ? 1 : 0];
            if ($id) {
                requete('UPDATE plans SET serveur_id = ?, base = ?, heure = ?, retention_jours = ?, actif = ? WHERE id = ?', [...$valeurs, $id]);
            } else {
                // Pas de rattrapage le jour de la creation si l'heure est deja passee.
                requete('INSERT INTO plans (serveur_id, base, heure, retention_jours, actif, dernier_jour) VALUES (?, ?, ?, ?, ?, ?)',
                    [...$valeurs, $heure <= date('H:i') ? date('Y-m-d') : null]);
            }
            flash('ok', 'Plan enregistre.');
            rediriger();

        case 'plan_supprimer':
            requete('DELETE FROM plans WHERE id = ?', [$id]);
            flash('ok', 'Plan supprime. Les fichiers .bak deja produits sont conserves.');
            rediriger();

        case 'plan_lancer':
            requete('UPDATE plans SET demande_par = ?, demande_le = ? WHERE id = ?', [$utilisateur, maintenant(), $id]);
            flash('ok', 'Sauvegarde demandee : elle demarre dans la minute. Rechargez la page pour suivre son etat.');
            rediriger();
    }
    rediriger();
}

// ---------------------------------------------------------------- Pages
$etiquettes = ['ok' => 'OK', 'erreur' => 'Echec', 'en_cours' => 'En cours', 'retard' => 'En retard', 'jamais' => 'Jamais executee'];

if ($page === 'serveur') {
    $id = (int) ($_GET['id'] ?? 0);
    $s = $id ? requete('SELECT * FROM serveurs WHERE id = ?', [$id])->fetch() : null;
    $s = $s ?: ['id' => 0, 'nom' => '', 'hote' => '', 'auth' => 'windows', 'utilisateur' => '', 'mot_de_passe' => null, 'confiance_certificat' => 1, 'dossier' => 'E:\\SauvegardesSQL', 'partage' => '', 'copie_vers' => null];
    $optionsCopie = '<option value="">Aucune copie</option>';
    foreach (requete('SELECT id, nom, partage FROM serveurs WHERE id <> ? ORDER BY nom', [$s['id']])->fetchAll() as $autre) {
        $optionsCopie .= '<option value="'.$autre['id'].'"'.($autre['id'] === $s['copie_vers'] ? ' selected' : '').'>'.e($autre['nom']).($autre['partage'] ? '' : ' (pas de partage)').'</option>';
    }
    $actions = $s['id'] ? '
        <div class="actions">
            <form method="post" action="index.php?p=serveur_tester">'.csrf().'<input type="hidden" name="id" value="'.$s['id'].'"><button class="secondaire">Tester la connexion</button></form>
            <form method="post" action="index.php?p=serveur_supprimer" data-confirmer="Supprimer ce serveur et tous ses plans ?">'.csrf().'<input type="hidden" name="id" value="'.$s['id'].'"><button class="danger">Supprimer</button></form>
        </div>' : '';
    afficher($s['id'] ? 'Serveur '.$s['nom'] : 'Nouveau serveur', '
        <p><a href="index.php">&larr; Retour</a></p>
        <form method="post" action="index.php?p=serveur" class="carte">
            <h1>'.($s['id'] ? 'Serveur '.e($s['nom']) : 'Nouveau serveur SQL Server').'</h1>
            '.csrf().'<input type="hidden" name="id" value="'.$s['id'].'">
            <label>Nom affiche <input name="nom" value="'.e($s['nom']).'" required maxlength="100" placeholder="Sage paie"></label>
            <label>Serveur <input name="hote" value="'.e($s['hote']).'" required placeholder="SRV-SQL01\SAGE ou 10.226.70.40,1433"></label>
            <fieldset><legend>Authentification</legend>
                <label class="ligne"><input type="radio" name="auth" value="windows"'.($s['auth'] === 'windows' ? ' checked' : '').'> Windows : compte ordinateur de ce serveur (NEREMINING\OUA-NM-INTRANET$)</label>
                <label class="ligne"><input type="radio" name="auth" value="sql"'.($s['auth'] === 'sql' ? ' checked' : '').'> Compte SQL Server</label>
                <label>Utilisateur SQL <input name="utilisateur" value="'.e($s['utilisateur']).'" autocomplete="off"></label>
                <label>Mot de passe SQL <input type="password" name="mot_de_passe" autocomplete="new-password" placeholder="'.($s['mot_de_passe'] ? 'Laisser vide pour conserver' : '').'"></label>
            </fieldset>
            <fieldset><legend>Emplacement des sauvegardes</legend>
                <label>Dossier sur ce serveur SQL <input name="dossier" value="'.e($s['dossier']).'" required placeholder="E:\SauvegardesSQL"></label>
                <label>Partage de ce dossier, ou les autres serveurs deposent leurs copies <input name="partage" value="'.e($s['partage']).'" placeholder="\\\\KAR-SQL-03\SauvegardesSQL$"></label>
                <label>Copie de ses sauvegardes sur <select name="copie_vers">'.$optionsCopie.'</select></label>
                <p class="aide">Chaque base est sauvegardee dans ce dossier, puis une seconde fois sur le partage du serveur choisi, dans <code>Copie-&lt;nom&gt;</code>. Les fichiers ne quittent pas le reseau local des serveurs SQL.</p>
            </fieldset>
            <label class="ligne"><input type="checkbox" name="confiance_certificat"'.($s['confiance_certificat'] ? ' checked' : '').'> Accepter le certificat auto-signe du serveur (option -C de sqlcmd)</label>
            <p class="aide">Le compte doit avoir le role <code>sysadmin</code> : il cree les dossiers et supprime les anciennes sauvegardes sur les serveurs SQL.</p>
            <button>Enregistrer</button>
        </form>'.$actions);
}

if ($page === 'plan') {
    $id = (int) ($_GET['id'] ?? 0);
    $p = $id ? requete('SELECT * FROM plans WHERE id = ?', [$id])->fetch() : null;
    $p = $p ?: ['id' => 0, 'serveur_id' => (int) ($_GET['serveur_id'] ?? 0), 'base' => '*', 'heure' => '01:00', 'retention_jours' => 14, 'actif' => 1];
    $options = '';
    foreach (requete('SELECT id, nom FROM serveurs ORDER BY nom')->fetchAll() as $s) {
        $options .= '<option value="'.$s['id'].'"'.($s['id'] === $p['serveur_id'] ? ' selected' : '').'>'.e($s['nom']).'</option>';
    }
    if ($options === '') {
        flash('erreur', 'Ajoutez d\'abord un serveur.');
        rediriger('serveur');
    }
    $supprimer = $p['id'] ? '<div class="actions"><form method="post" action="index.php?p=plan_supprimer" data-confirmer="Supprimer ce plan ?">'.csrf().'<input type="hidden" name="id" value="'.$p['id'].'"><button class="danger">Supprimer le plan</button></form></div>' : '';
    afficher($p['id'] ? 'Plan' : 'Nouveau plan', '
        <p><a href="index.php">&larr; Retour</a></p>
        <form method="post" action="index.php?p=plan" class="carte">
            <h1>'.($p['id'] ? 'Plan de sauvegarde' : 'Nouveau plan de sauvegarde').'</h1>
            '.csrf().'<input type="hidden" name="id" value="'.$p['id'].'">
            <label>Serveur <select name="serveur_id">'.$options.'</select></label>
            <label class="ligne"><input type="checkbox" name="toutes"'.($p['base'] === '*' ? ' checked' : '').'> Toutes les bases utilisateur (y compris celles creees plus tard)</label>
            <label>Ou une seule base <input name="base" value="'.e($p['base'] === '*' ? '' : $p['base']).'" maxlength="128"></label>
            <label>Heure quotidienne <input type="time" name="heure" value="'.e($p['heure']).'" required></label>
            <label>Conservation (jours) <input type="number" name="retention_jours" value="'.e($p['retention_jours']).'" min="1" max="3650" required></label>
            <label class="ligne"><input type="checkbox" name="actif"'.($p['actif'] ? ' checked' : '').'> Actif</label>
            <p class="aide">Sauvegarde complete COPY_ONLY (sans effet sur les sauvegardes deja en place), verifiee par RESTORE VERIFYONLY. La plus recente est toujours conservee.</p>
            <button>Enregistrer</button>
        </form>'.$supprimer);
}

// Accueil
$plans = requete('SELECT p.*, s.nom AS serveur_nom FROM plans p JOIN serveurs s ON s.id = p.serveur_id ORDER BY s.nom, p.base')->fetchAll();
$alertes = 0;
$lignesPlans = '';
foreach ($plans as $p) {
    $etat = etatPlan($p);
    $alertes += $p['actif'] && in_array($etat['etat'], ['erreur', 'retard'], true) ? 1 : 0;
    $demande = $p['demande_le'] ? '<span class="aide">demandee par '.e($p['demande_par']).'</span>' : '';
    $lignesPlans .= '<tr'.($p['actif'] ? '' : ' class="inactif"').'>
        <td>'.e($p['serveur_nom']).'</td>
        <td>'.($p['base'] === '*' ? '<em>Toutes</em>' : e($p['base'])).'</td>
        <td>'.($p['actif'] ? e($p['heure']) : 'Desactive').'</td>
        <td>'.e($p['retention_jours']).' j</td>
        <td><span class="etat '.$etat['etat'].'">'.$etiquettes[$etat['etat']].'</span></td>
        <td>'.e($etat['dernier_ok'] ?? '-').'</td>
        <td class="actions">
            <form method="post" action="index.php?p=plan_lancer">'.csrf().'<input type="hidden" name="id" value="'.$p['id'].'"><button class="secondaire"'.($p['demande_le'] ? ' disabled' : '').'>Sauvegarder maintenant</button></form>
            '.$demande.' <a href="index.php?p=plan&amp;id='.$p['id'].'">Modifier</a>
        </td></tr>';
}

$lignesServeurs = '';
foreach (requete('SELECT s.*, c.nom AS copie_nom FROM serveurs s LEFT JOIN serveurs c ON c.id = s.copie_vers ORDER BY s.nom')->fetchAll() as $s) {
    $lignesServeurs .= '<tr><td>'.e($s['nom']).'</td><td><code>'.e($s['hote']).'</code></td>
        <td><code>'.e($s['dossier'] ?? '-').'</code></td><td>'.($s['copie_nom'] ? e($s['copie_nom']) : '<span class="etat retard">Aucune</span>').'</td>
        <td>'.($s['auth'] === 'sql' ? 'SQL : '.e($s['utilisateur']) : 'Windows').'</td>
        <td class="actions"><a href="index.php?p=serveur&amp;id='.$s['id'].'">Modifier / tester</a> <a href="index.php?p=plan&amp;serveur_id='.$s['id'].'">Ajouter un plan</a></td></tr>';
}

$lignesHistorique = '';
foreach (requete('SELECT * FROM executions ORDER BY id DESC LIMIT 100')->fetchAll() as $x) {
    $duree = $x['fin'] ? gmdate('H:i:s', strtotime($x['fin']) - strtotime($x['debut'])) : '-';
    $lignesHistorique .= '<tr>
        <td>'.e($x['debut']).'</td><td>'.e($x['serveur_nom']).'</td><td>'.e($x['base'] === '*' ? 'Toutes' : $x['base']).'</td>
        <td><span class="etat '.e($x['statut']).'">'.e($etiquettes[$x['statut']] ?? $x['statut']).'</span></td>
        <td>'.$duree.'</td><td>'.tailleLisible($x['taille'] === null ? null : (int) $x['taille']).'</td>
        <td class="message">'.($x['fichier'] ? '<code>'.e($x['fichier']).'</code><br>' : '').($x['copie'] ? 'Copie : <code>'.e($x['copie']).'</code><br>' : '').nl2br(e($x['message'])).'</td>
        <td>'.e($x['declenchee_par']).'</td></tr>';
}

afficher('Tableau de bord', '
    '.($alertes ? '<div class="flash erreur">'.$alertes.' plan(s) en echec ou sans sauvegarde reussie depuis plus de '.(int) config('alerte_heures').' h.</div>' : '').'
    <section>
        <div class="titre"><h2>Plans de sauvegarde</h2><a class="bouton" href="index.php?p=plan">Ajouter un plan</a></div>
        <div class="tableau"><table><thead><tr><th>Serveur</th><th>Base</th><th>Heure</th><th>Conservation</th><th>Etat</th><th>Derniere reussite</th><th></th></tr></thead>
        <tbody>'.($lignesPlans ?: '<tr><td colspan="7" class="vide">Aucun plan.</td></tr>').'</tbody></table></div>
    </section>
    <section>
        <div class="titre"><h2>Serveurs SQL Server</h2><a class="bouton" href="index.php?p=serveur">Ajouter un serveur</a></div>
        <div class="tableau"><table><thead><tr><th>Nom</th><th>Serveur</th><th>Dossier</th><th>Copie sur</th><th>Authentification</th><th></th></tr></thead>
        <tbody>'.($lignesServeurs ?: '<tr><td colspan="6" class="vide">Aucun serveur.</td></tr>').'</tbody></table></div>
    </section>
    <section>
        <h2>Historique (100 dernieres)</h2>
        <div class="tableau"><table><thead><tr><th>Debut</th><th>Serveur</th><th>Base</th><th>Etat</th><th>Duree</th><th>Taille</th><th>Fichier / message</th><th>Par</th></tr></thead>
        <tbody>'.($lignesHistorique ?: '<tr><td colspan="8" class="vide">Aucune sauvegarde pour l\'instant.</td></tr>').'</tbody></table></div>
        <p class="aide">Chaque serveur garde ses sauvegardes sur son disque, et une copie chez le serveur choisi. Heures en UTC.</p>
    </section>');
