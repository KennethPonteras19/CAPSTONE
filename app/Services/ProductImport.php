<?php

namespace App\Services;

use App\Support\ProductClassification;
use Generator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Exception as SpreadsheetException;
use PhpOffice\PhpSpreadsheet\Reader\Xls;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;

class ProductImport
{
    private const REQUIRED_HEADERS = ['name', 'category', 'stock', 'stock_unit', 'price'];

    public function read(UploadedFile $file): array
    {
        $path = $file->getPathname();
        $rows = match (strtolower($file->getClientOriginalExtension())) {
            'xlsx' => $this->excelRows($path, new Xlsx),
            'xls' => $this->excelRows($path, new Xls),
            default => $this->csvRows($path),
        };

        $headers = null;
        $products = [];
        $errors = [];

        foreach ($rows as $line => $row) {
            $row = array_map(fn ($value) => trim((string) $value), $row);
            if ($headers === null) {
                $headers = array_map(
                    fn ($header) => str_replace(' ', '_', strtolower(trim(ltrim($header, "\xEF\xBB\xBF")))),
                    $row,
                );
                if (array_diff(self::REQUIRED_HEADERS, $headers) || count($headers) !== count(array_unique($headers))) {
                    $this->invalidFile('Use a header row with name, category, stock, stock_unit, and price. Optional columns are brand, reorder_threshold, category_group, and size.');
                }

                continue;
            }

            if (! array_filter($row, fn ($value) => $value !== '')) {
                continue;
            }
            if (count($row) !== count($headers)) {
                $errors[] = "Row {$line} has a different number of columns than the header.";
                continue;
            }

            $item = array_combine($headers, $row);
            if ($item['name'] === '') {
                $errors[] = "Row {$line} is missing a product name.";
                continue;
            }

            $stock = str_replace([',', '₱', '$', ' '], '', $item['stock']);
            $price = str_replace([',', '₱', '$', ' '], '', $item['price']);
            $threshold = filled($item['reorder_threshold'] ?? null) ? $item['reorder_threshold'] : '5';
            if (! is_numeric($stock) || (float) $stock < 0 || ! is_numeric($price) || (float) $price < 0
                || ! ctype_digit($threshold) || $item['category'] === '' || $item['stock_unit'] === '') {
                $errors[] = "Row {$line} has an invalid category, stock unit, stock, price, or reorder threshold.";
                continue;
            }

            $classification = [
                'category' => $item['category'],
                'category_group' => filled($item['category_group'] ?? null) ? $item['category_group'] : null,
                'size' => filled($item['size'] ?? null) ? $item['size'] : null,
            ];
            $validator = Validator::make($classification, ProductClassification::rules($classification['category_group'], $classification['category']));
            if ($validator->fails()) {
                $errors[] = "Row {$line}. ".$validator->errors()->first();
                continue;
            }

            $name = ProductClassification::displayName($item['name'], $classification['size']);
            if (mb_strlen($name) > 255) {
                $errors[] = "Row {$line} has a product name and size longer than 255 characters.";
                continue;
            }

            $products[] = $classification + [
                'name' => $name,
                'brand' => filled($item['brand'] ?? null) ? $item['brand'] : null,
                'stock' => (float) $stock,
                'stock_unit' => $item['stock_unit'],
                'price' => (float) $price,
                'reorder_threshold' => (int) $threshold,
                'status' => $stock <= 0 ? 'Out of Stock' : ($stock <= $threshold ? 'Low Stock' : 'Available'),
            ];
        }

        if ($errors !== []) {
            $this->invalidFile(implode(' ', $errors));
        }
        if ($products === []) {
            $this->invalidFile('Add at least one product row below the column headers.');
        }

        return $products;
    }

    private function csvRows(string $path): Generator
    {
        $handle = fopen($path, 'r');
        if ($handle === false) {
            $this->invalidFile('The CSV file could not be read.');
        }

        try {
            for ($line = 1; ($row = fgetcsv($handle, escape: '')) !== false; $line++) {
                yield $line => $row;
            }
        } finally {
            fclose($handle);
        }
    }

    private function excelRows(string $path, Xls|Xlsx $reader): Generator
    {
        try {
            $reader->setReadDataOnly(true);
            $reader->setReadEmptyCells(false);
            $firstSheet = $reader->listWorksheetNames($path)[0] ?? null;
            if ($firstSheet === null) {
                $this->invalidFile('The Excel workbook is missing a worksheet.');
            }
            $reader->setLoadSheetsOnly($firstSheet);
            $workbook = $reader->load($path);
        } catch (SpreadsheetException) {
            $this->invalidFile('The Excel file could not be read. Save it as an .xlsx or .xls workbook and try again.');
        }

        try {
            $sheet = $workbook->getSheet(0);
            $columnCount = Coordinate::columnIndexFromString($sheet->getHighestDataColumn(1));
            $blankRow = array_fill(0, $columnCount, null);
            $line = 1;
            $values = $blankRow;

            foreach ($sheet->getCellCollection()->getSortedCoordinates() as $address) {
                [$column, $row] = Coordinate::indexesFromString($address);
                if ($row !== $line) {
                    yield $line => $values;
                    $values = $blankRow;
                    $line = $row;
                }

                if ($column <= $columnCount) {
                    $cell = $sheet->getCell($address);
                    $values[$column - 1] = $cell->getDataType() === DataType::TYPE_FORMULA
                        ? $cell->getOldCalculatedValue()
                        : $cell->getValue();
                }
            }

            yield $line => $values;
        } finally {
            $workbook->disconnectWorksheets();
        }
    }

    private function invalidFile(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message])->errorBag('productImport');
    }
}
