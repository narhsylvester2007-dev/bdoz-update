<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Env;

final class PmuMembership
{
    public const URL = 'https://primemechatronunit.site/api/v1/partners/members/verify';

    public static function verify(mixed $memberId): bool
    {
        $key = trim((string)Env::get('PMU_PARTNER_API_KEY', ''));
        if (strlen($key) < 32) throw new MembershipVerificationException('Membership verification is not configured.');
        if (!is_string($memberId) || trim($memberId) === '' || mb_strlen(trim($memberId)) > 100) throw new \InvalidArgumentException('Enter a valid member ID.');
        [$status, $data, $error] = ProviderHttp::request('POST', self::URL, ['Authorization: Bearer ' . $key, 'Content-Type: application/json'], ['memberId'=>trim($memberId)], 10);
        if ($error !== null || $status !== 200 || !is_array($data) || !array_key_exists('eligible', $data) || !is_bool($data['eligible'])) {
            throw new MembershipVerificationException('Membership verification is temporarily unavailable.');
        }
        return $data['eligible'];
    }
}
