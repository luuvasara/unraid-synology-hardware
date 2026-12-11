#!/bin/bash
# cron-wait-test.sh <scripts dir> - what synohw-cron does when update_cron fails. One PASS or FAIL line per check, exit 1
# when a check failed. update_cron is a stub; nothing outside a temporary directory is touched.
S=${1:?usage: $0 <scripts dir with synohw-cron and synohw-lib.sh>}
D=$(mktemp -d) && [ -d "$D" ] || { echo "FAIL no scratch directory (mktemp -d failed)"; exit 1; }
trap 'rm -rf "$D"' EXIT
e=0; pass() { echo "PASS $*"; }; fail() { echo "FAIL $*"; e=1; }
touch "$D/registered.plg"; mkdir -p "$D/bin"
printf '#!/bin/bash\nwhile [ $# -gt 1 ]; do shift; done\necho "$1" >>"$SYNOHW_TEST_SYSLOG"\n' >"$D/bin/logger"; chmod +x "$D/bin/logger"; PATH=$D/bin:$PATH   # syslog lines land in a file
printf '#!/bin/bash\necho run >>%s/calls\n[ "$(wc -l <%s/calls)" -ge 3 ]\n' "$D" "$D" >"$D/uc-third-time"      # fails twice, then works
printf '#!/bin/bash\necho run >>%s/calls\nexit 7\n' "$D" >"$D/uc-never"; chmod +x "$D"/uc-*
cr() { SYNOHW_TEST_SYSLOG=$D/syslog SYNOHW_CRON_FILE=$D/flash/synology-hardware.cron SYNOHW_PLUGIN_LINK=$D/registered.plg SYNOHW_UPDATE_CRON=$1 \
       SYNOHW_CRON_WAIT=2 SYNOHW_CRON_RETRY=0.1 SYNOHW_DETACH=no "$S/synohw-cron" install; }

: >"$D/calls"; : >"$D/syslog"; cr "$D/uc-third-time"; rc=$?
[ $rc = 0 ] && [ "$(wc -l <"$D/calls")" = 3 ] && [ "$(grep -c 'update_cron failed (exit 1)' "$D/syslog")" = 2 ] && grep -q 'watchdog active' "$D/syslog" \
  && pass "update_cron failing twice is logged twice and tried again until it works (3 runs, exit 0, 'watchdog active')" \
  || fail "update_cron failing twice: not logged or not tried again [exit $rc, runs $(wc -l <"$D/calls"), syslog: $(tr '\n' ';' <"$D/syslog")]"
: >"$D/calls"; : >"$D/syslog"; cr "$D/uc-never"; rc=$?
[ $rc = 1 ] && [ "$(wc -l <"$D/calls")" = 5 ] && [ "$(grep -c 'update_cron failed (exit 7)' "$D/syslog")" = 5 ] && grep -q 'kept failing' "$D/syslog" && ! grep -q 'watchdog active' "$D/syslog" \
  && pass "update_cron that never works: 5 tries, each logged with its exit status, then 'kept failing' and exit 1; never 'watchdog active'" \
  || fail "update_cron that never works: the failure is not reported [exit $rc, runs $(wc -l <"$D/calls"), syslog: $(tr '\n' ';' <"$D/syslog")]"
exit $e
