<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Spanish coordinating-conjunction euphony (RAE).
 *
 * - y → e before a word that starts with the /i/ sound (i- / hi-),
 *   but keep y before y- and before hie-/hia- (/ye/).
 * - o → u before a word that starts with o- / ho-.
 *
 * Use when composing authored ES phrases so literal "y invita" / "o otros" cannot regress.
 */
final class SpanishConjunction
{
    /**
     * Conjunction "y" or "e" appropriate before $following.
     */
    public static function y(string $following): string
    {
        $word = self::firstWord($following);
        if ($word === '') {
            return 'y';
        }

        // Keep y before words starting with y- (yegua) or hie-/hia- (hierro, hiato).
        if (preg_match('/^y/iu', $word) === 1) {
            return 'y';
        }
        if (preg_match('/^hi[ae]/iu', $word) === 1) {
            return 'y';
        }

        // e before i- or hi- (/i/ sound): invita, hijos, independencia.
        if (preg_match('/^h?i/iu', $word) === 1) {
            return 'e';
        }

        return 'y';
    }

    /**
     * Conjunction "o" or "u" appropriate before $following.
     */
    public static function o(string $following): string
    {
        $word = self::firstWord($following);
        if ($word === '') {
            return 'o';
        }

        // u before o- or ho-: otros, hojas, once.
        if (preg_match('/^h?o/iu', $word) === 1) {
            return 'u';
        }

        return 'o';
    }

    /** "izquierda e invita" / "padre e hijo" */
    public static function joinY(string $left, string $right): string
    {
        $left = rtrim($left);
        $right = ltrim($right);
        if ($left === '') {
            return $right;
        }
        if ($right === '') {
            return $left;
        }

        return $left . ' ' . self::y($right) . ' ' . $right;
    }

    /** "uno u otro" / "plata u oro" */
    public static function joinO(string $left, string $right): string
    {
        $left = rtrim($left);
        $right = ltrim($right);
        if ($left === '') {
            return $right;
        }
        if ($right === '') {
            return $left;
        }

        return $left . ' ' . self::o($right) . ' ' . $right;
    }

    private static function firstWord(string $text): string
    {
        $text = ltrim($text);
        if ($text === '') {
            return '';
        }

        if (preg_match('/^[\p{L}\p{M}]+/u', $text, $m) !== 1) {
            return '';
        }

        return $m[0];
    }
}
