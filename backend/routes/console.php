<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

Schedule::command('crm:generate-todos')->dailyAt('23:50');
