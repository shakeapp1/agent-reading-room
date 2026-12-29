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

# The files that say where each line is.
work=$(mktemp -d)
mkdir -p "$work/scans/lines"
php standalone/import.php iiif $at/iiif/v3.json "--layouts=$work/scans/lines" > "$work/iiif.csv"
printf 'id,title,file,layout\n1,Page,1.png,1.xml\n2,Page,2.png,\n' > "$work/list.csv"
cp tests/layouts/page.xml "$work/scans/1.xml"
php standalone/import.php text "$work/list.csv" "--files=$work/scans" > "$work/filled.csv"
python3 - "$work" <<'PY'
import csv, pathlib, sys
work = pathlib.Path(sys.argv[1])
one, two = csv.DictReader((work / "iiif.csv").open(encoding="utf-8"))
assert one["text"].startswith("דבר,\nהועידה") and (work / "scans" / one["layout"]).read_bytes() == pathlib.Path("tests/layouts/alto.xml").read_bytes(), one
assert two["text"] == two["layout"] == "", two
one, two = csv.DictReader((work / "filled.csv").open(encoding="utf-8"))
assert one["text"] == "Born 3Mareh\nEmil Novah" and two["text"] == "", (one, two)
PY
echo "ok      imports of lines and places"
