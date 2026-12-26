#!/usr/bin/env bash
set -euo pipefail

tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT

composer workbench:build
setsid composer workbench:serve &
server=$!
trap 'kill -- -"$server" 2>/dev/null || true; wait "$server" 2>/dev/null || true; rm -rf "$tmp"' EXIT

base=http://127.0.0.1:8000
curl --fail --silent --show-error --retry 10 --retry-connrefused --retry-delay 1 --max-time 10 \
    --cookie-jar "$tmp/cookies" --output "$tmp/login.html" "$base/login"
grep -Fq 'Alex Rivera' "$tmp/login.html"
grep -Fq 'anna@example.test' "$tmp/login.html"

stylesheet=/css/apimediaru/filament-quick-login/quick-login.css
grep -Fq "$stylesheet" "$tmp/login.html"
curl --fail --silent --show-error --max-time 10 "$base$stylesheet" --output "$tmp/quick-login.css"
cmp resources/css/quick-login.css "$tmp/quick-login.css"

mapfile -t form < <(php -r '
$document = new DOMDocument();
$document->loadHTMLFile($argv[1], LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
$xpath = new DOMXPath($document);
$form = "//form[descendant::button[@name=\"selection\"]]";
$account = "$form//div[h3[normalize-space(text())=\"Northwind\"]]//button[@name=\"selection\"][.//span[@class=\"fi-quick-login-identifier\" and normalize-space(.)=\"alex@example.test\"]]";
if ($xpath->evaluate("count($account)") !== 1.0) {
    fwrite(STDERR, "Expected exactly one quick login button for Alex Rivera in Northwind.".PHP_EOL);
    exit(1);
}
echo $xpath->evaluate("string($form//input[@name=\"_token\"]/@value)"), PHP_EOL;
echo $xpath->evaluate("string($account/@value)"), PHP_EOL;
' "$tmp/login.html")
test -n "${form[0]}"
test -n "${form[1]}"

status=$(curl --fail --silent --show-error --max-time 10 --cookie "$tmp/cookies" --cookie-jar "$tmp/cookies" \
    --data-urlencode "_token=${form[0]}" --data-urlencode "selection=${form[1]}" \
    --output /dev/null --write-out '%{http_code}' "$base/quick-login")
test "$status" = 302

curl --fail --silent --show-error --max-time 10 --cookie "$tmp/cookies" --output "$tmp/dashboard.html" "$base/"
grep -Fq 'Dashboard' "$tmp/dashboard.html"
grep -Fq "$stylesheet" "$tmp/dashboard.html"
