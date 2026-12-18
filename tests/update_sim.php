<?php
/* tests/update_sim.php CFG [KEY=VALUE ...] - what Unraid's /update.php does to a flat plugin cfg on Apply (2026.12.18b, F107).
 * Unraid webgui emhttp/update.php:82 re-reads the whole file with parse_ini_file($file, $section) in its normal mode, :102 sets
 * the posted keys, :103 writes every key back as KEY="value" (no #cleanup on our forms, so empty values are written too).
 * Same three steps here, without the page output and the #command part. Written: 2026-12-18. */
$file = $argv[1];
$keys = is_file($file) ? (parse_ini_file($file, false) ?: []) : [];
foreach (array_slice($argv, 2) as $kv) { [$k, $v] = explode('=', $kv, 2); $keys[$k] = $v; }
$text = '';
foreach ($keys as $key => $value) $text .= "$key=\"$value\"\n";
if (file_put_contents($file, $text) === false) { fwrite(STDERR, "update_sim: cannot write $file\n"); exit(1); }
