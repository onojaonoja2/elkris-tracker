# Workflow — Customer Onboarding

> **Goal:** create a customer, route them to the right team, gain acceptance and start follow-up.
> **Roles:** Field Agent/CSR (create), Team Lead (assign), Rep (accept), Team Lead (replacement).

## Workflow map

```text
Create customer
      ↓
Team Lead assigns Rep/Lead
      ↓
Rep accepts ──→ Reject → Team Lead requests replacement
      ↓
Call log + follow-up
```

---

## Sample data

| Field | Value |
|---|---|
| Customer | Amina Bello |
| Phone | 08035550201 |
| Address | 12 Adeola Odeku Street, Victoria Island |
| State / LGA | Lagos / Lagos Island |
| Priority | High |
| Created by | Chidi Nwosu (CSR) |
| Team Lead | Ngozi Eze |
| Rep | Emeka Obi |

---

## Steps

### 1. Create the customer

As **Chidi Nwosu (CSR)**:

1. Open **Customers → Create**.
2. Enter the name, phone, state, LGA, city and address.
3. Set **Priority = High** and **Diabetic Awareness = Yes**.
4. Click **Create**.

**Expected result:** the customer is saved and linked to Chidi as the agent.

### 2. Team Lead assigns the customer

As **Ngozi Eze (Team Lead)**:

1. Open **Customers**.
2. Find **Amina Bello**.
3. Click **Assign to Rep**.
4. Choose **Emeka Obi — Portfolio Agent**.
5. Confirm.

**Expected result:** Amina shows **Assignment Status = Pending** for Emeka.

### 3. Rep accepts

As **Emeka Obi (Rep)**:

1. Open **Customers** or **Portfolio**.
2. Find the pending customer.
3. Click **Accept**.

**Expected result:** the customer becomes active. Day-3 and Day-7 follow-up dates are created.

### 4. Log the first call

1. Open Amina’s customer record.
2. Click **Log Call**.
3. Outcome: **Connected**.
4. Notes: `Wants 2 cartons of Oat Flour 650g next week.`
5. Set **Proposed Next Call Date** to 3 days from today.
6. Save.

**Expected result:** the call appears in **Call Logs** and the follow-up is visible on the dashboard.

### 5. If the Rep rejects

1. Rep clicks **Reject** and enters a reason.
2. Team Lead opens the rejected customer.
3. Click **Request Replacement**.

**Expected result:** the customer is flagged **Needs Replacement** and can be reassigned.

---

## Verification

- Customer shows the correct **Assigned Leads / Reps**.
- Assignment status is **Accepted**.
- A call log exists with the next call date.
- The customer appears in **Upcoming Follow-ups**.

---

## Troubleshooting

| Problem | Fix |
|---|---|
| Phone rejected | Use 11 digits only |
| Customer not visible to Rep | Check assignment and team |
| Rep cannot accept | Customer assigned to another Rep |
| No follow-up dates | Customer not yet accepted |
