#!/usr/bin/env bash
# DB-102: Ende-zu-Ende-Tests mit Wegwerf-Datenbank und erfundenen Daten. Zugangsdaten nur für diesen Lauf (Wegwerfwerte).
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"; cd "$ROOT"
TMP="$(mktemp -d)"; PORT="${E2E_PORT:-8791}"
cleanup() { [ -n "${SERVER_PID:-}" ] && kill "$SERVER_PID" 2>/dev/null || true; rm -rf "$TMP"; }
trap cleanup EXIT
export APP_ENV=local APP_DEBUG=false DB_CONNECTION=sqlite DB_DATABASE="$TMP/e2e.sqlite" SESSION_DRIVER=file CACHE_STORE=file QUEUE_CONNECTION=sync MAIL_MAILER=log
export RATE_LIMIT_API=5000 # nur für den Testlauf: viele Seitenaufrufe in kurzer Zeit
export APP_URL="http://127.0.0.1:$PORT" SANCTUM_STATEFUL_DOMAINS="127.0.0.1:$PORT" SESSION_DOMAIN=null
[ -f .env ] || { cp .env.example .env; php artisan key:generate --force >/dev/null; CREATED_ENV=1; }
export E2E_STATE="$TMP/state.json" E2E_SEED="$TMP/seed.json"
touch "$DB_DATABASE"
php artisan migrate --force >/dev/null
php artisan permissions:sync >/dev/null
php artisan tenant:create "E2E Service" "E2E Admin" e2e-admin@example.test --slug=e2e-service >/dev/null
php artisan tinker --execute="
app(App\Tenancy\TenantContext::class)->runAsSystem('e2e', function () {
    \$u = App\Models\User::query()->where('email', 'e2e-admin@example.test')->firstOrFail();
    \$u->forceFill(['password' => Illuminate\\Support\\Facades\\Hash::make('E2e-Testpasswort-0815!'), 'status' => App\\Enums\\UserStatus::Active, 'email_verified_at' => now()])->save();
});" >/dev/null
php artisan tinker --execute="
app(App\\Tenancy\\TenantContext::class)->runAsSystem('e2e', function () {
    \$t = App\\Models\\Tenant::query()->where('slug', 'e2e-service')->firstOrFail();
    \$type = App\\Models\\DeviceType::query()->create(['tenant_id' => \$t->id, 'name' => 'E2E Gerätetyp']);
    \$v = App\\Models\\DeviceTypeVersion::query()->create(['tenant_id' => \$t->id, 'device_type_id' => \$type->id, 'version' => 1]);
    \$v->forceFill(['status' => App\\Enums\\ReleaseStatus::Approved])->save();
});" >/dev/null
php artisan tenant:create "E2E Service B" "E2E Admin B" e2e-admin-b@example.test --slug=e2e-service-b >/dev/null
php artisan tinker --execute="
app(App\\Tenancy\\TenantContext::class)->runAsSystem('e2e', function () {
    \$u = App\\Models\\User::query()->where('email', 'e2e-admin-b@example.test')->firstOrFail();
    \$u->forceFill(['password' => Illuminate\\Support\\Facades\\Hash::make('E2e-Testpasswort-0815!'), 'status' => App\\Enums\\UserStatus::Active, 'email_verified_at' => now()])->save();
    // Wartungsvorgaben für den Gerätetyp von Mandant A: Zeitregel (12 Monate, freigegeben) und freigegebene Checkliste
    \$t = App\\Models\\Tenant::query()->where('slug', 'e2e-service')->firstOrFail();
    \$type = App\\Models\\DeviceType::query()->where('tenant_id', \$t->id)->firstOrFail();
    \$req = App\\Models\\DeadlineRequirement::query()->create(['tenant_id' => \$t->id, 'device_type_id' => \$type->id, 'kind' => 'maintenance', 'name' => 'E2E Jahreswartung']);
    \$rv = App\\Models\\DeadlineRuleVersion::query()->create(['tenant_id' => \$t->id, 'deadline_requirement_id' => \$req->id, 'version' => 1, 'interval_type' => 'time', 'time_value' => 12, 'time_unit' => 'months', 'source_kind' => 'manufacturer', 'source_text' => 'E2E-Testquelle']);
    \$rv->forceFill(['status' => App\\Enums\\ReleaseStatus::Approved])->save();
    \$list = App\\Models\\Checklist::query()->create(['tenant_id' => \$t->id, 'device_type_id' => \$type->id, 'kind' => 'maintenance', 'name' => 'E2E Wartungscheckliste']);
    \$cv = App\\Models\\ChecklistVersion::query()->create(['tenant_id' => \$t->id, 'checklist_id' => \$list->id, 'version' => 1]);
    App\\Models\\ChecklistItem::query()->create(['tenant_id' => \$t->id, 'checklist_version_id' => \$cv->id, 'sort_order' => 1, 'key' => 'sicht', 'type' => 'yes_no', 'label' => 'E2E Sichtprüfung', 'required' => true]);
    \$cv->forceFill(['status' => App\\Enums\\ReleaseStatus::Approved])->save();
    file_put_contents(getenv('E2E_SEED'), json_encode(['requirement_id' => \$req->id, 'checklist_id' => \$list->id]));
});" >/dev/null
php artisan serve --host=127.0.0.1 --port="$PORT" >"$TMP/server.log" 2>&1 &
SERVER_PID=$!
for _ in $(seq 1 30); do curl -fs "http://127.0.0.1:$PORT/up" >/dev/null && break; sleep 0.5; done
STATUS=0
for spec in e2e/specs/*.spec.cjs; do
  E2E_BASE="http://127.0.0.1:$PORT" node "$spec" || STATUS=1
  # Kundenbenutzer anlegen, sobald „E2E Kunde Gamma“ mit Gerät existiert
  case "$spec" in *stammdaten-und-service*) php artisan tinker --execute="$(tail -n +2 e2e/support/seed-customer.tinker)" >/dev/null ;; esac
done
[ "${CREATED_ENV:-0}" = 1 ] && rm -f .env
exit $STATUS
