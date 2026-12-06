# Orders & Sales

> **Who uses this:** Sales, CSR, Merchandiser, Supervisor, ASM, Regional Manager, Accountant, General Accountant, Manager, Admin; read-only for other roles where linked
> **Last verified:** 6 December 2026

This module covers the two related records:

- **Orders** — a customer order that is assigned, paid, dispatched and delivered.
- **Sales records** — a direct sale (cash or credit) recorded by a CSR, Merchandiser, Open Market, Retail Market, Sales or Admin.

---

## 1. Order lifecycle

| Status | Meaning |
|---|---|
| **Pending** | Created, not yet assigned |
| **Assigned** | Assigned to a CSR and awaiting acceptance |
| **Dispatched** | Stock has been dispatched / order is on the way |
| **Delivered** | Delivery confirmed; stock and balance updated |
| **Cancelled** | Order cancelled |

### Assignment status

| Status | Meaning |
|---|---|
| **None** | Not assigned |
| **Assigned** | Waiting for the CSR to accept |
| **Accepted** | CSR accepted and can process payment/delivery |
| **Rejected** | CSR returned the assignment |
| **Delivered** | Delivery completed |

---

## 2. Create an order

### From a customer record

1. Open **Customers** and choose the customer.
2. Open the **Orders** relation tab.
3. Click **Create**.
4. Choose the **Status** (normally **Pending**).
5. Set **Expected Delivery Date**.
6. Add **Order Items**:
   - product
   - weight
   - cartons and/or units
   - unit price
   - optional carton price
   - optional promotion
7. Confirm the **Total Price**.
8. Save.

### From the Sales dashboard

1. Click **Initiate Order**.
2. Select an existing customer or enter a new customer name/phone.
3. Enter delivery details.
4. Add order items.
5. Save.

> **Common mistake:** Typing a carton price instead of a unit price. The line total uses the unit price and the carton quantity.

### Sample order

| Field | Value |
|---|---|
| Customer | Amina Bello |
| Product | Elkris Oat Flour 650g |
| Cartons | 2 |
| Pieces | 0 |
| Total pieces | 48 |
| Unit price | ₦2,500 |
| Total | ₦120,000 |
| Expected delivery | 3 working days |

---

## 3. Assign an order to a CSR

### Lead/Rep/Sales

1. Open the pending order.
2. Click **Assign to CSR**.
3. Choose the CSR.
4. Add delivery notes if needed.
5. Click **Assign**.

### The stock gate

Before the assignment is created, the system checks the CSR’s **stock at hand**.

- Enough stock → assignment succeeds, status becomes **Assigned**.
- Not enough stock → assignment is blocked with a message like:

> Order #101 cannot be assigned. Insufficient stock for: Elkris Oat Flour 650g (required 48, available 40).

The order stays **Pending** and does not appear for CSR acceptance.

### Resolve a blocked assignment

1. The CSR requests stock from a warehouse.
2. The warehouse dispatches.
3. The CSR receives the stock.
4. The assigner tries the assignment again.

> **Important:** The check is against the CSR’s stock-at-hand, not the warehouse. Warehouse stock alone does not satisfy the assignment.

### CSR accepts or rejects

1. Open **Orders Assigned to Me**.
2. Check the **Stock** badge.
3. Click **Accept** or **Reject**.
4. If rejecting, enter a reason.

If stock changed after assignment, the badge shows **Awaiting stock** and **Accept** is hidden. Request/receive stock or reject the assignment.

[SCREENSHOT: CSR dashboard — Orders Assigned to Me with Stock badge and Accept/Reject]

---

## 4. Payment proof and verification

### Upload payment proof

Who can upload: Admin, Sales, Rep, Team Lead, or the assigned CSR (on an accepted order).

1. Open the order.
2. Click **Upload Payment Proof**.
3. Choose the file.
4. Save.

### Verify or reject payment

Finance reviewers (Accountant, General Accountant, Manager, General Manager, Admin) can:

- **Verify Payment** — clears the order for delivery.
- **Reject Payment** — requires a reason.

### Replace proof

Eligible roles can click **View Payment Proof → Replace Proof** to correct an unreadable/incorrect upload.

> **Duplicate rule:** The same agent cannot use the same file on another order or sale. The system checks file content, not the filename.

**Sample proof:** `amina-bello-transfer.pdf`, uploaded by Chidi Nwosu.

---

## 5. Deliver an order

### CSR path

1. Open **Orders Assigned to Me**.
2. Confirm the order is **Accepted** and has a payment proof.
3. If payment verification is required, wait for **Verified**.
4. Click **Confirm Delivery**.
5. Confirm.

**Result:** order becomes **Delivered**, CSR stock reduces, and the CSR’s stock balance is credited.

### Sales path

1. Open **Pending Orders**.
2. Click **Process**.
3. Confirm delivery.

**Result:** stock is deducted from the sales user’s inventory (or the warehouse dispatch is consumed) and the order becomes **Delivered**.

### Warehouse route

If the order is not in the agent’s stock:

1. Click **Fulfill from Warehouse**.
2. Choose the warehouse.
3. The warehouse manager dispatches.
4. The agent receives the stock.
5. Process/confirm delivery.

> **Common mistake:** Pressing **Confirm Delivery** without a payment proof. The action is blocked.
> **Common mistake:** Processing an order before the warehouse dispatch is received. The stock check fails.

---

## 6. Sales records

### Cash sale

1. Open **Sales Records → Create** (or click **New Sales Record** on the dashboard).
2. Leave **Credit Sale?** off.
3. Select or create the customer.
4. Choose the **Stock Source** if shown:
   - **Deduct from stock at hand**
   - **Request stock from warehouse**
   - **Distributor inventory** (merchandisers assigned to a distributor)
   - **Mini warehouse** (merchandisers or agents with a mini warehouse)
5. Add products, cartons/units and prices.
6. Upload the payment receipt/slip.
7. Save.

**Result:** stock is deducted. The record is **Pending** for finance approval.

### Credit sale

1. Turn on **Credit Sale?**.
2. Select an existing customer or enter name/phone.
3. Set the **Expected Collection Date**.
4. Add products.
5. Upload the **Credit Authorization Document**.
6. Save.

**Result:** stock is deducted, the record is **Pending**, and it requires Supervisor (CSR) and Accountant approval.

### Approval flow

| Sale creator | Approval path |
|---|---|
| CSR | Supervisor → Accountant/General Accountant |
| Merchandiser | Any scoped Supervisor, ASM or Regional Manager; Accountant may flag only |
| Open Market / Retail Market | Accountant/General Accountant |
| Warehouse direct sale | Accountant/General Accountant |
| Mini warehouse direct sale | Accountant/General Accountant |

### Merchandiser sales and accountant flags

Merchandiser sales use a separate field-approval path:

1. The merchandiser submits the sale.
2. A Supervisor, ASM or RM within scope approves or rejects it.
3. The Accountant may **flag** the sale with an issue.
4. The ASM clarifies with the merchandiser.
5. The field approver clears the flag and completes the sale.

The Accountant cannot approve or reject a merchandiser sale.

### Distributor inventory sales

When a merchandiser sells from a distributor:

- The sale records the distributor and deducts distributor inventory immediately.
- Rejecting the sale restores the distributor inventory.
- The distributor must have an Accountant-approved stock count before selling.
- Every movement is written to the stock ledger.

### Sample cash sale

| Field | Value |
|---|---|
| Customer | Amina Bello |
| Product | Oat Flour 650g |
| Quantity | 10 pieces |
| Unit price | ₦2,500 |
| Total | ₦25,000 |
| Receipt | `amina-bello-25k.pdf` |

### Sample credit sale

| Field | Value |
|---|---|
| Customer | John Okafor |
| Product | Oat Flour 650g |
| Quantity | 10 |
| Total | ₦25,000 |
| Expected collection | 14 days |
| Credit authorization | `john-okafor-credit-authorization.pdf` |

---

## 7. Credit collections

1. Open an approved credit sale.
2. Click **Add Collection** / **Mark as Collected**.
3. Enter the amount received.
4. Upload the payment proof.
5. Save.

**Result:**

- the outstanding balance reduces;
- a receipt voucher may be created;
- when the balance reaches zero, the sale is **Collected** and the agent’s stock balance is credited.

> **Common mistake:** Recording a collection without a proof, or recording more than the outstanding balance.

---

## 8. Sales record deletion (Admin only)

1. Open **Sales Records**.
2. Click **Delete** on the row, or tick rows and use **Delete Sales Records**.
3. Enter a reason.
4. Confirm.

**What is reversed:**

- agent stock / warehouse inventory
- stock batches and stock ledger
- stock transfers
- agent stock balance
- invoices (voided)
- payment vouchers (cancelled/reversed)
- credit notes (voided)
- credit collections
- uploaded files
- notifications and audit rows

**Blocked when:**

- the current accounting period is closed;
- stock cannot be reversed because the agent/warehouse no longer holds it;
- the transfer is in an unreconciled collected state.

> **Admin only:** Only the Administrator can delete a sales record. Use **Void** or **Credit Note** for normal finance corrections.

---

## 9. Duplicate upload rules

The system blocks the same agent from reusing a file across:

- orders
- sales receipts
- sales payment proofs
- credit authorizations
- trial orders
- credit collections

If blocked, upload a different file. For old (legacy) duplicates, ask the Admin to approve them under **Settings → Upload Audit**.

---

## 10. Common errors

| Error | Cause | Fix |
|---|---|---|
| “Insufficient stock” on assignment | CSR stock below order quantity | Request/receive stock first |
| Accept button missing | Stock changed after assignment | Reject and reassign after stock arrives |
| “A payment proof must be uploaded” | Delivery attempted without proof | Upload proof |
| “Payment must be verified” | Finance has not verified | Ask Accountant |
| “Only pending sales records can be approved” | Record already approved/rejected | Open the correct status |
| “Supervisor approval required” | CSR sale not yet approved by Supervisor | Send to Supervisor |
| Duplicate upload message | Same file content already used | Upload a different file |
| Sales record delete blocked | Closed period or stock issue | Reopen period / reconcile stock |

---

## 11. Sample exercise

1. As **Chidi Nwosu**, request and receive 48 pieces of Oat Flour 650g.
2. As **Ngozi Eze**, assign Order #101 (48 pieces) to Chidi.
3. As Chidi, accept, upload the payment proof and confirm delivery.
4. Confirm the order is **Delivered**, Chidi’s stock is 0 and his balance increased by ₦120,000.
5. Create a credit sale for **John Okafor** and take it through Supervisor and Accountant approval.
6. Record a ₦10,000 collection, then the ₦15,000 balance.
