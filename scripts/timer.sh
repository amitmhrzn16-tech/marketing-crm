#!/usr/bin/env bash
# Timed checks, set in this server's own crontab: vendors' figures, planned
# searches for shops, and news for the support system. None messages a customer.
#
# Not `schedule:run`: that would also start the queue, and automations that have
# waited there since the timer stopped would send their messages now. If the
# full scheduler is set already, nothing is added.
set -uo pipefail
APP="$(cd "$(dirname "$0")/.." && pwd)"
PHP="$(command -v php)"
MARK="# packrs-marketing"

if ! have="$(crontab -l 2>/dev/null)" && ! command -v crontab >/dev/null; then
  echo "Timer: this server has no crontab. Set it in the hosting panel." && exit 0
fi
if grep -v '^[[:space:]]*#' <<<"$have" | grep -q "schedule:run"; then
  echo "Timer: the full scheduler is set already ($(grep -c 'schedule:run' <<<"$have"))." && exit 0
fi

{
  grep -vF "$MARK" <<<"$have" | sed '/^$/d'
  echo "5,35 * * * * cd '$APP' && '$PHP' artisan crm:read-vendor-care >/dev/null 2>&1 $MARK"
  echo "* * * * * cd '$APP' && '$PHP' artisan crm:search-leads --isolated >/dev/null 2>&1 $MARK"
  echo "* * * * * cd '$APP' && '$PHP' artisan crm:send-support-news --isolated >/dev/null 2>&1 $MARK"
} | crontab - && echo "Timer: $(crontab -l | grep -cF "$MARK") checks set." || echo "Timer: could not be set. Set it in the hosting panel."
