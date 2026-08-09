<?php

namespace App\Support\Hr;

use Maatwebsite\Excel\Concerns\ToArray;

/**
 * Reads a spreadsheet as raw rows, header included. Excel::toArray() needs an import
 * instance to describe the shape it wants; we do our own header mapping and validation
 * in EmployeeImporter, so this deliberately does nothing but hand the rows back.
 */
class RawSheetImport implements ToArray
{
    public function array(array $rows): array
    {
        return $rows;
    }
}
