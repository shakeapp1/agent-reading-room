#!/bin/sh
# Imports from a tiny archive that speaks OAI-PMH and IIIF, and compares with what is expected. Needs php and python3.
set -eu
cd "$(dirname "$0")/.."
python3 tests/fixtures.py 8098 &
server=$!
trap 'kill $server' EXIT
sleep 1
at=http://127.0.0.1:8098
{
    php standalone/import.php oai $at/oai
    php standalone/import.php oai $at/oai --limit=1
    php standalone/import.php oai $at/busy
    php standalone/import.php oai $at/oai --limit=2 "--manifest=$at/iiif/scans-{id}.json"
    php standalone/import.php iiif $at/iiif/top.json
} > "${TMPDIR:-/tmp}/imported.csv"
diff tests/imported.csv "${TMPDIR:-/tmp}/imported.csv"
! php standalone/import.php oai $at/oai --prefix=wrong > /dev/null 2>&1
! php standalone/import.php iiif $at/missing > /dev/null 2>&1
echo "ok      imports"
