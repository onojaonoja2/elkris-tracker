# Workflow — Order to Delivery

> **Goal:** take a customer order from creation to a verified, delivered sale.
> **Roles:** CSR (create/assign/accept/deliver), Lead/Rep/Sales (assign), Finance (verify), Warehouse (dispatch if needed).

## Workflow map

```text
Order created
      ↓
CSR stock available? ── No → Request/receive stock → retry
      ↓ Yes
Assign to CSR → CSR accepts
      ↓
Upload payment proof → Finance verifies
      ↓
Confirm delivery → stock deducted, balance credited
```

---

## Sample data

| Field | Value |
|---|---|
| Order # | 101 |
| Customer | Amina Bello |
| Product | Elkris Oat Flour 650g |
| Quantity | 2 cartons = 48 pieces |
| Unit price | ₦2,500 |
| Total | ₦120,000 |
| CSR | Chidi Nwosu |
| Payment proof | `amina-bello-transfer.pdf` |
| Payment option | Bank transfer |

---

## Scenario A — CSR already has stock

### 1. Confirm stock

As **Chidi Nwosu**:

1. Open the CSR dashboard.
2. Confirm **Stock at Hand** shows at least **48 pieces** of Oat Flour 650g.

If not, follow [Stock Request to Stock Count](stock-request-to-count.md) first.

### 2. Create or assign the order

As **Ngozi Eze (Team Lead)** or **Sade Ojo (Sales)**:

1. Open **Assign Orders to CSR**.
2. Find Order #101 for Amina Bello.
3. Click **Assign to CSR**.
4. Choose **Chidi Nwosu**.
5. Add delivery notes if needed.
6. Click **Assign**.

**Expected result:** status **Assigned**. Chidi’s dashboard shows the order with **Stock = Ready**.

### 3. CSR accepts

As **Chidi**:

1. Open **Orders Assigned to Me**.
2. Click **Accept**.

**Expected result:** assignment status **Accepted**.

### 4. Upload payment proof

1. Click **Upload Payment Proof**.
2. Upload `amina-bello-transfer.pdf`.
3. Save.

**Expected result:** payment proof shows **Uploaded**; payment verification shows **Pending Verification** if required.

### 5. Finance verifies

As **Amaka Iwu (Accountant)**:

1. Open **Orders**.
2. Find Order #101.
3. Click **Verify Payment**.
4. Confirm.

**Expected result:** payment verification **Verified**.

### 6. Confirm delivery

As **Chidi**:

1. Open the order.
2. Click **Confirm Delivery**.
3. Confirm.

**Expected result:**

- order status **Delivered**;
- Chidi’s stock reduces by 48;
- Chidi’s stock balance increases by ₦120,000;
- the order appears in the customer’s lifetime purchases.

---

## Scenario B — CSR does not have enough stock

### 1. Assignment attempt

As **Ngozi Eze**:

1. Assign Order #101 to Chidi.
2. Chidi has only **40 pieces**.

**Expected result:** the assignment is blocked:

> Order #101 cannot be assigned. Insufficient stock for: Elkris Oat Flour 650g (required 48, available 40).

The order remains **Pending** and does **not** appear on Chidi’s dashboard.

### 2. Resolve

1. Chidi requests 48 pieces from Central Lagos Warehouse.
2. Supervisor approves.
3. Warehouse dispatches.
4. Chidi receives.
5. Ngozi assigns the order again.

---

## Scenario C — stock must come from a warehouse

### 1. Route the order

As **Sade Ojo (Sales)** or **Ngozi Eze**:

1. Open the pending order.
2. Click **Fulfill from Warehouse**.
3. Choose **Central Lagos Warehouse**.
4. Confirm.

**Expected result:** a stock request is sent to the warehouse.

### 2. Warehouse dispatches

As **Kunle Adebayo**:

1. Open **Pending Warehouse Dispatch Requests**.
2. Click **Dispatch** on the request.

### 3. CSR receives

As **Chidi**:

1. Open the transfer.
2. Click **Receive**.
3. Confirm the quantity.

**Expected result:** Chidi’s stock increases. The order can now be assigned/processed.

---

## Verification checklist

- [ ] Order status = **Delivered**
- [ ] Assignment status = **Delivered**
- [ ] Payment proof uploaded
- [ ] Payment verification = **Verified** (if required)
- [ ] CSR stock reduced by 48
- [ ] CSR balance increased by ₦120,000
- [ ] Customer lifetime purchases updated
- [ ] Stock ledger shows the delivery/transfer

---

## Troubleshooting

| Problem | Cause | Fix |
|---|---|---|
| Assignment blocked | CSR stock short | Request/receive stock |
| Accept missing | Stock changed after assignment | Reject; reassign after stock arrives |
| Cannot deliver | No payment proof | Upload proof |
| Cannot deliver | Payment not verified | Ask finance |
| Cannot process | Warehouse dispatch not received | Receive stock first |
| Duplicate proof error | Same file used before | Upload a different proof |
