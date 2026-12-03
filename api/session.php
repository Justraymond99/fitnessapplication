<?php
// The browser calls this on every page load to learn:
//  - is someone logged in? (so the nav can show Login or Logout)
//  - the CSRF token it must send with every POST/PUT.
require __DIR__ . '/auth.php';
start_api(['GET']);

ok([
    'logged_in'  => !empty($_SESSION['user_id']),
    'csrf_token' => csrf_token(),
]);
