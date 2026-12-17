<?php
/**
 * QrCode — dependency-free QR Code generator (ISO/IEC 18004).
 *
 * Byte mode, error-correction level M (≈15% damage tolerance, good for
 * printed counter signs), versions 1–10 (up to 213 bytes — plenty for a
 * survey URL with tracking params). Automatic mask selection.
 *
 *   QrCode::svg($text, 8, '#111111')   → SVG markup (crisp at any print size)
 *   QrCode::png($text, 12)             → PNG binary (needs GD)
 *   QrCode::matrix($text)              → bool[][] modules (true = dark)
 */
namespace App;

class QrCode
{
    /** Level M block structure per version: [ecPerBlock, [[blocks, dataPerBlock], …]] */
    private const EC_M = [
        1 => [10, [[1, 16]]],
        2 => [16, [[1, 28]]],
        3 => [26, [[1, 44]]],
        4 => [18, [[2, 32]]],
        5 => [24, [[2, 43]]],
        6 => [16, [[4, 27]]],
        7 => [18, [[4, 31]]],
        8 => [22, [[2, 38], [2, 39]]],
        9 => [22, [[3, 36], [2, 37]]],
        10 => [26, [[4, 43], [1, 44]]],
    ];
    private const ALIGN = [1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30], 6 => [6, 34],
        7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50]];

    private int $size;
    private array $mod = [];   // [y][x] bool
    private array $fn = [];    // [y][x] bool — function pattern (not data)

    public static function matrix(string $text): array
    {
        return (new self())->encode($text);
    }

    public static function svg(string $text, int $scale = 8, string $fg = '#111111', string $bg = '#ffffff', int $quiet = 4): string
    {
        $m = self::matrix($text);
        $n = count($m) + $quiet * 2;
        $path = '';
        foreach ($m as $y => $row) {
            foreach ($row as $x => $dark) {
                if ($dark) $path .= 'M' . ($x + $quiet) . ' ' . ($y + $quiet) . 'h1v1h-1z';
            }
        }
        $px = $n * $scale;
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $n . ' ' . $n . '" width="' . $px . '" height="' . $px . '" shape-rendering="crispEdges">'
            . '<rect width="100%" height="100%" fill="' . htmlspecialchars($bg) . '"/><path fill="' . htmlspecialchars($fg) . '" d="' . $path . '"/></svg>';
    }

    public static function png(string $text, int $scale = 12, int $quiet = 4): string
    {
        $m = self::matrix($text);
        $n = count($m) + $quiet * 2;
        $img = imagecreate($n * $scale, $n * $scale);
        $white = imagecolorallocate($img, 255, 255, 255);
        $black = imagecolorallocate($img, 17, 17, 17);
        imagefill($img, 0, 0, $white);
        foreach ($m as $y => $row) {
            foreach ($row as $x => $dark) {
                if ($dark) {
                    imagefilledrectangle($img, ($x + $quiet) * $scale, ($y + $quiet) * $scale, ($x + $quiet + 1) * $scale - 1, ($y + $quiet + 1) * $scale - 1, $black);
                }
            }
        }
        ob_start();
        imagepng($img);
        imagedestroy($img);
        return ob_get_clean();
    }

    /* ------------------------------------------------------------------ */

    private function encode(string $text): array
    {
        $bytes = array_values(unpack('C*', $text) ?: []);
        $version = 0;
        foreach (self::EC_M as $v => [$ec, $groups]) {
            $capacityBits = 0;
            foreach ($groups as [$b, $d]) $capacityBits += $b * $d * 8;
            $needed = 4 + ($v < 10 ? 8 : 16) + count($bytes) * 8;
            if ($needed <= $capacityBits) { $version = $v; break; }
        }
        if (!$version) throw new \RuntimeException('Text too long for QR code (max ~200 characters).');

        $this->size = $version * 4 + 17;
        $this->mod = array_fill(0, $this->size, array_fill(0, $this->size, false));
        $this->fn = $this->mod;

        $this->drawFunctionPatterns($version);
        $codewords = $this->addEcAndInterleave($this->dataCodewords($bytes, $version), $version);
        $this->drawCodewords($codewords);

        // Choose the mask with the lowest penalty.
        $best = null;
        $bestMask = 0;
        $base = $this->mod;
        for ($mask = 0; $mask < 8; $mask++) {
            $this->mod = $base;
            $this->applyMask($mask);
            $this->drawFormatBits($mask);
            $p = $this->penalty();
            if ($best === null || $p < $best) { $best = $p; $bestMask = $mask; }
        }
        $this->mod = $base;
        $this->applyMask($bestMask);
        $this->drawFormatBits($bestMask);
        return $this->mod;
    }

    private function set(int $x, int $y, bool $dark): void
    {
        $this->mod[$y][$x] = $dark;
        $this->fn[$y][$x] = true;
    }

    private function drawFunctionPatterns(int $version): void
    {
        $n = $this->size;
        for ($i = 0; $i < $n; $i++) {            // timing patterns
            $this->set(6, $i, $i % 2 === 0);
            $this->set($i, 6, $i % 2 === 0);
        }
        foreach ([[3, 3], [$n - 4, 3], [3, $n - 4]] as [$cx, $cy]) {   // finders + separators
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    $x = $cx + $dx;
                    $y = $cy + $dy;
                    if ($x < 0 || $y < 0 || $x >= $n || $y >= $n) continue;
                    $d = max(abs($dx), abs($dy));
                    $this->set($x, $y, $d !== 2 && $d !== 4);
                }
            }
        }
        $pos = self::ALIGN[$version];               // alignment patterns
        $c = count($pos);
        for ($i = 0; $i < $c; $i++) {
            for ($j = 0; $j < $c; $j++) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $c - 1) || ($i === $c - 1 && $j === 0)) continue;
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $this->set($pos[$i] + $dx, $pos[$j] + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }
        $this->drawFormatBits(0);                   // reserve format areas (rewritten later)
        if ($version >= 7) {                         // version information
            $rem = $version;
            for ($i = 0; $i < 12; $i++) $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
            $bits = ($version << 12) | $rem;
            for ($i = 0; $i < 18; $i++) {
                $bit = (($bits >> $i) & 1) === 1;
                $a = $n - 11 + $i % 3;
                $b = intdiv($i, 3);
                $this->set($a, $b, $bit);
                $this->set($b, $a, $bit);
            }
        }
    }

    private function drawFormatBits(int $mask): void
    {
        $n = $this->size;
        $data = (0 << 3) | $mask;                    // EC level M = 00
        $rem = $data;
        for ($i = 0; $i < 10; $i++) $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        $bits = (($data << 10) | $rem) ^ 0x5412;
        $g = fn($i) => (($bits >> $i) & 1) === 1;

        for ($i = 0; $i <= 5; $i++) $this->set(8, $i, $g($i));
        $this->set(8, 7, $g(6));
        $this->set(8, 8, $g(7));
        $this->set(7, 8, $g(8));
        for ($i = 9; $i < 15; $i++) $this->set(14 - $i, 8, $g($i));

        for ($i = 0; $i < 8; $i++) $this->set($n - 1 - $i, 8, $g($i));
        for ($i = 8; $i < 15; $i++) $this->set(8, $n - 15 + $i, $g($i));
        $this->set(8, $n - 8, true);                 // dark module
    }

    private function dataCodewords(array $bytes, int $version): array
    {
        [, $groups] = self::EC_M[$version];
        $capacity = 0;
        foreach ($groups as [$b, $d]) $capacity += $b * $d;

        $bits = [];
        $push = function (int $val, int $len) use (&$bits) {
            for ($i = $len - 1; $i >= 0; $i--) $bits[] = ($val >> $i) & 1;
        };
        $push(0b0100, 4);
        $push(count($bytes), $version < 10 ? 8 : 16);
        foreach ($bytes as $b) $push($b, 8);
        $push(0, min(4, $capacity * 8 - count($bits)));
        while (count($bits) % 8) $bits[] = 0;

        $out = [];
        foreach (array_chunk($bits, 8) as $chunk) $out[] = bindec(implode('', $chunk));
        for ($pad = 0xEC; count($out) < $capacity; $pad ^= 0xEC ^ 0x11) $out[] = $pad;
        return $out;
    }

    private function addEcAndInterleave(array $data, int $version): array
    {
        [$ecLen, $groups] = self::EC_M[$version];
        $divisor = self::rsDivisor($ecLen);
        $blocks = [];
        $offset = 0;
        foreach ($groups as [$count, $len]) {
            for ($i = 0; $i < $count; $i++) {
                $d = array_slice($data, $offset, $len);
                $offset += $len;
                $blocks[] = [$d, self::rsRemainder($d, $divisor)];
            }
        }
        $result = [];
        $maxData = max(array_map(fn($b) => count($b[0]), $blocks));
        for ($i = 0; $i < $maxData; $i++) {
            foreach ($blocks as $b) if (isset($b[0][$i])) $result[] = $b[0][$i];
        }
        for ($i = 0; $i < $ecLen; $i++) {
            foreach ($blocks as $b) $result[] = $b[1][$i];
        }
        return $result;
    }

    private static function gfMul(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11D);
            $z ^= (($y >> $i) & 1) * $x;
        }
        return $z & 0xFF;
    }

    private static function rsDivisor(int $degree): array
    {
        $result = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $result[$j] = self::gfMul($result[$j], $root);
                if ($j + 1 < $degree) $result[$j] ^= $result[$j + 1];
            }
            $root = self::gfMul($root, 0x02);
        }
        return $result;
    }

    private static function rsRemainder(array $data, array $divisor): array
    {
        $result = array_fill(0, count($divisor), 0);
        foreach ($data as $b) {
            $factor = $b ^ array_shift($result);
            $result[] = 0;
            foreach ($divisor as $i => $coef) $result[$i] ^= self::gfMul($coef, $factor);
        }
        return $result;
    }

    private function drawCodewords(array $data): void
    {
        $n = $this->size;
        $i = 0;
        $total = count($data) * 8;
        for ($right = $n - 1; $right >= 1; $right -= 2) {
            if ($right === 6) $right = 5;
            for ($vert = 0; $vert < $n; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $upward = (($right + 1) & 2) === 0;
                    $y = $upward ? $n - 1 - $vert : $vert;
                    if (!$this->fn[$y][$x] && $i < $total) {
                        $this->mod[$y][$x] = (($data[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                        $i++;
                    }
                }
            }
        }
    }

    private function applyMask(int $mask): void
    {
        $n = $this->size;
        for ($y = 0; $y < $n; $y++) {
            for ($x = 0; $x < $n; $x++) {
                if ($this->fn[$y][$x]) continue;
                $invert = match ($mask) {
                    0 => ($x + $y) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($x + $y) % 3 === 0,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                    5 => ($x * $y) % 2 + ($x * $y) % 3 === 0,
                    6 => (($x * $y) % 2 + ($x * $y) % 3) % 2 === 0,
                    7 => ((($x + $y) % 2) + ($x * $y) % 3) % 2 === 0,
                };
                if ($invert) $this->mod[$y][$x] = !$this->mod[$y][$x];
            }
        }
    }

    /** Standard penalty rules (runs, 2×2 blocks, finder-like patterns, balance). */
    private function penalty(): int
    {
        $n = $this->size;
        $p = 0;
        $dark = 0;
        $lines = [];
        for ($y = 0; $y < $n; $y++) {
            $row = $col = '';
            for ($x = 0; $x < $n; $x++) {
                $row .= $this->mod[$y][$x] ? '1' : '0';
                $col .= $this->mod[$x][$y] ? '1' : '0';
                if ($this->mod[$y][$x]) $dark++;
                if ($x < $n - 1 && $y < $n - 1) {
                    $c = $this->mod[$y][$x];
                    if ($c === $this->mod[$y][$x + 1] && $c === $this->mod[$y + 1][$x] && $c === $this->mod[$y + 1][$x + 1]) $p += 3;
                }
            }
            $lines[] = $row;
            $lines[] = $col;
        }
        foreach ($lines as $line) {
            preg_match_all('/0{5,}|1{5,}/', $line, $m);
            foreach ($m[0] as $run) $p += 3 + strlen($run) - 5;
            $p += 40 * (substr_count($line, '10111010000') + substr_count($line, '00001011101'));
        }
        $p += intdiv(abs($dark * 20 - $n * $n * 10), $n * $n) * 10;
        return $p;
    }
}
