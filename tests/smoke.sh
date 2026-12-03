#!/usr/bin/env bash
# Smoke test of an installed demo: tests/smoke.sh [base URL]  (default http://localhost:8300)
# Checks the CMS pages, the app behind /app/, the shared layout, the login and the contact form.
set -uo pipefail

base=${1:-http://localhost:8300}
jar=$(mktemp)
body=$(mktemp)
headers=$(mktemp)
trap 'rm -f "$jar" "$body" "$headers"' EXIT
failed=0

check() { # name, condition result
    if [ "$2" = 0 ]; then printf '  ok    %s\n' "$1"; else printf '  FAIL  %s\n' "$1"; failed=1; fi
}

get() { # path [curl args...] -> status in $status, body in $body, headers in $headers
    local path=$1; shift
    status=$(curl -s -o "$body" -D "$headers" -w '%{http_code}' -b "$jar" -c "$jar" "$@" "$base$path")
}

has() { grep -q -- "$1" "$body"; echo $?; }
header() { grep -qi -- "$1" "$headers"; echo $?; }

echo "CMS pages ($base)"
for path in / /pricing /docs /docs/getting-started /docs/managing-data/companies /docs/how-it-works /about /contact /legal/terms; do
    get "$path"
    check "$path answers 200, rendered by aPhalcon" "$( [ "$status" = 200 ] && [ "$(header 'X-Rendered-By: aPhalcon')" = 0 ] && echo 0 || echo 1)"
done

get /
check "home: hero from INVO" "$(has 'Invoices, kept in good order.')"
check "home: menu from the document tree" "$(has '>Pricing</a>')"
check "home: footer chunk" "$(has 'managed in Evolution CMS')"
check "home: legal links in the footer" "$(has '>Privacy Policy</a>')"
get /docs/getting-started
check "docs: table of contents from headings" "$(has 'href="#create-an-account"')"
check "docs: sidebar tree" "$(has 'docs__nav')"
check "docs: next page" "$(has 'docs__next')"
get /pricing
check "pricing: plans from child documents" "$(has 'plan--featured')"
get /no-such-page
check "unknown path: 404 with the CMS error page" "$( [ "$status" = 404 ] && [ "$(has 'Page not found')" = 0 ] && echo 0 || echo 1)"

echo "INVO app"
get /app/session/index
check "login screen 200" "$( [ "$status" = 200 ] && echo 0 || echo 1)"
check "login screen: aside text from a chunk" "$(has 'Invoices, kept<br>in good order.')"
get /app/about/index
check "/app/about redirects to the CMS page" "$( [ "$status" = 302 ] && [ "$(header 'Location: .*/about')" = 0 ] && echo 0 || echo 1)"
get /app/session/start --data 'email=demo&password=phalcon'
check "login as demo/phalcon" "$( [ "$status" = 200 ] && [ "$(has 'Welcome Phalcon Demo')" = 0 ] && echo 0 || echo 1)"
get /app/companies/search --data ''
check "companies from evo_invo_companies" "$(has 'Acme Inc')"
check "app screen inside the shared layout" "$(has 'site-footer')"
get /docs
check "CMS page knows the signed-in user" "$(has 'Open the app')"
get /app/session/end
check "logout redirects home" "$( [ "$status" = 302 ] && echo 0 || echo 1)"
get /
check "goodbye message on the CMS page" "$(has 'Goodbye!')"

echo "Contact form (CMS page, INVO form handling)"
stamp=$(date +%s)
get /app/contact/send --data "name=Smoke%20Test&email=smoke@example.com&comments=Hello%20$stamp"
check "contact/send redirects home" "$( [ "$status" = 302 ] && echo 0 || echo 1)"
get /
check "thank-you message on the CMS page" "$(has 'Thanks, we will contact you')"
get /app/contact/send --data 'name=&email=bad&comments='
get /contact
check "validation errors on the CMS contact page" "$(has 'Name is required')"

exit $failed
