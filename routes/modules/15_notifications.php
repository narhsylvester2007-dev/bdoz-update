<?php
declare(strict_types=1);
use App\Core\Router;
use App\Controllers\NotificationsController;
return static function (Router $r): void {
    $r->get('/api/notifications',[NotificationsController::class,'notifications'],['auth']);
    $r->post('/api/notifications/read',[NotificationsController::class,'read'],['auth']);
    $r->get('/api/announcements',[NotificationsController::class,'announcements']);
    $r->any('/admin/announcements',[NotificationsController::class,'adminAnnouncements'],['auth']);
    $r->post('/admin/announcements/{id}/toggle',[NotificationsController::class,'toggle'],['auth']);
    $r->post('/admin/announcements/{id}/delete',[NotificationsController::class,'delete'],['auth']);
    $r->get('/manifest.json',[NotificationsController::class,'manifest']);
    $r->get('/leaderboard',[NotificationsController::class,'leaderboard'],['auth']);
    $r->get('/admin/analytics',[NotificationsController::class,'analytics'],['auth']);
    $r->get('/admin/order-status-dashboard',[NotificationsController::class,'orderStatus'],['auth']);
    $r->post('/admin/send-weekly-report',[NotificationsController::class,'weekly'],['auth']);
    $r->post('/admin/send-monthly-report',[NotificationsController::class,'monthly'],['auth']);
    $r->get('/health',[NotificationsController::class,'health']);
};