<?php
declare(strict_types=1);
use App\Core\Router;
use App\Controllers\BackupController;
return function (Router $r): void {
    $r->get('/admin/backups', [BackupController::class, 'index'], ['admin']);
    $r->get('/admin/backups/download/{filename}', [BackupController::class, 'download'], ['admin']);
};
