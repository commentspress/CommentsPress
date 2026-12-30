#!/usr/bin/env bash
# Upload a release to the public demo over encrypted FTP. Needs python3, curl and openssl.
#
#   FTP_SERVER= FTP_USER= FTP_PASSWORD= DEMO_URL= scripts/demo/deploy.sh <folder>
#
# A release holds no config/db.php or config/connections.php, so the site's own stay.
# Files that a newer release no longer has stay on the server too.
set -euo pipefail

dir=${1:?folder to upload}
: "${FTP_SERVER:?}" "${FTP_USER:?}" "${FTP_PASSWORD:?}" "${DEMO_URL:?}"
[ -f "$dir/index.php" ] || { echo "$dir does not hold a release" >&2; exit 1; }

work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
system_ca=/etc/ssl/certs/ca-certificates.crt

# The server leaves out its intermediate certificates, so fetch them and check
# the chain ends at a root this machine already trusts.
issuer() { openssl x509 -in "$1" -noout -ext authorityInfoAccess 2>/dev/null | grep -oE 'http://[^ ]+' | head -1 || true; }
openssl s_client -connect "$FTP_SERVER:21" -starttls ftp </dev/null 2>/dev/null | openssl x509 > "$work/server.pem"
: > "$work/chain.pem"
next=$work/server.pem
for i in 1 2 3; do
  openssl verify -CAfile "$system_ca" -untrusted "$work/chain.pem" "$work/server.pem" >/dev/null 2>&1 && break
  url=$(issuer "$next")
  [ -n "$url" ] || break
  curl -fsSL "$url" -o "$work/$i.der"
  openssl x509 -inform der -in "$work/$i.der" -out "$work/$i.pem"
  cat "$work/$i.pem" >> "$work/chain.pem"
  next=$work/$i.pem
done
openssl verify -CAfile "$system_ca" -untrusted "$work/chain.pem" -verify_hostname "$FTP_SERVER" "$work/server.pem"
cat "$system_ca" "$work/chain.pem" > "$work/ca.pem"

python3 "$(dirname "$0")/upload.py" "$dir" "$work/ca.pem"

# New files can need new columns, so bring the database along straight away.
curl -fsS --retry 3 "${DEMO_URL%/}/install/upgrade.php"
echo
curl -fsS -o /dev/null -w "$DEMO_URL answers %{http_code}\n" "$DEMO_URL"
