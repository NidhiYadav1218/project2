<?php $id = (int) ($_GET['id'] ?? 0); require __DIR__ . '/_init.php'; if (!$id) { header('Location: menu.php'); exit; } require __DIR__ . '/_item_form.php';
