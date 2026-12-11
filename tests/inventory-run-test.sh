#!/bin/bash
# inventory-run-test.sh <scripts dir> - runs of synohw-inventory beside each other and with collectors that misbehave.
# Prints one PASS or FAIL line per check, exit 1 when a check failed. Stub smartctl/ethtool/dmesg, nothing real is queried.
S=${1:?usage: $0 <scripts dir with synohw-inventory and synohw-lib.sh>}
s=$S/synohw-inventory
D=$(mktemp -d) && [ -d "$D" ] || { echo "FAIL no scratch directory (mktemp -d failed)"; exit 1; }
trap 'xargs -r kill <"$D/slowpids" 2>/dev/null; rm -rf "$D"' EXIT
e=0; pass() { echo "PASS $*"; }; fail() { echo "FAIL $*"; e=1; }
mkdir -p "$D/bin" "$D/sys/block" "$D/run/inventory" "$D/net"
printf '["parity"]\nname="parity"\ndevice="sdb"\nstatus="DISK_OK"\nspundown="0"\ntemp="35"\n["disk1"]\nname="disk1"\ndevice="sdc"\nstatus="DISK_OK"\nspundown="0"\ntemp="31"\n' >"$D/disks.ini"
for dv in sdb:ata1 sdc:ata2; do mkdir -p "$D/sys/devices/x/${dv#*:}/host0" "$D/sys/block/${dv%%:*}"; ln -s "../../devices/x/${dv#*:}/host0" "$D/sys/block/${dv%%:*}/device"; done
printf '#!/bin/bash\necho "$*" >>"$INVT/calls"\necho "SMART overall-health self-assessment test result: PASSED"\n' >"$D/bin/smartctl"
cat >"$D/bin/smartctl-slow" <<'ST'
#!/bin/bash
case "$*" in *"${INV_ONLY:-/dev/}"*) ;; *) exec "$INVT/bin/smartctl" "$@" ;; esac
echo "slow $*" >>"$INVT/calls"; echo $$ >>"$INVT/slowpids"
[ -n "$INV_IGNORE_TERM" ] && trap '' TERM
exec sleep "${INV_SLEEP:-2}"
ST
printf '#!/bin/bash\nexit 0\n' >"$D/bin/quiet"
printf '#!/bin/bash\nwhile [ $# -gt 1 ]; do shift; done\necho "$1" >>"$SYNOHW_TEST_SYSLOG"\n' >"$D/bin/logger"; chmod +x "$D/bin/"*; PATH=$D/bin:$PATH   # syslog lines land in a file
run() { INVT=$D SYNOHW_RUN=$D/run SYNOHW_DISKS_INI=$D/disks.ini SYNOHW_DEVS_INI=$D/nodevs.ini SYNOHW_SYSBLOCK=$D/sys/block SYNOHW_SYSNET=$D/net \
        SYNOHW_SMARTCTL=${INV_SMART:-$D/bin/smartctl} SYNOHW_ETHTOOL=$D/bin/quiet SYNOHW_UEFI1=$D/nouefi SYNOHW_DMESG=$D/bin/quiet SYNOHW_TEST_SYSLOG=$D/syslog bash "$s"; }
killrun() {   # SIGKILL the run (the script and whatever holds its lock), not the collectors it started
  local p; for p in /proc/[0-9]*; do tr '\0' ' ' <"$p/cmdline" 2>/dev/null | grep -qF -- " $s " && kill -9 "${p#/proc/}" 2>/dev/null; done; return 0; }
started() { local i; for i in $(seq 1 50); do [ -s "$D/slowpids" ] && return 0; sleep 0.1; done; return 1; }

# 1. a second run while the first still works: nothing, however old the lock looks
: >"$D/calls"; : >"$D/slowpids"; INV_SMART=$D/bin/smartctl-slow INV_SLEEP=2 run & p=$!
started; find "$D/run/inventory" -name '.lock*' -exec touch -d '10 minutes ago' {} +
run; c=$(grep -v '^slow' "$D/calls")
[ -z "$c" ] && pass "a second run while the first still works runs no command, also when the lock looks 10 minutes old" \
  || fail "a second run worked beside the first one [$(tr '\n' ';' <<<"$c")]"
wait "$p"
[ "$(grep -c '^slow' "$D/calls")" = 2 ] && [ -s "$D/run/inventory/smart-sdc.txt" ] && pass "the first run finished its work undisturbed (both disks read)" \
  || fail "the first run did not finish its work [$(tr '\n' ';' <"$D/calls")]"

# 2. a killed run does not block the next one, also while a collector it started is still alive
: >"$D/calls"; : >"$D/slowpids"; INV_SMART=$D/bin/smartctl-slow INV_SLEEP=6 run 2>/dev/null & p=$!
started; killrun; wait "$p" 2>/dev/null
alive=no; kill -0 "$(head -1 "$D/slowpids")" 2>/dev/null && alive=yes
run; c=$(grep -v '^slow' "$D/calls" | grep -c '/dev/sd')
[ "$alive" = yes ] && [ "$c" = 2 ] && pass "after a killed run the next one works at once, while a collector of the killed run is still alive" \
  || fail "a killed run blocks the next one [collector of the killed run alive=$alive, disks read by the next run=$c of 2]"
xargs -r kill <"$D/slowpids" 2>/dev/null

# 3. a collector that ignores the time limit is ended
rm -rf "$D/run/inventory"; mkdir -p "$D/run/inventory"       # nothing left of the runs above
: >"$D/calls"; : >"$D/slowpids"; t0=$SECONDS
INV_SMART=$D/bin/smartctl-slow INV_ONLY=/dev/sdb INV_IGNORE_TERM=1 INV_SLEEP=10 SYNOHW_SMART_TIMEOUT=1 run; dur=$((SECONDS - t0))
h=$(head -1 "$D/run/inventory/smart-sdb.txt" 2>/dev/null)
[ "$dur" -le 8 ] && [[ $h == *" rc=137" ]] && ! kill -0 "$(head -1 "$D/slowpids")" 2>/dev/null \
  && pass "a collector that ignores the time limit is ended (1 s limit, the run took $dur s) and recorded as rc=137" \
  || fail "a collector that ignores the time limit was not ended [the run took $dur s for a 1 s limit; $h]"

# 4. a disk list that cannot be read removes nothing; one that can be read still removes the file of a vanished disk
: >"$D/calls"; run; echo old >"$D/run/inventory/smart-sdz.txt"
mv "$D/disks.ini" "$D/disks.away"; run
[ -s "$D/run/inventory/smart-sdb.txt" ] && [ -s "$D/run/inventory/smart-sdc.txt" ] && [ -e "$D/run/inventory/smart-sdz.txt" ] \
  && pass "a run that cannot read the disk list leaves the cached disk files alone" \
  || fail "a run that cannot read the disk list removed cached disk files [left: $(cd "$D/run/inventory" && echo smart-*)]"
mv "$D/disks.away" "$D/disks.ini"; run
[ -s "$D/run/inventory/smart-sdb.txt" ] && [ ! -e "$D/run/inventory/smart-sdz.txt" ] && pass "with the list readable again the file of a vanished disk is removed" \
  || fail "the file of a vanished disk was not removed [left: $(cd "$D/run/inventory" && echo smart-*)]"

# 5. a box without flock: the run still does its work and says that it is not protected
rm -rf "$D/run/inventory"; : >"$D/calls"; : >"$D/syslog"; SYNOHW_FLOCK=$D/bin/absent run
[ "$(grep -c '/dev/sd' "$D/calls")" = 2 ] && [ -s "$D/run/inventory/at" ] && grep -q 'flock not found' "$D/syslog" \
  && pass "without flock the run still reads both disks and says in the syslog that it is not protected" \
  || fail "without flock the run does not work or does not say so [disks read: $(grep -c '/dev/sd' "$D/calls") of 2, syslog: $(tr '\n' ';' <"$D/syslog")]"
exit $e
