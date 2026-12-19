<?php

// Renders a SQLite report with the library that bin/majorsilence-reporting-install installed.
//   php tests/bundled-smoke.php <path to a Reporting checkout>

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

$root = (string) realpath($argv[1]);
$report = new MajorsilenceReporting\ReportNative(
    MajorsilenceReporting\RdlLibrary::load(),
    "$root/ReportTests/Reports/PushedDataCalculatedFieldTest.rdl"
);
$report->set_connection_string("Data Source=$root/Examples/northwindEF.db");
$csv = $report->export_to_memory('csv');
if (!str_contains($csv, 'ALFKI')) {
    fwrite(STDERR, 'the report has no data: ' . var_export($csv, true) . PHP_EOL);
    exit(1);
}
echo 'ok', PHP_EOL;
