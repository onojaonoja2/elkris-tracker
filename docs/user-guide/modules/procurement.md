# Procurement

> **Who uses this:** Procurement Officer, Warehouse Manager, Supervisor, Manager, General Manager, Accountant, General Accountant, Auditor, Admin
> **Last verified:** 27 November 2026

Procurement follows this chain:

**Purchase Requisition → Purchase Order → Goods Received Note → Supplier Invoice → Payment Voucher**

Shipments and landed costs can be added for imports.

---

## 1. Purchase requisitions

Path: **Purchase Requisitions**

A requisition is an internal request to buy.

1. Click **Create**.
2. Choose the requesting department/warehouse and supplier if known.
3. Add items: product, weight/quantity, estimated unit price.
4. Enter the reason.
5. Save as **Draft**.
6. Click **Submit**.

**Result:** status **Submitted**. A procurement approver reviews it.

### Actions

| Action | Result |
|---|---|
| **Submit** | Sends for approval |
| **Approve** | Status **Approved**; can be converted to a PO |
| **Reject** | Requires a reason |
| **Convert** | Creates a purchase order from the approved requisition |

Approvers: Manager, Accountant, General Accountant, Auditor, General Manager, Admin.

---

## 2. Purchase orders

Path: **Purchase Orders**

1. Click **Create**, or convert an approved requisition.
2. Choose **Supplier**, **Destination Warehouse** and source requisition if any.
3. Add items: product, quantity, unit price, tax rate.
4. Save as **Draft**.
5. Click **Submit**.
6. An approver clicks **Approve**. Orders above the procurement threshold require a General Accountant, Auditor, General Manager or Admin.
7. Click **Send** when the PO has been sent to the supplier.

### PO statuses

| Status | Meaning |
|---|---|
| **Draft** | Editable |
| **Pending Approval** | Waiting for a procurement approver |
| **Approved** | Approved, not yet sent |
| **Sent to Supplier** | Supplier has the PO |
| **Partially Received** | Some items received |
| **Received** | All items received |
| **Rejected** | Approval rejected |
| **Cancelled** | PO cancelled |
| **Closed** | Manually closed |

### Actions

**PDF**, **Submit**, **Approve**, **Reject**, **Send**, **Receive**, **Close**, **Cancel**.

---

## 3. Goods received notes (GRN)

Path: **Goods Received Notes**

1. Click **Create** and choose the **Purchase Order**.
2. Confirm the **Receiving Warehouse**.
3. Add the received items:
   - PO line
   - product
   - quantity received
   - quantity rejected
   - unit cost
   - batch number and status if used
4. Save as **Draft**.
5. Click **Post**.

**Result:** inventory increases, the PO receipt status updates, and the accounting entry posts (GRN accrual).

> **Common mistake:** Posting a GRN before checking the physical quantity and batch/expiry details.

---

## 4. Shipments and landed costs

### Shipments

Path: **Shipments**

Use for imports/consignments. Track:

- supplier and purchase order
- BL number
- vessel/transporter
- ETD/ETA
- port and customs status
- status: Planned, Booked, In Transit, At Port, Customs Clearance, Cleared, Received, Cancelled

Click **Status Update** to move the shipment through the stages.

### Landed costs

Path: **Landed Costs**

Use to allocate freight, clearing, duty and other costs to the shipment/PO lines.

1. Create a landed cost and choose the purchase order/shipment/supplier.
2. Add cost lines.
3. Choose the allocation method.
4. Save as **Draft**.
5. Click **Post** to capitalise the costs into inventory.

---

## 5. Supplier invoices

Path: **Invoices → Create** (type Purchase)

1. Choose **Supplier** (or enter a manual supplier name).
2. Enter the **Supplier Invoice No.**, invoice date and due date.
3. Link the **Purchase Order** and/or **Goods Receipt Note**.
4. Enter the WHT rate if applicable.
5. Add invoice lines: account, product, quantity, unit price, tax rate.
6. Save as **Draft**.
7. Click **Match** to compare the invoice to the PO/GRN.
8. Click **Post** to create the payable and journal entry.

**Result:** status **Posted** or **Partially Paid**. The supplier is owed the balance.

> **Common mistake:** Posting a purchase invoice without matching it to the PO/GRN. The match action highlights quantity/price differences.

---

## 6. Paying a supplier

Path: **Payment Vouchers → Create**

1. Choose **Type = Payment**.
2. Choose the supplier.
3. Enter the gross amount, WHT base and WHT rate if applicable.
4. Choose the bank/cash account.
5. Allocate the payment to the supplier invoice.
6. Save as **Draft**.
7. Click **Post**.

**Result:** the bank account is credited, the payable is reduced, and WHT payable is recorded where applicable.

### WHT example

| Field | Value |
|---|---|
| Gross amount | ₦864,000 |
| WHT base | ₦864,000 |
| WHT rate | 5% |
| WHT amount | ₦43,200 |
| Net payment | ₦820,800 |

> **Note:** Use the rate approved for your supplier/transaction. The system calculates the amount.

---

## 7. Sample exercise

1. Create a requisition for **Golden Grain Mills**, 480 pieces of Oat Flour 650g at an illustrative ₦1,800.
2. Submit and approve.
3. Convert to a purchase order, submit, approve and send.
4. Receive all 480 pieces into Central Lagos Warehouse and post the GRN.
5. Create and match the supplier invoice.
6. Pay the supplier with the applicable WHT and post the voucher.
7. Confirm stock increased and the payable reduced.

---

## 8. Common errors

| Error | Cause | Fix |
|---|---|---|
| Cannot approve PO | You are not a procurement approver | Ask Manager/Accountant/General Accountant/Auditor/GM/Admin |
| Cannot receive | PO not approved/sent | Check PO status |
| GRN does not match PO | Wrong PO line/quantity | Correct before posting |
| Invoice match fails | Quantity/price differs from PO/GRN | Resolve the difference or update the invoice |
| Payment exceeds invoice balance | Allocation too high | Reduce allocation |
| WHT not posted | WHT rate/base missing | Edit the draft voucher before posting |
