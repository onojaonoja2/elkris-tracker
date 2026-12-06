# Customers & Follow-ups

> **Who uses this:** Admin, Manager, General Manager, Supervisor, Regional Manager, ASM, Team Lead, Portfolio Agent, Field Agent, CSR, Merchandiser, Open Market, Retail Market
> **Last verified:** 6 December 2026

Customers are the centre of the sales process. A customer can be owned by an agent, assigned to a Team Lead/Rep, followed up by phone, and linked to orders, sales and trial orders.

---

## 1. Where customers appear

| Screen | Use |
|---|---|
| **Customers** | Main list, create/edit, assignment and call logs |
| **Customer Search** | Admin/Manager/General Manager search across all customers |
| **Portfolio** | Rep/Team Lead view of their own portfolio |
| **Agent Customer View** | Supervisor/Manager view of agent-submitted customers |
| **Customer tab on an order** | Quick customer details when processing an order |

> **Visibility:** A user sees only the customers they are allowed to see. Team Leads see their team; Reps see their portfolio and paired CSRs; field agents and merchandisers see their own customers; Admin/Manager/GM see all.

### Merchandiser customers

Merchandisers can add customers from the **Merchandiser Dashboard → New Customer** or from **Customers → Create**.

- The customer is attached to the merchandiser as the owning agent.
- State and LGA are pre-filled from the merchandiser’s profile.
- The merchandiser can view and edit only their own customers.
- Merchandiser customers can be used in merchandiser sales and credit sales.

---

## 2. Customer fields

### Identity and contact

| Field | Required | Notes |
|---|---|---|
| **Assigned Leads** | Admin only | One or more Team Leads |
| **Assigned Reps / Team Leads** | Admin only | One or more Reps/Team Leads |
| **Customer Name** | Yes | Use the name the customer prefers |
| **Phone Number** | Yes | Exactly 11 digits, no spaces or dashes |
| **Age** | No | Hidden for field agents |
| **Gender** | No | Hidden for field agents |
| **State** | Yes for office roles | Field agents use their profile state |
| **Local Government Area** | Yes for office roles | Field agents use their profile LGA |
| **City** | Yes | Free text |
| **Address** | Yes for field agents | Full delivery/contact address |

### Sales and follow-up

| Field | Notes |
|---|---|
| **Customer Priority** | High, Medium or Low |
| **Diabetic Awareness** | Yes, No or Unknown |
| **Call Date** | Date of the last/next planned call |
| **Preferred Call Time** | Free text, for example `After 5pm` |
| **Feedback** | What the customer said |
| **Remarks** | Internal notes |
| **Follow-up Date** | Manual follow-up date |
| **Customer Status** | Defaults to `customer` |

### System-managed

| Field | Meaning |
|---|---|
| **Assignment Status** | Pending, Accepted, Rejected or Unassigned |
| **Lifetime Purchases** | Automatic summary of delivered order products |
| **Needs Replacement** | Team Lead has requested a replacement |
| **Rejection Note** | Reason the assignment was rejected |

---

## 3. Create a customer

1. Open **Customers → Create**.
2. Enter the customer name and 11-digit phone number.
3. Select **State**, **LGA** and enter **City** (office roles).
4. Enter the **Address**.
5. Choose **Priority**.
6. Add any call/follow-up information.
7. Click **Create**.

**Expected result:** the customer is saved. If the creator is a field agent/CSR, the customer is linked to that agent. Otherwise the Admin/Manager assigns a Lead/Rep.

> **Common mistake:** A phone number with a leading `+234`, spaces or dashes. Enter 11 digits only, for example `08035550201`.

### Sample customer

| Field | Value |
|---|---|
| Customer Name | Amina Bello |
| Phone Number | 08035550201 |
| State | Lagos |
| LGA | Lagos Island |
| City | Victoria Island |
| Address | 12 Adeola Odeku Street |
| Priority | High |
| Diabetic Awareness | Yes |

---

## 4. Import customers

Path: **Customers → Import**

1. Download/prepare the import file using the expected columns.
2. Upload the file.
3. Map the columns.
4. Review validation errors.
5. Confirm the import.

> **Common mistake:** Importing duplicate phone numbers. The phone rule still applies; fix duplicates before importing.

---

## 5. Assignment workflow

### Admin/Manager assigns a Team Lead

1. Open **Customer Search** (Admin/Manager/GM) or the customer record.
2. Click **Assign to Team Lead** (or **Assign to Lead** on the customer row).
3. Choose the Team Lead.
4. Confirm.

**Result:** the customer shows **Assignment Status = Pending** until the Lead accepts.

### Team Lead assigns a Rep

1. Open the customer.
2. Click **Assign to Rep**.
3. Choose a Rep or another Team Lead.
4. Confirm.

**Result:** the Rep receives a pending assignment. If you assign to a Team Lead, the customer goes straight into that Lead’s portfolio (no acceptance step).

### Rep/Team Lead accepts

1. Open the pending customer.
2. Click **Accept**.

**Result:** the customer becomes active. The 3-day and 7-day follow-up dates are generated.

### Rep/Team Lead rejects

1. Click **Reject**.
2. Enter a clear reason, for example `Wrong number after three attempts`.
3. Confirm.

**Result:** the customer returns to the Team Lead with **Assignment Status = Rejected**.

### Team Lead requests a replacement

1. Open the rejected customer.
2. Click **Request Replacement**.

**Result:** the customer is flagged **Needs Replacement** and removed from the Lead’s active list for reassignment.

### Bulk assignment

Admin/Manager can tick multiple customers and use **Assign Selected to Lead** or **Assign Selected to Rep**.

> **Note:** Customers created directly by a CSR without routing are **CSR-owned** and do not go through Lead/Rep acceptance.

[SCREENSHOT: Customer row actions — Assign to Lead, Assign to Rep, Accept, Reject, Log Call]

---

## 6. Call logs and follow-ups

### Log a call

1. Open the customer.
2. Click **Log Call**.
3. Set **Called At** (defaults to now).
4. Choose the **Outcome**: Connected, Left Voicemail, Not Reachable, Wrong Number, Will Call Back or No Answer.
5. Enter **Notes** and **Other Comment**.
6. Set **Proposed Next Call Date**.
7. Save.

**Result:** the call appears in **Call Logs** and the customer’s follow-up history.

### Follow-up dates

- **Manual follow-up:** the date you set on the customer.
- **Day 3 follow-up:** generated 3 days after the Rep accepts the customer.
- **Day 7 follow-up:** generated 7 days after acceptance.

Use **Upcoming Follow-ups** on the dashboard to see who is due.

### Sample call log

| Field | Value |
|---|---|
| Customer | Amina Bello |
| Outcome | Connected |
| Notes | Asked for 2 cartons of Oat Flour 650g |
| Next Call Date | 3 days from today |

---

## 7. Customer search

Path: **Customer Search** (Admin, Manager, General Manager)

Use this when a customer is not visible in the normal Customers list, or when you need to search across all teams by name, phone, city or agent.

You can search, view, edit and reassign customers across teams. Use the standard customer record for order history.

---

## 8. Lifetime purchases

The **Lifetime Purchases** panel on the customer form shows delivered order products grouped by product and weight:

- total quantity
- average unit price
- subtotal

This panel is read-only. It updates when an order is marked **Delivered** and reverses if the order status changes or the order is deleted.

---

## 9. Common errors

| Error | Cause | Fix |
|---|---|---|
| “The phone number must be exactly 11 numeric digits” | Spaces, dashes, `+234` or wrong length | Enter 11 digits only |
| Customer not visible to a Rep | Not assigned, or assigned to another team | Check **Assignment Status** and **Assigned Reps** |
| Rep cannot accept | Customer is assigned to a different Rep | Reassign from the Team Lead/Admin |
| Customer shows **No routing** | CSR-owned customer | This is expected; it does not need Lead/Rep acceptance |
| Cannot edit customer | Role restriction | Ask the owner/Admin to edit |

---

## 10. Sample exercise

1. As **Chidi Nwosu (CSR)**, create **Amina Bello** with the sample data above.
2. As **Ngozi Eze (Team Lead)**, assign Amina to **Emeka Obi (Rep)**.
3. As **Emeka Obi**, accept the customer.
4. Log a call with outcome **Connected** and a next call date.
5. Confirm the customer appears in Emeka’s portfolio and in the upcoming follow-ups.

**Expected result:** Amina is active in Emeka’s portfolio, with a call log and a future follow-up date.
