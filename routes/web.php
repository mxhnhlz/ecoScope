<?php

use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\MapController;
use App\Http\Controllers\ObservationController;
use App\Http\Controllers\SpeciesController;
use Illuminate\Support\Facades\Route;

// Главная страница — аналитическая панель
Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

// Каталог наблюдений
Route::get('/observations', [ObservationController::class, 'index'])->name('observations.index');
Route::get('/observations/export', [ObservationController::class, 'export'])->name('observations.export');
Route::get('/observations/{observation}', [ObservationController::class, 'show'])->name('observations.show');
Route::post('/observations/{observation}/favorite', [ObservationController::class, 'toggleFavorite'])->name('observations.favorite');

// Каталог видов
Route::get('/species', [SpeciesController::class, 'index'])->name('species.index');
Route::get('/species/suggest', [SpeciesController::class, 'suggest'])->middleware('throttle:120,1')->name('species.suggest');
Route::get('/species/{species}', [SpeciesController::class, 'show'])->name('species.show');
Route::post('/species/{species}/favorite', [SpeciesController::class, 'toggleFavorite'])->name('species.favorite');
Route::post('/species/{species}/names', [SpeciesController::class, 'refreshNames'])->name('species.names');

// Поиск таксонов и импорт из GBIF (не чаще 10 запусков импорта в минуту)
Route::get('/import', [ImportController::class, 'index'])->name('import.index');
Route::post('/import', [ImportController::class, 'store'])->middleware('throttle:10,1')->name('import.store');

// Статистика и сохранённые отчёты
Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics.index');
Route::get('/analytics/data', [AnalyticsController::class, 'data'])->name('analytics.data');
Route::get('/analytics/compare', [AnalyticsController::class, 'compare'])->name('analytics.compare');
Route::get('/analytics/trends', [AnalyticsController::class, 'trends'])->name('analytics.trends');
Route::get('/analytics/geography', [AnalyticsController::class, 'geography'])->name('analytics.geography');
Route::get('/analytics/quality', [AnalyticsController::class, 'quality'])->name('analytics.quality');
Route::get('/analytics/export', [AnalyticsController::class, 'export'])->name('analytics.export');
Route::post('/analytics/saved', [AnalyticsController::class, 'save'])->name('analytics.save');
Route::delete('/analytics/saved/{savedAnalysis}', [AnalyticsController::class, 'destroy'])->name('analytics.destroy');

// Карта
Route::get('/map', [MapController::class, 'index'])->name('map.index');
Route::get('/map/points', [MapController::class, 'points'])->name('map.points');

// Избранное и страница «О проекте»
Route::get('/favorites', [FavoriteController::class, 'index'])->name('favorites.index');
Route::view('/about', 'about')->name('about');
