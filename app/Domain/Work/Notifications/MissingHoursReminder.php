<?php

declare(strict_types=1);

namespace App\Domain\Work\Notifications;

use App\Domain\Identity\Models\User;
use App\Domain\People\Support\DailyWorkingTime;
use App\Domain\Work\Data\HoursGap;
use App\Filament\Resources\Logs\LogResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** D-100: tells a person that their previous working day has fewer hours than expected. Their own hours only, no rate or amount. */
final class MissingHoursReminder extends Notification
{
    public function __construct(public readonly HoursGap $gap) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Hours missing on '.$this->gap->date->format('D j M'))
            ->greeting("Hello {$notifiable->name},")
            ->line('Your hours for '.$this->gap->date->toFormattedDayDateString().' look incomplete:')
            ->line('**Logged:** '.DailyWorkingTime::label($this->gap->loggedMinutes))
            ->line('**Expected:** '.DailyWorkingTime::label($this->gap->expectedMinutes))
            ->action('Log your hours', LogResource::getUrl('index', panel: 'app'))
            ->line('If you were away that day, ask for leave so the day is not counted.');
    }

    /** @return array<string, mixed> */
    public function toDatabase(User $notifiable): array
    {
        return FilamentNotification::make()
            ->warning()
            ->title('Hours missing')
            ->body($this->gap->date->format('d/m/Y').': '.DailyWorkingTime::label($this->gap->loggedMinutes).' logged of '.DailyWorkingTime::label($this->gap->expectedMinutes).'.')
            ->actions([
                Action::make('log')
                    ->label('Log hours')
                    ->url(LogResource::getUrl('index', panel: 'app'))
                    ->markAsRead(),
            ])
            ->getDatabaseMessage();
    }
}
