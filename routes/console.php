<?php

use App\Modules\Core\Services\Backup;
use App\Modules\Core\Services\BackupRunner;
use App\Modules\Platform\Models\Company;
use App\Modules\Platform\Services\Companies;
use App\Modules\Platform\Services\Offsite;
use App\Modules\Platform\Services\Tenancy;
use App\Modules\Platform\Services\Transfer;
use App\Modules\Platform\Services\Updates;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('erp:migrate', function (Companies $companies) {
    foreach ($companies->migrateAll() as $code) {
        $this->info("Ready: $code");
    }
    app(Updates::class)->record();
})->purpose('Update the platform database and every company database');

Artisan::command('erp:before-update', function (Updates $updates) {
    $dir = $updates->snapshot();
    $this->info($dir ? "Copies before update: $dir" : 'No copy needed');
})->purpose('Copy every database to the server disk before a new version changes tables');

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

Artisan::command('erp:offsite', function (Offsite $offsite) {
    if ($offsite->ready()) {
        $this->info($offsite->run() ? 'ok' : 'failed');
    }
})->purpose('Encrypted copy of every company outside this server');

Artisan::command('erp:offsite-files', function (Offsite $offsite) {
    $this->info($offsite->restoreFiles().' files restored');
})->purpose('Bring missing attachments back from the off-site copy');

Artisan::command('erp:export {file} {--password=}', function (Transfer $transfer) {
    $transfer->export($this->argument('file'), $this->option('password') ?: ($this->secret('Password for the file') ?: throw new RuntimeException('A password is required')));
    $this->info('Written: '.$this->argument('file'));
})->purpose('One encrypted file with every company, attachments and the system key');

Artisan::command('erp:import {file} {--password=} {--force}', function (Transfer $transfer) {
    if (! $this->option('force') && ! $transfer->isEmpty() && ! $this->confirm('This system already has data. ALL of it will be replaced. Continue?')) {
        return 1;
    }
    $r = $transfer->import($this->argument('file'), $this->option('password') ?: (string) $this->secret('Password of the file'));
    $this->info('Companies: '.implode(', ', $r['companies']).". Attachments: $r[files]");
    if ($r['key'] !== config('app.key')) {
        $env = app()->environmentFilePath();
        $old = is_file($env) ? file_get_contents($env) : '';
        $new = preg_replace('/^APP_KEY=.*$/m', 'APP_KEY='.$r['key'], $old, 1, $n);
        if ($n && file_put_contents($env, $new) !== false) {
            $this->info('APP_KEY updated in .env');
        } else {
            $this->warn('Set this in the server environment, then restart. Without it saved chats cannot be opened:');
            $this->line('APP_KEY='.$r['key']);
        }
    }
})->purpose('Load a full transfer file into this system');

Schedule::command('erp:offsite')->dailyAt('03:30')->withoutOverlapping(180);
Schedule::command('erp:nightly-backup')->dailyAt('02:30')->withoutOverlapping(180);
