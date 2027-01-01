#!/usr/bin/env bash
# Timed checks, set in this server's own crontab: vendors' figures, planned
# searches for shops, shops' public numbers, shops' own websites somebody asked to read, how well leads
# suit a courier, news for the support system, how far approved vendors are in accounting, and
# follow-ups to vendors that stopped (off until an admin picks Practice, and then Live). Videos an
# admin told it to post go out from here too. None messages a parcel's customer. A new check goes here as well as in
# routes/console.php, and one with --isolated has to be Isolatable.
#
# Not `schedule:run`: that would also start the queue, and automations that have
# waited there since the timer stopped would send their messages now. If the
# full scheduler is set already for this app, nothing is added. Another app's on
# the same server doesn't count.
set -uo pipefail
APP="$(cd "$(dirname "$0")/.." && pwd)"
PHP="$(command -v php)"
MARK="# packrs-marketing"

if ! have="$(crontab -l 2>/dev/null)" && ! command -v crontab >/dev/null; then
  echo "Timer: this server has no crontab. Set it in the hosting panel." && exit 0
fi
others=0
while IFS= read -r line; do
  [[ "$line" =~ ^[[:space:]]*# || "$line" != *schedule:run* ]] && continue
  for word in $(grep -oE "/[^[:space:];&'\"]+" <<<"$line"); do
    if [ "$word" -ef "$APP" ] || [ "$word" -ef "$APP/artisan" ]; then
      echo "Timer: this app's full scheduler is set already." && exit 0
    fi
  done
  others=$((others + 1))
done <<<"$have"

{
  grep -vF "$MARK" <<<"$have" | sed '/^$/d'
  echo "5,35 * * * * cd '$APP' && '$PHP' artisan crm:read-vendor-care >/dev/null 2>&1 $MARK"
  echo "* * * * * cd '$APP' && '$PHP' artisan crm:search-leads --isolated >/dev/null 2>&1 $MARK"
  echo "* * * * * cd '$APP' && '$PHP' artisan crm:read-shops --isolated >/dev/null 2>&1 $MARK"
  echo "* * * * * cd '$APP' && '$PHP' artisan crm:read-shop-sites --isolated >/dev/null 2>&1 $MARK"
  echo "* * * * * cd '$APP' && '$PHP' artisan crm:score-leads --isolated >/dev/null 2>&1 $MARK"
  echo "* * * * * cd '$APP' && '$PHP' artisan crm:post-videos --isolated >/dev/null 2>&1 $MARK"
  echo "* * * * * cd '$APP' && '$PHP' artisan crm:report-site-chats --isolated >/dev/null 2>&1 $MARK"
  echo "* * * * * cd '$APP' && '$PHP' artisan crm:send-support-news --isolated >/dev/null 2>&1 $MARK"
  echo "* * * * * cd '$APP' && '$PHP' artisan crm:follow-new-vendors --isolated >/dev/null 2>&1 $MARK"
  echo "12,42 * * * * cd '$APP' && '$PHP' artisan crm:follow-up-vendors --isolated >/dev/null 2>&1 $MARK"
} | crontab - && echo "Timer: $(crontab -l | grep -cF "$MARK") checks set. $others schedulers here belong to other apps or folders." || echo "Timer: could not be set. Set it in the hosting panel."
