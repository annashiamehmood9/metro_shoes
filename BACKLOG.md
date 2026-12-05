# Metro Shoes product backlog

Priorities use MoSCoW (Must, Should, Could). IDs match the requirements in the design document
(UR = user requirement, FR = functional requirement, NFR = non-functional requirement).

## Sprint 1: catalogue and accounts (weeks 4 to 5)
| Story | Requirement | Priority | Status |
|---|---|---|---|
| As a guest I can browse a category and filter by sub-category, size, colour, price and stock | UR1, FR1 | Must | Done |
| As a guest I can search and sort by newest, price or best-selling | UR2 | Must | Done |
| As a customer I can see a size guide on shoe pages | UR1 | Must | Done |
| As a customer I can register with validated details and verify my email | UR4, FR2 | Must | Done |
| As a customer my account locks after 5 failed logins and reset links expire after 30 minutes | UR4, FR3 | Must | Done |
| As a customer I can save up to 5 valid delivery addresses | UR4 | Must | Done |

## Sprint 2: pricing and checkout (weeks 6 to 7)
| Story | Requirement | Priority | Status |
|---|---|---|---|
| Pricing engine reproduces both Annexe A16 worked examples (written test first) | FR6, FR7, NFR6 | Must | Done |
| As a UK customer I see GBP prices from a live rate with the 2% margin | UR6, FR5 | Must | Done |
| As a customer I can apply one promo code and see why a code is rejected | UR5, FR6 | Must | Done |
| As a customer I can pay by sandbox card, cash on delivery or bank transfer | UR6, FR8 | Must | Done |
| Guest cart merges into the account cart; logged-in carts are kept for 30 days | UR3 | Must | Done |

## Sprint 3: confirmation and processing (weeks 8 to 9)
| Story | Requirement | Priority | Status |
|---|---|---|---|
| As an Order Handler I am alerted to new orders and see the time left before auto-cancel | UR11, FR9 | Must | Done |
| As an Order Handler I record each contact attempt and confirm, amend or cancel | UR11, FR10 | Must | Done |
| Unconfirmed orders cancel automatically after 24 hours (48 for bank transfer) | FR10 | Must | Done |
| Staff can only move an order to the next valid stage for their role | UR12, FR11 | Must | Done |
| Customers get an email and SMS at every stage | UR7 | Must | Done |

## Sprint 4: live stock, returns and dashboard (weeks 10 to 11)
| Story | Requirement | Priority | Status |
|---|---|---|---|
| One stock record per variant with on hand, reserved and full history | FR12 | Must | Done |
| Warehouse staff record in-store sales, supplier deliveries and returns | UR13 | Must | Done |
| Failed deliveries: two further attempts, then returned to sender | FR13 | Must | Done |
| Returns within 14 days, hygiene rule, refund type by sale status | UR8, FR13 | Must | Done |
| Dashboard with sales chart, top 10, low stock, stage times and confirm/cancel rates | UR15, FR14 | Should | Done |

## Sprint 5: reliability and polish (weeks 12 to 13)
| Story | Requirement | Priority | Status |
|---|---|---|---|
| Internal errors logged to the database with a friendly page | FR15, NFR7 | Must | Done |
| Diagnostics written to a local file when the database or network is unreachable | FR15 | Must | Done |
| Cart cached on any failure | FR15 | Must | Done |
| Wishlist | UR9 | Should | Done |
| Recommendations (Annexe A15) | UR10 | Could | Done |
| Responsive layout checked at 390 pixels | NFR1 | Must | Done |

## System testing and final review (weeks 12 to 14)
| Item | Requirement | Status |
|---|---|---|
| Money held as whole paisa and pence (PHP has no decimal type) | NFR6 | Done |
| Test runner that needs only XAMPP's PHP (PHPUnit needs Composer) | NFR9 | Done |
| CSRF token on every form; new session ID at login | NFR3 | Done |
| Exchange-rate lock applied to every GBP price; rate age only reset by a new rate | FR5 | Done |
| Amending an order keeps a valid promo code and rechecks order limits | FR10 | Done |
| Role check on every staff action (amend, pick, contact, bank payment) | FR11 | Done |
| Returns cannot be requested or received twice; delivery refunded for faulty items | FR13 | Done |
| Low-stock alert when an order reserves stock | FR12 | Done |
| Bank transfers recorded before picking; unpaid after 48 hours cancelled | FR8 | Done |
| Automatic cancellation runs on its own (once a minute) and from a cron script | FR10 | Done |
| Product, variant, sub-category and promo code screens for administrators | UR14 | Done |
| Error page still works when the database is unreachable | NFR7 | Done |
| As a customer I can edit my name and mobile, change my password and remove an address | UR4 | Done |
| As warehouse staff I can print an invoice (tax included) and a packing slip after confirmation | UR12, FR7, FR11 | Done |
| As warehouse staff I can see a reorder report of low-stock variants and download it as CSV | UR13, FR12 | Done |
| As an administrator I can create staff accounts, change roles and unlock accounts | UR14, FR3 | Done |
| Storefront redesigned in the ROSIE style (palette, fonts, home, category, product, cart, login), contrast checked | NFR1 | Done |
| Realistic product, category and banner images (3D studio renders in Metro's own colours) and a bridal and festive edit on the home page | NFR1, UR1 | Done |

## Not started (roadmap)
| Item | Reason |
|---|---|
| Native mobile app | Client asked for web first |
| Real payment gateway with hosted card fields, real email and SMS | Needs live merchant and provider accounts |
| Hosted MySQL with a password, HTTPS and a CI/CD pipeline | Production hosting phase |
| Editable delivery bands, loyalty tiers and order limits | Not required by Annexe A; planned for NFR10 |
| Formal WCAG 2.2 audit and user acceptance testing with Metro Shoes staff | Needs client staff time |
