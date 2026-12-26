<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';

use ManasFresh\Core\Url;

header('Location: ' . Url::to('user/orders.php'));
