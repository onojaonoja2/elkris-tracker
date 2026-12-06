<?php

namespace App\Filament\Resources\Employees;

use App\Enums\EmployeeStatus;
use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Resources\Employees\Pages\CreateEmployee;
use App\Filament\Resources\Employees\Pages\EditEmployee;
use App\Filament\Resources\Employees\Pages\ListEmployees;
use App\Models\Employee;
use App\Rules\ElevenDigitPhoneNumber;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class EmployeeResource extends Resource
{
    use HasRoleBasedNavigationGroup;

    protected static ?string $model = Employee::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $navigationLabel = 'Employees';

    protected static ?string $recordTitleAttribute = 'employee_number';

    protected static ?int $navigationSort = 129;

    protected static array $navigationRoles = [
        'admin',
        'general_manager',
        'manager',
        'accountant',
        'general_accountant',
        'auditor',
        'hr',
    ];

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Employee')
                ->schema([
                    TextInput::make('employee_number')
                        ->required()
                        ->maxLength(50)
                        ->default(fn (): string => 'EMP-'.now()->format('Ym').'-'.strtoupper(substr(uniqid(), -3))),
                    TextInput::make('first_name')->required()->maxLength(100),
                    TextInput::make('last_name')->required()->maxLength(100),
                    TextInput::make('email')->email()->maxLength(255),
                    TextInput::make('phone')->tel()->maxLength(11)->rule(new ElevenDigitPhoneNumber),
                    TextInput::make('department')->maxLength(100),
                    TextInput::make('job_title')->maxLength(100),
                    DatePicker::make('employment_date')
                        ->native(false)
                        ->displayFormat('d/m/Y'),
                    Select::make('status')
                        ->options(EmployeeStatus::class)
                        ->default(EmployeeStatus::Active->value)
                        ->required(),
                ])
                ->columns(3),
            Section::make('Salary & Statutory')
                ->schema([
                    TextInput::make('basic_salary')->numeric()->prefix('₦')->minValue(0)->default(0)->required(),
                    TextInput::make('housing_allowance')->numeric()->prefix('₦')->minValue(0)->default(0),
                    TextInput::make('transport_allowance')->numeric()->prefix('₦')->minValue(0)->default(0),
                    TextInput::make('other_allowances')->numeric()->prefix('₦')->minValue(0)->default(0),
                    Toggle::make('pension_enabled')->label('Pension (PRA 2014)')->default(true),
                    Toggle::make('nhf_enabled')->label('National Housing Fund')->default(true),
                ])
                ->columns(3),
            Section::make('Bank & Tax')
                ->schema([
                    TextInput::make('bank_name')->maxLength(100),
                    TextInput::make('bank_account_number')->maxLength(30),
                    TextInput::make('tax_id')->label('Tax Identification Number')->maxLength(50),
                    Textarea::make('notes')->rows(2)->columnSpanFull(),
                ])
                ->columns(3),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('employee_number')->searchable()->sortable(),
                TextColumn::make('last_name')->label('Employee')->formatStateUsing(fn (Employee $record): string => $record->fullName())->searchable(['first_name', 'last_name'])->sortable('last_name'),
                TextColumn::make('department')->placeholder('-')->toggleable()->sortable(),
                TextColumn::make('job_title')->label('Job Title')->placeholder('-')->toggleable(),
                TextColumn::make('gross_salary')
                    ->label('Gross Salary')
                    ->state(fn (Employee $record): float => $record->grossSalary())
                    ->money('NGN'),
                IconColumn::make('pension_enabled')->label('Pension')->boolean()->toggleable(),
                IconColumn::make('nhf_enabled')->label('NHF')->boolean()->toggleable(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (EmployeeStatus $state): string => $state->color())
                    ->sortable(),
            ])
            ->defaultSort('employee_number')
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->isPayrollViewer() ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->isPayrollViewer() ?? false;
    }

    public static function canEdit(Model $record): bool
    {
        return auth()->user()?->isPayrollViewer() ?? false;
    }

    public static function canDelete(Model $record): bool
    {
        return auth()->user()?->hasAnyRole(['admin', 'general_manager']) ?? false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEmployees::route('/'),
            'create' => CreateEmployee::route('/create'),
            'edit' => EditEmployee::route('/{record}/edit'),
        ];
    }
}
