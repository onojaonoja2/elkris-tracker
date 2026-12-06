# Role Guide — Operations

> **Covers:** Warehouse Manager, Production Management
> **Last verified:** 6 December 2026

---

## Warehouse Manager

### You land on

**Warehouse Dashboard**.

### Your daily routine

1. Review pending dispatch requests.
2. Receive incoming stock from suppliers or transfers.
3. Dispatch stock to CSRs, sales, mini warehouses or other warehouses.
4. Record direct warehouse sales.
5. Submit stock counts and resolve variances.
6. Record damaged stock and warehouse returns.
7. Repack bulk stock into sellable SKUs where applicable.
8. Receive or dispatch raw materials if the warehouse has the raw-material module.

### Your dashboard actions

| Action | Purpose |
|---|---|
| **Receive Stock** | Receive a transfer from another warehouse or agent |
| **Dispatch Stock** | Send stock to an agent, warehouse or order |
| **Record Sale** | Record a direct warehouse sale |
| **Receive Raw Materials** | Receive raw materials into the raw-material module |
| **Dispatch Raw Material** | Send raw materials to production |
| **Repack Stock** | Convert bulk bags into cartons/pieces |
| **Submit Stock Count** | Count physical stock |
| **Damaged Stock** | Record and process damaged inventory |

### Sample task — dispatch stock to a CSR

1. Open **Pending Warehouse Dispatch Requests**.
2. Find the request for **Chidi Nwosu**, 48 pieces of Oat Flour 650g.
3. Check that Central Lagos Warehouse has at least 48 pieces.
4. Click **Dispatch**.
5. Confirm.

**Expected result:** warehouse stock reduces by 48. The CSR can receive the stock. The transfer status becomes **Dispatched**.

### Sample task — receive stock

1. Open **Stock Transfers** and filter **Status = Dispatched**.
2. Open the incoming transfer.
3. Click **Receive**.
4. Check the accepted and rejected quantities for each item.
5. Enter a rejection reason if any quantity is rejected.
6. Confirm.

**Expected result:** accepted stock is added to your warehouse or the agent’s stock-at-hand. The transfer becomes **Received**.

### Sample task — record a direct warehouse sale

1. Click **Record Sale**.
2. Add the products and quantities.
3. Enter the customer name and phone if available.
4. Upload the receipt/payment proof.
5. Choose the stock source.
6. Save.

**Expected result:** inventory is deducted immediately and a sales record is created for finance approval.

### Sample task — submit a stock count

1. Click **Submit Stock Count**.
2. Review the system quantity for each product.
3. Enter the **Physical Stock Count**.
4. Add notes for any variance.
5. Submit.

**Expected result:** the count goes for supervisor/accountant approval before stock is adjusted.

### Mini warehouses

A **Mini Warehouse** is a warehouse type managed by a Regional Manager or Area Sales Manager.

- Central/state warehouses dispatch stock to mini warehouses.
- The RM/ASM receives the stock and dispatches it to CSRs or merchandisers in their area.
- The RM/ASM can also record direct mini-warehouse sales.
- The full Warehouse Dashboard remains restricted to Warehouse Managers. RM/ASM use the **Operations Dashboard** for their mini warehouses.

### Common mistakes

- Dispatching more than the available warehouse quantity.
- Receiving a transfer without checking rejected quantities.
- Recording a direct sale without a receipt when the sale is not credit.
- Clearing a stock variance by editing stock directly instead of using a stock count/adjustment.

### Escalate to

- **Supervisor/Manager** for stock approval and adjustments.
- **Accountant** for inventory valuation and cost issues.
- **Production Management** for raw material shortages.

---

## Production Management

### You land on

**Production Dashboard**.

### Your daily routine

1. Review raw material stock and production runs.
2. Create or review bills of materials (BOMs).
3. Create production runs for the day/week.
4. Confirm raw materials are in the production warehouse; dispatch them there if needed.
5. Review output quantity and costing.
6. Post finished goods to the output warehouse.
7. Investigate material, labour and overhead variances.

### What you can do

- Manage raw materials and BOMs.
- Create and review production runs.
- Consume raw materials and post finished goods.
- View production costing and inventory valuation.
- Manage warehouses assigned to you, including production/raw-material modules.

### Sample task — create a production run

1. Open **Production Runs → Create**.
2. Choose **Bill of Materials**: `BOM-OAT-650`.
3. Enter **Work Order Number**: `WO-2026-001`.
4. Enter **Production Date**: today.
5. Set **Finished Quantity**: 240 pieces.
6. Choose **Output Warehouse**: Central Lagos Warehouse.
7. Confirm the raw-material lines and quantities.
8. Save.

**Expected result:** the run is created as **Pending Review** and raw materials are reserved/consumed according to the BOM.

### Sample task — review a production run

1. Open the production run.
2. Click **Review**.
3. Choose **Reviewed** or **Flagged**.
4. Add accountant/production notes.
5. Confirm.

**Expected result:** if reviewed and mapped to a stockable product, finished goods are posted to the output warehouse and the run is locked.

### Common mistakes

- Creating a run without an output warehouse.
- Reviewing a run without checking actual material usage.
- Using a BOM that does not match the finished product/weight.
- Repacking stock without recording the conversion.

### Escalate to

- **Accountant** for production costing, WIP and variance postings.
- **Warehouse Manager** for raw material receipt/dispatch.
- **General Manager** for repeated production variances.
