<?php

declare(strict_types=1);

namespace Devanagari\Reshaper\Tests;

use Devanagari\Reshaper\DevanagariReshaper;
use PHPUnit\Framework\TestCase;

class DevanagariReshaperTest extends TestCase
{
    // ── reshapeText ──────────────────────────────────────────────────────────

    public function testEmptyStringReturnsEmpty(): void
    {
        $this->assertSame('', DevanagariReshaper::reshapeText(''));
    }

    public function testPlainLatinIsUntouched(): void
    {
        $this->assertSame('Hello World', DevanagariReshaper::reshapeText('Hello World'));
    }

    /**
     * Simple consonant: क + ि → ि + क
     * U+0915 + U+093F  →  U+093F + U+0915
     */
    public function testSimpleConsonantIMatra(): void
    {
        $input    = "\u{0915}\u{093F}";   // कि (logical order)
        $expected = "\u{093F}\u{0915}";   // िक (visual order)

        $this->assertSame($expected, DevanagariReshaper::reshapeText($input));
    }

    /**
     * Word: किताब (k-i-t-a-b)
     * Logical: क + ि + त + ा + ब
     * Only क + ि needs swapping; ता is unaffected (aa-matra stays after)
     */
    public function testWordKitab(): void
    {
        // क ि त ा ब
        $input    = "\u{0915}\u{093F}\u{0924}\u{093E}\u{092C}";
        $expected = "\u{093F}\u{0915}\u{0924}\u{093E}\u{092C}";

        $this->assertSame($expected, DevanagariReshaper::reshapeText($input));
    }

    /**
     * Nukta consonant: ड + ़ + ि → ि + ड + ़
     * (combining nukta variant — not pre-composed)
     */
    public function testNuktaCombiningIMatra(): void
    {
        $input    = "\u{0921}\u{093C}\u{093F}";  // ड़ि
        $expected = "\u{093F}\u{0921}\u{093C}";  // िड़

        $this->assertSame($expected, DevanagariReshaper::reshapeText($input));
    }

    /**
     * Pre-composed nukta form: ज़ (U+095B) + ि
     */
    public function testPreComposedNuktaFormIMatra(): void
    {
        $input    = "\u{095B}\u{093F}";  // ज़ि
        $expected = "\u{093F}\u{095B}";  // िज़

        $this->assertSame($expected, DevanagariReshaper::reshapeText($input));
    }

    /**
     * Single conjunct: क्ष + ि  (ka + virama + sha)
     * → ि + क्ष
     */
    public function testSingleConjunctIMatra(): void
    {
        // क + ् + ष + ि
        $input    = "\u{0915}\u{094D}\u{0937}\u{093F}";
        $expected = "\u{093F}\u{0915}\u{094D}\u{0937}";

        $this->assertSame($expected, DevanagariReshaper::reshapeText($input));
    }

    /**
     * Deep conjunct: स्त्र + ि  (sa + virama + ta + virama + ra)
     * → ि + स्त्र
     */
    public function testDeepConjunctIMatra(): void
    {
        // स + ् + त + ् + र + ि
        $input    = "\u{0938}\u{094D}\u{0924}\u{094D}\u{0930}\u{093F}";
        $expected = "\u{093F}\u{0938}\u{094D}\u{0924}\u{094D}\u{0930}";

        $this->assertSame($expected, DevanagariReshaper::reshapeText($input));
    }

    /**
     * Multiple i-matra occurrences in one string
     */
    public function testMultipleIMatrasInString(): void
    {
        // कि + space + गि
        $input    = "\u{0915}\u{093F} \u{0917}\u{093F}";
        $expected = "\u{093F}\u{0915} \u{093F}\u{0917}";

        $this->assertSame($expected, DevanagariReshaper::reshapeText($input));
    }

    /**
     * Invisible markers (BOM, ZWNJ, ZWJ) are stripped before processing
     */
    public function testInvisibleMarkersAreStripped(): void
    {
        $bom   = "\xEF\xBB\xBF";
        $zwnj  = "\xE2\x80\x8C";
        $input = $bom . $zwnj . "\u{0915}\u{093F}";

        $this->assertSame("\u{093F}\u{0915}", DevanagariReshaper::reshapeText($input));
    }

    // ── reshapeHtml ──────────────────────────────────────────────────────────

    /**
     * HTML tag attributes must NOT be modified
     */
    public function testHtmlAttributesAreUntouched(): void
    {
        // class name with Devanagari characters in it (contrived but possible)
        $input    = '<span class="' . "\u{0915}\u{093F}" . '">text</span>';
        // Only the text node "text" is processed; attribute stays intact
        $this->assertSame($input, DevanagariReshaper::reshapeHtml($input));
    }

    /**
     * Text node inside an HTML tag is reshaped
     */
    public function testHtmlTextNodeIsReshaped(): void
    {
        $input    = '<p>' . "\u{0915}\u{093F}" . '</p>';
        $expected = '<p>' . "\u{093F}\u{0915}" . '</p>';

        $this->assertSame($expected, DevanagariReshaper::reshapeHtml($input));
    }

    public function testHtmlEmptyStringReturnsEmpty(): void
    {
        $this->assertSame('', DevanagariReshaper::reshapeHtml(''));
    }

    // ── reshapeArray ─────────────────────────────────────────────────────────

    public function testReshapeArray(): void
    {
        $input = [
            "\u{0915}\u{093F}",   // कि
            'hello',
            "\u{0938}\u{094D}\u{0924}\u{094D}\u{0930}\u{093F}", // स्त्रि
        ];

        $result = DevanagariReshaper::reshapeArray($input);

        $this->assertSame("\u{093F}\u{0915}", $result[0]);
        $this->assertSame('hello', $result[1]);
        $this->assertSame("\u{093F}\u{0938}\u{094D}\u{0924}\u{094D}\u{0930}", $result[2]);
    }

    // ── needsReshaping ───────────────────────────────────────────────────────

    public function testNeedsReshapingReturnsTrueForUnreshaped(): void
    {
        $this->assertTrue(DevanagariReshaper::needsReshaping("\u{0915}\u{093F}"));
    }

    public function testNeedsReshapingReturnsFalseForAlreadyReshaped(): void
    {
        $this->assertFalse(DevanagariReshaper::needsReshaping("\u{093F}\u{0915}"));
    }

    public function testNeedsReshapingReturnsFalseForNonDevanagari(): void
    {
        $this->assertFalse(DevanagariReshaper::needsReshaping('Hello World'));
    }
}
