<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('loyalty:run-automations')->hourly();
Schedule::command('subscriptions:check-renewals')->dailyAt('09:00');
