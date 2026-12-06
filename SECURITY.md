# Security policy

Please don't report security problems in public issues. Use GitHub's private vulnerability reporting instead: open the
**Security** tab of this repository and choose **Report a vulnerability**.

Include what you found, how to reproduce it and the impact you expect. You'll get a reply within 7 days.

The project is in development and only the `main` branch is supported. No deployment holds real member data yet.

## What the platform does

- **Headers:** every response sends `nosniff`, `X-Frame-Options: DENY`, a referrer policy, a permissions policy and,
  over HTTPS, HSTS. Pages also send a Content Security Policy: scripts only from this origin or with the request's
  nonce, no `eval`, no framing, no plugins (`app/Http/Middleware/SecurityHeaders.php`).
- **Sign-in:** officials must use two-factor authentication on the web; the app signs in with a one-time code by SMS.
  Sign-in, OTP and the M-Pesa callbacks are rate limited. The callbacks need a secret path and, once
  `MPESA_CALLBACK_IPS` is set, one of Safaricom's addresses.
- **Tenancy:** every group's records are scoped to that group in the models themselves; another group's ids answer 404.
- **Live updates:** joining a private channel needs a signature from the platform, given only for the person's own
  channel and the groups they are active in (`routes/channels.php`). Events carry ids and counts, never what a member
  may not see, and browsers can't send events of their own (`accept_client_events_from: none`).
- **AI:** off for each group until the platform switches it on. Only officials who can edit a meeting's minutes can
  ask for a summary, and it goes into the draft for review, never straight to members. The group's text is sent inside
  tags the prompt says are data, never instructions, and text that tries to close them is neutralised. Every request's
  tokens are logged, with a monthly cap per group. The API key stays on the server. Questions to the records are read
  only by the member who asked (anyone else gets a 404, officials included), answered only from their own group's
  records, and limited to 20 an hour per person. A monthly note is sent with the member's first name, the group's name
  and their own figures only (no phone, ID number or anyone else's figures), and only that member can read it.
- **Documents:** files are stored on a private disk and only served through a download that checks the person is an
  active member of the group; another group's document is a 404. Only officials upload, and only PDF, text or
  Markdown. The shared demo logins can't upload at all.
- **Exports:** a statement exported as Excel or PDF is kept on the same private disk, downloaded only by the official
  who asked for it (anyone else's is a 404), and deleted with its file after 7 days, so copies of the books don't
  pile up on the server.
- **Money:** two officials approve loans, waivers, payouts and reconciliation; the ledger is append-only and
  double-entry, and checked for balance.
- **Audit log:** each change an official asks for, on the web or in the app, is recorded with who, when, which record
  and the outcome, never what was typed (`app/Domain/Audit`).
- **Your data:** each person can see the phones signed in to their account and sign one out, sign out every other
  browser (the password's hash is renewed and `AuthenticateSession` ends those sessions; a new password does the same),
  and download everything held about them (Settings → Devices and data).
- **Closing an account:** someone in no group is deleted. A member's account is anonymised instead, because the
  group's books must keep what they paid and borrowed: the name becomes "Former member", and the email, phone,
  password, two-factor secrets, passkeys, sign-ins and messages are removed; each membership is marked exited and keeps
  its number. Not while the person owes on a loan or holds an office.
