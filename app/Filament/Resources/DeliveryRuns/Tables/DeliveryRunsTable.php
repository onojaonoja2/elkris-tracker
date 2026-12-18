<?php

namespace App\Filament\Resources\DeliveryRuns\Tables;

use App\Enums\DeliveryRunStatus;
use App\Models\DeliveryRun;
use App\Services\DeliveryRunService;
use App\Support\PdfDownload;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

class DeliveryRunsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->label('Run #')
                    ->sortable(),

                TextColumn::make('run_date')
                    ->label('Run Date')
                    ->date('d/m/Y')
                    ->sortable(),

                TextColumn::make('driver.name')
                    ->label('Driver')
                    ->placeholder('Unassigned'),

                TextColumn::make('vehicle.plate_number')
                    ->label('Vehicle')
                    ->placeholder('Unassigned'),

                TextColumn::make('deliveryRoute.name')
                    ->label('Route')
                    ->placeholder('N/A'),

                TextColumn::make('provider_name')
                    ->label('Provider')
                    ->placeholder('In-house'),

                TextColumn::make('status')
                    ->badge()
                    ->color(fn (DeliveryRunStatus $state): string => $state->color()),

                TextColumn::make('stops_count')
                    ->label('Stops')
                    ->numeric(),

                TextColumn::make('delivered_stops_count')
                    ->label('Delivered')
                    ->numeric(),

                TextColumn::make('created_at')
                    ->label('Created')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('run_date', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->options(DeliveryRunStatus::class),

                Filter::make('run_date')
                    ->form([
                        DatePicker::make('from')
                            ->label('From')
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                        DatePicker::make('until')
                            ->label('Until')
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['from'] ?? null,
                                fn (Builder $query, string $date): Builder => $query->whereDate('run_date', '>=', $date),
                            )
                            ->when(
                                $data['until'] ?? null,
                                fn (Builder $query, string $date): Builder => $query->whereDate('run_date', '<=', $date),
                            );
                    }),
            ])
            ->recordActions([
                EditAction::make()
                    ->label(fn (DeliveryRun $record): string => $record->canBeEdited() ? 'Edit' : 'View'),

                Action::make('deliveryNote')
                    ->label('Delivery Note')
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('info')
                    ->action(function (DeliveryRun $record) {
                        $pdf = Pdf::loadView('pdf.delivery-note', [
                            'run' => $record->load([
                                'driver',
                                'vehicle',
                                'deliveryRoute',
                                'stops.deliverable',
                                'stops.proofOfDelivery',
                            ]),
                        ]);

                        return PdfDownload::stream($pdf, "delivery-note-{$record->id}.pdf");
                    }),

                Action::make('dispatch')
                    ->label('Dispatch')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->visible(fn (DeliveryRun $record): bool => $record->isPlanned())
                    ->action(function (DeliveryRun $record): void {
                        try {
                            DeliveryRunService::dispatch($record);
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Dispatch failed')
                                ->body(collect($exception->errors())->flatten()->implode(' '))
                                ->send();

                            return;
                        }

                        Notification::make()->success()->title('Delivery run dispatched')->send();
                    }),

                Action::make('complete')
                    ->label('Complete')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (DeliveryRun $record): bool => $record->isDispatched())
                    ->action(function (DeliveryRun $record): void {
                        try {
                            DeliveryRunService::complete($record);
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Completion failed')
                                ->body(collect($exception->errors())->flatten()->implode(' '))
                                ->send();

                            return;
                        }

                        Notification::make()->success()->title('Delivery run completed')->send();
                    }),

                Action::make('cancel')
                    ->label('Cancel')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->form([
                        Textarea::make('reason')
                            ->label('Cancellation Reason')
                            ->required(),
                    ])
                    ->visible(fn (DeliveryRun $record): bool => $record->canBeEdited())
                    ->action(function (DeliveryRun $record, array $data): void {
                        try {
                            DeliveryRunService::cancel($record, $data['reason']);
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Cancellation failed')
                                ->body(collect($exception->errors())->flatten()->implode(' '))
                                ->send();

                            return;
                        }

                        Notification::make()->success()->title('Delivery run cancelled')->send();
                    }),

                DeleteAction::make()
                    ->visible(fn (DeliveryRun $record): bool => $record->isPlanned()),
            ])
            ->toolbarActions([
                Action::make('export')
                    ->label('Export Delivery Report')
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('info')
                    ->action(function ($livewire) {
                        $query = $livewire->getFilteredTableQuery()
                            ->with(['driver', 'vehicle', 'deliveryRoute'])
                            ->orderBy('run_date');

                        return response()->streamDownload(function () use ($query): void {
                            $path = tempnam(sys_get_temp_dir(), 'delivery_report_').'.xlsx';
                            $writer = new Writer;
                            $writer->openToFile($path);

                            $writer->addRow(Row::fromValues([
                                'Run #',
                                'Run Date',
                                'Driver',
                                'Vehicle',
                                'Route',
                                'Provider',
                                'Status',
                                'Stops',
                                'Delivered',
                                'Failed',
                                'Returned',
                            ]));

                            $query->chunk(100, function ($runs) use ($writer): void {
                                foreach ($runs as $run) {
                                    $writer->addRow(Row::fromValues([
                                        $run->id,
                                        $run->run_date?->format('d/m/Y'),
                                        $run->driver?->name ?? 'Unassigned',
                                        $run->vehicle?->plate_number ?? 'Unassigned',
                                        $run->deliveryRoute?->name ?? 'N/A',
                                        $run->provider_name ?? 'In-house',
                                        $run->status->getLabel(),
                                        $run->stops()->count(),
                                        $run->stops()->where('status', 'delivered')->count(),
                                        $run->stops()->where('status', 'failed')->count(),
                                        $run->stops()->where('status', 'returned')->count(),
                                    ]));
                                }
                            });

                            $writer->close();

                            readfile($path);
                            unlink($path);
                        }, 'delivery-report-'.Carbon::now()->format('Ymd-His').'.xlsx', [
                            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        ]);
                    }),
            ]);
    }
}
