<?php
require __DIR__ . '/../lib/core.php';
start_session();
$_SESSION = [];
session_destroy();
redirect('/admin/login.php');
