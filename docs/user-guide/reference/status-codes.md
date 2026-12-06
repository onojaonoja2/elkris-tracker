# Status Codes

> **Who this is for:** every user
> **Last verified:** 6 December 2026

Use this reference to understand what a badge means and what action is expected.

---

## Orders

| Status | Meaning | Next action |
|---|---|---|
| **Pending** | Created, not assigned | Assign to a CSR |
| **Assigned** | Waiting for CSR acceptance | CSR accepts/rejects |
| **Dispatched** | Stock/order on the way | Receive/confirm delivery |
| **Delivered** | Delivery confirmed | No further action |
| **Cancelled** | Order cancelled | No further action |

### Assignment status

| Status | Meaning |
|---|---|
| **None** | Not assigned |
| **Assigned** | Awaiting CSR acceptance |
| **Accepted** | CSR accepted |
| **Rejected** | CSR returned it |
| **Delivered** | Delivery completed |

---

## Trial orders

| Status | Meaning |
|---|---|
| **Pending** | Submitted, awaiting review |
| **Receipt Uploaded** | Receipt attached |
| **Verified by Accountant** | Accountant checked |
| **Approved** | Accepted; stock/balance updated |
| **Rejected** | Not accepted |

---

## Merchandiser sales

| Status | Meaning | Next action |
|---|---|---|
| **Pending** | Submitted; awaiting field approval | Supervisor/ASM/RM approves or rejects |
| **Approved** | Field approval completed | Finance may flag if there is an issue |
| **Rejected** | Field approver rejected; stock restored | Merchandiser reviews the reason |
| **Flagged** | Accountant raised an issue | ASM clarifies with merchandiser |
| **Flag Resolved** | ASM entered clarification | Approver clears/approves |
| **Field Approved** | Approved by Supervisor/ASM/RM | No further field action |

> A flagged pending sale cannot be approved until the flag is resolved. The Accountant does not approve merchandiser sales.

---

## Distributor stock counts

| Status | Meaning |
|---|---|
| **Pending** | Submitted by Supervisor; awaiting Accountant approval |
| **Approved** | Distributor inventory created/updated |
| **Rejected** | No inventory change; reason recorded |

---

## Distributor damaged returns

| Status | Meaning |
|---|---|
| **Pending** | Recorded by Supervisor; awaiting approval |
| **Approved** | Distributor inventory reduced |
| **Rejected** | No inventory change |

---

## Purchase requisitions

| Status | Meaning |
|---|---|
| **Draft** | Editable |
| **Submitted** | Awaiting approval |
| **Approved** | Can be converted to a PO |
| **Rejected** | Not approved |
| **Converted** | PO created |
| **Cancelled** | Cancelled |

---

## Purchase orders

| Status | Meaning |
|---|---|
| **Draft** | Editable |
| **Pending Approval** | Awaiting procurement approval |
| **Approved** | Approved, not sent |
| **Sent to Supplier** | Sent |
| **Partially Received** | Some items received |
| **Received** | All items received |
| **Rejected** | Not approved |
| **Cancelled** | Cancelled |
| **Closed** | Manually closed |

---

## Goods received notes

| Status | Meaning |
|---|---|
| **Draft** | Not posted |
| **Posted** | Inventory/accounting updated |
| **Cancelled** | Reversed/cancelled |

---

## Shipments

| Status | Meaning |
|---|---|
| **Planned** | Planned |
| **Booked** | Booked with carrier |
| **In Transit** | On the way |
| **At Port** | At port |
| **Customs Clearance** | Clearing |
| **Cleared** | Cleared |
| **Received** | Received |
| **Cancelled** | Cancelled |

---

## Landed costs

| Status | Meaning |
|---|---|
| **Draft** | Not posted |
| **Posted** | Cost capitalised |
| **Cancelled** | Cancelled |

---

## Invoices

| Status | Meaning |
|---|---|
| **Draft** | Editable; not posted |
| **Posted** | Posted to ledger |
| **Partially Paid** | Some payment received |
| **Paid** | Fully paid |
| **Void** | Reversed; kept for audit |

---

## Payment vouchers

| Status | Meaning |
|---|---|
| **Draft** | Editable |
| **Posted** | Ledger updated |
| **Cancelled** | Reversed/cancelled |

---

## Journal entries

| Status | Meaning |
|---|---|
| **Draft** | Editable |
| **Posted** | Posted to ledger |
| **Reversed** | Reversal entry created |

---

## Credit notes

| Status | Meaning |
|---|---|
| **Draft** | Editable |
| **Posted** | Posted to ledger |
| **Void** | Reversed |

---

## Delivery runs and stops

### Run

| Status | Meaning |
|---|---|
| **Planned** | Not dispatched |
| **Dispatched** | On the road |
| **Completed** | All stops resolved |
| **Cancelled** | Cancelled |

### Stop

| Status | Meaning |
|---|---|
| **Pending** | Not delivered |
| **Delivered** | POD captured |
| **Failed** | Delivery failed |
| **Returned** | Goods returned |

---

## Stock transfers

| Status | Meaning |
|---|---|
| **Draft** | Editable |
| **Requested** | Awaiting approval/dispatch |
| **Approved** | Approved, awaiting dispatch |
| **Dispatched** | Stock left source |
| **Received** | Destination confirmed |
| **Collected** | Collected from agent |
| **Cancelled** | Cancelled/rejected |

---

## Stock adjustments

| Status | Meaning |
|---|---|
| **Pending** | Awaiting approval |
| **Approved** | Stock/accounting updated |
| **Rejected** | Not approved |

### Type

- **Increase**
- **Decrease**

---

## Stock counts

| Status | Meaning |
|---|---|
| **Pending** | Awaiting approval |
| **Approved** | Stock replaced/incremented |
| **Rejected** | No stock change |

---

## Production runs

| Status | Meaning |
|---|---|
| **Pending Review** | Editable |
| **Reviewed** | Output posted; locked |
| **Flagged** | Locked for investigation |

---

## Payroll

| Status | Meaning |
|---|---|
| **Draft** | Not calculated |
| **Calculated** | Figures ready for approval |
| **Approved** | Finance approved |
| **Paid** | Salaries paid |
| **Cancelled** | Run cancelled |

---

## Fixed assets

| Status | Meaning |
|---|---|
| **Active** | In use/depreciating |
| **Fully Depreciated** | No further depreciation |
| **Disposed** | Removed from use |

---

## Employees

- **Active**
- **Inactive**

---

## Call outcomes

- **Connected**
- **Left Voicemail**
- **Not Reachable**
- **Wrong Number**
- **Will Call Back**
- **No Answer**

---

## Reports

### Frequency

- **Daily**
- **Weekly**
- **Monthly**

### Types

Sales Summary, Profit & Loss, Trial Balance, Debtor Ageing, Inventory Valuation, Open Purchase Orders, Delivery Performance, Production Variance, Payroll Summary, VAT Return, WHT Schedule, Fixed Asset Register.

---

## Statutory remittance types

- **PAYE**
- **Pension**
- **NHF**
- **NSITF**
- **ITF**
- **WHT**
- **Net Pay**
- **Other**
