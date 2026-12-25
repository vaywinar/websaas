<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
}
logout_superadmin();
redirect_to('/superadmin/login.php');
