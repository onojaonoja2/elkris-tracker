# Settings & Administration

> **Who this is for:** Administrators, General Managers and managers with setup duties
> **Last verified:** 6 December 2026

The **Settings** sidebar group is visible to Administrators only. It contains **Order Settings**, **System Maintenance** and **Upload Audit**. Other setup screens (Users, Warehouses, Product Types, Price Lists) are reached from the Administration group or the relevant module.

> **Admin only:** Do not change settings or delete data during a live trading period without a backup and a clear reason.

---

## 1. Order Settings

Path: **Settings → Order Settings**

| Setting | What it does | Recommended |
|---|---|---|
| **Migrated orders enabled** | Shows the **Pre-existing Order (Migration)** switch when adding an order from a customer record. A migrated order is treated as already delivered and updates lifetime purchases immediately. | Turn on only while importing historical orders. Turn off afterwards. |
| **Stock at hand enabled** | Shows the **Submit Stock Count** action on the CSR and Warehouse dashboards. | Turn on if agents/warehouses must submit physical counts. |

Distributor stock counts are managed from the Supervisor dashboard and do not depend on the stock-at-hand setting.

Click **Save** after changing either switch. The change is immediate.

> **Common mistake:** Leaving **Migrated orders enabled** on after the migration. New orders can then be incorrectly flagged as pre-existing.

[SCREENSHOT: Order Settings page with both toggles]

---

## 2. Users

Path: **Users** (Administration group)

### Add Agent

Use **Add Agent** on the Manager or Supervisor dashboard to register a field agent.

1. Click **Add Agent**.
2. Choose **Community Sales Representative (CSR)** or **Merchandiser**.
3. Complete the user form.
4. For a merchandiser, assign the distributor/team lead later through **Assign Merchandiser**.

### Add Distributor

1. Open **Distributors → Create** or click **Add Distributor**.
2. Enter the distributor name, contact details and location.
3. Save.

Distributors do not have a login. Supervisors manage their stock counts and damaged returns.

### Create a user

1. Click **Create**.
2. Enter **Name**, **Email address**, **Phone Number** and a temporary **Password**.
3. Choose the **Primary Role**.
4. Add **Additional Roles** only if the user genuinely covers those duties.
5. Choose **State** and **Local Government Area**.
6. For field roles, add **Assigned Cities**.
7. Choose the reporting/assignment fields shown for the role:
   - **Reports To** for a Rep
   - **Team Lead** and **Assigned Rep** for a CSR
   - **Managing Manager** for Open/Retail Market
8. Click **Create**.

### Role-specific fields

| Role | Extra fields |
|---|---|
| CSR | Team Lead, Assigned Rep, Assigned Cities |
| Merchandiser | State, LGA, Assigned Cities; distributor/team-lead assignment is managed separately |
| Open Market | Managing Manager, Assigned Cities |
| Retail Market | Managing Manager, Assigned Cities |
| Rep | Reports To (Team Lead) |
| Field Agent | State, LGA, Assigned Cities |
| Accountant | State/LGA optional; **Finance Zone (North/South)** optional |
| General Accountant | State/LGA optional |
| Auditor | State/LGA optional; promote from an Accountant or General Accountant |
| Procurement Officer | State/LGA optional |
| Warehouse Manager | State/LGA optional; assign the warehouse separately |
| Regional Manager / ASM | Mini warehouses can be assigned through the Warehouse record |

### Suspend, reactivate and delete

| Action | Effect |
|---|---|
| **Suspend** | Blocks login and panel access. Records remain. |
| **Reactivate** | Restores access. |
| **Delete user** | Deletes the account. Use only for genuinely wrong accounts. |
| **Swap users data** | Moves records from one user to another. Use when a staff member is replaced. |

> **Admin only:** Suspending a user does not reassign their customers or orders. Reassign those records first.

> **Auditor access:** Only an Administrator or General Manager can create an Auditor user directly, or promote an existing Accountant or General Accountant to Auditor. The Auditor role carries all finance access plus the Audit Trail.

> **Common mistake:** Creating a second account for the same person instead of reactivating or swapping data. This splits their history.

[SCREENSHOT: User form showing Primary Role, Additional Roles and assignment fields]

---

## 3. Warehouses

Path: **Warehouses** (Administration or Warehouse group)

| Field | Meaning |
|---|---|
| **Name** | Warehouse name shown in stock screens |
| **Type** | Central or State |
| **Production Module** | Allows the warehouse to receive production output |
| **Raw Material Module** | Allows the warehouse to hold raw materials |
| **Phone** | Warehouse contact |
| **State / LGA / City** | Location used by stock and delivery screens |
| **Warehouse Manager** | User responsible for receiving/dispatching |
| **Sales Person** | Sales user linked to the warehouse |
| **Active** | Inactive warehouses should not be used for new stock |

> **Common mistake:** Turning on the Production Module for a warehouse that should only hold finished goods. Production output will appear there.

---

## 4. Product Types, weights and prices

Path: **Product Types** (Administration)

A product type defines:

- the product **name**
- each available **weight**
- the **packaging** (carton or bag)
- the number of pieces per carton/bag
- whether the weight displays in grams or kilograms
- **visibility**: System Wide, Agents Only or Warehouses Only
- active status

### Price lists

Path: **Price Lists**

1. Create a price list with a **code**, **name**, **currency** and effective dates.
2. Mark one list as **Default**.
3. Add a **price** for each product and weight.
4. Set **Active** and the effective period.

The default list auto-fills unit prices on orders, sales records and trial orders. Users with the right role can override a transaction price.

> **Admin only:** Only Admin, Manager and General Manager can change the system carton price. Accountants can change transaction carton prices.

> **Common mistake:** Adding a weight to a product but forgetting to add its price. The order line will not auto-fill.

---

## 5. Chart of accounts and accounting periods

Path: **Chart of Accounts** and **Accounting Periods** (Finance group)

- The standard chart of accounts includes cash, bank, receivables, inventory, payables, tax, payroll, equity, revenue and expense accounts.
- Accounting periods are monthly. A period must be **Open** before journals, invoices, vouchers or reversals can post.
- Closing a period blocks new postings in that month.

> **Admin/Finance:** Reopen a period only with approval. Sales record deletion is blocked while the current reversal period is closed.

---

## 6. Procurement, logistics and reporting setup

| Setup | Where | Purpose |
|---|---|---|
| Suppliers | Procurement | Supplier codes, terms, tax IDs |
| Delivery Routes | Logistics | Origin warehouse and destination state |
| Drivers | Logistics | Link a driver user account |
| Vehicles | Logistics | Plate number and capacity details |
| Scheduled Reports | Reporting | Report type, frequency, format, recipients |
| Report Subscriptions | Reporting | Who receives each scheduled report |

---

## 7. Upload Audit

Path: **Settings → Upload Audit**

The system fingerprints every new proof/receipt upload by file content (SHA-256). The same agent cannot reuse the same file on a different order or sales record.

### What is checked

- order payment proofs
- sales receipts
- sales payment proofs
- credit authorization documents
- trial-order receipts
- credit-collection proofs

### New upload vs legacy upload

| Type | Behaviour |
|---|---|
| **New** | Checked against every existing fingerprint. Duplicate content is blocked. |
| **Legacy** | Imported from before the feature was deployed. Duplicates may remain side by side. |

### Admin tasks

1. Run the audit command to fingerprint existing files:

```bash
php artisan documents:audit
```

This is a dry run and writes a CSV report to `storage/app/document-duplicate-report-*.csv`.

2. Review the report.
3. Commit the fingerprints:

```bash
php artisan documents:audit --commit
```

Conflicts are saved as **pending legacy** uploads. New uploads are still checked against them.

4. Approve the legacy conflicts:
   - open **Settings → Upload Audit** and click **Allow** on each row, or **Allow all pending legacy uploads**;
   - or run:

```bash
php artisan documents:audit --commit --allow-existing-conflicts --actor=admin@example.com
```

5. The page shows the **enforcement start date** once fingerprints are committed.

> **Admin only:** Approving a legacy upload means “keep this old file”. It does **not** allow the same file to be reused on a future sale.

[SCREENSHOT: Upload Audit page with legacy rows and Allow action]

---

## 8. Audit Trail

Path: **Audit Trail** (Administration)

The audit trail shows who created, changed or deleted records. Use it to investigate:

- a changed price
- a deleted order or sale
- a stock adjustment
- a payroll or invoice change

Filters include date range and user. The trail is read-only.

---

## 9. System Maintenance

Path: **Settings → System Maintenance**

> **Danger:** This page can destroy data. Use only with a current database backup and a maintenance window.

Tabs:

| Tab | What it does |
|---|---|
| **Overview** | Lists tables, row counts and sizes. Provides **Browse Data**, **View Structure**, **Clear Table** and **Clear All Data**. |
| **Browse Data** | Read-only table browser with sorting and pagination. |
| **Structure** | Columns, types, defaults, keys and indexes. |
| **SQL Query** | Read-only `SELECT`, `SHOW`, `DESCRIBE` and `EXPLAIN` queries. |

Protected tables include users, locations, product types and system tables. They cannot be cleared or dropped.

> **Common mistake:** Using **Clear Table** to “reset” a module. This bypasses business rules and leaves related records orphaned. Use the proper void, reversal or archive process instead.

---

## 10. Administrator checklist

### Daily

- [ ] Check failed jobs and notifications.
- [ ] Review duplicate upload warnings escalated by finance.
- [ ] Confirm the queue worker and scheduler are running.

### Weekly

- [ ] Review new users and role changes.
- [ ] Check suspended accounts.
- [ ] Review the audit trail for unusual deletions or price changes.
- [ ] Confirm backups are completing.

### Monthly

- [ ] Review accounting period status.
- [ ] Review legacy upload approvals.
- [ ] Check warehouse and product setup for obsolete items.
- [ ] Review scheduled reports and recipients.

### Before a release

- [ ] Back up the database and `storage/`.
- [ ] Run the migrations.
- [ ] Run `documents:audit --commit` if the duplicate-upload feature is new.
- [ ] Rebuild caches.
- [ ] Restart queue workers.
- [ ] Run the UAT checklist in `docs/production-runbook.md`.
