<?php

namespace App\Http\Controllers;

use App\Services\CsvTransfer;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DataExportController
{
    public function __invoke(CsvTransfer $csv): StreamedResponse
    {
        return $csv->export();
    }
}