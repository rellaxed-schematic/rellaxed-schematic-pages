# Troubleshooting

## Anti-bot protection blocks the runner's IP

Hosting protection such as Imunify360 (common on cPanel) temporarily or permanently blocks an IP address that sends many requests or has failed logins. CI deployment then fails, while the site works normally from other addresses.

**How to recognize it**

- **FTP:** the TCP connection to port 21 opens, but the server **does not send the `220` greeting**; lftp waits until it times out (`net:timeout 30`, two retries) and the `deploy` job fails at the FTP server certificate step (`ftp-ca: ... nije vratio sertifikat` - did not return a certificate) or at the FTPS deployment step. From another address (e.g. your own computer) the same server immediately responds with `220`.
- **HTTP:** instead of the site, a "One moment, please... request is being verified" page (code 200). `deploycheck` prints **BLOKIRANO** (blocked) and ends with exit 2; in CI this is a warning, not a job failure.

Check from the runner (or any machine):

```sh
timeout 15 openssl s_client -starttls ftp -connect <server>:21 </dev/null   # blocked: no response
```

**What to do**

1. Do not repeat the deployment and the `--full` check in a row - that extends the block.
2. Deploy manually from another address: package (artifact or `package.php`) + File Manager or an FTP client ([Deployment](DEPLOYMENT.md#manual-deployment)).
3. Ask your hosting provider to whitelist the runner's IP address or to check why it was blocked.
4. After unblocking, run the job again (*Re-run*) or with the next push.

## DNS cache after an address change

After moving the domain to another server, the local or runner's DNS cache keeps returning the old address for some time (the old TTL), so the check "does not see" the new version.

- The Gitea workflow template works around this: it takes the address directly from the authoritative DNS servers (`DNS_SERVERS`, `dig @ns...`) and passes it as `--resolve`.
- Manually: `dig +short A <host> @ns1.example.net`, then `deploycheck ... --resolve=<IP>` or `curl --resolve <host>:443:<IP> https://<host>/`.

## 530 Login incorrect

The FTP server rejects the login.

- Check `FTP_USER` and `FTP_PASS` in the **repository** Secrets (not the organization's). Additional FTP accounts on cPanel have the form `user@domain`.
- The password was changed on the hosting, but not in Secrets.
- Several failed logins in a row can lead to an IP block (see above) - after fixing, do not retry several times in a row.

## Certificate: hostname mismatch

`ftp-ca: lanac za <host> se ne proverava do sistemskog korena (ili ime ne odgovara sertifikatu)` (the chain for `<host>` does not verify up to the system root, or the name does not match the certificate).

- `FTP_HOST` must be **the name that is on the FTP server's certificate** (e.g. `cpNN.example-hosting.net`), not `ftp.<domain>` or another alias of the server.
- The name on the certificate: `echo QUIT | openssl s_client -starttls ftp -connect <server>:21 2>/dev/null | openssl x509 -noout -subject -ext subjectAltName`.
- Name verification is never disabled.

## PHP version (MultiPHP)

- Symptoms: 500, a blank page or a syntax error after deployment; the site worked before that.
- cPanel -> *MultiPHP Manager*: the domain must have PHP 8.1+. CloudLinux stores the choice outside `.htaccess`, so deployment does not change it, but check it after every manual deployment.
- PHP errors: `private/var/log/php-error.log`; core errors: `private/var/log/error.log`.

## The form does not send

- The visitor sees "Your message could not be sent..." (503): there is no `config.local.php` or `mail_transport` is not set; or SMTP does not work - message in `private/var/log/error.log`.
- TLS to the mail server does not work: `smtp_host` `localhost`, port `25`, `smtp_secure` empty.
- "The form has expired": the page has been open for more than 2 h; submit again.
- Details: [Forms and email](FORMS.md).

## /blog/ or /feed.xml returns 404

The language has no blog yet: no published (visible) article and `blog.enabled` is not `true`. A scheduled article does not count until its date. See [Blog](BLOG.md#the-blog-exists-only-with-articles).

## sitecheck: errors and warnings

An error fails CI and deployment does not run; a warning is only informational. List: [Tools](TOOLS.md#sitecheck). Messages are in Serbian; the most common:

| Message | Meaning and fix |
|---|---|
| `unknown field ...`, `unknown status ...`, `must be a date YYYY-MM-DD` | front matter error - fix the field name or value ([Content](CONTENT.md#front-matter)) |
| `slika bez alt-a` (image without alt) / `slika ne postoji` (image does not exist) | add a description `![description](...)` / check the file name and path (uppercase and lowercase letters differ) |
| `broj H1 je N (mora tačno 1)` (number of H1 is N, must be exactly 1) | the page must have exactly one `#` heading (or a hero with `#`) |
| `interni link ka 404` (internal link to 404) | a link to a page that does not exist or is a draft on the server |
| `sadrži {{TODO` (contains {{TODO) | finish the text or set the page back to `draft` |
| warning `<title> ima N znakova` (`<title>` has N characters) | title longer than 60 characters; shorten `title` if possible |
| warning `link postoji samo dok su nacrti vidljivi` (link exists only while drafts are visible) | usually a link to a tag page whose only article is still scheduled; disappears when the article is published |
| warning `nije podešen ni base_url ni canonical_host` (neither base_url nor canonical_host is set) | set `canonical_host` in `site/config.php`, so absolute URLs do not depend on the request's `Host` header |

## Warning about ambiguous Unicode characters

When viewing a file, GitHub or Gitea may show a warning "This file contains ambiguous Unicode characters". It is harmless: the text contains typographic quotes, dashes or apostrophes (e.g. U+201E, U+201D, U+2013, U+2019) that look like ASCII characters. Nothing needs to be fixed; new text can use plain characters (`"`, `-`, `'`).

## Old version on the server

- Actions -> the latest run: whether `deploy` ran at all (`DEPLOY_ENABLED`) and whether it passed.
- The core uses no CDN; reload the page bypassing the browser cache (Ctrl+F5). The core cache invalidates itself (the key contains the file modification time and the code version).
- Manual deployment: check that `private/` and `assets/` were really replaced.
