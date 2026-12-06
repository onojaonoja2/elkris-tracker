<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class BillOfMaterial extends Model implements Auditable
{
    use AuditableTrait, HasFactory;

    protected $fillable = [
        'code',
        'name',
        'product_type_id',
        'grammage',
        'output_quantity',
        'output_unit',
        'labor_cost',
        'overhead_cost',
        'is_active',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'grammage' => 'integer',
            'output_quantity' => 'decimal:4',
            'labor_cost' => 'decimal:2',
            'overhead_cost' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function productType(): BelongsTo
    {
        return $this->belongsTo(ProductType::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(BillOfMaterialItem::class);
    }

    public function productionRuns(): HasMany
    {
        return $this->hasMany(ProductionRun::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function standardMaterialCost(): float
    {
        $this->loadMissing('items');

        return round((float) $this->items->sum(fn (BillOfMaterialItem $item): float => $item->extendedQuantity() * (float) $item->unit_cost), 2);
    }

    public function standardTotalCost(): float
    {
        return round($this->standardMaterialCost() + (float) $this->labor_cost + (float) $this->overhead_cost, 2);
    }
}
