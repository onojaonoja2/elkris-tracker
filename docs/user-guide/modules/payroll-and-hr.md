# Payroll & HR

> **Who uses this:** HR (prepare), Accountant/General Accountant/Manager/GM/Admin (approve, post, pay)
> **Last verified:** 27 November 2026

Payroll is deliberately split:

- **HR** prepares employees and payroll runs.
- **Finance** approves, posts and pays payroll.

HR cannot approve, post or pay payroll.

---

## 1. Employees

Path: **Employees** (HR/Finance)

| Field | Meaning |
|---|---|
| **Employee Number** | Unique staff ID, for example EMP-1001 |
| **First / Last Name** | Employee name |
| **Email / Phone** | Contact |
| **Department** | Finance, Sales, Operations, Production, Warehouse |
| **Job Title** | Role |
| **Employment Date** | Start date |
| **Status** | Active or Inactive |
| **Basic Salary** | Monthly basic |
| **Housing Allowance** | Monthly |
| **Transport Allowance** | Monthly |
| **Other Allowances** | Monthly |
| **Pension (PRA 2014)** | Include employee/employer pension |
| **National Housing Fund** | Include NHF |
| **Bank Name / Account Number** | Salary account |
| **Tax Identification Number** | TIN |
| **Notes** | HR notes |

> **Common mistake:** Leaving a resigned employee **Active**. Their salary and statutory deductions will continue.

---

## 2. Create a payroll run

Path: **Payroll → Create**

1. Enter the **Period Start** and **Period End**.
2. Confirm the employees to include.
3. Save as **Draft**.
4. Click **Calculate**.

**Result:** status **Calculated**; payroll items are generated with gross pay, PAYE, pension, NHF, NSITF, ITF, other deductions and net pay.

### Payroll statuses

| Status | Meaning |
|---|---|
| **Draft** | Created, not calculated |
| **Calculated** | Figures generated; awaiting approval |
| **Approved** | Finance approved; can be paid/posted |
| **Paid** | Salaries paid |
| **Cancelled** | Run cancelled |

---

## 3. Calculate payroll

1. Open the draft run.
2. Click **Calculate**.
3. Review **Payroll Items**:
   - basic
   - allowances
   - gross pay
   - PAYE
   - pension (employee/employer)
   - NHF
   - NSITF
   - ITF
   - other deductions
   - net pay
4. Correct employee data if needed and recalculate.

> **Common mistake:** Calculating before all employee changes are saved. Recalculate after any correction.

---

## 4. Approve and pay

### Finance approval

1. Open the calculated run.
2. Review totals and exceptions.
3. Click **Approve**.

**Result:** payroll is approved and can be posted/paid.

### Pay salaries

1. Open the approved run.
2. Click **Pay**.
3. Choose the **Bank / Cash Account**.
4. Confirm.

**Result:** net pay is posted and the payroll is marked **Paid**.

> **HR cannot perform these steps.** Send the calculated run to Finance.

---

## 5. Payslips and PDFs

- **Payslip** — individual employee payslip.
- **PDF** — payroll run summary.

HR and Finance can download payslips for approved/paid runs.

---

## 6. Statutory deductions

The Nigerian payroll calculator handles:

- **PAYE** — pay-as-you-earn tax
- **Pension** — employee and employer contributions
- **NHF** — National Housing Fund
- **NSITF** — employer contribution
- **ITF** — Industrial Training Fund

Statutory liabilities post to accounts **2400–2440** and are cleared through **Tax & Statutory → Remittances**.

> **Common mistake:** Paying net salaries without posting the statutory liabilities. The payroll run and remittance are separate steps.

---

## 7. Sample exercise

1. Create employee **EMP-1001 — Adebayo Johnson** with the sample salary.
2. Create a current-month payroll run.
3. Calculate.
4. Review gross, PAYE, pension, NHF, NSITF, ITF and net.
5. As HR, confirm the run is **Calculated**.
6. As Accountant, approve and pay.
7. Download the payslip.
8. Record the PAYE/pension remittance.

---

## 8. Common errors

| Error | Cause | Fix |
|---|---|---|
| Payroll total looks wrong | Missing employee change or wrong allowance | Correct employee, recalculate |
| HR cannot approve | Role separation | Send to Finance |
| Payslip missing | Run not approved/paid or employee excluded | Check run status and items |
| Statutory liability remains after remittance | Wrong type/period/amount | Check the remittance |
| Duplicate employee | Created twice | Merge/deactivate the duplicate |
