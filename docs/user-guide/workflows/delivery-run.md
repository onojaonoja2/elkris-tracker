# Workflow — Delivery Run

> **Goal:** plan a route, group deliveries, dispatch, capture proof and complete the run.
> **Roles:** Warehouse Manager/Supervisor/Manager (logistics), Driver, CSR (recipient follow-up).

## Workflow map

```text
Route/Driver/Vehicle → Delivery run → Add stops
      ↓
Dispatch → POD / Failed / Returned
      ↓
Complete run
```

---

## Sample data

| Field | Value |
|---|---|
| Route | Lagos Island → Victoria Island |
| Origin | Central Lagos Warehouse |
| Run date | Today |
| Driver | Sample driver |
| Vehicle | Sample van |
| Order | #101 — Amina Bello |
| Recipient | Amina Bello |
| POD | `amina-bello-pod.pdf` |

---

## Steps

### 1. Confirm master data

1. Open **Delivery Routes** and confirm the route.
2. Open **Drivers** and confirm the driver is active.
3. Open **Vehicles** and confirm the vehicle is active.

### 2. Create the run

As **Kunle Adebayo**:

1. Open **Delivery Runs → Create**.
2. Set **Run Date**.
3. Choose **Driver**, **Vehicle** and **Route**.
4. Add a logistics provider if third-party.
5. Save.

**Expected result:** status **Planned**.

### 3. Add stops

1. Click **Add Order Stop**.
2. Choose Order #101.
3. Confirm the recipient and address.
4. Repeat for other orders/transfers.
5. Arrange the sequence.

**Expected result:** stops appear on the run.

### 4. Dispatch

1. Review the stops and load the vehicle.
2. Click **Dispatch**.

**Expected result:** run status **Dispatched**; stops **Pending**.

### 5. Deliver and capture POD

At the customer:

1. Open the stop.
2. Click **Capture POD**.
3. Enter recipient name/phone.
4. Upload the signed note/photo.
5. Save.

**Expected result:** stop **Delivered**; POD stored.

### 6. Handle a failed delivery

1. Click **Mark Failed**.
2. Enter the reason (customer unavailable, refused, wrong address).
3. Save.

If goods return to the warehouse, click **Mark Returned** and record the reason.

### 7. Complete the run

1. Confirm every stop is Delivered, Failed or Returned.
2. Click **Complete**.

**Expected result:** run **Completed**; PODs are available for download.

---

## Verification

- [ ] Run status = Completed
- [ ] Every stop resolved
- [ ] POD stored for delivered stops
- [ ] Failed/returned reasons recorded
- [ ] Order/transfer status updated

---

## Troubleshooting

| Problem | Fix |
|---|---|
| No eligible orders | Check order status |
| Stop on another run | Remove from the other run |
| Cannot complete | Resolve pending stops |
| POD upload fails | Check file type/size |
| Driver/vehicle unavailable | Choose another active record |
