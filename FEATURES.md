# Feature list (v3)


**Total: 83 new features** (plus the 30 bug fixes in `BUGFIXES.md`).

Everything below was added on top of your original project. “Where” tells you where to see it. Automated tests cover all server-side features and the main browser flows (`tests/`).
Features that need a real phone/hardware (voice search, install prompt, share sheet, vibration, browser notifications) are code-complete but could not be tried on a device here.


## Customer — menu & discovery

| # | Feature | Where |
|---|---|---|
| 1 | **Dish reviews & star ratings** — verified buyers only, one per customer, rating bars | Dish page → Reviews |
| 2 | **Ratings on every dish card** | Menu / search cards |
| 3 | **Sort menu (6 ways)** — recommended, popular, top rated, price ↑↓, A–Z; remembered | Menu |
| 4 | **Quick filter chips** — Under ₹100 / ₹200, Top rated, Chef's pick, Spicy | Menu |
| 5 | **Spice-level filter** — none / mild / medium / hot | Menu → Filters |
| 6 | **Allergen tags on dishes** — + disclaimer | Menu cards, dish page |
| 7 | **“Free from” allergen filter** — safe by design: untagged dishes are never shown as safe | Menu → Filters |
| 8 | **Sold-out dishes shown greyed** — instead of silently disappearing | Menu |
| 9 | **One-tap “＋” add to cart on cards** | Menu, home, cart |
| 10 | **Skeleton loading cards** | Menu |
| 11 | **“Surprise me”** — random dish | Menu chip, home tile |
| 12 | **Dish of the day** — changes daily | Home |
| 13 | **“People also ordered”** — from real order history | Dish page |
| 14 | **Add-ons that fit the dish** — server-priced | Dish page |
| 15 | **Share dish / WhatsApp** — share sheet or copy link | Dish page |
| 16 | **Favourites page** | Account menu → Favourites |
| 17 | **Mobile filter drawer** — with active-filter count | Menu on phones |

## Customer — ordering

| # | Feature | Where |
|---|---|---|
| 18 | **Order again** — one tap copies a past order into the cart | Home, My orders |
| 19 | **Orders: filter by status + search** | My orders |
| 20 | **Cancel my order** — only while still ‘placed’, unpaid, within a time window | My orders, Track |
| 21 | **Tip the team** — choices set by the owner | Cart |
| 22 | **Pay with loyalty points** — capped at a % of the bill | Cart |
| 23 | **Kitchen-note chips** — Less spicy, No onion, Jain … | Cart |
| 24 | **“Complete your meal” suggestions** — popular drinks & desserts | Cart |
| 25 | **Estimated waiting time** | Cart |
| 26 | **Refund notice** — customer sees when a paid order was cancelled | Orders, Track |
| 27 | **Track: alerts** — sound, vibration, browser notification on every status change | Track page |
| 28 | **Track: share link (WhatsApp)** | Track page |

## Customer — restaurant services

| # | Feature | Where |
|---|---|---|
| 29 | **Call waiter / bring bill / water / clean table** — from the table QR session | Floating button on table pages |
| 30 | **Table reservations** — date, time slots inside opening hours, party size, status, cancel | Account menu → Book a table |
| 31 | **Loyalty tiers with progress bar** — Bronze → Platinum | Profile → Loyalty |
| 32 | **Referral codes** — both people get bonus points; share link/WhatsApp | Profile → Loyalty, Register |
| 33 | **Announcement banner** — owner-controlled, dismissible | Top of every page |

## Customer — comfort & accessibility

| # | Feature | Where |
|---|---|---|
| 34 | **Language: English / हिन्दी / ગુજરાતી** — navigation and key labels, remembered | Top bar |
| 35 | **Text size controls** — 80–140 % | Top bar → Aa |
| 36 | **Reduce motion** | Top bar → Aa |
| 37 | **High-contrast mode** | Top bar → Aa |
| 38 | **Voice search** — needs a phone/browser with speech recognition | Search box 🎤 |
| 39 | **Search suggestions (autocomplete)** | Search box |
| 40 | **Recent searches** | Search box |
| 41 | **Installable app (PWA)** — manifest, icons, install prompt | Phone browser |
| 42 | **Offline support** — service worker + offline page | Automatic |
| 43 | **Offline / back-online banner** | Automatic |
| 44 | **Phone bottom navigation bar** — with live cart count | Phones |
| 45 | **Back-to-top button** | Long pages |
| 46 | **Password strength meter + show/hide** | Register, login, profile |
| 47 | **Download my data (JSON)** | Profile → Security |
| 48 | **Safe account deletion** — password-confirmed, personal data erased | Profile → Security |

## Admin — operations

| # | Feature | Where |
|---|---|---|
| 49 | **Service-requests board** — live, beeps, turns red when waiting 5+ min | Admin → Service requests |
| 50 | **Reservations manager** — confirm with a table, seat, no-show, decline | Admin → Reservations |
| 51 | **Live table map** — free / occupied / reserved / needs service / unpaid | Admin → Table map |
| 52 | **Kitchen ticket (KOT) printing** — 80 mm receipt layout | Orders, order page, kitchen screen |
| 53 | **Quick search (Ctrl+K)** — orders, customers, dishes — limited by role | Every admin page |
| 54 | **Dashboard KPIs** — kitchen time (placed→ready), cancel rate, open requests, today's bookings | Admin → Dashboard |
| 55 | **Refund tracking** — cancelled paid orders flagged ‘refunded’ | Orders, reports, closing, self-test |

## Admin — reports & money

| # | Feature | Where |
|---|---|---|
| 56 | **GST report (CGST / SGST)** — per day, with CSV | Admin → Reports & GST |
| 57 | **Payment-method split** | Reports |
| 58 | **Sales by cuisine** | Reports |
| 59 | **Busy hours and busy days charts** | Reports |
| 60 | **Best customers** | Reports |
| 61 | **Cancellation & refund statistics** | Reports |
| 62 | **Orders CSV export** | Reports |
| 63 | **Daily closing (Z) report** — cash expected in drawer, GST, tips, open orders; printable | Admin → Daily closing |

## Admin — menu tools

| # | Feature | Where |
|---|---|---|
| 64 | **Bulk price change by %** — all or one cuisine | Admin → Menu tools |
| 65 | **Bulk sold-out / back-in-stock** — per cuisine | Menu tools |
| 66 | **Bulk preparation time** | Menu tools |
| 67 | **Menu CSV export** | Menu tools |
| 68 | **Menu CSV import** — never creates duplicates; reports skipped rows | Menu tools |
| 69 | **Allergen editor + suggestions** | Menu tools → Allergens |
| 70 | **Purchase list** — low-stock items, suggested order, printable | Menu tools |
| 71 | **Look-alike dish finder** — catches near-duplicate names | Menu tools |
| 72 | **Database backup (.sql)** — owner only | Menu tools → Backup |

## Admin — people & system

| # | Feature | Where |
|---|---|---|
| 73 | **Staff roles** — owner / manager / staff / kitchen, enforced everywhere | Settings → Staff |
| 74 | **Activity log viewer** — search, filter, CSV | Admin → Activity log |
| 75 | **System self-test** — 40 automatic checks, green / amber / red | Admin → System self-test |
| 76 | **Default-password warning** — until the password is changed | Every admin page |
| 77 | **New settings** — tips, point value, referral bonus, cancel window, announcement, maintenance mode, email | Admin → Settings |
| 78 | **Maintenance mode** — customers see ‘back soon’, admin keeps working | Settings |

## Security & reliability

| # | Feature | Where |
|---|---|---|
| 79 | **Rate limiting in the database** — login, OTP, payments, orders, sign-ups … | Automatic |
| 80 | **Security headers + hardened session cookie** | Automatic |
| 81 | **Error log + friendly errors** | storage/error.log |
| 82 | **Installer lock** | install.php |
| 83 | **Web-server protection files** | `.htaccess` |
