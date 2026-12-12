<?php
declare(strict_types=1);

namespace App\Services;

/** Pure-PHP scrypt (RFC 7914) used only to verify legacy Werkzeug hashes once per user. */
final class Scrypt
{
    public static function derive(string $password, string $salt, int $n, int $r, int $p, int $dkLen): string
    {
        $blockLen = 128 * $r;
        $b = hash_pbkdf2('sha256', $password, $salt, 1, $blockLen * $p, true);
        $out = '';
        for ($i = 0; $i < $p; $i++) {
            $out .= self::romix(substr($b, $i * $blockLen, $blockLen), $n, $r);
        }
        return hash_pbkdf2('sha256', $password, $out, 1, $dkLen, true);
    }

    private static function romix(string $block, int $n, int $r): string
    {
        $words = 32 * $r;
        $x = array_values(unpack('V' . $words, $block));
        $v = [];
        for ($i = 0; $i < $n; $i++) {
            $v[$i] = $x;
            $x = self::blockMix($x, $r);
        }
        $mask = $n - 1;
        for ($i = 0; $i < $n; $i++) {
            $j = $x[($words - 16)] & $mask;
            $vj = $v[$j];
            for ($k = 0; $k < $words; $k++) {
                $x[$k] ^= $vj[$k];
            }
            $x = self::blockMix($x, $r);
        }
        return pack('V*', ...$x);
    }

    private static function blockMix(array $b, int $r): array
    {
        $x = array_slice($b, ($r * 2 - 1) * 16, 16);
        $even = [];
        $odd = [];
        for ($i = 0; $i < 2 * $r; $i++) {
            $chunk = array_slice($b, $i * 16, 16);
            for ($k = 0; $k < 16; $k++) {
                $x[$k] ^= $chunk[$k];
            }
            $x = self::salsa208($x);
            if ($i % 2 === 0) {
                $even[] = $x;
            } else {
                $odd[] = $x;
            }
        }
        $y = [];
        foreach (array_merge($even, $odd) as $blk) {
            foreach ($blk as $w) {
                $y[] = $w;
            }
        }
        return $y;
    }

    private static function salsa208(array $in): array
    {
        $x = $in;
        for ($i = 0; $i < 8; $i += 2) {
            // Column round
            $x[4] ^= self::rotl(($x[0] + $x[12]) & 0xffffffff, 7);
            $x[8] ^= self::rotl(($x[4] + $x[0]) & 0xffffffff, 9);
            $x[12] ^= self::rotl(($x[8] + $x[4]) & 0xffffffff, 13);
            $x[0] ^= self::rotl(($x[12] + $x[8]) & 0xffffffff, 18);
            $x[9] ^= self::rotl(($x[5] + $x[1]) & 0xffffffff, 7);
            $x[13] ^= self::rotl(($x[9] + $x[5]) & 0xffffffff, 9);
            $x[1] ^= self::rotl(($x[13] + $x[9]) & 0xffffffff, 13);
            $x[5] ^= self::rotl(($x[1] + $x[13]) & 0xffffffff, 18);
            $x[14] ^= self::rotl(($x[10] + $x[6]) & 0xffffffff, 7);
            $x[2] ^= self::rotl(($x[14] + $x[10]) & 0xffffffff, 9);
            $x[6] ^= self::rotl(($x[2] + $x[14]) & 0xffffffff, 13);
            $x[10] ^= self::rotl(($x[6] + $x[2]) & 0xffffffff, 18);
            $x[3] ^= self::rotl(($x[15] + $x[11]) & 0xffffffff, 7);
            $x[7] ^= self::rotl(($x[3] + $x[15]) & 0xffffffff, 9);
            $x[11] ^= self::rotl(($x[7] + $x[3]) & 0xffffffff, 13);
            $x[15] ^= self::rotl(($x[11] + $x[7]) & 0xffffffff, 18);
            // Row round
            $x[1] ^= self::rotl(($x[0] + $x[3]) & 0xffffffff, 7);
            $x[2] ^= self::rotl(($x[1] + $x[0]) & 0xffffffff, 9);
            $x[3] ^= self::rotl(($x[2] + $x[1]) & 0xffffffff, 13);
            $x[0] ^= self::rotl(($x[3] + $x[2]) & 0xffffffff, 18);
            $x[6] ^= self::rotl(($x[5] + $x[4]) & 0xffffffff, 7);
            $x[7] ^= self::rotl(($x[6] + $x[5]) & 0xffffffff, 9);
            $x[4] ^= self::rotl(($x[7] + $x[6]) & 0xffffffff, 13);
            $x[5] ^= self::rotl(($x[4] + $x[7]) & 0xffffffff, 18);
            $x[11] ^= self::rotl(($x[10] + $x[9]) & 0xffffffff, 7);
            $x[8] ^= self::rotl(($x[11] + $x[10]) & 0xffffffff, 9);
            $x[9] ^= self::rotl(($x[8] + $x[11]) & 0xffffffff, 13);
            $x[10] ^= self::rotl(($x[9] + $x[8]) & 0xffffffff, 18);
            $x[12] ^= self::rotl(($x[15] + $x[14]) & 0xffffffff, 7);
            $x[13] ^= self::rotl(($x[12] + $x[15]) & 0xffffffff, 9);
            $x[14] ^= self::rotl(($x[13] + $x[12]) & 0xffffffff, 13);
            $x[15] ^= self::rotl(($x[14] + $x[13]) & 0xffffffff, 18);
        }
        for ($i = 0; $i < 16; $i++) {
            $x[$i] = ($x[$i] + $in[$i]) & 0xffffffff;
        }
        return $x;
    }

    private static function rotl(int $v, int $s): int
    {
        return (($v << $s) | ($v >> (32 - $s))) & 0xffffffff;
    }
}
