# Workflow — Credit Sale to Collection

> **Goal:** sell on credit, get approval, collect payment and clear the balance.
> **Roles:** CSR/Open/Retail (create), Supervisor (CSR approval), Accountant (approval/collection), Admin (deletion only).

## Workflow map

```text
Credit sale + authorization
      ↓
Supervisor (CSR sales only)
      ↓
Accountant approves
      ↓
Collections (proof) → fully collected → agent balance credited
```

---

## Sample data

| Field | Value |
|---|---|
| Customer | John Okafor |
| Agent | Chidi Nwosu |
| Product | Elkris Oat Flour 650g |
| Quantity | 10 pieces |
| Unit price | ₦2,500 |
| Total | ₦25,000 |
| Expected collection | 14 days |
| Credit authorization | `john-okafor-credit-authorization.pdf` |
| First collection | ₦10,000 |
| Balance | ₦15,000 |
| Final collection | ₦15,000 |

---

## Steps

### 1. Create the credit sale

As **Chidi Nwosu**:

1. Open **Sales Records → Create**.
2. Turn on **Credit Sale?**.
3. Select **John Okafor** (or enter name/phone).
4. Set **Expected Collection Date** to 14 days.
5. Add Oat Flour 650g, quantity 10.
6. Upload the **Credit Authorization Document**.
7. Save.

**Expected result:** status **Pending**; stock deducted from Chidi’s stock-at-hand.

### 2. Supervisor approval

As **Tunde Balogun**:

1. Open the **Supervisor Dashboard**.
2. Find the **CSR sales records** widget.
3. Open the sale.
4. Click **Approve** and add a note.

**Expected result:** supervisor approval recorded. The sale is ready for finance.

### 3. Accountant approval

As **Amaka Iwu**:

1. Open the sale.
2. Click **Approve (Accountant)**.
3. Confirm.

**Expected result:** status **Approved**; invoice created/posted if auto-posting is configured.

### 4. Record first collection

When John pays ₦10,000:

1. Open the approved sale.
2. Click **Add Collection** / **Mark as Collected**.
3. Enter **₦10,000**.
4. Upload the payment proof.
5. Save.

**Expected result:** outstanding balance **₦15,000**; receipt voucher created if configured.

> **Duplicate check:** If the ₦10,000 proof was already used on another sale, the system blocks it. Upload a different proof.

### 5. Record final collection

When John pays ₦15,000:

1. Repeat the collection step.
2. Enter **₦15,000**.

**Expected result:**

- outstanding balance **₦0**;
- status **Collected**;
- Chidi’s stock balance credited by **₦25,000**.

### 6. Review

- **Debtor Ageing** should no longer show John’s outstanding balance.
- Open **Debtor Ageing** and download John’s statement; it should show the invoice and both receipts.
- **Invoice** should be **Paid**.

---

## Verification

- [ ] Credit authorization uploaded
- [ ] Supervisor approved (CSR sale)
- [ ] Accountant approved
- [ ] Collections total ₦25,000
- [ ] Invoice Paid
- [ ] Agent balance credited once
- [ ] No duplicate proof reused

---

## If the sale is wrong

- **Before approval:** accountant can reject with a reason; stock is restored.
- **After approval:** do not delete unless it is a genuine data-entry error. Use a credit note/void.
- **Admin deletion:** requires a reason; reverses stock, invoice, vouchers and collections.

---

## Troubleshooting

| Problem | Fix |
|---|---|
| Accountant cannot approve | Supervisor approval missing |
| Cannot approve credit | Missing customer/credit authorization |
| Collection exceeds balance | Reduce to outstanding amount |
| Duplicate proof | Upload a different file |
| Balance not zero after collection | Check collection amount and voucher allocation |
