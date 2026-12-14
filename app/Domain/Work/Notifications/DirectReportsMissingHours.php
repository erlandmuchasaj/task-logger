<?php

declare(strict_types=1);

namespace App\Domain\Work\Notifications;

use App\Domain\Identity\Models\User;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * D-100: the weekly list for a manager of the direct reports with days that have missing hours. Names and dates only:
 * a manager does not always hold a permission to read logs (ADR-0007), and no hours, rate or amount is shown.
 */
final class DirectReportsMissingHours extends Notification
{
    /** @param  list<array{name: string, dates: list<CarbonImmutable>}>  $rows */
    public function __construct(
        public readonly CarbonImmutable $weekStart,
        public readonly array $rows,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Missing hours in your team, '.$this->period())
            ->greeting("Hello {$notifiable->name},")
            ->line('These people in your team have days with missing hours, '.$this->period().':');

        foreach ($this->rows as $row) {
            $mail->line($this->plain($row['name']).': '.$this->dates($row['dates']));
        }

        return $mail->line('Please remind them to log their time before the month is locked.');
    }

    /** @return array<string, mixed> */
    public function toDatabase(User $notifiable): array
    {
        return FilamentNotification::make()
            ->warning()
            ->title('Missing hours in your team')
            ->body(implode(' ', array_map(fn (array $row): string => $row['name'].' ('.$this->dates($row['dates'], 'd/m/Y').').', $this->rows)))
            ->getDatabaseMessage();
    }

    private function period(): string
    {
        return $this->weekStart->format('j M').' to '.$this->weekStart->addDays(6)->format('j M');
    }

    /** @param  list<CarbonImmutable>  $dates */
    private function dates(array $dates, string $format = 'D j M'): string
    {
        return implode(', ', array_map(fn (CarbonImmutable $date): string => $date->format($format), $dates));
    }

    /** A name is data, not Markdown: without this a name like "x [y](http://z)" would become a link in the mail. */
    private function plain(string $text): string
    {
        return (string) preg_replace('/([\\\\`*_{}\[\]()<>#+!|~])/', '\\\\$1', $text);
    }
}
