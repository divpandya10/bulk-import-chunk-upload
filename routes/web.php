<?php

use App\Http\Controllers\BulkImportController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('bulk-import');
});

Route::get('/download/mock-csv', [BulkImportController::class, 'downloadMockCsv'])->name('download.mock.csv');
