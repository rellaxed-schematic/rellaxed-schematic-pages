<?php
declare(strict_types=1);

// Postavlja git pre-commit hook koji pokreće tools/sitecheck.php (greške blokiraju commit).
//   php tools/install-hooks.php

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';
$root = core_site_root();
$gitDir = trim((string) shell_exec('git -C ' . escapeshellarg($root) . ' rev-parse --git-dir 2>/dev/null'));
if ($gitDir === '') {
    fwrite(STDERR, "nije git repo: $root\n");
    exit(1);
}
if ($gitDir[0] !== '/') {
    $gitDir = "$root/$gitDir";
}
$hook = "$gitDir/hooks/pre-commit";
if (is_file($hook) && !str_contains((string) file_get_contents($hook), 'tools/sitecheck.php')) {
    fwrite(STDERR, "već postoji drugačiji pre-commit hook: $hook (nije menjan)\n");
    exit(1);
}
$script = <<<'SH'
#!/bin/sh
# Postavlja: php tools/install-hooks.php. Preskakanje jednom: git commit --no-verify
cd "$(git rev-parse --show-toplevel)" || exit 1
if ! command -v php >/dev/null 2>&1; then
  echo "pre-commit: php nije instaliran, sitecheck je preskočen" >&2
  exit 0
fi
tools=tools; [ -f engine/tools/sitecheck.php ] && tools=engine/tools
php "$tools/sitecheck.php" -q || {
  echo "pre-commit: sitecheck je našao greške (commit je zaustavljen)" >&2
  exit 1
}
SH;
if (!is_dir(dirname($hook))) {
    mkdir(dirname($hook), 0775, true);
}
file_put_contents($hook, $script . "\n");
chmod($hook, 0755);
echo "postavljeno: $hook\n";
