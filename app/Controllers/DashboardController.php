<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\Auth;
use App\Core\DB;
use App\Core\Request;
use App\Core\Response;
use App\Services\PasswordHasher;

final class DashboardController
{
    public function providerBalances(Request $req): Response|array
    {
        if (!Auth::isAdmin()) return Response::json(['error'=>'Unauthorized'],403);
        $balances=[];
        foreach (['elsbee','datamart','databosshub','browndatahub','datasika'] as $name) {
            try {
                $result=\App\Services\Provider::getBalance($name);
                $balance=$result['data']['balance'] ?? null;
                $balances[$name]=($result['status'] ?? '')==='success' && is_numeric($balance) && is_finite((float)$balance) ? (float)$balance : null;
                if ($balances[$name] === null && !str_ends_with((string)($result['message'] ?? ''), 'API_KEY not configured')) error_log('Provider balance unavailable: '.$name);
            } catch (\Throwable $e) {
                error_log('Provider balance request failed: '.$name.' ('.get_class($e).')');
                $balances[$name]=null;
            }
        }
        return $balances;
    }
    public function smsBalances(Request $req): Response|array
    {
        if (!Auth::isAdmin()) return Response::json(['error'=>'Unauthorized'],403);
        $result=[];
        foreach (['arkesel'=>\App\Services\Arkesel::class,'wigal'=>\App\Services\Wigal::class] as $name=>$class) {
            try { $result[$name]=$class::getBalance(); } catch (\Throwable $e) { $result[$name]=['status'=>'error','message'=>$e->getMessage()]; }
        }
        $result['active_delivery']=\App\Core\Settings::get('sms_provider_delivery','arkesel');
        $result['active_topup']=\App\Core\Settings::get('sms_provider_topup','arkesel');
        return $result;
    }
    private function render(string $name, array $data = []): Response
    {
        $user = Auth::user();
        $uid = $user['role'] === 'admin'
            ? (DB::val("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1") ?: $user['id'])
            : $user['id'];
        $data += ['user' => $user, 'wallet_balance' => DB::val('SELECT balance FROM wallets WHERE user_id = ?', [$uid]) ?: 0, 'active' => $name];
        return view('dashboard/' . $name, $data, 'layouts/dashboard');
    }

    public function toggleLink(Request $req): Response
    {
        $active = !Auth::user()['link_active'];
        DB::update('users', ['link_active' => (int) $active], 'id = ?', [Auth::id()]);
        return redirect('/wallet', 'completed', 'Purchase link ' . ($active ? 'activated' : 'deactivated'));
    }

    public function setLinkHours(Request $req): Response
    {
        $from = $req->str('open_from');
        $to = $req->str('open_to');
        DB::update('users', ['link_open_from' => $from ?: null, 'link_open_to' => $to ?: null], 'id = ?', [Auth::id()]);
        return redirect('/wallet', 'completed', $from && $to ? "Purchase link hours set: $from ? $to" : 'Purchase link hours cleared (always open)');
    }

    public function earningsChart(Request $req): array
    {
        $days = min((int) ($req->query['days'] ?? 7), 90);
        $since = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->modify(sprintf('%+d days', -$days));
        $rows = DB::all('SELECT DATE(created_at) AS day, SUM(amount) AS total FROM earnings WHERE user_id = ? AND created_at >= ? GROUP BY DATE(created_at) ORDER BY day', [Auth::id(), $since->format('Y-m-d H:i:s')]);
        $totals = [];
        foreach ($rows as $row) $totals[$row['day']] = (float) $row['total'];
        $labels = $values = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $day = gmdate('Y-m-d', strtotime("-$i days"));
            $labels[] = $day;
            $values[] = $totals[$day] ?? 0;
        }
        return ['labels' => $labels, 'values' => $values];
    }

    public function profile(Request $req): Response
    {
        return $this->render('profile', ['pageTitle' => 'Profile']);
    }

    private static function normalizeEmail(string $email): string
    {
        $email = strtolower(trim($email));
        if (!str_contains($email, '@')) return $email;
        [$local, $domain] = explode('@', $email, 2);
        if ($domain === 'gmail.com') $local = explode('+', str_replace('.', '', $local), 2)[0];
        return $local . '@' . $domain;
    }

    public function updateProfile(Request $req): Response
    {
        $user = Auth::user();
        $username = $req->str('username');
        $email = self::normalizeEmail($req->str('email'));
        if ($username === '' || $email === '') return redirect('/profile', 'error', 'Username and email are required');
        if ($username !== $user['username'] && DB::val('SELECT 1 FROM users WHERE username = ?', [$username])) return redirect('/profile', 'error', 'Username already taken');
        if ($email !== self::normalizeEmail((string) $user['email']) && (DB::val('SELECT 1 FROM users WHERE LOWER(email) = ? AND id != ?', [$email, $user['id']]) || DB::val('SELECT 1 FROM storefront_agents WHERE email = ?', [$email]))) return redirect('/profile', 'error', 'Email already in use');
        DB::update('users', ['username' => $username, 'email' => $email, 'phone' => $req->str('phone') ?: null], 'id = ?', [$user['id']]);
        return redirect('/profile', 'completed', '✅ Profile updated successfully');
    }

    public function changePassword(Request $req): Response
    {
        $user = Auth::user();
        $current = is_string($req->post['current_password'] ?? null) ? $req->post['current_password'] : '';
        $new = is_string($req->post['new_password'] ?? null) ? $req->post['new_password'] : '';
        $confirm = is_string($req->post['confirm_password'] ?? null) ? $req->post['confirm_password'] : '';
        if (!Auth::verifyPassword($user, $current)) return redirect('/profile', 'error', 'Current password is incorrect');
        if (mb_strlen($new) < 4) return redirect('/profile', 'error', 'New password must be at least 4 characters');
        if ($new !== $confirm) return redirect('/profile', 'error', 'Passwords do not match');
        DB::update('users', ['password_hash' => PasswordHasher::hash($new)], 'id = ?', [$user['id']]);
        return redirect('/profile', 'completed', '✅ Password changed successfully');
    }

    public function toggle2fa(Request $req): Response
    {
        $enabled = !Auth::user()['two_fa_enabled'];
        DB::update('users', ['two_fa_enabled' => (int) $enabled], 'id = ?', [Auth::id()]);
        return redirect('/profile', 'completed', 'Two-factor authentication ' . ($enabled ? 'enabled' : 'disabled'));
    }

    public function loginHistory(Request $req): array
    {
        $rows = DB::all('SELECT ip_address, user_agent, created_at FROM login_history WHERE user_id = ? ORDER BY created_at DESC LIMIT 20', [Auth::id()]);
        return array_map(static fn($h) => ['ip' => $h['ip_address'], 'agent' => $h['user_agent'], 'date' => gmdate('d M Y H:i', strtotime($h['created_at']))], $rows);
    }

    public function beneficiaries(Request $req): Response
    {
        return $this->render('beneficiaries', ['pageTitle' => 'Saved Beneficiaries', 'beneficiaries' => DB::all('SELECT * FROM beneficiaries WHERE user_id = ? ORDER BY is_favorite DESC, name', [Auth::id()])]);
    }

    private function beneficiary(Request $req): ?array
    {
        $id = $req->param('beneficiary_id', '');
        if (!ctype_digit($id)) return null;
        return DB::one('SELECT * FROM beneficiaries WHERE id = ? AND user_id = ?', [(int) $id, Auth::id()]);
    }

    private function saveBeneficiary(Request $req, ?array $beneficiary): Response
    {
        $edit = $beneficiary !== null;
        $back = $edit ? '/beneficiaries/' . $beneficiary['id'] . '/edit' : '/beneficiaries/add';
        $name = $req->str('name');
        $phone = $req->str('phone');
        if ($name === '' || $phone === '') return redirect($back, 'error', 'Name and phone number are required');
        $existing = DB::one('SELECT id FROM beneficiaries WHERE user_id = ? AND phone = ? AND id != ?', [Auth::id(), $phone, $beneficiary['id'] ?? 0]);
        if ($existing) return redirect($back, 'error', $edit ? 'A beneficiary with this phone number already exists' : 'This beneficiary already exists');
        $data = ['name' => $name, 'phone' => $phone, 'network' => strtoupper($req->str('network')) ?: null, 'is_favorite' => (int) ($req->input('is_favorite') === 'on'), 'updated_at' => DB::now()];
        if ($edit) {
            DB::update('beneficiaries', $data, 'id = ? AND user_id = ?', [$beneficiary['id'], Auth::id()]);
        } else {
            DB::insert('beneficiaries', $data + ['user_id' => Auth::id(), 'created_at' => DB::now()]);
        }
        return redirect('/beneficiaries', 'completed', $edit ? '✅ Beneficiary updated successfully' : '✅ Beneficiary added successfully');
    }

    public function addBeneficiary(Request $req): Response
    {
        if ($req->method === 'POST') return $this->saveBeneficiary($req, null);
        return $this->render('add_edit_beneficiary', ['pageTitle' => 'Add Beneficiary', 'beneficiary' => null, 'active' => 'beneficiaries']);
    }

    public function editBeneficiary(Request $req): Response
    {
        $beneficiary = $this->beneficiary($req);
        if (!$beneficiary) return App::notFound($req);
        if ($req->method === 'POST') return $this->saveBeneficiary($req, $beneficiary);
        return $this->render('add_edit_beneficiary', ['pageTitle' => 'Edit Beneficiary', 'beneficiary' => $beneficiary, 'active' => 'beneficiaries']);
    }

    public function toggleFavorite(Request $req): Response
    {
        $beneficiary = $this->beneficiary($req);
        if (!$beneficiary) return App::notFound($req);
        DB::update('beneficiaries', ['is_favorite' => (int) !$beneficiary['is_favorite'], 'updated_at' => DB::now()], 'id = ? AND user_id = ?', [$beneficiary['id'], Auth::id()]);
        return redirect('/beneficiaries');
    }

    public function deleteBeneficiary(Request $req): Response
    {
        $beneficiary = $this->beneficiary($req);
        if (!$beneficiary) return App::notFound($req);
        DB::exec('DELETE FROM beneficiaries WHERE id = ? AND user_id = ?', [$beneficiary['id'], Auth::id()]);
        return redirect('/beneficiaries', 'completed', '✅ Beneficiary deleted successfully');
    }
}
