<?php require_once __DIR__.'/app.php'; $u=user(); if($u) catat_aktivitas(db(),$u,'logout',null,null,'Logout'); $_SESSION=[]; session_destroy(); go('login.php');
