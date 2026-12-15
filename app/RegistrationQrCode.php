<?php

namespace App;

/**
 * QR Model 2 for registration URLs, in byte mode with level L error correction.
 */
final class RegistrationQrCode
{
    private const VERSIONS = [
        5 => ['blocks' => [108], 'parity' => 26, 'alignment' => [6, 30]],
        8 => ['blocks' => [97, 97], 'parity' => 24, 'alignment' => [6, 24, 42]],
        12 => ['blocks' => [92, 92, 93, 93], 'parity' => 24, 'alignment' => [6, 32, 58]],
    ];

    private const QUIET_ZONE = 4;

    public static function image(string $url, bool $optimizeMask = false): ?string
    {
        foreach (self::VERSIONS as $version => $layout) {
            $countBits = $version < 10 ? 8 : 16;
            $capacity = array_sum($layout['blocks']) * 8;
            if (4 + $countBits + strlen($url) * 8 > $capacity) {
                continue;
            }

            $data = self::encode($url, $countBits, $capacity);
            $bits = self::interleave($data, $layout['blocks'], $layout['parity']);
            $modules = self::matrix($version, $layout['alignment'], 0);
            self::placeData($modules, $bits, 0);
            if ($optimizeMask) {
                $lowestPenalty = self::maskPenalty($modules);
                for ($mask = 1; $mask < 8; $mask++) {
                    $candidate = self::matrix($version, $layout['alignment'], $mask);
                    self::placeData($candidate, $bits, $mask);
                    $penalty = self::maskPenalty($candidate);
                    if ($penalty < $lowestPenalty) {
                        $lowestPenalty = $penalty;
                        $modules = $candidate;
                    }
                }
            }

            return 'data:image/svg+xml;base64,'.base64_encode(self::render($modules));
        }

        return null;
    }

    /** @return list<int> */
    private static function encode(string $url, int $countBits, int $capacity): array
    {
        $bits = '0100'.sprintf('%0'.$countBits.'b', strlen($url));
        foreach (str_split($url) as $byte) {
            $bits .= sprintf('%08b', ord($byte));
        }
        $bits .= str_repeat('0', min(4, $capacity - strlen($bits)));
        $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
        $bytes = array_map(bindec(...), str_split($bits, 8));
        for ($index = 0; count($bytes) < intdiv($capacity, 8); $index++) {
            $bytes[] = $index % 2 === 0 ? 0xEC : 0x11;
        }

        return $bytes;
    }

    /** @param list<int> $data @param list<int> $blockSizes */
    private static function interleave(array $data, array $blockSizes, int $paritySize): string
    {
        $offset = 0;
        $blocks = [];
        $parity = [];
        $generator = self::generator($paritySize);
        foreach ($blockSizes as $size) {
            $block = array_slice($data, $offset, $size);
            $offset += $size;
            $blocks[] = $block;
            $remainder = [...$block, ...array_fill(0, $paritySize, 0)];
            for ($index = 0; $index < $size; $index++) {
                $factor = $remainder[$index];
                foreach ($generator as $term => $coefficient) {
                    $remainder[$index + $term] ^= self::multiply($coefficient, $factor);
                }
            }
            $parity[] = array_slice($remainder, -$paritySize);
        }

        $bits = '';
        foreach ([$blocks, $parity] as $group) {
            $length = max(array_map(count(...), $group));
            for ($index = 0; $index < $length; $index++) {
                foreach ($group as $block) {
                    if (isset($block[$index])) {
                        $bits .= sprintf('%08b', $block[$index]);
                    }
                }
            }
        }

        return $bits;
    }

    /** @return list<int> */
    private static function generator(int $degree): array
    {
        $polynomial = [1];
        $root = 1;
        for ($index = 0; $index < $degree; $index++) {
            $next = [...$polynomial, 0];
            foreach ($polynomial as $term => $coefficient) {
                $next[$term + 1] ^= self::multiply($coefficient, $root);
            }
            $polynomial = $next;
            $root = self::multiply($root, 2);
        }

        return $polynomial;
    }

    private static function multiply(int $left, int $right): int
    {
        $result = 0;
        while ($right !== 0) {
            if ($right & 1) {
                $result ^= $left;
            }
            $left <<= 1;
            if ($left & 0x100) {
                $left ^= 0x11D;
            }
            $right >>= 1;
        }

        return $result;
    }

    /**
     * Build the function patterns and leave data modules unset.
     *
     * @param  list<int>  $alignment
     * @return list<list<bool|null>>
     */
    private static function matrix(int $version, array $alignment, int $mask): array
    {
        $size = 17 + 4 * $version;
        $modules = array_fill(0, $size, array_fill(0, $size, null));
        foreach ([[3, 3], [$size - 4, 3], [3, $size - 4]] as [$centerX, $centerY]) {
            self::drawPattern($modules, $centerX, $centerY, 4, [0, 1, 3]);
        }
        foreach ($alignment as $y) {
            foreach ($alignment as $x) {
                if ($modules[$y][$x] === null) {
                    self::drawPattern($modules, $x, $y, 2, [0, 2]);
                }
            }
        }
        for ($index = 8; $index < $size - 8; $index++) {
            $modules[6][$index] ??= $index % 2 === 0;
            $modules[$index][6] ??= $index % 2 === 0;
        }

        self::writeFormat($modules, $mask);
        if ($version >= 7) {
            $remainder = $version;
            for ($index = 0; $index < 12; $index++) {
                $remainder = ($remainder << 1) ^ (($remainder >> 11) * 0x1F25);
            }
            $versionBits = ($version << 12) | $remainder;
            for ($index = 0; $index < 18; $index++) {
                $x = $size - 11 + $index % 3;
                $y = intdiv($index, 3);
                $modules[$y][$x] = $modules[$x][$y] = (bool) ($versionBits & (1 << $index));
            }
        }

        return $modules;
    }

    /** @param list<list<bool|null>> $modules @param list<int> $darkRings */
    private static function drawPattern(array &$modules, int $x, int $y, int $radius, array $darkRings): void
    {
        for ($dy = -$radius; $dy <= $radius; $dy++) {
            for ($dx = -$radius; $dx <= $radius; $dx++) {
                if ($x + $dx >= 0 && $x + $dx < count($modules) && $y + $dy >= 0 && $y + $dy < count($modules)) {
                    $modules[$y + $dy][$x + $dx] = in_array(max(abs($dx), abs($dy)), $darkRings, true);
                }
            }
        }
    }

    /** @param list<list<bool|null>> $modules */
    private static function writeFormat(array &$modules, int $mask): void
    {
        $size = count($modules);
        $formatData = 8 | $mask; // Level L.
        $remainder = $formatData;
        for ($index = 0; $index < 10; $index++) {
            $remainder = ($remainder << 1) ^ (($remainder >> 9) * 0x537);
        }
        $format = (($formatData << 10) | $remainder) ^ 0x5412;
        for ($index = 0; $index < 15; $index++) {
            $dark = (bool) ($format & (1 << $index));
            if ($index <= 7) {
                $modules[$index + (int) ($index >= 6)][8] = $dark;
                $modules[8][$size - 1 - $index] = $dark;
            } else {
                $modules[8][$index === 8 ? 7 : 14 - $index] = $dark;
                $modules[$size - 15 + $index][8] = $dark;
            }
        }
        $modules[$size - 8][8] = true;
    }

    /** @param list<list<bool|null>> $modules */
    private static function placeData(array &$modules, string $bits, int $mask): void
    {
        $size = count($modules);
        $offset = 0;
        $upwards = true;
        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right--;
            }
            for ($index = 0; $index < $size; $index++) {
                $y = $upwards ? $size - 1 - $index : $index;
                for ($x = $right; $x >= $right - 1; $x--) {
                    if ($modules[$y][$x] !== null) {
                        continue;
                    }
                    $dark = ($bits[$offset] ?? '0') === '1';
                    $modules[$y][$x] = $dark !== self::maskApplies($mask, $x, $y);
                    $offset++;
                }
            }
            $upwards = ! $upwards;
        }
    }

    private static function maskApplies(int $mask, int $x, int $y): bool
    {
        $product = $x * $y;

        return match ($mask) {
            0 => ($x + $y) % 2 === 0,
            1 => $y % 2 === 0,
            2 => $x % 3 === 0,
            3 => ($x + $y) % 3 === 0,
            4 => (intdiv($y, 2) + intdiv($x, 3)) % 2 === 0,
            5 => $product % 2 + $product % 3 === 0,
            6 => ($product % 2 + $product % 3) % 2 === 0,
            7 => (($x + $y) % 2 + $product % 3) % 2 === 0,
        };
    }

    /** @param list<list<bool|null>> $modules */
    private static function maskPenalty(array $modules): int
    {
        $size = count($modules);
        $score = 0;
        $dark = 0;

        foreach ($modules as $y => $row) {
            $rowBits = '';
            $columnBits = '';
            foreach ($row as $x => $module) {
                $rowBits .= $module ? '1' : '0';
                $columnBits .= $modules[$x][$y] ? '1' : '0';
                $dark += (int) $module;
                if ($x > 0 && $y > 0 && $row[$x - 1] === $module
                    && $modules[$y - 1][$x] === $module && $modules[$y - 1][$x - 1] === $module) {
                    $score += 3;
                }
            }
            foreach ([$rowBits, $columnBits] as $line) {
                preg_match_all('/(0{5,}|1{5,})/', $line, $runs);
                foreach ($runs[0] as $run) {
                    $score += strlen($run) - 2;
                }
                $score += 40 * preg_match_all('/(?=00001011101|10111010000)/', $line);
            }
        }

        $area = $size * $size;

        return $score + 10 * intdiv(abs($dark * 20 - $area * 10), $area);
    }

    /** @param list<list<bool|null>> $modules */
    private static function render(array $modules): string
    {
        $size = count($modules) + 2 * self::QUIET_ZONE;
        $path = '';
        foreach ($modules as $y => $row) {
            foreach ($row as $x => $dark) {
                if ($dark) {
                    $path .= sprintf('M%d %dh1v1h-1z', $x + self::QUIET_ZONE, $y + self::QUIET_ZONE);
                }
            }
        }

        return sprintf('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %1$d %1$d" shape-rendering="crispEdges"><rect width="%1$d" height="%1$d" fill="white"/><path d="%2$s"/></svg>', $size, $path);
    }
}
