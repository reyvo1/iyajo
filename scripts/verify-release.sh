#!/usr/bin/env bash
# Source/unit checks only; transport fixtures use temporary loopback listeners.
# No hotel application startup, DB import, provider delivery or production mutation.
set -euo pipefail
TASK_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$TASK_ROOT"
sha256sum -c FILE_CHECKSUMS.sha256
while read -r digest path; do
  path="${path#\*}"
  case "$path" in
    *.php) php -l "$path" >/dev/null ;;
    *.js|*.mjs)
      if [ "${path##*.}" = "mjs" ] || grep -qE '(^|[;}])(import|export)[^A-Za-z0-9_$]' "$path"; then
        node --input-type=module --check < "$path" || { echo "ESM syntax fail: $path" >&2; exit 1; }
      else
        node --check "$path" || { echo "JS syntax fail: $path" >&2; exit 1; }
      fi ;;
  esac
done < FILE_CHECKSUMS.sha256
python3 -m compileall -q tests/uat_rc1 tests/uat_prd
bash -n scripts/verify-release.sh tests/uat_rc1/run_two_node_complete.sh tests/uat_rc1/run_hq_multi_property_complete.sh tests/uat_prd/run_saas_runtime_smoke.sh tests/uat_prd/mysql-authenticated-ready.sh tests/uat_prd/mysql-bootstrap-runtime-boundary.sh
sh -n deploy/runtime-storage-init.sh
php tests/regression.php
node tests/regression.mjs
php tests/production-hardening-regression.php
node tests/production-hardening-regression.mjs
node tests/report-download-ui-regression.mjs
php tests/owner-readonly-regression.php
php tests/capability-sales-regression.php
node tests/owner-readonly-regression.mjs
node tests/ui-financial-logic-regression.mjs
node tests/growth-ui-currency-regression.mjs
php tests/finance-cash-tax-regression.php
php tests/room-inclusive-pricing-regression.php
node tests/room-inclusive-pricing-regression.mjs
node tests/finance-cash-tax-regression.mjs
php tests/booking-negotiation-regression.php
php tests/negotiation-settlement-characterisation.php
php tests/growth-kpi-regression.php
php tests/multi-room-regression.php
php tests/receipt-projection-regression.php
php tests/receipt-email-regression.php
php tests/smtp-line-length-regression.php
php tests/smtp-diagnostics-regression.php
php tests/cosmetic-legend-dots-regression.php
php tests/telegram-extension-capability-regression.php
node --experimental-vm-modules tests/multi-room-ui-regression.mjs
php tests/telegram-charge-payment-regression.php
php tests/telegram-shift-regression.php
php tests/finance-regression.php
php tests/hybrid-regression.php
php tests/tenant-billing-dummy-regression.php
node tests/realtime-regression.mjs
node tests/prd-architecture-regression.mjs
node tests/prd-performance-regression.mjs
node tests/prd-deployment-regression.mjs
node tests/prd-scale-runtime-regression.mjs
node tests/prd-storage-runtime-regression.mjs
node tests/prd-database-readiness-regression.mjs
node tests/prd-database-authority-regression.mjs
node tests/prd-trigger-metadata-regression.mjs
node tests/prd-browser-harness-regression.mjs
php tests/prd-runtime-schema-authority-regression.php
php tests/prd-provisioning-attestation-regression.php
node tests/prd-runtime-config-contract-regression.mjs
php tests/prd-external-adapter-path-regression.php
php tests/prd-outbound-tls-regression.php
python3 tests/prd-schema-authority-regression.py
node tests/prd-pos-business-date-regression.mjs
php tests/device-contract-regression.php
php tests/live-tax-snapshot-contract-regression.php
php tests/financial-mutation-lock-regression.php
php tests/shift-hours-config-regression.php
php tests/payment-connector-webhook-regression.php
php tests/channel-connector-webhook-regression.php
php tests/growth-schema-inventory-regression.php
php tests/facility-management-regression.php
php tests/money-precision-regression.php
php tests/database-tls-regression.php
php tests/role-preset-regression.php
php tests/dynamic-rbac-regression.php
php tests/aman-r21-regression.php
printf "All source checks and 59 regression suites passed.\n"
