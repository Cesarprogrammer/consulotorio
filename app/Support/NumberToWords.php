<?php

namespace App\Support;

/** Cantidades con letra para recibos: 1250.5 → "MIL DOSCIENTOS CINCUENTA PESOS 50/100 M.N." */
class NumberToWords
{
    private const UNITS = ['', 'UN', 'DOS', 'TRES', 'CUATRO', 'CINCO', 'SEIS', 'SIETE', 'OCHO', 'NUEVE', 'DIEZ',
        'ONCE', 'DOCE', 'TRECE', 'CATORCE', 'QUINCE', 'DIECISÉIS', 'DIECISIETE', 'DIECIOCHO', 'DIECINUEVE', 'VEINTE',
        'VEINTIÚN', 'VEINTIDÓS', 'VEINTITRÉS', 'VEINTICUATRO', 'VEINTICINCO', 'VEINTISÉIS', 'VEINTISIETE', 'VEINTIOCHO', 'VEINTINUEVE'];
    private const TENS = ['', '', '', 'TREINTA', 'CUARENTA', 'CINCUENTA', 'SESENTA', 'SETENTA', 'OCHENTA', 'NOVENTA'];
    private const HUNDREDS = ['', 'CIENTO', 'DOSCIENTOS', 'TRESCIENTOS', 'CUATROCIENTOS', 'QUINIENTOS', 'SEISCIENTOS', 'SETECIENTOS', 'OCHOCIENTOS', 'NOVECIENTOS'];

    public static function pesos(float $amount): string
    {
        $amount = round($amount, 2);
        $int = (int) floor($amount);
        $cents = (int) round(($amount - $int) * 100);
        $words = $int === 0 ? 'CERO' : self::number($int);
        // "un millón de pesos", "un peso"
        $suffix = $int === 1 ? 'PESO' : (($int > 0 && $int % 1000000 === 0) ? 'DE PESOS' : 'PESOS');
        return trim("$words $suffix ".str_pad((string) $cents, 2, '0', STR_PAD_LEFT).'/100 M.N.');
    }

    private static function number(int $n): string
    {
        if ($n >= 1000000) {
            $m = intdiv($n, 1000000);
            $rest = $n % 1000000;
            return trim(($m === 1 ? 'UN MILLÓN' : self::number($m).' MILLONES').($rest ? ' '.self::number($rest) : ''));
        }
        if ($n >= 1000) {
            $k = intdiv($n, 1000);
            $rest = $n % 1000;
            return trim(($k === 1 ? 'MIL' : self::number($k).' MIL').($rest ? ' '.self::number($rest) : ''));
        }
        if ($n >= 100) {
            if ($n === 100) return 'CIEN';
            $rest = $n % 100;
            return trim(self::HUNDREDS[intdiv($n, 100)].($rest ? ' '.self::number($rest) : ''));
        }
        if ($n < 30) return self::UNITS[$n];
        $u = $n % 10;
        return self::TENS[intdiv($n, 10)].($u ? ' Y '.self::UNITS[$u] : '');
    }
}
