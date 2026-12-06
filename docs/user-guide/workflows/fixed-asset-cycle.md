# Workflow — Fixed Asset Cycle

> **Goal:** acquire, depreciate and dispose a fixed asset correctly.
> **Roles:** Finance (accountant/GA), Manager/GM/Admin (approval), custodian (physical custody).

## Workflow map

```text
Create asset → Capitalise
      ↓
Monthly depreciation
      ↓
Dispose → gain/loss posted
```

---

## Sample data

| Field | Value |
|---|---|
| Code | FA-1001 |
| Name | Delivery Van — Lagos 1 |
| Category | Motor Vehicle |
| Acquisition date | 1 January of the current year |
| Cost | ₦12,000,000 |
| Residual value | ₦1,200,000 |
| Useful life | 60 months |
| Method | Straight line |
| Monthly depreciation | ₦180,000 |
| Location | Central Lagos Warehouse |
| Custodian | Kunle Adebayo |

---

## Steps

### 1. Create the asset

As **Amaka Iwu**:

1. Open **Fixed Assets → Create**.
2. Enter code, name, category, acquisition date, cost and residual value.
3. Set useful life **60 months**, method **Straight line**.
4. Enter location, serial number and custodian.
5. Save.

**Expected result:** status **Active**, not yet capitalised.

### 2. Capitalise

1. Open the asset.
2. Click **Capitalize**.
3. Choose the **Posting Date** and **Funding Account** (bank/cash/payable).
4. Confirm.

**Expected result:** asset and journal entry posted to the fixed-asset ledger.

### 3. Run depreciation

1. Open **Depreciation Schedule**.
2. Choose the period.
3. Click **Run Depreciation**.
4. Confirm.

**Expected result:** ₦180,000 depreciation posted for the month; accumulated depreciation increases.

### 4. Dispose

1. Open the asset.
2. Click **Dispose**.
3. Enter the disposal date and proceeds.
4. Confirm.

**Expected result:** asset status **Disposed**; gain/loss posted.

---

## Verification

- [ ] Asset cost and residual are correct
- [ ] Capitalisation journal posted
- [ ] Monthly depreciation = ₦180,000
- [ ] Accumulated depreciation agrees with the schedule
- [ ] Disposal gain/loss posted
- [ ] Asset register updated

---

## Troubleshooting

| Problem | Fix |
|---|---|
| Cannot capitalise | Check funding account/period |
| Depreciation already run | Do not run twice for the same period |
| Wrong monthly amount | Check cost, residual and useful life |
| Disposal blocked | Check period/status |
| Asset not in register | Confirm capitalisation posted |
