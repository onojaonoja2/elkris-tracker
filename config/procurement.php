<?php

return [

    'po_approval_threshold' => env('PROCUREMENT_PO_APPROVAL_THRESHOLD', 1000000),

    'invoice_match_tolerance_percent' => env('PROCUREMENT_INVOICE_TOLERANCE_PERCENT', 2),

    'document_prefixes' => [
        'supplier' => 'SUP',
        'purchase_requisition' => 'PR',
        'work_order' => 'WO',
        'bill_of_material' => 'BOM',
        'purchase_order' => 'PO',
        'goods_receipt_note' => 'GRN',
        'shipment' => 'SHP',
        'landed_cost' => 'LC',
    ],

];
