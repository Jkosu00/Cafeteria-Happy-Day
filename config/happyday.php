<?php

return [
    'instance_label' => env('HAPPY_DAY_INSTANCE_LABEL'),
    'pg_dump' => env('HAPPY_DAY_PG_DUMP', is_file(base_path('.runtime/pgsql/bin/pg_dump.exe')) ? base_path('.runtime/pgsql/bin/pg_dump.exe') : 'pg_dump'),
    'pg_restore' => env('HAPPY_DAY_PG_RESTORE', is_file(base_path('.runtime/pgsql/bin/pg_restore.exe')) ? base_path('.runtime/pgsql/bin/pg_restore.exe') : 'pg_restore'),
    'demo_email' => env('HAPPY_DAY_DEMO_EMAIL', 'demo@happyday.local'),
    'demo_password' => env('HAPPY_DAY_DEMO_PASSWORD'),
    'demo_review_password' => env('HAPPY_DAY_DEMO_REVIEW_PASSWORD'),
];
