# Workflow — Production Cycle

> **Goal:** convert raw materials into finished goods and post the output and cost.
> **Roles:** Production Management, Warehouse Manager (raw materials), Accountant (costing), Manager/GM (review).

## Workflow map

```text
Raw materials available → BOM → Production run (materials deducted)
      ↓
Review
      ↓ Reviewed
Finished goods posted → Costing/variance
```

---

## Sample data

| Field | Value |
|---|---|
| BOM | BOM-OAT-650 |
| Finished product | Elkris Oat Flour 650g |
| Batch output | 240 pieces |
| Output warehouse | Central Lagos Warehouse |
| Work order | WO-2026-001 |
| Raw materials | Oat grain, packaging film, cartons |

---

## Steps

### 1. Receive raw materials

As **Kunle Adebayo** (warehouse with Raw Material Module):

1. Click **Receive Raw Materials**.
2. Choose the source (supplier/transfer).
3. Add raw materials and quantities.
4. Save.

**Expected result:** raw material stock increases.

### 2. Create the BOM

As **Zainab Lawal (Production Management)**:

1. Open **Bill of Materials → Create**.
2. Enter **BOM Code**: `BOM-OAT-650`.
3. Choose finished product and weight.
4. Enter batch output **240**.
5. Add raw materials, quantities, wastage and unit cost.
6. Add labour and overhead cost.
7. Save.

**Expected result:** the BOM is available for production runs.

### 3. Create the production run

1. Open **Production Runs → Create**.
2. Choose the BOM.
3. Enter **Work Order**: `WO-2026-001`.
4. Set production date.
5. Enter finished quantity **240**.
6. Choose **Output Warehouse = Central Lagos Warehouse**.
7. Confirm raw material lines.
8. Save.

**Expected result:** status **Pending Review**.

### 4. Confirm raw materials are in the production warehouse

Before creating the run, confirm the raw materials are available in the production warehouse.

- If they are already there, continue.
- If they are in another warehouse, use **Dispatch Raw Material** to move them first.

**Important:** Saving the production run deducts the raw-material quantities automatically. You do not need a separate dispatch step for materials already in the production warehouse.

**Expected result:** raw material stock is available in the production warehouse.

### 5. Review the run

As **Zainab Lawal** or the reviewer:

1. Open the run.
2. Click **Review**.
3. Choose **Reviewed**.
4. Add notes: `Yield within standard; packaging variance 1%.`
5. Confirm.

**Expected result:**

- status **Reviewed**;
- finished goods (240 pieces) posted to Central Lagos Warehouse;
- run locked;
- costing/variance recorded.

### 6. Review costing

Open **Production Costing**:

- standard cost vs actual material cost
- labour and overhead
- variance

**Expected result:** the run shows a cost per finished unit and a variance.

---

## Verification

- [ ] Raw material stock reduced
- [ ] Finished goods +240 in warehouse
- [ ] Run status = Reviewed
- [ ] Costing posted
- [ ] Stock ledger shows output
- [ ] No negative raw material stock

---

## Troubleshooting

| Problem | Fix |
|---|---|
| Cannot create run | Create BOM/receive raw materials |
| Output not posted | Set output warehouse and map product |
| Cannot edit run | Already reviewed; use adjustment |
| High variance | Check BOM, wastage and actual usage |
| Raw material missing | Receive/dispatch raw materials first |
