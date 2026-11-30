<?php

// Lance chaque minute par la tache planifiee "Sauvegardes SQL Server" : execute les plans dus et les demandes manuelles.

declare(strict_types=1);

require __DIR__.'/../src/app.php';

$verrou = fopen(dirname(config('base')).DIRECTORY_SEPARATOR.'worker.lock', 'c');
if (! flock($verrou, LOCK_EX | LOCK_NB)) {
    exit(0);
}

// Seul ce processus travaille : une execution encore "en cours" a ete interrompue (redemarrage, arret force).
requete("UPDATE executions SET statut = 'erreur', fin = ?, message = 'Interrompue (redemarrage du serveur ou arret de la tache).' WHERE statut = 'en_cours'", [maintenant()]);

while (true) {
    $aujourdhui = date('Y-m-d');
    $plan = requete(
        'SELECT * FROM plans WHERE demande_le IS NOT NULL
            OR (actif = 1 AND heure <= ? AND (dernier_jour IS NULL OR dernier_jour < ?))
         ORDER BY demande_le IS NULL, heure LIMIT 1',
        [date('H:i'), $aujourdhui]
    )->fetch();
    if (! $plan) {
        break;
    }

    if ($plan['demande_le'] !== null) {
        requete('UPDATE plans SET demande_le = NULL, demande_par = NULL WHERE id = ?', [$plan['id']]);
        $par = $plan['demande_par'];
    } else {
        requete('UPDATE plans SET dernier_jour = ? WHERE id = ?', [$aujourdhui, $plan['id']]);
        $par = 'planification';
    }
    executerPlan($plan, $par);
}
