# Troubleshooting & FAQ

> **Who this is for:** every user
> **Last verified:** 6 December 2026

---

## Login and access

### I cannot log in

- Confirm the email address saved on your user record.
- Check that your account is **Active** (not suspended).
- Ask the Administrator to reset your password.
- Confirm the system URL ends with `/admin`.

### I can log in but cannot see a page

- Check your **Primary Role** and **Additional Roles**.
- The sidebar is role-based; a screen may be under a different group.
- Ask your Supervisor/Administrator to confirm your access.

### I see another team’s data

This should not happen. Report it immediately to the Administrator with the screen name and record number.

---

## Agents, distributors and mini warehouses

### Add Agent does not show a category

Your role does not have permission to create that agent category, or the agent category is not enabled for your role. Ask your Manager/Administrator.

### Merchandiser cannot sell from a distributor

The distributor must have an **Accountant-approved stock count**. Submit the count as a Supervisor and wait for approval.

### Accountant cannot approve a merchandiser sale

This is intentional. The Accountant may only **flag** the sale. The ASM resolves the flag, then a Supervisor/ASM/RM approves it.

### Merchandiser sale remains flagged

The ASM must resolve the flag with clarification notes before an approver can clear and approve it.

### Distributor damaged return did not change inventory

The return must be approved by a Supervisor. Pending or rejected returns do not change inventory.

### CSR cannot see the mini warehouse

Check that:

- the mini warehouse is active;
- its state matches the CSR’s state, or its manager is the Regional Manager for the CSR’s region;
- the CSR’s state/LGA is correct on their user record.

### RM/ASM cannot access the Warehouse Dashboard

This is intentional. RM/ASM manage mini warehouses from the **Operations Dashboard**; the full Warehouse Dashboard is for Warehouse Managers.

### Accountant dashboard shows another zone

Check the Accountant’s **Finance Zone** on the user record. Leave it blank for national visibility.

---

## Customers and assignments

### Phone number rejected

Use exactly **11 digits**, no spaces, `+234`, dashes or letters. Example: `08035550201`.

### Customer not visible to a Rep

- Check **Assignment Status**.
- Check **Assigned Reps / Team Leads**.
- The Rep may not have accepted yet.
- The customer may belong to another team.

### Rep cannot accept

The customer is assigned to a different Rep. Reassign from the Team Lead/Admin.

### “No routing” on a customer

The customer was created directly by a CSR and is CSR-owned. This is expected.

---

## Orders and the stock gate

### Assignment is blocked

The CSR does not have enough stock. The message lists required vs available quantities.

**Fix:** CSR requests/receives stock, then the assigner tries again.

### Accept button is missing

Stock changed after assignment. The **Stock** badge shows **Awaiting stock**. Reject and reassign after stock arrives.

### Cannot confirm delivery

- Payment proof is missing.
- Payment is not verified (if required).
- The CSR/sales stock is insufficient.

### Order is stuck in Pending

It has not been assigned, or the assignment was rejected. Assign it again.

---

## Sales, credit and collections

### Accountant cannot approve a CSR sale

Supervisor approval is missing. Ask the Supervisor to approve first.

### Cannot approve a credit sale

- Customer name/credit authorization missing.
- Expected collection date missing.
- The record is not pending.

### Collection amount rejected

It exceeds the outstanding balance or is zero/negative. Enter an amount up to the balance.

### Agent balance not credited

For credit sales, the balance is credited only when the sale is **fully collected**. Partial collections do not credit it.

---

## Duplicate uploads

### “This file was already uploaded…”

The same file content was used on another record by the same agent.

**Fix:** upload a different proof. Renaming the file does not help; the system checks content.

### This is a pre-existing/legacy file

Ask the Administrator to review it under **Settings → Upload Audit**.

### Administrator approved the legacy file, but a new upload is still blocked

Approval keeps the old file; it does not allow future reuse of the same content. Upload a different file.

### Upload fails without a duplicate message

- File too large.
- Unsupported type (payment proofs are images on most screens; credit authorization accepts PDF/images).
- Storage/S3 permission issue. Check with IT.

---

## Stock and warehouse

### Insufficient warehouse stock

The requested quantity exceeds inventory. Reduce the request or receive stock.

### Cannot dispatch

Transfer is not Requested/Approved, or the warehouse is wrong.

### Cannot receive

Transfer is not Dispatched.

### Negative stock

A sale/transfer happened before receipt. Investigate the stock ledger and adjust with a count/adjustment.

### Stock count action is missing

**Settings → Order Settings → Stock at hand enabled** is off. Ask the Admin.

### Initial vs additional count

- **Initial:** replaces the stock figure.
- **Additional:** adds to the existing figure.

Choosing the wrong one causes a large variance.

---

## Procurement

### Cannot approve PO

Your role is not a procurement approver. Manager, Accountant, General Accountant, Auditor, GM and Admin can approve. Orders above the procurement threshold require a General Accountant, Auditor, GM or Admin.

### GRN does not match PO

Check the PO line, quantity and warehouse.

### Supplier invoice match fails

Quantity/price differs from the PO/GRN. Resolve the difference or correct the invoice.

### Payment allocation rejected

The allocation exceeds the invoice balance or voucher amount.

---

## Finance and period close

### “Posted journal entries cannot be edited”

Reverse the entry and post a new one.

### “The accounting period is closed”

Reopen the period with approval or post in the open period.

### Cannot delete a posted invoice

Only draft invoices can be deleted. Void the posted invoice.

### Sales record deletion blocked

- Current accounting period is closed.
- Stock cannot be reversed.
- Transfer is collected/unreconciled.

### Bank statement CSV rejected

The whole file is rejected when any row is invalid. Read the row numbers in the notification, fix those rows, and upload the file again.

### Duplicate bank statement lines

Exact duplicates already in the statement are skipped automatically and reported in the notification.

### Trial balance not balanced

Find the unbalanced journal; do not close the period until corrected.

---

## Payroll

### HR cannot approve/pay

This is intentional. Finance approves, posts and pays.

### Payroll total wrong

Correct employee data and recalculate. Check allowances, pension/NHF flags and new employees.

### Payslip missing

The run must be approved/paid and the employee included.

### Statutory balance remains after remittance

Check the remittance type, period and amount.

---

## Reports

### Dashboard is empty

Check the date filter and clear it.

### Report totals differ from the dashboard

Match the period and filters.

### Scheduled report not delivered

The scheduler/queue may not be running. Check with IT.

---

## Deletion and audit

### Delete action is missing

Sales/order deletion is Admin-only.

### I deleted the wrong record

Deletion is irreversible. Restore from the latest backup if the data is critical, then investigate the audit trail.

### Upload Audit shows “missing”

The file no longer exists in storage. Check S3/storage before approving.

---

## System errors

### “Vite manifest not found”

The frontend assets are not built. Run `npm run build` or `npm run dev`.

### 500 error

Send the time, screen, record number and the log entry to IT.

### Slow dashboard

Check the date range, large exports, and whether a scheduled report is running.

---

## Who to contact

| Issue | Contact |
|---|---|
| Login, role, user | Administrator |
| Customer assignment | Team Lead/Supervisor |
| Orders/stock | Supervisor/Warehouse Manager |
| Payments/invoices/credit | Accountant/General Accountant |
| Payroll/employees | HR then Finance |
| Duplicate legacy upload | Administrator |
| System error | IT/System Administrator |
