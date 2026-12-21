# Smart Menu — QR Restaurant System (MCA final-year project) · v3

Customer site + complete admin panel + UPI payments + live order tracking, in plain **PHP 8 / MySQL / JS** (no framework — runs on XAMPP).
**v3** = full tester pass (see `BUGFIXES.md`) + 75+ new features (see `FEATURES.md`).

## Install (5 minutes)
1. Copy the folder to `C:\xampp\htdocs\person1`, start **Apache + MySQL** in XAMPP.
2. Open `http://localhost/person1/install.php` → **Full install** (this resets the database; it already includes v3).
   Then, **in the same browser**, press **Add demo orders & reviews** (14 days of sample data, reviews, reservations, demo customers `9000000001`…`05` / password `Demo@1234`).
   *Already running v2?* Log in to the admin panel first, open `install.php` and press **Upgrade to v3** — your data is kept. It can be run again safely.
3. **Delete `install.php` when you are done.** (Once the site is installed the installer is locked to logged-in admins anyway.)
4. Customer site: `http://localhost/person1/` · Admin: `http://localhost/person1/admin/` → **admin / admin123** (the panel nags you until you change it: Settings → Security).

## Phone testing (QR codes, UPI)
`localhost` only works on your PC. Find your PC's Wi-Fi IP (`ipconfig`, e.g. 192.168.1.5), then Admin → Settings → **Public site URL** = `http://192.168.1.5/person1`. All QR codes (tables, pay, track) then open on phones on the same Wi-Fi.
Set your real UPI ID in Settings. **Demo mode** (on by default) shows the "Simulate payment" button and prints the password-reset OTP on screen — **turn it off for real use** (Settings). With demo mode off, staff read the OTP from Admin → Activity log after checking who is asking.

## Staff roles (new)
| Role | Can open |
|---|---|
| **Owner** | everything, incl. Settings, self-test, backups |
| **Manager** | everything except Settings, self-test and backups |
| **Staff** | orders, kitchen, billing, tables & map, service requests, reservations, inventory, feedback |
| **Kitchen** | the kitchen screen only (+ printing kitchen tickets) |
Create accounts in Settings → Staff accounts.

## Order workflow
`placed → confirmed → preparing → ready → served → completed` (or `cancelled` before it is served). Orders only move **forward**.
Cancelling returns stock (including the dishes inside combos) and loyalty points; if the order was already paid it is marked **refunded** so the cashier knows to return the money.
Payment: `unpaid → verifying (customer sent UTR) → paid`. An order cannot be completed until it is paid. Loyalty points are earned when an order is **completed**.

## Allergen information — please read
The allergen labels are only keyword **suggestions** (demo data) until your staff check them: Admin → Menu tools → Allergens. A dish without labels is never shown as "free from" anything. The site tells customers the labels are a guide, not a guarantee.

## Known limits (honest list)
* Four dishes need real photos: *Khar, Mysore Pak, Puran Poli* (none) and *Chapssaltteok* (shares Tteok's photo). Admin → Settings → Data health lists them.
* Google Fonts load from the internet (the site falls back to a system font offline). AngularJS is now bundled locally.
* There is no SMS gateway: password-reset codes are shown on screen only in demo mode (see above).
* Voice search, install-to-home-screen, share sheet, vibration and browser notifications depend on the phone/browser and could only be code-checked, not tried on a real device.
* Per-dish preparation time is 15 min for every dish until you change it (Menu tools → Bulk edit, or edit a dish).

---
## v4 changes (this update)
- **New logo** (spoon + fork) everywhere: navbar, footer, admin, login/register, splash, invoice, browser tab and app icons.
- **Login / register / forgot-password** show the "Smart Digital Menu Display" title. Social-login buttons removed. Register: girl stands at the left edge, not on the card.
- **Welcome (purple) page removed** — splash goes straight to the home page.
- **Menu filter** has a single food-type option: Veg.
- **Checkout is now 4 steps:** Cart → Order placed → **Payment** → Done. Payment page offers UPI (QR + UTR), Card (built-in TEST gateway, demo mode) and Pay at counter. States: paid / verifying / failed / pay-at-counter, shown on the payment page, track page, orders list, invoice, kitchen display and every admin order screen. A paid order is confirmed automatically. Staff confirm or reject UPI payments in Billing & payments.
  Test cards: `4111 1111 1111 1111` success · `4000 0000 0000 0002` declined · `4000 0000 0000 9995` no balance.
  Real money: the card form is a simulation. To take real card payments connect a gateway such as Razorpay.
- **Customer activity** (Admin → People → Customer activity + dashboard widget): live log of logins, failed logins, sign-ups, browsing, searches, cart add/remove, coupons, orders, every payment step, reviews, feedback, bookings, staff calls, profile changes. Filter by customer/action/date, export CSV.
- Database updates itself on first load (`upgrade_v4.sql` does the same if you prefer to run it).

---
## v5 changes
- **One group per table.** The first guest who scans a table QR / picks a table holds it (15 min while only browsing, and as long as they have an open order). Other guests get "table is in use" and can join the same group only with the 4-digit **table PIN** (shown on the guest's table page and on the waiter desk). Enforced again when the order is placed. Freed automatically when all the table's orders finish, or by the waiter (Free / Clean).
- **Reservations can't double-book.** The system picks a table that is really free (no other booking within 90 minutes, enough seats). If none is free it suggests the nearest free times.
- **Meal suggestions for every dish.** Pop-up after adding a dish, "Complete your meal" on the cart, and "Goes well with" on every dish page: pizza → cold drink + garlic bread + dessert, spicy food → cooling drinks, Indian mains → lassi/chai, and dishes customers really order together.
- **Waiter desk** (`/admin/waiter.php`): new role **Waiter**. Login `waiter1` / `waiter123` (change it in Settings → Staff accounts; the owner can add more waiters). The waiter sees only this page: ready-to-serve orders (Mark served), guest calls (Done), bills to collect (Cash / UPI / Card), new orders (Confirm), table board (Seat guests, Clean, Free) and today's bookings. Refreshes every 4 seconds and beeps for new work. Managers and staff can open it too.
