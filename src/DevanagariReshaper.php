<?php

declare(strict_types=1);

namespace Devanagari\Reshaper;

/**
 * DevanagariReshaper
 *
 * Corrects visual rendering order of Devanagari script characters,
 * primarily handling the i-matra (ि) reordering problem for display engines
 * that do not perform Unicode shaping (e.g. older PDF libs, canvas renderers).
 *
 * Unicode blocks handled:
 *   - Devanagari consonants:   U+0915–U+0939
 *   - Nukta forms:             U+0958–U+095F  (क़ ख़ ग़ ज़ ड़ ढ़ फ़ य़)
 *   - Virama (halant):         U+094D
 *   - I-matra (short i):       U+093F
 *   - Nukta combiner:          U+093C
 */
class DevanagariReshaper
{
    // ── Unicode constants ────────────────────────────────────────────────────

    /** Base Devanagari consonants (क–ह) */
    private const CONSONANTS = '[\x{0915}-\x{0939}]';

    /** Pre-composed nukta forms (क़ ख़ ग़ ज़ ड़ ढ़ फ़ य़) */
    private const NUKTA_FORMS = '[\x{0958}-\x{095F}]';

    /** Combining nukta — attaches below a consonant to modify it */
    private const NUKTA = '\x{093C}';

    /** Virama / halant — suppresses inherent vowel, used in conjuncts */
    private const VIRAMA = '\x{094D}';

    /** Short-i matra — visually precedes its consonant cluster */
    private const I_MATRA = '\x{093F}';

    /** Hidden Unicode markers that break regex matching */
    private const INVISIBLE_MARKERS = [
        "\xEF\xBB\xBF",  // BOM
        "\xE2\x80\x8C",  // ZWNJ
        "\xE2\x80\x8D",  // ZWJ
    ];

    // ── Public API ───────────────────────────────────────────────────────────

    /**
     * Reshape Devanagari text within an HTML string.
     *
     * Only text nodes are processed — HTML tags and attribute values are
     * left untouched to prevent corruption of class names, src paths, etc.
     *
     * @param  string $html  Raw HTML (or plain text) containing Devanagari
     * @return string        Reshaped output ready for legacy renderers
     */
    public static function reshapeHtml(string $html): string
    {
        if ($html === '') {
            return $html;
        }

        $html = self::stripInvisibleMarkers($html);

        // Process only content between tags (text nodes)
        return (string) preg_replace_callback(
            '/(?<=>|^)([^<]+)(?=<|$)/u',
            static fn (array $m): string => self::reshapeText($m[1]),
            $html
        );
    }

    /**
     * Reshape plain Devanagari text (no HTML awareness).
     *
     * @param  string $text  Plain UTF-8 text
     * @return string        Reshaped text
     */
    public static function reshapeText(string $text): string
    {
        if ($text === '') {
            return $text;
        }

        $text = self::stripInvisibleMarkers($text);
        $text = self::swapIMatra($text);

        return $text;
    }

    /**
     * Reshape an array of strings in one pass.
     *
     * @param  string[] $items
     * @return string[]
     */
    public static function reshapeArray(array $items): array
    {
        return array_map([self::class, 'reshapeText'], $items);
    }

    /**
     * Check whether a string contains any i-matra sequences that need fixing.
     *
     * Useful as a cheap guard before calling reshape on large payloads.
     *
     * @param  string $text
     * @return bool
     */
    public static function needsReshaping(string $text): bool
    {
        // If i-matra appears AFTER a consonant anywhere, it needs reordering
        $consonant = self::buildConsonantUnit();
        $cluster   = self::buildCluster($consonant);
        $iMatra    = self::I_MATRA;

        return (bool) preg_match("/{$cluster}{$iMatra}/u", $text);
    }

    // ── Core engine ──────────────────────────────────────────────────────────

    /**
     * Move each i-matra to visually precede its full consonant cluster.
     *
     * A "cluster" is one or more consonant units (base ± nukta) joined by
     * virama, e.g.:  स्त्र = स + ् + त + ् + र
     *
     * The i-matra is stored after the cluster in Unicode logical order but
     * must appear before the cluster in visual (display) order.
     */
    private static function swapIMatra(string $text): string
    {
        $unit    = self::buildConsonantUnit();
        $cluster = self::buildCluster($unit);
        $iMatra  = self::I_MATRA;

        return (string) preg_replace_callback(
            "/({$cluster}){$iMatra}/u",
            static fn (array $m): string => "\u{093F}" . $m[1],
            $text
        );
    }

    // ── Pattern builders ─────────────────────────────────────────────────────

    /**
     * A single consonant unit: base consonant (or pre-composed nukta form)
     * optionally followed by a combining nukta.
     *
     * Matches: क  ड  ज़ (pre-composed)  ड + ़ (combining nukta)
     */
    private static function buildConsonantUnit(): string
    {
        $base       = '(?:' . self::NUKTA_FORMS . '|' . self::CONSONANTS . self::NUKTA . '?)';
        return $base;
    }

    /**
     * A full conjunct cluster: one or more consonant units connected by virama.
     *
     * Matches: क  |  क्ष  |  स्त्र
     */
    private static function buildCluster(string $unit): string
    {
        $virama = self::VIRAMA;
        return "(?:{$unit})(?:{$virama}(?:{$unit}))*";
    }

    // ── Utilities ────────────────────────────────────────────────────────────

    private static function stripInvisibleMarkers(string $text): string
    {
        return str_replace(self::INVISIBLE_MARKERS, '', $text);
    }
}
