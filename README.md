# BookingApp — PHP version

A property booking application (listings, reservations, reviews) written in
plain PHP with MySQL. This is the original of three implementations of the same
app, all sharing one `bookingapp` database:

| Version | Repository |
|---|---|
| PHP (this one) | [Booking_appPHP](https://github.com/GoogeMV/Booking_appPHP) |
| React + Express | [Bookingapp_React](https://github.com/GoogeMV/Bookingapp_React) |
| Java desktop (Swing) | [Bookingapp_JavaSwing](https://github.com/GoogeMV/Bookingapp_JavaSwing) |

## Features

Three roles, each with its own view of the app:

- **client** — search and filter properties, book stays, manage their own
  bookings, leave reviews, keep a wishlist
- **host** — add and edit properties, see and manage bookings on them
- **admin** — dashboards and reports, user management, bulk data import/export
  and an activity log of every operation

## Structure

```
ProiectGooge/
  config/       database (PDO), auth, security, email, activity logging
  admin/        admin area: dashboard, users, properties, bookings, data tools
  api/          charts, PDF export, Excel/CSV import-export
  assets/       styles and static files
  *.php         the public pages (login, properties, bookings, profile, …)
  *.sql         schema and incremental updates
Dump20250531/   sample data dumps, one file per table
```

## Notable pieces

- **PDO with prepared statements** throughout, so user input never lands in SQL
  by concatenation
- **Passwords hashed with `password_hash`/`password_verify`** (bcrypt) — the
  same format the Java and React versions read, which is what lets all three
  share one database
- **CSRF tokens** generated and verified in `config/security.php`
- **Activity logging** (`config/activity_logger.php`): every operation is
  recorded with user, entity, IP, user agent and severity, batched before
  insert
- **Import/export** of users and properties from CSV/Excel, with validation
  before rows are written

## Running locally

Needs PHP and MySQL (XAMPP works). Create the `bookingapp` database, import
`ProiectGooge/bookingapp.sql` and then `schema_updates.sql`, optionally load the
dumps in `Dump20250531/`, and point your web root at `ProiectGooge/`.

Database credentials are in `config/database.php` — the defaults are the usual
local XAMPP ones (`root`, empty password).
