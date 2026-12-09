<?php

require __DIR__ . '/vendor/autoload.php';

$book = \PhpOffice\PhpSpreadsheet\IOFactory::load(
    __DIR__ . '/storage/app/templates/audit-findings-external-template.xlsx'
);

foreach ($book->getAllSheets() as $sheet) {
    print_r([
        'sheet' => $sheet->getTitle(),
        'highest_row' => $sheet->getHighestRow(),
        'highest_column' => $sheet->getHighestColumn(),
        'dimension' => $sheet->calculateWorksheetDimension(),
    ]);
}

$book->disconnectWorksheets();

