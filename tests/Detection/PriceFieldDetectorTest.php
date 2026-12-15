<?php

namespace DataHelm\Crawler\Tests\Detection;

use DataHelm\Crawler\Detection\PriceFieldDetector;
use DataHelm\Crawler\Scraping\ItemExtractor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;

final class PriceFieldDetectorTest extends TestCase
{
    private function card(string $html): \DOMElement
    {
        $doc = new \DOMDocument();
        $doc->loadHTML('<?xml encoding="UTF-8"><div class="card">' . $html . '</div>');
        $card = $doc->getElementsByTagName('div')->item(0);
        $this->assertInstanceOf(\DOMElement::class, $card);

        return $card;
    }

    /** Keep the currency prefix and the original thousands and decimal separators. */
    public static function prices(): array
    {
        return [
            'dollars' => ['$1,299.95'],
            'US dollars' => ['US$ 12.50'],
            'reais' => ['R$ 1.299,95'],
            'euros' => ['€ 29,90'],
            'pounds' => ['£19.99'],
        ];
    }

    /** A wrapper also contains the price text, but only the inner node identifies the amount. */
    #[DataProvider('prices')]
    public function test_extracts_only_the_price_from_the_innermost_match(string $price): void
    {
        $node = $this->card('<p class="offer"><span class="amount">Now ' . $price . ' each</span></p>');
        $field = (new PriceFieldDetector())->detect($node);

        $this->assertNotNull($field);
        $this->assertSame('span.amount', $field->css);
        $item = (new ItemExtractor([$field]))->extract(new Crawler($node));
        $this->assertSame($price, $item->get('price'));
    }

    /** Stock counts and standalone currency labels should not produce a price field. */
    public function test_ignores_plain_numbers_and_currency_without_an_amount(): void
    {
        $node = $this->card('<span>12 in stock</span><span>Prices in €</span>');

        $this->assertNull((new PriceFieldDetector())->detect($node));
    }

    /** An empty preset should still recognize the default currencies. */
    public function test_empty_patterns_fall_back_to_defaults(): void
    {
        $node = $this->card('<span>£12</span>');

        $this->assertNotNull((new PriceFieldDetector([]))->detect($node));
    }

    /** A custom preset replaces the defaults and its first matching pattern wins. */
    public function test_uses_the_first_matching_custom_pattern(): void
    {
        $node = $this->card('<del>$15</del><span>Sale 120 SEK</span>');
        $detector = new PriceFieldDetector(['/\d+ SEK/', '/\d+\s+[A-Z]{3}/']);
        $field = $detector->detect($node);

        $this->assertNotNull($field);
        $this->assertSame('/\d+ SEK/', $field->regex);
        $item = (new ItemExtractor([$field]))->extract(new Crawler($node));
        $this->assertSame('120 SEK', $item->get('price'));
    }
}
