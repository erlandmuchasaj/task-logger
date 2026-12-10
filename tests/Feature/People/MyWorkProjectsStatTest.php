<?php

declare(strict_types=1);

use App\Domain\Clients\Enums\ProjectStatus;
use App\Domain\Clients\Models\Customer;
use App\Domain\Clients\Models\Project;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Permissions;
use App\Domain\Work\Support\LogChoices;
use App\Domain\Work\Support\MyWorkSummary;
use App\Filament\Widgets\MyWorkStats;
use Livewire\Livewire;

/** The "Projects to log to" figure as the widget builds it, or null when the widget leaves it out. */
function myWorkProjectsStat(): ?int
{
    $widget = Livewire::test(MyWorkStats::class)->instance();
    $stats = (fn (): array => $this->getStats())->call($widget);

    foreach ($stats as $stat) {
        if ($stat->getLabel() === 'Projects to log to') {
            return $stat->getValue();
        }
    }

    return null;
}

it('D-97 the stats count the projects I can log to directly, as the log form lists them', function (): void {
    $me = userWithRole(RoleName::Employee);
    $colleague = User::factory()->withRole(RoleName::Employee)->create();
    $direct = fn (array $overrides = []): Project => Project::factory()->create(['can_log_directly_to_project' => true, ...$overrides]);

    $mine = [$direct(), $direct(['status' => ProjectStatus::OnHold])];
    $closed = [$direct(['status' => ProjectStatus::Completed]), $direct(['status' => ProjectStatus::Cancelled])];
    $notMine = [
        Project::factory()->create(),
        $direct(),
        $direct(['customer_id' => Customer::factory()->inactive()]),
    ];

    foreach ([...$mine, ...$closed, $notMine[0], $notMine[2]] as $project) {
        $project->memberships()->create(['user_id' => $me->id]);
    }

    $notMine[1]->memberships()->create(['user_id' => $colleague->id]);

    $this->actingAs($me);

    expect(MyWorkSummary::directProjects($me))->toBe(2)
        ->and(array_keys(LogChoices::directProjectOptions($me)))->toEqualCanonicalizing(array_map(fn (Project $project): int => $project->id, $mine))
        ->and(myWorkProjectsStat())->toBe(2);
})->group('D-97', 'BR-03');

it('D-97 the project of a log being edited stays in the list when it has since been completed', function (): void {
    $me = userWithRole(RoleName::Employee);
    $completed = Project::factory()->create(['can_log_directly_to_project' => true, 'status' => ProjectStatus::Completed]);
    $completed->memberships()->create(['user_id' => $me->id]);

    expect(LogChoices::directProjectOptions($me))->toBe([])
        ->and(array_keys(LogChoices::directProjectOptions($me, $completed->id)))->toBe([$completed->id]);
})->group('D-97', 'BR-03');

it('D-97 a person with no projects to log to sees zero', function (): void {
    $me = userWithRole(RoleName::Employee);
    $this->actingAs($me);

    expect(MyWorkSummary::directProjects($me))->toBe(0);

    expect(myWorkProjectsStat())->toBe(0);
})->group('D-97');

it('D-97 someone who may only view their tasks gets the widget with just the tasks and projects stats', function (): void {
    $viewer = User::factory()->create();
    $viewer->givePermissionTo(Permissions::TASKS_VIEW_OWN);
    $this->actingAs($viewer->fresh());

    expect(MyWorkStats::canView())->toBeTrue()
        ->and(myWorkProjectsStat())->toBe(0);

    Livewire::test(MyWorkStats::class)
        ->assertSee('Active tasks')
        ->assertDontSee('Hours this month');
})->group('D-97');

it('D-97 the projects stat follows the tasks permission, not the logging ones', function (): void {
    $viewer = User::factory()->create();
    $viewer->givePermissionTo(Permissions::LOGS_VIEW_OWN, Permissions::LOGS_CREATE_OWN);
    $this->actingAs($viewer->fresh());

    Livewire::test(MyWorkStats::class)
        ->assertSee('Hours this month')
        ->assertDontSee('Projects to log to');
})->group('D-97');
