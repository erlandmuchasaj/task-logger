<?php

declare(strict_types=1);

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use App\Domain\Leave\Enums\DayPart;
use App\Domain\Leave\Enums\LeaveStatus;
use App\Domain\Leave\Models\LeaveRequest;
use App\Domain\MasterData\Models\BankHoliday;
use App\Domain\MasterData\Models\Country;
use App\Domain\People\Enums\OffboardingStatus;
use App\Domain\People\Models\Offboarding;
use App\Domain\People\Models\Salary;
use App\Domain\Work\Actions\LockMonth;
use App\Domain\Work\Actions\SendMissingHoursReminders;
use App\Domain\Work\Data\HoursGap;
use App\Domain\Work\Notifications\MissingHoursReminder;
use App\Domain\Work\Support\MissingHours;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    Notification::fake();
    $this->travelTo(Date::parse('2026-06-09 10:00:00')); // a Tuesday in Albania: the previous working day is Monday 8 June
});

function leaveOn(User $user, string $date, LeaveStatus $status = LeaveStatus::Approved, DayPart $part = DayPart::Full): LeaveRequest
{
    return LeaveRequest::factory()->create([
        'user_id' => $user->id,
        'start_date' => $date,
        'end_date' => $date,
        'start_day_part' => $part,
        'end_day_part' => $part,
        'status' => $status,
    ]);
}

function remindedAbout(User $user, string $date, int $logged, int $expected): bool
{
    $sent = Notification::sent($user, MissingHoursReminder::class);

    return $sent->contains(fn (MissingHoursReminder $notification): bool => $notification->gap->date->toDateString() === $date
        && $notification->gap->loggedMinutes === $logged
        && $notification->gap->expectedMinutes === $expected);
}

it('D-100 reminds a person whose previous working day has fewer hours than expected, once', function (): void {
    $employee = gapEmployee();
    logOn($employee, '2026-06-08', 479);

    expect(resolve(SendMissingHoursReminders::class)->handle())->toBe(['reminded' => 1])
        ->and(resolve(SendMissingHoursReminders::class)->handle())->toBe(['reminded' => 0]); // run twice

    Notification::assertSentToTimes($employee, MissingHoursReminder::class, 1);
    expect(remindedAbout($employee, '2026-06-08', 479, 480))->toBeTrue()
        ->and(DB::table('missing_hours_notices')->where(['user_id' => $employee->id, 'kind' => 'day', 'period' => '2026-06-08'])->count())->toBe(1);
})->group('D-100');

it('D-100 does not remind a person who logged the expected hours', function (): void {
    logOn(gapEmployee(), '2026-06-08', 480);

    expect(resolve(SendMissingHoursReminders::class)->handle())->toBe(['reminded' => 0]);
    Notification::assertNothingSent();
})->group('D-100');

it('D-100 sums every log of the day and looks only at the previous working day', function (): void {
    $employee = gapEmployee();
    logOn($employee, '2026-06-08', 240);
    logOn($employee, '2026-06-08', 240);
    // Friday 5 June has nothing logged, but an older gap is not repeated.

    expect(resolve(SendMissingHoursReminders::class)->handle())->toBe(['reminded' => 0]);
})->group('D-100');

it('D-100 reminds on Monday about Friday and says nothing at the weekend', function (): void {
    $employee = gapEmployee();

    $this->travelTo(Date::parse('2026-06-06 10:00:00')); // Saturday
    expect(resolve(SendMissingHoursReminders::class)->handle())->toBe(['reminded' => 0]);

    $this->travelTo(Date::parse('2026-06-07 10:00:00')); // Sunday
    expect(resolve(SendMissingHoursReminders::class)->handle())->toBe(['reminded' => 0]);

    $this->travelTo(Date::parse('2026-06-08 10:00:00')); // Monday
    expect(resolve(SendMissingHoursReminders::class)->handle())->toBe(['reminded' => 1])
        ->and(remindedAbout($employee, '2026-06-05', 0, 480))->toBeTrue();
})->group('D-100');

it('D-100 never reports a bank holiday, and reports the working day before it instead', function (): void {
    $employee = gapEmployee();
    BankHoliday::factory()->create(['country_id' => $employee->country_id, 'start_date' => '2026-06-08', 'end_date' => '2026-06-08']);

    expect(resolve(SendMissingHoursReminders::class)->handle())->toBe(['reminded' => 1])
        ->and(remindedAbout($employee, '2026-06-05', 0, 480))->toBeTrue();
})->group('D-100');

it('D-100 says nothing on a bank holiday itself', function (): void {
    $employee = gapEmployee();
    BankHoliday::factory()->create(['country_id' => $employee->country_id, 'start_date' => '2026-06-09', 'end_date' => '2026-06-09']);

    expect(resolve(SendMissingHoursReminders::class)->handle())->toBe(['reminded' => 0]);
})->group('D-100');

it('D-100 never reports a day of approved or taken leave', function (LeaveStatus $status): void {
    $employee = gapEmployee();
    leaveOn($employee, '2026-06-08', $status);

    expect(resolve(SendMissingHoursReminders::class)->handle())->toBe(['reminded' => 0]);
})->group('D-100')->with([LeaveStatus::Approved, LeaveStatus::Taken]);

it('D-100 still reports a day whose leave is only pending, rejected or cancelled', function (LeaveStatus $status): void {
    $employee = gapEmployee();
    leaveOn($employee, '2026-06-08', $status);

    expect(resolve(SendMissingHoursReminders::class)->handle())->toBe(['reminded' => 1]);
})->group('D-100')->with([LeaveStatus::Pending, LeaveStatus::Rejected, LeaveStatus::Cancelled]);

it('D-100 expects half the hours on a half day of leave', function (int $logged, bool $reminded): void {
    $employee = gapEmployee();
    leaveOn($employee, '2026-06-08', part: DayPart::Am);
    logOn($employee, '2026-06-08', $logged);

    expect(resolve(SendMissingHoursReminders::class)->handle())->toBe(['reminded' => (int) $reminded]);
    expect(remindedAbout($employee, '2026-06-08', $logged, 240))->toBe($reminded);
})->group('D-100')->with([[240, false], [239, true]]);

it('D-100 expects the daily working time of a part-time person', function (int $logged, bool $reminded): void {
    $employee = gapEmployee();
    $employee->forceFill(['employment_type' => 'part_time', 'daily_working_minutes' => 240])->save();
    logOn($employee, '2026-06-08', $logged);

    expect(resolve(SendMissingHoursReminders::class)->handle())->toBe(['reminded' => (int) $reminded]);
    expect(remindedAbout($employee, '2026-06-08', $logged, 240))->toBe($reminded);
})->group('D-100')->with([[240, false], [120, true]]);

it("D-100 counts the day in the person's own timezone", function (): void {
    $this->travelTo(Date::parse('2026-06-08 20:00:00')); // Monday evening in Tirane, already Tuesday morning in Auckland
    $auckland = gapEmployee(country: Country::factory()->create(['timezone' => 'Pacific/Auckland']));
    $tirane = gapEmployee();

    expect(resolve(SendMissingHoursReminders::class)->handle())->toBe(['reminded' => 2])
        ->and(remindedAbout($auckland, '2026-06-08', 0, 480))->toBeTrue()
        ->and(remindedAbout($tirane, '2026-06-05', 0, 480))->toBeTrue();
})->group('D-100');

it('D-100 skips a person who is deactivated, anonymised, being offboarded, without any salary on record, not yet started or in a locked month', function (Closure $change): void {
    $employee = gapEmployee();
    $change($employee);

    expect(resolve(SendMissingHoursReminders::class)->handle())->toBe(['reminded' => 0]);
    Notification::assertNothingSent();
})->group('D-100')->with([
    'deactivated' => fn (User $user) => $user->forceFill(['banned_at' => now()])->save(),
    'anonymised' => fn (User $user) => $user->forceFill(['anonymized_at' => now()])->save(),
    'offboarding pending' => fn (User $user) => Offboarding::factory()->create(['user_id' => $user->id, 'status' => OffboardingStatus::Pending]),
    'offboarding in progress' => fn (User $user) => Offboarding::factory()->create(['user_id' => $user->id, 'status' => OffboardingStatus::InProgress]),
    'no salary on record (D-92)' => fn (User $user) => Salary::query()->where('user_id', $user->id)->delete(),
    'not started yet' => fn (User $user) => $user->forceFill(['start_date' => '2026-06-09'])->save(),
    'month locked' => fn () => resolve(LockMonth::class)->handle(userWithRole(RoleName::Superadmin), Date::parse('2026-06-15')),
]);

it('D-100 still reminds a person whose offboarding was cancelled', function (): void {
    $employee = gapEmployee();
    Offboarding::factory()->create(['user_id' => $employee->id, 'status' => OffboardingStatus::Cancelled]);

    expect(resolve(SendMissingHoursReminders::class)->handle())->toBe(['reminded' => 1]);
})->group('D-100');

it('D-100 finds the gaps of a whole month for the month-close checklist', function (): void {
    $employee = gapEmployee();
    logOn($employee, '2026-06-01', 480);
    logOn($employee, '2026-06-03', 60);

    $gaps = MissingHours::between($employee, '2026-06-01', '2026-06-05');

    expect(array_map(fn (HoursGap $gap): string => $gap->date->toDateString().' '.$gap->missingMinutes, $gaps))
        ->toBe(['2026-06-02 480', '2026-06-03 420', '2026-06-04 480', '2026-06-05 480']);
})->group('D-100');

it('D-100 carries no rate, amount or salary in the reminder', function (): void {
    $employee = gapEmployee();
    $notification = new MissingHoursReminder(new HoursGap(Date::parse('2026-06-08')->toImmutable(), 480, 120));

    $mail = mb_strtolower(json_encode($notification->toMail($employee)->toArray(), JSON_THROW_ON_ERROR));
    $database = mb_strtolower(json_encode($notification->toDatabase($employee), JSON_THROW_ON_ERROR));

    expect($notification->via($employee))->toBe(['mail', 'database'])
        ->and($mail)->not->toContain('rate')->not->toContain('salary')->not->toContain('budget')->not->toContain('2000')
        ->and($database)->not->toContain('rate')->not->toContain('salary')->not->toContain('budget')->not->toContain('2000');
})->group('D-100');

it('D-100 the two jobs are on the schedule at the configured times in Europe/Tirane', function (string $name, string $expression): void {
    $event = collect(resolve(Schedule::class)->events())->first(fn ($event): bool => $event->description === $name);

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe($expression)
        ->and($event->timezone)->toBe('Europe/Tirane');
})->group('D-100')->with([
    'daily reminder' => ['work.missing-hours-reminders', '0 9 * * *'],
    'weekly summary' => ['work.missing-hours-summaries', '30 9 * * 1'],
]);

it('D-100 still reminds about a day before the first salary started', function (): void {
    $employee = gapEmployee();
    Salary::query()->where('user_id', $employee->id)->update(['effective_date' => '2026-06-10']);

    expect(resolve(SendMissingHoursReminders::class)->handle())->toBe(['reminded' => 1]);
})->group('D-100');

it('D-100 a failing send does not stop the run and gives the claim back, so the next run tries again', function (): void {
    app()->forgetInstance(ChannelManager::class); // a real channel manager, so the send can fail
    Notification::clearResolvedInstances();
    $first = gapEmployee();
    gapEmployee();
    $broken = true;
    Event::listen(NotificationSending::class, function (NotificationSending $event) use ($first, &$broken): void {
        throw_if($broken && $event->notifiable->is($first), RuntimeException::class, 'the mail server is down');
    });

    expect(resolve(SendMissingHoursReminders::class)->handle())->toBe(['reminded' => 1])
        ->and(DB::table('missing_hours_notices')->count())->toBe(1);

    $broken = false;

    expect(resolve(SendMissingHoursReminders::class)->handle())->toBe(['reminded' => 1])
        ->and(DB::table('missing_hours_notices')->count())->toBe(2);
})->group('D-100');
