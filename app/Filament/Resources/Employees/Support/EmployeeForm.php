<?php

declare(strict_types=1);

namespace App\Filament\Resources\Employees\Support;

use App\Domain\Identity\Enums\EmploymentType;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Permissions;
use App\Domain\Identity\Support\PermissionCatalog;
use App\Domain\MasterData\Models\Country;
use App\Domain\MasterData\Models\Department;
use App\Domain\MasterData\Models\Technology;
use App\Domain\People\Enums\Gender;
use App\Domain\People\Enums\MaritalStatus;
use App\Domain\People\Support\DailyWorkingTime;
use App\Domain\People\Support\ManagerChain;
use App\Domain\People\Support\Phones;
use App\Domain\Shared\IsoCurrency;
use BackedEnum;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Account, skills, HR record, emergency contacts and (on create) the first salary. Each tab is shown
 * and enabled by permission; the People actions re-check the same permissions on save (D-14).
 */
final class EmployeeForm
{
    public static function configure(Schema $schema, ?User $record, bool $creating): Schema
    {
        $user = auth()->user();
        $canAccount = $creating ? (bool) $user?->can('create', User::class) : $record instanceof User && $user?->can('updateAccount', $record);
        $canHr = $record instanceof User ? (bool) $user?->can('updateHrRecord', $record) : (bool) $user?->can(Permissions::EMPLOYEES_UPDATE_HR_RECORD);
        $canSkills = $creating ? $canAccount : $record instanceof User && $user?->can('updateSkills', $record);
        $canSalary = $creating && (bool) $user?->can(Permissions::SALARIES_MANAGE);

        $tabs = [
            Tab::make('Account')->schema(self::account($record, $creating))->disabled(! $canAccount),
            Tab::make('Skills')->schema(self::skills())->disabled(! $canSkills),
        ];

        if ($user?->can(Permissions::EMPLOYEES_VIEW_HR_RECORD)) {
            $tabs[] = Tab::make('HR record')->schema(self::hrRecord())->disabled(! $canHr);
            $tabs[] = Tab::make('Emergency contacts')->schema(self::contacts())->disabled(! $canHr);
        }

        if ($canSalary) {
            $tabs[] = Tab::make('First salary')->schema(self::salary());
        }

        return $schema->components([Tabs::make('Employee')->tabs($tabs)->columnSpanFull()]);
    }

    /**
     * Dropdown options keyed by their own text (the columns are free strings, D-19), plus the current value when it is
     * not in the list so editing an older record never loses it.
     *
     * @param  array<int, mixed>  $list
     * @return array<string, string>
     */
    private static function choices(array $list, ?string $current): array
    {
        $options = array_combine(array_map(strval(...), $list), array_map(strval(...), $list));

        return filled($current) && ! isset($options[$current]) ? [$current => $current] + $options : $options;
    }

    /** @return array<int, mixed> */
    private static function account(?User $record, bool $creating): array
    {
        return [
            Section::make()->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(255),
                TextInput::make('surname')->required()->maxLength(255),
                TextInput::make('email')->email()->required()->maxLength(255)
                    ->unique('users', 'email', ignorable: $record)
                    ->helperText($creating ? 'The login. A set-password link is emailed to this address.' : null),
                Select::make('role')
                    ->options(collect(RoleName::cases())->mapWithKeys(fn (RoleName $r): array => [$r->value => Str::headline($r->value)])->all())
                    ->required()->live()
                    ->helperText('One role per user (D-09).'),
                Select::make('country_id')->label('Country')
                    ->options(fn (): array => Country::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()->required($creating)->live()
                    ->afterStateUpdated(fn (mixed $state, callable $set) => $set('salary.currency', FormMapper::currencyOf($state))),
                Select::make('department_id')->label('Department')
                    ->options(fn (): array => Department::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()->required($creating),
                TextInput::make('position')->required($creating)->maxLength(255),
                Select::make('manager_id')->label('Manager')
                    ->options(fn (): array => User::query()->whereNull('banned_at')->when($record, fn ($q) => $q->whereKeyNot($record->getKey()))
                        ->orderBy('name')->get()->mapWithKeys(fn (User $u): array => [$u->id => $u->getFilamentName()])->all())
                    ->searchable()
                    ->required(fn (Get $get): bool => filled($get('role')) && ! PermissionCatalog::roleHoldsRoot(RoleName::from(self::roleValue($get('role')))))
                    ->helperText('Everyone but a superadmin has a manager (D-66).')
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                        if (ManagerChain::wouldCycle($record?->getKey(), filled($value) ? (int) $value : null)) {
                            $fail('A person cannot manage themselves or their own manager.');
                        }
                    }),
                ToggleButtons::make('employment_type')->label('Employment type')->options(EmploymentType::class)->inline()->required($creating)->live(),
                Select::make('daily_working_minutes')->label('Daily working time')
                    ->options(fn (): array => DailyWorkingTime::options($record?->daily_working_minutes))
                    ->visible(fn (Get $get): bool => self::roleValue($get('employment_type')) === EmploymentType::PartTime->value)
                    ->required($record?->employment_type !== EmploymentType::PartTime || $record->daily_working_minutes !== null)
                    ->placeholder('Not set (8:00 default)')
                    ->helperText('Hours a part-time employee is expected to log each day (h:mm).'),
                DatePicker::make('start_date')->required($creating),
                FileUpload::make('avatar_path')->label('Avatar')->image()->avatar()->disk('public')->directory('avatars')->maxSize(2048),
            ]),
        ];
    }

    private static function roleValue(mixed $state): string
    {
        return $state instanceof BackedEnum ? (string) $state->value : (string) $state;
    }

    /** @return array<int, mixed> */
    private static function skills(): array
    {
        $min = (int) config('task-logger.technology_level_min');
        $max = (int) config('task-logger.technology_level_max');

        return [
            Repeater::make('skills')->label('Technologies and levels')->defaultItems(0)->columns(2)
                ->schema([
                    Select::make('technology_id')->label('Technology')
                        ->options(fn (): array => Technology::query()->orderBy('name')->pluck('name', 'id')->all())
                        ->searchable()->required()->distinct()->disableOptionsWhenSelectedInSiblingRepeaterItems(),
                    TextInput::make('level')->numeric()->integer()->minValue($min)->maxValue($max)->required()
                        ->helperText("{$min} to {$max}"),
                ]),
        ];
    }

    /** @return array<int, mixed> */
    private static function hrRecord(): array
    {
        return [
            Section::make('Private HR record')->description('Visible only to people who may view the HR record.')
                ->columns(2)->schema([
                    DatePicker::make('profile.date_of_birth')->label('Date of birth')->maxDate(now()),
                    TextInput::make('profile.phone')->label('Mobile phone')->tel()
                        ->prefix(fn (callable $get): ?string => FormMapper::countryPrefix($get('country_id')))
                        ->placeholder(fn (callable $get): string => Phones::exampleMobile(FormMapper::countryCode($get('country_id'))) ?? '+355 69 212 3456')
                        ->helperText(fn (callable $get): string => filled($get('country_id')) ? 'A mobile number of the chosen country, with or without the leading 0.' : 'Choose the country first, then type the mobile number.')
                        ->rule(fn (callable $get, ?Model $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
                            $country = FormMapper::countryCode($get('country_id'));
                            $stored = $record instanceof User ? $record->profile()->value('phone') : null;

                            if (blank($value) || Phones::isMobileOf((string) $value, $country)) {
                                return;
                            }

                            // A number saved earlier stays valid while it is not changed (D-60).
                            if (is_string($stored) && Phones::isValid((string) $value, $country) && Phones::toE164((string) $value, $country) === $stored) {
                                return;
                            }

                            $fail(Phones::mobileMessage(FormMapper::countryName($get('country_id')), $country));
                        }),
                    Select::make('profile.gender')->label('Gender')->options(Gender::class),
                    Select::make('profile.marital_status')->label('Marital status')->options(MaritalStatus::class),
                    Textarea::make('profile.address')->label('Address')->columnSpanFull(),
                    TextInput::make('profile.university')->label('University'),
                    TextInput::make('profile.field_of_study')->label('Field of study'),
                    Select::make('profile.source_of_hire')->label('Source of hire')->native(false)->placeholder('Choose')
                        ->options(fn (?string $state): array => self::choices((array) config('task-logger.source_of_hire_options'), $state)),
                    Toggle::make('profile.has_health_insurance')->label('Has health insurance'),
                    Textarea::make('profile.description')->label('Description')->columnSpanFull(),
                    KeyValue::make('profile.metadata')->label('Metadata')
                        ->keyLabel('Property')->valueLabel('Value')->addActionLabel('Add row')
                        ->reorderable()->columnSpanFull(),
                ]),
        ];
    }

    /** @return array<int, mixed> */
    private static function contacts(): array
    {
        return [
            Repeater::make('contacts')->label('Emergency contacts')->defaultItems(0)->columns(3)
                ->schema([
                    TextInput::make('id')->hidden()->dehydratedWhenHidden(),
                    TextInput::make('name')->required(),
                    TextInput::make('phone')->tel()->required()
                        ->prefix(fn (callable $get): ?string => FormMapper::countryPrefix($get('../../country_id')))
                        ->helperText('Any phone number. Type + and the code for a number in another country.')
                        ->rule(fn (callable $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                            if (filled($value) && ! Phones::isValid((string) $value, FormMapper::countryCode($get('../../country_id')))) {
                                $fail('Enter a valid phone number with the country code.');
                            }
                        }),
                    Select::make('relationship')->required()->native(false)
                        ->options(fn (?string $state): array => self::choices((array) config('task-logger.emergency_contact_relationships'), $state)),
                ]),
        ];
    }

    /** @return array<int, mixed> */
    private static function salary(): array
    {
        return [
            Section::make('First salary (optional)')->description('Recorded in the salary history. Later changes are new rows; history is never edited.')
                ->columns(2)->schema([
                    TextInput::make('salary.amount')->label('Amount (per month, major units)')->numeric()->minValue(0),
                    TextInput::make('salary.currency')->label('Currency (ISO 4217)')->length(3)->alpha()->rules([new IsoCurrency])
                        ->dehydrateStateUsing(fn (?string $state): ?string => $state ? mb_strtoupper($state) : null)
                        ->helperText('Defaults to the country currency.'),
                    DatePicker::make('salary.effective_date')->label('Effective date')->default(now()),
                    Textarea::make('salary.description')->label('Note')->columnSpanFull(),
                ]),
        ];
    }
}
