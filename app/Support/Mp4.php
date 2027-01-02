<?php

declare(strict_types=1);

namespace App\Support;

/** How long an MP4 really is, read from its own header. */
final class Mp4
{
    public static function seconds(string $path): ?float
    {
        $f = @fopen($path, 'rb');
        if (! $f) {
            return null;
        }
        try {
            $moov = self::box($f, 'moov', 0, (int) fstat($f)['size']);
            $mvhd = $moov ? self::box($f, 'mvhd', ...$moov) : null;
            if (! $mvhd) {
                return null;
            }
            fseek($f, $mvhd[0]);
            $b = (string) fread($f, 32);
            $x = strlen($b) < 32 ? null : (ord($b[0]) === 1 ? unpack('Nscale/Jlong', $b, 20) : unpack('Nscale/Nlong', $b, 12));

            return $x && $x['scale'] > 0 ? $x['long'] / $x['scale'] : null;
        } finally {
            fclose($f);
        }
    }

    /** @return array{int, int}|null where the inside of the box begins and ends */
    private static function box($f, string $name, int $at, int $end): ?array
    {
        for ($n = 0; $at + 8 <= $end && $n < 500; $n++) {
            fseek($f, $at);
            $head = (string) fread($f, 16);
            if (strlen($head) < 8) {
                return null;
            }
            $size = unpack('N', $head)[1];
            $in = 8;
            if ($size === 1 && strlen($head) === 16) {
                $size = unpack('J', $head, 8)[1];
                $in = 16;
            } elseif ($size === 0) {
                $size = $end - $at;
            }
            if ($size < $in) {
                return null;
            }
            if (substr($head, 4, 4) === $name) {
                return [$at + $in, min($end, $at + $size)];
            }
            $at += $size;
        }

        return null;
    }
}
