<?php

/**
 * The Flowchart block's markup.
 *
 * Prints what Renderer::view() gives it and computes nothing. Every value is
 * escaped here, so step text typed with `<` or quotes shows as typed.
 *
 * The chart comes before the list and is hidden from assistive technology:
 * the list carries every step, choice and target (docs/SPEC.md, section 5).
 *
 * @var array{wrapper_attributes: string, notes: list<string>, title: string, title_id: string, title_tag: string, intro: string, chart: ?array{src: string, width: int, height: int}, steps: list<array{id: string, title: string, details: string, choices: list<array{before: string, href: string, link: string, after: string}>, then: ?array{before: string, href: string, link: string, after: string}}>} $view
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

/**
 * Print one sentence: escaped text, the link text (a link to a step when there is an href), escaped text.
 *
 * @param  array{before: string, href: string, link: string, after: string}  $sentence
 */
$uamswp_flowchart_sentence = static function (array $sentence): void {
    echo esc_html($sentence['before']);

    if ($sentence['href'] !== '') {
        echo '<a href="'.esc_attr($sentence['href']).'">'.esc_html($sentence['link']).'</a>';
    } else {
        echo esc_html($sentence['link']);
    }

    echo esc_html($sentence['after']);
};
?>
<section <?php echo $view['wrapper_attributes']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes() escapes it.?>>
	<div class="uamswp-fc__inner">
		<?php if ($view['notes'] !== []) { ?>
			<div class="uamswp-fc__notes" role="note">
				<p><strong><?php esc_html_e('Check this block:', 'uamswp-flowchart'); ?></strong></p>
				<ul>
					<?php foreach ($view['notes'] as $uamswp_flowchart_note) { ?>
						<li><?php echo esc_html($uamswp_flowchart_note); ?></li>
					<?php } ?>
				</ul>
			</div>
		<?php } ?>
		<?php if ($view['title'] !== '') { ?>
			<<?php echo esc_html($view['title_tag']); ?> id="<?php echo esc_attr($view['title_id']); ?>" class="uamswp-fc__title module-title"><span class="title"><?php echo esc_html($view['title']); ?></span></<?php echo esc_html($view['title_tag']); ?>>
		<?php } ?>
		<?php if ($view['intro'] !== '') { ?>
			<p class="uamswp-fc__intro"><?php echo esc_html($view['intro']); ?></p>
		<?php } ?>
		<?php if ($view['chart'] !== null) { ?>
			<figure class="uamswp-fc__chart" aria-hidden="true">
				<img src="<?php echo esc_attr($view['chart']['src']); ?>" alt=""<?php if ($view['chart']['width'] > 0) { ?> width="<?php echo esc_attr((string) $view['chart']['width']); ?>" height="<?php echo esc_attr((string) $view['chart']['height']); ?>"<?php } ?>>
			</figure>
		<?php } ?>
		<?php if ($view['steps'] !== []) { ?>
			<ol class="uamswp-fc__steps">
				<?php foreach ($view['steps'] as $uamswp_flowchart_step) { ?>
					<li id="<?php echo esc_attr($uamswp_flowchart_step['id']); ?>">
						<p class="uamswp-fc__step-title"><?php echo esc_html($uamswp_flowchart_step['title']); ?></p>
						<?php if ($uamswp_flowchart_step['details'] !== '') { ?>
							<p class="uamswp-fc__details"><?php echo esc_html($uamswp_flowchart_step['details']); ?></p>
						<?php } ?>
						<?php if ($uamswp_flowchart_step['choices'] !== []) { ?>
							<ul class="uamswp-fc__choices">
								<?php foreach ($uamswp_flowchart_step['choices'] as $uamswp_flowchart_choice) { ?>
									<li><?php $uamswp_flowchart_sentence($uamswp_flowchart_choice); ?></li>
								<?php } ?>
							</ul>
						<?php } ?>
						<?php if ($uamswp_flowchart_step['then'] !== null) { ?>
							<p class="uamswp-fc__then"><?php $uamswp_flowchart_sentence($uamswp_flowchart_step['then']); ?></p>
						<?php } ?>
					</li>
				<?php } ?>
			</ol>
		<?php } ?>
	</div>
</section>
