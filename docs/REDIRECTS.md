# Redirects

## site/redirects.txt

One rule per line: `from to [code]`. `#` starts a comment. They are processed by the router before content ([Architecture](ARCHITECTURE.md#request-flow)). Code: `app/lib/Redirects.php`.

| Part | Meaning |
|---|---|
| `from` | exact path (`/old/`); `*` is a wildcard (`/wp-admin*`, `*/feed/`); a query with an exact value (`/?p=15`) or any value (`/?p=*`) |
| `to` | a path or a full URL; `-` only with 410 |
| `code` | `301` (default), `302`, `307`, `308`, `410` |

**The first matching rule wins**, so narrower rules go before broader ones.

```
# old URLs
/privacy-policy/            /privacy/
/?p=15                      /some-article/
*/feed/                     /feed.xml

# WordPress - permanently gone
/wp-admin*                  -      410
/wp-login.php               -      410
/xmlrpc.php                 -      410
/wp-content/*               -      410
/?p=*                       -      410
```

An invalid line (unknown code, `-` without 410...) is an error with the line number; `sitecheck` reports it, and it also reports a rule whose target does not exist (error) or is a draft (warning).

## 301 or 410

- **301:** the content exists at a new URL. Search engines transfer the ranking to the new URL.
- **410:** the content was intentionally removed and will not come back (old WordPress admin paths, deleted pages). Common for sites migrated from WordPress: `/wp-admin*`, `/wp-login.php`, `/wp-json*`, `/xmlrpc.php`, `/wp-content/*`, `/wp-includes/*`, `/wp-cron.php`, `/?p=*` and `/?page_id=*` without a known target.
- 302/307 only for temporary situations; 308 preserves the method (POST).

A single old URL of one page can also go into the page's front matter: `aliases: [/old/]` (always 301, see [Content](CONTENT.md#url-and-aliases)).

## Automatic redirects (no rules)

- `/about` -> `/about/` (trailing slash), uppercase letters and double slashes -> one form.
- `www.` and `http://` -> `https://canonical_host` (a single hop).
- `/blog/page/1/` -> `/blog/`.
- Old WordPress dated URLs `/YYYY/MM/DD/<slug>/` -> the current URL of the visible article with that slug (one hop); without such an article, 404. A rule in `site/redirects.txt` takes precedence.

## Checking old URLs: urlcheck

Before and after switching from the old site, check that no old URL leads to a 404:

```sh
php engine/tools/urlcheck.php --tsv migration/urls.tsv --out migration/url-check.md
```

- Input: `migration/urls.tsv` (the list of the old site's URLs; created by `go run ./urls -site https://...` from `engine/tools/go/`, see [Tools](TOOLS.md#go-tools-migration-only)).
- Every URL goes through the router (no network). Allowed: 200, 301 -> 200 in **a single** hop, or an intentional 410. Everything else is in the report.
- After deployment: `deploycheck --full` also checks the redirect rules on the live site; two weeks after the switch, review the 404s in the hosting log and extend `site/redirects.txt`.
