<?php
session_name('banco_solana_sess');
session_start();
$_SESSION = [];
session_destroy();
header('Location: index.php');
exit;
?>
