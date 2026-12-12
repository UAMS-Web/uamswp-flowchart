/**
 * Flowchart block: the editor.
 *
 * Written against the `wp` globals with createElement, not JSX, because the
 * plugin deploys from a branch with no build step. This first version only
 * registers the block: the editor shows a placeholder and the block saves
 * nothing. The step editor and the server-rendered output follow in later
 * changes (docs/SPEC.md, section 6).
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var Placeholder = wp.components.Placeholder;

	wp.blocks.registerBlockType( 'uamswp/flowchart', {
		edit: function () {
			return el(
				'div',
				useBlockProps(),
				el( Placeholder, {
					icon: 'networking',
					label: __( 'Flowchart', 'uamswp-flowchart' ),
					instructions: __(
						'This block is not ready to use yet. Steps are added in a later version.',
						'uamswp-flowchart'
					),
				} )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
