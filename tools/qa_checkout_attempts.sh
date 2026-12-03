#!/usr/bin/env bash
set -euo pipefail
BASE="http://127.0.0.1:8080"
COOKIE="$(mktemp)"
trap 'rm -f "$COOKIE"' EXIT
PID="$(cat /tmp/product-id)"
sql() { mysql -h127.0.0.1 -uroot -proot -N codecart -e "$1"; }
# Setting keys are reserved identifiers.
COUNTRY="$(sql "SELECT value FROM oc_setting WHERE \`key\`='config_country_id' LIMIT 1")"
ZONE="$(sql "SELECT value FROM oc_setting WHERE \`key\`='config_zone_id' LIMIT 1")"
sql "UPDATE oc_product SET quantity=5 WHERE product_id=$PID"
email='checkout-attempts@example.test'
req() { curl -fsS -c "$COOKIE" -b "$COOKIE" "$@"; }
for attempt in 1 2; do
  req -X POST -d "product_id=$PID" -d quantity=1 "$BASE/index.php?route=checkout/cart/add" | jq -e '.success' >/dev/null
  req -X POST -d firstname=Repeat -d lastname=Buyer -d "email=$email" -d telephone=+4512345678 \
    -d company= -d 'address_1=Test Street 1' -d address_2= -d city=Kyiv -d postcode=01001 \
    -d "country_id=$COUNTRY" -d "zone_id=$ZONE" -d shipping_address=1 "$BASE/index.php?route=checkout/guest/save" | jq -e 'if type=="array" then length==0 else (has("error")|not) end' >/dev/null
  req "$BASE/index.php?route=checkout/shipping_method" >/dev/null
  req -X POST -d shipping_method=flat.flat -d 'comment=Identical order' "$BASE/index.php?route=checkout/shipping_method/save" | jq -e 'if type=="array" then length==0 else (has("error")|not) end' >/dev/null
  req "$BASE/index.php?route=checkout/payment_method" >/dev/null
  req -X POST -d payment_method=cod -d agree=1 "$BASE/index.php?route=checkout/payment_method/save" | jq -e 'if type=="array" then length==0 else (has("error")|not) end' >/dev/null
  req "$BASE/index.php?route=checkout/confirm" >/tmp/attempt-confirm.html
  test "$(sql "SELECT COUNT(*) FROM oc_order WHERE email='$email'")" = "$attempt"
  req "$BASE/index.php?route=checkout/confirm" >/tmp/attempt-repeat.html
  test "$(sql "SELECT COUNT(*) FROM oc_order WHERE email='$email'")" = "$attempt"
  TOKEN="$(grep -o "codecart_payment_token: '[^']*'" /tmp/attempt-repeat.html | head -1 | cut -d"'" -f2)"
  test -n "$TOKEN"
  req -X POST --data-urlencode "codecart_payment_token=$TOKEN" "$BASE/index.php?route=extension/payment/cod/confirm" | jq -e '.redirect' >/dev/null
  test "$(sql "SELECT COUNT(*) FROM oc_order WHERE email='$email' AND order_status_id>0")" = "$attempt"
  req "$BASE/index.php?route=checkout/success" >/dev/null
done
test "$(sql "SELECT COUNT(DISTINCT order_id) FROM oc_order WHERE email='$email' AND order_status_id>0")" = "2"
test "$(sql "SELECT quantity FROM oc_product WHERE product_id=$PID")" = "3"
sql "UPDATE oc_product SET quantity=1 WHERE product_id=$PID"
echo "PASS: repeated confirms and two identical completed purchases in one session"
