<?php

/**
 * The stored chart survives a save by a user without unfiltered_html
 * (docs/SPEC.md, section 7, case 4).
 *
 * WordPress runs every string block attribute through wp_kses when the saving
 * user lacks unfiltered_html, and the `post` allowed tags have no SVG elements.
 * On a multisite only super admins have unfiltered_html, so a site Editor is
 * that user; on a single site an Editor has it, so an Author stands in. The
 * chart is stored base64-encoded so that nothing in it looks like a tag. This
 * test saves the same chart both ways: the encoded one must come back byte for
 * byte, and the raw one must not, which shows the test can tell them apart.
 *
 * @see includes/ChartImage.php
 */

declare(strict_types=1);

namespace UAMSWeb\Flowchart\Tests\Integration;

use UAMSWeb\Flowchart\ChartImage;
use UAMSWeb\Flowchart\Fingerprint;
use UAMSWeb\Flowchart\Plugin;
use UAMSWeb\Flowchart\Tests\Support\IntegrationTestCase;

final class ChartStorageTest extends IntegrationTestCase
{
    /**
     * A chart Mermaid 12.4.1 drew for the referral fixture.
     */
    private function svg(): string
    {
        return rtrim((string) file_get_contents(__DIR__.'/../Fixtures/referral.svg'), "\n");
    }

    /**
     * The referral fixture's attributes.
     *
     * @return array<string, mixed>
     */
    private function attributes(): array
    {
        $decoded = json_decode((string) file_get_contents(__DIR__.'/../Fixtures/referral.json'), true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Logs in a user who lacks unfiltered_html: a site Editor on a multisite,
     * an Author on a single site.
     */
    private function logInWithoutUnfilteredHtml(): void
    {
        $role = is_multisite() ? 'editor' : 'author';
        $user = self::factory()->user->create(['role' => $role]);

        $this->assertIsInt($user);
        wp_set_current_user($user);

        $this->assertFalse(current_user_can('unfiltered_html'), "A {$role} here must lack unfiltered_html, or this test proves nothing.");
    }

    /**
     * Saves a post holding one Flowchart block and reads the block's attributes back.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function saveAndReadBack(array $attributes): array
    {
        $markup = serialize_block([
            'blockName' => Plugin::BLOCK,
            'attrs' => $attributes,
            'innerBlocks' => [],
            'innerHTML' => '',
            'innerContent' => [],
        ]);

        // wp_insert_post expects slashed data, as a form submission sends it.
        $post = wp_insert_post(wp_slash([
            'post_title' => 'Flowchart storage',
            'post_content' => $markup,
            'post_status' => 'draft',
        ]), true);

        $this->assertIsInt($post);

        $blocks = array_values(array_filter(
            parse_blocks((string) get_post_field('post_content', $post, 'raw')),
            static fn (array $block): bool => $block['blockName'] === Plugin::BLOCK
        ));

        $this->assertCount(1, $blocks);

        return $blocks[0]['attrs'];
    }

    public function test_kses_is_filtering_this_user_s_saves(): void
    {
        $this->logInWithoutUnfilteredHtml();

        // The control: the tags of a script in an ordinary string attribute are
        // removed, so the filters the claim rests on are running. WordPress 7.0
        // keeps the script's text and 7.2 removes it too, so only the tags are
        // asserted.
        $saved = $this->saveAndReadBack(['title' => 'Steps<script>alert(1)</script>']);

        $this->assertIsString($saved['title']);
        $this->assertStringStartsWith('Steps', $saved['title']);
        $this->assertStringNotContainsString('<', $saved['title']);
    }

    public function test_a_base64_chart_survives_byte_for_byte(): void
    {
        $this->logInWithoutUnfilteredHtml();

        $attributes = $this->attributes();
        $attributes['chart'] = base64_encode($this->svg());
        $attributes['chartFingerprint'] = Fingerprint::of($attributes['steps']);

        $saved = $this->saveAndReadBack($attributes);

        $this->assertSame($attributes['chart'], $saved['chart']);
        $this->assertSame($attributes['chartFingerprint'], $saved['chartFingerprint']);
        $this->assertSame($attributes['steps'], $saved['steps']);

        // And it is still a chart the page would show beside these steps.
        $this->assertSame($this->svg(), ChartImage::forBlock($saved)?->svg);
    }

    public function test_the_same_chart_stored_unencoded_does_not_survive(): void
    {
        $this->logInWithoutUnfilteredHtml();

        $attributes = $this->attributes();
        $attributes['chart'] = $this->svg();

        $saved = $this->saveAndReadBack($attributes);

        $this->assertIsString($saved['chart']);
        $this->assertNotSame($this->svg(), $saved['chart']);
        $this->assertStringNotContainsString('<svg', $saved['chart']);
    }
}
