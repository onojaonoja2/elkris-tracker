# Production

> **Who uses this:** Production Management, Warehouse Manager (raw materials), Accountant (costing), Manager/GM (review)
> **Last verified:** 27 November 2026

Production converts **raw materials** into finished goods.

**Raw Materials → Bill of Materials → Production Run → Review → Finished Goods**

---

## 1. Raw materials

Path: **Raw Materials**

| Field | Meaning |
|---|---|
| **Name** | Raw material, for example Oat Grain |
| **Unit of Measure** | kg, litre, piece |
| **Current Stock Quantity** | Quantity on hand |
| **Reorder Level** | Alert threshold |
| **Standard Unit Cost** | Cost used for BOM/costing |
| **Active** | Inactive materials should not be used |

Raw materials are received through **Receive Raw Materials**. Use **Dispatch Raw Material** when you need to move raw material stock to the production warehouse.

> **Important:** Creating a production run deducts the raw-material quantities from the production warehouse immediately. Confirm the material is in the right warehouse before saving the run.

> **Warehouse requirement:** The warehouse must have **Raw Material Module** enabled.

---

## 2. Bills of materials (BOM)

Path: **Bill of Materials**

A BOM defines what is needed to produce a batch.

1. Click **Create**.
2. Enter **BOM Code**, for example `BOM-OAT-650`.
3. Choose **Finished Product** and **Finished Weight**.
4. Enter **Batch Output Quantity**.
5. Add **Raw Material Components**:
   - raw material
   - quantity
   - wastage %
   - unit cost
6. Add **Standard Labour Cost** and **Standard Overhead Cost**.
7. Save.

**Result:** the BOM can be used by production runs and costing.

> **Common mistake:** Using a BOM whose output weight does not match the finished product weight.

---

## 3. Production run

Path: **Production Runs → Create**

1. Choose the **Bill of Materials**.
2. Enter the **Work Order Number**.
3. Set the **Production Date**.
4. Enter the **Finished Quantity** (pieces).
5. Choose the **Output Warehouse**.
6. Confirm the raw-material lines and quantities.
7. Add **Production Notes**.
8. Save.

**Result:** status **Pending Review**.

### Review

1. Open the run.
2. Click **Review**.
3. Choose **Reviewed** or **Flagged**.
4. Add notes.
5. Confirm.

**Result:**

- **Reviewed:** finished goods are posted to the output warehouse (if mapped to a stockable product), and the run is locked.
- **Flagged:** the run is locked for investigation; no finished goods posting.

### Production statuses

| Status | Meaning |
|---|---|
| **Pending Review** | Editable; not yet reviewed |
| **Reviewed** | Finished goods posted; locked |
| **Flagged** | Locked for investigation |

---

## 4. Costing

The system tracks:

- standard cost
- actual material cost
- labour cost
- overhead cost
- total cost
- variance

Use **Production Costing** and **Inventory Valuation** to review:

- material usage variance
- labour/overhead variance
- cost per finished unit

> **Common mistake:** Reviewing a run without checking actual raw-material usage. The variance will be wrong.

---

## 5. Sample exercise

1. Create **BOM-OAT-650** for **Elkris Oat Flour 650g**, batch output **240 pieces**.
2. Add raw materials and standard labour/overhead.
3. Create production run **WO-2026-001** for 240 pieces.
4. Choose **Central Lagos Warehouse** as output.
5. Save, then review as **Reviewed**.
6. Confirm 240 pieces were added to the warehouse and the run is locked.

---

## 6. Common errors

| Error | Cause | Fix |
|---|---|---|
| Cannot create run | No BOM/raw material | Create the BOM and receive raw materials |
| Output not posted | No output warehouse or no product mapping | Set the output warehouse and map the finished product |
| Cannot edit run | Already reviewed | Create a correction/adjustment instead |
| High variance | Wrong BOM, wastage or actual usage | Investigate material usage and BOM |
| Raw material stock missing | Receipt not posted | Receive raw materials first |
