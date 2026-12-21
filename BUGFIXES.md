# Tester report — what was found and fixed

Method: installed the project on PHP 8.3 + MariaDB, ran `install.php`, then tested every page, API and workflow like a QA engineer — HTTP/API tests,
real-browser tests (desktop, tablet, phone) and a fresh install from scratch. Each bug below was **reproduced first**, then fixed, then covered by an automated test
(`tests/`). Final result on a fresh install: **303 automated checks, 0 failures.**

## Bugs that could lose money, data or trust
| # | Bug (how it was proven) | Fix |
|---|---|---|
| 1 | **Stock bug** — ordering 5 of 10 left 5 in stock but marked the dish *sold out*, so it vanished from the menu (status test ran after the quantity was reduced). | Order of the SQL assignments fixed; tested with 5 of 10 and the last 5. |
| 2 | **Anyone could mark anyone's order as paid** with the demo "pay" button (no ownership check; demo mode is on by default). | Only the device/customer that placed the order may use it; rate-limited. |
| 3 | **Password reset = account takeover**: the OTP was printed on screen for whoever asked, with unlimited guesses; unknown numbers behaved differently (account enumeration). | OTP shown only in demo mode, 5 guesses then invalid, identical screen for unknown accounts, request limits. |
| 4 | **No login lockout** (25 wrong passwords all tried) and the **session id was not renewed on login** (session fixation). | 5 tries / 15 min per account, 40 per IP; session id regenerated. |
| 5 | **Cancelling a combo order lost stock** (28 instead of 30 returned). | Orders now remember the combo; cancel returns every dish inside. |
| 6 | **Cancelling a paid order left it "paid"** — no sign that money must be returned. | Marked *refunded*, logged, shown to the customer and in reports. |
| 7 | **Order status could go backwards** (served → placed) or skip steps. | Forward-only state machine; cancel only before *served*. |
| 8 | **Loyalty points were given at order time** — order, cancel, repeat = free points. | Points are earned when the order is *completed*; used points are returned on cancel. |
| 9 | **Add-on prices came from the browser** (a customer could send "Extra Cheese" for ₹0). | Prices come from a server-side catalogue. |
| 10 | **Registration accepted junk** (mobile "abc", "123", invalid email) and a long name caused an **HTTP 500** crash; profile update had the same holes. | Server-side validation shared by every path; clean error messages. |
| 11 | **Account could be deleted by a stray request** (no password) and left reservations/personal data behind. | Password + no active order required; personal data erased, orders kept anonymously. |
| 12 | **Installer could wipe a live database** if left on the server. | Locked after installation (admins / the person who just installed only). |
| 13 | Only "add admin" checked the owner role — **any staff account could change the UPI ID and settings**. | Real roles (owner / manager / staff / kitchen), enforced on every page and API call. |
| 14 | Admin login lockout lived in the session — **deleting the cookie reset it**. | Stored in the database by account and IP. |
| 15 | `storage/` logs, `.sql` files and uploads folder were publicly readable/executable (no `.htaccess`). | `.htaccess` files added. |
| 16 | Raw SQL error text was shown to customers on order failure. | Generic message; details go to `storage/error.log`. |
| 17 | Order codes had only 20 bits of randomness (guessable tracking/invoice links). | 32 bits + request limits. |
| 18 | Cart stayed in the browser when another person logged in on the same device. | Cart cleared when the account changes. |
| 19 | Demo customers had no referral code (found by the fresh-install test). | Seeder + on-demand creation. |

## Layout / design bugs
| # | Bug | Fix |
|---|---|---|
| 20 | **Header broken on laptops**: a shared "glass" CSS rule forced `position:relative` on the dropdown panels, so the nav pill grew into a 330 px-tall ellipse and Login/Register ran off-screen; every page scrolled sideways. | One-line root-cause fix (+ regression test). |
| 21 | Same rule pushed the filter sidebar 90 px down and killed its sticky behaviour. | Restored. |
| 22 | **Phones**: hero text and Search button clipped; login/register wider than the screen. | `min-width:0` fixes; side image hidden on small screens. |
| 23 | **Phones/tablets**: `.page-body{padding:32px 0}` removed the side padding, so content touched the screen edges on every page. | Side padding restored. |
| 24 | **Phones**: a 1,200 px filter panel sat above the dishes. | Collapsible "Filters" button with active-filter count. |
| 25 | **Tablet landscape (≈900–1140 px)**: nav buttons ran off-screen. | Hamburger menu up to 1140 px; tighter spacing above it. Verified at every width 768–1400. |
| 26 | Race condition: a slow earlier menu request could overwrite a newer filter result. | Only the latest request draws. |
| 27 | "Extra Cheese +₹30" was offered on **every** dish, including desserts and drinks. | Add-ons depend on the dish type. |
| 28 | Menu page fired **~194 photo requests** (one per card). | One batched request. |
| 29 | Login page needed Google's CDN for Angular (broke offline). | AngularJS bundled in `assets/vendor/`. |
| 30 | Footer still said "Add your restaurant address here"; empty logo square; sold-out dishes silently disappeared. | Real settings, "S" logo fallback, greyed "Sold out" cards. |

## Passed the test (no change needed)
All 60+ PHP files lint clean · install runs 368 statements with 0 errors · server-side prices (price tampering blocked) · quantity limits · XSS-safe output ·
SQL-injection attempts harmless · CSRF protection in admin · all admin pages load without warnings.

## Still open (needs you)
Photos for Khar, Mysore Pak, Puran Poli; a separate photo for Chapssaltteok; real allergen review; per-dish preparation times; real SMS gateway if you want OTP by SMS.
