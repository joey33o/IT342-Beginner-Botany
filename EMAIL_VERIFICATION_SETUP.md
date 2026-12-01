# Registration verification codes

Jonathan's requested flow: validate registration, email a six-digit code, ask the user to enter it, and insert the account into `users` only when the code matches.

## Scope and current status

This work is local to Shiv's Milestone 3 branch. Review the diff before committing or opening a pull request. Existing accounts continue using their current login flow. The login handler additionally recognizes pending registration credentials. No migration or deployment has been run by this patch.

The exact database name in the supplied VM is `begginer_botany`. Do not rename it. The SQL adds only a rate-limit table; it does not alter `users` or mark existing accounts unverified.

## Flow

- The registration endpoint preserves the existing username, email, password, and ZIP checks, then checks for duplicate accounts.
- The server generates a cryptographically random six-digit code, including possible leading zeroes. It hashes the password and code and holds the draft registration in the PHP session. Neither plaintext secret is saved in the draft. No account is inserted at this point.
- After the mail service accepts the message, the browser opens login. Matching the pending registration username and password routes to `/html/verify-email.html` without granting access. The user enters the code in the same browser session. Pending credentials allow five failed guesses per draft.
- Verification accepts only a six-digit string, expires after 10 minutes, and allows at most five incorrect code guesses. Expired or exhausted drafts require registration again.
- A correct code triggers a transaction that checks duplicates again and inserts the user. The draft is then removed, preventing replay, and a fresh authenticated session opens the garden. MySQL named locks serialize account creation through this verification flow; other account-writing code must still enforce its own duplicate rules.
- Resend uses the email in the server session, not an arbitrary recipient from the browser. It replaces the code only after the mail service accepts the new message. Resending does not reset failed guesses.

An address can look valid without being an inbox the user owns. Sending cannot guarantee arrival. Successfully entering the delivered code demonstrates access to that inbox at registration time. This is registration verification, not a code on every login.

## Delivery decision

Do not assume PHP `mail()` delivers automatically. On Ubuntu it needs a configured sendmail-compatible mail service. First inspect the backend VM for its mail transport and configuration. A return value of true means accepted for delivery, not necessarily delivered.

`backend/config/mail.example.php` supports:

- `transport => 'mail'`: use PHP's built-in mail function with an already configured mail service.
- `transport => 'smtp'`: use PHPMailer with an authenticated provider. The Composer dependency already installed on the Mac can support this option. Gmail is optional, not a requirement of verification codes.

An authorized sender address is required with either option. Keep real mail credentials out of Git, browser JavaScript, screenshots, and chat. Copy the example to `/var/www/private/mail.php` and fill in the selected transport's settings privately. Keep it readable by Apache and restricted to administrators and its service group.

With SMTP, install the locked Composer dependencies and place their autoloader at `/var/www/private/vendor/autoload.php`. The PHP runtime must support the versions in `backend/composer.lock`; do not copy a Mac PHP binary to Ubuntu. Native mail does not load PHPMailer.

## VM deployment checklist

Keep the pre-change VM snapshots. Start and verify the current VM IPs before deployment. Shiv's last addresses were frontend `192.168.64.3`, backend `192.168.64.2`, and database `192.168.64.4`; the reference proxy template uses Jonathan's original network and must be adapted locally.

1. On the database, select `begginer_botany` and review/run `backend/sql/001_email_verification.sql` as an administrator. Ensure the application's database user can select, insert, update, and delete rows in `email_verification_limits`. The existing `users` columns are sufficient.
2. On the backend, deploy `registerBACK.php`, `loginBACK.php`, `emailVerification.php`, `verifyEmail.php`, and `resendVerification.php` to the existing application directory. Retain the private connection file at `/var/www/private/connection.php`. Configure the private mail transport before trying registration.
3. On the frontend, deploy the changed registration and login HTML/JavaScript and the new verification HTML/JavaScript to their corresponding `html` and `js` directories.
4. Add the two routes from `backend/proxy.txt` to the active frontend Apache configuration: `/api/verify-email` and `/api/resend-verification`. Target this installation's backend IP. Keep the existing routes. Run Apache's configuration test before reloading.
5. Check backend PHP syntax and test the browser flow below. Do not overwrite unrelated deployed files or publish the branch without review.

The helper uses secure cookies when HTTPS is active or `BOTANY_SECURE_COOKIES=1`. Production should use HTTPS. During local HTTP VM testing, forcing secure cookies would prevent the browser from sending the registration session.

## Sessions and limits

Drafts are held in server-side PHP sessions. Closing the session or switching browsers can lose the draft. For multiple backend servers, use a shared session store or session affinity; ordinary local session files do not follow users between servers. Configure session storage and cleanup to protect draft data.

Sending is limited to once per minute and five times per hour per session. A persistent database limit allows 30 registration/verification/resend requests per source address per hour. Behind the supplied reverse proxy, the backend sees the frontend address, so this budget can be shared by all clients. It intentionally does not trust an arbitrary forwarded header. Production requires a trusted proxy configuration and appropriately sized limits. Abandoned drafts expire logically after 10 minutes; PHP's session garbage collector handles file cleanup separately.

## Validation

Run from the repository root:

```sh
php backend/tests/email_verification_test.php
```

The tests use an in-memory SQLite database to check real account insertion, duplicate handling, leading-zero codes, wrong/expired/exhausted codes, resend behavior, and configuration validation. SQLite testing does not establish MySQL named-lock behavior, real mail delivery, or Apache/HTTP session integration.

Before calling the feature complete, test on the VMs:

1. Register a fresh test email you control. Confirm no new `users` row exists yet and that the inbox receives a code.
2. Enter a wrong six-digit code. Confirm it fails and no account exists.
3. Enter the received code. Confirm exactly one account appears and the existing login flow works.
4. Repeat a consumed code; confirm no second account is created.
5. Check expiry and five wrong guesses require restarting registration.
6. Check resend cooldown, replacement of the old code, and no reset of failed guesses.
7. Confirm duplicate username/email rejection and existing-account login still work.
8. Check provider failure returns a generic error without creating an account or exposing a code or credential.

Real inbox delivery and VM integration remain untested until the chosen sender/transport is configured.
