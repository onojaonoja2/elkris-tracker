# Role Guide — Finance & HR

> **Covers:** Accountant, General Accountant, Auditor, HR
> **Last verified:** 6 December 2026

---

## Accountant

### You land on

**Accountant Dashboard**.

### Your daily routine

1. Review sales records awaiting approval.
2. Verify payment proofs and order payments.
3. Post invoices and payment vouchers.
4. Review credit sales, collections and overdue debtors.
5. Check bank statement lines and reconcile.
6. Review stock adjustments, transfers and inventory valuation.
7. Approve distributor stock counts.
8. Review merchandiser sales and flag any issues for ASM clarification.
9. Review tax/statutory liabilities and fixed assets.
10. Prepare month-end reports.

### What you can do

- Approve sales records and stock transfers where required.
- Approve distributor stock counts and view distributor inventory.
- Flag merchandiser sales for ASM clarification; the Accountant cannot approve or reject merchandiser sales.
- Work within an assigned **Finance Zone (North/South)**. If no zone is assigned, national visibility remains.
- Create/post invoices, payment vouchers and credit notes.
- Review the chart of accounts and accounting periods.
- Reconcile bank statements and review debtors.
- View procurement and production for costing.
- Approve payroll and record statutory remittances.
- Create scheduled reports.

### Sample task — approve a CSR sales record

1. Open **Sales Records**.
2. Filter **Status = Pending**.
3. Confirm the CSR sale has reached you after Supervisor approval.
4. Check the products, total, receipt and credit authorization.
5. Click **Approve (Accountant)**.
6. Add approval notes.

**Expected result:** the sale becomes **Approved**. If auto-posting is configured, an invoice and journal entry are created.

> **Important:** A CSR sale cannot be approved until the Supervisor has approved it.

### Sample task — approve a distributor stock count

1. Open **Accountant Dashboard → Stock Count Final Approvals**.
2. Find the distributor count.
3. Check the products and quantities.
4. Click **Final Approve** or **Reject**.
5. Confirm.

**Expected result:** approval creates or updates the distributor inventory. The assigned merchandiser can then sell from it.

### Sample task — flag a merchandiser sale

1. Open **Sales Records** or the **Pending Sales Record Verifications** widget.
2. Find the merchandiser sale.
3. Click **Flag Issue**.
4. Enter the clarification needed, for example: `Receipt does not match the recorded amount.`
5. Confirm.

**Expected result:** the sale is flagged and the ASM is notified. The Accountant does not approve or reject the sale.

### Sample task — record a credit collection

1. Open the approved credit sale.
2. Click **Mark as Collected** or **Add Collection**.
3. Enter the amount received, for example **₦10,000**.
4. Upload the payment proof.
5. Save.

**Expected result:** the collection is recorded, a receipt voucher may be created, and the outstanding balance reduces. The agent’s stock balance is credited only when the sale is fully collected.

### Sales record deletion

Only the **Administrator** can delete a sales record. If a sale must be removed:

1. Ask the Administrator.
2. Provide the record number and reason.
3. Finance checks that the reversal is acceptable before the deletion.

The deletion voids the invoice, cancels/reverses payment vouchers, reverses credit notes, removes collections and restores stock. It is blocked if the current accounting period is closed.

### Common mistakes

- Approving a sale with a missing or duplicate payment proof.
- Posting an invoice in a closed period.
- Reversing a journal entry instead of voiding the invoice.
- Deleting a draft invoice that should have been voided (draft deletion is allowed; posted invoices must be voided).
- Recording a collection without checking the outstanding balance.

### Escalate to

- **General Accountant** for finance setup, chart of accounts and period issues.
- **Manager/GM** for management approval and journal reversals.
- **Administrator** for sales record deletion or user access.

---

## General Accountant

### You land on

**General Accountant Dashboard**.

### Your daily routine

1. Review the finance subledgers and trial balance.
2. Monitor invoice, voucher and credit-note posting.
3. Review tax/statutory liabilities and remittances.
4. Review fixed assets and depreciation.
5. Review payroll postings and statutory deductions.
6. Create finance users (Accountant, Warehouse Manager) where authorised.
7. Prepare management reports and scheduled reports.

### What you can do

- Everything the Accountant can do.
- Create and edit Chart of Accounts and Accounting Periods.
- Close and reopen accounting periods.
- Approve purchase requisitions and purchase orders, including orders above the procurement threshold.
- Approve high-value stock adjustments, payment vouchers and payroll runs.
- Create Accountant and Warehouse Manager users.
- Review management reports and executive finance data.

### Sample task — review the trial balance

1. Open **Financial Reports**.
2. Choose **Trial Balance**.
3. Select the period.
4. Confirm total debits equal total credits.
5. Drill into any unusual account.
6. Export the report if needed.

**Expected result:** the report is balanced and matches the posted journal entries.

### Sample task — approve payroll

1. Open **Payroll**.
2. Open the calculated payroll run.
3. Review gross pay, PAYE, pension, NHF, NSITF, ITF and net pay.
4. Click **Approve**.
5. Post the payroll and pay salaries when ready.

**Expected result:** payroll is approved and posted; HR cannot approve or pay it.

### Common mistakes

- Approving payroll without HR confirming employee changes.
- Posting finance entries in a closed period.
- Creating a user with broader access than the role requires.
- Forgetting to reconcile statutory payable accounts after remittance.

### Escalate to

- **General Manager** for high-value or policy decisions.
- **Administrator** for system settings and access.
- **HR** for employee data.

---

## Auditor

### You land on

**Auditor Dashboard**.

### Your daily routine

1. Review the finance overview, procurement overview and outstanding credit.
2. Review the approval queue: requisitions, purchase orders, stock adjustments and calculated payroll.
3. Review sales records, credit sales, stock levels and stock movements.
4. Review the **Audit Trail** for changes made by finance and operations users.
5. Review management reports and exceptions.

### What you can do

- Everything an Accountant and General Accountant can do.
- Open the Audit Trail and review audit history.
- Review the Auditor Dashboard and the finance approval queue.
- Create Chart of Accounts, Accounting Periods, suppliers, purchase orders, goods received notes, bills of materials and stock adjustments.
- Create Accountant and Warehouse Manager users.
- Access the same finance, procurement and production screens as the General Accountant.

### What you cannot do

- Access System Maintenance, Order Settings or Upload Audit.
- Promote another user to Auditor. Only an Administrator or General Manager can do that.

### Promotion

An Administrator or General Manager can create an Auditor user directly, or promote an existing Accountant or General Accountant to Auditor from the user record. The Auditor role carries all Accountant and General Accountant access, plus the Audit Trail.

> **Important:** The Auditor is a full finance superset, not a read-only audit role. The role can create and approve finance records; it is not an independent external auditor.

### Escalate to

- **General Manager** for policy or high-value decisions.
- **Administrator** for system settings, role changes and access.

---

## HR

### You land on

**HR Dashboard**.

### Your daily routine

1. Review active employees and payroll runs for the month.
2. Add or update employee records.
3. Create the monthly payroll run.
4. Calculate payroll.
5. Review deductions and download payslips.
6. Send the run to Finance for approval.
7. Maintain employee status and bank details.

### What you can do

- Create and edit employees.
- Create payroll runs and calculate them.
- View payroll items and download payslips.
- View the HR dashboard summary.

### What you cannot do

- Approve payroll.
- Post payroll to the ledger.
- Pay salaries.
- Record statutory remittances.
- Access finance reports, invoices, tax/statutory, fixed assets, procurement or settings.

> **Important separation:** HR prepares payroll; Finance approves, posts and pays it.

### Sample task — prepare payroll

1. Open **Payroll → Create**.
2. Enter the payroll period start and end.
3. Confirm the employees included.
4. Save the run as **Draft**.
5. Click **Calculate**.
6. Review gross, PAYE, pension, NHF, NSITF, ITF and net pay.
7. Notify the Accountant/General Accountant that the run is ready.

**Expected result:** the run becomes **Calculated** and waits for Finance approval.

### Sample task — download a payslip

1. Open the approved/paid payroll run.
2. Open the employee’s payroll item.
3. Click **Payslip**.
4. Save or print the PDF.

**Expected result:** the payslip shows the employee’s gross pay, deductions and net pay for the period.

### Common mistakes

- Calculating payroll before all employee changes are saved.
- Approving a payroll run as HR (the action is not available).
- Using the wrong bank account details.
- Forgetting to mark a resigned employee **Inactive**.

### Escalate to

- **General Accountant/Accountant** for payroll approval, posting and payment.
- **Administrator** for user or role issues.
- **General Manager** for salary or policy decisions.
