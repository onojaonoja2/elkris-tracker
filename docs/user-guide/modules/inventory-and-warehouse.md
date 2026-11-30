# Inventory & Warehouse

> **Who uses this:** Warehouse Manager, Production Management, Supervisor, Manager, Admin; CSRs/Sales for stock requests and counts
> **Last verified:** 27 November 2026

Inventory exists in three places:

- **Warehouse inventory** — stock held in a warehouse.
- **Agent stock** — stock at hand for a CSR, Sales, Open Market or Retail Market user.
- **Stock batches** — costed batches/expiry tracking behind warehouse stock.

Every movement should be recorded through a transfer, count, adjustment, sale, production run or repack. Do not edit stock directly.

---

## 1. Stock transfer types

| Request | Who starts it | Purpose |
|---|---|---|
| Warehouse → Agent | Agent, Sales, Supervisor | Send stock to an agent |
| Agent → Warehouse | Warehouse Manager/Supervisor | Collect stock from an agent |
| Warehouse → Warehouse | Warehouse Manager | Rebalance stock |
| Agent → Agent/CSR | Supervisor/Manager | Reassign stock |

### Transfer statuses

| Status | Meaning |
|---|---|
| **Draft** | Created but not submitted |
| **Requested** | Waiting for approval/dispatch |
| **Approved** | Approved, waiting for dispatch |
| **Dispatched** | Stock left the source |
| **Received** | Destination confirmed receipt |
| **Collected** | Agent stock collected for reassignment |
| **Cancelled** | Request cancelled/rejected |

### Request stock as a CSR/agent

1. Open **Stock Transfers → Request from Warehouse** (or **Request Stock** on the dashboard).
2. Choose the source warehouse.
3. Add products, weights and quantities.
4. Add notes.
5. Submit.

**Result:** status **Requested**. The supervisor/warehouse sees the request.

### Approve and dispatch

1. Supervisor/Accountant approves the request where required.
2. Warehouse Manager opens **Pending Warehouse Dispatch Requests**.
3. Click **Dispatch**.
4. Confirm.

**Result:** source warehouse stock reduces; status **Dispatched**.

### Receive stock

1. Open the dispatched transfer.
2. Click **Receive**.
3. Enter accepted and rejected quantities.
4. Add a rejection reason if needed.
5. Confirm.

**Result:** accepted stock moves to the agent/destination; status **Received**.

> **Common mistake:** Receiving without checking the physical quantity. Rejected quantities must be recorded.

### Resolve rejected items

If items are rejected at receipt, use **Resolve Rejections** to decide whether to return, replace or accept the rejected stock.

---

## 2. Stock counts

Path: **Warehouse Dashboard → Submit Stock Count** or **CSR Dashboard → Submit Stock Count**

> **Setting:** The action only appears when **Settings → Order Settings → Stock at hand enabled** is on.

1. Review the system quantity for each product.
2. Enter the **Physical Stock Count**.
3. Tick **This is an additional count** if you are adding stock on top of existing quantities (for example, a delivery not yet recorded).
4. Add notes.
5. Submit.

**Result:** status **Pending**. A supervisor/accountant reviews it.

### Approval behaviour

- **Initial count:** replaces the system quantity with the counted quantity.
- **Additional count:** adds the counted quantity on top of the system quantity.
- **Rejected count:** no stock change; the reason is recorded.

> **Common mistake:** Using an initial count when you meant to add new stock. This replaces the whole stock figure.

---

## 3. Stock adjustments

Path: **Stock Adjustments**

Use for write-offs, corrections and found stock that are not a normal transfer or sale.

1. Click **Create**.
2. Choose the **Warehouse**.
3. Choose **Type**: Increase or Decrease.
4. Enter the reason and notes.
5. Add adjustment lines: product, weight, quantity, unit cost, batch number if known.
6. Save.

**Result:** status **Pending**. A manager/accountant approves or rejects it. Approval updates inventory and posts the accounting entry.

> **Common mistake:** Using stock adjustment instead of a stock count for a physical count variance. Counts replace/increment; adjustments record a specific write-on/write-off.

---

## 4. Damaged stock and warehouse returns

### Damaged stock

Path: **Warehouse Dashboard → Damaged Stock** or **Damaged Stock** page

1. Choose the product, weight and quantity.
2. Choose the damage source.
3. Enter the reason.
4. Save.

Damaged stock moves through supervisor/accountant review and disposition. The stock is not available for sale.

### Warehouse return

Path: **Warehouse Returns**

Use when stock must be returned from an agent to a warehouse.

1. Choose the agent/warehouse, product and quantity.
2. Enter the reason.
3. Submit.
4. An approver clicks **Approve**.

**Result:** the agent’s stock reduces and the warehouse stock increases immediately on approval.

---

## 5. Repacks

Path: **Warehouse Dashboard → Repack Stock**

Use when bulk stock is converted into sellable SKUs, for example a 5kg bag into 650g packs.

1. Choose the **From Product** and weight.
2. Enter the **From Quantity**.
3. Choose the **To Product** and weight.
4. Enter the **To Quantity**.
5. Save.

**Result:** source stock reduces and output stock increases. Both sides are recorded in the stock ledger.

> **Common mistake:** Repacking without a yield check. The output quantity must reflect the actual pieces produced.

---

## 6. Raw materials

Available only for warehouses with the **Raw Material Module**.

| Action | Use |
|---|---|
| **Receive Raw Materials** | Record supplier/transfer receipts |
| **Dispatch Raw Material** | Send raw materials to production |
| **Raw Materials** | Master list and current stock |
| **Raw Material Receipts** | Receipt history |

Raw material stock is separate from finished goods. Production consumes raw materials through a production run.

---

## 7. Inventory valuation and stock ledger

- **Inventory Valuation** shows warehouse stock value, including batches and costing.
- **Stock Transactions** is the movement ledger: disbursed/received quantities, dates, users and references.

Use the ledger to investigate:

- a negative stock balance;
- a missing dispatch;
- a sale that did not deduct stock;
- a batch/valuation difference.

---

## 8. Sample exercise

1. Confirm **Central Lagos Warehouse** has 480 pieces of Oat Flour 650g.
2. As **Chidi Nwosu**, request 48 pieces.
3. As **Supervisor**, approve the request.
4. As **Kunle Adebayo**, dispatch.
5. As Chidi, receive 48 pieces.
6. Confirm warehouse = 432, Chidi = 48.
7. Submit a stock count for Chidi and approve it.

**Expected result:** stock balances match the physical count and the stock ledger shows the request, dispatch and receipt.

---

## 9. Common errors

| Error | Cause | Fix |
|---|---|---|
| “Insufficient warehouse stock” | Requested more than available | Reduce quantity or receive stock |
| Cannot dispatch | Transfer not requested/approved | Check status |
| Cannot receive | Transfer not dispatched | Ask the warehouse to dispatch |
| Stock count action missing | Stock-at-hand setting off | Ask Admin to enable it |
| Negative stock | Sale/transfer before receipt | Investigate the ledger and adjust |
| Batch mismatch | Inventory and batch quantities differ | Run inventory reconciliation |
