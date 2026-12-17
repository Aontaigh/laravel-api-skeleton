#!/bin/bash
#
# Verify OpenAPI component examples match live API response shape and envelope fields.
#
# Local: Sail and a seeded database (default), or `php artisan serve` with
# `OPENAPI_VERIFY_BASE`.
#
# Usage:
#   scripts/verify-openapi-examples.sh
#
# Environment:
#   ARTISAN_CMD          artisan invocation override (default: Sail, then php)
#   OPENAPI_VERIFY_BASE  API base URL (default: http://localhost/api)
#   PHP_BIN              PHP binary for the helper scripts (default: php)
#
# Diagnostic copy follows php-quality (CLI and Diagnostic Errors): Title Case
# headlines, no trailing full stop; detail after a colon when needed.
set -euo pipefail

# ---------------------------------------------------------------------------
# Setup
# ---------------------------------------------------------------------------

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd -P)"
REPO_ROOT="$(cd "${SCRIPT_DIR}/.." && pwd -P)"
cd "${REPO_ROOT}"

if [[ -n "${ARTISAN_CMD:-}" ]]; then
    :
elif [[ -x ./vendor/bin/sail ]] && command -v docker >/dev/null 2>&1 && docker info >/dev/null 2>&1; then
    ARTISAN_CMD="./vendor/bin/sail artisan"
else
    ARTISAN_CMD="php artisan"
fi

BASE="${OPENAPI_VERIFY_BASE:-http://localhost/api}"
PHP_BIN="${PHP_BIN:-php}"

# ---------------------------------------------------------------------------
# Helpers
# ---------------------------------------------------------------------------

# openapi_example <component> : print the named OpenAPI example as JSON
openapi_example() {
    "$PHP_BIN" "${REPO_ROOT}/scripts/openapi-example-json.php" "$1"
}

# merge_created_token <example-json> <response-json> : overlay the response's one-time token onto the example
merge_created_token() {
    "$PHP_BIN" "${REPO_ROOT}/scripts/openapi-merge-created-token.php" "$1" "$2"
}

# artisan <args...> : run artisan through the resolved invocation
artisan() {
    # shellcheck disable=SC2086
    $ARTISAN_CMD "$@"
}

# api <method> <path> [token] [body] : call the API with a Sanctum bearer token
api() {
    local method="$1" path="$2" token="${3:-$ADMIN_TOKEN}" body="${4:-}"
    if [[ -n "$body" ]]; then
        curl -s -X "$method" -H "Authorization: Bearer $token" -H "Content-Type: application/json" -d "$body" "${BASE}${path}"
    else
        curl -s -X "$method" -H "Authorization: Bearer $token" "${BASE}${path}"
    fi
}

# check <name> <example-json> <response-json> : compare an example against a live envelope
check() {
    "$PHP_BIN" "${REPO_ROOT}/scripts/openapi-compare-envelope.php" "$1" "$2" "$3"
}

# verify_two_factor_status_success : log in an MFA User and compare the pending status envelope
verify_two_factor_status_success() {
    local mfa_email mfa_login mfa_token response

    # Seed the User in the shared database, then log in over HTTP so the pending
    # challenge lands in the API server's cache (CI uses CACHE_STORE=array).
    mfa_email="$(artisan tinker --execute="echo App\\Models\\User::factory()->create(['email' => 'mfa-status-'.uniqid().'@example.com', 'mfa_method' => App\\Enums\\MfaMethod::Email])->email;" 2>/dev/null | tail -1)"

    mfa_login="$(curl -s -X POST -H "Content-Type: application/json" \
        -d "{\"email\":\"${mfa_email}\",\"password\":\"password\"}" \
        "${BASE}/auth/login")"

    mfa_token="$("$PHP_BIN" -r 'echo json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR)["data"]["two_factor_token"] ?? "";' <<< "$mfa_login")"

    if [[ -z "$mfa_token" ]]; then
        echo "Two-Factor Status Setup Failed: login did not return two_factor_token" >&2
        echo "$mfa_login" >&2
        exit 1
    fi

    response="$(curl -s -G "${BASE}/auth/two-factor/status" --data-urlencode "two_factor_token=${mfa_token}")"

    check TwoFactorStatusSuccess "$(openapi_example TwoFactorStatusSuccess)" "$response"
}

# ---------------------------------------------------------------------------
# Work
# ---------------------------------------------------------------------------

ADMIN_TOKEN="$(artisan tinker --execute="echo App\Models\User::where('email', 'admin@example.com')->first()->createToken('verify-examples')->plainTextToken;" 2>/dev/null | tail -1)"
TEST_TOKEN="$(artisan tinker --execute="echo App\Models\User::where('email', 'test@example.com')->first()->createToken('verify-examples')->plainTextToken;" 2>/dev/null | tail -1)"

# The ClientShowSuccess example documents a never-used client. Anything that
# ran earlier (pen test, manual exchanges) stamps `last_used_at`, so reset it
# here: this gate verifies example shape, and must not depend on which gates
# ran before it.
artisan tinker --execute="App\\Models\\ApiClient::query()->update(['last_used_at' => null]);" >/dev/null 2>&1

# Rate-limit budgets (token creation, registration) are per-minute buckets
# that earlier runs may have exhausted. A clean cache makes this gate
# order-independent for the same reason as the `last_used_at` reset above.
artisan cache:clear >/dev/null 2>&1

LOGIN_RESPONSE="$(curl -s -X POST -H "Content-Type: application/json" \
  -d '{"email":"test@example.com","password":"password","device_name":"API Session"}' \
  "${BASE}/auth/login")"
check LoginSuccess "$(openapi_example LoginSuccess)" \
  "$(merge_created_token "$(openapi_example LoginSuccess)" "$LOGIN_RESPONSE")"

# Success envelopes
check UsersIndexSuccess "$(openapi_example UsersIndexSuccess)" \
  "$(api GET '/users?per_page=2&include=team,role&fields%5Busers%5D=id,name&fields%5Bteams%5D=id,name&fields%5Broles%5D=id,name')"

check UserShowSuccess "$(openapi_example UserShowSuccess)" \
  "$(api GET '/users/1?include=team,role')"

check MeShowSuccess "$(openapi_example MeShowSuccess)" \
  "$(api GET '/me?include=team,role' "$TEST_TOKEN")"

# Fresh CI databases have no audit rows until a login occurs
curl -s -X POST -H "Content-Type: application/json" \
  -d '{"email":"admin@example.com","password":"password"}' \
  "${BASE}/auth/login" > /dev/null

# Login audit is queued off the request; drain before asserting the index example
artisan queue:work --stop-when-empty --quiet 2>/dev/null || true

# GeoIP enrichment varies by environment (`local` may resolve a fallback public
# IP; CI `testing` leaves loopback unmapped). Normalise the seeded Login row so
# the example envelope matches regardless of MMDB presence.
artisan tinker --execute="
\App\Models\AuthAuditLog::query()
    ->where('event', 'Login')
    ->where('email', 'admin@example.com')
    ->update(['location_city' => null, 'location_country' => null]);
" 2>/dev/null | tail -1

check AuditLogsIndexSuccess "$(openapi_example AuditLogsIndexSuccess)" \
  "$(api GET '/audit-logs?per_page=1&sort=id&filter%5Bevent%5D=Login&filter%5Bsearch%5D=admin%40&include=user&fields%5Busers%5D=id,name,email')"

AUDIT_LOG_ID="$(artisan tinker --execute="echo App\\Models\\AuthAuditLog::query()->where('event','Login')->where('email','admin@example.com')->orderBy('id')->value('id');" 2>/dev/null | tail -1)"
check AuthAuditLogShowSuccess "$(openapi_example AuthAuditLogShowSuccess)" \
  "$(api GET "/audit-logs/${AUDIT_LOG_ID}?fields%5Bauth_audit_logs%5D=id,event,outcome,email,user_id,api_client_id,remember_me,created_at")"

check UserUpdateSuccess "$(openapi_example UserUpdateSuccess)" \
  "$(api PATCH '/users/2' "$ADMIN_TOKEN" '{"name":"Manager User"}')"

check RolesIndexSuccess "$(openapi_example RolesIndexSuccess)" \
  "$(api GET '/roles?per_page=2&include=permissions&fields%5Broles%5D=id,name&fields%5Bpermissions%5D=id,name')"

check RoleShowSuccess "$(openapi_example RoleShowSuccess)" \
  "$(api GET '/roles/1?include=permissions&fields%5Broles%5D=id,name&fields%5Bpermissions%5D=id,name')"

check TeamsIndexSuccess "$(openapi_example TeamsIndexSuccess)" \
  "$(api GET '/teams?per_page=2&fields%5Bteams%5D=id,name')"

check TeamShowSuccess "$(openapi_example TeamShowSuccess)" \
  "$(api GET '/teams/1?fields%5Bteams%5D=id,name')"

TEAM_CREATE="$(api POST '/teams' "$ADMIN_TOKEN" "{\"name\":\"openapi-team-$RANDOM\"}")"
check TeamCreateSuccess "$(openapi_example TeamCreateSuccess)" "$TEAM_CREATE"
TEAM_ID="$(echo "$TEAM_CREATE" | "$PHP_BIN" -r 'echo json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR)["data"]["id"];')"
check TeamUpdateSuccess "$(openapi_example TeamUpdateSuccess)" \
  "$(api PATCH "/teams/${TEAM_ID}" "$ADMIN_TOKEN" '{"name":"openapi-team-renamed"}')"
check TeamDeleteSuccess "$(openapi_example TeamDeleteSuccess)" \
  "$(api DELETE "/teams/${TEAM_ID}" "$ADMIN_TOKEN")"

artisan tinker --execute="(new Database\\Seeders\\MemberSeeder)->run();" >/dev/null 2>&1

PLAY_BET="openapi-play-$(date +%s)-${RANDOM}"
PLAY_CREATE="$(api POST '/play-events' "$ADMIN_TOKEN" "{\"club\":\"ARK\",\"machine\":\"M07\",\"bet_id\":\"${PLAY_BET}\",\"card\":\"VC-100231\",\"played_at\":\"2026-12-08T19:02:11\",\"stake_eur\":\"20.00\",\"status\":\"ok\"}")"
check PlayEventCreateSuccess "$(openapi_example PlayEventCreateSuccess)" "$PLAY_CREATE"

check PlayEventsIndexSuccess "$(openapi_example PlayEventsIndexSuccess)" \
  "$(api GET '/play-events?per_page=2&fields%5Bplay_events%5D=id,card,points')"

check MembersIndexSuccess "$(openapi_example MembersIndexSuccess)" \
  "$(api GET '/members?per_page=2&fields%5Bmembers%5D=id,card,points_balance')"

CONFLICT_BET="openapi-conflict-bet"
api POST '/play-events' "$ADMIN_TOKEN" "{\"club\":\"ARK\",\"machine\":\"M07\",\"bet_id\":\"${CONFLICT_BET}\",\"card\":\"VC-100231\",\"played_at\":\"2026-12-08T19:02:11\",\"stake_eur\":\"10.00\",\"status\":\"ok\"}" >/dev/null
check PlayEventConflict "$(openapi_example PlayEventConflict)" \
  "$(api POST '/play-events' "$ADMIN_TOKEN" "{\"club\":\"ARK\",\"machine\":\"M07\",\"bet_id\":\"${CONFLICT_BET}\",\"card\":\"VC-100231\",\"played_at\":\"2026-12-08T19:02:11\",\"stake_eur\":\"10.00\",\"status\":\"ok\"}")"

IMPORT_BET="openapi-import-$(date +%s)-${RANDOM}"
IMPORT_CSV="$(mktemp)"
trap 'rm -f "$IMPORT_CSV"' EXIT
printf 'club,machine,bet_id,card,played_at,stake_eur,status\nARK,M07,%s,VC-100231,2026-12-08T19:02:11,20.00,ok\n' "$IMPORT_BET" > "$IMPORT_CSV"
IMPORT_RESPONSE="$(curl -s -X POST -H "Authorization: Bearer ${ADMIN_TOKEN}" -H "Accept: application/json" -F "file=@${IMPORT_CSV};filename=club.csv" "${BASE}/play-event-imports")"
rm -f "$IMPORT_CSV"
check PlayEventImportSuccess "$(openapi_example PlayEventImportSuccess)" "$IMPORT_RESPONSE"

check PlayEventImportsIndexSuccess "$(openapi_example PlayEventImportsIndexSuccess)" \
  "$(api GET '/play-event-imports?per_page=2&fields%5Bplay_event_imports%5D=id,outcome,created_count')"

HOOK_CREATE="$(api POST '/webhook-endpoints' "$ADMIN_TOKEN" '{"name":"openapi-hook","url":"https://8.8.8.8/hooks","events":["user.created"]}')"
check WebhookEndpointCreateSuccess "$(openapi_example WebhookEndpointCreateSuccess)" "$HOOK_CREATE"
HOOK_ID="$(echo "$HOOK_CREATE" | "$PHP_BIN" -r 'echo json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR)["data"]["endpoint"]["id"];')"
check WebhookEndpointsIndexSuccess "$(openapi_example WebhookEndpointsIndexSuccess)" \
  "$(api GET '/webhook-endpoints?per_page=2')"
check WebhookEndpointShowSuccess "$(openapi_example WebhookEndpointShowSuccess)" \
  "$(api GET "/webhook-endpoints/${HOOK_ID}?fields%5Bwebhook_endpoints%5D=id,name,url,events,is_active,failure_streak,disabled_at,created_at")"
check WebhookEndpointUpdateSuccess "$(openapi_example WebhookEndpointUpdateSuccess)" \
  "$(api PATCH "/webhook-endpoints/${HOOK_ID}" "$ADMIN_TOKEN" '{"name":"openapi-hook-renamed","events":["user.created","user.suspended"]}')"
check WebhookSecretRotateSuccess "$(openapi_example WebhookSecretRotateSuccess)" \
  "$(api POST "/webhook-endpoints/${HOOK_ID}/rotate-secret" "$ADMIN_TOKEN")"
check WebhookTestPingSuccess "$(openapi_example WebhookTestPingSuccess)" \
  "$(api POST "/webhook-endpoints/${HOOK_ID}/test" "$ADMIN_TOKEN")"
artisan queue:work --stop-when-empty --max-time=60 -n -q > /dev/null 2>&1 || true
check WebhookDeliveriesIndexSuccess "$(openapi_example WebhookDeliveriesIndexSuccess)" \
  "$(api GET "/webhook-endpoints/${HOOK_ID}/deliveries?per_page=2&fields%5Bwebhook_deliveries%5D=id,uuid,event,status,attempts,last_error,delivered_at,created_at")"
check WebhookEndpointDeleteSuccess "$(openapi_example WebhookEndpointDeleteSuccess)" \
  "$(api DELETE "/webhook-endpoints/${HOOK_ID}" "$ADMIN_TOKEN")"

SESSION_ID="$(artisan tinker --execute="\$u=App\Models\User::where('email','admin@example.com')->first(); echo App\Models\WebSession::factory()->for(\$u)->create()->id;" 2>/dev/null | tail -1)"
check SessionShowSuccess "$(openapi_example SessionShowSuccess)" \
  "$(api GET "/sessions/${SESSION_ID}?fields%5Bsessions%5D=id,device_name,remember_me,last_activity_at,created_at")"

check OtherSessionsRevokedSuccess "$(openapi_example OtherSessionsRevokedSuccess)" \
  "$(api DELETE '/sessions/others' "$ADMIN_TOKEN")"

check AppInfoSuccess "$(openapi_example AppInfoSuccess)" \
  "$(api GET '/app-info')"

check PermissionsIndexSuccess "$(openapi_example PermissionsIndexSuccess)" \
  "$(api GET '/permissions?per_page=2&fields%5Bpermissions%5D=id,name')"

check ClientShowSuccess "$(openapi_example ClientShowSuccess)" \
  "$(api GET '/clients/1')"

CLIENT_ROTATE="$(api POST '/clients/1/rotate-secret' "$ADMIN_TOKEN")"
check ClientSecretRotateSuccess "$(openapi_example ClientSecretRotateSuccess)" "$CLIENT_ROTATE"
ROTATED_SECRET="$(echo "$CLIENT_ROTATE" | "$PHP_BIN" -r 'echo json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR)["data"]["client_secret"];')"
OAUTH_AFTER_ROTATE="$(curl -s -X POST "${BASE}/oauth/token" -H "Content-Type: application/json" -H "Accept: application/json" -d '{"grant_type":"client_credentials","client_id":"demo-integration-client","client_secret":"'"${ROTATED_SECRET}"'"}')"
check ClientTokenExchangeSuccess "$(openapi_example ClientTokenExchangeSuccess)" "$OAUTH_AFTER_ROTATE"

api POST '/tokens' "$ADMIN_TOKEN" '{"name":"openapi-index-1","abilities":["tokens.list-own"]}' > /dev/null
api POST '/tokens' "$ADMIN_TOKEN" '{"name":"openapi-index-2","abilities":["tokens.list-own"]}' > /dev/null

check TokensIndexSuccess "$(openapi_example TokensIndexSuccess)" \
  "$(api GET '/tokens?per_page=2&sort=-created_at')"

TOKEN_CREATE="$(api POST '/tokens' "$ADMIN_TOKEN" '{"name":"openapi-example","abilities":["tokens.list-own"]}')"
check TokenCreateSuccess "$(openapi_example TokenCreateSuccess)" \
  "$(merge_created_token "$(openapi_example TokenCreateSuccess)" "$TOKEN_CREATE")"

check UserTokenCreateSuccess "$(openapi_example UserTokenCreateSuccess)" \
  "$(merge_created_token "$(openapi_example UserTokenCreateSuccess)" "$(api POST '/users/2/tokens' "$ADMIN_TOKEN" '{"name":"admin-issued","abilities":["tokens.list-own"]}')")"

# Error envelopes
check UnauthorizedError "$(openapi_example UnauthorizedError)" \
  "$(curl -s "${BASE}/users")"

check ForbiddenError "$(openapi_example ForbiddenError)" \
  "$(api GET '/users' "$TEST_TOKEN")"

check NotFoundError "$(openapi_example NotFoundError)" \
  "$(api GET '/users/99999')"

check ValidationErrorExample "$(openapi_example ValidationErrorExample)" \
  "$(api GET '/users/1?include=roles')"

check InvalidAbilitiesError "$(openapi_example InvalidAbilitiesError)" \
  "$(api POST '/tokens' "$ADMIN_TOKEN" '{"name":"bad","abilities":["not.real"]}')"

LIFECYCLE_USER_ID="$(artisan tinker --execute="
\$team = App\\Models\\Team::first();
\$user = App\\Models\\User::factory()->for(\$team)->user()->create([
    'name' => 'OpenAPI Lifecycle',
    'email' => 'openapi-lifecycle-'.uniqid('', true).'@example.com',
]);
echo \$user->id;
" 2>/dev/null | tail -1)"

check UserSuspendSuccess "$(openapi_example UserSuspendSuccess)" \
  "$(api POST "/users/${LIFECYCLE_USER_ID}/suspend" "$ADMIN_TOKEN")"

check UserUnsuspendSuccess "$(openapi_example UserUnsuspendSuccess)" \
  "$(api POST "/users/${LIFECYCLE_USER_ID}/unsuspend" "$ADMIN_TOKEN")"

check UserDeleteSuccess "$(openapi_example UserDeleteSuccess)" \
  "$(api DELETE "/users/${LIFECYCLE_USER_ID}" "$ADMIN_TOKEN")"

check UserRestoreSuccess "$(openapi_example UserRestoreSuccess)" \
  "$(api POST "/users/${LIFECYCLE_USER_ID}/restore" "$ADMIN_TOKEN")"

REVOKE_ID="$(echo "$TOKEN_CREATE" | "$PHP_BIN" -r 'echo json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR)["data"]["token"]["id"];')"
check TokenRevokeSuccess "$(openapi_example TokenRevokeSuccess)" \
  "$(api DELETE "/tokens/${REVOKE_ID}")"

verify_two_factor_status_success

# ---------------------------------------------------------------------------
# Summary
# ---------------------------------------------------------------------------

echo "All OpenAPI Examples Verified"
