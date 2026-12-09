# Security policy

## Reporting a vulnerability

Please report security vulnerabilities privately by email to **office@rellaxed.com**. Do not open a public issue, pull request or discussion for a security problem.

Include, if you can:

- the affected file or feature and the version (commit) you tested;
- steps to reproduce or a proof of concept;
- the impact you expect.

We will confirm receipt, investigate, and let you know when a fix is available. Please give us a reasonable time to release a fix before you disclose the issue publicly.

## Scope

The core (`app/`, `public/`, `tools/`, `deploy/`) and the starters. Content written by site authors (Markdown may contain raw HTML) and settings in `site/config.php` are trusted input by design.
