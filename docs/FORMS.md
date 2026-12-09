# Forms and email

The contact form is the `form` block ([Content](CONTENT.md#form---contact-form)) on any page, including the `landing` template. It works without JavaScript. Code: `app/lib/Forms.php`, `app/lib/Mailer.php`, template `app/templates/blocks/form.php`.

## Fields

One field per line, after the block's intro:

```
- Label* | type | name [| half|full] [| option / option / ...]
```

| Part | Meaning |
|---|---|
| `Label` | text above the field; `*` at the end = required |
| `type` | `text` (up to 200 characters), `email` (254), `tel` (40), `textarea` (5000), `select` (200) |
| `name` | field name (`a-z`, `0-9`, `_`); goes into the message |
| `half` / `full` | half or full width (default full) |
| options | only for `select` |

- A field of type `email` becomes the message's **Reply-To**.
- Fields whose name contains `name` provide the name in the message subject (`strings.form_subject`, default `[{site}] Inquiry: {name}`).

### select

```
- Project Type | select | project_type | half | Design / Development / Support / Other
```

At least two options, separated by ` / `. The first, empty list item is the label. A value outside the list is rejected (`form_select`), and the selected value is kept after an error.

## Flow

1. POST to the same URL.
2. Field errors -> the same page, code **422**, entered data is kept, message next to the field.
3. Success -> **303** to `?sent=1` (PRG) with the `form_sent` message.
4. Spam -> looks like success, but nothing is sent.
5. Sending not configured or failed -> code **503**, the `form_failed` message with the contact address; the error goes to `var/log/error.log`.

The page with the form has `Cache-Control: no-store`. Below the form there is a note with a link to `privacy_url`. The hidden source field (the block's `source=` option, otherwise the page path) and the `?ref=` parameter from the URL (e.g. `/contact/?ref=newsletter`) go into the message.

## Recipients

`contact_email` in `site/config.php` (or env `CONTACT_EMAIL`):

```php
'contact_email' => 'office@example.com',
'contact_email' => ['info@example.com', 'projects@example.com'],   // multiple recipients
'contact_email' => 'info@example.com, projects@example.com',       // list (comma or ;)
```

Every address is checked; control characters or an invalid address stop sending (header protection), duplicates are removed.

## Message

- **To:** `contact_email`
- **From:** `mail_from` - the same account as SMTP (because of SPF/DKIM); if empty, `smtp_user`, then `contact_email`.
- **Reply-To:** the sender's address from the `email` field.
- **Subject:** `strings.form_subject`.
- **Body:** plain text with all fields, the page, the source and `ref`.

## Spam protection (no external services)

- Hidden trap field (honeypot, name `website`).
- Signed timestamp (HMAC with `form_secret`; if not set, `var/form-secret` is created once): faster than 3 s is rejected, older than 2 h requires resubmission (`form_expired`). The signature is bound to the page (also CSRF protection).
- At most 5 submissions per IP per hour (`var/forms/` stores only a salted hash of the IP address and the time; entries older than 1 h are deleted). Behind a reverse proxy, set `TRUSTED_PROXIES` so the real client IP is used ([Architecture](ARCHITECTURE.md#client-ip-behind-a-trusted-proxy)).
- At most 2 links in a message (`form_links`), length limits, email address validation, a newline in a single-line field = spam.
- **Form data is not stored on the server and not logged.**

## MAIL_TRANSPORT

| Value | Behavior |
|---|---|
| `smtp` | PHPMailer via `smtp_host`:`smtp_port`, `smtp_secure` (`tls`, `ssl` or empty), `smtp_user`/`smtp_pass` |
| `mail` | PHP `mail()` (the server's sendmail) |
| `file` | `.eml` files in `var/mail/` - for development and tests |
| empty | not configured: the visitor gets `form_failed` (503), error in the log |

Local test: `MAIL_TRANSPORT=file php engine/tools/serve.php` -> messages in `var/mail/`.

## Keys in config.local.php

Secrets are never written to the repo. On hosting without env they go into `config.local.php` next to `index.php` (permissions 600); the starters include `config.local.php.example`:

| Key | Env | Meaning |
|---|---|---|
| `mail_transport` | `MAIL_TRANSPORT` | `smtp` \| `mail` \| `file` |
| `smtp_host` | `SMTP_HOST` | e.g. `mail.example.com` |
| `smtp_port` | `SMTP_PORT` | default `587` |
| `smtp_secure` | `SMTP_SECURE` | default `tls` |
| `smtp_user` | `SMTP_USER` | SMTP account |
| `smtp_pass` | `SMTP_PASS` | password (only on the server) |
| `mail_from` | `MAIL_FROM` | the same account as `smtp_user` |
| `form_secret` | `FORM_SECRET` | `openssl rand -hex 32` |
| `announce_to` | `ANNOUNCE_TO` | recipient of article announcements ([Blog](BLOG.md#article-announcement-and-linkedin-text)); default `mail_from` |
| `announce_key` | `ANNOUNCE_KEY` | key of the announcement web address (`announce_path`), at least 32 characters: `openssl rand -hex 32` ([Blog](BLOG.md#web-address-for-an-external-cron-hosting-without-cron)) |

If TLS to the hosting's mail server does not work: `'smtp_host' => 'localhost', 'smtp_port' => '25', 'smtp_secure' => ''`.

Without `config.local.php` the site works, and the form tells the visitor to write directly to the contact address.

## Form texts

All texts are changed in `site/config.php` -> `strings` (or per language in `languages.<lang>.strings`): `form_submit`, `form_sent`, `form_failed`, `form_check`, `form_required`, `form_email`, `form_phone`, `form_select`, `form_links`, `form_too_long`, `form_expired`, `form_privacy`, `form_privacy_link`, `form_subject`.
