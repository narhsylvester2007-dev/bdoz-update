<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DB;
use App\Core\Env;

final class AssistantFeedback
{
    private static function key(): string
    {
        $key = (string)Env::get('SECRET_KEY', '');
        if ($key === '') throw new \RuntimeException('SECRET_KEY is not configured.');
        return hash_hmac('sha256', 'assistant-feedback', $key, true);
    }

    private static function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    public static function token(string $question, string $scope, bool $unanswered): string
    {
        $data = self::encode((string)json_encode(['question'=>$question, 'scope'=>$scope, 'unanswered'=>$unanswered, 'nonce'=>self::encode(random_bytes(24)), 'issued'=>time()], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        return $data . '.' . self::encode(hash_hmac('sha256', $data, self::key(), true));
    }

    public static function purgeExpired(): int
    {
        return DB::exec('DELETE FROM assistant_feedback WHERE created_at <= ?', [gmdate('Y-m-d H:i:s', time() - 30 * 86400)]);
    }

    public static function save(mixed $data, string $scope): void
    {
        if (!is_array($data) || !in_array($data['rating'] ?? null, ['helpful', 'unhelpful'], true) || !is_bool($data['share_question'] ?? null) || !is_string($data['token'] ?? null) || strlen($data['token']) > 40000) {
            throw new \InvalidArgumentException('Invalid feedback.');
        }
        $parts = explode('.', $data['token']);
        if (count($parts) !== 2 || !hash_equals(self::encode(hash_hmac('sha256', $parts[0], self::key(), true)), $parts[1])) {
            throw new \InvalidArgumentException('Feedback expired or is invalid. Ask again to submit feedback.');
        }
        $raw = base64_decode(strtr($parts[0], '-_', '+/'), true);
        $payload = $raw === false ? null : json_decode($raw, true);
        if (!is_array($payload) || !is_int($payload['issued'] ?? null) || $payload['issued'] > time() || $payload['issued'] < time() - 3600) {
            throw new \InvalidArgumentException('Feedback expired or is invalid. Ask again to submit feedback.');
        }
        if (($payload['scope'] ?? null) !== $scope) throw new \InvalidArgumentException('Feedback does not belong to this session.');
        $question = $payload['question'] ?? null; $nonce = $payload['nonce'] ?? null;
        if (!is_string($question) || $question === '' || preg_match_all('/./us', $question) > 2000 || !is_string($nonce)) throw new \InvalidArgumentException('Invalid feedback.');
        $hash = hash('sha256', $nonce);
        if (DB::val('SELECT id FROM assistant_feedback WHERE token_hash = ?', [$hash]) !== null) throw new \InvalidArgumentException('Feedback was already submitted for this answer.');
        try {
            DB::transaction(function () use ($data, $payload, $question, $hash): void {
                self::purgeExpired();
                DB::insert('assistant_feedback', ['token_hash'=>$hash, 'rating'=>$data['rating'], 'unanswered'=>($payload['unanswered'] ?? null) === true ? 1 : 0, 'question'=>$data['share_question'] ? $question : null, 'created_at'=>DB::now()]);
            });
        } catch (\PDOException $e) {
            if (DB::val('SELECT id FROM assistant_feedback WHERE token_hash = ?', [$hash]) !== null) throw new \InvalidArgumentException('Feedback was already submitted for this answer.');
            throw $e;
        }
    }
}