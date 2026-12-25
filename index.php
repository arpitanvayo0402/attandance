<?php
require_once __DIR__.'/includes/bootstrap.php';
if(!user()) redirect('/anvayo/auth/login.php');
if(user()['role']==='super_admin') redirect('/anvayo/admin/dashboard.php');
redirect('/anvayo/employee/dashboard.php');
