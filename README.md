# Metro Shoes e-commerce application

Prototype built by Radissons Technologies for Metro Shoes (Pearson HND Unit 22).
PHP 8 and MySQL (MariaDB), made to run on **XAMPP** with no extra installs.
Needs PHP 8.1 or newer and MariaDB 10.4 or newer, so the current XAMPP (8.2.12: PHP 8.2, MariaDB 10.4) is fine.
Tested on Apache 2.4 with PHP 8.3 and MariaDB 10.11, served from a `/metro_shoes/` subfolder as XAMPP does.

## Run it with XAMPP
1. Install XAMPP (PHP 8.1 or newer) from https://www.apachefriends.org
2. Open the **XAMPP Control Panel** and press **Start** next to **Apache** and **MySQL**.
3. Copy this `metro_shoes` folder into `C:\xampp\htdocs\` (on a Mac: `/Applications/XAMPP/htdocs/`).
4. Open **http://localhost/metro_shoes/** in a browser.
   On the first visit the app creates the `metro_shoes` database, its tables and the sample catalogue.
5. To see the tables, open **http://localhost/phpmyadmin** and choose the `metro_shoes` database.

Optional: instead of step 4 creating the database, you can import `database/metro_shoes.sql`
in phpMyAdmin (Import > choose the file > Go).

If your MySQL `root` user has a password, put it in `config.php`.

## Demonstration data (optional)
Loads a week of orders so the dashboard and order histories have something to show
(used for the screenshots in the report). In a terminal (XAMPP Control Panel > Shell):
```
cd C:\xampp\htdocs\metro_shoes
php demo_data.php --reset
```

## Logins
- Customers register on the site. Verification and reset links appear under **Inbox**
  (simulated email and SMS).
- Staff (password `Staff1234`):
  - `handler@metroshoes.pk` Order Handler: dashboard and order confirmation
  - `warehouse@metroshoes.pk` Warehouse/Dispatch: picking, dispatch, stock and returns
  - `admin@metroshoes.pk` Administrator: everything, plus products, promo codes, users and settings
- Demonstration customers (password `Secret123`): `amna@example.com` (Pakistan),
  `emily@example.com` (United Kingdom, prices in GBP).
- Sandbox test card: 4242 4242 4242 4242.
- Promo codes: WELCOME10 (10%, min Rs 3,000), EID500 (Rs 500 off, min Rs 5,000),
  SUMMER24 (expired, for testing).

## Design
The storefront uses the same design language as the ROSIE fashion site: burgundy (#5c002f) and hot pink
(#fd0054), Playfair Display headings with Poppins text, rounded product cards, a full-width hero and a dark footer.
Badges and buttons with white text use slightly deeper shades so every text colour has at least 4.5:1 contrast.
- `assets/style.css` holds the whole design; `assets/app.js` only adds the phone menu (the site works without it).
- The fonts are bundled in `assets/fonts` (SIL Open Font Licence), so the site looks the same without internet.
- Product images (`assets/img/<code>.jpg`) and the category, banner, festive and login images (`assets/img/scenes/`)
  are 3D studio renders made for this prototype with three.js, in Metro Shoes' own colours; they are not stock photos
  and are not taken from the ROSIE site. Staff can swap any product image for a real photograph in **Staff > Products**.
- The Court Sneakers render is based on the "MaterialsVariantsShoe" glTF sample model, (c) 2021 Shopify, licensed
  CC BY 4.0 (Khronos glTF Sample Assets), recoloured white. See `assets/img/CREDITS.txt`.
- To use a photo as the home page banner, save it as `assets/img/hero.jpg`; the page picks it up automatically.

## What customers and staff can do
- Customers: browse, search and filter; cart and promo codes; checkout in PKR or GBP; track orders; cancel, return;
  wishlist; edit name and mobile, change password, add and remove up to 5 addresses (**My account**).
- Order Handlers: dashboard alerts, record contact attempts, confirm, amend or cancel, record bank transfers.
- Warehouse/Dispatch: pick list, **Print invoice** and **Print packing slip** once an order is confirmed, dispatch,
  delivery outcomes, returns, in-store sales, supplier deliveries, **Reorder report** (CSV download) from the Stock page.
- Administrators: all of the above, plus products, promo codes, settings, error log and **Users** (create staff
  accounts, change roles, unlock locked accounts).

## Tests
```
php tests/run_tests.php        (add -v to list every test)
```
73 automated tests: unit tests of the pricing rules and services, and HTTP tests that drive the
real pages through PHP's built-in web server with CSRF protection on. MySQL must be running.
The tests use their own database, `metro_shoes_test`, so your data is never touched.
They need nothing beyond the PHP that comes with XAMPP (PHPUnit would need Composer).

`php tests/perf_check.php http://localhost/metro_shoes` repeats the NFR8 performance measurements.

## Automatic cancellation
Unconfirmed orders are cancelled after 24 hours (48 for bank transfer). The site checks at most
once a minute while it is being used, and whenever staff open the dashboard. For a live shop,
schedule `php cron/auto_cancel.php` every minute with Windows Task Scheduler or cron.

## Structure
- `index.php`, `category.php`, `product.php`, `cart.php`, `checkout.php` and the other root pages: storefront
- `staff/` back office: dashboard, orders, invoice and packing slip (`print.php`), stock, reorder report, returns,
  products, promo codes, users, settings, error log
- `includes/pricing.php` currency, discounts, delivery, tax and limits (pure functions)
- `includes/services.php` stock movements, order life cycle, promo codes, exchange rate, notifications, logging
- `includes/db.php`, `includes/schema.sql` database connection, tables and sample catalogue
- `includes/bootstrap.php` sessions, CSRF protection, error handling; `includes/layout.php` page header and footer
- `assets/` styles and images
- `tests/` automated tests and the performance check
- `demo_data.php`, `cron/auto_cancel.php`, `database/metro_shoes.sql`
- `logs/diagnostics.log` diagnostics when the database cannot be reached; `cache/` carts saved after a failure
- `BACKLOG.md` product backlog by sprint

Money is stored and calculated as whole numbers of paisa or pence, so totals are exact.
The exchange rate comes from the ExchangeRate-API open access endpoint
(https://www.exchangerate-api.com/docs/free). If it cannot be reached the stored rate is used
while it is under 72 hours old; after that UK checkout is disabled.

For a live site: serve it over HTTPS and set the environment variable `METRO_HTTPS=1` so the
session cookie is only sent over HTTPS, and give MySQL a password.
