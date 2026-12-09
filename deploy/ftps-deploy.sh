#!/usr/bin/env bash
# Objava raspakovanog paketa (tools/package.php) preko FTPS-a (eksplicitni TLS, port 21), lftp.
#   deploy/ftps-deploy.sh <folder-sa-raspakovanim-paketom>
#
# Okruženje: FTP_HOST, FTP_USER, FTP_PASS (tajne), FTP_ROOT (podrazumevano „/” = koren FTP naloga, koji je
# docroot domena), FTP_CA (CA fajl iz deploy/ftp-ca.sh; provera sertifikata i imena je uvek uključena).
# FTP_URL (samo za lokalnu probu, npr. file:///tmp/x) zamenjuje ftp://FTP_HOST i prijavu.
#
# Redosled: private/ (mirror sa brisanjem zastarelog, osim private/var/), assets/ (isto), pa fajlovi iz
# korena paketa (index.php poslednji). Nikad se ne diraju: config.local.php, .well-known/, folderi van koda
# (external_dirs), private/var/ ni bilo šta drugo u korenu što nije iz paketa.
# Van korena FTP naloga se nikad ne piše: FTP_ROOT sa „..” ili relativan, simbolička veza ili folder van
# assets/, private/ u paketu → prekid (izlaz 3) pre bilo kakve veze sa serverom.
# Ako FTP_ROOT nije „/”: pre bilo kakve izmene proverava da u tom folderu postoje naš index.php
# (sa SITE_CORE) i private/; inače staje bez izmena.

set -euo pipefail

src="${1:?upotreba: deploy/ftps-deploy.sh <folder-paketa>}"
src="$(cd "$src" && pwd)"
root="${FTP_ROOT:-/}"
[ -n "$root" ] || root="/"
for need in index.php private/app/bootstrap.php assets MANIFEST.txt; do
  [ -e "$src/$need" ] || { echo "ftps-deploy: $src nije raspakovan paket (nema $need)" >&2; exit 1; }
done
if [ -e "$src/config.local.php" ] || [ -e "$src/private/var" ]; then
  echo "ftps-deploy: paket sadrži config.local.php ili private/var/ – prekid" >&2
  exit 1
fi
if ! grep -q "define('SITE_CORE'" "$src/index.php"; then
  echo "ftps-deploy: index.php iz paketa nije naš (nema SITE_CORE)" >&2
  exit 1
fi

# Ništa se ne piše van korena FTP naloga: FTP_ROOT je „/” ili apsolutna putanja ispod njega bez „..”,
# a paket ima samo fajlove u korenu i foldere assets/ i private/, bez simboličkih veza i „..” u imenima.
case "$root" in
  /|/[A-Za-z0-9._-]*) ;;
  *) echo "ftps-deploy: FTP_ROOT mora biti „/” ili apsolutna putanja ispod korena FTP naloga – prekid" >&2; exit 3 ;;
esac
if printf '%s' "$root" | grep -qE '(^|/)\.\.(/|$)|//|[^A-Za-z0-9._/-]'; then
  echo "ftps-deploy: FTP_ROOT izlazi iz korena FTP naloga ili ima nedozvoljene znakove – prekid" >&2
  exit 3
fi
bad="$(cd "$src" && find . -mindepth 1 \( -type l -o -name '..*' -o -name '*..' \) -print -quit)"
bad="${bad:-$(cd "$src" && find . -mindepth 1 -maxdepth 1 -type d ! -name assets ! -name private -print -quit)}"
if [ -n "$bad" ]; then
  echo "ftps-deploy: paket ima nedozvoljenu stavku ($bad: simbolička veza, „..” ili folder van assets/, private/) – prekid" >&2
  exit 3
fi

if [ -n "${FTP_URL:-}" ]; then
  open_cmd="open \"$FTP_URL\""
else
  : "${FTP_HOST:?FTP_HOST nije zadat}" "${FTP_USER:?FTP_USER nije zadat}" "${FTP_PASS:?FTP_PASS nije zadat}" "${FTP_CA:?FTP_CA nije zadat}"
  export LFTP_PASSWORD="$FTP_PASS"
  open_cmd="open --env-password -u \"$FTP_USER\" \"ftp://$FTP_HOST\""
fi
settings='set cmd:fail-exit yes; set cmd:interactive no; set xfer:clobber on; set xfer:make-backup off; set net:max-retries 2; set net:reconnect-interval-base 5; set net:timeout 30;'
settings+=' set ftp:ssl-force yes; set ftp:ssl-protect-data yes; set ftp:ssl-protect-list yes; set ftp:passive-mode yes;'
settings+=" set ssl:verify-certificate yes; set ssl:check-hostname yes; set ssl:ca-file \"${FTP_CA:-/dev/null}\";"

work="$(mktemp -d "${TMPDIR:-/tmp}/sitecore-ftps-XXXXXXXX")"
# Briše se samo ovaj privremeni folder: realpath mora biti direktno pod temp-om, sa prefiksom sitecore-.
safe_rm_tmp() { local t r; t="$(realpath "${TMPDIR:-/tmp}")"; r="$(realpath -e "$1" 2>/dev/null)" || return 0
  case "$r" in "$t"/sitecore-*) [ "$(dirname "$r")" = "$t" ] && [ ! -L "$1" ] && rm -rf -- "$r" ;; *) echo "safe_rm_tmp: odbijeno (nije pod temp-om): $1" >&2 ;; esac; }
trap 'safe_rm_tmp "$work"' EXIT

# Zaštita od pogrešnog foldera (FTP nalog sa širim korenom).
if [ "$root" != "/" ]; then
  echo "ftps-deploy: provera foldera $root"
  if ! lftp -c "$settings $open_cmd; cd \"$root\"; cls -1d private/app; get index.php -o \"$work/remote-index.php\"" >/dev/null 2>"$work/check.err" \
     || ! grep -q "define('SITE_CORE'" "$work/remote-index.php" 2>/dev/null; then
    echo "ftps-deploy: u $root nema našeg index.php i private/ – ništa nije menjano" >&2
    sed 's/^/  /' "$work/check.err" >&2 || true
    exit 2
  fi
fi

# Fajlovi iz korena paketa, index.php poslednji.
puts=""
while IFS= read -r -d '' f; do
  name="$(basename "$f")"
  [ "$name" = "index.php" ] && continue
  puts+=" put \"$f\" -o \"$name\";"
done < <(find "$src" -maxdepth 1 -type f -print0 | sort -z)
puts+=" put \"$src/index.php\" -o index.php;"

echo "ftps-deploy: objava u $root"
lftp -c "$settings $open_cmd; cd \"$root\";
  mirror -R --delete --no-perms --parallel=3 --exclude '^var/' \"$src/private\" private;
  mirror -R --delete --no-perms --parallel=3 \"$src/assets\" assets;
  $puts"
echo "ftps-deploy: gotovo"
