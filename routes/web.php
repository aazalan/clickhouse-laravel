<?php

use App\Http\Middleware\RecordPageViewMiddleware;
use Illuminate\Support\Facades\Route;

Route::middleware(RecordPageViewMiddleware::class)->group(function () {
    Route::view('/', 'page', ['title' => 'Главная']);
    Route::view('/docs', 'page', ['title' => 'Документация']);
    Route::view('/docs/getting-started', 'page', ['title' => 'Быстрый старт']);
    Route::view('/pricing', 'page', ['title' => 'Тарифы']);
    Route::view('/blog', 'page', ['title' => 'Блог']);
});
