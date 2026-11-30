<?php
require_once __DIR__ . '/../src/auth.php';
if ($u = current_user()) redirect(home_for($u));
redirect('/login.php');