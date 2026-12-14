<?php

declare(strict_types=1);

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use App\Domain\MasterData\Models\Country;
use App\Domain\People\Enums\OffboardingStatus;
use App\Domain\People\Models\Offboarding;
use App\Domain\People\Models\Salary;
use App\Domain\Work\Actions\LockMonth;
use App\Domain\Work\Actions\SendMissingHoursSummaries;
use App\Domain\Work\Models\Log;
use App\Domain\Work\Notifications\DirectReportsMissingHours;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    Notification::fake();
    $this->travelTo(Date::parse('2026-06-15 10:00:00')); // a Monday: the week to report is Monday 8 to Sunday 14 June
});

/** An employee in Albania who reports to $manager, with a salary on record. Pass `logged: true` for a full week of hours. */
function reportOf(User $manager, array $overrides = [], bool $logged = false): User
{
    $report = gapEmployee(array_merge(['manager_id' => $manager->id], $overrides));

    if ($logged) {
        foreach (['2026-06-08', '2026-06-09', '2026-06-10', '2026-06-11', '2026-06-12'] as $date) {
            Log::factory()->create(['user_id' => $report->id, 'date' => $date, 'duration_minutes' => 480]);
        }
    }

    return $report;
}

/** @return list<string> the names listed in the summary that went to $manager */
function summarisedNames(User $manager): array
{
    $sent = Notification::sent($manager, DirectReportsMissingHours::class);

    return $sent->flatMap(fn (DirectReportsMissingHours $summary): array => array_column($summary->rows, 'name'))->all();
}

it('D-100 sends a manager one summary of their direct reports with missing hours, once', function (): void {
    $manager = userWithRole(RoleName::Employee); // D-69: anyone can be a manager (ADR-0007)
    $gap = reportOf($manager);
    reportOf($manager, logged: true);

    expect(resolve(SendMissingHoursSummaries::class)->handle())->toBe(['summarised' => 1])
        ->and(resolve(SendMissingHoursSummaries::class)->handle())->toBe(['summarised' => 0]); // run twice

    Notification::assertSentToTimes($manager, DirectReportsMissingHours::class, 1);
    expect(summarisedNames($manager))->toBe([$gap->getFilamentName()]);
})->group('D-100');

it('D-100 lists only the direct reports of that manager', function (): void {
    $manager = userWithRole(RoleName::Admin);
    $other = userWithRole(RoleName::Admin);
    $mine = reportOf($manager);
    $theirs = reportOf($other);
    $nobodys = gapEmployee(['manager_id' => null]);

    resolve(SendMissingHoursSummaries::class)->handle();

    expect(summarisedNames($manager))->toBe([$mine->getFilamentName()])
        ->and(summarisedNames($other))->toBe([$theirs->getFilamentName()])
        ->and(summarisedNames($manager))->not->toContain($nobodys->getFilamentName());
    Notification::assertSentToTimes($manager, DirectReportsMissingHours::class, 1);
    Notification::assertSentToTimes($other, DirectReportsMissingHours::class, 1);
})->group('D-100');

it('D-100 sends nothing when no direct report has a gap', function (): void {
    $manager = userWithRole(RoleName::Admin);
    reportOf($manager, logged: true);

    expect(resolve(SendMissingHoursSummaries::class)->handle())->toBe(['summarised' => 0]);
    Notification::assertNothingSent();
})->group('D-100');

it('D-100 does not report the report of a report', function (): void {
    $top = userWithRole(RoleName::Admin);
    $middle = reportOf($top, logged: true);
    reportOf($middle);

    resolve(SendMissingHoursSummaries::class)->handle();

    Notification::assertNotSentTo($top, DirectReportsMissingHours::class);
    Notification::assertSentTo($middle, DirectReportsMissingHours::class);
})->group('D-100');

it('D-100 leaves a report out of the summary who should not be reminded either', function (Closure $change): void {
    $manager = userWithRole(RoleName::Admin);
    $report = reportOf($manager);
    $change($report);

    expect(resolve(SendMissingHoursSummaries::class)->handle())->toBe(['summarised' => 0]);
    Notification::assertNothingSent();
})->group('D-100')->with([
    'deactivated' => fn (User $user) => $user->forceFill(['banned_at' => now()])->save(),
    'anonymised' => fn (User $user) => $user->forceFill(['anonymized_at' => now()])->save(),
    'being offboarded' => fn (User $user) => Offboarding::factory()->create(['user_id' => $user->id, 'status' => OffboardingStatus::InProgress]),
    'no salary on record (D-92)' => fn (User $user) => Salary::query()->where('user_id', $user->id)->delete(),
    'started after that week' => fn (User $user) => $user->forceFill(['start_date' => '2026-06-15'])->save(),
]);

it('D-100 sends nothing to a manager who is deactivated or anonymised', function (Closure $change): void {
    $manager = userWithRole(RoleName::Admin);
    reportOf($manager);
    $change($manager);

    expect(resolve(SendMissingHoursSummaries::class)->handle())->toBe(['summarised' => 0]);
    Notification::assertNothingSent();
})->group('D-100')->with([
    'deactivated' => fn (User $user) => $user->forceFill(['banned_at' => now()])->save(),
    'anonymised' => fn (User $user) => $user->forceFill(['anonymized_at' => now()])->save(),
]);

it('D-100 reports the last full week whichever day the job runs on', function (): void {
    $manager = userWithRole(RoleName::Admin);
    $report = reportOf($manager);
    $this->travelTo(Date::parse('2026-06-17 10:00:00')); // Wednesday: still the week of 8 June

    resolve(SendMissingHoursSummaries::class)->handle();

    $summary = Notification::sent($manager, DirectReportsMissingHours::class)->sole();
    expect($summary->weekStart->toDateString())->toBe('2026-06-08')
        ->and(array_map(fn ($date): string => $date->toDateString(), $summary->rows[0]['dates']))
        ->toBe(['2026-06-08', '2026-06-09', '2026-06-10', '2026-06-11', '2026-06-12'])
        ->and($summary->rows[0]['name'])->toBe($report->getFilamentName());
})->group('D-100');

it('D-100 carries no hours, rate, amount or salary in the summary', function (): void {
    $manager = userWithRole(RoleName::Employee);
    reportOf($manager);
    resolve(SendMissingHoursSummaries::class)->handle();

    $notification = Notification::sent($manager, DirectReportsMissingHours::class)->sole();
    $mail = mb_strtolower(json_encode($notification->toMail($manager)->toArray(), JSON_THROW_ON_ERROR));
    $database = mb_strtolower(json_encode($notification->toDatabase($manager), JSON_THROW_ON_ERROR));

    expect($notification->via($manager))->toBe(['mail', 'database']);

    foreach ([$mail, $database] as $text) {
        expect($text)->not->toContain('rate')->not->toContain('salary')->not->toContain('budget')->not->toContain('expected')->not->toContain('logged');
    }
})->group('D-100');

it('D-100 still sends to a manager who is being offboarded', function (): void {
    $manager = userWithRole(RoleName::Admin);
    Offboarding::factory()->create(['user_id' => $manager->id, 'status' => OffboardingStatus::InProgress]);
    reportOf($manager);

    expect(resolve(SendMissingHoursSummaries::class)->handle())->toBe(['summarised' => 1]);
})->group('D-100');

it('D-100 leaves out days in a locked month', function (): void {
    $manager = userWithRole(RoleName::Admin);
    reportOf($manager);
    resolve(LockMonth::class)->handle(userWithRole(RoleName::Superadmin), Date::parse('2026-06-01'));

    expect(resolve(SendMissingHoursSummaries::class)->handle())->toBe(['summarised' => 0]);
    Notification::assertNothingSent();
})->group('D-100');

it('D-100 still lists a day before the first salary started', function (): void {
    $manager = userWithRole(RoleName::Admin);
    $report = reportOf($manager);
    Salary::query()->where('user_id', $report->id)->update(['effective_date' => '2026-06-15']);

    expect(resolve(SendMissingHoursSummaries::class)->handle())->toBe(['summarised' => 1]);
})->group('D-100');

it('D-100 reports the same week to a manager in a timezone behind the job', function (): void {
    $manager = userWithRole(RoleName::Admin);
    $manager->forceFill(['country_id' => Country::factory()->create(['timezone' => 'Pacific/Honolulu'])->id])->save();
    reportOf($manager);
    $this->travelTo(Date::parse('2026-06-15 07:30:00')); // 09:30 in Tirane on Monday, but still Sunday evening in Honolulu

    resolve(SendMissingHoursSummaries::class)->handle();

    expect(Notification::sent($manager, DirectReportsMissingHours::class)->sole()->weekStart->toDateString())->toBe('2026-06-08');
})->group('D-100');

it('D-100 shows a name as text in the mail, not as Markdown', function (): void {
    $manager = userWithRole(RoleName::Admin);
    reportOf($manager, ['name' => 'Anna *Maria* [x](http://example.test)']);

    resolve(SendMissingHoursSummaries::class)->handle();

    $mail = Notification::sent($manager, DirectReportsMissingHours::class)->sole()->toMail($manager)->toArray();
    $lines = implode("\n", $mail['introLines']);

    expect($lines)->toContain('Anna \\*Maria\\* \\[x\\]\\(http://example.test\\)')->not->toContain('**Anna');
})->group('D-100');
