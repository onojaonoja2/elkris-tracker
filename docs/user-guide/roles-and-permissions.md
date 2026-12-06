# Roles & Permissions

> **Who this is for:** every user, and administrators setting up accounts
> **Last verified:** 6 December 2026

The system uses **roles**, not individual permissions. A user has one **Primary Role** and may have **Additional Roles**. The primary role controls the landing dashboard; additional roles can open extra screens.

> **Admin only:** Only an Administrator or General Manager can assign additional roles.

---

## 1. Access at a glance

**Legend**

- ✅ Full use: view and the allowed create/edit actions
- 👁 View only
- ✍ Create/edit your own or assigned records
- ✔ Approve, verify, dispatch or authorise
- — No access
- “Limited” means the role can only act on specific records or specific users

| Area | Admin | Manager / GM | Supervisor | RM / ASM | Lead / Rep / Sales | Field / CSR / Merch / Open / Retail | Warehouse | Production | Finance | HR |
|---|---|---|---|---|---|---|---|---|---|---|
| Customers | ✅ | 👁 via Customer Search | 👁 | 👁 scoped | Lead/Rep ✅; Sales 👁 | ✅ | — | — | 👁 | — |
| Orders | ✅ | 👁 | — | 👁 scoped | ✍ | CSR: ✅ assigned; Merch/Field/Open/Retail: — | — | — | 👁 | — |
| Sales records | ✅ | ✅ | ✅ ✔ CSR/merch | ✅ ✔ scoped | — | CSR/Merch/Open/Retail: ✍ | Direct warehouse sale only | — | ✅ ✔ | — |
| Trial orders | ✅ | — | — | — | Field Agent: ✍ | — | — | — | — | — |
| Call logs & follow-ups | ✅ | ✅ | — | ✅ | — | — | — | — | — | — |
| Stock requests/transfers | ✅ | ✅ | ✅ ✔ | ✅ ✔ scoped | — | CSR/Merch/Open/Retail: ✍; Sales: request only | ✅ ✔ | — | 👁 ✔ | — |
| Stock counts/adjustments | ✅ | ✅ ✔ | ✅ ✔ | ✅ ✔ scoped | — | Counts via dashboard | ✅ ✔ | — | ✔ adjustments | — |
| Distributor inventory | ✅ | ✅ | ✅ submit/returns | ✅ scoped | — | — | — | — | ✅ count approval | — |
| Mini warehouses | ✅ | ✅ | 👁 | ✅ manage scoped | — | Stock requests | ✅ dispatch | — | 👁 | — |
| Procurement | ✅ | ✅ ✔ | 👁 ✔ receive | — | — | 👁 ✔ receive | — | 👁 ✔ POs | — | — |
| Production | ✅ | 👁 | — | — | — | — | ✅ | 👁 | — | — |
| Logistics/delivery | ✅ | ✅ | ✅ | ✅ scoped | — | — | ✅ | — | — | — |
| Finance & accounts | ✅ | ✅ | — | — | — | — | 👁 costing | — | ✅ | — |
| Payroll | ✅ | ✅ ✔ | — | — | — | — | — | ✅ ✔ | ✅ prepare | — |
| Reports & exports | ✅ | ✅ | ✅ | ✅ scoped | Dashboards/exports | Dashboards/exports | Dashboard | Dashboard | ✅ | HR dashboard |
| Users | ✅ | GM ✅; Manager limited | ✍ add CSR/merch | — | — | — | — | — | General Accountant/Auditor limited | — |
| Distributors | ✅ | ✅ create/manage | 👁 scoped | 👁 scoped | — | — | — | — | 👁 scoped | — |
| Settings / Upload Audit | ✅ | — | — | — | — | — | — | — | — | — |
| Audit Trail | ✅ | ✅ | — | — | — | — | — | — | — | — |

> **Auditor exception:** The Auditor also has full create access to Chart of Accounts, Accounting Periods, suppliers, purchase orders, goods received notes, bills of materials and stock adjustments.

> **Important:** Navigation is role-based. A module may be visible under a different sidebar group name for each role. If a screen is not in your sidebar, you may still reach it through your dashboard. Do not share direct links with users who do not have the role.

---

## 2. Role summaries

### Administrator

- **Lands on:** Manager Dashboard
- **Can access:** every module, every dashboard, System Maintenance, Order Settings, Upload Audit, Audit Trail and all records.
- **Key responsibilities:** user administration, master data, warehouse setup, product types and prices, chart of accounts, opening balances, period control, legacy upload approval, system health.
- **Restricted from:** nothing in the application.
- **Caution:** System Maintenance can truncate tables and drop data. Only use it with a tested backup.

### Manager

- **Lands on:** Manager Dashboard
- **Can access:** team analytics, customer search, sales records, stock transfers, stock counts and adjustments, procurement approvals, production view, logistics, finance, payroll approval, reports, audit trail and limited user creation (CSR/Open/Retail).
- **Cannot access:** System Maintenance, Order Settings and Upload Audit.
- **Key approvals:** purchase orders, stock adjustments, payroll, payment vouchers, invoices where management approval is required.

### General Manager

- **Lands on:** General Manager Dashboard
- **Can access:** all management analytics, procurement, production view, finance, payroll, users, reports and audit trail.
- **Cannot access:** System Maintenance, Order Settings and Upload Audit (reserved for Admin).
- **Key responsibilities:** executive oversight, high-value approvals, user creation and role assignment.

### Supervisor

- **Lands on:** Supervisor Dashboard
- **Can access:** CSR and Merchandiser lists and performance, distributor inventory counts, distributor damaged returns, customer view, sales records, stock transfer approvals, stock count approvals, damaged returns, dispatch requests, procurement view/receiving, delivery board.
- **Cannot access:** finance, payroll, system settings.
- **Key approvals:** CSR stock requests, CSR sales records, merchandiser sales, stock counts, distributor damaged returns, customer dispatch.
- **Key tasks:** add agents, submit distributor stock counts, manage distributor damaged returns on the distributor’s behalf.

### Regional Manager

- **Lands on:** Operations Dashboard
- **Can access:** CSR and Merchandiser activity in their region, merchandiser sales approvals, distributor inventory and damaged returns, mini warehouses in the region, stock and credit views, Sales Command.
- **Cannot access:** finance approval, payroll, system settings.
- **Key approvals:** scoped merchandiser and CSR sales, stock requests, stock counts and damaged returns.
- **Key tasks:** manage regional mini warehouses, approve field activity and review distributor inventory.

### Area Sales Manager (ASM)

- **Lands on:** Operations Dashboard
- **Can access:** CSR and Merchandiser activity in assigned states, merchandiser sales approvals, distributor inventory and damaged returns, mini warehouses in assigned states, Sales Command.
- **Cannot access:** finance approval, payroll, system settings.
- **Key approvals:** scoped merchandiser and CSR sales, stock requests, stock counts and damaged returns.
- **Key tasks:** manage area mini warehouses, resolve accountant-flagged merchandiser sales with merchandisers, approve field activity.

### Team Lead

- **Lands on:** Lead Dashboard
- **Can access:** team customers, customer assignment, call logs, orders initiated by the team, order assignment to CSRs, portfolio, team sales breakdown and exports.
- **Cannot access:** finance, payroll, procurement, settings.
- **Key tasks:** accept or reject assigned customers, assign customers to reps, assign orders to CSRs, monitor follow-ups and conversions.

### Portfolio Agent (Rep)

- **Lands on:** Portfolio Agent Dashboard
- **Can access:** own customers, assigned CSRs, order assignment, call logs, portfolio, team/portfolio sales and exports.
- **Cannot access:** finance, payroll, procurement, settings.
- **Key tasks:** manage the customer portfolio, accept assigned customers, assign orders to CSRs, log calls and follow up.

### Field Agent

- **Lands on:** Field Agent Dashboard
- **Can access:** own customers, trial orders, daily submissions and customer replacement requests.
- **Cannot access:** orders, sales records, finance, payroll, procurement, settings.
- **Key tasks:** add customers, submit trial orders, follow up and request replacements.

### Community Sales Representative (CSR)

- **Lands on:** CSR Dashboard
- **Can access:** own customers, assigned orders, own sales records, stock at hand, stock requests, credit sales, collections follow-up, damaged/warehouse returns.
- **Cannot access:** finance approval, procurement, payroll, settings.
- **Key tasks:** sell, collect payment proofs, request stock, accept assigned orders, confirm delivery, manage credit sales.

### Merchandiser

- **Lands on:** Merchandiser Dashboard
- **Can access:** own customers, own sales records, stock at hand, distributor inventory when assigned to a distributor, mini warehouse stock requests, credit sales.
- **Cannot access:** orders, finance approval, payroll, procurement, settings.
- **Key tasks:** sell from distributor inventory, held stock or an accessible mini warehouse; add customers; request stock; manage credit sales.
- **Assignment:** one primary Distributor or Team Lead assignment, managed through **Assign Merchandiser**.
- **Approval:** sales are approved by a scoped Supervisor, ASM or RM. The Accountant may only flag a sale for clarification.

### Open Market

- **Lands on:** Agent Dashboard
- **Can access:** own customers, own sales records, stock requests, stock at hand, credit sales, damaged/warehouse returns.
- **Cannot access:** orders, finance approval, procurement, payroll, settings.
- **Key tasks:** record market sales, upload receipts, request stock, manage customer credit.

### Retail Market

- **Lands on:** Agent Dashboard
- **Can access:** own customers, own sales records, stock requests, stock at hand, credit sales, damaged/warehouse returns.
- **Cannot access:** orders, finance approval, procurement, payroll, settings.
- **Key tasks:** record restaurant/hotel/supermarket sales, upload receipts, request stock, manage credit.

### Sales

- **Lands on:** Sales Dashboard
- **Can access:** orders, sales dashboard, stock requests/transfers, customers linked to orders, order assignment to CSRs, warehouse fulfilment, exports.
- **Cannot access:** finance approval, payroll, procurement, settings.
- **Key tasks:** record office sales, create/assign orders, request stock, monitor delivery progress.

### Warehouse Manager

- **Lands on:** Warehouse Dashboard
- **Can access:** warehouses, stock levels, stock requests/transfers, receiving and dispatch, stock counts, stock adjustments, damaged stock, warehouse returns, repacks, raw material receipts/dispatch, procurement receiving, delivery board.
- **Cannot access:** customer records, finance approval, payroll, settings.
- **Key tasks:** receive and dispatch stock, record direct warehouse sales, manage damaged stock, submit counts, keep warehouse stock accurate.

### Accountant

- **Lands on:** Accountant Dashboard
- **Can access:** chart of accounts, journals, invoices, payment vouchers, credit notes, bank reconciliation, accounting periods, debtor ageing/statements, finance subledgers, financial reports, tax/statutory, fixed assets, procurement view, production view, sales approvals, payroll approval, scheduled reports.
- **Cannot access:** System Maintenance, Order Settings, Upload Audit, user administration.
- **Key approvals:** sales records, stock transfers, stock adjustments, distributor stock counts, invoices, vouchers, payroll, statutory remittances.
- **Finance Zone:** the Admin/General Manager may assign the Accountant to North or South. The dashboard and linked records are then scoped to that zone; leaving it blank keeps national visibility.
- **Merchandiser sales:** the Accountant can only **flag** a merchandiser sale for ASM clarification. The Accountant cannot approve or reject merchandiser sales.

### General Accountant

- **Lands on:** General Accountant Dashboard
- **Can access:** everything an Accountant can access, plus limited user creation (Accountant and Warehouse Manager) and wider finance administration.
- **Cannot access:** System Maintenance, Order Settings, Upload Audit.
- **Key approvals:** same as Accountant, plus finance setup and user creation within the finance scope.

### Auditor

- **Lands on:** Auditor Dashboard
- **Can access:** everything an Accountant and General Accountant can access, plus the **Audit Trail**.
- **Can create:** Chart of Accounts, Accounting Periods, suppliers, purchase orders, goods received notes, bills of materials and stock adjustments.
- **Cannot access:** System Maintenance, Order Settings, Upload Audit.
- **Key oversight:** reviews finance activity, approvals and audit history; the role is a full finance superset, not a read-only audit role.
- **Creation and promotion:** an Administrator or General Manager can create an Auditor user directly, or promote an existing Accountant or General Accountant to Auditor from the user record. Accountants and General Accountants cannot promote themselves.

### Procurement Officer

- **Lands on:** Procurement Reports
- **Can access:** suppliers, purchase requisitions, purchase orders, shipments, landed costs, goods received notes (view) and procurement reports.
- **Can create:** suppliers, purchase requisitions, purchase orders, shipments and landed costs.
- **Can submit and send** purchase orders after approval.
- **Cannot approve** purchase orders, post goods received notes, or access finance, payroll, stock adjustments or settings.
- **Approvals:** Manager, Accountant, General Accountant, Auditor, General Manager and Admin approve purchase orders. Orders above the configured threshold require a General Accountant, Auditor, General Manager or Admin.

### Production Management

- **Lands on:** Production Dashboard
- **Can access:** production dashboard, raw materials, bills of materials, production runs, production costing, inventory valuation, production warehouses, stock output.
- **Cannot access:** sales, finance, payroll, procurement, settings.
- **Key tasks:** create production runs, consume raw materials, review output, post finished goods and monitor costing variance.

### HR

- **Lands on:** HR Dashboard
- **Can access:** employees, payroll preparation, calculation, payslips and HR dashboard.
- **Cannot access:** finance reports, invoices, tax/statutory, fixed assets, executive dashboard, procurement, settings.
- **Key restriction:** HR can **prepare** payroll but cannot approve, post, pay or remit it. Finance performs those steps.

---

## 3. Cross-role approval rules

| Decision | Who can approve |
|---|---|
| Customer assignment acceptance | Rep or Team Lead |
| Team Lead customer rejection/replacement | Team Lead |
| Order assignment acceptance | CSR |
| CSR sales record | Supervisor first, then Accountant/General Accountant/Auditor |
| Merchandiser sales record | Any scoped Supervisor, ASM or RM |
| Accountant merchandiser flag | ASM resolves; approver clears the flag |
| Non-CSR sales record | Accountant/General Accountant/Auditor |
| Distributor stock count | Supervisor submits; Accountant/General Accountant/Auditor approves |
| Distributor damaged return | Supervisor manages and approves |
| Mini warehouse stock receipt | RM/ASM responsible for the mini warehouse |
| Stock request/transfer | Supervisor, then Accountant/Auditor where required; Warehouse Manager dispatches |
| Stock adjustment | Manager/GM/Admin/Accountant/General Accountant/Auditor approves |
| Purchase requisition | Manager/GM/Admin/Accountant/General Accountant/Auditor |
| Purchase order | Manager/GM/Admin/Accountant/General Accountant/Auditor; above threshold requires General Accountant, Auditor, GM or Admin |
| Goods receipt | Warehouse Manager, Supervisor, Manager, GM or Admin |
| Invoice | Finance posts; management can void |
| Payment voucher | Finance posts |
| Payroll | Finance approves and pays; HR prepares |
| Journal entry reversal | Manager, GM or Admin |
| Sales record deletion | **Admin only** |
| Order deletion | **Admin only** |
| Legacy upload approval | **Admin only** |

---

## 4. Additional roles

A user can have more than one role. Examples:

- A **Warehouse Manager** who also covers **Sales**.
- A **Production Manager** who also manages a warehouse.
- A **General Accountant** who also acts as **Accountant**.
- An **Accountant** or **General Accountant** promoted to **Auditor**.
- A **Warehouse Manager** or **Manager** who also covers **Procurement Officer** duties.

When a user has additional roles, the system checks all of them for access. The **primary role** still determines the dashboard they land on.

> **Distributors are not login users.** A distributor is a directory record used for inventory and merchandiser assignment. Supervisors manage distributor stock counts and damaged returns on the distributor’s behalf.

---

## 5. Access troubleshooting

| Symptom | Likely cause | Fix |
|---|---|---|
| A page is missing from the sidebar | Role does not include it, or the navigation group is different | Check the role summary and your dashboard shortcuts |
| “You are not authorised” | Action requires a different role | Ask the approver with the correct role |
| Cannot see another team’s customers | Customer visibility is limited to your team/portfolio | Use the correct Team Lead/Rep assignment |
| Cannot create a user | Your role can only create certain roles | Ask Admin or General Manager |
| Cannot delete a sales record | Deletion is Admin-only | Ask the Administrator |
| Cannot approve payroll | HR prepares; Finance approves | Send to the Accountant/General Accountant |
