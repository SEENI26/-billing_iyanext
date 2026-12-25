<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

/* The way back described in the README: a backup put into an empty database holds the same tables and rows. */

beforeEach(function () {
    $this->before = config('database.default');
    $this->from = config("database.connections.$this->before.database").'_backup';
    $this->to = $this->from.'_restored';
    foreach (['from', 'to'] as $which) {
        DB::statement("drop database if exists `{$this->$which}`");
        DB::statement("create database `{$this->$which}`");
        config(["database.connections.$which" => ['database' => $this->$which] + config("database.connections.$this->before")]);
    }
});

afterEach(function () {
    config(['database.default' => $this->before]);
    foreach (['from', 'to'] as $which) {
        DB::purge($which);
        DB::statement("drop database if exists `{$this->$which}`");
    }
});

it('makes a backup that brings everything back in an empty database', function () {
    Storage::fake('local');
    Artisan::call('migrate', ['--database' => 'from', '--force' => true]);
    DB::connection('from')->table('states')->insert(['gst_code' => '33', 'name' => 'Tamil Nadu', 'name_ta' => 'தமிழ்நாடு']);

    config(['database.default' => 'from']);
    $this->artisan('backup:database')->assertSuccessful();
    config(['database.default' => $this->before]);
    $file = Storage::disk('local')->path(Storage::disk('local')->files('backups')[0]);
    expect(substr(sprintf('%o', fileperms($file)), -3))->toBe('600');

    $db = config('database.connections.to');
    $restore = new Process(['mysql', '--no-defaults', "--host={$db['host']}", "--port={$db['port']}", "--user={$db['username']}", '--default-character-set=utf8mb4', $this->to],
        env: ['MYSQL_PWD' => $db['password']], input: gzdecode(file_get_contents($file)));
    $restore->mustRun();

    $tables = fn (string $connection) => collect(DB::connection($connection)->select('show tables'))->map(fn ($row) => array_values((array) $row)[0])->all();
    expect($tables('to'))->toBe($tables('from'))->not->toBeEmpty();
    foreach ($tables('from') as $table) {
        expect(DB::connection('to')->table($table)->count())->toBe(DB::connection('from')->table($table)->count(), $table);
    }
    expect(DB::connection('to')->table('states')->value('name_ta'))->toBe('தமிழ்நாடு');
});
