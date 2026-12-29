<?php

use App\Modules\Core\Services\Backup;
use Illuminate\Support\Facades\Artisan;

Artisan::command('erp:backup {file}', function (Backup $backup) {
    $backup->write($this->argument('file'));
    $this->info('Backup written: '.$this->argument('file'));
})->purpose('Write a full compressed database backup');

Artisan::command('erp:restore {file} {--force}', function (Backup $backup) {
    if (! $this->option('force') && ! $this->confirm('This replaces ALL current data. Continue?')) {
        return 1;
    }
    $this->info($backup->restore($this->argument('file')).' statements restored');
})->purpose('Replace the database with a backup file');
