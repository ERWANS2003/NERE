<?php

use App\Models\AdminAuditLog;
use App\Models\User;
use App\Services\BackupRestore;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    File::deleteDirectory(app(BackupRestore::class)->directory());
    config(['services.sauvegarde_site.jeton' => str_repeat('j', 40)]);
});

afterEach(function () {
    File::deleteDirectory(app(BackupRestore::class)->directory());
});

function restoreAdmin(): User
{
    return User::factory()->superAdmin()->create();
}

function intranetArchives(): void
{
    app(BackupRestore::class)->storeInventory('intranet', [
        ['nom' => 'intranet_20261216_020000.zip', 'taille_mo' => 120.4],
        ['nom' => 'intranet_20261217_020000.zip', 'taille_mo' => 121.0],
        ['nom' => '..\\evil.zip', 'taille_mo' => 1],
    ]);
}

function siteRestoreCall(array $body = ['archives' => []], string $jeton = 'jjjjjjjjjjjjjjjjjjjjjjjjjjjjjjjjjjjjjjjj')
{
    return test()->postJson(route('api.website-restore'), $body, ['Authorization' => 'Bearer '.$jeton]);
}

it('shows the restore button and page only to super admins', function () {
    $it = \App\Models\Department::query()->firstWhere('code', 'IT') ?? \App\Models\Department::factory()->create(['code' => 'IT', 'name' => 'Informatique']);
    $technicien = User::factory()->withRole($it, \App\Enums\DepartmentRole::Technician, 3)->create();

    $this->actingAs($technicien)->get(route('intranet.monitor.backups'))->assertOk()->assertDontSee('Restaurer');
    $this->actingAs($technicien)->get(route('intranet.monitor.restore', 'intranet'))->assertForbidden();

    $this->actingAs(restoreAdmin())->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('intranet.monitor.backups'))->assertOk()->assertSee(route('intranet.monitor.restore', 'intranet'))->assertSee(route('intranet.monitor.restore', 'site'));
});

it('asks for the password again before showing the restore page', function () {
    $this->actingAs(restoreAdmin())->get(route('intranet.monitor.restore', 'intranet'))->assertRedirect(route('password.confirm'));
});

it('lists only valid archives, newest first, and explains when none are known', function () {
    $admin = restoreAdmin();
    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('intranet.monitor.restore', 'site'))->assertOk()->assertSee('Aucune archive disponible');

    intranetArchives();
    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('intranet.monitor.restore', 'intranet'))->assertOk()
        ->assertSeeInOrder(['17/12/2026 02:00', '16/12/2026 02:00'])
        ->assertDontSee('evil.zip');
});

it('files a restore request with the chosen options and audits it', function () {
    intranetArchives();
    $admin = restoreAdmin();

    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('intranet.monitor.restore.store', 'intranet'), [
            'archive' => 'intranet_20261216_020000.zip',
            'elements' => ['base', 'fichiers'],
            'sauvegarde_avant' => '1',
            'confirmation' => 'RESTAURER',
        ])->assertRedirect(route('intranet.monitor.restore', 'intranet'));

    $demande = app(BackupRestore::class)->pendingRequest('intranet');
    expect($demande)->archive->toBe('intranet_20261216_020000.zip')
        ->elements->toBe(['base', 'fichiers'])
        ->sauvegarde_avant->toBeTrue()
        ->demande_par->toBe($admin->name)
        ->and(AdminAuditLog::query()->where('action', 'demande de restauration')->exists())->toBeTrue();

    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('intranet.monitor.restore', 'intranet'))
        ->assertSee('Restauration demandée, en attente de démarrage')
        ->assertDontSee('Pour confirmer, tapez RESTAURER');
});

it('refuses a request without confirmation, with an unknown archive, or while another one is pending', function () {
    intranetArchives();
    $session = fn () => $this->actingAs(restoreAdmin())->withSession(['auth.password_confirmed_at' => time()]);
    $valide = ['archive' => 'intranet_20261217_020000.zip', 'elements' => ['base'], 'confirmation' => 'RESTAURER'];

    $session()->post(route('intranet.monitor.restore.store', 'intranet'), ['confirmation' => 'restaurer'] + $valide)->assertSessionHasErrors('confirmation');
    $session()->post(route('intranet.monitor.restore.store', 'intranet'), ['archive' => '..\\evil.zip'] + $valide)->assertSessionHasErrors('archive');
    $session()->post(route('intranet.monitor.restore.store', 'intranet'), ['elements' => ['tout']] + $valide)->assertSessionHasErrors('elements.0');
    expect(app(BackupRestore::class)->pendingRequest('intranet'))->toBeNull();

    $session()->post(route('intranet.monitor.restore.store', 'intranet'), $valide)->assertSessionHasNoErrors();
    $session()->post(route('intranet.monitor.restore.store', 'intranet'), ['archive' => 'intranet_20261216_020000.zip'] + $valide)->assertSessionHas('error');
    expect(app(BackupRestore::class)->pendingRequest('intranet'))->archive->toBe('intranet_20261217_020000.zip');
});

it('cancels a pending request and ignores requests older than 30 minutes', function () {
    intranetArchives();
    $restore = app(BackupRestore::class);
    $restore->submit('intranet', 'intranet_20261217_020000.zip', ['base'], true, restoreAdmin());

    $this->actingAs(restoreAdmin())->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('intranet.monitor.restore.cancel', 'intranet'))->assertSessionHas('success');
    expect($restore->pendingRequest('intranet'))->toBeNull();

    $restore->submit('intranet', 'intranet_20261217_020000.zip', ['base'], true, restoreAdmin());
    $this->travel(31)->minutes();
    expect($restore->pendingRequest('intranet'))->toBeNull()
        ->and($restore->expiredRequest('intranet'))->not->toBeNull()
        ->and($restore->isBusy('intranet'))->toBeFalse();
});

it('lets the website server fetch the request and report its progress', function () {
    siteRestoreCall(['archives' => []], 'mauvais')->assertForbidden();

    siteRestoreCall(['archives' => [['nom' => 'site_20261217_023000.zip', 'taille_mo' => 412.5]]])
        ->assertOk()->assertJson(['demande' => null]);
    expect(app(BackupRestore::class)->inventory('site')['archives'])->toHaveCount(1);

    $demande = app(BackupRestore::class)->submit('site', 'site_20261217_023000.zip', ['base', 'fichiers'], true, restoreAdmin());
    siteRestoreCall()->assertOk()->assertJsonPath('demande.id', $demande['id'])->assertJsonPath('demande.archive', 'site_20261217_023000.zip');

    siteRestoreCall(['archives' => [], 'etat' => ['id' => $demande['id'], 'statut' => 'en_cours', 'debut' => now()->toIso8601String()]])
        ->assertOk()->assertJson(['demande' => null]);
    expect(app(BackupRestore::class)->lastRun('site'))->statut->toBe('en_cours')->archive->toBe('site_20261217_023000.zip')
        ->and(app(BackupRestore::class)->isBusy('site'))->toBeTrue();

    // Un état pour une autre demande est ignoré.
    siteRestoreCall(['archives' => [], 'etat' => ['id' => 'autre', 'statut' => 'ok']])->assertOk();
    expect(app(BackupRestore::class)->lastRun('site'))->statut->toBe('en_cours');

    siteRestoreCall(['archives' => [], 'etat' => ['id' => $demande['id'], 'statut' => 'erreur', 'fin' => now()->toIso8601String(), 'journal' => ['ERREUR : pg_restore a echoue']]])->assertOk();

    $this->actingAs(restoreAdmin())->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('intranet.monitor.restore', 'site'))
        ->assertSee('Échec')->assertSee('ERREUR : pg_restore a echoue')->assertSee('Aucune archive disponible');
});
