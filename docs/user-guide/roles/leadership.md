# Role Guide — Leadership

> **Covers:** Administrator, Manager, General Manager
> **Last verified:** 6 December 2026

---

## Administrator

### You land on

**Manager Dashboard**, with access to every module and dashboard.

### Your daily routine

1. Check **System Maintenance → Overview** for failed jobs or unusual table growth.
2. Review new users, suspended accounts and role changes.
3. Review the **Audit Trail** for deletions, price changes and reversals.
4. Check **Upload Audit** for pending legacy conflicts.
5. Confirm the queue worker and scheduler are running.
6. Support finance with period, chart-of-accounts and reversal issues.

### What you can do

- Everything: customers, orders, sales, stock, procurement, production, logistics, finance, payroll, reports and settings.
- Create and manage users, roles and reporting lines.
- Configure warehouses, product types, price lists and accounting periods.
- Create distributors, assign mini warehouses to Regional Managers/ASMs and assign an Accountant’s Finance Zone.
- Delete orders and sales records (with full reversal).
- Use **System Maintenance** and **Order Settings**.
- Approve legacy duplicate uploads.

### Sample task — delete a duplicate sales record

1. Open **Sales Records**.
2. Find the duplicate record, for example **SR-000045**.
3. Click **Delete**.
4. Enter the reason: `Duplicate training record — sale already captured as SR-000044`.
5. Click **Delete Sales Record**.
6. Confirm the success message.

**Expected result:** stock is restored, the linked invoice is voided, any voucher is cancelled, collections and files are removed, and the record disappears from the list. If the current accounting period is closed, the deletion is blocked.

### Common mistakes

- Deleting a sales record without checking the linked invoice/collection. Always read the confirmation.
- Using **System Maintenance → Clear Table** instead of the proper reversal process.
- Leaving **Migrated orders enabled** on after a migration.
- Approving a legacy duplicate without checking the CSV report.

### Escalate to

- **General Manager** for policy or high-value approvals.
- **Finance** for period close, WHT/VAT and payroll posting.
- **Technical support** for failed migrations, storage or queue errors.

---

## Manager

### You land on

**Manager Dashboard**.

### Your daily routine

1. Review team sales, conversion and customer activity.
2. Check pending approvals: purchase orders, stock adjustments, payroll, sales exceptions.
3. Review CSR, merchandiser and field-agent performance.
4. Check distributor inventory counts, merchandiser sales and mini warehouse activity.
5. Check stock transfers and dispatch delays.
6. Review the **Audit Trail** for unusual changes.
7. Follow up on overdue credit sales with finance.

### What you can do

- View and manage team performance, customers (via **Customer Search**), orders, sales records and stock.
- Approve purchase orders, stock adjustments and payroll.
- Review production, procurement and logistics.
- Create limited users through **Add Agent**: CSR and Merchandiser.
- Create distributors and review distributor inventory.
- Review merchandiser sales approvals and accountant flags.
- View finance and reports.

### What you cannot do

- Open **System Maintenance**, **Order Settings** or **Upload Audit**.
- Delete sales records or orders.
- Change another manager’s role or create Admin/Manager accounts.

### Sample task — approve a purchase order

1. Open **Purchase Orders**.
2. Filter **Status = Pending Approval**.
3. Open the order for **Golden Grain Mills**.
4. Check the items, quantities and total.
5. Click **Approve**.
6. Add a note if needed.

**Expected result:** the PO becomes **Approved** and can be sent to the supplier.

### Common mistakes

- Approving a PO without checking the destination warehouse.
- Approving a payroll run before HR has confirmed all employee changes.
- Using Customer Search to edit a customer that belongs to another team without checking the assignment.

### Escalate to

- **General Manager** for policy, high-value or cross-department issues.
- **Administrator** for role, master-data or system problems.
- **Finance** for accounting or payment questions.

---

## General Manager

### You land on

**General Manager Dashboard**.

### Your daily routine

1. Review the executive dashboard: revenue, orders, stock, receivables and payroll.
2. Check high-value approvals and exceptions.
3. Review department performance: sales, warehouse, production, finance and HR.
4. Follow up on overdue debtors and stock variances.
5. Review the audit trail for significant changes.
6. Approve user creation and role changes where required.

### What you can do

- View all operational and financial dashboards.
- Approve purchase orders, payroll and management-level reversals.
- Create users and assign roles, including distributors and mini warehouse assignments.
- Assign an Accountant’s Finance Zone (North/South).
- Review distributor inventory, merchandiser sales and mini warehouse activity.
- Approve legacy uploads? **No** — Upload Audit is Admin-only.
- View production, procurement, logistics and finance.

### What you cannot do

- Use **System Maintenance**, **Order Settings** or **Upload Audit**.
- Delete sales records or orders (Admin only).

### Sample task — review the executive dashboard

1. Open **Executive Dashboard**.
2. Choose the date range for the current month.
3. Review the KPI cards: sales, orders, stock value, receivables and payroll.
4. Click a KPI to see the breakdown.
5. Export the current view if you need to share it.

**Expected result:** the dashboard shows the selected period and the drill-down matches the underlying records.

### Common mistakes

- Comparing a dashboard date range with a report that uses a different period.
- Approving payroll without confirming statutory rates and employee changes.
- Assuming a dashboard figure is final before the month is closed.

### Escalate to

- **Administrator** for system settings and data issues.
- **Finance** for ledger, tax or period-close questions.
- **Department heads** for operational performance.
