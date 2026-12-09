#!/usr/bin/env bash
# Pravi CA fajl za FTPS kad server ne šalje međusertifikate (cPanel FTP šalje samo svoj sertifikat).
#   deploy/ftp-ca.sh <ftp-host> <izlazni-ca.pem>
#
# 1. Uzima sertifikat servera (STARTTLS na portu 21, bez prijave).
# 2. Prati AIA „CA Issuers” adrese (najviše 4 koraka) i preuzima međusertifikate.
# 3. Proverava ceo lanac do korena iz sistemskog spiska poverenja I ime hosta. Tek ako to prođe, upisuje
#    sistemski spisak + proverene međusertifikate u izlazni fajl. Inače izlazi sa greškom.
# Provera sertifikata u FTP klijentu ostaje uključena; preuzeti međusertifikati ne mogu da zamene koren.

set -euo pipefail

host="${1:?upotreba: deploy/ftp-ca.sh <ftp-host> <izlaz.pem>}"
out="${2:?upotreba: deploy/ftp-ca.sh <ftp-host> <izlaz.pem>}"
sys="${SYSTEM_CA:-}"
for f in /etc/ssl/certs/ca-certificates.crt /etc/ca-certificates/extracted/tls-ca-bundle.pem /etc/pki/tls/certs/ca-bundle.crt; do
  [ -z "$sys" ] && [ -f "$f" ] && sys="$f"
done
[ -n "$sys" ] || { echo "ftp-ca: nema sistemskog spiska CA sertifikata" >&2; exit 1; }

work="$(mktemp -d "${TMPDIR:-/tmp}/sitecore-ftpca-XXXXXXXX")"
# Briše se samo ovaj privremeni folder: realpath mora biti direktno pod temp-om, sa prefiksom sitecore-.
safe_rm_tmp() { local t r; t="$(realpath "${TMPDIR:-/tmp}")"; r="$(realpath -e "$1" 2>/dev/null)" || return 0
  case "$r" in "$t"/sitecore-*) [ "$(dirname "$r")" = "$t" ] && [ ! -L "$1" ] && rm -rf -- "$r" ;; *) echo "safe_rm_tmp: odbijeno (nije pod temp-om): $1" >&2 ;; esac; }
trap 'safe_rm_tmp "$work"' EXIT

echo QUIT | timeout 30 openssl s_client -starttls ftp -connect "$host:21" -servername "$host" -showcerts </dev/null 2>/dev/null \
  | awk '/-----BEGIN CERTIFICATE-----/{n++} n{print > ("'"$work"'/srv-" n ".pem")} /-----END CERTIFICATE-----/{}' || true
[ -f "$work/srv-1.pem" ] || { echo "ftp-ca: $host:21 nije vratio sertifikat (STARTTLS)" >&2; exit 1; }
leaf="$work/srv-1.pem"
chain="$work/chain.pem"
: > "$chain"
for f in "$work"/srv-*.pem; do [ "$f" != "$leaf" ] && cat "$f" >> "$chain"; done

verify() { openssl verify -CAfile "$sys" -untrusted "$chain" -verify_hostname "$host" "$leaf" >/dev/null 2>&1; }

cur="$leaf"
for _ in 1 2 3 4; do
  verify && break
  url="$(openssl x509 -in "$cur" -noout -ext authorityInfoAccess 2>/dev/null | sed -n 's/.*CA Issuers - URI:\([^ ,]*\).*/\1/p' | head -1)"
  [ -n "$url" ] || break
  next="$work/aia-$RANDOM.pem"
  curl -fsS --max-time 20 "$url" -o "$next.raw"
  openssl x509 -inform DER -in "$next.raw" -out "$next" 2>/dev/null || openssl x509 -in "$next.raw" -out "$next"
  echo "ftp-ca: međusertifikat $(openssl x509 -in "$next" -noout -subject) ($url)"
  cat "$next" >> "$chain"
  cur="$next"
done

if ! verify; then
  echo "ftp-ca: lanac za $host se ne proverava do sistemskog korena (ili ime ne odgovara sertifikatu)" >&2
  openssl verify -CAfile "$sys" -untrusted "$chain" -verify_hostname "$host" "$leaf" >&2 || true
  exit 1
fi
cat "$sys" "$chain" > "$out"
echo "ftp-ca: OK – $(openssl x509 -in "$leaf" -noout -subject), važi do $(openssl x509 -in "$leaf" -noout -enddate | cut -d= -f2)"
