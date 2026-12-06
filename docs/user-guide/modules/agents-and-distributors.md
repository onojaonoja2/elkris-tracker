# Agents, Distributors & Mini Warehouses

> **Who uses this:** Admin, General Manager, Manager, Supervisor, Regional Manager, Area Sales Manager, Accountant, Merchandiser
> **Last verified:** 6 December 2026

This guide covers the unified agent management process for **Community Sales Representatives (CSRs)** and **Merchandisers**, the separate **Distributor** inventory process, and **mini warehouses** managed by Regional Managers and Area Sales Managers.

---

## 1. Add Agent

Path: **Supervisor Dashboard → Add Agent** or **Manager Dashboard → Add Agent**

The **Add Agent** page replaces the old dedicated Add CSR / Add User shortcuts for field-agent creation.

1. Click **Add Agent**.
2. Choose the agent category:
   - **Community Sales Representative (CSR)**
   - **Merchandiser**
3. Complete the user form.
4. Save.

### CSR setup

A CSR requires a state and uses the existing CSR sales, order, customer and EPA/portfolio workflow.

### Merchandiser setup

A merchandiser requires a state and may have:

- LGA
- Assigned cities
- A distributor assignment
- A team-lead assignment

Merchandisers do **not** use the EPA/portfolio pairing process.

> **Common mistake:** Creating a merchandiser through a role outside the Add Agent page and then expecting the merchandiser dashboard and assignment rules to appear. Use **Add Agent → Merchandiser**.

---

## 2. Assign Merchandiser

Path: **Assign Merchandiser** in the sidebar

This page is separate from CSR/EPA assignment.

1. Open **Assign Merchandiser**.
2. Find the merchandiser.
3. Click **Assign** or **Reassign**.
4. Choose the assignment type:
   - **Distributor**
   - **Team Lead**
5. Select the distributor or team lead.
6. Confirm.

**Result:** the merchandiser has one primary assignment.

### Rules

- A merchandiser can be assigned to **one distributor or one team lead**.
- Reassignment replaces the previous assignment.
- Team Leads can self-assign unassigned merchandisers in their state, but cannot assign a merchandiser to a distributor.
- Supervisors, ASMs, RMs and managers see merchandisers within their scope.

### Unassign

1. Open **Assign Merchandiser**.
2. Find the merchandiser.
3. Click **Unassign**.
4. Confirm.

**Result:** the merchandiser returns to the unassigned pool.

---

## 3. Merchandiser dashboard

Merchandisers land on the **Merchandiser Dashboard**.

The dashboard includes:

- **New Sale**
- **New Customer**
- **My Sales Records**
- **Stock at Hand**
- **Credit Sales**
- **Distributor Inventory** when assigned to a distributor
- **My Customers**
- **Request Stock** when a mini warehouse is available

### Sale sources

A merchandiser can sell from:

- **Distributor inventory** when assigned to a distributor
- **Held stock**
- **Mini warehouse stock** when one serves their location

### Distributor sales

When a merchandiser is assigned to a distributor:

1. Open **New Sale**.
2. Select **Distributor inventory** as the stock source.
3. Add the customer and products.
4. Save.

**Result:** the distributor’s approved inventory is reduced immediately and a sales record is created.

> **Important:** the distributor must have an approved stock count before the merchandiser can sell from that distributor’s inventory.

### Customer addition

Merchandisers can create customers in their own portfolio using **New Customer** or **Customers → Create**.

They see only their own customers.

---

## 4. Merchandiser sales approval

Path: **Supervisor Dashboard / Manager Dashboard / Sales Operations Dashboard → Merchandiser Sales Approval**

Merchandiser sales are approved by **any one** of:

- Supervisor
- Area Sales Manager
- Regional Manager

…within whose scope the merchandiser falls.

### Approve a sale

1. Open **Merchandiser Sales Approval**.
2. Select the sale.
3. Click **Approve**.
4. Add approval notes.
5. Confirm.

**Result:** the sale becomes **Approved**. The stock balance and accounting posting are handled according to the configured finance settings.

### Reject a sale

1. Open the sale.
2. Click **Reject**.
3. Enter the reason.
4. Confirm.

**Result:** the sale becomes **Rejected** and any deducted stock is restored to its source.

### Accountant flagging

The Accountant does **not** approve or reject merchandiser sales.

If the Accountant finds an issue:

1. Open **Sales Records** or the **Pending Sales Record Verifications** widget.
2. Find the merchandiser sale.
3. Click **Flag Issue**.
4. Enter the clarification needed.
5. Confirm.

**Result:** the sale is marked **Flagged** and the ASM is notified.

### Resolve a flag

1. The ASM clarifies the issue with the merchandiser.
2. Open **Merchandiser Sales Approval**.
3. Select the flagged sale.
4. Click **Resolve Flag**.
5. Enter the clarification/resolution notes.
6. Confirm.
7. The sale can then be approved or rejected by an authorised field approver.

A flagged pending sale cannot be approved until the flag is resolved.

---

## 5. Distributor creation

Path: **Distributors** in the sidebar or **Add Distributor** on the Manager / Supervisor dashboard

Who can create distributors:

- Admin
- General Manager
- Manager
- National Supervisor

State Supervisors, Regional Managers and ASMs cannot create distributors.

### Create a distributor

1. Open **Distributors → Create**.
2. Enter the distributor name.
3. Add contact person, phone, email and address.
4. Choose the state and LGA.
5. Save.

**Result:** the distributor record is created. Distributors do **not** have a system login.

> **Note:** Supervisors manage distributor stock counts and damaged returns on the distributor’s behalf.

---

## 6. Distributor inventory

Distributor inventory is created through a physical count.

### Submit a distributor count

Path: **Supervisor Dashboard → Distributor Inventory Counts → Submit Count**

1. Find the distributor.
2. Click **Submit Count**.
3. Choose whether this is an initial or additional count.
4. Add the product, weight and physical quantity.
5. Add notes.
6. Submit.

**Result:** the count is **Pending** and waits for Accountant approval.

### Accountant approval

Path: **Accountant Dashboard → Stock Count Final Approvals**

1. Open the pending distributor count.
2. Check the submitted quantities.
3. Click **Final Approve** or **Reject**.
4. Confirm.

**Result:** approval creates or updates the distributor’s inventory. Rejection leaves inventory unchanged.

### View distributor inventory

- Supervisors, ASMs, RMs and managers can open **Distributor Inventory Counts → View Inventory**.
- The Accountant can view distributor inventory in the assigned finance zone.
- The distributor profile shows assigned merchandisers and stock status.

### Inventory rules

- **Initial count:** replaces the distributor’s inventory with the counted items.
- **Additional count:** adds the counted quantities to existing inventory.
- **Sale:** reduces distributor inventory.
- **Sale rejection:** restores distributor inventory.
- **Damaged return:** reduces distributor inventory.
- Every movement is written to the stock ledger.

> **Common mistake:** Selling from a distributor before the Accountant has approved the opening count. The sale will be blocked because no approved inventory exists.

---

## 7. Distributor damaged returns

Distributors do not log in, so Supervisors manage their damaged returns.

Path: **Supervisor Dashboard → Distributor Damaged Returns → Record Distributor Damage**

1. Choose the distributor.
2. Choose the product and weight.
3. Enter the quantity.
4. Enter the reason.
5. Save.
6. Approve the return.

**Result:** the distributor inventory is reduced immediately and the movement is recorded.

The Accountant has visibility but does not approve distributor damaged returns.

---

## 8. Mini warehouses

Mini warehouses are real warehouses used by Regional Managers and Area Sales Managers to supply CSRs and merchandisers in their area.

### Create and assign a mini warehouse

Path: **Warehouses → Create**

1. Enter the warehouse name.
2. Choose **Mini Warehouse** as the type.
3. Choose the state and LGA.
4. Select the **Regional Manager** or **Area Sales Manager** as manager.
5. Save.

The selected state must belong to the manager’s region or assigned states.

### Stock flow

- Central/State Warehouse → Mini Warehouse
- Mini Warehouse → CSR / Merchandiser
- Mini Warehouse → direct sale by the RM/ASM

### Receive stock into a mini warehouse

1. The central/state warehouse dispatches stock to the mini warehouse.
2. The RM/ASM opens the **Incoming Mini Warehouse Stock** widget.
3. Click **Receive**.
4. Confirm.

**Result:** the mini warehouse inventory increases.

### CSR / merchandiser stock requests

When a CSR or merchandiser requests stock, the system prefers:

1. A mini warehouse in their state
2. A regional mini warehouse
3. A standard warehouse if no mini warehouse is available

### Direct mini warehouse sales

RM/ASM can record a sale from their mini warehouse using **Record Mini Warehouse Sale**.

1. Choose the mini warehouse.
2. Add products and quantities.
3. Add optional customer details and payment proof.
4. Save.

**Result:** mini warehouse stock is reduced and the sale enters the normal finance review process.

---

## 9. RM / ASM Operations Dashboard

Regional Managers and Area Sales Managers land on the **Operations Dashboard**. Sales Command remains available separately for targets and regional analytics.

The dashboard includes:

- CSR and Merchandiser overview
- Merchandiser sales approvals
- Distributor inventory and damaged returns
- Sales, credit and customer views
- Stock and stock-count approvals
- Stock transfer approvals
- Mini warehouse stock, incoming stock, dispatches and direct sales

All data and approval actions are limited to the manager’s region or assigned states.

### Regional Manager

Sees agents, distributors and mini warehouses in their sales region.

### Area Sales Manager

Sees agents, distributors and mini warehouses in their assigned states.

### Approval responsibilities

RM/ASM can approve or reject:

- Merchandiser sales
- CSR sales within their scope
- Stock requests
- Stock counts
- Damaged returns

---

## 10. Accountant finance zone

Admin/General Manager can assign an Accountant to **North** or **South** in the user record.

- **Finance Zone assigned:** the Accountant dashboard and linked records show only that zone.
- **No Finance Zone assigned:** national visibility remains.

The Accountant sees distributor counts and merchandiser flags in the assigned zone.

The Accountant **cannot approve merchandiser sales** — only flag them.

---

## 11. Common mistakes

- Creating a merchandiser without a distributor or team lead and expecting sales approval to route automatically.
- Selling from a distributor before its count is approved.
- Using the CSR/EPA assignment flow for a merchandiser.
- Assigning a merchandiser to a distributor outside the merchandiser’s state.
- Expecting the Accountant to approve a merchandiser sale instead of flagging it.
- Recording a distributor damaged return without approving it; inventory does not change until approval.
- Dispatching stock to a mini warehouse and not receiving it at the destination.

---

## 12. Escalate to

| Issue | Escalate to |
|---|---|
| Add Agent / role creation | Manager, General Manager or Admin |
| Merchandiser assignment | Supervisor, ASM or RM |
| Merchandiser sale flag | ASM |
| Distributor creation | Admin, Manager, General Manager or National Supervisor |
| Distributor inventory count | Supervisor submits; Accountant approves |
| Mini warehouse assignment | Admin or General Manager |
| Mini warehouse stock receipt | RM/ASM responsible for the mini warehouse |
| Accountant zone | Admin or General Manager |
