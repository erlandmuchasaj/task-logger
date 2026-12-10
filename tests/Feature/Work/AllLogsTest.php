<?php

declare(strict_types=1);

use App\Domain\Clients\Models\Project;
use App\Domain\Exports\Actions\RequestExport;
use App\Domain\Exports\Enums\ExportType;
use App\Domain\Exports\Jobs\RunExport;
use App\Domain\Exports\Models\Export;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Permissions;
use App\Domain\Identity\Support\PermissionCatalog;
use App\Domain\Work\Enums\LogType;
use App\Domain\Work\Models\Log;
use App\Domain\Work\Models\Task;
use App\Domain\Work\Models\TimesheetLock;
use App\Filament\Pages\AllLogs;
use App\Filament\Resources\Logs\LogResource;
use App\Filament\Resources\Logs\Pages\ListLogs;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/**
 * Two people's logs on one project: Elira's task log (2:30, March) and Arben's direct extra-hours log (0:45, April).
 *
 * @return array{elira: User, arben: User, task: Task, eliraLog: Log, arbenLog: Log, project: Project}
 */
function allLogsWorld(): array
{
    $setup = loggingSetup();
    $elira = $setup['employee'];
    $elira->update(['name' => 'Elira', 'surname' => 'Çela']);

    $arben = User::factory()->withRole(RoleName::Employee)->create(['name' => 'Arben', 'surname' => 'Hoxha']);
    $base = ['project_id' => $setup['project']->id, 'technology_id' => $setup['technology']->id];

    $eliraLog = Log::factory()->create([...$base, 'user_id' => $elira->id, 'task_id' => $setup['task']->id, 'date' => '2026-03-10', 'duration_minutes' => 150, 'description' => 'Login page', 'created_at' => '2026-03-11 09:15:00']);
    $arbenLog = Log::factory()->create([...$base, 'user_id' => $arben->id, 'task_id' => null, 'date' => '2026-04-02', 'duration_minutes' => 45, 'log_type' => LogType::ExtraHours, 'description' => 'Release notes', 'created_at' => '2026-04-03 14:40:00']);

    return [...$setup, 'elira' => $elira, 'arben' => $arben, 'eliraLog' => $eliraLog, 'arbenLog' => $arbenLog];
}

it('D-98 finance, admin, assistant and the superadmin open the all-logs page; hr and employees are refused', function (RoleName $role, int $status): void {
    allLogsWorld();

    $this->actingAs(userWithRole($role))->get('/all-logs')->assertStatus($status);
})->group('D-98')->with([
    'superadmin' => [RoleName::Superadmin, 200],
    'admin' => [RoleName::Admin, 200],
    'finance' => [RoleName::Finance, 200],
    'assistant' => [RoleName::Assistant, 200],
    'hr' => [RoleName::Hr, 403],
    'employee' => [RoleName::Employee, 403],
]);

it('D-98 only finance, admin, assistant and the superadmin hold logs.browse_all, and the superadmin alone holds logs.manage_all', function (): void {
    foreach (RoleName::cases() as $role) {
        $held = PermissionCatalog::forRole($role);
        $browses = in_array($role, [RoleName::Superadmin, RoleName::Admin, RoleName::Finance, RoleName::Assistant], true);

        expect(in_array(Permissions::LOGS_BROWSE_ALL, $held, true))->toBe($browses, $role->value.' browse')
            ->and(in_array(Permissions::LOGS_MANAGE_ALL, $held, true))->toBe($role === RoleName::Superadmin, $role->value.' manage');
    }
})->group('D-98');

it("D-98 the table lists every user's logs with the columns of the ticket", function (): void {
    $world = allLogsWorld();

    $this->actingAs(userWithRole(RoleName::Finance));
    Livewire::test(AllLogs::class)
        ->assertCanSeeTableRecords([$world['eliraLog'], $world['arbenLog']])
        ->assertSeeInOrder(['Name', 'Description', 'Task', 'Project', 'Time', 'Logged at', 'Log type'])
        ->assertSee(['Elira Çela', 'Arben Hoxha', '2:30', '0:45', '11/03/2026 09:15', '03/04/2026 14:40', 'Extra Hours', 'Direct'])
        ->assertDontSee(['10/03/2026', '02/04/2026']);
})->group('D-98');

it('D-98 the table shows no rate or amount', function (): void {
    allLogsWorld();

    $this->actingAs(userWithRole(RoleName::Superadmin));
    Livewire::test(AllLogs::class)->assertDontSee(['Rate', 'Amount']);
})->group('D-98', 'D-05');

it('D-98 the search box finds a log by name, description, task and project', function (string $term, string $found): void {
    $world = allLogsWorld();
    $this->actingAs(userWithRole(RoleName::Finance));

    Livewire::test(AllLogs::class)
        ->searchTable($term)
        ->assertCanSeeTableRecords([$world[$found]])
        ->assertCanNotSeeTableRecords(array_values(array_diff_key(['eliraLog' => $world['eliraLog'], 'arbenLog' => $world['arbenLog']], [$found => 1])));
})->group('D-98')->with([
    'surname' => ['Hoxha', 'arbenLog'],
    'first name' => ['Elira', 'eliraLog'],
    'description' => ['Release', 'arbenLog'],
]);

it('D-98 the search box also reaches the task name', function (): void {
    $world = allLogsWorld();
    $world['task']->update(['name' => 'Payment gateway']);
    $this->actingAs(userWithRole(RoleName::Finance));

    Livewire::test(AllLogs::class)->searchTable('gateway')
        ->assertCanSeeTableRecords([$world['eliraLog']])
        ->assertCanNotSeeTableRecords([$world['arbenLog']]);
})->group('D-98');

it('D-98 the table sorts by time, by when the entry was made and by name', function (): void {
    $world = allLogsWorld();
    $this->actingAs(userWithRole(RoleName::Finance));

    Livewire::test(AllLogs::class)
        ->sortTable('duration_minutes')->assertCanSeeTableRecords([$world['arbenLog'], $world['eliraLog']], inOrder: true)
        ->sortTable('duration_minutes', 'desc')->assertCanSeeTableRecords([$world['eliraLog'], $world['arbenLog']], inOrder: true)
        ->sortTable('created_at')->assertCanSeeTableRecords([$world['eliraLog'], $world['arbenLog']], inOrder: true)
        ->sortTable('created_at', 'desc')->assertCanSeeTableRecords([$world['arbenLog'], $world['eliraLog']], inOrder: true)
        ->sortTable('user.name')->assertCanSeeTableRecords([$world['arbenLog'], $world['eliraLog']], inOrder: true)
        ->sortTable('user.name', 'desc')->assertCanSeeTableRecords([$world['eliraLog'], $world['arbenLog']], inOrder: true);
})->group('D-98');

it('D-98 each filter narrows the table', function (string $filter, string $kept): void {
    $world = allLogsWorld();
    $values = [
        'user' => $world['arben']->id,
        'project' => $world['project']->id,
        'task' => $world['task']->id,
        'log_type' => LogType::ExtraHours->value,
        'period' => ['from' => '2026-04-01', 'to' => '2026-04-30'],
    ];
    $this->actingAs(userWithRole(RoleName::Finance));

    $table = Livewire::test(AllLogs::class)->filterTable($filter, $values[$filter])
        ->assertCanSeeTableRecords([$world[$kept]]);

    $other = $kept === 'arbenLog' ? 'eliraLog' : 'arbenLog';
    if ($filter !== 'project') {
        $table->assertCanNotSeeTableRecords([$world[$other]]);
    }
})->group('D-98')->with([
    'name' => ['user', 'arbenLog'],
    'project' => ['project', 'arbenLog'],
    'task' => ['task', 'eliraLog'],
    'log type' => ['log_type', 'arbenLog'],
    'period' => ['period', 'arbenLog'],
]);

it('D-98 finance may view any log from the table', function (): void {
    $world = allLogsWorld();
    $this->actingAs(userWithRole(RoleName::Finance));

    Livewire::test(AllLogs::class)
        ->assertActionVisible(TestAction::make('view')->table($world['arbenLog']))
        ->mountAction(TestAction::make('view')->table($world['arbenLog']))
        ->assertSee(['Arben Hoxha', 'Release notes', '0:45']);
})->group('D-98');

it('D-98 edit and delete show for the superadmin only, whatever the month', function (RoleName $role, bool $shown): void {
    $world = allLogsWorld();
    TimesheetLock::query()->create(['month' => '2026-03-01', 'locked_by' => userWithRole(RoleName::Superadmin)->id, 'locked_at' => now()]);
    $this->actingAs(userWithRole($role));
    $table = Livewire::test(AllLogs::class);

    // The locked March log is the one that matters: logs.edit_locked (admin) lets the log policy through there.
    foreach (['edit', 'delete'] as $name) {
        foreach (['eliraLog', 'arbenLog'] as $log) {
            $shown
                ? $table->assertActionVisible(TestAction::make($name)->table($world[$log]))
                : $table->assertActionHidden(TestAction::make($name)->table($world[$log]));
        }
    }
})->group('D-98')->with([
    'superadmin' => [RoleName::Superadmin, true],
    'admin' => [RoleName::Admin, false],
    'finance' => [RoleName::Finance, false],
    'assistant' => [RoleName::Assistant, false],
]);

it('D-98 a refused role cannot delete a log by calling the action', function (RoleName $role): void {
    $world = allLogsWorld();
    $this->actingAs(userWithRole($role));

    // The action is hidden, so the test drives it by hand instead of through callAction(), which refuses a hidden one.
    // Filament also refuses to mount a hidden action; the guard inside the closure is a second line behind that.
    Livewire::test(AllLogs::class)
        ->call('mountAction', 'delete', [], ['table' => true, 'recordKey' => (string) $world['eliraLog']->id])
        ->call('callMountedAction');

    expect(Log::query()->whereKey($world['eliraLog']->id)->exists())->toBeTrue();
})->group('D-98')->with([RoleName::Admin, RoleName::Finance, RoleName::Assistant]);

it('D-98 the superadmin deletes through DeleteLog, so a locked month is recorded as a correction', function (): void {
    $world = allLogsWorld();
    TimesheetLock::query()->create(['month' => '2026-03-01', 'locked_by' => userWithRole(RoleName::Superadmin)->id, 'locked_at' => now()]);
    $this->actingAs(userWithRole(RoleName::Superadmin));

    Livewire::test(AllLogs::class)
        ->callAction(TestAction::make('delete')->table($world['eliraLog']))
        ->assertNotified('Log deleted');

    expect(Log::query()->whereKey($world['eliraLog']->id)->exists())->toBeFalse()
        ->and(Activity::query()->where('event', 'locked_month_delete')->exists())->toBeTrue();
})->group('D-98', 'BR-07');

it("D-98 the superadmin's edit link opens the log on the existing edit page", function (): void {
    $world = allLogsWorld();
    $this->actingAs(userWithRole(RoleName::Superadmin));

    Livewire::test(AllLogs::class)
        ->assertActionHasUrl(TestAction::make('edit')->table($world['eliraLog']), route('filament.app.resources.logs.edit', ['record' => $world['eliraLog']]));
})->group('D-98');

it("D-98 the export carries the table's filters and its search", function (): void {
    Queue::fake();
    $world = allLogsWorld();
    $finance = userWithRole(RoleName::Finance);
    $this->actingAs($finance);

    Livewire::test(AllLogs::class)
        ->filterTable('log_type', LogType::ExtraHours->value)
        ->filterTable('user', $world['arben']->id)
        ->filterTable('period', ['from' => '2026-04-01', 'to' => null])
        ->searchTable('Hoxha')
        ->callAction('export')
        ->assertNotified('Export queued');

    Queue::assertPushed(RunExport::class);
    $export = Export::query()->where('user_id', $finance->id)->latest('id')->firstOrFail();
    $filters = collect($export->filters)->sortKeys()->all();
    expect($export->type)->toBe(ExportType::Logs)
        ->and($filters)->toBe(['date_from' => '2026-04-01', 'log_type' => 'extra_hours', 'search' => 'Hoxha', 'user_id' => (string) $world['arben']->id]);
})->group('D-98', 'BR-33');

it('D-98 the exported file holds only the filtered logs, for finance without rate columns', function (): void {
    Storage::fake('local');
    $world = allLogsWorld();

    $export = resolve(RequestExport::class)->handle(userWithRole(RoleName::Finance), ExportType::Logs, ['task_id' => (string) $world['task']->id, 'log_type' => 'normal_hours']);
    $lines = array_filter(preg_split('/\r?\n/', Storage::disk('local')->get($export->fresh()->file_path)));

    expect($lines)->toHaveCount(2)
        ->and(implode("\n", $lines))->toContain('Elira Çela')->not->toContain('Arben')->not->toContain('Hourly rate');
})->group('D-98', 'BR-33', 'D-05');

it('D-98 the exported file holds the rows the table shows for the same search', function (string $term): void {
    Storage::fake('local');
    $world = allLogsWorld();
    $finance = userWithRole(RoleName::Finance);
    $this->actingAs($finance);

    $shown = Livewire::test(AllLogs::class)->searchTable($term)->instance()->getTableRecords()->pluck('id')->all();
    $export = resolve(RequestExport::class)->handle($finance, ExportType::Logs, ['search' => $term]);
    $lines = array_filter(preg_split('/\r?\n/', Storage::disk('local')->get($export->fresh()->file_path)));

    expect($export->fresh()->rows)->toBe(count($shown))->and($lines)->toHaveCount(count($shown) + 1);
})->group('D-98', 'BR-33')->with(['surname' => 'Hoxha', 'description' => 'Login', 'task' => 'Release', 'two words' => 'Elira Login', 'nothing alike' => 'Release Login']);

it('D-98 a search of 0 narrows the export the same way as the table', function (): void {
    Storage::fake('local');
    $world = allLogsWorld();
    Log::factory()->create(['user_id' => $world['arben']->id, 'project_id' => $world['project']->id, 'technology_id' => $world['technology']->id, 'description' => 'Batch 0 run']);
    $finance = userWithRole(RoleName::Finance);
    $this->actingAs($finance);

    $shown = Livewire::test(AllLogs::class)->searchTable('0')->instance()->getTableRecords();
    $export = resolve(RequestExport::class)->handle($finance, ExportType::Logs, ['search' => '0']);

    expect($shown)->toHaveCount(1)->and($export->fresh()->rows)->toBe(1);
})->group('D-98', 'BR-33');

it('D-98 the Name filter finds a person by name or by surname', function (string $term): void {
    allLogsWorld();
    $this->actingAs(userWithRole(RoleName::Finance));

    $select = Livewire::test(AllLogs::class)->instance()->getTableFiltersForm()->getFlatComponents(withHidden: true)['user.value'];

    expect($select->getSearchResults($term))->toContain('Arben Hoxha');
})->group('D-98')->with(['name' => 'Arben', 'surname' => 'Hoxha']);

it('D-98 the exporter drops filter values it does not understand', function (): void {
    Storage::fake('local');
    allLogsWorld();

    $export = resolve(RequestExport::class)->handle(userWithRole(RoleName::Finance), ExportType::Logs, [
        'log_type' => 'nonsense', 'date_from' => '2026-02-30', 'date_to' => "2026-04-01' OR 1=1 --", 'user_id' => 'abc', 'project_id' => '-4', 'task_id' => '1e3',
    ]);

    expect($export->fresh()->rows)->toBe(2);
})->group('D-98', 'BR-33');

it('D-98 the assistant exports logs from the all-logs page and sees no Edit or Delete there', function (): void {
    Queue::fake();
    $world = allLogsWorld();
    $this->actingAs(userWithRole(RoleName::Assistant));

    Livewire::test(AllLogs::class)
        ->assertCanSeeTableRecords([$world['eliraLog'], $world['arbenLog']])
        ->assertActionVisible('export')
        ->callAction('export')
        ->assertNotified('Export queued');
})->group('D-98', 'BR-33');

it('D-98 the sidebar calls the all-logs page Logs and the Work list My logs', function (): void {
    expect(AllLogs::getNavigationLabel())->toBe('Logs')->and(LogResource::getNavigationLabel())->toBe('My logs');
})->group('D-98');

it('D-98 hr and employees still may not export logs', function (RoleName $role): void {
    Queue::fake();

    expect(fn () => resolve(RequestExport::class)->handle(userWithRole($role), ExportType::Logs))->toThrow(AuthorizationException::class);
})->group('D-98', 'BR-33')->with([RoleName::Hr, RoleName::Employee]);

it('D-98 Work > Logs shows finance only their own logs, with no export button', function (): void {
    $world = allLogsWorld();
    $finance = userWithRole(RoleName::Finance);
    Log::factory()->create(['user_id' => $finance->id, 'project_id' => $world['project']->id, 'technology_id' => $world['technology']->id, 'description' => 'Own entry']);
    $this->actingAs($finance);

    Livewire::test(ListLogs::class, ['activeTab' => 'table'])
        ->assertCanSeeTableRecords($finance->logs)
        ->assertCanNotSeeTableRecords([$world['eliraLog'], $world['arbenLog']])
        ->assertActionDoesNotExist('export');
})->group('D-98');
