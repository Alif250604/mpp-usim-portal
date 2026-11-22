# How to start the MPP USIM Portal by hand

The portal is made of several small programs. Each one runs in **its own PowerShell window** and keeps running
until you stop it, so you open one window per program. Start them **in the order below**: the databases first,
because everything else needs them.

| # | What | Needed for | Address |
|---|------|------------|---------|
| 1 | Dev database (MariaDB 10.4) | Dev site | port 3306 |
| 2 | Staging database (MariaDB 11.4) | Staging | port 3307 |
| 3 | Dev site | Trying new features | http://127.0.0.1:8000 |
| 4 | Dev background worker | Dev e-mails and notifications | (no address) |
| 5 | E-mail catcher | Staging e-mails (saved to `C:\Users\alif2\mpp-staging\mail`) | port 2526 |
| 6 | Staging web server (Apache) | Staging / UAT | https://localhost:8443 |
| 7 | Staging background worker | Staging e-mails and notifications | (no address) |

If you only want to try the dev site, steps 1, 3 and 4 are enough.

## Start

Open a new PowerShell window for each step (Start menu, type **PowerShell**, press Enter), paste the command,
and press Enter. Leave the window open.

**1. Dev database.** Wait until it says `ready for connections`.

```powershell
& "C:\xampp\mysql\bin\mysqld.exe" --defaults-file="C:\xampp\mysql\bin\my.ini" --standalone --console
```

**2. Staging database.** Wait until it says `ready for connections`.

```powershell
& "C:\Users\alif2\mpp-runtime\mariadb-11.4.13-winx64\bin\mariadbd.exe" --defaults-file="C:\Users\alif2\mpp-runtime\data-11.4\my.ini" --console
```

**3. Dev site.** It says `Server running on [http://127.0.0.1:8000]`.

```powershell
cd "C:\Users\alif2\OneDrive\Desktop\CLAUDE FYP 2\mpp-usim-portal"; php artisan serve --host=127.0.0.1 --port=8000
```

**4. Dev background worker.** It shows a line for each e-mail or job it handles.

```powershell
cd "C:\Users\alif2\OneDrive\Desktop\CLAUDE FYP 2\mpp-usim-portal"; php artisan queue:work --tries=3 --sleep=1
```

**5. E-mail catcher.** Staging e-mails land in `C:\Users\alif2\mpp-staging\mail` instead of real inboxes.

```powershell
php "C:\Users\alif2\mpp-runtime\tools\smtp-sink.php" "C:\Users\alif2\mpp-staging\mail"
```

**6. Staging web server.** It shows nothing when it starts correctly; an error appears only if something is wrong.

```powershell
& "C:\xampp\apache\bin\httpd.exe" -f "C:\Users\alif2\mpp-staging\httpd-staging.conf" -DFOREGROUND
```

**7. Staging background worker.** This one uses PHP 8.4, the version staging runs on.

```powershell
cd "C:\Users\alif2\mpp-staging\app\mpp-usim-portal"; & "C:\Users\alif2\mpp-runtime\php-8.4.27\php.exe" artisan queue:work --tries=3 --sleep=1
```

## Check that it is running

```powershell
netstat -ano | findstr "LISTENING" | findstr ":3306 :3307 :8000 :8443 :2526"
```

You should see one line for each of 3306, 3307, 8000, 8443 and 2526 (3306 may appear twice). Then open
http://127.0.0.1:8000 (dev) or https://localhost:8443 (staging). Staging uses a home-made certificate, so the
browser warns once; choose **Advanced**, then **Continue to localhost**.

## Stop

In each window press **Ctrl + C**. Stop the databases **last**, and wait until they print `Shutdown complete`
before closing their windows. Closing a database window with the X instead makes it repair itself at the next
start (it works, but takes longer).

## If something goes wrong

| What you see | What it means | What to do |
|---|---|---|
| `address already in use`, `Only one usage of each socket address`, or `could not bind` | That program is already running in another window (or was not stopped) | Use the one that is running, or stop it first |
| A database window closes at once, or says `must be writable` | The database is already running elsewhere | Check with the `netstat` command above |
| The site says it cannot connect to the database | Step 1 or 2 is not running yet | Start the database and wait for `ready for connections` |
| `php` is not recognised | XAMPP's PHP is not on the PATH | Use `& "C:\xampp\php\php.exe"` instead of `php` |
| Staging pages look old after an update | The browser kept old styles | Press **Ctrl + F5** |

Phone access is switched off: staging and dev only answer on this computer.

## Real e-mail through Gmail (decided by the researcher, 22 Nov 2026)

Staging e-mails (password reset and unlock links, sign-in alerts, decision notices) go to a mail catcher on this
laptop until a Gmail account is connected. Gmail sends up to about 500 e-mails a day. **You do steps 1–3 yourself;
nobody else should see the app password.**

1. Create (or choose) the Gmail account the MPP will send from, and turn on **2-Step Verification** in its Google
   account settings (Security).
2. In the same Google account, open **App passwords**, create one named `MPP portal`, and copy the 16 letters.
3. Open `C:\Users\alif2\mpp-staging\app\mpp-usim-portal\.env` in Notepad and set these lines (keep the others):

   ```
   MAIL_MAILER=smtp
   MAIL_SCHEME=smtp
   MAIL_HOST=smtp.gmail.com
   MAIL_PORT=587
   MAIL_USERNAME=the-gmail-address@gmail.com
   MAIL_PASSWORD=the16letterapppassword
   MAIL_FROM_ADDRESS=the-gmail-address@gmail.com
   ```

   Write the app password without spaces. `MAIL_FROM_ADDRESS` must be the same Gmail address, or Gmail rewrites it.
4. Make PHP 8.4 trust Gmail's certificate: in `C:\Users\alif2\mpp-runtime\php-8.4.27\php.ini`, change the line
   `;openssl.cafile=` to `openssl.cafile="C:/xampp/apache/bin/curl-ca-bundle.crt"` (remove the `;`).
5. In the staging folder, reload the settings and restart the e-mail worker (stop window 7, the staging worker, with Ctrl + C first):

   ```powershell
   cd C:\Users\alif2\mpp-staging\app\mpp-usim-portal
   & "C:\Users\alif2\mpp-runtime\php-8.4.27\php.exe" artisan optimize
   & "C:\Users\alif2\mpp-runtime\php-8.4.27\php.exe" artisan queue:work --tries=3 --sleep=1
   ```

6. Test it: on https://localhost:8443/forgot-password, ask for a reset link for **your own** account and check
   your inbox (and junk folder). If nothing arrives, the worker window shows the reason.

To go back to the mail catcher, put back `MAIL_SCHEME=null`, `MAIL_HOST=127.0.0.1`, `MAIL_PORT=2526` and run step 5.
Most staging accounts have made-up `usim.edu.my` addresses: e-mails about those accounts are really sent and will
bounce back to the Gmail inbox.

## Daily clean-up task (decided by the researcher, 22 Nov 2026)

The portal removes read notifications, expired sessions and orphaned upload files older than 7 days. Business
records and the audit log are never touched. To run it every day at 3 AM (or as soon as the laptop is on after
that), paste this once into PowerShell:

```powershell
$php = 'C:\Users\alif2\mpp-runtime\php-8.4.27\php.exe'
$app = 'C:\Users\alif2\mpp-staging\app\mpp-usim-portal'
$a = New-ScheduledTaskAction -Execute $php -Argument 'artisan portal:prune-temporary' -WorkingDirectory $app
$t = New-ScheduledTaskTrigger -Daily -At 3am
$s = New-ScheduledTaskSettingsSet -StartWhenAvailable
Register-ScheduledTask -TaskName 'MPP staging clean-up' -Action $a -Trigger $t -Settings $s
```

Preview what it would remove without removing anything:
`& "C:\Users\alif2\mpp-runtime\php-8.4.27\php.exe" artisan portal:prune-temporary --dry-run`.
To stop it: `Unregister-ScheduledTask -TaskName 'MPP staging clean-up'`.

## Unlocking an account (22 Nov 2026)

An account is locked after 3 wrong passwords. The student can unlock it with **Forgot password?** (the e-mailed
link), or the **System Owner** can open **Manage users**, choose the account (it shows **Locked**) and press
**Unlock account**. The password does not change, and the unlock is recorded in the audit log.
