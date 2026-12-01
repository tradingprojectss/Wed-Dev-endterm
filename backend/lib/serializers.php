<?php
declare(strict_types=1);

/** What the browser is allowed to know about a user (never the password hash). */
function public_user(array $u): array
{
    return [
        'id'         => (int) $u['id'],
        'first_name' => $u['first_name'],
        'last_name'  => $u['last_name'],
        'email'      => $u['email'],
        'role'       => $u['role'],
        'phone'      => $u['phone'],
        'dob'        => $u['dob'],
        'avatar'     => $u['avatar'],
        'created_at' => $u['created_at'],
    ];
}

const WEEKDAYS = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat'];
