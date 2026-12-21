# Elite Shoe Restoration — PHP / MySQL / XAMPP

This package contains the PHP version included in the uploaded project, with the MySQL installer corrected so it does not skip tables when SQL comments contain semicolons.

## Install with XAMPP

1. Extract the folder `elite-shoe-restoration` into `C:\xampp\htdocs\`.
2. Open the XAMPP Control Panel and start **Apache** and **MySQL**.
3. Open `http://localhost/phpmyadmin`.
4. Click **Import**. Choose `elite-shoe-restoration/elite_shoe_restoration.sql` and click **Go**.
   - The SQL creates/selects the database `elite_shoe_restoration`.
   - It creates all required tables, including `service_types`, and inserts the default services and admin account.
5. Open `http://localhost/elite-shoe-restoration/`.

You can also open `http://localhost/elite-shoe-restoration/install.php` and use the installer instead of importing SQL manually.

## Database connection

Default XAMPP settings in `includes/config.php`:

- Host: `localhost`
- Port: `3306`
- Username: `root`
- Password: blank
- Database: `elite_shoe_restoration`

If your MySQL in XAMPP uses port **3308**, change `DB_PORT` in `includes/config.php` to `3308`, or enter `3308` in the installation page before installing.

## Admin login

- Username: `Admin`
- Password: `admin1234567`

Change the default password after logging in.

## Main pages

- `index.php` — Home
- `about.php` — About
- `booking.php` — Customer booking
- `track.php` — Repair tracking
- `gallery.php` — Gallery
- `reviews.php` — Customer reviews
- `login.php` — Staff/admin login
- `admin/` — Staff and administrator dashboard

The website uses PHP, MySQL, HTML5, CSS3, JavaScript, and XAMPP. No Node.js or React build step is required to run the PHP version.

## Uploading large files (gallery)

The app allows up to 500 MB per gallery file (`MAX_GALLERY_FILE_MB` in `includes/config.php`).
The included `.htaccess` / `.user.ini` raise PHP's limits automatically. If the gallery still says a file is too big,
open `C:\xampp\php\php.ini`, set `upload_max_filesize = 512M` and `post_max_size = 600M`, then restart Apache.

## Booking confirmation emails

Fill in `SMTP_USER` and `SMTP_PASS` in `includes/config.php` (for Gmail use an App Password).
Customers then automatically receive a copy of their booking, including the Tracking ID.

## Staff availability

Staff show as "Available" to customers only while signed in, set to Available, and active in the dashboard
(a heartbeat runs every 20 seconds). Signing out or closing the browser sets them to Away.

## Service categories, pantry and materials

- **Service Types** are grouped by category (Cleaning Service, Regluing and Stitching, Replacement Starting Price, Repaint/Customize Service). Customers see the same groups when booking. The default prices are placeholders: edit them in Dashboard > Service Types.
- **Materials > Pantry** shows how many were bought, used and left. **Materials per Service** lists what each service needs per pair. Stock is deducted automatically when a repair is marked Completed.
- **Reports** includes a Materials Pantry Report and a Materials Used per Repair table.
