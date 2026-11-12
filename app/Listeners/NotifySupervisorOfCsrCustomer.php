<?php

namespace App\Listeners;

use App\Events\CustomerCreated;
use App\Services\NotificationService;

class NotifySupervisorOfCsrCustomer
{
    public function handle(CustomerCreated $event): void
    {
        $csr = $event->csr;
        $customer = $event->customer;

        $recipientIds = collect([$csr->lead_id, $csr->portfolio_agent_id])
            ->filter()
            ->unique();

        foreach ($recipientIds as $recipientId) {
            NotificationService::notifyUser(
                $recipientId,
                'new_csr_customer',
                'New CSR Customer',
                "CSR {$csr->name} added a new customer: {$customer->customer_name}.",
                $customer->id,
                'customer'
            );
        }
    }
}
