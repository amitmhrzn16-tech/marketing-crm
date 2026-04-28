#!/usr/bin/env bash
#
# One-shot lead-webhook health check.
# Triggered by ~/Library/LaunchAgents/com.flowcrm.verify-lead-webhooks.plist.
# Self-unloads at the end so it only fires once.

set -uo pipefail

RUNTIME="/Users/macmini/Documents/Obsidian Vault/marketing/_runtime"
PLIST_LABEL="com.flowcrm.verify-lead-webhooks"
PLIST_PATH="$HOME/Library/LaunchAgents/${PLIST_LABEL}.plist"
REPORT_DIR="$RUNTIME/storage/logs"
REPORT="$REPORT_DIR/lead-webhook-verify-$(date +%Y%m%d-%H%M%S).txt"
DB="$RUNTIME/database/database.sqlite"
LOG="$RUNTIME/storage/logs/laravel.log"

mkdir -p "$REPORT_DIR"
exec > >(tee "$REPORT") 2>&1

cd "$RUNTIME" || { echo "ERROR: cannot cd to $RUNTIME"; exit 1; }

# Ensure php in PATH (launchd starts with a minimal env)
export PATH="/opt/homebrew/bin:/usr/local/bin:/usr/bin:/bin:$PATH"

echo "=== Lead Webhook Health Check — $(date) ==="
echo

# ---- 1. Config ----
echo "## Config"
PROVIDER=$(php -r "require 'vendor/autoload.php'; \$a=require 'bootstrap/app.php'; \$a->make('Illuminate\\\\Contracts\\\\Console\\\\Kernel')->bootstrap(); echo config('services.scraper.provider');" 2>/dev/null || echo "ERR")
TOKEN_OK=$(php -r "require 'vendor/autoload.php'; \$a=require 'bootstrap/app.php'; \$a->make('Illuminate\\\\Contracts\\\\Console\\\\Kernel')->bootstrap(); echo config('services.apify.token') ? 'yes' : 'no';" 2>/dev/null || echo "ERR")
echo "  SCRAPER_PROVIDER:        $PROVIDER"
echo "  APIFY_TOKEN resolves:    $TOKEN_OK"
[[ "$PROVIDER" != "apify"  ]] && echo "  ⚠ provider is not 'apify'"
[[ "$TOKEN_OK" != "yes"    ]] && echo "  ⚠ APIFY_TOKEN missing"
echo

# ---- 2. Leads landed ----
echo "## Leads landed (last 7 days, webhook sources)"
TOTAL=0
if [[ -f "$DB" ]]; then
    TOTAL=$(sqlite3 "$DB" "SELECT COUNT(*) FROM leads WHERE source IN ('meta_lead_ads','tiktok_lead_ads','google_lead_ads') AND created_at >= datetime('now','-7 days');" 2>/dev/null || echo 0)
    echo "  total: $TOTAL"
    sqlite3 "$DB" "SELECT source || '  ' || COUNT(*) FROM leads WHERE source IN ('meta_lead_ads','tiktok_lead_ads','google_lead_ads') AND created_at >= datetime('now','-7 days') GROUP BY source;" 2>/dev/null | sed 's/^/    /' || true
else
    echo "  ⚠ database.sqlite not found at $DB"
fi
echo

# ---- 3. Webhook ingestion log entries ----
echo "## Webhook ingestion log entries"
if [[ -f "$LOG" ]]; then
    INGESTED=$(grep -cE "webhook\.(meta|tiktok|google)\.ingested" "$LOG" 2>/dev/null || echo 0)
    echo "  total ingested-events in laravel.log: $INGESTED"
    grep -E "webhook\.(meta|tiktok|google)\.ingested" "$LOG" 2>/dev/null | tail -10 | sed 's/^/    /' || echo "    (none)"
else
    echo "  ⚠ laravel.log not found"
fi
echo

# ---- 4. Errors / signature failures ----
echo "## Errors / 401s"
if [[ -f "$LOG" ]]; then
    grep -E "meta_lead_ads\.fetch_failed|Invalid (Meta|TikTok) signature|Invalid Google lead form key" "$LOG" 2>/dev/null | tail -20 | sed 's/^/    /' || echo "    (none)"
fi
echo

# ---- 5. Verdict ----
if [[ "${TOTAL:-0}" -eq 0 ]]; then
    echo "## ⚠ Zero webhook leads ingested in the last 7 days"
    echo
    echo "Most recent log lines for context:"
    tail -50 "$LOG" 2>/dev/null | sed 's/^/    /' || true
else
    echo "## ✓ $TOTAL webhook leads landed"
fi

# ---- 6. Notify + self-disable ----
osascript -e "display notification \"PACKRS COURIER webhook check complete: $TOTAL leads. Report: $REPORT\" with title \"Lead Webhook Verify\"" 2>/dev/null || true

# Self-remove so this fires exactly once
launchctl bootout "gui/$(id -u)/${PLIST_LABEL}" 2>/dev/null || true
rm -f "$PLIST_PATH"

echo
echo "=== Done. Plist removed; this job will not fire again. ==="
