<?php

use App\Models\MenuCampaign;
use App\Models\MenuRegistration;
use App\Models\Role;
use App\Models\User;
use PhpOffice\PhpSpreadsheet\IOFactory;

function createOpenMenuCampaign(array $attributes = []): MenuCampaign
{
    $campaign = MenuCampaign::create([
        'title' => 'Menu de la semaine',
        'link_token' => str_repeat('m', 64),
        'starts_on' => '2026-10-19',
        'ends_on' => '2026-10-23',
        'status' => 'open',
        ...$attributes,
    ]);

    foreach (range(0, 4) as $offset) {
        $campaign->days()->create([
            'date' => now()->parse('2026-10-19')->addDays($offset)->toDateString(),
            'menu_one' => 'Menu un du jour '.($offset + 1),
            'menu_two' => 'Menu deux du jour '.($offset + 1),
            'dessert' => 'Fruit du jour '.($offset + 1),
        ]);
    }

    return $campaign;
}

function createMenuManager(array $attributes = []): User
{
    $manager = User::factory()->create([
        'guid' => 'menu-manager-guid',
        'domain' => 'default',
        ...$attributes,
    ]);
    $manager->roles()->attach(Role::where('slug', 'gestionnaire-menu')->firstOrFail());

    return $manager;
}

it('allows local and Active Directory employees to use menus but denies employees menu management', function () {
    $campaign = createOpenMenuCampaign();
    $closedCampaign = createOpenMenuCampaign([
        'title' => 'Semaine clôturée',
        'link_token' => str_repeat('c', 64),
        'status' => 'closed',
    ]);
    $employee = User::factory()->create([
        'menu_eligible' => true,
        'guid' => 'employee-guid',
        'domain' => 'default',
    ]);

    $this->actingAs($employee)
        ->withSession(['auth_provider' => 'local'])
        ->get(route('menu.portal'))
        ->assertOk()
        ->assertSee($campaign->title);

    $this->withSession(['auth_provider' => 'active_directory'])
        ->get(route('menu.portal'))
        ->assertOk()
        ->assertSee('Menus de la semaine')
        ->assertSee($campaign->title)
        ->assertDontSee($closedCampaign->title)
        ->assertSee(route('menu.registration.show', $campaign->link_token));

    $this->actingAs($employee)
        ->withSession(['auth_provider' => 'local'])
        ->get(route('menu.registration.show', $campaign->link_token))
        ->assertOk()
        ->assertSee($employee->name);

    $this->withSession(['auth_provider' => 'active_directory'])
        ->get(route('menu.registration.show', $campaign->link_token))
        ->assertOk()
        ->assertSee($employee->name);

    $this->get(route('menu.manager.campaigns'))->assertForbidden();
    $this->get(route('menu.manager.export', $campaign))->assertForbidden();

    $manager = createMenuManager();
    $this->actingAs($manager)
        ->withSession(['auth_provider' => 'active_directory'])
        ->get(route('menu.manager.campaigns'))
        ->assertOk()
        ->assertSee('Semaines de menus');
});

it('allows local password sessions to register independently for the menu', function () {
    $employee = User::factory()->create([
        'menu_eligible' => true,
        'guid' => null,
        'domain' => null,
        'password' => 'Password123!',
    ]);
    $campaign = createOpenMenuCampaign();

    $this->post(route('login'), [
        'identifiant' => $employee->email,
        'password' => 'Password123!',
    ])->assertRedirect(route('intranet.dashboard'));

    expect(session('auth_provider'))->toBe('local');

    $this->get(route('menu.registration.show', $campaign->link_token))
        ->assertOk()
        ->assertSee($employee->name);

    $firstDay = $campaign->days()->orderBy('date')->firstOrFail();
    $this->post(route('menu.registration.store', $campaign->link_token), [
        'department' => 'Finances',
        'choices' => [$firstDay->id => '1'],
    ])->assertRedirect(route('menu.registration.show', $campaign->link_token))
        ->assertSessionHas('success');

    $registration = MenuRegistration::query()->firstOrFail();
    expect($registration->employee_identifier)->toBe('local|'.$employee->id)
        ->and($registration->user_id)->toBe($employee->id);

    $secondEmployee = User::factory()->create(['menu_eligible' => true]);
    $this->actingAs($secondEmployee)
        ->withSession(['auth_provider' => 'local'])
        ->post(route('menu.registration.store', $campaign->link_token), [
            'department' => 'Finances',
            'choices' => [$firstDay->id => '2'],
        ])->assertRedirect(route('menu.registration.show', $campaign->link_token))
        ->assertSessionHas('success');

    expect(MenuRegistration::query()->count())->toBe(2)
        ->and(MenuRegistration::query()->orderBy('id')->pluck('employee_identifier')->all())
        ->toBe(['local|'.$employee->id, 'local|'.$secondEmployee->id]);
});

it('shows the menu management shortcut only to menu managers and intranet administrators', function () {
    $employee = User::factory()->create();
    $this->actingAs($employee)
        ->get(route('intranet.dashboard'))
        ->assertOk()
        ->assertDontSee(route('menu.manager.campaigns'), false);

    $manager = createMenuManager();
    $this->actingAs($manager)
        ->get(route('intranet.dashboard'))
        ->assertOk()
        ->assertSee('Menu du personnel')
        ->assertSee(route('menu.manager.campaigns'), false);

    $admin = User::factory()->create(['is_super_admin' => true]);
    $this->actingAs($admin)
        ->get(route('intranet.dashboard'))
        ->assertOk()
        ->assertSee(route('menu.manager.campaigns'), false);
});

it('creates a complete Monday-to-Friday campaign by selecting one ISO week', function () {
    $manager = createMenuManager();
    $this->actingAs($manager)->withSession(['auth_provider' => 'active_directory']);

    $this->get(route('menu.manager.create'))
        ->assertOk()
        ->assertSee('Préparer les menus')
        ->assertSee('<select name="week"', false)
        ->assertSee('Semaine '.now()->startOfWeek()->addWeek()->isoWeek().' : du ', false);

    $days = collect(range(0, 4))->mapWithKeys(fn (int $offset) => [
        $offset => [
            'menu_one' => 'Plat poisson '.$offset,
            'menu_two' => 'Plat viande '.$offset,
            'dessert' => 'Dessert '.$offset,
        ],
    ])->all();

    $this->post(route('menu.manager.store'), [
        'week' => now()->startOfWeek()->addWeek()->format('o-\WW'),
        'registration_closes_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
        'status' => 'open',
        'days' => $days,
    ])->assertRedirect(route('menu.manager.campaigns'))
        ->assertSessionHas('success');

    $campaign = MenuCampaign::with('days')->firstOrFail();
    expect($campaign->status)->toBe('open')
        ->and(strlen($campaign->link_token))->toBe(64)
        ->and($campaign->starts_on->format('N'))->toBe('1')
        ->and($campaign->starts_on->diffInDays($campaign->ends_on))->toBe(4.0)
        ->and($campaign->title)->toStartWith('Menus du ')
        ->and($campaign->days)->toHaveCount(5)
        ->and($campaign->days->first()->menu_one)->toBe('Plat poisson 0')
        ->and($campaign->days->first()->date->format('N'))->toBe('1')
        ->and($campaign->days->last()->date->format('N'))->toBe('5')
        ->and($campaign->days->first()->dessert)->toBe('Dessert 0');

    $this->get(route('menu.manager.campaigns'))
        ->assertOk()
        ->assertSee(route('menu.registration.show', $campaign->link_token));
});

it('rejects invalid ISO weeks and incomplete weekday menus', function () {
    $manager = createMenuManager();
    $this->actingAs($manager)->withSession(['auth_provider' => 'active_directory']);

    $days = collect(range(0, 4))->map(fn (): array => [
        'menu_one' => 'Plat 1',
        'menu_two' => 'Plat 2',
        'dessert' => 'Fruit',
    ])->all();
    $payload = [
        'week' => '2026-W99',
        'status' => 'open',
        'days' => $days,
    ];

    $this->post(route('menu.manager.store'), $payload)
        ->assertSessionHasErrors('week');

    unset($payload['days'][4]);
    $payload['week'] = now()->startOfWeek()->format('o-\WW');
    $this->post(route('menu.manager.store'), $payload)
        ->assertSessionHasErrors('days');

    expect(MenuCampaign::query()->count())->toBe(0);
});

it('saves optional choices independently by day without exposing other employees', function () {
    $campaign = createOpenMenuCampaign();
    $firstDay = $campaign->days()->orderBy('date')->firstOrFail();
    $secondDay = $campaign->days()->orderBy('date')->skip(1)->firstOrFail();
    $employee = User::factory()->create([
        'menu_eligible' => true,
        'guid' => 'employee-one-guid',
        'domain' => 'default',
    ]);

    $this->actingAs($employee)->withSession(['auth_provider' => 'active_directory'])
        ->get(route('menu.registration.show', $campaign->link_token))
        ->assertOk()
        ->assertSee($employee->name)
        ->assertSee('Votre département')
        ->assertSee('Menu 1')
        ->assertSee('Dessert fixe : Fruit du jour 1');

    $this->post(route('menu.registration.store', $campaign->link_token), [
        'department' => 'Finances',
        'choices' => [
            $firstDay->id => '2',
            $secondDay->id => '',
        ],
    ])->assertRedirect(route('menu.registration.show', $campaign->link_token))
        ->assertSessionHas('success');

    $registration = MenuRegistration::with('choices')->firstOrFail();
    expect($registration->employee_name)->toBe($employee->name)
        ->and($registration->employee_identifier)->toBe('default|employee-one-guid')
        ->and($registration->department)->toBe('Finances')
        ->and($registration->choices)->toHaveCount(1)
        ->and($registration->choices->first()->selected_menu)->toBe(2);

    $otherEmployee = User::factory()->create([
        'menu_eligible' => true,
        'guid' => 'employee-two-guid',
        'domain' => 'default',
    ]);
    $this->actingAs($otherEmployee)
        ->withSession(['auth_provider' => 'active_directory'])
        ->post(route('menu.registration.store', $campaign->link_token), [
            'department' => 'Administration',
            'choices' => [$firstDay->id => '1'],
        ])->assertRedirect();

    $this->get(route('menu.registration.show', $campaign->link_token))
        ->assertOk()
        ->assertDontSee($employee->name)
        ->assertSee($otherEmployee->name);

    $this->actingAs($employee)
        ->withSession(['auth_provider' => 'active_directory'])
        ->get(route('menu.registration.show', $campaign->link_token))
        ->assertOk()
        ->assertSee('Finances')
        ->assertSee('value="2" checked', false);
});

it('rejects menu choices from other campaigns and prevents registrations after closure', function () {
    $campaign = createOpenMenuCampaign();
    $otherCampaign = createOpenMenuCampaign([
        'title' => 'Autre semaine',
        'link_token' => str_repeat('n', 64),
    ]);
    $foreignDay = $otherCampaign->days()->firstOrFail();
    $employee = User::factory()->create([
        'menu_eligible' => true,
        'guid' => 'employee-guid',
        'domain' => 'default',
    ]);

    $this->actingAs($employee)->withSession(['auth_provider' => 'active_directory'])
        ->post(route('menu.registration.store', $campaign->link_token), [
            'department' => 'Finances',
            'choices' => [$foreignDay->id => '1'],
        ])->assertSessionHasErrors('choices');

    $campaign->update(['status' => 'closed']);
    $this->post(route('menu.registration.store', $campaign->link_token), [
        'department' => 'Finances',
        'choices' => [],
    ])->assertStatus(409);

    $draft = createOpenMenuCampaign([
        'title' => 'Brouillon privé',
        'link_token' => str_repeat('d', 64),
        'status' => 'draft',
    ]);
    $this->get(route('menu.registration.show', $draft->link_token))->assertNotFound();
});

it('closes an open campaign only for a menu manager', function () {
    $campaign = createOpenMenuCampaign();
    $manager = createMenuManager();

    $this->actingAs($manager)->withSession(['auth_provider' => 'active_directory'])
        ->post(route('menu.manager.close', $campaign))
        ->assertRedirect()
        ->assertSessionHas('success');

    expect($campaign->fresh()->status)->toBe('closed');
});

it('exports only the people eating that day, grouped by department, with two unexpected meals', function () {
    $campaign = createOpenMenuCampaign();
    $monday = $campaign->days()->orderBy('date')->firstOrFail();
    $financeEmployee = User::factory()->create([
        'menu_eligible' => true,
        'name' => 'Awa Finance',
        'guid' => 'finance-guid',
        'domain' => 'default',
    ]);
    $adminEmployee = User::factory()->create([
        'menu_eligible' => true,
        'name' => 'Bala Administration',
        'guid' => 'admin-guid',
        'domain' => 'default',
    ]);
    $financeRegistration = $campaign->registrations()->create([
        'user_id' => $financeEmployee->id,
        'employee_name' => $financeEmployee->name,
        'employee_identifier' => 'default|finance-guid',
        'department' => 'Finances',
    ]);
    $adminRegistration = $campaign->registrations()->create([
        'user_id' => $adminEmployee->id,
        'employee_name' => $adminEmployee->name,
        'employee_identifier' => 'default|admin-guid',
        'department' => 'Administration',
    ]);
    $campaign->registrations()->create([
        'user_id' => User::factory()->create([
            'name' => 'Celine Administration',
            'guid' => 'no-choice-guid',
            'domain' => 'default',
        ])->id,
        'employee_name' => 'Celine Administration',
        'employee_identifier' => 'default|no-choice-guid',
        'department' => 'Administration',
    ]);
    $financeRegistration->choices()->create([
        'menu_day_id' => $monday->id,
        'selected_menu' => 2,
    ]);
    $adminRegistration->choices()->create([
        'menu_day_id' => $monday->id,
        'selected_menu' => 1,
    ]);

    $employee = User::factory()->create([
        'menu_eligible' => true,
        'guid' => 'ordinary-employee-guid',
        'domain' => 'default',
    ]);
    $this->actingAs($employee)
        ->withSession(['auth_provider' => 'active_directory'])
        ->get(route('menu.manager.export', $campaign))
        ->assertForbidden();

    $manager = createMenuManager();
    $response = $this->actingAs($manager)
        ->withSession(['auth_provider' => 'active_directory'])
        ->get(route('menu.manager.export', $campaign))
        ->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
        ->assertHeader('content-disposition');

    $xlsx = $response->streamedContent();
    expect(substr($xlsx, 0, 2))->toBe('PK');
    $path = tempnam(sys_get_temp_dir(), 'menu-xlsx-');
    expect($path)->not->toBeFalse();

    try {
        expect(file_put_contents($path, $xlsx))->toBe(strlen($xlsx));
        $workbook = IOFactory::load($path);
        $daily = $workbook->getSheet(0);
        $expectedSheetTitle = mb_convert_case(
            $monday->date->locale('fr')->translatedFormat('l d M Y'),
            MB_CASE_TITLE,
            'UTF-8',
        );

        expect($workbook->getSheetCount())->toBe(5)
            ->and($daily)->not->toBeNull()
            ->and($daily->getTitle())->toBe($expectedSheetTitle)
            ->and($daily->getCell('B1')->getValue())->toContain('Lundi')
            ->and($daily->getCell('B2')->getValue())->toBe("N° D'ORDRE")
            ->and($daily->getCell('C2')->getValue())->toBe('NOM ET PRÉNOM(S)')
            ->and($daily->getCell('D2')->getValue())->toBe('OBSERVATIONS')
            ->and($daily->getCell('C3')->getValue())->toBe('Administration')
            ->and($daily->getCell('D3')->getValue())->toBe(1)
            ->and($daily->getCell('B4')->getValue())->toBe('1')
            ->and($daily->getCell('C4')->getValue())->toBe('Bala Administration')
            ->and($daily->getCell('D4')->getValue())->toBe($monday->menu_one)
            ->and($daily->getCell('C5')->getValue())->toBe('Finances')
            ->and($daily->getCell('D5')->getValue())->toBe(1)
            ->and($daily->getCell('C6')->getValue())->toBe('Awa Finance')
            ->and($daily->getCell('D6')->getValue())->toBe($monday->menu_two)
            ->and($daily->getCell('D4')->getStyle()->getFill()->getStartColor()->getARGB())->toBe('FFFFFF00')
            ->and($daily->getCell('D6')->getStyle()->getFill()->getStartColor()->getARGB())->toBe('FF92D050')
            ->and($daily->getCell('B8')->getValue())->toBe('TOTAL = 2')
            ->and($daily->getCell('C8')->getValue())->toBe('PLATS = 2')
            ->and($daily->getCell('B9')->getValue())->toBe('MENU 1 : 1')
            ->and($daily->getCell('B10')->getValue())->toBe('MENU 2 : 1')
            ->and($daily->getCell('B11')->getValue())->toBe('IMPRÉVUS : 02 PLATS')
            ->and($daily->getCell('D12')->getValue())->toBe(2)
            ->and($daily->getCell('D13')->getValue())->toBe(2)
            ->and($daily->getCell('B14')->getValue())->toBe('TOTAL À COMMANDER')
            ->and($daily->getCell('D14')->getValue())->toBe(4)
            ->and(collect($daily->toArray())->flatten()->contains('Celine Administration'))->toBeFalse()
            ->and($daily->getCell('D2')->getValue())->not->toContain('Dessert')
            ->and($workbook->getSheetByName('Récapitulatif'))->toBeNull();

        $workbook->disconnectWorksheets();
    } finally {
        unlink($path);
    }
});

it('limits menu choices to employees ticked by an administrator', function () {
    $campaign = createOpenMenuCampaign();
    $employee = User::factory()->create();

    $this->actingAs($employee)->get(route('menu.portal'))->assertForbidden();
    $this->actingAs($employee)->get(route('menu.registration.show', $campaign->link_token))->assertForbidden();
    $this->actingAs($employee)->post(route('menu.registration.store', $campaign->link_token), [
        'department' => 'Finance',
        'choices' => [],
    ])->assertForbidden();
    $this->actingAs($employee)->get(route('intranet.dashboard'))
        ->assertOk()
        ->assertDontSee('intranet-menu-campaigns', false);

    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin)->put(route('admin.users.update', $employee), [
        'name' => $employee->name,
        'email' => $employee->email,
        'matricule' => $employee->matricule,
        'actif' => '1',
        'menu_eligible' => '1',
    ])->assertRedirect(route('admin.users.show', $employee));

    expect($employee->fresh()->menu_eligible)->toBeTrue();

    $this->actingAs($employee->fresh())->get(route('intranet.dashboard'))
        ->assertOk()
        ->assertSee('intranet-menu-campaigns', false)
        ->assertSee($campaign->title)
        ->assertSee(route('menu.registration.show', $campaign->link_token))
        ->assertSee('Choisir mes plats');
    $this->actingAs($employee->fresh())->get(route('menu.registration.show', $campaign->link_token))->assertOk();
});

it('shows only published menus open for registration on the dashboard', function () {
    $open = createOpenMenuCampaign(['title' => 'Semaine ouverte']);
    $draft = createOpenMenuCampaign(['title' => 'Semaine brouillon', 'status' => 'draft', 'link_token' => str_repeat('d', 64)]);
    $closed = createOpenMenuCampaign(['title' => 'Semaine close', 'registration_closes_at' => now()->subHour(), 'link_token' => str_repeat('c', 64)]);
    $employee = User::factory()->create(['menu_eligible' => true]);

    $this->actingAs($employee)->get(route('intranet.dashboard'))
        ->assertOk()
        ->assertSee('Semaine ouverte')
        ->assertDontSee('Semaine brouillon')
        ->assertDontSee('Semaine close');
});

it('notifies designated employees when a menu week is published', function () {
    $manager = createMenuManager();
    $chooser = User::factory()->create(['menu_eligible' => true]);
    $other = User::factory()->create();
    $inactive = User::factory()->create(['menu_eligible' => true, 'actif' => false]);
    $days = collect(range(0, 4))->map(fn (int $offset) => [
        'menu_one' => 'Plat '.$offset, 'menu_two' => 'Autre '.$offset, 'dessert' => 'Fruit',
    ])->all();

    $this->actingAs($manager)->post(route('menu.manager.store'), [
        'week' => now()->startOfWeek()->addWeek()->format('o-\WW'),
        'status' => 'draft',
        'days' => $days,
    ])->assertRedirect(route('menu.manager.campaigns'));

    $campaign = MenuCampaign::firstOrFail();
    expect($chooser->notifications()->count())->toBe(0);

    $this->actingAs($manager)->post(route('menu.manager.publish', $campaign))->assertRedirect();

    expect($campaign->fresh()->status)->toBe('open')
        ->and($chooser->notifications()->count())->toBe(1)
        ->and($chooser->notifications()->first()->data['url'])->toBe(route('menu.registration.show', $campaign->link_token))
        ->and($other->notifications()->count())->toBe(0)
        ->and($inactive->notifications()->count())->toBe(0);

    $this->actingAs($manager)->post(route('menu.manager.publish', $campaign))->assertStatus(409);
    $this->actingAs($chooser)->post(route('menu.manager.publish', $campaign))->assertForbidden();
});

it('reminds only employees who have not chosen, once, the day before closure', function () {
    $campaign = createOpenMenuCampaign(['registration_closes_at' => now()->addHours(10)]);
    $later = createOpenMenuCampaign(['registration_closes_at' => now()->addDays(3), 'link_token' => str_repeat('l', 64)]);
    $pending = User::factory()->create(['menu_eligible' => true]);
    $done = User::factory()->create(['menu_eligible' => true]);
    MenuRegistration::create([
        'campaign_id' => $campaign->id, 'user_id' => $done->id, 'employee_name' => $done->name,
        'employee_identifier' => 'local|'.$done->id, 'department' => 'Finance',
    ]);

    $this->artisan('intranet:rappels-menus')->assertSuccessful();
    $this->artisan('intranet:rappels-menus')->assertSuccessful();

    expect($pending->notifications()->count())->toBe(1)
        ->and($pending->notifications()->first()->data['menu_campaign_id'])->toBe($campaign->id)
        ->and($done->notifications()->count())->toBe(0)
        ->and($campaign->fresh()->reminder_sent_at)->not->toBeNull()
        ->and($later->fresh()->reminder_sent_at)->toBeNull();
});

it('shows managers who among designated employees has chosen', function () {
    $campaign = createOpenMenuCampaign();
    $done = User::factory()->create(['menu_eligible' => true, 'name' => 'Awa Choisi']);
    User::factory()->create(['menu_eligible' => true, 'name' => 'Ibrahim Attente']);
    User::factory()->create(['name' => 'Paul Non Concerne']);
    MenuRegistration::create([
        'campaign_id' => $campaign->id, 'user_id' => $done->id, 'employee_name' => $done->name,
        'employee_identifier' => 'local|'.$done->id, 'department' => 'Finance',
    ]);

    $this->actingAs(createMenuManager())->get(route('menu.manager.tracking', $campaign))
        ->assertOk()
        ->assertSee('1 / 2')
        ->assertSeeInOrder(['Pas encore choisi', 'Ibrahim Attente', 'Choix enregistrés', 'Awa Choisi'])
        ->assertDontSee('Paul Non Concerne');

    $this->actingAs($done)->get(route('menu.manager.tracking', $campaign))->assertForbidden();
});

it('lets administrators filter and toggle menu employees from the user list', function () {
    $admin = User::factory()->superAdmin()->create();
    $employee = User::factory()->create(['name' => 'Salif Cantine']);
    User::factory()->create(['name' => 'Mariam Bureau']);

    $this->actingAs($admin)->patch(route('admin.users.menu.toggle', $employee))->assertRedirect();
    expect($employee->fresh()->menu_eligible)->toBeTrue();

    $this->actingAs($admin)->get(route('admin.users.index', ['menu' => 'yes']))
        ->assertOk()
        ->assertSee('Salif Cantine')
        ->assertDontSee('Mariam Bureau');

    $this->actingAs($admin)->patch(route('admin.users.menu.toggle', $employee));
    expect($employee->fresh()->menu_eligible)->toBeFalse();

    $this->actingAs($employee)->patch(route('admin.users.menu.toggle', $employee))->assertForbidden();
});

it('shows only the dish chosen by the employee for today', function () {
    $this->travelTo(now()->parse('2026-10-21 08:00'));
    $campaign = createOpenMenuCampaign();
    $today = $campaign->days()->whereDate('date', '2026-10-21')->firstOrFail();
    $employee = User::factory()->create(['menu_eligible' => true]);
    foreach ([[$employee, 2], [User::factory()->create(), 2], [User::factory()->create(), 1]] as [$person, $menu]) {
        $registration = MenuRegistration::create([
            'campaign_id' => $campaign->id, 'user_id' => $person->id, 'employee_name' => $person->name,
            'employee_identifier' => 'local|'.$person->id, 'department' => 'Finance',
        ]);
        $registration->choices()->create(['menu_day_id' => $today->id, 'selected_menu' => $menu]);
    }

    $this->actingAs($employee)->get(route('intranet.dashboard'))
        ->assertOk()
        ->assertSee('Mon plat du jour')
        ->assertSee('Menu deux du jour 3')
        ->assertDontSee('Récapitulatif restauration');

    $this->actingAs(createMenuManager())->get(route('intranet.dashboard'))
        ->assertOk()
        ->assertDontSee('intranet-menu-today', false)
        ->assertDontSee('Récapitulatif restauration');

    $this->travelTo(now()->parse('2026-10-25 08:00'));
    $this->actingAs($employee)->get(route('intranet.dashboard'))->assertOk()->assertDontSee('Mon plat du jour');
});

it('lets menu managers record choices for people without an account', function () {
    $campaign = createOpenMenuCampaign();
    $manager = createMenuManager();
    $days = $campaign->days()->get();

    $this->actingAs($manager)->post(route('menu.manager.guests.store'), [
        'name' => 'Moussa Sans Compte',
        'department' => 'Restauration',
    ])->assertRedirect();
    $guest = \App\Models\MenuGuest::firstOrFail();

    $this->get(route('menu.manager.tracking', $campaign))
        ->assertOk()
        ->assertSee('Moussa Sans Compte')
        ->assertSee('Saisir les choix');

    $this->get(route('menu.manager.guests.choices', [$campaign, $guest]))->assertOk();

    $this->post(route('menu.manager.guests.choices.store', [$campaign, $guest]), [
        'choices' => [$days[0]->id => '2', $days[2]->id => '1', $days[1]->id => ''],
    ])->assertRedirect(route('menu.manager.tracking', $campaign));

    $registration = MenuRegistration::where('employee_identifier', 'externe|'.$guest->id)->firstOrFail();
    expect($registration->user_id)->toBeNull()
        ->and($registration->employee_name)->toBe('Moussa Sans Compte')
        ->and($registration->department)->toBe('Restauration')
        ->and($registration->choices()->orderBy('menu_day_id')->pluck('selected_menu')->all())->toBe([2, 1]);

    $this->get(route('menu.manager.tracking', $campaign))->assertSee('Choix saisis');

    $this->post(route('menu.manager.guests.choices.store', [$campaign, $guest]), ['choices' => []])->assertRedirect();
    expect(MenuRegistration::count())->toBe(0);

    $employee = User::factory()->create(['menu_eligible' => true]);
    $this->actingAs($employee)->get(route('menu.manager.guests'))->assertForbidden();
    $this->actingAs($employee)->post(route('menu.manager.guests.choices.store', [$campaign, $guest]), [
        'choices' => [$days[0]->id => '1'],
    ])->assertForbidden();
});

it('hides inactive people without an account from tracking', function () {
    $campaign = createOpenMenuCampaign();
    $guest = \App\Models\MenuGuest::create(['name' => 'Ancien Prestataire', 'department' => 'Garage']);

    $this->actingAs(createMenuManager())
        ->put(route('menu.manager.guests.update', $guest), ['name' => 'Ancien Prestataire', 'department' => 'Garage'])
        ->assertRedirect();

    expect($guest->fresh()->active)->toBeFalse();
    $this->get(route('menu.manager.tracking', $campaign))->assertDontSee('Ancien Prestataire');
    $this->get(route('menu.manager.guests'))->assertSee('Ancien Prestataire')->assertSee('Inactif');
});

it('lets employees download their own menu choices as a PDF', function () {
    $campaign = createOpenMenuCampaign();
    $day = $campaign->days()->first();
    $employee = User::factory()->create(['menu_eligible' => true]);
    $other = User::factory()->create(['menu_eligible' => true]);

    $this->actingAs($employee)
        ->get(route('menu.registration.show', $campaign->link_token))
        ->assertDontSee('Télécharger mes choix');
    $this->get(route('menu.registration.download', $campaign->link_token))->assertNotFound();

    $this->post(route('menu.registration.store', $campaign->link_token), [
        'department' => 'Finances',
        'choices' => [$day->id => '1'],
    ])->assertRedirect();

    $this->get(route('menu.registration.show', $campaign->link_token))->assertSee('Télécharger mes choix');
    $response = $this->get(route('menu.registration.download', $campaign->link_token))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
    expect($response->headers->get('Content-Disposition'))->toContain('mes-menus-2026-10-19.pdf')
        ->and(substr($response->getContent(), 0, 4))->toBe('%PDF');

    $this->actingAs($other)->get(route('menu.registration.download', $campaign->link_token))->assertNotFound();
});

it('reopens and deletes closed menu weeks only', function () {
    $manager = createMenuManager();
    $open = createOpenMenuCampaign();
    $closed = createOpenMenuCampaign([
        'title' => 'Semaine fermée',
        'link_token' => str_repeat('f', 64),
        'status' => 'closed',
        'registration_closes_at' => now()->subDay(),
    ]);
    $closed->registrations()->create(['employee_name' => 'Awa', 'employee_identifier' => 'local|1', 'department' => 'RH']);

    $this->actingAs($manager)->post(route('menu.manager.reopen', $open))->assertStatus(409);
    $this->actingAs($manager)->delete(route('menu.manager.destroy', $open))->assertStatus(409);

    $this->actingAs($manager)->post(route('menu.manager.reopen', $closed))->assertRedirect();
    expect($closed->fresh())->status->toBe('open')->registration_closes_at->toBeNull()
        ->and(MenuCampaign::openForRegistration()->whereKey($closed->id)->exists())->toBeTrue();

    $closed->refresh()->update(['status' => 'closed']);
    $this->actingAs(User::factory()->create(['menu_eligible' => true]))->delete(route('menu.manager.destroy', $closed))->assertForbidden();
    $this->actingAs($manager)->delete(route('menu.manager.destroy', $closed))->assertRedirect(route('menu.manager.campaigns'));
    expect(MenuCampaign::find($closed->id))->toBeNull()
        ->and(MenuRegistration::count())->toBe(0);
});

it('paginates menu weeks ten per page', function () {
    foreach (range(1, 11) as $i) {
        MenuCampaign::create([
            'title' => 'Semaine numéro '.$i,
            'link_token' => str_pad((string) $i, 64, 'p'),
            'starts_on' => now()->subWeeks($i)->startOfWeek(),
            'ends_on' => now()->subWeeks($i)->startOfWeek()->addDays(4),
            'status' => 'closed',
        ]);
    }

    $this->actingAs(createMenuManager())->get(route('menu.manager.campaigns'))
        ->assertOk()
        ->assertSee('Semaine numéro 10')
        ->assertDontSee('Semaine numéro 11')
        ->assertSee('page=2', false);
});

it('reminds one person who has not chosen and warns one with days left without a dish', function () {
    \Illuminate\Support\Facades\Notification::fake();
    $campaign = createOpenMenuCampaign();
    $days = $campaign->days()->orderBy('date')->get();
    $manager = createMenuManager();
    $pending = User::factory()->create(['menu_eligible' => true, 'name' => 'Awa Attente']);
    $partial = User::factory()->create(['menu_eligible' => true, 'name' => 'Ali Partiel']);
    $complete = User::factory()->create(['menu_eligible' => true, 'name' => 'Ines Complet']);

    $registration = $campaign->registrations()->create(['user_id' => $partial->id, 'employee_name' => $partial->name, 'employee_identifier' => 'local|'.$partial->id, 'department' => 'RH']);
    $registration->choices()->create(['menu_day_id' => $days[0]->id, 'selected_menu' => 1]);
    $full = $campaign->registrations()->create(['user_id' => $complete->id, 'employee_name' => $complete->name, 'employee_identifier' => 'local|'.$complete->id, 'department' => 'RH']);
    foreach ($days as $day) {
        $full->choices()->create(['menu_day_id' => $day->id, 'selected_menu' => 2]);
    }

    $this->actingAs($manager)->get(route('menu.manager.tracking', $campaign))
        ->assertOk()
        ->assertSee('Rappeler')
        ->assertSee('Avertir les choix incomplets (1 personne)')
        ->assertSee('Sans plat : '.$days[1]->date->locale('fr')->translatedFormat('l j F'));

    $this->post(route('menu.manager.reminder.one', [$campaign, $pending]))->assertRedirect()->assertSessionHas('success', 'Rappel envoyé à Awa Attente.');
    \Illuminate\Support\Facades\Notification::assertSentTo($pending, \App\Notifications\MenuCampaignNotification::class);

    $this->post(route('menu.manager.reminder.one', [$campaign, $partial]))->assertRedirect();
    \Illuminate\Support\Facades\Notification::assertSentTo($partial, \App\Notifications\MenuChoicesIncomplete::class,
        fn ($n) => str_contains($n->toArray($partial)['message'], $days[4]->date->locale('fr')->translatedFormat('l j F')));

    $this->post(route('menu.manager.reminder.one', [$campaign, $complete]))->assertStatus(409);

    $this->post(route('menu.manager.warn-incomplete', $campaign))->assertSessionHas('success', 'Avertissement envoyé à 1 personne(s) ayant des jours sans plat.');
    \Illuminate\Support\Facades\Notification::assertNotSentTo($complete, \App\Notifications\MenuChoicesIncomplete::class);

    $this->actingAs($pending)->post(route('menu.manager.reminder.one', [$campaign, $partial]))->assertForbidden();
});

it('always offers the Zone du bois site in the department list', function () {
    $campaign = createOpenMenuCampaign();
    $employee = User::factory()->create(['menu_eligible' => true, 'guid' => 'employee-site-guid', 'domain' => 'default']);

    $this->actingAs($employee)->withSession(['auth_provider' => 'active_directory'])
        ->get(route('menu.registration.show', $campaign->link_token))
        ->assertOk()
        ->assertSee('<option value="Zone du bois"', false);
});

it('offers a fixed department list and merges spelling variants', function () {
    \App\Models\Department::factory()->create(['name' => 'Administration & Finances', 'is_active' => true]);
    $campaign = createOpenMenuCampaign();
    $campaign->registrations()->create(['employee_name' => 'Awa', 'employee_identifier' => 'local|1', 'department' => 'Zone du bois']);
    $campaign->registrations()->create(['employee_name' => 'Ali', 'employee_identifier' => 'local|2', 'department' => 'Zone du bois']);
    $campaign->registrations()->create(['employee_name' => 'Ina', 'employee_identifier' => 'local|3', 'department' => 'ZONE DU BOIS']);
    $employee = User::factory()->create(['menu_eligible' => true, 'guid' => 'employee-dep-guid', 'domain' => 'default']);
    $day = $campaign->days()->firstOrFail();

    $page = $this->actingAs($employee)->withSession(['auth_provider' => 'active_directory'])
        ->get(route('menu.registration.show', $campaign->link_token))
        ->assertOk()
        ->assertSee('<option value="Administration &amp; Finances"', false)
        ->assertSee('<option value="Zone du bois"', false)
        ->assertSee('Autre (préciser)');
    expect(substr_count($page->getContent(), 'ZONE DU BOIS'))->toBe(0);

    $this->post(route('menu.registration.store', $campaign->link_token), [
        'department' => \App\Services\Menu\MenuDepartments::OTHER,
        'department_other' => '  zone   du Bois ',
        'choices' => [$day->id => '1'],
    ])->assertSessionHasNoErrors();
    expect(MenuRegistration::where('employee_identifier', 'default|employee-dep-guid')->value('department'))->toBe('Zone du bois');

    $this->post(route('menu.registration.store', $campaign->link_token), [
        'department' => \App\Services\Menu\MenuDepartments::OTHER,
        'department_other' => '',
        'choices' => [$day->id => '1'],
    ])->assertSessionHasErrors(['department_other' => 'Précisez votre département.']);

    $this->post(route('menu.registration.store', $campaign->link_token), [
        'department' => 'administration & finances',
        'choices' => [$day->id => '1'],
    ])->assertSessionHasNoErrors();
    expect(MenuRegistration::where('employee_identifier', 'default|employee-dep-guid')->value('department'))->toBe('Administration & Finances');
});

it('lets managers correct an open week and delete a draft', function () {
    $manager = createMenuManager();
    $open = createOpenMenuCampaign();
    $draft = createOpenMenuCampaign(['status' => 'draft', 'link_token' => str_repeat('d', 64)]);
    $days = collect(range(0, 4))->map(fn (int $i) => ['menu_one' => 'Riz gras '.$i, 'menu_two' => 'Attiéké '.$i, 'dessert' => 'Banane '.$i])->all();

    $this->actingAs($manager)->get(route('menu.manager.edit', $open))->assertOk()->assertSee('Menu un du jour 1');
    $this->actingAs($manager)->put(route('menu.manager.update', $open), ['days' => $days])
        ->assertRedirect(route('menu.manager.campaigns'));
    expect($open->days()->orderBy('date')->first())->menu_one->toBe('Riz gras 0')->dessert->toBe('Banane 0')
        ->and($open->days()->orderBy('date')->get()->last()->menu_two)->toBe('Attiéké 4')
        ->and($open->fresh()->starts_on->toDateString())->toBe('2026-10-19');

    $this->actingAs(User::factory()->create(['menu_eligible' => true]))->put(route('menu.manager.update', $open), ['days' => $days])->assertForbidden();

    $open->update(['status' => 'closed']);
    $this->actingAs($manager)->get(route('menu.manager.edit', $open))->assertStatus(409);

    $this->actingAs($manager)->delete(route('menu.manager.destroy', $draft))->assertRedirect(route('menu.manager.campaigns'));
    expect(MenuCampaign::find($draft->id))->toBeNull();
});

it('reminds on the Friday before a week without closing date, even after an older manual reminder', function () {
    $this->travelTo(now()->parse('2026-10-16 11:00'));
    $campaign = createOpenMenuCampaign(['reminder_sent_at' => now()->parse('2026-10-13 09:00')]);
    $pending = User::factory()->create(['menu_eligible' => true]);

    $this->artisan('intranet:rappels-menus')->assertSuccessful();
    $this->artisan('intranet:rappels-menus')->assertSuccessful();

    expect($pending->notifications()->count())->toBe(1)
        ->and($campaign->fresh()->reminder_sent_at->toDateString())->toBe('2026-10-16');
});

it('skips the automatic reminder when the manager reminded the day before', function () {
    $this->travelTo(now()->parse('2026-10-16 11:00'));
    createOpenMenuCampaign(['reminder_sent_at' => now()->parse('2026-10-15 16:00')]);
    $pending = User::factory()->create(['menu_eligible' => true]);

    $this->artisan('intranet:rappels-menus')->assertSuccessful();

    expect($pending->notifications()->count())->toBe(0);
});

it('shows the chosen dishes and desserts once registrations are closed', function () {
    $campaign = createOpenMenuCampaign(['status' => 'closed']);
    $employee = User::factory()->create(['menu_eligible' => true]);
    $registration = $campaign->registrations()->create([
        'user_id' => $employee->id, 'employee_name' => $employee->name,
        'employee_identifier' => 'local|'.$employee->id, 'department' => 'RH',
    ]);
    $registration->choices()->create(['menu_day_id' => $campaign->days()->orderBy('date')->first()->id, 'selected_menu' => 2]);

    $this->actingAs($employee)->get(route('menu.registration.show', $campaign->link_token))
        ->assertOk()
        ->assertSee('Menu 2 : Menu deux du jour 1')
        ->assertSee('Dessert : Fruit du jour 1')
        ->assertSee('Pas de repas');
});
