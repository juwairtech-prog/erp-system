<?php

use App\Modules\Core\Services\Backup;
use App\Modules\Core\Services\BackupRunner;
use App\Modules\Platform\Models\Company;
use App\Modules\Platform\Services\Companies;
use App\Modules\Platform\Services\Tenancy;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('erp:migrate', function (Companies $companies) {
    foreach ($companies->migrateAll() as $code) {
        $this->info("Ready: $code");
    }
})->purpose('Update the platform database and every company database');

Artisan::command('erp:backup {file} {--company=main}', function (Backup $backup, Tenancy $tenancy) {
    $tenancy->run(Company::where('code', $this->option('company'))->sole(), fn () => $backup->write($this->argument('file')));
    $this->info('Backup written: '.$this->argument('file'));
})->purpose('Write a full compressed database backup');

Artisan::command('erp:restore {file} {--company=main} {--force}', function (Backup $backup, Tenancy $tenancy) {
    if (! $this->option('force') && ! $this->confirm('This replaces ALL current data of this company. Continue?')) {
        return 1;
    }
    $this->info($tenancy->run(Company::where('code', $this->option('company'))->sole(), fn () => $backup->restore($this->argument('file'))).' statements restored');
})->purpose('Replace the database with a backup file');

Artisan::command('erp:nightly-backup', function (Tenancy $tenancy) {
    // خطأ شركة لا يوقف نسخ غيرها
    foreach (Company::where('is_ready', true)->orderBy('id')->get() as $company) {
        rescue(fn () => $tenancy->run($company, function () use ($company) {
            $runner = app(BackupRunner::class);
            if ($runner->target()) {
                $this->info("$company->code: ".($runner->run() ? 'ok' : 'failed'));
            }
        }));
    }
})->purpose('Back up every company that chose a server destination');

Schedule::command('erp:nightly-backup')->dailyAt('02:30')->withoutOverlapping(180);
