<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\Request;
use App\Core\Response;
use App\Services\DbBackup;
final class BackupController
{
    private function secure(Response $response): Response
    {
        $response->headers['Cache-Control'] = 'no-store, private';
        $response->headers['X-Content-Type-Options'] = 'nosniff';
        return $response;
    }
    public function index(Request $request): Response
    {
        $error = null; $status = 200;
        try { $backups = DbBackup::listing(); }
        catch (\Throwable $e) { error_log('Backup listing failed: ' . $e->getMessage()); $backups = []; $error = 'Backup storage is not available. Set DB_BACKUP_DIR in the server .env file to an absolute, private folder outside the public website. Make sure the web server can read the folder and the CLI PHP process can write to it. Then check the server error log if the problem continues.'; $status = 503; }
        $response = view('admin/backups', ['pageTitle' => 'Database Backups', 'active' => 'backups', 'backups' => $backups, 'error' => $error], 'layouts/dashboard');
        $response->status = $status;
        return $this->secure($response);
    }
    public function download(Request $request): Response
    {
        try {
            $handle = DbBackup::open((string) $request->param('filename'));
            if ($handle === false) { return $this->secure(Response::text('Not found', 404)); }
            try { $contents = stream_get_contents($handle); } finally { fclose($handle); }
            if ($contents === false) { throw new \RuntimeException('Backup read failed.'); }
            return $this->secure(Response::download($contents, (string) $request->param('filename'), 'application/gzip'));
        } catch (\Throwable $e) {
            error_log('Backup download failed: ' . $e->getMessage());
            return $this->secure(Response::text('Service unavailable', 503));
        }
    }
}
