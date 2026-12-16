<?php
/**
 * Převod TIFF -> PNG v čistém PHP (pro servery bez rozšíření Imagick, např. výchozí XAMPP).
 *
 * GD formát TIFF neumí, proto obrázek přečteme sami a uložíme ho jako PNG v paměti;
 * PNG pak GD normálně načte (processProfilePhoto() ho dál převede na JPEG 800 px).
 *
 * Podporováno (pokrývá TIFFy z běžných programů – Photoshop, GIMP, skenery, foťáky):
 *   - pořadí bajtů II (little endian) i MM (big endian), čte se první stránka
 *   - komprese: žádná (1), LZW (5), Deflate/ZIP (8, 32946), PackBits (32773)
 *   - prediktor 2 (horizontální rozdíly) u LZW/Deflate
 *   - barvy: odstíny šedi (0, 1), RGB (2), paleta (3); RGB/šedá i s alfa kanálem
 *   - 1, 2, 4, 8 a 16 bitů na složku, proužky (strips) i dlaždice (tiles)
 * Nepodporováno (vrátí null): CMYK, YCbCr/JPEG komprese, CCITT fax, plovoucí čísla.
 */

/** @return string|null PNG jako řetězec, nebo null (nepodporovaný / poškozený soubor) */
function tiffToPng(string $data, int $maxPixels = 40000000): ?string
{
    try {
        return tiffDecode($data, $maxPixels);
    } catch (Throwable $e) {
        return null;
    }
}

function tiffDecode(string $d, int $maxPixels): ?string
{
    $len = strlen($d);
    if ($len < 8) {
        return null;
    }
    $order = substr($d, 0, 2);
    if ($order !== 'II' && $order !== 'MM') {
        return null;
    }
    $le  = $order === 'II';
    $u16 = function (int $o) use ($d, $le, $len): int {
        if ($o < 0 || $o + 2 > $len) { throw new RuntimeException('mimo soubor'); }
        return unpack($le ? 'v' : 'n', $d, $o)[1];
    };
    $u32 = function (int $o) use ($d, $le, $len): int {
        if ($o < 0 || $o + 4 > $len) { throw new RuntimeException('mimo soubor'); }
        return unpack($le ? 'V' : 'N', $d, $o)[1];
    };

    if ($u16(2) !== 42) {          // 43 = BigTIFF, ten nepodporujeme
        return null;
    }

    // ---------- přečtení tagů prvního IFD ----------
    $ifd   = $u32(4);
    $count = $u16($ifd);
    $tags  = [];
    $sizes = [1 => 1, 2 => 1, 3 => 2, 4 => 4, 6 => 1, 7 => 1, 8 => 2, 9 => 4];
    for ($i = 0; $i < $count; $i++) {
        $e    = $ifd + 2 + $i * 12;
        $tag  = $u16($e);
        $type = $u16($e + 2);
        $n    = $u32($e + 4);
        if (!isset($sizes[$type]) || $n > 1000000) {
            continue;                                   // racionální čísla apod. nepotřebujeme
        }
        $bytes = $sizes[$type] * $n;
        $at    = $bytes <= 4 ? $e + 8 : $u32($e + 8);
        $vals  = [];
        for ($k = 0; $k < $n; $k++) {
            $o = $at + $k * $sizes[$type];
            $vals[] = match ($sizes[$type]) {
                1 => ord($d[$o] ?? "\0"),
                2 => $u16($o),
                4 => $u32($o),
            };
        }
        $tags[$tag] = $vals;
    }

    $get = fn(int $t, $def = null) => $tags[$t][0] ?? $def;

    $w           = (int) $get(256, 0);
    $h           = (int) $get(257, 0);
    $bps         = (int) ($tags[258][0] ?? 1);
    $compression = (int) $get(259, 1);
    $photometric = (int) $get(262, -1);
    $spp         = (int) $get(277, 1);
    $planar      = (int) $get(284, 1);
    $predictor   = (int) $get(317, 1);
    $sampleFmt   = (int) $get(339, 1);

    if ($w < 1 || $h < 1 || $w * $h > $maxPixels) {
        return null;
    }
    if ($planar !== 1 || $sampleFmt !== 1 || !in_array($bps, [1, 2, 4, 8, 16], true)) {
        return null;
    }
    foreach ($tags[258] ?? [] as $b) {
        if ((int) $b !== $bps) {
            return null;                                // různá hloubka složek
        }
    }

    // ---------- barevný model -> typ PNG ----------
    // PNG color type: 0 šedá, 2 RGB, 3 paleta, 4 šedá+alfa, 6 RGBA
    $invert = false;
    $plte   = null;
    if ($photometric === 0 || $photometric === 1) {
        $invert = $photometric === 0;                   // WhiteIsZero
        if ($spp === 1) {
            $colorType = 0;
        } elseif ($spp === 2 && $bps >= 8) {
            $colorType = 4;
        } else {
            return null;
        }
    } elseif ($photometric === 2) {
        if ($bps < 8) {
            return null;
        }
        if ($spp === 3) {
            $colorType = 2;
        } elseif ($spp === 4) {
            $colorType = 6;
        } else {
            return null;
        }
    } elseif ($photometric === 3) {
        if ($spp !== 1 || $bps > 8 || !isset($tags[320])) {
            return null;
        }
        $colorType = 3;
        $n   = 1 << $bps;
        $map = $tags[320];
        if (count($map) < 3 * $n) {
            return null;
        }
        $plte = '';
        for ($i = 0; $i < $n; $i++) {
            $plte .= chr($map[$i] >> 8) . chr($map[$n + $i] >> 8) . chr($map[2 * $n + $i] >> 8);
        }
    } else {
        return null;                                    // CMYK, YCbCr, ...
    }

    $rowBytes = intdiv($w * $spp * $bps + 7, 8);

    // ---------- dekomprese jednoho bloku (proužku nebo dlaždice) ----------
    $decodeChunk = function (string $chunk, int $chunkWidth, int $rows) use ($compression, $predictor, $spp, $bps, $le): string {
        $out = match ($compression) {
            1           => $chunk,
            5           => tiffLzwDecode($chunk),
            8, 32946    => tiffInflate($chunk),
            32773       => tiffPackBitsDecode($chunk),
            default     => throw new RuntimeException('nepodporovaná komprese'),
        };
        $rb   = intdiv($chunkWidth * $spp * $bps + 7, 8);
        $need = $rb * $rows;
        $out  = strlen($out) >= $need ? substr($out, 0, $need) : str_pad($out, $need, "\0");

        if ($predictor === 2) {
            if ($bps === 8) {
                for ($r = 0; $r < $rows; $r++) {
                    $base = $r * $rb;
                    for ($i = $spp; $i < $rb; $i++) {
                        $out[$base + $i] = chr((ord($out[$base + $i]) + ord($out[$base + $i - $spp])) & 0xFF);
                    }
                }
            } elseif ($bps === 16) {
                $f = $le ? 'v' : 'n';
                for ($r = 0; $r < $rows; $r++) {
                    $vals = array_values(unpack($f . '*', substr($out, $r * $rb, $rb)));
                    for ($i = $spp, $c = count($vals); $i < $c; $i++) {
                        $vals[$i] = ($vals[$i] + $vals[$i - $spp]) & 0xFFFF;
                    }
                    $out = substr_replace($out, pack($f . '*', ...$vals), $r * $rb, $rb);
                }
            } else {
                throw new RuntimeException('prediktor pro tuto hloubku');
            }
        } elseif ($predictor !== 1) {
            throw new RuntimeException('nepodporovaný prediktor');
        }
        return $out;
    };

    // ---------- složení řádků obrázku ----------
    $rowsData = [];
    if (isset($tags[324])) {                                    // dlaždice
        $tw = (int) $get(322, 0);
        $th = (int) $get(323, 0);
        if ($tw < 1 || $th < 1 || $bps < 8) {
            return null;
        }
        $offs   = $tags[324];
        $counts = $tags[325] ?? [];
        $across = intdiv($w + $tw - 1, $tw);
        $down   = intdiv($h + $th - 1, $th);
        $pixB   = intdiv($spp * $bps, 8);
        $tileRb = $tw * $pixB;
        for ($ty = 0; $ty < $down; $ty++) {
            $tiles = [];
            for ($tx = 0; $tx < $across; $tx++) {
                $idx = $ty * $across + $tx;
                if (!isset($offs[$idx], $counts[$idx])) {
                    return null;
                }
                $tiles[$tx] = $decodeChunk(substr($d, $offs[$idx], $counts[$idx]), $tw, $th);
            }
            for ($line = 0; $line < $th && $ty * $th + $line < $h; $line++) {
                $row = '';
                for ($tx = 0; $tx < $across; $tx++) {
                    $cols = min($tw, $w - $tx * $tw);
                    $row .= substr($tiles[$tx], $line * $tileRb, $cols * $pixB);
                }
                $rowsData[] = $row;
            }
        }
    } else {                                                    // proužky
        $offs   = $tags[273] ?? null;
        $counts = $tags[279] ?? null;
        if (!$offs) {
            return null;
        }
        $rps = (int) $get(278, $h);
        $rps = $rps < 1 || $rps > $h ? $h : $rps;
        $y = 0;
        foreach ($offs as $s => $off) {
            if ($y >= $h) {
                break;
            }
            $rows  = min($rps, $h - $y);
            $size  = $counts[$s] ?? ($len - $off);
            $strip = $decodeChunk(substr($d, $off, $size), $w, $rows);
            for ($r = 0; $r < $rows; $r++) {
                $rowsData[] = substr($strip, $r * $rowBytes, $rowBytes);
            }
            $y += $rows;
        }
        if ($y < $h) {
            return null;
        }
    }

    // ---------- úpravy hodnot pro PNG ----------
    $mask = $invert ? str_repeat("\xFF", $rowBytes) : null;
    foreach ($rowsData as $i => $row) {
        if ($bps === 16 && $le) {                   // PNG chce 16bitové hodnoty big endian
            $row = pack('n*', ...array_values(unpack('v*', $row)));
        }
        if ($invert) {
            $row = $colorType === 4 ? tiffInvertGray($row, $bps) : ($row ^ $mask);
        }
        $rowsData[$i] = "\0" . $row;               // PNG filtr 0 (žádný)
    }

    $chunk = fn(string $type, string $data): string
        => pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));

    return "\x89PNG\r\n\x1a\n"
        . $chunk('IHDR', pack('NNCCCCC', $w, $h, $bps, $colorType, 0, 0, 0))
        . ($plte !== null ? $chunk('PLTE', $plte) : '')
        . $chunk('IDAT', gzcompress(implode('', $rowsData), 1))
        . $chunk('IEND', '');
}

/** Inverze jen šedé složky u šedá+alfa (alfa zůstává). */
function tiffInvertGray(string $row, int $bps): string
{
    $step = $bps === 16 ? 2 : 1;
    for ($i = 0, $n = strlen($row); $i < $n; $i += 2 * $step) {
        for ($k = 0; $k < $step; $k++) {
            $row[$i + $k] = chr(255 - ord($row[$i + $k]));
        }
    }
    return $row;
}

/** LZW podle TIFF 6.0 (kódy od nejvyššího bitu, "early change"). */
function tiffLzwDecode(string $in): string
{
    static $base = null;
    if ($base === null) {
        $base = [];
        for ($i = 0; $i < 256; $i++) {
            $base[$i] = chr($i);
        }
    }
    $len  = strlen($in);
    $in  .= "\0\0\0";
    $total = $len * 8;
    $pos  = 0;
    $bits = 9;
    $dict = $base;
    $next = 258;
    $prev = null;
    $out  = [];

    while ($pos + $bits <= $total) {
        $byte = $pos >> 3;
        $v    = (ord($in[$byte]) << 16) | (ord($in[$byte + 1]) << 8) | ord($in[$byte + 2]);
        $code = ($v >> (24 - ($pos & 7) - $bits)) & ((1 << $bits) - 1);
        $pos += $bits;

        if ($code === 257) {
            break;                                  // konec dat
        }
        if ($code === 256) {                        // vymazání slovníku
            $dict = $base;
            $next = 258;
            $bits = 9;
            $prev = null;
            continue;
        }
        if ($prev === null) {
            if (!isset($dict[$code])) {
                break;
            }
            $out[] = $prev = $dict[$code];
            continue;
        }
        if (isset($dict[$code])) {
            $entry = $dict[$code];
        } elseif ($code === $next) {
            $entry = $prev . $prev[0];
        } else {
            break;                                  // poškozená data
        }
        $out[] = $entry;
        if ($next < 4096) {
            $dict[$next++] = $prev . $entry[0];
        }
        $prev = $entry;
        if ($next >= (1 << $bits) - 1 && $bits < 12) {
            $bits++;
        }
    }
    return implode('', $out);
}

function tiffPackBitsDecode(string $in): string
{
    $out = [];
    $i   = 0;
    $len = strlen($in);
    while ($i < $len) {
        $n = ord($in[$i++]);
        if ($n < 128) {
            $out[] = substr($in, $i, $n + 1);
            $i += $n + 1;
        } elseif ($n > 128) {
            $out[] = str_repeat($in[$i] ?? "\0", 257 - $n);
            $i++;
        }
        // 128 = nic
    }
    return implode('', $out);
}

function tiffInflate(string $in): string
{
    $out = @gzuncompress($in);
    if ($out === false) {
        $out = @gzinflate($in);
    }
    if ($out === false) {
        throw new RuntimeException('Deflate');
    }
    return $out;
}
