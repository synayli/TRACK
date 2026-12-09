<?php

require __DIR__ . '/vendor/autoload.php';

$files = [
    'internal' => __DIR__ . '/storage/app/templates/audit-findings-internal-template.xlsx',
    'external' => __DIR__ . '/storage/app/templates/audit-findings-external-template.xlsx',
];

foreach ($files as $type => $path) {
    $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);

    echo "\n=== " . strtoupper($type) . " TEMPLATE ===\n";

    foreach ($book->getAllSheets() as $sheet) {
        echo "\nWorksheet: " . $sheet->getTitle() . "\n";

        for ($row = 1; $row <= 4; $row++) {
            echo "Row {$row}: ";
            print_r($sheet->rangeToArray("A{$row}:J{$row}", null, true, false));
        }
    }
}
