<?php

declare(strict_types=1);

use App\Domain\Identity\Enums\EmploymentType;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use App\Domain\People\Actions\CreateEmployee;
use App\Domain\People\Actions\UpdateEmployee;
use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Resources\Employees\Pages\CreateEmployee as CreateEmployeePage;
use App\Filament\Resources\Employees\Pages\EditEmployee;
use App\Filament\Resources\Employees\Pages\ListEmployees;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(fn () => Notification::fake());

function partTimeData(User $user, array $overrides = []): array
{
    return array_merge([
        'name' => $user->name, 'surname' => $user->surname, 'email' => $user->email,
        'role' => RoleName::Employee, 'countryId' => $user->country_id,
        'departmentId' => $user->department_id, 'position' => $user->position,
        'managerId' => $user->manager_id ?? userWithRole(RoleName::Admin)->id,
        'employmentType' => $user->employment_type, 'startDate' => $user->start_date,
    ], $overrides);
}

it('D-99 creates a part-time employee with a daily working time', function (): void {
    $employee = resolve(CreateEmployee::class)->handle(
        userWithRole(RoleName::Superadmin),
        employeeData(['employmentType' => EmploymentType::PartTime, 'dailyWorkingMinutes' => 240]),
    );

    expect($employee->daily_working_minutes)->toBe(240)
        ->and($employee->expectedDailyMinutes())->toBe(240);
})->group('D-99');

it('D-99 refuses a part-time employee without a daily working time or with one outside the list', function (?int $minutes, string $message): void {
    $actor = userWithRole(RoleName::Superadmin);

    expect(fn () => resolve(CreateEmployee::class)->handle($actor, employeeData([
        'employmentType' => EmploymentType::PartTime, 'dailyWorkingMinutes' => $minutes,
    ])))->toThrow(ValidationException::class, $message);

    expect(User::query()->where('email', 'jane.doe@example.test')->exists())->toBeFalse();
})->group('D-99')->with([
    'none' => [null, 'Choose the daily working time of a part-time employee.'],
    'a full day' => [480, 'Choose one of the listed daily working times.'],
    'not a whole hour' => [90, 'Choose one of the listed daily working times.'],
    'zero' => [0, 'Choose one of the listed daily working times.'],
]);

it('D-99 the list of choices is the one in config', function (): void {
    config(['task-logger.working_time.part_time_daily_minutes' => [120, 240]]);
    $actor = userWithRole(RoleName::Superadmin);

    expect(fn () => resolve(CreateEmployee::class)->handle($actor, employeeData([
        'employmentType' => EmploymentType::PartTime, 'dailyWorkingMinutes' => 360,
    ])))->toThrow(ValidationException::class, 'listed daily working times');

    $employee = resolve(CreateEmployee::class)->handle($actor, employeeData([
        'employmentType' => EmploymentType::PartTime, 'dailyWorkingMinutes' => 120,
    ]));

    expect($employee->daily_working_minutes)->toBe(120);
})->group('D-99');

it('D-99 a person who is not part-time is expected to log the 8-hour default, and stores no value', function (EmploymentType $type): void {
    $employee = resolve(CreateEmployee::class)->handle(
        userWithRole(RoleName::Superadmin),
        employeeData(['employmentType' => $type, 'dailyWorkingMinutes' => 240]),
    );

    expect($employee->daily_working_minutes)->toBeNull()
        ->and($employee->expectedDailyMinutes())->toBe(480);
})->group('D-99')->with([EmploymentType::FullTime, EmploymentType::Contractor, EmploymentType::Freelance, EmploymentType::Intern]);

it('D-99 the default is the config value, and an existing part-time person with none on record reads as the default', function (): void {
    $existing = User::factory()->create(['employment_type' => EmploymentType::PartTime]);

    expect($existing->expectedDailyMinutes())->toBe(480);

    config(['task-logger.working_time.default_daily_minutes' => 420]);

    expect($existing->expectedDailyMinutes())->toBe(420);
})->group('D-99');

it('D-99 changing a part-time employee to another type clears the daily working time', function (): void {
    $actor = userWithRole(RoleName::Superadmin);
    $employee = User::factory()->partTime(240)->create(['manager_id' => userWithRole(RoleName::Admin)->id]);

    resolve(UpdateEmployee::class)->handle($actor, $employee, employeeData(partTimeData($employee, [
        'employmentType' => EmploymentType::FullTime, 'dailyWorkingMinutes' => 240,
    ])));

    expect($employee->fresh()->daily_working_minutes)->toBeNull()
        ->and($employee->fresh()->expectedDailyMinutes())->toBe(480);
})->group('D-99');

it('D-99 updating to part-time needs a listed daily working time, and changing it is audited with the actor', function (): void {
    $actor = userWithRole(RoleName::Superadmin);
    $employee = User::factory()->create(['employment_type' => EmploymentType::FullTime, 'manager_id' => userWithRole(RoleName::Admin)->id]);

    expect(fn () => resolve(UpdateEmployee::class)->handle($actor, $employee, employeeData(partTimeData($employee, [
        'employmentType' => EmploymentType::PartTime,
    ]))))->toThrow(ValidationException::class, 'Choose the daily working time');

    Activity::query()->delete();
    resolve(UpdateEmployee::class)->handle($actor, $employee, employeeData(partTimeData($employee, [
        'employmentType' => EmploymentType::PartTime, 'dailyWorkingMinutes' => 360,
    ])));

    $updated = Activity::query()->where('event', 'updated')->where('subject_id', $employee->id)->sole();

    expect($employee->fresh()->daily_working_minutes)->toBe(360)
        ->and($updated->causer_id)->toBe($actor->id)
        ->and($updated->attribute_changes['attributes'])->toHaveKey('daily_working_minutes', 360);
})->group('D-99', 'BR-32');

it('D-99 an existing part-time person with no value on record can be edited for another field', function (): void {
    $actor = userWithRole(RoleName::Superadmin);
    $employee = User::factory()->create(['employment_type' => EmploymentType::PartTime, 'manager_id' => userWithRole(RoleName::Admin)->id]);

    resolve(UpdateEmployee::class)->handle($actor, $employee, employeeData(partTimeData($employee, ['position' => 'Lead'])));

    expect($employee->fresh())->position->toBe('Lead')->daily_working_minutes->toBeNull();

    expect(fn () => resolve(UpdateEmployee::class)->handle($actor, $employee, employeeData(partTimeData($employee, ['dailyWorkingMinutes' => 90]))))
        ->toThrow(ValidationException::class, 'Choose one of the listed daily working times.');
})->group('D-99');

it('D-99 a stored value that left the config list stays until it is changed to a listed one', function (): void {
    config()->set('task-logger.working_time.part_time_daily_minutes', [120, 240, 360]);
    $actor = userWithRole(RoleName::Superadmin);
    $employee = User::factory()->partTime(420)->create(['manager_id' => userWithRole(RoleName::Admin)->id]);

    resolve(UpdateEmployee::class)->handle($actor, $employee, employeeData(partTimeData($employee, [
        'position' => 'Lead', 'dailyWorkingMinutes' => 420,
    ])));

    expect($employee->fresh()->daily_working_minutes)->toBe(420);

    expect(fn () => resolve(UpdateEmployee::class)->handle($actor, $employee, employeeData(partTimeData($employee, ['dailyWorkingMinutes' => 300]))))
        ->toThrow(ValidationException::class, 'Choose one of the listed daily working times.');
})->group('D-99');

it('D-99 admin, hr, assistant and employee cannot set a daily working time', function (RoleName $role): void {
    $employee = User::factory()->partTime(240)->create(['manager_id' => userWithRole(RoleName::Admin)->id]);

    try {
        resolve(UpdateEmployee::class)->handle(userWithRole($role), $employee, employeeData(partTimeData($employee, [
            'employmentType' => EmploymentType::PartTime, 'dailyWorkingMinutes' => 120,
        ])));
    } catch (AuthorizationException) {
        expect($employee->fresh()->daily_working_minutes)->toBe(240);

        return;
    }

    $this->fail('The update was not refused.');
})->group('D-99')->with([RoleName::Admin, RoleName::Hr, RoleName::Assistant, RoleName::Employee]);

it('D-99 only the superadmin creates a part-time employee', function (RoleName $role): void {
    resolve(CreateEmployee::class)->handle(userWithRole($role), employeeData([
        'employmentType' => EmploymentType::PartTime, 'dailyWorkingMinutes' => 240,
    ]));
})->group('D-99')->throws(AuthorizationException::class)->with([RoleName::Admin, RoleName::Hr, RoleName::Assistant]);

it('D-99 the Create screen shows the field only for part-time and requires it then', function (): void {
    $this->actingAs(userWithRole(RoleName::Superadmin));

    Livewire::test(CreateEmployeePage::class)
        ->fillForm(['employment_type' => 'full_time'])
        ->assertFormFieldHidden('daily_working_minutes')
        ->fillForm(['employment_type' => 'part_time'])
        ->assertFormFieldVisible('daily_working_minutes')
        ->fillForm(['daily_working_minutes' => null])
        ->call('create')
        ->assertHasFormErrors(['daily_working_minutes' => 'required']);
})->group('D-99');

it('D-99 the Edit screen saves the daily working time, and clears it when the type changes', function (): void {
    $this->actingAs(userWithRole(RoleName::Superadmin));
    $employee = User::factory()->partTime(240)->withRole(RoleName::Employee)->create(['position' => 'Engineer', 'manager_id' => userWithRole(RoleName::Admin)->id]);

    $page = Livewire::test(EditEmployee::class, ['record' => $employee->getKey()])
        ->assertSchemaStateSet(['daily_working_minutes' => 240])
        ->fillForm(['daily_working_minutes' => 360])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($employee->fresh()->daily_working_minutes)->toBe(360);

    $page->fillForm(['employment_type' => 'full_time'])->call('save')->assertHasNoFormErrors();

    expect($employee->fresh()->daily_working_minutes)->toBeNull();
})->group('D-99');

it('D-99 the Edit screen lets an existing part-time person with no value be saved, and offers the value on record', function (): void {
    $this->actingAs(userWithRole(RoleName::Superadmin));
    $manager = userWithRole(RoleName::Admin);
    $unset = User::factory()->create(['employment_type' => EmploymentType::PartTime, 'position' => 'Engineer', 'manager_id' => $manager->id])->assignRole(RoleName::Employee->value);

    Livewire::test(EditEmployee::class, ['record' => $unset->getKey()])
        ->fillForm(['position' => 'Lead'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($unset->fresh())->position->toBe('Lead')->daily_working_minutes->toBeNull();

    config()->set('task-logger.working_time.part_time_daily_minutes', [120, 240]);
    $dropped = User::factory()->partTime(420)->withRole(RoleName::Employee)->create(['manager_id' => $manager->id]);

    Livewire::test(EditEmployee::class, ['record' => $dropped->getKey()])
        ->assertSchemaStateSet(['daily_working_minutes' => 420])
        ->call('save')
        ->assertHasNoFormErrors();
})->group('D-99');

it('D-99 the profile shows the daily working time of a part-time person and nothing for a full-time one', function (): void {
    $partTime = User::factory()->partTime(180)->withRole(RoleName::Employee)->create();
    $this->actingAs($partTime);

    Livewire::test(EditProfile::class)->assertSee('Daily working time')->assertSee('3:00');

    $fullTime = User::factory()->withRole(RoleName::Employee)->create(['employment_type' => EmploymentType::FullTime]);
    $this->actingAs($fullTime);

    Livewire::test(EditProfile::class)->assertDontSee('Daily working time');
})->group('D-99');

it('D-99 the employee page shows the daily working time of a part-time person', function (): void {
    $this->actingAs(userWithRole(RoleName::Superadmin));
    $partTime = User::factory()->partTime(240)->create();

    Livewire::test(ListEmployees::class)
        ->mountAction(TestAction::make('view')->table($partTime))
        ->assertSchemaComponentVisible('daily_working_minutes', 'mountedActionSchema0')
        ->assertSchemaComponentStateSet('daily_working_minutes', '4:00', 'mountedActionSchema0');
})->group('D-99');

it('D-99 the employee page shows no daily working time for a full-time person', function (): void {
    $this->actingAs(userWithRole(RoleName::Superadmin));
    $fullTime = User::factory()->create(['employment_type' => EmploymentType::FullTime]);

    Livewire::test(ListEmployees::class)
        ->mountAction(TestAction::make('view')->table($fullTime))
        ->assertSchemaComponentHidden('daily_working_minutes', 'mountedActionSchema0');
})->group('D-99');

it('D-99 a part-time person with no value on record sees the default marked as not set', function (): void {
    $unset = User::factory()->withRole(RoleName::Employee)->create(['employment_type' => EmploymentType::PartTime])->fresh();
    $this->actingAs($unset);

    Livewire::test(EditProfile::class)->assertSee('Not set (8:00 default)');
})->group('D-99');

it('D-99 the database refuses a daily working time outside one day, whatever code writes it', function (int $minutes): void {
    $employee = User::factory()->partTime(240)->create();

    expect(fn () => $employee->forceFill(['daily_working_minutes' => $minutes])->save())->toThrow(QueryException::class);
    expect($employee->fresh()->daily_working_minutes)->toBe(240);
})->group('D-99')->with([0, 1441]);

it('D-99 the database accepts no value and a value that is not in the config list', function (): void {
    $employee = User::factory()->partTime(240)->create();

    $employee->forceFill(['daily_working_minutes' => null])->save();
    expect($employee->fresh()->daily_working_minutes)->toBeNull();

    $employee->forceFill(['daily_working_minutes' => 1440])->save();
    expect($employee->fresh()->daily_working_minutes)->toBe(1440);
})->group('D-99');
