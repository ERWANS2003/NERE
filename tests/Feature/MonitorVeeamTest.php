<?php

use App\Enums\DepartmentRole;
use App\Models\Department;
use App\Models\User;
use App\Services\SystemHealth;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function veeamItTechnician(): User
{
    $it = Department::query()->firstWhere('code', 'IT') ?? Department::factory()->create(['code' => 'IT', 'name' => 'Informatique']);

    return User::factory()->withRole($it, DepartmentRole::Technician, 1)->create();
}

function veeamJob(string $name, string $result, ?int $hoursAgo, string $type = 'VSphereBackup', string $status = 'Inactive', bool $scheduled = true): array
{
    return [
        'id' => fake()->uuid(), 'name' => $name, 'type' => $type, 'description' => '', 'status' => $status,
        'lastResult' => $result, 'lastRun' => $hoursAgo === null ? null : now()->subHours($hoursAgo)->toIso8601String(),
        'nextRun' => $scheduled ? now()->addHours(5)->toIso8601String() : null,
        'repositoryName' => 'Backup '.$name, 'objectsCount' => 1, 'workload' => 'Vm', 'highPriority' => false, 'progressPercent' => 0,
    ];
}

function configureVeeam(): void
{
    config(['services.veeam' => [
        'jeton' => '', 'url' => 'https://veeam.test:9419', 'utilisateur' => 'lecture', 'mot_de_passe' => 'secret-test',
        'certificat' => '', 'version_api' => '1.3-rev2', 'alerte_heures' => 36,
    ]]);
}

beforeEach(fn () => @unlink(storage_path('app/'.SystemHealth::VEEAM_STATUS_FILE)));
afterEach(fn () => @unlink(storage_path('app/'.SystemHealth::VEEAM_STATUS_FILE)));

it('reads the Veeam job states with a read-only account and shows them', function () {
    configureVeeam();
    Http::fake([
        'veeam.test:9419/api/oauth2/token' => Http::response(['access_token' => 'jeton-test', 'token_type' => 'bearer', 'expires_in' => 900]),
        'veeam.test:9419/api/v1/jobs/states*' => Http::response(['data' => [
            veeamJob('Backup SQL SRV', 'Success', 15),
            veeamJob('Backup NERE', 'Success', 10, 'FileBackup'),
        ], 'pagination' => ['total' => 2, 'count' => 2, 'skip' => 0, 'limit' => 500]]),
        'veeam.test:9419/api/oauth2/logout' => Http::response([]),
    ]);

    $this->artisan('intranet:etat-veeam')->assertSuccessful();

    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/oauth2/token')
        && $r['grant_type'] === 'password' && $r['username'] === 'lecture' && $r->hasHeader('x-api-version', '1.3-rev2'));
    Http::assertSent(fn (Request $r) => str_contains($r->url(), '/api/v1/jobs/states') && $r->hasHeader('Authorization', 'Bearer jeton-test'));

    expect(app(SystemHealth::class)->report()['veeam']['ok'])->toBeTrue();

    $this->actingAs(veeamItTechnician())
        ->get(route('intranet.monitor.backups'))
        ->assertOk()
        ->assertSee('Veeam Backup &amp; Replication', false)
        ->assertSeeInOrder(['Backup NERE', 'Fichiers', 'Backup SQL SRV', 'VMware', 'Backup Backup SQL SRV'])
        ->assertSee('Réussi');
});

it('raises a health problem for a failed, late or unreachable Veeam', function () {
    configureVeeam();

    $joignable = true;
    $jobs = [
        veeamJob('Echoue', 'Failed', 5),
        veeamJob('Vieux', 'Success', 60),
        veeamJob('Manuel', 'Success', 500, scheduled: false),
        veeamJob('Coupe', 'Failed', 500, status: 'Disabled'),
    ];
    Http::fake(function (Request $r) use (&$joignable, $jobs) {
        if (! $joignable) {
            return Http::response('Unauthorized', 401);
        }

        return match (true) {
            str_ends_with($r->url(), '/api/oauth2/token') => Http::response(['access_token' => 'j']),
            str_contains($r->url(), '/api/v1/jobs/states') => Http::response(['data' => $jobs]),
            default => Http::response([]),
        };
    });
    $this->artisan('intranet:etat-veeam');

    $health = app(SystemHealth::class)->report()['veeam'];
    expect($health['ok'])->toBeFalse()
        ->and($health['alerts'])->toBe(['Echoue' => 'échec', 'Vieux' => 'en retard'])
        ->and(app(SystemHealth::class)->problems())->toHaveKey('veeam');

    // Veeam injoignable : erreur gardée avec les derniers jobs connus.
    $joignable = false;
    $this->artisan('intranet:etat-veeam');
    $status = json_decode(file_get_contents(storage_path('app/'.SystemHealth::VEEAM_STATUS_FILE)), true);
    expect($status['erreur'])->not->toBeEmpty()->and($status['jobs'])->toHaveCount(4);

    $this->actingAs(veeamItTechnician())
        ->get(route('intranet.monitor.backups'))
        ->assertSee('Veeam n’a pas pu être interrogé', false)
        ->assertSee('En retard');
});

it('stays quiet while no Veeam account is configured', function () {
    config(['services.veeam.url' => '', 'services.veeam.utilisateur' => '', 'services.veeam.jeton' => '']);
    Http::fake();

    $this->artisan('intranet:etat-veeam')->assertSuccessful();

    Http::assertNothingSent();
    expect(app(SystemHealth::class)->problems())->not->toHaveKey('veeam');
    $this->actingAs(veeamItTechnician())
        ->get(route('intranet.monitor.backups'))
        ->assertSee('Veeam pas encore relié');
});

it('stores the Veeam job states sent by the Veeam server and shows them', function () {
    config(['services.veeam.jeton' => 'jeton-veeam-test-0123456789abcdef', 'services.veeam.url' => '', 'services.veeam.utilisateur' => '']);
    $job = fn (string $nom, string $type, string $resultat, ?int $heures, bool $planifie = true) => [
        'nom' => $nom, 'type' => $type, 'statut' => $planifie ? 'Inactive' : 'Disabled', 'resultat' => $resultat,
        'dernier' => $heures === null ? null : now()->subHours($heures)->toIso8601String(), 'prochain' => null,
        'planifie' => $planifie, 'cible' => 'Depot '.$nom,
    ];

    // En attente du premier envoi : pas d'alerte.
    expect(app(SystemHealth::class)->report()['veeam']['ok'])->toBeTrue();

    $this->postJson(route('api.veeam'), ['jobs' => []])->assertForbidden();
    $this->withToken('mauvais')->postJson(route('api.veeam'), ['jobs' => []])->assertForbidden();

    $this->withToken('jeton-veeam-test-0123456789abcdef')
        ->postJson(route('api.veeam'), ['jobs' => [
            $job('Backup SQL SRV', 'Backup', 'Success', 15),
            $job('Backup NERE', 'NasBackup', 'Success', 10),
        ]])
        ->assertOk()
        ->assertJson(['ok' => true, 'jobs' => 2]);

    expect(app(SystemHealth::class)->report()['veeam']['ok'])->toBeTrue();
    $this->actingAs(veeamItTechnician())
        ->get(route('intranet.monitor.backups'))
        ->assertSeeInOrder(['Backup NERE', 'Fichiers', 'Backup SQL SRV', 'Machine virtuelle', 'Depot Backup SQL SRV']);

    // Job planifié sans passage depuis plus de 36 h, ou en échec : alerte.
    $this->withToken('jeton-veeam-test-0123456789abcdef')
        ->postJson(route('api.veeam'), ['jobs' => [
            $job('Vieux', 'Backup', 'Success', 50),
            $job('Echoue', 'NasBackup', 'Failed', 2),
            $job('Coupe', 'Backup', 'Failed', 500, planifie: false),
        ]])
        ->assertOk();
    expect(app(SystemHealth::class)->report()['veeam']['alerts'])->toBe(['Echoue' => 'échec', 'Vieux' => 'en retard']);

    // Plus d'envoi depuis plus de 3 h : alerte aussi.
    $this->travel(4)->hours();
    $this->withToken('jeton-veeam-test-0123456789abcdef')->postJson(route('api.veeam'), ['jobs' => 'pas une liste'])->assertUnprocessable();
    expect(app(SystemHealth::class)->problems())->toHaveKey('veeam');
});
