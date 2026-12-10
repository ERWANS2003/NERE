<?php

use App\Enums\DepartmentRole;
use App\Models\Department;
use App\Models\User;
use App\Services\SystemHealth;

function backupsItTechnician(): User
{
    $it = Department::query()->firstWhere('code', 'IT') ?? Department::factory()->create(['code' => 'IT', 'name' => 'Informatique']);

    return User::factory()->withRole($it, DepartmentRole::Technician, 1)->create();
}

/** Base SQLite au format de l'application sauvegardes-sql, avec trois plans. */
function sqlBackupsDatabase(): string
{
    $path = tempnam(sys_get_temp_dir(), 'sauv-sql-');
    $pdo = new PDO('sqlite:'.$path);
    $pdo->exec(<<<'SQL'
        CREATE TABLE serveurs (id INTEGER PRIMARY KEY, nom TEXT NOT NULL UNIQUE, hote TEXT NOT NULL, auth TEXT NOT NULL, utilisateur TEXT, mot_de_passe TEXT, confiance_certificat INTEGER NOT NULL DEFAULT 0, cree_le TEXT NOT NULL, dossier TEXT, partage TEXT, copie_vers INTEGER);
        CREATE TABLE plans (id INTEGER PRIMARY KEY, serveur_id INTEGER NOT NULL, base TEXT NOT NULL, heure TEXT NOT NULL, retention_jours INTEGER NOT NULL, actif INTEGER NOT NULL DEFAULT 1, dernier_jour TEXT, dernier_lancement TEXT, demande_par TEXT, demande_le TEXT);
        CREATE TABLE executions (id INTEGER PRIMARY KEY, plan_id INTEGER, serveur_nom TEXT NOT NULL, base TEXT NOT NULL, statut TEXT NOT NULL, debut TEXT NOT NULL, fin TEXT, fichier TEXT, taille INTEGER, message TEXT, declenchee_par TEXT NOT NULL, copie TEXT);
        SQL);
    $at = fn (int $hours) => now()->subHours($hours)->format('Y-m-d H:i:s');
    $pdo->exec("INSERT INTO serveurs (id, nom, hote, auth, cree_le, copie_vers) VALUES (1, 'Sage', 'KAR-SQL-02\\SAGE300ERP', 'windows', '{$at(100)}', 2), (2, 'Mine', 'KAR-SQL-03\\KARMINE', 'windows', '{$at(100)}', NULL)");
    $pdo->exec("INSERT INTO plans (id, serveur_id, base, heure, retention_jours, dernier_lancement) VALUES (1, 1, 'PAIE', '01:00', 14, '{$at(2)}'), (2, 1, '*', '02:00', 7, '{$at(3)}'), (3, 2, 'KARMINE', '03:00', 14, '{$at(50)}')");
    $pdo->exec("INSERT INTO executions (plan_id, serveur_nom, base, statut, debut, fin, taille, message, declenchee_par) VALUES
        (1, 'Sage', 'PAIE', 'ok', '{$at(2)}', '{$at(2)}', 52428800, NULL, 'planificateur'),
        (2, 'Sage', 'COMPTA', 'erreur', '{$at(3)}', '{$at(3)}', NULL, 'Cannot open backup device', 'planificateur'),
        (3, 'Mine', 'KARMINE', 'ok', '{$at(50)}', '{$at(50)}', 1048576, NULL, 'planificateur')");

    return $path;
}

it('shows each SQL Server backup plan with its state to the IT team', function () {
    config(['services.sauvegardes_sql.base' => sqlBackupsDatabase()]);

    $this->actingAs(backupsItTechnician())
        ->get(route('intranet.monitor.backups'))
        ->assertOk()
        ->assertSee('Sauvegarde de l’intranet')
        ->assertSeeInOrder(['En retard', 'Mine', 'KARMINE', 'Échec', 'Sage', 'toutes les bases', 'OK', 'Sage', 'PAIE', '50,0 Mo'])
        ->assertSee('Cannot open backup device')
        ->assertSee('Gérer les sauvegardes SQL')
        ->assertSee('1 / 2')
        ->assertSee('1 serveur(s) sans copie ailleurs');
});

it('says when the SQL backup application is not installed yet', function () {
    config(['services.sauvegardes_sql.base' => sys_get_temp_dir().'/absente-'.uniqid().'.sqlite']);

    $this->actingAs(backupsItTechnician())
        ->get(route('intranet.monitor.backups'))
        ->assertOk()
        ->assertSee('Sauvegardes SQL Server pas encore installées')
        ->assertDontSee('Gérer les sauvegardes SQL');
});

it('keeps the backups page away from people outside the IT team', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('intranet.monitor.backups'))
        ->assertForbidden();
});

it('reports failing or late SQL backups as a server health problem', function () {
    config(['services.sauvegardes_sql.base' => sqlBackupsDatabase()]);

    expect(app(SystemHealth::class)->problems())->toHaveKey('sql_backups');

    config(['services.sauvegardes_sql.base' => sys_get_temp_dir().'/absente-'.uniqid().'.sqlite']);

    expect(app(SystemHealth::class)->problems())->not->toHaveKey('sql_backups');
});

it('records the latest website backup received by cross copy', function () {
    $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'copie-site-'.uniqid();
    mkdir($dir);
    file_put_contents($dir.'/site_20261130_023000.zip', str_repeat('a', 1024));
    touch($dir.'/site_20261130_023000.zip', now()->subDays(2)->timestamp);
    file_put_contents($dir.'/site_20261201_023000.zip', str_repeat('b', 2048));
    touch($dir.'/site_20261201_023000.zip', now()->subHours(3)->timestamp);
    config(['services.sauvegarde_site.copies' => $dir]);

    $this->artisan('intranet:etat-sauvegarde-site')->assertSuccessful();

    $status = json_decode(file_get_contents(storage_path('app/'.SystemHealth::WEBSITE_BACKUP_STATUS_FILE)), true);
    expect($status)->fichier->toBe('site_20261201_023000.zip')->nombre->toBe(2)
        ->and(app(SystemHealth::class)->report()['website_backup']['ok'])->toBeTrue();

    $this->actingAs(backupsItTechnician())
        ->get(route('intranet.monitor.backups'))
        ->assertOk()
        ->assertSee('Sauvegarde du site web')
        ->assertSee('Archives conservées ici');
});

it('raises a health problem only once a website copy has arrived and then stops', function () {
    $file = storage_path('app/'.SystemHealth::WEBSITE_BACKUP_STATUS_FILE);

    file_put_contents($file, json_encode(['verifie_le' => now()->toIso8601String(), 'date' => null, 'nombre' => 0, 'dossier_lisible' => true]));
    expect(app(SystemHealth::class)->problems())->not->toHaveKey('website_backup');
    $this->actingAs(backupsItTechnician())->get(route('intranet.monitor.backups'))->assertSee('En attente du premier état envoyé par OUA-NM-WEBSITE');

    file_put_contents($file, json_encode(['verifie_le' => now()->toIso8601String(), 'date' => now()->subHours(40)->toIso8601String(), 'fichier' => 'site_x.zip', 'taille_mo' => 1.2, 'nombre' => 3]));
    expect(app(SystemHealth::class)->problems())->toHaveKey('website_backup');
});

it('stores the website backup state sent by the website server and shows it', function () {
    config(['services.sauvegarde_site.jeton' => str_repeat('j', 40)]);
    $etat = [
        'date' => now()->subHours(10)->toIso8601String(),
        'fichier' => 'site_20261210_023000.zip',
        'taille_mo' => 412.5,
        'nombre' => 14,
        'dossier' => 'C:\Backups\Site',
        'tache_resultat' => 0,
        'tache_derniere_execution' => now()->subHours(10)->toIso8601String(),
        'espace_libre_go' => 38.2,
    ];

    $this->postJson(route('api.website-backup'), $etat)->assertForbidden();
    $this->postJson(route('api.website-backup'), $etat, ['Authorization' => 'Bearer mauvais'])->assertForbidden();
    $this->postJson(route('api.website-backup'), $etat, ['Authorization' => 'Bearer '.str_repeat('j', 40)])->assertOk();

    expect(app(SystemHealth::class)->report()['website_backup']['ok'])->toBeTrue();
    $this->artisan('intranet:etat-sauvegarde-site')->assertSuccessful();
    expect(json_decode(file_get_contents(storage_path('app/'.SystemHealth::WEBSITE_BACKUP_STATUS_FILE)), true))->source->toBe('site');

    $this->actingAs(backupsItTechnician())->get(route('intranet.monitor.backups'))
        ->assertOk()
        ->assertSee('Le serveur du site envoie son état toutes les heures')
        ->assertSee('412.5 Mo')
        ->assertSee('Archives conservées sur le site')
        ->assertSee('38.2 Go')
        ->assertSee('réussie');
});

it('raises a health problem when the website backup task failed or is too old', function () {
    config(['services.sauvegarde_site.jeton' => str_repeat('j', 40)]);
    $envoyer = fn (array $etat) => $this->postJson(route('api.website-backup'), $etat + ['nombre' => 3], ['Authorization' => 'Bearer '.str_repeat('j', 40)])->assertOk();

    $envoyer(['date' => now()->subHours(5)->toIso8601String(), 'tache_resultat' => 1]);
    expect(app(SystemHealth::class)->problems())->toHaveKey('website_backup');

    $envoyer(['date' => now()->subHours(40)->toIso8601String(), 'tache_resultat' => 0]);
    expect(app(SystemHealth::class)->problems())->toHaveKey('website_backup');

    $envoyer(['date' => null, 'nombre' => 0]);
    expect(app(SystemHealth::class)->problems())->toHaveKey('website_backup');

    $this->actingAs(backupsItTechnician())->get(route('intranet.monitor.backups'))->assertSee('échec', false)->assertSee('Pas de sauvegarde réussie depuis plus de 36 h');
});

it('refuses website backup reports when no token is configured', function () {
    config(['services.sauvegarde_site.jeton' => '']);
    $this->postJson(route('api.website-backup'), ['nombre' => 1], ['Authorization' => 'Bearer '])->assertForbidden();
});

afterEach(function () {
    @unlink(storage_path('app/'.SystemHealth::WEBSITE_BACKUP_STATUS_FILE));
});
