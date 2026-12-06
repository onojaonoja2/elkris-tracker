# Finance & Accounting

> **Who uses this:** Accountant, General Accountant, Manager, General Manager, Admin; HR only for payroll preparation
> **Last verified:** 6 December 2026

Finance covers the chart of accounts, journals, invoices, payment vouchers, credit notes, bank reconciliation, tax, fixed assets and reports.

> **Golden rule:** Posted records are not edited or deleted. Use **Void**, **Reverse**, or a **Credit Note** to correct them.

### Accountant finance zone

An Administrator or General Manager can assign an Accountant to **North** or **South**.

- The Accountant dashboard and linked records are scoped to that zone.
- Leaving the Finance Zone blank keeps national visibility.
- Distributor stock counts, distributor inventory and merchandiser flags are filtered to the assigned zone.

### Merchandiser sales

The Accountant does **not** approve or reject merchandiser sales.

- Use **Flag Issue** on a merchandiser sale when the receipt, amount or product details need clarification.
- The ASM resolves the flag with the merchandiser.
- The field approver clears the flag and completes the sale.
- Flagged pending sales cannot be approved until the flag is resolved.

### Distributor stock counts

Accountants approve or reject distributor stock counts submitted by Supervisors. Approval creates or updates distributor inventory; rejection leaves it unchanged.

---

## 1. Chart of accounts

Path: **Chart of Accounts**

| Field | Meaning |
|---|---|
| **Account Code** | Numeric code, for example 1100 |
| **Name** | Account name |
| **Type** | Asset, Liability, Equity, Income, Expense |
| **Parent Account** | Optional grouping |
| **Cash / Bank Account** | Used for payments/receipts |
| **Cash Flow Category** | Operating, Investing, Financing |
| **Active** | Whether postings are allowed |

Standard codes include:

- **1010** Bank Account
- **1100** Accounts Receivable
- **1200** Inventory
- **2000** Accounts Payable
- **2100** VAT Payable
- **2400–2460** Payroll and WHT liabilities
- **4000** Sales Revenue
- **5000** Cost of Goods Sold
- **6100** Salaries and Wages

> **Common mistake:** Creating a duplicate account with a different code. Reports will split the balance.

---

## 2. Accounting periods

Path: **Accounting Periods**

- Each month has a period.
- Status **Open** allows postings.
- Status **Closed** blocks new postings in that month.

Close a period only after:

- all sales/purchase invoices are posted;
- all payment vouchers are posted;
- payroll is posted;
- bank reconciliation is complete;
- tax/statutory entries are posted.

> **Important:** Sales record deletion is blocked if the current reversal period is closed.

---

## 3. Journal entries

Path: **Journal Entries**

1. Click **Create**.
2. Enter **Entry Date** and **Reference**.
3. Add **Journal Lines**: account, description, debit or credit.
4. Confirm total debit = total credit.
5. Tick **Post immediately** or save as **Draft**.
6. Click **Post**.

### Reverse a posted entry

1. Open the posted entry.
2. Click **Reverse**.
3. Enter the **Reversal Reason**.
4. Confirm.

**Result:** a reversal entry is created; the original becomes **Reversed**. Both remain in the audit trail.

> **Common mistake:** Trying to edit a posted entry. The system blocks it. Reverse and repost.

---

## 4. Invoices

### Sales invoice

1. **Invoices → Create**, type **Sales**.
2. Choose the customer.
3. Link the sales record if one exists.
4. Enter invoice date and due date.
5. Add lines: account/product, description, quantity, unit price, tax rate.
6. Save as **Draft**.
7. Click **Post**.

**Result:** receivable, revenue and VAT are posted.

### Purchase invoice

1. Create a **Purchase** invoice.
2. Choose the supplier and link the PO/GRN.
3. Enter the supplier invoice number.
4. Enter the WHT rate if applicable.
5. Add lines.
6. Save as **Draft**.
7. Click **Match** to compare with the PO/GRN.
8. Click **Post**.

### Void an invoice

1. Open the posted invoice.
2. Click **Void**.
3. Enter the reason.
4. Confirm.

**Result:** the journal is reversed and the invoice becomes **Void**. The invoice is kept for audit.

> **Only draft invoices can be deleted.** Posted invoices must be voided.

---

## 5. Payment vouchers

Path: **Payment Vouchers**

| Type | Use |
|---|---|
| **Receipt** | Money received from a customer/agent |
| **Payment** | Money paid to a supplier/expense |

1. Click **Create**.
2. Choose **Type**.
3. Choose the customer/supplier and enter the payee/source name.
4. Enter the gross amount.
5. For payments, enter the **WHT Base** and **WHT Rate**.
6. Choose the **Bank / Cash Account**.
7. Allocate the amount to invoices.
8. Save as **Draft**.
9. Click **Post**.

**Result:** bank/cash and the receivable/payable are updated; WHT payable is recorded where applicable.

> **Common mistake:** Posting a payment without allocation. The invoice balance will not reduce.

---

## 6. Credit notes

Path: **Credit Notes**

Use when a customer is owed a credit for a short delivery, return or price adjustment.

1. Click **Create**.
2. Choose the customer and original invoice.
3. Enter the reason and date.
4. Add lines: revenue account, description, quantity, unit price, tax rate.
5. Save as **Draft**.
6. Click **Post**.

**Result:** the invoice’s credited amount increases and the receivable reduces. The credit note posts its own journal.

---

## 7. Bank reconciliation

Path: **Bank Reconciliation**

1. Choose the **Bank Account**.
2. Click **Download sample CSV** if you need the template.
3. Upload the bank statement CSV.
4. Match each statement line to a journal line/payment.
5. Mark lines as reconciled.
6. Investigate unmatched items.

### CSV formats

The importer accepts either format:

**Type and amount**

```csv
date,description,reference,type,amount
01/12/2026,Customer transfer,TRF-001,credit,150000.00
01/12/2026,Bank charges,CHG-001,debit,250.00
```

**Debit and credit**

```csv
date,description,reference,debit,credit
01/12/2026,Customer transfer,TRF-001,,150000.00
01/12/2026,Bank charges,CHG-001,250.00,
```

Header names are flexible: `transaction date`, `value date`, `narration`, `details`, `ref`, `withdrawal`, `deposit` and similar names are recognised. Dates can be `dd/mm/yyyy`, `dd-mm-yyyy`, `yyyy-mm-dd` or `dd-Mon-yyyy`; amounts may include `₦`, `NGN`, commas, parentheses or `Dr`/`Cr`.

If any row is invalid, the whole file is rejected and the error notification lists the row numbers. Exact duplicates already in the statement are skipped and reported.

> **Common mistake:** Reconciling to the bank balance without checking outstanding cheques/transfers.

---

## 8. Subledgers, debtors and statements

| Screen | Use |
|---|---|
| **Finance Subledgers** | Receivables, payables and account movements |
| **Debtor Ageing** | Outstanding customer balances by age; download a customer statement or the ageing report |
| **Commercial Timeline** | Sales/commercial activity history |

Use these before calling a customer about an overdue balance.

---

## 9. Tax and statutory

Path: **Tax & Statutory**

Tabs typically include:

- **VAT** — output/input VAT and return
- **WHT** — withholding tax schedule and payable
- **Payroll statutory** — PAYE, pension, NHF, NSITF, ITF
- **Remittances** — record payments to the tax authority/agencies

### Record a remittance

1. Open **Tax & Statutory → Remittances**.
2. Choose the type (PAYE, Pension, NHF, NSITF, ITF, WHT).
3. Enter the period, amount and bank account.
4. Save/post.

**Result:** the statutory liability reduces and the bank account is credited.

> **Common mistake:** Recording a remittance without checking the liability balance. Over-remitting creates a debit balance.

---

## 10. Fixed assets

Path: **Fixed Assets**

### Capitalise an asset

1. Create the asset: code, name, category, acquisition date, cost, residual value, useful life, method, location, custodian.
2. Choose the funding account.
3. Save.
4. Click **Capitalize** and enter the posting date.

**Result:** the asset and journal entry are posted.

### Run depreciation

1. Open **Depreciation Schedule**.
2. Choose the period.
3. Click **Run Depreciation**.
4. Confirm.

**Result:** depreciation expense and accumulated depreciation are posted for active assets.

### Dispose an asset

1. Open the asset.
2. Click **Dispose**.
3. Enter the disposal date and proceeds.
4. Confirm.

**Result:** the asset is removed from active use and the gain/loss is posted.

---

## 11. Financial reports

Path: **Financial Reports**

Common reports:

- Trial Balance
- Profit & Loss
- Balance Sheet
- Cash Flow
- Debtor Ageing
- Inventory Valuation
- VAT Return
- WHT Schedule
- Fixed Asset Register
- Payroll Summary

Choose the period and export to CSV/XLSX where available.

---

## 12. Sales record deletion (Admin only)

If Finance needs a sales record removed:

1. Ask the Administrator.
2. Provide the record number and reason.
3. The system voids the invoice, cancels/reverses vouchers, reverses credit notes, removes collections and restores stock.
4. If the current accounting period is closed, the deletion is blocked.

> **Prefer:** Void the invoice or issue a credit note. Delete only for genuine data-entry errors.

---

## 13. Common errors

| Error | Cause | Fix |
|---|---|---|
| “Posted journal entries cannot be edited” | Entry already posted | Reverse and repost |
| “The accounting period is closed” | Period closed | Reopen with approval or post in the open period |
| “Invoice not balanced” | Lines/tax mismatch | Correct the lines |
| “Allocation exceeds balance” | Voucher allocation too high | Reduce allocation |
| “Supplier invoice does not match” | PO/GRN quantity/price difference | Resolve the difference |
| “Cannot delete posted invoice” | Only drafts can be deleted | Void the invoice |
| WHT wrong | Rate/base incorrect | Correct before posting |

---

## 14. Sample exercise

1. Post a sales invoice for **Amina Bello**, ₦120,000, linked to the delivered order.
2. Create a credit note for ₦10,000 against the invoice and post it.
3. Confirm the invoice shows **₦10,000 credited** and a balance of **₦110,000**.
4. Post a receipt voucher for ₦110,000 and allocate it to the invoice.
5. Confirm the invoice is **Paid**.
6. Review the trial balance and confirm it is balanced.
