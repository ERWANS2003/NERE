<?php

use App\Enums\DepartmentRole;
use App\Http\Controllers\Intranet\MonitorController;
use App\Models\Department;
use App\Models\MonitorDevice;
use App\Models\MonitorEvent;
use App\Models\MonitorGroup;
use App\Models\MonitorSensor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;

uses(RefreshDatabase::class);

function journalUser(int $level): User
{
    $it = Department::query()->firstWhere('code', 'IT') ?? Department::factory()->create(['code' => 'IT', 'name' => 'Informatique']);

    return User::factory()->withRole($it, DepartmentRole::Technician, $level)->create();
}

function journalSensor(): MonitorSensor
{
    $group = MonitorGroup::create(['name' => 'Siège']);
    $device = MonitorDevice::create(['group_id' => $group->id, 'name' => 'Routeur', 'host' => '10.0.0.1', 'type' => 'server']);

    return $device->sensors()->create(['kind' => 'ping', 'name' => 'Ping']);
}

it('shows only the 100 latest journal entries', function () {
    $sensor = journalSensor();
    foreach (range(1, 105) as $i) {
        MonitorEvent::forceCreate(['sensor_id' => $sensor->id, 'to_status' => 'up', 'message' => "Evenement {$i}", 'created_at' => now()->subMinutes(200 - $i)]);
    }

    $this->actingAs(journalUser(3))->get(route('intranet.monitor.logs'))
        ->assertOk()
        ->assertSee('Evenement 105')
        ->assertSee('Evenement 6<', false)
        ->assertDontSee('Evenement 5<', false)
        ->assertSee('Archiver la sélection');
});

it('archives one or several journal entries to a file on the server', function () {
    $storage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'journal-'.uniqid();
    app()->useStoragePath($storage);
    $sensor = journalSensor();
    $events = collect(range(1, 3))->map(fn ($i) => MonitorEvent::forceCreate(['sensor_id' => $sensor->id, 'from_status' => 'up', 'to_status' => 'down', 'message' => "Panne {$i}"]));

    $this->actingAs(journalUser(3))
        ->delete(route('intranet.monitor.logs.destroy'), ['ids' => [$events[0]->id]])
        ->assertRedirect()->assertSessionHas('success', 'Entrée archivée.');
    $this->delete(route('intranet.monitor.logs.destroy'), ['ids' => [$events[1]->id, $events[2]->id]])
        ->assertSessionHas('success', '2 entrées archivées.');

    expect(MonitorEvent::count())->toBe(0);
    $lines = file(MonitorController::journalArchivePath(), FILE_IGNORE_NEW_LINES);
    expect($lines)->toHaveCount(4)
        ->and($lines[0])->toContain('id;date;etat_avant;etat_apres')
        ->and($lines[1])->toContain(';up;down;Routeur;Ping;"Panne 1"')
        ->and($lines[3])->toContain('Panne 3');

    File::deleteDirectory($storage);
});

it('refuses journal archiving to read-only users', function () {
    $event = MonitorEvent::forceCreate(['sensor_id' => journalSensor()->id, 'to_status' => 'up', 'message' => 'E']);
    $user = journalUser(1);

    $this->actingAs($user)->get(route('intranet.monitor.logs'))->assertOk()->assertDontSee('Archiver la sélection');
    $this->delete(route('intranet.monitor.logs.destroy'), ['ids' => [$event->id]])->assertForbidden();
    expect(MonitorEvent::count())->toBe(1);
});
