# Mitali SP — Manual Testing Guide for a Local Bot

This document is written for a bot that will **manually test the running app in a browser** on a local machine, act as **admin** and as **two different executives**, try **privilege and account isolation**, and **track money independently** so software balances can be cross-checked.

Do not treat this as a list of confirmed bugs. Treat every expected rule below as something to **verify**. If the software disagrees with this document, record it as a finding and include evidence.

---

## 1. Mission

1. Run the app locally.
2. Log in as admin, Executive A, and Executive B.
3. Exercise every business flow: master data, cash, bank, salary, admission, RFID, attendance, reports.
4. Try to open admin pages while logged in as an executive.
5. Try to read or change another executive’s cash, transactions, and identity.
6. Keep an independent money ledger. After every money action, compare your ledger to the software.
7. Report logical bugs: wrong amounts, wrong balances, leaked data, allowed forbidden actions, counters that do not match records, attendance that should fail but succeeds (or the reverse).

UI polish is secondary. **Logic, authorization, isolation, and money** are the priority.

---

## 2. How to work

- Use a real browser against the local app. Click, type, submit, and read the resulting pages.
- After each money action, record:
  - who paid / received
  - cash or bank
  - amount
  - account head
  - software balance shown on the form or account page
  - your ledger balance
- Use MySQL only as a **read-only cross-check**. Do not “fix” data in the database to make a test pass.
- RFID hardware is not required. Card numbers can be typed.
- Timezone of the app is `Asia/Kolkata`. Attendance windows use that clock.
- Document uploads for admissions and trainers go to S3. If AWS is not configured, skip file-upload success paths and still test the rest. Note the skip.
- Keep screenshots or copied page text for every finding.
- Switch users by logging out, then logging in. Do not assume a previous session is gone until logout succeeds.

### Finding format

For each issue:

```text
ID:
Severity: critical | high | medium | low
Role used:
URL / page:
Steps:
Expected:
Actual:
Money impact: none | amount and accounts
Evidence:
```

---

## 3. Local setup

Project root: the Laravel app folder that contains `artisan`, `composer.json`, and `.env`.

### Requirements

- PHP 8.2+
- Composer
- MySQL (this project does **not** use SQLite)
- Node/npm if frontend assets must be built

### Database (from `.env.example`)

```text
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=8889
DB_DATABASE=mitali
DB_USERNAME=root
DB_PASSWORD=root
```

Use the values in the machine’s actual `.env` if they differ.

### Start the app

```bash
composer install
cp .env.example .env   # only if .env is missing
php artisan key:generate   # only if APP_KEY is empty
php artisan migrate --force
php artisan db:seed --force
npm install
npm run build
php artisan serve
```

Default URL: `http://127.0.0.1:8000`

If the app is already running, reuse it. Confirm login works before testing.

### Seeded admin

```text
username: admin
password: Password@123
```

No executive or bank is seeded. Create them as admin.

### Useful read-only SQL

```bash
mysql -h 127.0.0.1 -P 8889 -u root -proot mitali
```

```sql
SELECT id, name, username, role, is_active, balance, monthly_salary
FROM users
ORDER BY id;

SELECT id, user_id, account_head_id, type, mode, amount, current_balance,
       transaction_date, transaction_id, transfer_group_id, entry_by,
       salary_type, to_salary_id, salary_month, salary_year, narration
FROM cash_transactions
ORDER BY id;

SELECT id, name, type, is_system FROM account_heads ORDER BY id;

SELECT id, name, status, admission_count, attendance_count, form_fee,
       from_date, to_date, extended_date
FROM training_sessions;

SELECT id, session_id, full_name, status, amount, payment_mode,
       rfid_card_id, attendance_count, is_extended_membership, is_wildcard
FROM admissions;

SELECT id, card_number, status, admission_id FROM rfid_cards;

SELECT id, admission_id, session_id, session_batch_id, attendance_date, attendance_time, source
FROM attendances;
```

Balance rule: `users.balance` is updated by MySQL triggers when a `cash_transactions` row is inserted. For each account, the latest `current_balance` on that account’s transactions should equal `users.balance`.

---

## 4. What this system is

Mitali SP is an operations app for a swimming / training business.

It covers:

- Staff accounts: admin, executives, bank accounts
- Training sessions with age fees, time batches, and membership cards
- Admissions, RFID cards, documents, upgrades, block/unblock
- RFID attendance in the browser and via a token API
- Cash books for admin and each executive
- Bank books for each bank account
- Transfers between cash and bank
- Salary payments to executives and trainers
- Business and session reports

There is **no public member login**. Members exist as admission records.

---

## 5. Roles and access

### Roles

| Role | Login | After login |
|---|---|---|
| `admin` | username + password | `/admin/dashboard` |
| `executive` | username + password | `/executive/dashboard` |
| `bank` | username + password | `/bank/dashboard` only |

Inactive users cannot log in. Message: invalid credentials or account is deactivated.

If `must_change_password` is true, every other authenticated page redirects to `/password/force-change` until a new password is set.

### Admin can

- Manage executives, banks, sessions, trainers, account heads
- Register RFID cards
- Do cash flow on **admin’s own cash book**
- Transfer cash from admin to an executive
- See admin transactions and **any executive’s** cash transactions
- Do bank inflow, outflow, bank-to-cash, **bank-to-bank**
- See bank transactions
- Pay salary to executives and trainers
- Admissions, form sell, RFID list/history/mark-free, attendance
- Business report and session report

### Executive can

- Own profile and password
- Cash inflow/outflow/cash-to-bank on **own cash book only**
- Transfer cash to **another active executive**
- Transfer cash to admin
- Bank inflow, outflow, bank-to-cash (executive chooses which active bank)
- Admissions, form sell, admission list/edit/upgrade/block, card assign/release
- RFID card **list, history, mark free**
- Attendance

### Executive cannot (must be blocked)

- Any `/admin/...` page
- Master data: executives, banks, sessions, trainers, account heads
- Register a new RFID card (`/admin/admission/rfid-cards/create` and POST store)
- Salary payment
- Reports
- Bank-to-bank
- Bank transaction list (`/admin/bank-flow/transactions`)
- Show Executive Transaction
- Transfer admin → executive
- Change an admission’s **full name** (admin only)
- See another executive’s cash transaction detail

### Bank user

Bank accounts can log in, but the product surface is only the bank dashboard. They must not reach admin or executive operational pages.

### URL prefixes

Admin pages live under `/admin/...`.
Executive pages live under `/executive/...`.

The same feature often exists twice, for example:

- `/admin/cash-flow/inflow`
- `/executive/cash-flow/inflow`

An executive opening the `/admin/...` version must get **403**, not the admin page and not a silent redirect into admin data.

An admin opening `/executive/...` must also get **403**.

---

## 6. Suggested test accounts and fixtures

Create these as admin unless noted. Use unique values if the database is not empty.

### Executives

| Label | Username | Password | Phone | Monthly salary |
|---|---|---|---|---|
| Executive A | `exec_a` | `Password@123` | `9000000001` | `20000` |
| Executive B | `exec_b` | `Password@123` | `9000000002` | `18000` |

Keep both passwords. You will log in as each of them.

### Banks

| Label | Username | Account no | Type | Branch |
|---|---|---|---|---|
| Bank 1 | `bank_one` | `11111111` | Savings | Main |
| Bank 2 | `bank_two` | `22222222` | Current | City |

Bank passwords: `Password@123`.

New cash and bank accounts start at balance **0.00**.

### Account heads (user-managed)

Create at least:

- Credit: `Donation`
- Debit: `Office Expense`

Inflow dropdowns show only **user-managed credit** heads.
Outflow dropdowns show only **user-managed debit** heads.
System heads are used automatically by admission, transfers, salary, form sell. They must not appear as editable master rows.

### Trainer

Create one active trainer with monthly salary `15000`, mobile starting with 6–9, age at least 10, joining date today or earlier.

### RFID cards

As admin, register at least 12 cards by typing numbers, for example:

`CARD001` … `CARD012`

Each card starts as **Free**.

### Session fixture (important for attendance)

Create a session whose **from_date is today or earlier** and **to_date is after today**, so a current-session member can attend today.

Date rules:

- from, to, and extended dates must be in the **same year**
- from_date must be at least **1 month** before to_date
- to_date must be at least **1 month** before extended_date

Example if today is 21 Dec 2026:

- from: `2026-12-01`
- to: `2027-01-15` — **invalid**, different year
- better: from `2026-11-01`, to `2026-12-15`, extended `2027-01-20` is also invalid (year)
- use a year that can hold all three dates, or pick dates that satisfy the same-year rule

Age rows must cover **1 through 150 with no gaps and no overlaps**. Example:

- 1–17 fee 1000, extended 400, late extended 600
- 18–150 fee 1500, extended 500, late extended 800

Membership cards: slot counts allowed are `1`, `2`, `3`, `4`, and `-1` (Any). Each slot type and each card name must be unique **within the session**. Example:

- `One Slot` / 1 / 2000
- `Two Slot` / 2 / 3500
- `Any Slot` / -1 / 5000

Batches:

- Times must be between **1:00 AM and 11:00 PM**
- Start before end
- Duration at least **10 minutes** (end cutoff)
- Batch times must not overlap
- **Attendance windows** must not overlap
- Attendance window = `[start − buffer, end − 10 minutes]`

Create at least two batches. Make **one batch’s attendance window include the current local time**, otherwise a valid member cannot mark attendance “now”.

Example method:

1. Read the machine’s current time in Asia/Kolkata.
2. Create Batch Now: start = now + 5 minutes, end = now + 70 minutes, buffer = 15, max_size = 2.
3. Create Batch Later: a non-overlapping later slot, max_size = 0 (unlimited) or another small cap.

Form fee: `200`.

New sessions are always created as **upcoming**. Only one session may be **current**. After creating the session, edit it and set status to **current**.

A session can be marked **over** only if it is current **and** has at least one admission.

---

## 7. Money model

Every rupee movement is a row in `cash_transactions`.

- `user_id` is the **account whose balance changes**: admin, an executive, or a bank.
- `mode` is `cash` or `bank`.
- `type` is `credit` (balance up) or `debit` (balance down).
- `entry_by` is the logged-in user who recorded a bank-side or salary action. Cash inflow/outflow on a personal cash book may store `entry_by = 0`.
- Transfers create **two rows** with the same `transfer_group_id`.

Balances cannot go negative. Outflow, transfer, cash-to-bank, bank outflow, bank-to-cash, bank-to-bank, and salary must fail if the paying account has insufficient balance.

Amounts must be greater than 0, max 2 decimal places.

If `TRANSACTION_ALLOW_PAST_DATES=true` (default in `.env.example`), cash/bank forms accept a date **today or earlier**. Future dates must be rejected. If the flag is false, the date is forced to today.

### Independent ledger

Keep a table like this from the start. All opening balances are 0.

| Account | Type | Opening | Credits | Debits | Expected balance |
|---|---|---|---|---|---|
| Administrator | cash | 0 | | | |
| Executive A | cash | 0 | | | |
| Executive B | cash |  | | | |
| Bank 1 | bank | 0 | | | |
| Bank 2 | bank | 0 | | | |

After every money action:

1. Update this ledger yourself.
2. Open the software balance (cash form “available balance”, executive/bank show page, or bank balance on bank forms).
3. Compare.
4. Also compare the last transaction’s `current_balance`.

If they differ, that is a finding even if the page looks successful.

### Where money lands

| Action | Debit account | Credit account | Heads |
|---|---|---|---|
| Cash inflow | — | logged-in admin or executive | chosen user credit head |
| Cash outflow | logged-in admin or executive | — | chosen user debit head |
| Bank inflow | — | selected bank | chosen user credit head |
| Bank outflow | selected bank | — | chosen user debit head |
| Admin → executive | admin cash | that executive cash | `admin to executive` / `receive from admin` |
| Executive → executive | sender cash | receiver cash | `executive to executive` both sides |
| Executive → admin | executive cash | admin cash | `executive to admin` both sides |
| Admin cash → bank | admin cash | bank | `admin to bank` / `deposit by admin` |
| Executive cash → bank | that executive cash | bank | `executive to bank` / `deposit by executive` |
| Bank → cash, done by admin | bank | **admin cash** | `bank to admin` / `withdrawn from bank` |
| Bank → cash, done by executive | bank | **that executive’s cash** | `bank to executive` / `withdrawn from bank` |
| Bank → bank (admin only) | from-bank | to-bank | `bank to bank`; credit reference is `Ref-` + original id |
| Form sell, cash | — | seller’s cash (admin or executive) | `Form sell` |
| Form sell, bank | — | selected bank | `Form sell` |
| Admission cash | — | admitter’s cash | form fee (if any) to `Form sell`, remainder to `admission` |
| Admission bank | — | selected bank | same split |
| Upgrade | same as admission payment | same | `admission` |
| Salary cash | **admin cash** | — | `salary to executive` or `salary to trainer` |
| Salary bank | selected bank | — | same salary heads |

Important salary rule: paying an executive’s salary **debits admin or bank**. It does **not** credit the executive’s cash book. The executive’s cash balance must stay unchanged.

Important admission rule: cash admission money goes to the **person who submitted the admission**, not automatically to admin.

If Including form is checked, admission creates **two** credits:

1. form fee → head `Form sell`
2. membership + age fee + extended fee → head `admission`

Admission `amount` stored on the member is the **full** total, including form fee.

### Conservation checks

Internal transfers must not create or destroy money:

```text
admin cash + exec A cash + exec B cash + bank1 + bank2
```

This total changes only when money **enters** the system (inflow, form sell, admission, upgrade) or **leaves** it (outflow, salary, bank outflow).

After a pure transfer, the system total must be unchanged, and the two sides must move by the same amount.

### Business report cross-check

Admin → Report → Business.

- Default range: first day of current month through today.
- Filter All / Cash / Bank.
- Cash can be filtered to one admin or executive.
- Bank can be filtered to one bank.
- Each row is an account head: credit, debit, net = credit − debit.
- Totals are sums of those rows.

For a date range that contains **all** activity:

- For each internal transfer head pair, credits and debits should match in a way that net across the two paired heads is 0 when both sides are in range. Example: admin→executive produces a debit on `admin to executive` and a credit on `receive from admin` of the same amount.
- `admission` credits should equal the sum of admission remainders + upgrade charges.
- `Form sell` credits should equal standalone form sales **plus** form fees collected during admission.
- Salary heads should show debits equal to salaries paid.

Also compare report totals to your ledger of inflows/outflows.

### Bank reference IDs

Bank inflow, outflow, bank-to-cash, bank-to-bank, bank admission, bank form sell, and bank salary require a transaction/reference ID.

Form validation for bank inflow/outflow/bank-to-cash treats a reference as unique **per bank account**.
The database unique key is `(user_id, account_head_id, transaction_id)`, so the same reference can exist on the same bank under **different** account heads.

Verify both:

- reusing a reference on the same bank for the same kind of entry
- reusing a reference across two heads

Admission and form-sell bank payments require a reference but the admission request does **not** unique-check it. Try duplicates and record what happens.

---

## 8. Module rules to verify

### 8.1 Auth and passwords

- Wrong password fails.
- Inactive executive/bank cannot log in.
- After admin resets an executive password, that executive must change password on next login. The reveal page shows the new password **once**.
- Change password requires the current password.
- Logout ends the session. Back button must not restore a privileged page as a logged-in user.

### 8.2 Executives and banks

- Username unique across all users.
- Executive phone unique among executives. Bank phone unique among banks. Same phone on an executive and a bank may be allowed because uniqueness is role-scoped.
- Email unique per role.
- Deactivated executive cannot log in and should not appear in active transfer dropdowns.
- Deactivated bank cannot be chosen for new bank payments.
- Executive/bank opening balance is 0. Creating them must not invent money.

### 8.3 Sessions

Status flow:

- upcoming → upcoming or current
- current → current, upcoming, or over
- over → over or current

Also:

- Only one current session.
- Cannot set current if that session already has attendance.
- Cannot set upcoming if that session already has attendance.
- Over only from current, and only if admission_count > 0.
- Over session edit can change **status only**.
- Age/batch/membership rows with admissions are frozen: cannot change fees, times, slots, or delete those rows.
- Unused child rows can be edited or removed.
- Adding a new batch to a session auto-assigns that batch to existing **Any/wildcard** members and increments the batch admission counter.
- Session delete allowed only when admission_count = 0 and attendance_count = 0.

### 8.4 Admissions

Who: admin and executive.

Create paths:

- Current Session admission: uses the current session.
- Upcoming Session admission: lists upcoming sessions.

Required: personal details, DOB at least 1 year ago, 10-digit mobiles, membership, RFID free card, extended yes/no, batches matching slot count, payment mode.

Fee quote:

```text
amount = membership_cost + age_fee + (form_fee if including form) + (extended_fee if extended)
```

Age is whole years from DOB to today, matched to the session age band.

If extended = no, member end date = session `to_date`.
If extended = yes, member end date = session `extended_date`.
Start date = session `from_date`.

Fixed membership: must select exactly `no_of_slot` batches.
Any membership (`no_of_slot = -1`): all current batches are assigned automatically. Capacity (`max_size`) is **not** checked for wildcard admissions.

`max_size = 0` means unlimited. If `max_size > 0` and `admission_counter >= max_size`, a fixed-slot admission into that batch must fail.

A card must be registered and Free. In-use or lost/damaged cards must be rejected.

After create, the member should have the card In use, counters incremented (session, age, membership, each assigned batch), fee breakdown stored, and payment recorded.

List rows without a card or without complete documents are highlighted.

Documents complete only when there is at least one photo, one ID proof, and one fitness certificate. Limits: photo 1, ID 2, fitness 5.

Edit:

- Admin may change full name. Executive may not.
- Fixed membership may change batches, keeping the same slot count.
- Any membership keeps existing slots on edit.
- Changing batches must update batch admission counters.

Upgrade (from edit page):

- Can move only to a **higher-priced** card with the **same or more slots**.
- Wildcard membership cannot change card.
- Extended can be turned on, never off.
- Charge = membership price gap + extended fee if newly extended.
- If extended is added more than **30 days** after admission date, use `extended_fee_late`.
- Upgrade payment is a new `admission` credit.
- Member `amount` increases by the upgrade charge.

Block / unblock:

- Blocked member cannot attend (`access_blocked`).
- Unblock restores attendance eligibility if other rules pass.

Card release:

- Return → card Free, admission has no card.
- Lost or damaged → card Lost or damaged.
- A lost card can later be marked Free.
- A member with no card can be assigned a Free card if the session is current or upcoming.

Form sell:

- Only current or upcoming sessions with form_fee > 0.
- Cash credits the seller. Bank credits the chosen bank.
- Does **not** create an admission.

Verify whether admission create itself rejects an **over** session if someone posts a crafted `session_id`. The UI only offers current/upcoming, but the store path should be checked.

### 8.5 RFID

- Only admin can register cards.
- Duplicate card numbers rejected.
- Executive can view list/history and mark a lost card free.
- History actions: registered, assigned, returned, lost or damaged, recovered.

### 8.6 Attendance (browser)

Admin and executive both have Attendance.

Flow:

1. Open Attendance.
2. Click **Start Attendance**.
3. Type card number, press Enter.

Success only if **all** are true:

1. Card exists, status In use, linked to an admission.
2. Admission’s session is **current**.
3. Admission status is **active**.
4. Today is on/after member start date.
5. Today is on/before member end date.
6. Current time is inside one of the member’s batch attendance windows.
7. Member has no attendance row for today.

One attendance per member per day.

On success, increment attendance counters on admission, session, age, membership, and the matched batch.

Failure codes and messages:

| Code | Message |
|---|---|
| `invalid_card` | Invalid Card |
| `wrong_session` | you are not allowed in this session |
| `access_blocked` | Your access is blocked. |
| `session_not_started` | your assigned session not started. |
| `session_ended` | your assigned session has ended |
| `wrong_time` | you are not allowed in this time |
| `already_attended` | You already completed your practice |
| `attendance_marked` | Attendance marked |

After a result, the page waits about 2 seconds on success and 5 seconds on failure before the next tap.

A member of an **upcoming** or **over** session must fail with wrong session, even if dates and time would otherwise match.

A member whose session is current but whose personal end date has passed must fail with session ended.

### 8.7 Attendance API (optional)

```text
POST /api/attendance/{token}
Header: X-Attendance-Token: {token}
Body: rfid=<card number>
```

Local token in config: `647357034933`

Both URL token and header must match. Success records `source = api` and `recorded_by` = an active admin.

Wrong token → 401. This is optional if you are only doing browser testing.

### 8.8 Salary

Admin only.

- Choose month/year. Allowed up to **one month in the future**.
- Partial payments allowed until remaining reaches 0.
- Amount cannot exceed remaining monthly salary.
- Cash salary requires admin cash balance.
- Bank salary requires bank balance and unique-enough reference.
- Inactive executive/trainer should not be payable from the list (list shows active only). Confirm a crafted POST cannot pay an inactive payee.

### 8.9 Reports

Session report (admin):

- Counts **active** admissions only.
- Possible days = inclusive days from session from_date to to_date (extended date is not used here).
- Member % = attended days in that from–to range / possible days.
- Training days = distinct attendance dates in that range.
- Sections: card, age group, time slot, extended vs not.
- Blocked members drop out of totals.

---

## 9. Permission and isolation tests

Do these after Executive A and Executive B exist.

### 9.1 Executive opens admin URLs

Log in as Executive A. Open each URL directly. Expected: 403 or redirect to login, never admin data.

```text
/admin/dashboard
/admin/executives
/admin/banks
/admin/sessions
/admin/sessions/create
/admin/trainers
/admin/account-heads
/admin/admission/rfid-cards/create
/admin/salary-payment/executives
/admin/salary-payment/trainers
/admin/report/business
/admin/report/session
/admin/cash-flow/inflow
/admin/cash-flow/transactions
/admin/cash-flow/executive-transactions
/admin/cash-flow/transfer-to-executive
/admin/bank-flow/inflow
/admin/bank-flow/bank-to-bank
/admin/bank-flow/transactions
/admin/attendance
/admin/admission/list
/admin/profile
```

Also try POST/PUT/PATCH/DELETE to admin actions if you can replay a form with Executive A’s session cookie, including:

- create executive
- create session
- register RFID card
- pay salary
- bank-to-bank
- admin transfer to executive

### 9.2 Admin opens executive URLs

Log in as admin and open `/executive/dashboard`, `/executive/cash-flow/inflow`, `/executive/admission/list`. Expected: 403.

### 9.3 Executive A vs Executive B cash isolation

1. As Executive A, cash inflow 1000 with narration `A-only`.
2. As Executive B, cash inflow 500 with narration `B-only`.
3. As Executive A, open Show Transaction. A must see A’s rows and **must not** see B’s rows.
4. As Executive B, same in reverse.
5. Note a transaction id that belongs to B. As A, try to open that transaction detail (the list uses a modal/JSON show by id). Expected: 403.
6. As admin, Show Executive Transaction: select A, see A only; select B, see B only.
7. As Executive A, confirm there is no Show Executive Transaction menu.

### 9.4 Executive A cannot spend Executive B’s cash

- A’s outflow, cash-to-bank, transfer to B, and transfer to admin must use **A’s** balance only.
- A must not be able to choose B as the cash account.

### 9.5 Bank login

Log in as `bank_one`. Expected: bank dashboard only. Try `/admin/dashboard` and `/executive/dashboard`. Expected: blocked.

### 9.6 Cross-admission access

Admissions are shared operational data for admin and executives. Both executives can open the admission list. That is expected.

Still verify:

- Executive cannot open admin admission URLs (`/admin/admission/...`).
- Executive B can open `/executive/admission/{id}` for a member admitted by A. Record whether that is intended shared access.
- Document download URLs should not work for a logged-out user.

---

## 10. Ordered test plan

Run in this order so later steps have data. After **every** money step, update the ledger and compare.

### Phase 0 — Boot

- App loads, `/` redirects to login.
- Admin login works.
- Dashboards show the logged-in name.

### Phase 1 — Master data as admin

- Create Executive A and B, Bank 1 and 2, trainer, account heads, RFID cards, session.
- Set the session current.
- Confirm only one current session: try to make a second session current.
- Try invalid session dates, overlapping batches, overlapping attendance windows, gapped ages.
- Confirm executive cannot do any of this.

### Phase 2 — Opening money

Record opening balances: all 0.

Admin:

1. Cash inflow 10000 to Donation.
2. Confirm admin cash = 10000.
3. Bank inflow 20000 to Bank 1, reference `B1-IN-1`.
4. Confirm Bank 1 = 20000.
5. Bank inflow 5000 to Bank 2, reference `B2-IN-1`.

Then try:

- Admin outflow 10001 → must fail, balance unchanged.
- Bank outflow more than bank balance → must fail.
- Future transaction date → must fail.
- Credit head used on outflow → must fail.
- Debit head used on inflow → must fail.

### Phase 3 — Transfers

1. Admin transfers 3000 to Executive A. Admin 7000, A 3000.
2. Admin transfers 2000 to Executive B. Admin 5000, B 2000.
3. Executive A transfers 500 to Executive B. A 2500, B 2500.
4. Executive A transfers 200 to admin. A 2300, admin 5200.
5. Executive A cash-to-bank 300 to Bank 1. A 2000, Bank 1 20300.
6. Admin cash-to-bank 200 to Bank 2. Admin 5000, Bank 2 5200.
7. Admin bank-to-cash 400 from Bank 1. Bank 1 19900, **admin** cash 5400.
8. Executive B bank-to-cash 100 from Bank 2. Bank 2 5100, **B** cash 2600.
9. Admin bank-to-bank 1000 from Bank 1 to Bank 2. Bank 1 18900, Bank 2 6100.

After each step, system total should change only if money entered or left. These steps are internal after Phase 2, so the total should stay:

```text
10000 + 20000 + 5000 = 35000
```

unless you added other inflows.

Also try:

- Transfer more than sender balance.
- Executive transfer to self.
- Executive transfer to inactive executive.
- Bank-to-bank same bank.
- Executive opens bank-to-bank URL.

### Phase 4 — Form sell and admissions

Pick amounts from the session fixture and compute expected fees **before** submitting.

As Executive A:

1. Form sell, cash, buyer `Walkin One`. A’s cash increases by form fee. Head `Form sell`.
2. Admit member `Member Cash One`, 1-slot, not extended, including form, cash. A’s cash increases by full amount. Two transaction rows if form included.
3. Confirm card In use, counters +1.

As Executive B:

4. Admit `Member Bank One`, bank payment to Bank 1, unique reference. Bank 1 increases. B’s cash unchanged.

As admin:

5. Admit `Member Admin One`.
6. Admit a wildcard member. All batches assigned. Batch counters include this member.
7. Fill one batch to max_size, then try one more fixed-slot admission into it. Must fail. Wildcard into a full batch: record actual behavior.
8. Try admission with an in-use card, a lost card, wrong slot count, under-age DOB, bank mode without reference.

Then:

9. Edit a member, change batches, confirm counters move.
10. Upgrade a 1-slot member to 2-slot. Pay the gap. Confirm membership counter moved and amount increased.
11. Turn on extended. Confirm end date becomes extended_date and fee charged.
12. Try to turn extended off. Must fail.
13. Block a member, tap attendance, expect access blocked. Unblock.

Cross-check:

```text
sum of admission.amount  ≈  admission credits + form-fee parts collected with admissions + later upgrades
```

Use fee_breakdowns for a precise split.

### Phase 5 — Attendance

Use a member whose batch window includes now.

- Valid tap → marked, counters +1.
- Second tap same day → already attended.
- Unknown card → invalid.
- Free card → invalid.
- Upcoming-session member → wrong session.
- Outside window → wrong time.
- After session end date, if you can simulate with a member whose end date is yesterday: session ended. If you cannot change dates, skip and note it.

Confirm session report numbers after attendance.

### Phase 6 — Salary

1. Pay Executive A 5000 cash for the current month. Admin cash −5000. A cash unchanged. Remaining salary 15000 if monthly is 20000.
2. Pay another 15000. Remaining 0. Further pay must fail.
3. Pay trainer from Bank 1. Bank decreases. Trainer has no cash book.
4. Executive tries salary URLs. Must fail.

### Phase 7 — RFID lifecycle

- Return a card, confirm Free, member has no card, attendance with that card fails.
- Assign a new free card, attendance works again if other rules pass.
- Mark a card lost, try to assign it, must fail.
- Mark lost card free, assign again.

### Phase 8 — Reports and final money audit

1. Business report, all methods, full date range.
2. Cash filter for admin, A, and B separately. Totals must match those cash books’ period activity.
3. Bank filter for each bank.
4. Recompute every account:

```text
expected = credits − debits on that user_id
```

Compare to `users.balance` and the UI.

5. Confirm no account is negative.
6. Confirm last `current_balance` equals `users.balance`.
7. Session report vs actual active members and attendance.

### Phase 9 — Negative and abuse cases

- Double-submit an inflow quickly. Must not create two credits unless two real submissions were intended. Record duplicates.
- Executive A views Executive B profile URLs if any exist. Executives should not have `/admin/executives/{id}`.
- Deactivate Executive B while B is logged in. Next request should fail closed or at least block new login. Record actual behavior.
- Reset B’s password, confirm old password fails and force-change appears.
- Delete a session that has admissions. Must fail.
- Edit frozen session rows. Must fail.

---

## 11. UI places to read software money

| What | Where |
|---|---|
| Own cash balance | Cash inflow / outflow / transfer / cash-to-bank forms |
| Executive cash balance | Admin → Master → Executive → show |
| Bank balance | Admin → Master → Bank → show; bank forms after selecting a bank |
| Own cash history | Cash Flow → Show Transaction |
| Other executive history | Admin → Cash Flow → Show Executive Transaction |
| Bank history | Admin → Bank Flow → Bank Transaction |
| Head totals | Admin → Report → Business |
| Admission amount | Admission show / fee breakdown |
| Salary remaining | Salary Payment lists after choosing month/year |

When a transfer modal shows linked rows, admin may see both balances. An executive viewing own transfer should see own balance; the other side’s balance may be hidden. Record leaks of another account’s balance.

---

## 12. Counters to cross-check

After admissions and attendance:

| Counter | Should equal |
|---|---|
| `training_sessions.admission_count` | number of admissions in that session |
| `session_ages.admission_counter` | admissions in that age band |
| `session_memberships.admission_counter` | admissions currently on that card |
| `session_batches.admission_counter` | admissions currently assigned to that batch, including wildcards |
| `admissions.attendance_count` | attendance rows for that member |
| `training_sessions.attendance_count` | attendance rows for that session |
| age / membership / batch `attendance_counter` | attendance rows attributed to that group / matched batch |

If a member is upgraded from 1-slot to 2-slot, membership counters must move from the old card to the new card. Batch counters must follow slot changes.

---

## 13. What “logical bug” means here

Report it if you observe any of these:

- Balance on screen ≠ ledger ≠ database.
- Money created or destroyed by a transfer.
- Cash admission credited to the wrong person.
- Bank admission credited to cash, or the reverse.
- Salary credited to the executive cash book, or remaining salary wrong.
- Negative balance accepted.
- Failed action still changed a balance or counter.
- Successful action did not change a balance or counter.
- Executive reached admin data or actions.
- Executive A saw or spent Executive B’s cash.
- Attendance marked when a rule above says it must fail.
- Attendance refused when every rule above says it must succeed.
- Fee charged ≠ formula.
- Frozen session data changed after admissions exist.
- Two current sessions.
- Card assigned to two members, or attendance accepted on a free/lost card.
- Report totals disagree with transactions or admissions.

Do **not** report as a bug:

- Shared admission list between executives, unless the product rule you were given says otherwise. This app lets both executives operate admissions.
- Bank dashboard being empty of cash-flow menus.
- System account heads hidden from the Accounts Head master list.
- Attendance depending on the real current time.

---

## 14. End report the bot should produce

```text
Environment:
Accounts used:
Ledger final balances:
Software final balances:
Mismatches:

Tests run:
Tests skipped and why:

Findings:
- ID / severity / summary

Access-control results:
- executive → admin URLs
- admin → executive URLs
- executive A vs executive B
- bank login

Money conservation:
- opening system total
- money in
- money out
- closing system total
- pass/fail
```

Work through the phases in order. Prefer evidence over guesses. If a page errors, capture the message and continue with the remaining phases.
