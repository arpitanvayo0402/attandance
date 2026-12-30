ANVAYO - Employee Attendance & Task Management (XAMPP)

INSTALLATION
1. Extract the anvayo folder into C:\xampp\htdocs\
2. Start Apache and MySQL from XAMPP Control Panel.
3. Open http://localhost/phpmyadmin/
4. Import database/anvayo_attendance.sql (or select the SQL file and Import).
5. Open config/database.php and set your MySQL password if it is not blank.
6. Visit http://localhost/anvayo/setup.php and create the first Super Admin.
7. IMPORTANT: Delete setup.php after creating the Super Admin.
8. Visit http://localhost/anvayo/auth/login.php and sign in.

FEATURES IN THIS STARTER
- Separate Super Admin and Employee role access
- Employee creation
- Daily check-in/check-out with one record per day
- Employee leave request and Super Admin approve/reject
- Task creation, assignment and status updates
- Employees can delete only their own created tasks; Super Admin can delete any task
- Responsive Bootstrap 5 dashboard

DEFAULTS
Database: anvayo_attendance
MySQL host: 127.0.0.1
MySQL user: root
MySQL password: blank (typical fresh XAMPP setup; change in config/database.php if needed)

IMPORTANT LIMITATIONS / NEXT DEVELOPMENT
- This is a functional starter, not yet a production-hardened HR/payroll system.
- Employee task edit form, attendance reporting/export, leave overlap checks, working-hour calculations,
  late/half-day policy, password reset/change, audit logs and notification UI should be added before live deployment.
- Current leave approval records approval status; automatic daily On Leave attendance generation is not yet implemented.
- Set the correct timezone and company attendance policy before real use.
- Use HTTPS, backups and stronger operational security before internet deployment.

ATTENDANCE RULES (added)
- Existing installs: import database/migrations/001_attendance_rules.sql once (adds `holidays` table and the
  `half_day_cutoff` setting, and recalculates existing statuses). Fresh installs get this from anvayo_attendance.sql.
- Check-in after 2:00 PM, or check-out before 2:00 PM = Half Day; otherwise Present. Calculated on the server only.
  Change the cutoff in the `settings` table (key: half_day_cutoff, e.g. 14:00:00).
- Sundays are Weekly Off; dates in `holidays` are Holidays. Check-in is blocked on both; both are excluded from working days.
- Approved leave on a working day = Approved Leave. A past working day with no check-in and no approved leave = Absent.
- Attendance days = Present + 0.5 x Half days. Monthly counts include days up to today and from the employee's join date.
- Timezone: Asia/Kolkata (includes/bootstrap.php), applied to both PHP and the MySQL connection.
- Super Admin > Attendance: monthly register, per-employee calendar and summary, holiday management, Excel (CSV) / PDF export.

MY PROFILE / CHANGE PASSWORD (added)
- profile.php (sidebar "My Profile", or click your name) works for both Employees and Super Admins.
- Change Password is a 3-step pop-up: (1) enter the current password only - checked against the stored hash on the
  server; (2) only after that succeeds, enter the new password (10-72 chars, different from current) and confirm it;
  (3) success screen. The server remembers step 1 for 5 minutes and refuses step 2 without it. Saved with password_hash().
- 5 wrong current-password attempts pause changes for 5 minutes. The session id is renewed after a change.

PROFILE PHOTOS (added)
- Existing installs: import database/migrations/002_profile_photo.sql once (adds users.avatar_path).
- Users add/change/remove their own photo on My Profile (camera button). JPG/PNG/WebP/GIF, max 3 MB, min 64x64.
- Every upload is re-encoded by PHP GD to a 400x400 WebP with a random file name (strips metadata/hidden code).
- Files live in uploads/avatars/; uploads/.htaccess blocks script execution and directory listing.
  The uploads/ folder must be writable by Apache, and should be included in backups.
- Crop & adjust: after choosing a photo (or "Adjust current photo"), users can drag/zoom inside a square frame,
  rotate, flip, and tune brightness/contrast/saturation. Uses Cropper.js 1.6.2 (MIT) from cdn.jsdelivr.net.
  The browser sends an 800x800 JPEG; the server still validates and re-encodes it exactly as before.
  If the library can't load, the plain upload still works (the server centre-crops).

THEME (added)
- Two website themes: LIGHT (default, assets/css/theme-light.css) and DARK (assets/css/theme-dark.css).
  Every rule is scoped to html[data-theme="light|dark"]; both files load on every page via theme_head().
- Users switch with the sun/moon toggle (top bar, and top-right on the sign-in page). The choice is saved
  per browser in the anvayo_theme cookie, so the server renders the right theme with no flash.
- The themes change colours/surfaces only; app.css holds the layout.

EDIT PROFILE (added)
- Existing installs: import database/migrations/003_profile_details.sql once (adds users.phone and users.job_title).
- My Profile → "Edit profile": users change their own name, email, phone and job title.
  Changing the email (the sign-in) requires the current password and an email nobody else uses.
  Role and status can only be changed by a Super Admin.
