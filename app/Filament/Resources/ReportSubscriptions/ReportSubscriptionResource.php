<?php

namespace App\Filament\Resources\ReportSubscriptions;

use App\Enums\ReportFormat;
use App\Enums\ReportFrequency;
use App\Enums\ReportType;
use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Navigation\HidesFinanceNavigationFromSupervisors;
use App\Filament\Resources\ReportSubscriptions\Pages\CreateReportSubscription;
use App\Filament\Resources\ReportSubscriptions\Pages\EditReportSubscription;
use App\Filament\Resources\ReportSubscriptions\Pages\ListReportSubscriptions;
use App\Models\ReportSubscription;
use App\Services\ScheduledReportService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class ReportSubscriptionResource extends Resource
{
    use HasRoleBasedNavigationGroup;
    use HidesFinanceNavigationFromSupervisors;

    protected static ?string $model = ReportSubscription::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static ?string $navigationLabel = 'Scheduled Reports';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 124;

    protected static array $navigationRoles = [
        'admin',
        'general_manager',
        'manager',
        'accountant',
        'general_accountant',
        'auditor',
    ];

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->required()
                ->maxLength(255),
            Select::make('report_type')
                ->label('Report')
                ->options(ReportType::class)
                ->required(),
            Select::make('frequency')
                ->options(ReportFrequency::class)
                ->default(ReportFrequency::Monthly->value)
                ->required(),
            Select::make('format')
                ->options(ReportFormat::class)
                ->default(ReportFormat::Xlsx->value)
                ->required(),
            TextInput::make('recipients')
                ->label('Email Recipients')
                ->helperText('Comma-separated email addresses. Leave blank to only receive an in-app notification.')
                ->maxLength(1000)
                ->columnSpanFull(),
            Toggle::make('is_active')
                ->label('Active')
                ->default(true),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('report_type')->label('Report')->badge()->sortable(),
                TextColumn::make('frequency')->badge()->sortable(),
                TextColumn::make('format')->badge(),
                TextColumn::make('recipients')->limit(30)->placeholder('In-app only')->toggleable(),
                IconColumn::make('is_active')->label('Active')->boolean(),
                TextColumn::make('last_run_at')->dateTime('d/m/Y H:i')->placeholder('—')->sortable(),
                TextColumn::make('next_run_at')->dateTime('d/m/Y H:i')->placeholder('—')->sortable(),
                TextColumn::make('last_status')->badge()->placeholder('—'),
            ])
            ->defaultSort('next_run_at')
            ->recordActions([
                EditAction::make(),
                Action::make('runNow')
                    ->label('Run Now')
                    ->icon('heroicon-o-play')
                    ->color('success')
                    ->requiresConfirmation()
                    ->action(function (ReportSubscription $record): void {
                        try {
                            $path = ScheduledReportService::run($record, true);
                        } catch (ValidationException|\Throwable $exception) {
                            Notification::make()->danger()->title('Report failed')->body($exception->getMessage())->send();

                            return;
                        }

                        Notification::make()->success()->title('Report generated')->body($path)->send();
                    }),
            ]);
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->hasAnyRole([
            'admin', 'general_manager', 'manager', 'accountant', 'general_accountant',
            'auditor', 'supervisor',
        ]) ?? false;
    }

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canViewAny() && $record->user_id === auth()->id();
    }

    public static function canDelete(Model $record): bool
    {
        return static::canEdit($record);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListReportSubscriptions::route('/'),
            'create' => CreateReportSubscription::route('/create'),
            'edit' => EditReportSubscription::route('/{record}/edit'),
        ];
    }
}
