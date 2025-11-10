<?php

use App\Http\Controllers\CsvUploadController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/', [CsvUploadController::class, 'index'])->name('csv-upload.index');
Route::post('/csv-upload', [CsvUploadController::class, 'store'])->name('csv-upload.store');
Route::get('/api/csv-uploads', [CsvUploadController::class, 'history'])->name('csv-upload.history');
Route::get('/api/csv-uploads/{id}/status', [CsvUploadController::class, 'status'])->name('csv-upload.status');
