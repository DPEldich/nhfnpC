<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

(new App\Controllers\Admin\WorkspaceController())->show('promotions');
