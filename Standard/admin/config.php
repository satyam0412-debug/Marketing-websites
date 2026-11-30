<?php
declare(strict_types=1);

return [
    // Type your admin password between the quotes. Use something long (12+ characters).
    'password' => 'MyPassword12345',

    // Standard plan: the site can be updated 4 times a month. Use 0 for no limit.
    'monthly_update_limit' => 0,
    'seats_per_day'  => 10,  // most guests we can seat in one day
    'few_left_seats' => 4,  // remaining seats at or below this show △
];
