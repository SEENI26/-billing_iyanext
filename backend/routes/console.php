<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('backup:database')->dailyAt('01:30')->withoutOverlapping();
Schedule::command('stock:check')->dailyAt('02:30')->withoutOverlapping();
