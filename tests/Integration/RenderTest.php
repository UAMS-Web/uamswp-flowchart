<?php

/**
 * The block rendered by WordPress: the wrapper WordPress adds, the stylesheet
 * it enqueues, and ids that stay unique across blocks on one page
 * (docs/SPEC.md, section 4, the text version, and section 7, cases 6 and 9).
 *
 * @see includes/Plugin.php
 * @see includes/Renderer.php
 */

declare(strict_types=1);

namespace UAMSWeb\Flowchart\Tests\Integration;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use UAMSWeb\Flowchart\Fingerprint;
use UAMSWeb\Flowchart\Plugin;
use UAMSWeb\Flowchart\Tests\Support\IntegrationTestCase;

final class RenderTest extends IntegrationTestCase
{
    /**
     * A fixture's attributes.
     *
     * @return array<string, mixed>
     */
    private function fixture(string $name): array
    {
        $decoded = json_decode((string) file_get_contents(__DIR__.'/../Fixtures/'.$name.'.json'), true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Render blocks as a post's content is rendered.
     *
     * @param  list<array<string, mixed>>  $blocks  Each block's attributes.
     */
    private function render(array $blocks): DOMXPath
    {
        $markup = '';

        foreach ($blocks as $attributes) {
            $markup .= serialize_block([
                'blockName' => Plugin::BLOCK,
                'attrs' => $attributes,
                'innerBlocks' => [],
                'innerHTML' => '',
                'innerContent' => [],
            ]);
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>'.do_blocks($markup).'</body></html>');
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($document);
    }

    /**
     * The nodes a query finds.
     *
     * @return list<DOMNode>
     */
    private function nodes(DOMXPath $xpath, string $query): array
    {
        $list = $xpath->query($query);

        $this->assertNotFalse($list, $query);

        $out = [];

        foreach ($list as $node) {
            if ($node instanceof DOMNode) {
                $out[] = $node;
            }
        }

        return $out;
    }

    /**
     * The text of the nodes a query finds.
     *
     * @return list<string>
     */
    private function values(DOMXPath $xpath, string $query): array
    {
        return array_map(static fn (DOMNode $node): string => trim($node->textContent), $this->nodes($xpath, $query));
    }

    public function test_the_referral_renders_inside_the_wrapper_wordpress_adds(): void
    {
        $xpath = $this->render([[...$this->fixture('referral'), 'anchor' => 'spine-referral']]);
        $section = $this->nodes($xpath, '//section')[0] ?? null;

        $this->assertInstanceOf(DOMElement::class, $section);
        $this->assertSame('spine-referral', $section->getAttribute('id'));
        $this->assertStringContainsString('wp-block-uamswp-flowchart', $section->getAttribute('class'));
        $this->assertStringContainsString('uamswp-fc uams-module alignfull bg-auto uamswp-fc--wide', $section->getAttribute('class'));

        $heading = $section->getAttribute('aria-labelledby');
        $this->assertSame(['Getting a referral to the Spine Clinic'], $this->values($xpath, '//h2[@id="'.$heading.'"]'));

        $ids = $this->values($xpath, '//ol/li/@id');
        $this->assertCount(4, $ids);

        foreach ($this->values($xpath, '//a/@href') as $href) {
            $this->assertContains(substr($href, 1), $ids);
        }

        $this->assertSame(['Then go to step 2: Do you have a referral?'], $this->values($xpath, '//li[3]/p[@class="uamswp-fc__then"]'));
        $this->assertSame([], $this->values($xpath, '//div[@class="uamswp-fc__notes"]'));
    }

    public function test_two_blocks_on_one_page_share_no_id(): void
    {
        $xpath = $this->render([$this->fixture('referral'), $this->fixture('referral')]);
        $ids = $this->values($xpath, '//*/@id');

        $this->assertCount(10, $ids);
        $this->assertSame($ids, array_values(array_unique($ids)));
    }

    public function test_rendering_the_block_enqueues_its_stylesheet(): void
    {
        $this->render([$this->fixture('simple')]);

        $this->assertTrue(wp_style_is('uamswp-flowchart-style', 'enqueued'));
        $this->assertStringEndsWith('blocks/flowchart/style.css', (string) wp_styles()->registered['uamswp-flowchart-style']->src);
    }

    public function test_a_matching_chart_is_shown_and_a_stale_one_is_not(): void
    {
        $attributes = $this->fixture('referral');
        $attributes['chart'] = base64_encode(rtrim((string) file_get_contents(__DIR__.'/../Fixtures/referral.svg'), "\n"));
        $attributes['chartFingerprint'] = Fingerprint::of($attributes['steps']);

        $matching = $this->render([$attributes]);
        $stale = $this->render([$this->fixture('stale')]);

        $this->assertCount(1, $this->nodes($matching, '//figure[@aria-hidden="true"]/img[@alt=""]'));
        $this->assertCount(0, $this->nodes($stale, '//figure|//img'));
        $this->assertCount(count($this->fixture('stale')['steps']), $this->nodes($stale, '//ol/li'));
    }
}
