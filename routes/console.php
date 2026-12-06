<?php

use App\Models\IdempotencyKey;
use App\Services\Import\ImportPhotos;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('model:prune', ['--model' => [IdempotencyKey::class]])->daily();
Schedule::call(fn () => app(ImportPhotos::class)->prune())->name('imports:prune-photos')->daily();
Schedule::call(fn () => Artisan::queue('recipes:fetch-missing-videos')->onQueue('imports'))
    ->name('recipes:fetch-missing-videos')
    ->weekly();
Schedule::call(fn () => Artisan::queue('recipes:fetch-missing-captions')->onQueue('imports'))
    ->name('recipes:fetch-missing-captions')
    ->weekly();
Schedule::call(fn () => Artisan::queue('recipes:convert-videos')->onQueue('imports'))
    ->name('recipes:convert-videos')
    ->weekly();
