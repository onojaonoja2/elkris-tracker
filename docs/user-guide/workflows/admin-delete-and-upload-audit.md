# Workflow — Admin Delete & Upload Audit

> **Goal:** correct genuinely wrong records and manage pre-existing duplicate uploads safely.
> **Roles:** Administrator only.

> **Warning:** These actions are irreversible. Back up the database before bulk cleanup and use a documented reason.

## Workflow map

```text
Uploads: dry run → review CSV → commit → allow legacy
Deletion: choose record → reason → confirm → verify reversal
```

---

## Part A — Delete a sales record

### When to use

Use only for a **genuine data-entry error**, for example:

- the sale was entered twice;
- the sale belongs to the wrong company/branch and cannot be corrected;
- a test/training record was created in production.

Do **not** use deletion for a normal customer return, price adjustment or short delivery. Use a **credit note** or **void** instead.

### Steps

1. Open **Sales Records**.
2. Find the record, for example **SR-000045**.
3. Click **Delete**.
4. Enter the reason, for example:
   `Duplicate of SR-000044; captured twice during training.`
5. Click **Delete Sales Record**.
6. Read the confirmation carefully.
7. Confirm.

### What the system reverses

- agent stock or warehouse inventory
- stock batches and stock ledger rows
- stock transfers
- agent stock balance
- posted invoice → voided, journal reversed
- posted payment vouchers → cancelled, journal reversed
- posted credit notes → voided, journal reversed
- credit collections
- uploaded files
- notifications and related audit rows

Posted financial documents are kept as **Void/Cancelled** for the audit trail.

### When deletion is blocked

- **Current accounting period is closed** — reopen it or wait for the next period.
- **Stock cannot be reversed** — the agent/warehouse no longer holds enough stock; reconcile first.
- **Transfer is collected/unreconciled** — resolve the transfer first.

### Bulk delete

1. Tick the sales records.
2. Choose **Delete Sales Records**.
3. Enter one reason for all selected records.
4. Confirm.

Review the failure notification if some records could not be deleted.

[SCREENSHOT: Sales record delete confirmation with reason field]

---

## Part B — Delete an order

1. Open **Orders**.
2. Click **Delete**.
3. Confirm.

The system restores stock, reverses the agent balance and lifetime purchases, deletes dispatches, files, notifications and audits.

> **Admin only:** Use order deletion only for genuine errors. Delivered orders affect customer lifetime purchases and stock.

---

## Part C — Upload Audit (pre-existing duplicates)

### Why

The duplicate-upload rule checks new uploads from deployment. Old files may already be duplicated. The audit lets you keep them without blocking the new rule.

### Step 1 — Dry run

On the server:

```bash
php artisan documents:audit
```

This writes a CSV report to `storage/app/document-duplicate-report-*.csv`.

### Step 2 — Review

Open the CSV and look for rows with:

- `status = duplicate`
- the same owner and hash
- different records

Decide whether each duplicate is legitimate.

### Step 3 — Commit

```bash
php artisan documents:audit --commit
```

Existing files are fingerprinted as **legacy**. Conflicts are saved as **pending**.

### Step 4 — Approve legacy conflicts

Either:

- open **Settings → Upload Audit**, review each row and click **Allow**, or use **Allow all pending legacy uploads**;

or:

```bash
php artisan documents:audit --commit --allow-existing-conflicts --actor=admin@example.com
```

**Result:** the old files remain, the approval is recorded, and the enforcement start date is set.

> **Important:** Approving a legacy upload does **not** allow the same file to be reused on a new sale. New uploads are still checked.

[SCREENSHOT: Upload Audit page — legacy rows, Allow action, enforcement date]

---

## Part D — Duplicate upload reported by a user

1. Ask the user for the exact message and record number.
2. Open **Upload Audit** and search the agent/hash.
3. If the existing record is correct, tell the user to upload a different proof.
4. If the existing record is wrong, correct/void/delete it through the proper finance process, then ask the user to upload again.

Do **not** delete a fingerprint from the database to bypass the rule.

---

## Verification checklist

- [ ] Deletion reason recorded
- [ ] Stock restored/reconciled
- [ ] Invoice Void, journal reversed
- [ ] Vouchers Cancelled/reversed
- [ ] Credit notes Void/reversed
- [ ] Collections removed
- [ ] Files removed
- [ ] Audit trail checked
- [ ] Upload report reviewed
- [ ] Legacy approvals recorded
- [ ] Enforcement start date set

---

## Troubleshooting

| Problem | Fix |
|---|---|
| Delete action missing | You are not an Admin |
| “Accounting period is closed” | Reopen with approval |
| “Agent no longer holds enough stock” | Reconcile stock first |
| Duplicate upload still blocked after Allow | Approval only keeps the old file; new uploads are still checked |
| Audit command finds no files | Check S3 credentials/paths |
| Report shows “missing” | The file no longer exists in storage |
