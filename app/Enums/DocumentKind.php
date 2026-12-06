<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum DocumentKind: string implements HasLabel
{
    case OrderPaymentProof = 'order_payment_proof';
    case SalesReceipt = 'sales_receipt';
    case SalesPaymentProof = 'sales_payment_proof';
    case SalesCreditAuthorization = 'sales_credit_authorization';
    case TrialOrderReceipt = 'trial_order_receipt';
    case CreditCollectionProof = 'credit_collection_proof';

    public function getLabel(): string
    {
        return match ($this) {
            self::OrderPaymentProof => 'Order Payment Proof',
            self::SalesReceipt => 'Sales Receipt',
            self::SalesPaymentProof => 'Sales Payment Proof',
            self::SalesCreditAuthorization => 'Credit Authorization',
            self::TrialOrderReceipt => 'Trial Order Receipt',
            self::CreditCollectionProof => 'Credit Collection Proof',
        };
    }
}
