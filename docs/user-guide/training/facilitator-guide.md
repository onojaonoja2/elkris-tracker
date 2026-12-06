# Facilitator Guide

> **Who this is for:** trainers, supervisors and administrators running system training
> **Last verified:** 6 December 2026

---

## 1. Training objectives

By the end of the session, each participant should be able to:

1. Log in and navigate their role dashboard.
2. Find and use the screens relevant to their role.
3. Complete their daily tasks without help.
4. Read status badges and understand what action is expected.
5. Handle common errors and know who to escalate to.
6. Follow the approval and reversal rules.
7. Register agents, assign merchandisers, manage distributor inventory and use mini warehouses.

---

## 2. Session options

### Option A — 2-hour role overview

| Time | Topic |
|---|---|
| 0:00–0:10 | Welcome, login, screen layout |
| 0:10–0:30 | Role dashboard and navigation |
| 0:30–0:55 | Core daily task for the role |
| 0:55–1:10 | Break |
| 1:10–1:40 | Hands-on exercise |
| 1:40–1:55 | Common errors and escalation |
| 1:55–2:00 | Questions and sign-off |

### Option B — Half-day (4 hours)

Use Option A plus:

- module deep dive
- end-to-end workflow
- approval practice
- reporting/export
- assessment

### Option C — Full-day (6–7 hours)

Use Option B plus:

- cross-role workflow (sales → warehouse → finance)
- admin delete/upload audit
- finance period close
- full exercise set
- competency sign-off

---

## 3. Before the session

### Environment

- [ ] Training/local environment available
- [ ] Sample users created (see [Sample Data](../sample-data.md))
- [ ] Warehouses, mini warehouses, product types, prices and locations seeded
- [ ] A sample distributor and merchandiser created
- [ ] Chart of accounts and current periods created
- [ ] S3/storage configured for uploads
- [ ] Queue/scheduler running if scheduled reports are in scope
- [ ] Screen projector and test accounts ready

### Materials

- [ ] This user guide
- [ ] Role-specific exercises
- [ ] Sign-off checklist
- [ ] Sample data sheet
- [ ] Screenshot checklist (if capturing)

### Reset

Before each session, reset the training environment or reverse the previous session’s records. Never train in production.

---

## 4. Facilitation tips

- Demonstrate once, then let the participant do it.
- Use the sample data consistently.
- Ask the participant to read the status badge aloud.
- When an error occurs, ask “what does the message tell you?” before giving the answer.
- Emphasise approval and reversal rules; these prevent most data problems.
- For finance, stress **void/reverse**, not delete.
- For sales, stress the stock gate and duplicate upload rule.
- For warehouse, stress receiving rejected quantities and stock counts.

---

## 5. Screenshot capture list

Use these placeholders to build a screenshot library:

- login screen
- each role dashboard
- customer form and assignment actions
- order assignment with stock shortage
- CSR stock badge and Accept/Reject
- payment proof upload and duplicate error
- sales record approval
- credit collection
- stock request/dispatch/receive
- stock count
- procurement PO/GRN
- production run review
- delivery run/POD
- invoice/voucher/credit note
- payroll run/payslip
- Upload Audit page
- sales record delete confirmation
- System Maintenance warning

---

## 6. Common participant questions

| Question | Answer |
|---|---|
| Why can’t I see a page? | Role access or navigation group. Check the role guide. |
| Why is Accept missing? | CSR stock is insufficient or changed. Check the Stock badge. |
| Why is my order blocked? | The CSR does not hold the required stock. Request/receive stock. |
| Why can’t I approve? | Your role is not an approver, or the previous approval is missing. |
| Why can’t I edit? | The record is locked after approval. Void/reverse instead. |
| Why did my upload fail? | Duplicate content or unsupported file. Upload a different file. |
| Why can’t I delete? | Deletion is Admin-only or the period is closed. |
| Why is the dashboard empty? | Date filter or no records in the period. |

---

## 7. Assessment

Use the [Exercises](exercises.md) and [Sign-off Checklist](sign-off-checklist.md).

Pass standard:

- completes the role’s core task without help;
- explains the status and next action;
- follows the approval/reversal rules;
- knows when to escalate.

---

## 8. After the session

- Collect the sign-off checklist.
- Record who needs follow-up.
- Reset the training environment.
- Capture missing screenshots.
- Update the guide if the system changed.
