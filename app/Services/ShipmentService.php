<?php

namespace App\Services;

use App\Enums\ShipmentStatus;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class ShipmentService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function create(array $data, User $actor): Shipment
    {
        self::assertViewer($actor);

        $date = Carbon::parse($data['shipment_date'] ?? now());

        return Shipment::create([
            'number' => $data['number'] ?? DocumentNumberService::next('shipment', $date),
            'purchase_order_id' => $data['purchase_order_id'] ?? null,
            'supplier_id' => $data['supplier_id'] ?? null,
            'status' => $data['status'] ?? ShipmentStatus::Planned,
            'shipment_date' => $date->toDateString(),
            'etd' => isset($data['etd']) ? Carbon::parse($data['etd'])->toDateString() : null,
            'eta' => isset($data['eta']) ? Carbon::parse($data['eta'])->toDateString() : null,
            'arrival_date' => isset($data['arrival_date']) ? Carbon::parse($data['arrival_date'])->toDateString() : null,
            'clearance_date' => isset($data['clearance_date']) ? Carbon::parse($data['clearance_date'])->toDateString() : null,
            'received_date' => isset($data['received_date']) ? Carbon::parse($data['received_date'])->toDateString() : null,
            'bl_number' => $data['bl_number'] ?? null,
            'container_number' => $data['container_number'] ?? null,
            'vessel_name' => $data['vessel_name'] ?? null,
            'port_of_loading' => $data['port_of_loading'] ?? null,
            'port_of_discharge' => $data['port_of_discharge'] ?? null,
            'freight_cost' => round((float) ($data['freight_cost'] ?? 0), 2),
            'clearing_cost' => round((float) ($data['clearing_cost'] ?? 0), 2),
            'other_cost' => round((float) ($data['other_cost'] ?? 0), 2),
            'currency' => $data['currency'] ?? 'NGN',
            'notes' => $data['notes'] ?? null,
            'created_by' => $actor->id,
        ]);
    }

    public static function transition(Shipment $shipment, ShipmentStatus $status, User $actor): Shipment
    {
        self::assertViewer($actor);

        if ($shipment->status === ShipmentStatus::Received || $shipment->status === ShipmentStatus::Cancelled) {
            throw ValidationException::withMessages([
                'status' => 'This shipment is already closed.',
            ]);
        }

        $updates = ['status' => $status];

        if ($status === ShipmentStatus::AtPort && ! $shipment->arrival_date) {
            $updates['arrival_date'] = now()->toDateString();
        }

        if ($status === ShipmentStatus::Cleared && ! $shipment->clearance_date) {
            $updates['clearance_date'] = now()->toDateString();
        }

        if ($status === ShipmentStatus::Received && ! $shipment->received_date) {
            $updates['received_date'] = now()->toDateString();
        }

        $shipment->update($updates);

        return $shipment->fresh();
    }

    private static function assertViewer(User $actor): void
    {
        if (! $actor->isProcurementViewer()) {
            throw ValidationException::withMessages([
                'status' => 'You are not authorised to manage shipments.',
            ]);
        }
    }
}
