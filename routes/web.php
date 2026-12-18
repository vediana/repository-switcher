<?php

use App\Http\Controllers\Admin\ArticleController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/
Route::prefix('admin')->name('admin.')->group(function (): void {
    Route::resource('articles', ArticleController::class)->only(['index', 'show']);
    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('articles', [ArticleController::class, 'store'])->name('articles.store');
        Route::match(['put', 'patch'], 'articles/{articleId}', [ArticleController::class, 'update'])
            ->whereNumber('articleId')->name('articles.update');
        Route::delete('articles/{articleId}', [ArticleController::class, 'destroy'])
            ->whereNumber('articleId')->name('articles.destroy');
    });
});

Route::get('/', function () {
    return view('welcome');
});
