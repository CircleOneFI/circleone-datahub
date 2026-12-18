#!/usr/bin/env bash
# DataHub API smoke test: auth + products of one municipality.
# Usage: scripts/smoke-test.sh [cityCode]   (default 783 = Säkylä)
set -euo pipefail

cd "$(dirname "$0")/.."
set -a; . ./.env.dev; set +a

CITY_CODE="${1:-783}"
ENDPOINT="https://api.businessfinland.fi/traveldatahub"

query() {
  curl -sS --fail-with-body -X POST "$ENDPOINT" \
    -H 'Content-Type: application/json' \
    -H "ocp-apim-subscription-key: $DATAHUB_PRIMARY_KEY" \
    -d "$1"
}

echo "1) Auth check"
query '{"query":"query { product(limit: 1) { id } }"}' >/dev/null && echo "   OK"

echo "2) Municipality $CITY_CODE"
query "{\"query\":\"query { city(where: {cityCode: {_eq: \\\"$CITY_CODE\\\"}}) { city cityCode } }\"}"
echo

echo "3) Products in municipality $CITY_CODE"
query "{\"query\":\"query { product(where: {postalAddresses: {postalArea: {cityCode: {_eq: \\\"$CITY_CODE\\\"}}}}) { id type updatedAt postalAddresses { postalCode city } productInformations { language name } } }\"}" \
  | python3 -I -c '
import json, sys
d = json.load(sys.stdin)
if "errors" in d:
    sys.exit(d["errors"])
products = d["data"]["product"]
print(f"   {len(products)} products")
for p in products:
    names = {i["language"]: i["name"] for i in p["productInformations"]}
    name = names.get("fi") or names.get("en") or next(iter(names.values()), "-")
    addr = ", ".join(a["postalCode"] + " " + a["city"] for a in p["postalAddresses"])
    print("   %-14s %-47s %-20s %s" % (p["type"], name[:45], addr, p["updatedAt"][:10]))
'
