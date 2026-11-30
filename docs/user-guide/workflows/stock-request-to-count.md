# Workflow — Stock Request to Stock Count

> **Goal:** move stock to a CSR/agent, receive it, count it and reconcile.
> **Roles:** CSR/Agent (request/count), Supervisor (approve), Warehouse Manager (dispatch), Supervisor/Accountant (count approval).

## Workflow map

```text
CSR requests stock
      ↓
Supervisor approves
      ↓
Warehouse dispatches
      ↓
CSR receives
      ↓
Stock count → approval
```

---

## Sample data

| Field | Value |
|---|---|
| From | Central Lagos Warehouse |
| To | Chidi Nwosu (CSR) |
| Product | Elkris Oat Flour 650g |
| Quantity | 48 pieces |
| Warehouse before | 480 |
| Warehouse after dispatch | 432 |
| CSR after receipt | 48 |

---

## Steps

### 1. CSR requests stock

As **Chidi Nwosu**:

1. Open the CSR dashboard.
2. Click **Request Stock**.
3. Choose **From Warehouse = Central Lagos Warehouse**.
4. Add **Elkris Oat Flour 650g**, weight **650g**, quantity **48**.
5. Add notes: `Weekly stock for customer orders`.
6. Submit.

**Expected result:** transfer status **Requested**. The warehouse/supervisor sees it.

### 2. Supervisor approves

As **Tunde Balogun (Supervisor)**:

1. Open **Stock transfer approvals** or **Stock Transfers**.
2. Open the request.
3. Check the quantity.
4. Click **Approve**.

**Expected result:** status **Approved** (or **Requested** if your workflow dispatches without a separate approval).

### 3. Warehouse dispatches

As **Kunle Adebayo**:

1. Open **Pending Warehouse Dispatch Requests**.
2. Find the request for Chidi.
3. Check Central Lagos stock ≥ 48.
4. Click **Dispatch**.
5. Confirm.

**Expected result:** warehouse inventory **480 → 432**; status **Dispatched**.

### 4. CSR receives

As **Chidi**:

1. Open the transfer (or **Pending Dispatches**).
2. Click **Receive**.
3. Enter accepted **48**, rejected **0**.
4. Confirm.

**Expected result:** CSR stock **0 → 48**; status **Received**.

### 5. CSR submits stock count

> Requires **Settings → Order Settings → Stock at hand enabled**.

1. Click **Submit Stock Count**.
2. For Oat Flour 650g, system quantity **48**.
3. Enter physical count **48**.
4. Leave **additional count** off.
5. Submit.

**Expected result:** count status **Pending**.

### 6. Supervisor/Accountant approves count

1. Open the stock count approval widget.
2. Check the counted quantity.
3. Approve.

**Expected result:** count status **Approved**; stock matches the physical count.

---

## Verification

- [ ] Warehouse = 432
- [ ] CSR = 48
- [ ] Transfer = Received
- [ ] Stock count = Approved
- [ ] Stock ledger shows request, dispatch and receipt
- [ ] No negative stock

---

## Troubleshooting

| Problem | Fix |
|---|---|
| Insufficient warehouse stock | Reduce quantity or receive stock |
| Cannot dispatch | Check transfer status |
| Cannot receive | Ask warehouse to dispatch |
| Count action missing | Ask Admin to enable stock-at-hand |
| Count rejected | Read the reason, correct the count and resubmit |
