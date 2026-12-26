<?php

namespace Tests\Models;

use App\Enums\ModelAttribute;
use App\Models\Link;
use App\Models\User;
use App\Settings\SystemSettings;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Regression tests for GHSA-jwp5-3j6w-75jw: the thumbnail URL is supplied by the
 * bookmarked website and printed into a CSS url(). Escaping for HTML is not enough
 * there, because browsers decode the attribute before they parse the CSS.
 */
class LinkThumbnailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    public static function maliciousThumbnails(): array
    {
        return [
            'single quote' => ["https://evil.example/x');position:fixed;inset:0;z-index:9999;/*"],
            'escaped quote' => ["https://evil.example/x\\');position:fixed;inset:0;z-index:9999;/*"],
            'line break' => ["https://evil.example/x\n);position:fixed;inset:0;z-index:9999;/*"],
        ];
    }

    #[DataProvider('maliciousThumbnails')]
    public function test_link_details_do_not_allow_css_injection(string $thumbnail): void
    {
        $link = $this->createLinkWithThumbnail($thumbnail);

        $this->assertOnlyBackgroundImage($this->get('links/' . $link->id)->assertOk()->getContent());
    }

    #[DataProvider('maliciousThumbnails')]
    public function test_guest_cards_do_not_allow_css_injection(string $thumbnail): void
    {
        $this->createLinkWithThumbnail($thumbnail);

        $this->assertOnlyBackgroundImage($this->getGuestCards());
    }

    public function test_regular_thumbnails_are_still_shown(): void
    {
        $thumbnail = 'https://example.com/image (1).png?w=200&h=100';
        $link = $this->createLinkWithThumbnail($thumbnail);

        foreach ([$this->get('links/' . $link->id)->getContent(), $this->getGuestCards()] as $html) {
            $style = $this->getThumbnailStyle($html);
            $this->assertStringContainsString('https://example.com/image', $style);
            $this->assertStringContainsString('.png?w=200&h=100', $style);
            $this->assertOnlyBackgroundImage($html);
        }
    }

    private function createLinkWithThumbnail(string $thumbnail): Link
    {
        Http::fake(['*' => Http::response(
            '<!DOCTYPE html><head><title>Test</title><meta property="og:image" content="' . $thumbnail . '"></head></html>'
        )]);

        $this->actingAs(User::factory()->create())->post('links', [
            'url' => 'https://example.com',
            'visibility' => ModelAttribute::VISIBILITY_PUBLIC,
        ])->assertRedirect();

        return Link::latest('id')->firstOrFail();
    }

    private function getGuestCards(): string
    {
        auth()->logout();
        SystemSettings::fake(['guest_access_enabled' => true, 'setup_completed' => true]);

        // Visitors can switch the display mode themselves
        return $this->get('guest/links?link-display=' . Link::DISPLAY_CARDS)->assertOk()->getContent();
    }

    /**
     * Returns the style attribute of the thumbnail the way a browser passes it on to its CSS parser.
     */
    private function getThumbnailStyle(string $html): string
    {
        $document = new DOMDocument();
        $document->loadHTML($html, LIBXML_NOERROR);
        $nodes = (new DOMXPath($document))->query('//a[contains(@style, "background-image")]');

        $this->assertCount(1, $nodes, 'The page must contain exactly one thumbnail.');

        return $nodes->item(0)->getAttribute('style');
    }

    /**
     * The style must consist of a single quoted url() without anything that could end the string early.
     */
    private function assertOnlyBackgroundImage(string $html): void
    {
        $this->assertMatchesRegularExpression(
            '/\A\s*background-image:\s*url\(\'[^\'\\\\\r\n\f]*\'\)\s*;\s*\z/',
            $this->getThumbnailStyle($html)
        );
    }
}
