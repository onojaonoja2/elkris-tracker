<?php

namespace App\Filament\Resources\ProductionRuns\Schemas;

use App\Models\BillOfMaterial;
use App\Models\ProductType;
use App\Models\RawMaterial;
use App\Models\Warehouse;
use App\Services\BillOfMaterialService;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use stdClass;

class ProductionRunForm
{
    public static function configure(Schema $schema): Schema
    {
        $cache = self::getCache();

        $findProductType = function (mixed $id) use ($cache): ?ProductType {
            if (blank($id)) {
                return null;
            }

            $key = (string) $id;

            if (! array_key_exists($key, $cache->productTypes)) {
                $cache->productTypes[$key] = ProductType::find($id);
            }

            return $cache->productTypes[$key];
        };

        return $schema
            ->components([
                Select::make('bill_of_material_id')
                    ->label('Bill of Materials')
                    ->options(fn (): array => $cache->bomOptions ??= BillOfMaterial::query()->active()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->live()
                    ->afterStateUpdated(function (Set $set, mixed $state): void {
                        $bom = BillOfMaterial::query()->with('items')->find($state);

                        if (! $bom) {
                            return;
                        }

                        $set('product_type_id', $bom->product_type_id);
                        $set('grammage', $bom->grammage);
                        $set('output_name', $bom->name);
                        $set('output_quantity', (float) $bom->output_quantity);
                        $set('output_unit', $bom->output_unit);
                        $set('finished_quantity', (int) max(1, round((float) $bom->output_quantity)));
                        $set('raw_materials', collect(BillOfMaterialService::materialsForRun($bom, (float) $bom->output_quantity))
                            ->map(fn (array $material): array => [
                                'raw_material_id' => $material['raw_material_id'],
                                'quantity_used' => $material['quantity_used'],
                            ])
                            ->all());
                    })
                    ->helperText('Selecting a BOM pre-fills materials and output details. You can still adjust the actual quantities used.')
                    ->columnSpanFull(),

                TextInput::make('work_order_number')
                    ->label('Work Order Number')
                    ->helperText('Leave blank to generate automatically when a BOM is selected.')
                    ->maxLength(50),

                Repeater::make('raw_materials')
                    ->label('Raw Materials')
                    ->schema([
                        Select::make('raw_material_id')
                            ->label('Raw Material')
                            ->options(fn (): array => $cache->rawMaterialOptions ??= RawMaterial::where('is_active', true)->pluck('name', 'id')->all())
                            ->required()
                            ->searchable()
                            ->live(),

                        TextInput::make('quantity_used')
                            ->label('Quantity Used')
                            ->numeric()
                            ->required()
                            ->minValue(0.0001)
                            ->step(0.0001)
                            ->rules(['decimal:0,4'])
                            ->hint(fn (Get $get): ?string => self::stockHint(
                                $get('raw_material_id'),
                                $get('../../output_warehouse_id'),
                                $cache,
                            )),
                    ])
                    ->minItems(1)
                    ->addActionLabel('Add Raw Material')
                    ->defaultItems(1)
                    ->columns(2)
                    ->collapsible(),

                DatePicker::make('production_date')
                    ->label('Production Date')
                    ->required()
                    ->default(now()),

                TextInput::make('output_name')
                    ->label('Output Name')
                    ->required()
                    ->maxLength(200),

                TextInput::make('output_quantity')
                    ->label('Output Quantity')
                    ->numeric()
                    ->required()
                    ->minValue(0)
                    ->step(0.0001)
                    ->rules(['decimal:0,4']),

                TextInput::make('output_unit')
                    ->label('Output Unit')
                    ->required()
                    ->maxLength(50)
                    ->placeholder('e.g. units, cartons, bags'),

                Select::make('output_warehouse_id')
                    ->label('Output Warehouse')
                    ->helperText('Raw materials are consumed from and finished goods posted to this warehouse.')
                    ->options(fn (): array => $cache->warehouseOptions ??= Warehouse::withProductionModule()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                    ->default(function () use ($cache) {
                        if (! $cache->hasDefaultWarehouse) {
                            $cache->hasDefaultWarehouse = true;
                            $cache->defaultWarehouseId = Warehouse::withProductionModule()->where('is_active', true)->orderBy('id')->value('id');
                        }

                        return $cache->defaultWarehouseId;
                    })
                    ->searchable()
                    ->required()
                    ->live(),

                Select::make('product_type_id')
                    ->label('Finished Product')
                    ->helperText('Maps this run to finished-goods stock posted to the output warehouse on review.')
                    ->options(fn (): array => $cache->productTypeOptions ??= ProductType::where('is_active', true)->pluck('name', 'id')->all())
                    ->searchable()
                    ->required()
                    ->live()
                    ->afterStateUpdated(function (Set $set, Get $get) use ($findProductType): void {
                        $set('grammage', null);

                        $productType = $findProductType($get('product_type_id'));

                        if ($productType && blank($get('output_name'))) {
                            $set('output_name', $productType->name);
                        }
                    }),

                Select::make('grammage')
                    ->label('Weight (g)')
                    ->options(function (Get $get) use ($findProductType): array {
                        $productType = $findProductType($get('product_type_id'));

                        if (! $productType) {
                            return [];
                        }

                        return collect($productType->available_grammages)
                            ->map(fn ($g) => is_array($g) ? $g['grammage'] : $g)
                            ->mapWithKeys(fn ($g) => [(string) $g => $g.'g'])
                            ->toArray();
                    })
                    ->required()
                    ->searchable(),

                TextInput::make('finished_quantity')
                    ->label('Finished Quantity (pieces)')
                    ->helperText('Units credited to the production warehouse on review.')
                    ->numeric()
                    ->required()
                    ->minValue(1)
                    ->step(1)
                    ->rules(['integer', 'min:1']),

                Textarea::make('notes')
                    ->label('Production Notes')
                    ->rows(3)
                    ->maxLength(500)
                    ->columnSpanFull(),
            ]);
    }

    /**
     * Memoize form lookups for the duration of the current request.
     */
    protected static function getCache(): stdClass
    {
        $request = request();
        $cache = $request->attributes->get('production_run_form_cache');

        if (! $cache instanceof stdClass) {
            $cache = (object) [
                'bomOptions' => null,
                'rawMaterialOptions' => null,
                'warehouseOptions' => null,
                'productTypeOptions' => null,
                'defaultWarehouseId' => null,
                'hasDefaultWarehouse' => false,
                'productTypes' => [],
                'stockHints' => [],
            ];

            $request->attributes->set('production_run_form_cache', $cache);
        }

        return $cache;
    }

    protected static function stockHint(?int $rawMaterialId, mixed $outputWarehouseId, stdClass $cache): ?string
    {
        if (! $rawMaterialId) {
            return null;
        }

        $warehouseKey = 'warehouse:'.($outputWarehouseId ?: 'default');
        $hintKey = $warehouseKey.':material:'.$rawMaterialId;

        if (array_key_exists($hintKey, $cache->stockHints)) {
            return $cache->stockHints[$hintKey];
        }

        if (! array_key_exists($warehouseKey, $cache->stockHints)) {
            $cache->stockHints[$warehouseKey] = $outputWarehouseId
                ? Warehouse::find($outputWarehouseId)
                : Warehouse::withProductionModule()->where('is_active', true)->orderBy('id')->first();
        }

        $material = RawMaterial::with('stocks')->find($rawMaterialId);

        if (! $material) {
            return $cache->stockHints[$hintKey] = null;
        }

        $warehouse = $cache->stockHints[$warehouseKey];

        if ($warehouse instanceof Warehouse && $material->stocks->isNotEmpty()) {
            $available = (float) ($material->stocks->firstWhere('warehouse_id', $warehouse->id)?->quantity ?? 0);

            return $cache->stockHints[$hintKey] = "Available in {$warehouse->name}: {$available} {$material->unit_of_measure}";
        }

        return $cache->stockHints[$hintKey] = "Available: {$material->quantity} {$material->unit_of_measure}";
    }
}
