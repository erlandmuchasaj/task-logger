<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Exports\Enums\ExportType;
use App\Domain\Work\Actions\DeleteLog;
use App\Domain\Work\Models\Log;
use App\Filament\Resources\Logs\LogResource;
use App\Filament\Support\ActionErrors;
use App\Filament\Support\AllLogsTable;
use App\Filament\Support\ExportAction;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * D-98: every user's logs in one table for finance, admin, assistant and the superadmin (`logs.browse_all`). Edit and
 * delete are for the superadmin alone (`logs.manage_all`) and go through the same log Actions as Work > Logs,
 * so locked months and the other log rules still apply.
 */
final class AllLogs extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.pages.all-logs';

    protected static ?string $slug = 'all-logs';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static string|UnitEnum|null $navigationGroup = 'Clients & projects';

    protected static ?int $navigationSort = 35;

    protected static ?string $navigationLabel = 'Logs';

    protected static ?string $title = 'List of logs';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('browseAll', Log::class);
    }

    public function mount(): void
    {
        abort_unless(self::canAccess(), 403);
    }

    public function table(Table $table): Table
    {
        return AllLogsTable::configure($table)->recordActions([
            ActionGroup::make([
                ViewAction::make()->schema([
                    TextEntry::make('user.name')->label('Name')->formatStateUsing(fn (?string $state, Log $record): string => $record->user->getFilamentName()),
                    TextEntry::make('project.name')->label('Project'),
                    TextEntry::make('task.name')->label('Task')->placeholder('Direct'),
                    TextEntry::make('technology.name')->label('Technology'),
                    TextEntry::make('duration_minutes')->label('Time')->formatStateUsing(fn (mixed $state, Log $record): string => $record->duration()),
                    TextEntry::make('created_at')->label('Logged at')->dateTime(),
                    TextEntry::make('date')->label('Work date')->date(),
                    TextEntry::make('log_type')->label('Log type')->badge(),
                    TextEntry::make('description')->placeholder('—')->columnSpanFull(),
                ]),
                Action::make('edit')->icon(Heroicon::OutlinedPencilSquare)
                    ->visible(fn (): bool => $this->canManage())
                    ->url(fn (Log $record): string => LogResource::getUrl('edit', ['record' => $record])),
                Action::make('delete')->icon(Heroicon::OutlinedTrash)->color('danger')
                    ->visible(fn (): bool => $this->canManage())
                    ->requiresConfirmation()
                    ->modalDescription('The log is removed from the list and from reports. Locked months and the other log rules still apply.')
                    ->action(function (Log $record): void {
                        abort_unless($this->canManage(), 403);

                        try {
                            resolve(DeleteLog::class)->handle(auth()->user(), $record);
                            Notification::make()->title('Log deleted')->success()->send();
                        } catch (ValidationException $validationException) {
                            ActionErrors::notify($validationException);
                        }
                    }),
            ]),
        ]);
    }

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [ExportAction::forTable(ExportType::Logs, fn (): array => $this->exportFilters())];
    }

    /** @return array<string, mixed> the table's current filters, under the keys LogsExporter reads */
    private function exportFilters(): array
    {
        return [
            'date_from' => $this->getTableFilterState('period')['from'] ?? null,
            'date_to' => $this->getTableFilterState('period')['to'] ?? null,
            'user_id' => $this->getTableFilterState('user')['value'] ?? null,
            'project_id' => $this->getTableFilterState('project')['value'] ?? null,
            'task_id' => $this->getTableFilterState('task')['value'] ?? null,
            'log_type' => $this->getTableFilterState('log_type')['value'] ?? null,
            'search' => $this->getTableSearch(),
        ];
    }

    private function canManage(): bool
    {
        return (bool) auth()->user()?->can('manageAll', Log::class);
    }
}
