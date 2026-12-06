<?php

namespace App\Filament\Resources\PayrollRuns\RelationManagers;

use App\Models\PayrollItem;
use App\Services\PayrollDocumentExporter;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PayrollItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $title = 'Payroll Items';

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('employee_name')
            ->columns([
                TextColumn::make('employee_number')->label('Employee No.')->searchable(),
                TextColumn::make('employee_name')->label('Employee')->searchable(),
                TextColumn::make('department')->placeholder('-')->toggleable(),
                TextColumn::make('gross_salary')->money('NGN'),
                TextColumn::make('paye')->money('NGN'),
                TextColumn::make('pension_employee')->label('Pension')->money('NGN'),
                TextColumn::make('nhf')->money('NGN'),
                TextColumn::make('other_deductions')->label('Other')->money('NGN')->toggleable(),
                TextColumn::make('net_pay')->money('NGN'),
            ])
            ->defaultSort('employee_number')
            ->recordActions([
                Action::make('payslip')
                    ->label('Payslip')
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('gray')
                    ->visible(fn (): bool => auth()->user()?->isPayrollViewer() ?? false)
                    ->action(fn (PayrollItem $record) => PayrollDocumentExporter::payslip($record)),
            ]);
    }
}
