# Workflow — Procure to Pay

> **Goal:** buy stock from a supplier, receive it, match the invoice and pay correctly.
> **Roles:** Warehouse/Supervisor (requisition/receipt), Manager/GM (approval), Procurement (PO), Finance (invoice/payment).

## Workflow map

```text
Requisition → Approve → Purchase Order → Approve/Send
      ↓
GRN received/posted
      ↓
Supplier invoice → Match → Post → Pay → WHT remit
```

---

## Sample data

| Field | Value |
|---|---|
| Supplier | Golden Grain Mills |
| Destination | Central Lagos Warehouse |
| Product | Elkris Oat Flour 650g |
| Quantity | 480 pieces |
| Illustrative unit cost | ₦1,800 |
| Illustrative total | ₦864,000 |
| Payment terms | 30 days |
| GRN accepted | 480 |
| GRN rejected | 0 |

---

## Steps

### 1. Create a purchase requisition

As **Kunle Adebayo** or **Tunde Balogun**:

1. Open **Purchase Requisitions → Create**.
2. Add the items: product, quantity, estimated unit price.
3. Enter the reason: `Restock Oat Flour 650g for Lagos orders`.
4. Save as **Draft**.
5. Click **Submit**.

**Expected result:** status **Submitted**.

### 2. Approve the requisition

As **Musa Bello (Manager)**:

1. Open **Purchase Requisitions**.
2. Open the submitted request.
3. Click **Approve**.

**Expected result:** status **Approved**.

### 3. Convert to purchase order

1. Click **Convert**.
2. Confirm supplier **Golden Grain Mills**, destination **Central Lagos Warehouse**.
3. Check items and prices.
4. Save.

**Expected result:** a draft PO is created.

### 4. Submit and approve the PO

1. Open the PO.
2. Click **Submit**.
3. As Manager/GM, click **Approve**.
4. Click **Send** when sent to the supplier.

**Expected result:** status **Sent to Supplier**.

### 5. Receive goods

As **Kunle Adebayo**:

1. Open **Goods Received Notes → Create**.
2. Choose the PO.
3. Confirm receiving warehouse.
4. Enter quantity received **480**, rejected **0**, unit cost.
5. Add batch/lot number if used.
6. Save as **Draft**.
7. Click **Post**.

**Expected result:** inventory increases by 480; PO status **Received**.

### 6. Create the supplier invoice

As **Amaka Iwu (Accountant)**:

1. Open **Invoices → Create**, type **Purchase**.
2. Choose supplier, enter supplier invoice number and dates.
3. Link the PO/GRN.
4. Enter WHT rate if applicable.
5. Add invoice lines.
6. Save as **Draft**.
7. Click **Match**.

**Expected result:** match status **Matched** (or differences listed).

### 7. Post the invoice

Click **Post**.

**Expected result:** accounts payable and inventory/expense are posted.

### 8. Pay the supplier

1. Open **Payment Vouchers → Create**, type **Payment**.
2. Choose supplier, amount, WHT base/rate and bank account.
3. Allocate to the supplier invoice.
4. Save as **Draft**.
5. Click **Post**.

**Expected result:** bank reduces, payable reduces, WHT payable recorded.

### 9. Remit WHT

1. Open **Tax & Statutory → WHT**.
2. Review the WHT payable.
3. Record the remittance when paid.

**Expected result:** WHT payable clears; bank reduces.

---

## Verification

- [ ] PO status = Received/Closed
- [ ] GRN posted
- [ ] Inventory increased by 480
- [ ] Invoice matched and posted
- [ ] Payment voucher posted
- [ ] Supplier balance reduced
- [ ] WHT payable/remittance correct

---

## Troubleshooting

| Problem | Fix |
|---|---|
| Cannot approve PO | Use a procurement approver |
| GRN mismatch | Check PO line/quantity |
| Invoice match fails | Resolve quantity/price difference |
| Payment allocation too high | Reduce allocation |
| WHT missing | Enter base/rate before posting |
