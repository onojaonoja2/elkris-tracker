<?php

namespace App\Services;

use App\Models\Customer;

class CustomerResolver
{
    public static function resolveForCreditSale(
        ?int $customerId,
        ?string $customerName,
        ?string $customerPhone,
        ?int $agentId = null,
        ?int $stateId = null,
    ): ?Customer {
        return self::resolveOrCreate(
            $customerId,
            $customerName,
            $customerPhone,
            $agentId,
            $stateId,
            'Credit Customer',
        );
    }

    /**
     * Resolve an existing customer or create one from the details entered on
     * a finance document.
     */
    public static function resolveOrCreate(
        ?int $customerId,
        ?string $customerName,
        ?string $customerPhone = null,
        ?int $agentId = null,
        ?int $stateId = null,
        string $fallbackName = 'Customer',
    ): ?Customer {
        if ($customerId) {
            $customer = Customer::find($customerId);

            if ($customer) {
                return $customer;
            }
        }

        $phone = self::normalisePhone($customerPhone);
        $name = filled($customerName) ? trim($customerName) : null;

        $customer = null;

        if ($phone) {
            $customer = Customer::query()->where('phone_number', $phone)->first();
        }

        if (! $customer && $name) {
            $customer = Customer::query()->where('customer_name', $name)->first();
        }

        if ($customer) {
            return $customer;
        }

        if (! $name && ! $phone) {
            return null;
        }

        return Customer::create([
            'customer_name' => $name ?? $fallbackName,
            'phone_number' => $phone,
            'agent_id' => $agentId,
            'state_id' => $stateId,
        ]);
    }

    public static function normalisePhone(?string $phone): ?string
    {
        if (blank($phone)) {
            return null;
        }

        $digits = preg_replace('/[^0-9]/', '', $phone);

        if ($digits === '') {
            return null;
        }

        if (strlen($digits) === 10) {
            $digits = '0'.$digits;
        }

        return $digits;
    }
}
