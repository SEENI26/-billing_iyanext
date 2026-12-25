<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('stock:check')->dailyAt('02:30')->withoutOverlapping();
