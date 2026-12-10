<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Domain\Exports\Actions\RequestExport;
use App\Domain\Exports\Enums\ExportType;
use App\Domain\Identity\Models\User;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/** The "Export" button on a list screen (BR-33). It queues the export; the file appears under Exports. */
final class ExportAction
{
    public static function make(ExportType $type): Action
    {
        $action = self::base($type);

        if ($type === ExportType::Logs) {
            $action->schema([
                DatePicker::make('date_from')->label('From'),
                DatePicker::make('date_to')->label('To')->afterOrEqual('date_from'),
            ])->modalDescription('Leave the dates empty to export every log. Month close: export first, then lock the month.');
        } else {
            $action->requiresConfirmation();
        }

        return $action->action(function (array $data) use ($type): void {
            self::queue($type, $data);
        });
    }

    /**
     * An export of what a table shows (D-98): the filters come from the table when the button is pressed, not from a form.
     *
     * @param  Closure(): array<string, mixed>  $filters
     */
    public static function forTable(ExportType $type, Closure $filters): Action
    {
        return self::base($type)
            ->requiresConfirmation()
            ->modalDescription('Exports every log the current filters match. The search box is not applied.')
            ->action(function () use ($type, $filters): void {
                self::queue($type, $filters());
            });
    }

    private static function base(ExportType $type): Action
    {
        return Action::make('export')->label('Export')->icon(Heroicon::OutlinedArrowDownTray)
            ->visible(fn (): bool => auth()->user() instanceof User && $type->exporter()->canExport(auth()->user()));
    }

    /** @param  array<string, mixed>  $data */
    private static function queue(ExportType $type, array $data): void
    {
        $filters = array_map(fn (mixed $v): ?string => is_scalar($v) ? (string) $v : null, $data);
        resolve(RequestExport::class)->handle(auth()->user(), $type, $filters);

        Notification::make()->title('Export queued')->body('It will appear under Work > Exports when it is ready.')->success()->send();
    }
}
