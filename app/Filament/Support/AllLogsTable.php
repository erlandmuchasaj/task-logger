<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Domain\Identity\Models\User;
use App\Domain\Work\Enums\LogType;
use App\Domain\Work\Models\Log;
use App\Domain\Work\Support\LogSearch;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\PaginationMode;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Columns, search, sorting and filters of the all-logs table (D-98). It shows no rate or amount, so it
 * needs no clients.view_rates check. The filter names are the keys AllLogs reads when it queues the export.
 */
final class AllLogsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Log::query()->with(['user', 'project', 'task']))
            ->columns([
                TextColumn::make('user.name')->label('Name')->toggleable()
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query
                        ->orderBy(User::query()->select('name')->whereColumn('users.id', 'logs.user_id'), $direction === 'desc' ? 'desc' : 'asc')
                        ->orderBy(User::query()->select('surname')->whereColumn('users.id', 'logs.user_id'), $direction === 'desc' ? 'desc' : 'asc'))
                    ->formatStateUsing(fn (?string $state, Log $record): string => $record->user->getFilamentName()),
                TextColumn::make('description')->limit(40)->toggleable()->placeholder('—'),
                TextColumn::make('task.name')->label('Task')->placeholder('Direct')->limit(40)->toggleable()->sortable(),
                TextColumn::make('project.name')->label('Project')->toggleable()->sortable(),
                TextColumn::make('duration_minutes')->label('Time')->toggleable()->sortable()
                    ->formatStateUsing(fn (mixed $state, Log $record): string => $record->duration()),
                TextColumn::make('created_at')->label('Logged at')->dateTime()->toggleable()->sortable(),
                TextColumn::make('date')->label('Work date')->date()->toggleable(isToggledHiddenByDefault: true)->sortable(),
                TextColumn::make('log_type')->label('Log type')->badge()->toggleable()->sortable(),
            ])
            ->filters([
                Filter::make('period')->label('Work date')->schema([
                    DatePicker::make('from'),
                    DatePicker::make('to'),
                ])->query(fn (Builder $query, array $data): Builder => $query
                    ->when($data['from'] ?? null, fn (Builder $q, string $from): Builder => $q->whereDate('date', '>=', $from))
                    ->when($data['to'] ?? null, fn (Builder $q, string $to): Builder => $q->whereDate('date', '<=', $to))),
                SelectFilter::make('user')->relationship('user', 'name')->label('Name')->searchable(['name', 'surname'])->preload()
                    ->getOptionLabelFromRecordUsing(fn (User $record): string => $record->getFilamentName()),
                SelectFilter::make('project')->relationship('project', 'name')->searchable()->preload(),
                SelectFilter::make('task')->relationship('task', 'name')->searchable(),
                SelectFilter::make('log_type')->options(LogType::class)->label('Log type'),
            ])
            ->searchable()
            ->searchUsing(fn (Builder $query, string $search): Builder => LogSearch::apply($query, $search))
            ->defaultSort('created_at', 'desc')
            ->paginationMode(PaginationMode::Simple)   // no COUNT(*) over millions of rows (NFR-08)
            ->paginated([25, 50, 100])
            ->defaultPaginationPageOption(25);
    }
}
