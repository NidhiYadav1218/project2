Optional automated tests used to check this project (Python 3 + Playwright, MariaDB/MySQL on localhost, fresh DB from install.php + demo data).
They expect the site at http://127.0.0.1:8080/person1 and a MySQL root user without a password. Edit B / the sql() helper in regress.py if yours differs.
They also create three test staff accounts (t_manager / t_staff / t_kitchen, password Test@1234) - see the top of admin_test_a.py.
  regress.py        43 checks  - every bug that was found and fixed (stock, refunds, payment ownership, lockout, validation, tips, points ...)
  feature_test.py   49 checks  - reviews, suggestions, waiter calls, reservations, account tools, add-on pricing, allergen filter
  admin_test_a.py   98 checks  - every admin page, role permissions, service requests, reservations, table map, search, reports, KOT, audit
  admin_test_b.py   21 checks  - bulk tools, CSV import/export, allergens, backup, self-test, admin login lockout
  bqa.py            92 checks  - real browser (desktop, phone, admin): sorting, filters, quick-add, language, accessibility, cart, bottom nav
  overflow.py                  - prints any element that makes a page wider than the screen
