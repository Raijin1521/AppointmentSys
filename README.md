# Corner Chair: Setup and Admin Guide

This guide covers installing the app with XAMPP, creating the first admin account, and using the admin dashboard.

## Before You Start

- Start Apache and MySQL from the XAMPP Control Panel.
- This project is currently located at `D:\Xampp\htdocs\Appointment`.
- The default database settings are in `src/config.php`: database `barber_shop`, user `root`, and a blank password. Change these values if your MySQL setup differs.
- Set `APP_TIMEZONE` in `src/config.php` to your shop's timezone. For the Philippines, use `Asia/Manila`.
- New client bookings require a 30% simulated deposit. The demo checkout does not connect to a payment provider or collect card, wallet, PIN, or password details.

## Choose the Correct Database Setup

There are two different situations. **Do not import `schema.sql` and the migration files into the same database.**

### Option A: Brand-new database

For a fresh install, import just one SQL file: `db/schema.sql`. It creates the database, all current tables, and three starter services. Do not import any migration files for a fresh install.

1. Open [phpMyAdmin](http://localhost/phpmyadmin/).
2. Select **Import** from the top menu.
3. Choose `D:\Xampp\htdocs\Appointment\db\schema.sql`.
4. Click **Import** or **Go** at the bottom and wait for the success message.
5. Continue to [Create the first admin account](#create-the-first-admin-account).

### Option B: Upgrade an existing database

Back up the `barber_shop` database in phpMyAdmin first. Import the migration files that your database has not already received. Each migration is a one-time change; do not run the same migration twice.

If this is the original database where barber accounts were stored in the `users` table, import all six migrations in this order:

1. `db/migrate_roles_and_barbers.sql` - moves barber staff into the `barbers` table and updates account roles.
2. `db/migrate_admin_calendar_features.sql` - adds cleanup buffers, recurring bookings, and the walk-in queue.
3. `db/migrate_staff_reports_status.sql` - adds barber specialties and the Confirmed appointment status.
4. `db/migrate_admin_operations.sql` - adds the admin activity log.
5. `db/migrate_demo_deposits.sql` - adds the local simulated-deposit records.
6. `db/migrate_automatic_demo_payments.sql` - adds the payment ledger and copies existing demo deposits into it. Run once after the other migrations to enable automatic simulated settlement and payment-based reports.

If you imported an earlier copy of `migrate_automatic_demo_payments.sql` before this automatic-settlement update, import the updated file once more. It uses `IF NOT EXISTS`/`INSERT IGNORE` and will not duplicate existing deposits. It also records when automatic settlement was enabled, so older overdue appointments are left unchanged.

If `migrate_roles_and_barbers.sql` was already applied, skip it and import only the remaining migrations that are still missing. In phpMyAdmin, choose **Import**, select one `.sql` file, click **Go**, wait for success, then repeat for the next file. Do not import `schema.sql` over an existing database.

## Create the Admin and Owner Accounts

For a fresh database with no accounts yet:

1. Open [First-time setup](http://localhost/Appointment/setup_admin.php).
2. Enter separate email addresses and passwords for the owner and admin accounts. Passwords must be at least 12 characters.
3. Submit the form once. It creates both accounts. This page is disabled after the first accounts exist.
4. Open [Admin sign-in](http://localhost/Appointment/login.php?workspace=admin) and sign in with the admin email and password.
5. The admin account opens the admin dashboard. The owner account opens the owner overview.

The dashboard has a **Jump to** menu. Each option opens a focused page instead of making you scroll through every tool. Start with **Services & team**, then **Schedules**. Use **Front desk** to book guests and manage walk-ins together. Use **Calendar** to review or update existing bookings, and **Reports** for summaries. The guide carousel at the top gives a short overview of this workflow.

For an upgraded database, continue using the existing admin and owner accounts. This demo uses one admin and one owner; account creation is handled during first-time setup, not from the dashboard.

## Set Up the Shop in the Admin Dashboard

Do these steps before accepting bookings.

### 1. Add services

In **Services**, add each service with its name, price, duration, and cleanup buffer.

- **Duration** is the time spent performing the service.
- **Cleanup buffer** is the extra blocked time before that barber can take the next appointment.
- The buffer is included in the availability and double-booking checks.

The starter database includes three sample services. Edit or remove them to match your shop.

### 2. Add barbers

In **Barber staff**, enter each barber name and specialties, such as "Fades, beard trims." Set the staff record to **Active** to make the barber bookable. Set it to **Inactive** to stop new bookings while keeping appointment history.

### 3. Set each barber's working hours

In **Barber schedules**, open a barber's schedule. For each day, enter opening and closing times and choose **Save hours**. Choose **Off day** for days the barber does not work. Repeat for every barber.

The schedule is checked whenever an admin or customer creates or reschedules an appointment.

### 4. Account roles

- The **admin account** manages bookings and shop settings.
- The **owner account** has a separate, read-only overview.
- Users can create customer accounts from [Create account](http://localhost/Appointment/register.php).

## Use the Admin Appointment Tools

### Create an appointment or book a walk-in

In **Front desk**, choose a customer account or leave it as **Walk-in / enter contact details**. Enter the customer's name and optional phone/email, then choose the service, barber, date, start time, and status.

Choose **Create appointment**. The app checks the barber's working hours, service duration, cleanup buffer, and other bookings. If any part conflicts, it rejects the booking instead of double-booking the barber.

For client bookings, choose an open time and continue to checkout. Review the service total, 30% deposit, and remaining balance, then choose **Demo wallet** or **Demo card**. Both options simulate a successful payment locally; no real money or payment details are used. The appointment is created only after the slot is checked again and the simulated deposit is recorded. Clients can reschedule upcoming pending or confirmed appointments without losing the same service or demo deposit. They can cancel eligible upcoming pending or confirmed appointments; any demo deposit is marked refunded. These client bookings, deposits, reschedules, and cancellations appear in **Admin > Overview > Recent client activity**; **Calendar** shows the current appointment status and deposit/refund state.

For a standing appointment, choose **Weekly** or **Every two weeks**, then set **Repeat through**. Every occurrence is checked before the series is saved. If one date conflicts, none of the series is created. Recurring series are limited to one year and 53 appointments.

### Manage walk-ins at the Front desk

Use the **Guests waiting** panel to add a walk-in with their name, phone, service, and optional preferred barber. When a chair is available, select **Schedule** beside that guest. Their details fill into the booking form on the same page; choose a date and time, then submit. The guest moves to **Scheduled** only after the booking succeeds. If the barber or time conflicts, the guest stays in the waiting queue. You can also book a guest directly from the form without adding them to the queue first.

Use **Calendar** for existing appointments: review daily, weekly, or list views, change statuses, reschedule, cancel, or export bookings. Keep an admin tab open during shop hours. It checks every 30 seconds and, at an appointment's scheduled end, records a simulated payment, marks the booking Completed, and changes a linked walk-in to Served. Refreshing the admin page also checks overdue appointments. Mark a guest No-show before the scheduled end if they did not arrive.

The payment at service end is a local demo ledger entry; it does not charge a card or wallet. A client's simulated 30% deposit is recorded at checkout, then the remaining balance is recorded automatically when the service is scheduled to finish. If there was no deposit, the full service price is recorded as a simulated payment. This timing is based on the appointment end time, so it does not verify that a haircut actually took place. The admin should mark No-show when appropriate. Appointments that had already ended before automatic settlement was enabled are not auto-completed retroactively.

### Find, update, reschedule, or cancel bookings

In **Master calendar**:

- Choose **Daily**, **Weekly**, or **List (all)**.
- Filter by date, barber, status, or search text. Search checks customer name, email, phone, service, and barber.
- Choose **Show calendar** to display results or **Export CSV** to download the filtered results.
- Use the status selector in a row to change Pending, Confirmed, Completed, No-show, or Cancelled.
- Choose **Reschedule / Edit** to change booking details or time. The same conflict checks run when saving.
- Choose **Cancel** to cancel one appointment. For a recurring booking, choose **Cancel future series** to cancel upcoming pending and confirmed visits in that series.

Cancelled appointments no longer block a time slot. Completed appointments count toward completed-service revenue.

## Read the Admin Reports

- The admin **Reports** page is operational: its Daily operations report shows one selected day's appointment outcomes, walk-in queue counts, demo deposits, settlements, and refunds.
- **Barber workload** compares scheduled shift hours with appointment service time, and shows booking and completion counts for the last fifteen days.
- **Popular services** and **Busiest start times** show what clients booked and when during the same fifteen-day period.
- **Recent shop activity** records changes made by admins and clients.
- The revenue graph and monthly payment overview are on the separate, owner-only dashboard. Admins cannot open the owner dashboard, and the owner cannot open admin reports.

Payment totals are simulated local demo records, not real money received. The app does not track expenses or calculate profit.

## Useful Links

- [Home page](http://localhost/Appointment/)
- [Admin login](http://localhost/Appointment/login.php)
- [Admin dashboard](http://localhost/Appointment/admin_dashboard.php) - sign in as an admin first
- [First-time account setup](http://localhost/Appointment/setup_admin.php) - only before any accounts exist
- [Customer registration](http://localhost/Appointment/register.php)
- [phpMyAdmin](http://localhost/phpmyadmin/)

If you installed the folder under a name other than `Appointment`, replace `/Appointment/` in these links with your folder name.

## Common Problems

If importing `migrate_roles_and_barbers.sql` stops on `barber_schedules` with error 1005 / errno 121, the import is partial: it may already have created `barbers`. Do not import the same file again. Back up the database, then import `db/recover_roles_and_barbers_after_fk_error.sql` once to finish that migration. Use this recovery file only for that specific error; if a different statement failed, inspect the current schema first.

- **Database connection failed:** Check that MySQL is running and that `DB_HOST`, `DB_NAME`, `DB_USER`, and `DB_PASS` in `src/config.php` match your setup.
- **First-time setup says setup is complete:** The database already has at least one user. Log in with an existing admin account instead.
- **A barber has no available times:** Check that the barber is active, has working hours for that weekday, and the service duration plus cleanup buffer fits before closing.
- **The admin page reports a missing table or column:** Your existing database likely needs one or more migrations. Back it up and follow the upgrade order above.
- **Wrong booking times:** Set `APP_TIMEZONE` to the shop's timezone in `src/config.php`.

## Requirements and Safety

Use XAMPP with Apache, MySQL/MariaDB, PHP 8.1 or later, and the `pdo_mysql` and `mbstring` extensions. Do not expose a default XAMPP installation or a blank-password database account to the public internet. Before hosting outside localhost, use a strong database password and HTTPS.


### Separate client, admin, and owner sign-in pages

Use http://localhost/Appointment/login.php?workspace=client for clients, http://localhost/Appointment/login.php?workspace=admin for admins, and http://localhost/Appointment/login.php?workspace=owner for owners. Each role has a distinct sign-in screen and browser session. Open the client and admin URLs in separate tabs to test both at once. Refresh the admin Calendar or Overview to see client bookings and activity without logging out. You may need to sign in once in each tab after this session update.
