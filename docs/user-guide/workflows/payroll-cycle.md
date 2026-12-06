# Workflow — Payroll Cycle

> **Goal:** prepare, calculate, approve, pay and remit payroll.
> **Roles:** HR (prepare), Finance (approve/pay), Admin (oversight).

## Workflow map

```text
Employees updated
      ↓
Payroll run → Calculate
      ↓
Finance approves → Pay → Payslips
      ↓
Statutory remittances
```

---

## Sample data

| Employee | Basic | Housing | Transport | Other | Pension | NHF |
|---|---:|---:|---:|---:|---|---|
| EMP-1001 Adebayo Johnson | ₦450,000 | ₦150,000 | ₦80,000 | ₦30,000 | Yes | Yes |
| EMP-1002 Maryam Yusuf | ₦300,000 | ₦100,000 | ₦50,000 | ₦20,000 | Yes | Yes |
| EMP-1003 Peter Okoro | ₦350,000 | ₦120,000 | ₦60,000 | ₦25,000 | Yes | Yes |

Payroll period: current month.

---

## Steps

### 1. Update employee data

As **Halima Abubakar (HR)**:

1. Open **Employees**.
2. Add/update new employees, salary changes, bank details and statutory flags.
3. Mark resigned employees **Inactive**.

**Expected result:** employee records are current.

### 2. Create the payroll run

1. Open **Payroll → Create**.
2. Set **Period Start** and **Period End** to the current month.
3. Save as **Draft**.

### 3. Calculate

1. Click **Calculate**.
2. Review each **Payroll Item**:
   - basic and allowances
   - gross pay
   - PAYE
   - pension (employee/employer)
   - NHF
   - NSITF
   - ITF
   - other deductions
   - net pay
3. Fix employee data and recalculate if needed.

**Expected result:** status **Calculated**.

### 4. Finance approval

As **Amaka Iwu** or **Ibrahim Musa**:

1. Open the calculated run.
2. Review totals and exceptions.
3. Click **Approve**.

**Expected result:** status **Approved**.

### 5. Pay salaries

1. Click **Pay**.
2. Choose **Bank / Cash Account**.
3. Confirm.

**Expected result:** status **Paid**; net pay posted.

### 6. Payslips

1. Open the run.
2. Click **Payslip** for an employee.
3. Download/print.

### 7. Remit statutory

1. Open **Tax & Statutory → Remittances**.
2. Record PAYE, pension, NHF, NSITF and ITF payments.
3. Post.

**Expected result:** statutory liabilities clear; bank reduces.

---

## Verification

- [ ] Gross, deductions and net agree with payroll items
- [ ] Run status = Paid
- [ ] Payslips available
- [ ] Statutory liabilities posted/remitted
- [ ] Bank payment matches net pay
- [ ] HR did not approve/pay

---

## Troubleshooting

| Problem | Fix |
|---|---|
| HR cannot approve | Role separation; send to Finance |
| Payroll total wrong | Correct employee data and recalculate |
| Payslip missing | Run not approved/paid |
| Statutory balance remains | Check remittance type/period/amount |
| Duplicate employee | Deactivate/merge the duplicate |
