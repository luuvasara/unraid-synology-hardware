<?php
/* Offline tests for the hardware report anonymiser (include/synohw-anon.php) and the report endpoint (include/report.php).
 * Written: 2026-10-26 (2026.10.26b). usage: php report_test.php <plugin-dir> <scratch-dir> <fixture-dir (mkfixture.py normal + ov-normal.json)>
 * Planted values of every kind go through the anonymiser; none may survive (case-insensitive search), the same value must get the
 * same placeholder, and harmless look-alikes (PCI addresses, ids, times, versions) must be kept. */
$plug = $argv[1]; $tmp = $argv[2];
$fails = 0;
function ok($name, $cond, $detail = '') { global $fails; echo ($cond ? 'PASS ' : 'FAIL ') . $name . (!$cond && $detail !== '' ? "  [$detail]" : '') . "\n"; if (!$cond) $fails++; }
$warnings = [];
set_error_handler(function ($no, $str, $file, $line) use (&$warnings) { $warnings[] = "$str at " . basename($file) . ":$line"; return true; });
require "$plug/include/synohw-status.php";
require_once "$plug/include/synohw-anon.php";

// ---- a fake box: ini files, usb serials, DMI, DOM vender serial, hostname, passwd, by-label ----
$B = "$tmp/box"; @mkdir($B, 0755, true);
$w = function ($f, $c) { if (!is_dir(dirname($f))) mkdir(dirname($f), 0755, true); file_put_contents($f, $c); };
$w("$B/disks.ini", "[\"disk1\"]\nname=\"disk1\"\ndevice=\"sdd\"\nid=\"WDC_WD1003FZEX-00MK2A0_WD-PLANTDISK01\"\n[\"flash\"]\nname=\"flash\"\ndevice=\"sda\"\nid=\"Kingston_DT_Ultimate_G3_PLANTFLASH0000AA00-0:0\"\n");
$w("$B/devs.ini", "[\"dev1\"]\nname=\"dev1\"\ndevice=\"sdb\"\nid=\"Synology_DiskStation_PLANTDOM0E41626-0:0\"\n[\"dev2\"]\nname=\"dev2\"\ndevice=\"sdc\"\nid=\"ST1000DM003-1CH162_PLANTZ9X9\"\n");
$w("$B/usb/1-1/serial", "PLANTUSBSER9\n"); $w("$B/usb/usb1/serial", "0000:00:16.0\n");
$w("$B/dmi/product_serial", "PLANTDMIPS\n"); $w("$B/dmi/board_serial", "PLANTDMIBS\n"); $w("$B/dmi/product_uuid", "PLANTUUI-D000-1111-2222-333344445555\n");
$w("$B/dx/host21/pmp_serial", "PLANTPMPSER\n");
$w("$B/run/macs", "mac 1 00:11:32:aa:bb:01\nsn PLANTVENDERSN\n");
$w("$B/hostname", "plantnas\n");
$w("$B/passwd", "root:x:0:0::/root:/bin/bash\nnobody:x:65534:65534::/:/bin/false\nplantuser:x:1000:100::/home/plantuser:/bin/false\n");
@mkdir("$B/bylabel", 0755, true); touch("$B/bylabel/PLANTLABEL"); touch("$B/bylabel/my\\x20disk");
$p = ['disks_ini' => "$B/disks.ini", 'devs_ini' => "$B/devs.ini", 'usbdev' => "$B/usb", 'dmi' => "$B/dmi", 'dxsys' => "$B/dx", 'run' => "$B/run",
      'hostname' => "$B/hostname", 'passwd' => "$B/passwd", 'bylabel' => "$B/bylabel"];
$k = synohw_anon_known($p);
ok('known values: disk, flash, DOM, USB, DMI, PMP and vender serials; hostname; uid>=1000 user; labels; DMI UUID',
   !array_diff(['WD-PLANTDISK01', 'PLANTFLASH0000AA00', 'PLANTDOM0E41626', 'PLANTZ9X9', 'PLANTUSBSER9', 'PLANTDMIPS', 'PLANTDMIBS', 'PLANTPMPSER', 'PLANTVENDERSN'], $k['serial'])
   && in_array('plantnas', $k['host'], true) && $k['user'] === ['plantuser'] && in_array('PLANTLABEL', $k['label'], true) && in_array('my disk', $k['label'], true)
   && !in_array('0000:00:16.0', $k['serial'], true) && !in_array('root', $k['user'], true), json_encode($k));

$planted = [
  // known values (pass 1)
  'WD-PLANTDISK01', 'PLANTFLASH0000AA00', 'PLANTDOM0E41626', 'PLANTZ9X9', 'PLANTUSBSER9', 'PLANTDMIPS', 'PLANTDMIBS', 'PLANTPMPSER', 'PLANTVENDERSN',
  'plantnas', 'plantuser', 'PLANTLABEL', 'my disk', 'PLANTUUI-D000-1111-2222-333344445555',
  // pattern values (pass 2), unknown in advance
  '00:11:32:aa:bb:01', '00-11-32-AA-BB-02', '0a:1b:2c:3d:4e:5f', '0x50014ee2b5c1a3b4', 'wwn-0x5000c500a1b2c3d4', 'naa.5000c500a1b2c3d5', '5 0014ee 2b5c1a3b9',
  '6f1c2b3a-4d5e-4f60-8a7b-9c0d1e2f3a4b', 'A1B2C3D4-01', '1234-ABCD', 'PATTLABEL1', 'Spaced Label',
  '198.51.100.143', '10.0.0.7', '198.51.100.0/24', 'fe80::211:32ff:feaa:bb01', '2001:db8:85a3::8a2e:370:7334', '2001:0db8:0000:0000:0000:ff00:0042:8329',
  'PATTSERIAL77', 'PATTSER88', 'XYZPATT99', 'PATTSN4242', 'PATTDMI5',
];
$raw = <<<TXT
### DMI
product_serial: PLANTDMIPS
board_serial: PLANTDMIBS
product_uuid: PLANTUUI-D000-1111-2222-333344445555
### disks
disk1 WDC_WD1003FZEX-00MK2A0_WD-PLANTDISK01 (sdd) and wd-plantdisk01 lower case
flash Kingston_DT_Ultimate_G3_PLANTFLASH0000AA00-0:0
dev2 ST1000DM003-1CH162_PLANTZ9X9 (sdc)
DOM Synology_DiskStation_PLANTDOM0E41626-0:0, vender SN=PLANTVENDERSN,CHK=12
usb 1-1: SerialNumber: PLANTUSBSER9
usb 2-3: SerialNumber: PATTSERIAL77
Serial Number:    PATTSER88
serial=XYZPATT99 SN=PATTSN4242 chassis_serial: PATTDMI5
host21 pmp_serial: PLANTPMPSER
LU WWN Device Id: 5 0014ee 2b5c1a3b9
by-id wwn-0x5000c500a1b2c3d4 and 0x50014ee2b5c1a3b4, naa.5000c500a1b2c3d5
### net
eth0: 00:11:32:aa:bb:01 perm 00:11:32:aa:bb:01, eth1 00-11-32-AA-BB-02, other 0A:1B:2C:3D:4E:5F
inet 198.51.100.143/24 gw 10.0.0.7 net 198.51.100.0/24, loopback 127.0.0.1, any 0.0.0.0
inet6 fe80::211:32ff:feaa:bb01/64 and 2001:db8:85a3::8a2e:370:7334 and 2001:0db8:0000:0000:0000:ff00:0042:8329
### fs
/dev/sdd1: UUID="6f1c2b3a-4d5e-4f60-8a7b-9c0d1e2f3a4b" PARTUUID="A1B2C3D4-01" LABEL="PATTLABEL1"
/dev/sda1: UUID="1234-ABCD" LABEL="Spaced Label" (by-label PLANTLABEL, my disk)
### host
hostname plantnas.local (PLANTNAS), user plantuser owns /home/plantuser
### harmless, must stay
00:1f.2 SATA controller [0106]: Intel Corporation Atom processor C2000 AHCI SATA3 Controller [8086:1f22] (rev 02)
-[0000:00]-+-00.0  Intel Corporation Atom processor C2000 SoC Transaction Router [8086:1f0c]
ata21.01: ATA-9: WDC WD1003FZEX-00MK2A0, 01.01A01, max UDMA/133 at 12:25:00, kernel 6.18.58, gscr_1: 0x0000a00e
unraid: 7.3.4 BIOS M.211 MohonPeak 05.04.12, model DS2415+, ttyS1 port:000002F8 irq:3, root user
TXT;
foreach ($planted as $v) if (stripos($raw, $v) === false) { ok("fixture contains planted $v", false); }
[$out, $n] = synohw_anonymise($raw, $k);
$surv = array_values(array_filter($planted, fn($v) => stripos($out, $v) !== false));
ok('no planted serial, MAC, WWN, UUID, PARTUUID, label, hostname, IPv4, IPv6 or user name survives (' . count($planted) . ' planted values)', !$surv, implode(', ', $surv) . "\n" . $out);
// placeholders stable
preg_match_all('/eth0: (<mac-\d+>) perm (<mac-\d+>)/', $out, $m);
ok('the same value gets the same placeholder (MAC twice; serial in two cases)', ($m[1][0] ?? 'a') === ($m[2][0] ?? 'b') && preg_match('/(<serial-\d+>) \(sdd\) and (<serial-\d+>) lower/', $out, $m2) && $m2[1] === $m2[2], $out);
ok('different values get different placeholders (three MACs -> <mac-1>, <mac-2>, <mac-3>)', strpos($out, '<mac-1>') !== false && strpos($out, '<mac-2>') !== false && strpos($out, '<mac-3>') !== false, $out);
ok('counts per category returned', ($n['mac'] ?? 0) === 3 && ($n['host'] ?? 0) >= 1 && ($n['user'] ?? 0) === 1 && ($n['ip'] ?? 0) === 3 && ($n['ipv6'] ?? 0) === 3, json_encode($n));
foreach (['00:1f.2', '[8086:1f22]', '(rev 02)', '-[0000:00]-+-00.0', '[8086:1f0c]', 'ata21.01', '01.01A01', '12:25:00', '6.18.58', '0x0000a00e', '7.3.4', 'M.211', '05.04.12', 'DS2415+', 'port:000002F8', '127.0.0.1', '0.0.0.0', 'root user', 'WDC_WD1003FZEX-00MK2A0_'] as $keep)
  if (strpos($out, $keep) === false) ok("harmless text kept: $keep", false, $out);
ok('harmless look-alikes kept (PCI addresses and ids, revisions, ata ports, firmware revisions, times, versions, register values, loopback)', true);
// mutation check: with the anonymiser bypassed, the same assertion must fail (the check can fail)
$surv0 = array_filter($planted, fn($v) => stripos($raw, $v) !== false);
ok('control: the raw text fails the survival check (' . count($surv0) . ' of ' . count($planted) . ' present)', count($surv0) === count($planted));
// placeholders are not re-anonymised, idempotent on a second pass
[$out2] = synohw_anonymise($out, $k);
ok('a second pass changes nothing (placeholders are left alone)', $out2 === $out, substr($out2, 0, 400));

// ---- every form a disk id can take in disks.ini / devs.ini (2026.12.11c) ----
// The id is "<model>_<serial>", and Unraid adds "_3<wwn>" (18 characters) for disks that report a WWN; USB ids end in "-0:0".
// Before, the text after the LAST underscore was taken as the serial: with a WWN suffix that is the WWN, and the real serial
// stayed in the report's bay lines (which print the id without the suffix, as the Main page does). An id that has no
// serial part to tell from the model (no underscore, a part shorter than 6 characters) must be replaced whole.
$forms = [   // id => what must not be readable afterwards (example values only)
  'ST4000VN008-2DR166_EXSERIAL0B01_35000c500a1b2c3d4'              => ['EXSERIAL0B01', '5000c500a1b2c3d4'],       // SATA/SAS with the WWN suffix
  'WDC_WD40EFRX-68N32N0_WD-EXSERIAL0C02'                           => ['WD-EXSERIAL0C02'],                         // SATA without
  'Samsung_SSD_980_PRO_1TB_EXNVME0SERIAL06'                        => ['EXNVME0SERIAL06'],                         // NVMe
  'JMicron_Generic_EXUSB0123456789-0:0'                            => ['EXUSB0123456789'],                         // USB bridge, LUN 0
  'ASMT_2115_EXUSBLUN1SERIAL-0:1'                                  => ['EXUSBLUN1SERIAL'],                         // USB bridge, LUN 1
  'WD_BLACK_SN850X_2000GB_EX0D3'                                   => ['EX0D3', 'WD_BLACK_SN850X_2000GB_EX0D3'],   // serial part shorter than 6
  'EXAMPLEDISKIDE04'                                               => ['EXAMPLEDISKIDE04'],                        // no underscore at all
  'TOSHIBA_MG10_EX5_35000039ab8c0d1e2'                             => ['EX5_', 'TOSHIBA_MG10_EX5', '5000039ab8c0d1e2'],   // short serial part and a WWN suffix
  'EXMODEL_EXSERIAL0009_3600508b1001c0123456789abcdef0123'         => ['EXSERIAL0009', '600508b1001c0123456789abcdef0123'],  // 32-digit WWN suffix
  'Example_Model_'                                                 => ['Example_Model_'],                          // empty serial part
  'EXMODEL_EXSERIAL0010_3EXNOTHEX01234567'                         => ['EXSERIAL0010', 'EXNOTHEX01234567'],        // 18 characters that Unraid's my_id() drops, not hex
];
$I = "$tmp/ids"; $ini = ''; $i = 0;
foreach ($forms as $id => $gone) { $i++; $ini .= "[\"disk$i\"]\nname=\"disk$i\"\ndevice=\"sd" . chr(96 + $i) . "\"\nid=\"$id\"\n"; }
$w("$I/disks.ini", $ini);
$kid = synohw_anon_known(['disks_ini' => "$I/disks.ini", 'devs_ini' => "$I/none.ini", 'usbdev' => "$I/none", 'dmi' => "$I/none", 'dxsys' => "$I/none", 'run' => "$I/none",
                          'hostname' => "$I/none", 'passwd' => "$I/none", 'bylabel' => "$I/none"]);
$txt = ''; $must = [];
foreach ($forms as $id => $gone) {
  $bare = preg_replace('/-\d+:\d+$/', '', $id);
  // the forms the id is printed in: as the ini has it, as the bay lines print it (synohw_unraid_id), as /dev/disk/by-id has it
  $txt .= "ini id=\"$id\"\nbay DS 1: sdx " . synohw_unraid_id($id) . " | disk1 | 30 °C | off\nby-id ata-$bare-part1 nvme-$bare usb-$id lower " . strtolower($bare) . "\n";
  foreach ($gone as $g) $must[] = $g;
  if (preg_match('/_3([0-9a-f]{16}|[0-9a-f]{32})$/', $bare, $m)) $txt .= "by-id scsi-3{$m[1]} wwn-0x{$m[1]} bare {$m[1]}\n";
}
foreach ($must as $v) if (stripos($txt, $v) === false) ok("id forms: the text contains $v before anonymising", false);
[$oid] = synohw_anonymise($txt, $kid);
$left = array_values(array_filter($must, fn($v) => stripos($oid, $v) !== false));
ok('disk ids of every form (WWN suffix, none, NVMe, USB bridge, short or missing serial part, 32-digit and non-hex suffix): no serial, WWN or unsplit id survives (' . count($must) . ' values)',
   !$left, implode(', ', $left) . "\n" . $oid);
ok('disk ids: the model part of an id that can be split is kept (ST4000VN008-2DR166, WDC_WD40EFRX-68N32N0, Samsung_SSD_980_PRO_1TB, JMicron_Generic)',
   strpos($oid, 'ST4000VN008-2DR166_<serial-') !== false && strpos($oid, 'WDC_WD40EFRX-68N32N0_<serial-') !== false && strpos($oid, 'Samsung_SSD_980_PRO_1TB_<serial-') !== false
   && strpos($oid, 'JMicron_Generic_<serial-') !== false, $oid);
ok('disk ids: an id without a usable serial part is replaced whole (<id-N>), and a WWN suffix becomes <wwn-N>',
   preg_match('/bay DS 1: sdx <id-\d+> \|/', $oid) === 1 && preg_match('/scsi-<wwn-\d+> /', $oid) === 1 && strpos($oid, 'MG10') === false, $oid);

// the same through the endpoint: report.php with a fixture box whose five array disks carry five of the forms
$fx = $argv[3] ?? '';
$ov = is_file("$fx/ov-normal.json") ? json_decode((string)file_get_contents("$fx/ov-normal.json"), true) : null;
if (!is_array($ov)) ok('report.php with fixture disk ids: fixture ov-normal.json given as the third argument', false, $fx);
else {
  $five = ['ST4000VN008-2DR166_EXSERIAL0B01_35000c500a1b2c3d4', 'WDC_WD40EFRX-68N32N0_WD-EXSERIAL0C02', 'WD_BLACK_SN850X_2000GB_EX0D3', 'EXAMPLEDISKIDE04', 'TOSHIBA_MG10_EX5_35000039ab8c0d1e2'];
  $n5 = 0;
  $ini5 = preg_replace_callback('/^id="[^"]*"$/m', function ($m) use ($five, &$n5) { return 'id="' . $five[$n5++ % 5] . '"'; }, (string)file_get_contents($ov['disks_ini']));
  $w("$I/e2e-disks.ini", $ini5);
  $ov['disks_ini'] = "$I/e2e-disks.ini";
  $w("$I/ov.json", json_encode($ov));
  $j = json_decode((string)shell_exec('php -r ' . escapeshellarg('$GLOBALS["synohw_path_override"]=json_decode(file_get_contents($argv[1]),true); $_SERVER["REQUEST_METHOD"]="POST"; $_POST=["action"=>"collect"]; require $argv[2];')
                                      . ' ' . escapeshellarg("$I/ov.json") . ' ' . escapeshellarg($ep_report = "$plug/include/report.php") . ' 2>&1'), true);
  $t5 = is_array($j) && ($j['ok'] ?? false) === true ? (string)$j['text'] : '';
  $bay = preg_match_all('/^bay D[SX] \d+: sd[b-f] /m', $t5);
  $gone5 = ['EXSERIAL0B01', '5000c500a1b2c3d4', 'EXSERIAL0C02', 'EX0D3', 'EXAMPLEDISKIDE04', 'EX5', 'MG10', '5000039ab8c0d1e2'];
  $left5 = array_values(array_filter($gone5, fn($v) => stripos($t5, $v) !== false));
  ok('report.php with the five id forms on the fixture box: the bay lines are there (' . $n5 . ' ids set, ' . $bay . ' bay lines) and no serial, WWN or unsplit id is readable',
     $n5 === 5 && $bay === 5 && !$left5, implode(', ', $left5) . "\n" . implode("\n", preg_grep('/^bay /', explode("\n", $t5))) . ($t5 === '' ? var_export($j, true) : ''));
}

// ---- report.php: GET 405; unknown action 400 ----
$ep = "$plug/include/report.php";
$g = shell_exec('php -r ' . escapeshellarg('$_SERVER["REQUEST_METHOD"]="GET"; require "' . $ep . '";') . ' 2>&1');
$b = json_decode((string)shell_exec('php -r ' . escapeshellarg('$_SERVER["REQUEST_METHOD"]="POST"; $_POST=["action"=>"x"]; require "' . $ep . '";') . ' 2>&1'), true);
ok('report.php: GET answers nothing (405); an unknown action is refused', ($g === null || $g === '') && is_array($b) && $b['ok'] === false, var_export([$g, $b], true));

// ---- the real collector on this machine (build host): its own hostname, MACs and IPs must not survive ----
$fix = getenv('SYNOHW_UEFI1_FIXTURE');
$raw = (string)shell_exec('SYNOHW_UEFI1=' . escapeshellarg((string)$fix) . ' timeout 120 bash ' . escapeshellarg("$plug/scripts/synohw-report") . ' 2>&1');
$k2 = synohw_anon_known(['disks_ini' => '/nonexistent', 'devs_ini' => '/nonexistent', 'run' => "$tmp/none"]);
[$o2] = synohw_anonymise($raw . "\nhostname " . gethostname() . "\n", $k2);
$mine = [gethostname()];
foreach (glob('/sys/class/net/*/address') as $f) { $a = trim(file_get_contents($f)); if ($a !== '00:00:00:00:00:00' && $a !== '') $mine[] = $a; }
foreach (preg_split('/\s+/', trim((string)shell_exec('hostname -I 2>/dev/null'))) as $ip) if ($ip !== '') $mine[] = $ip;
$left = array_filter($mine, fn($v) => stripos($o2, $v) !== false);
ok('collector on this machine: sections present, BIOS from the BVDT fixture, own hostname/MACs/IPs (' . count($mine) . ') gone after anonymising',
   strpos($raw, '### lspci -nn') !== false && strpos($raw, '### dmesg (relevant lines)') !== false && strpos($raw, 'M.211 MohonPeak 05.04.12') !== false && !$left, implode(', ', $left));
ok('collector: no write to a tty or disk command in the script (no smartctl/hdparm/echo > /dev)', !preg_match('#\b(smartctl|hdparm|sg_)\b|>\s*/dev/(tty|sd)#', preg_replace('/^\s*#.*$/m', '', file_get_contents("$plug/scripts/synohw-report"))));

// a PCRE error inside the anonymiser (here: the backtrack limit set to 1): preg_replace_callback() returns null then, and
// the text went on as '' (an empty report shown as collected). The report must stop instead.
$pl = [ini_get('pcre.jit'), ini_get('pcre.backtrack_limit')];
$perr = function (array $known) {
  $r = ['thrown' => null, 'text' => 'not returned'];
  ini_set('pcre.jit', '0'); ini_set('pcre.backtrack_limit', '1');
  try { [$r['text']] = synohw_anonymise(str_repeat("an example line, host EXHOSTNAME01 at 00:11:22:33:44:55 and fe80::1, serial: EX1234567\n", 20), $known); }
  catch (Throwable $e) { $r['thrown'] = $e->getMessage(); }
  return $r;
};
$pa = $perr(['host' => ['EXHOSTNAME01']]); $pb = $perr([]);
ini_set('pcre.jit', (string)$pl[0]); ini_set('pcre.backtrack_limit', (string)$pl[1]);
ok('a pattern error at a known value stops the report instead of giving an empty or partly masked one',
   $pa['thrown'] !== null && strpos($pa['thrown'], 'known value') !== false, var_export($pa, true));
ok('a pattern error at one of the fixed patterns stops the report instead of giving an empty or partly masked one',
   $pb['thrown'] !== null && strpos($pb['thrown'], 'known value') === false, var_export($pb, true));
ok('with the limit back, the anonymiser works as before', synohw_anonymise("host EXHOSTNAME01\n", ['host' => ['EXHOSTNAME01']])[0] === "host <host-1>\n");

ok('no PHP notice or warning', !$warnings, implode('; ', array_slice($warnings, 0, 5)));
exit($fails ? 1 : 0);
