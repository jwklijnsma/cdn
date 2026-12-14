<?php

use Illuminate\Support\Facades\Schedule;

// Commands live in app/Console/Commands and are discovered automatically.

// Repairs drift between the panel and PowerDNS (for instance after PowerDNS was unreachable).
Schedule::command('cdn:dns-sync --quiet')->everyFiveMinutes()->withoutOverlapping()->onOneServer();

// Keep a year of audit trail and a month of purge history.
Schedule::command('cdn:prune')->daily()->onOneServer();
