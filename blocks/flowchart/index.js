/**
 * Flowchart block: the editor.
 *
 * Written against the `wp` globals with createElement, not JSX, because the
 * plugin deploys from a branch with no build step. The block is dynamic, so
 * save() returns null and the preview comes from the server through
 * ServerSideRender, wrapped in Disabled so its links do not act in the editor.
 *
 * While the block is selected it shows a form: the title and intro, then the
 * steps, each in its own group with move and remove buttons whose names
 * include the step. A step is a next step, with a menu for where it leads, or
 * a decision with 2 to 4 choices, each with a menu of steps. Menus list steps
 * by number and title and store the step's id, so a target follows its step
 * when the step moves. Removing a step that other steps lead to asks first.
 *
 * The checks in checks.js run on every change. While one fails, saving is
 * locked and a notice names the block and the problem (docs/SPEC.md,
 * section 3). When they pass, the chart is drawn: Mermaid is loaded the first
 * time a Flowchart block mounts, renders the definition from mermaid-source.js,
 * and the SVG is stored base64-encoded with the fingerprint from
 * fingerprint.js (section 4). When Mermaid cannot load or draw, the chart is
 * cleared and the post still saves.
 */
// The ARIA attribute names aria-describedby and aria-labelledby cannot be reworded.
// cspell:ignore describedby labelledby
( function ( wp, fc ) {
	'use strict';

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var useEffect = wp.element.useEffect;
	var useRef = wp.element.useRef;
	var useState = wp.element.useState;
	var __ = wp.i18n.__;
	var _n = wp.i18n._n;
	var sprintf = wp.i18n.sprintf;
	var blockEditor = wp.blockEditor;
	var components = wp.components;
	var ServerSideRender = wp.serverSideRender;

	var settings = window.uamswpFlowchartEditor || {};
	var limits = Object.assign( {}, fc.LIMITS, { chartBytes: 204800 }, settings.limits || {} );
	var backgrounds = settings.backgrounds || [ { value: 'bg-auto', label: __( 'Auto', 'uamswp-flowchart' ) } ];
	var widths = settings.widths || [ { value: 'wide', label: __( 'Wide', 'uamswp-flowchart' ) } ];
	var ConfirmDialog = components.__experimentalConfirmDialog || components.ConfirmDialog || null;

	/* The control props every core control here shares. */
	var sized = { __next40pxDefaultSize: true, __nextHasNoMarginBottom: true };

	function withSize( props ) {
		return Object.assign( {}, sized, props );
	}

	/*
	 * The saved value when it is one of the offered choices, else the fallback
	 * the block renders with, so a picker shows what the page displays.
	 */
	function offered( value, choices, fallback ) {
		return choices.some( function ( choice ) {
			return choice.value === value;
		} )
			? value
			: fallback;
	}

	function text( value ) {
		return typeof value === 'string' ? value : '';
	}

	/* The steps attribute as a list of step objects, whatever was stored. */
	function stepList( value ) {
		return Array.isArray( value )
			? value.map( function ( step ) {
					return step && typeof step === 'object' && ! Array.isArray( step ) ? step : {};
			  } )
			: [];
	}

	function choiceList( step ) {
		return Array.isArray( step.choices )
			? step.choices.map( function ( choice ) {
					return choice && typeof choice === 'object' && ! Array.isArray( choice ) ? choice : {};
			  } )
			: [];
	}

	/* A copy of the list with one item replaced, removed or moved. */
	function replaced( list, index, item ) {
		var copy = list.slice();
		copy[ index ] = item;
		return copy;
	}

	function removed( list, index ) {
		var copy = list.slice();
		copy.splice( index, 1 );
		return copy;
	}

	function moved( list, from, to ) {
		var copy = list.slice();
		var item = copy.splice( from, 1 )[ 0 ];
		copy.splice( to, 0, item );
		return copy;
	}

	/* A step id no other step in the list has. It is stored, never shown. */
	function newId( steps ) {
		var taken = {};
		steps.forEach( function ( step ) {
			taken[ text( step.id ) ] = true;
		} );
		var id;
		do {
			id = 'fc' + Math.random().toString( 36 ).slice( 2, 10 );
		} while ( taken[ id ] );
		return id;
	}

	function blankStep( steps ) {
		return { id: newId( steps ), title: '', details: '', type: 'next', next: '', choices: [] };
	}

	/*
	 * The starter templates, offered as block variations in the inserter and as
	 * buttons in an empty block. The text is an example for the editor to replace.
	 */
	var TEMPLATES = [
		{
			name: 'simple-process',
			title: __( 'Simple process', 'uamswp-flowchart' ),
			description: __( 'Three steps, one after another.', 'uamswp-flowchart' ),
			attributes: {
				title: __( 'Getting your flu shot', 'uamswp-flowchart' ),
				steps: [
					{ id: 'simple-1', title: __( 'Check in at the front desk', 'uamswp-flowchart' ), details: __( 'Bring your insurance card and a photo ID.', 'uamswp-flowchart' ), type: 'next', next: '', choices: [] },
					{ id: 'simple-2', title: __( 'Fill out the screening form', 'uamswp-flowchart' ), details: '', type: 'next', next: '', choices: [] },
					{ id: 'simple-3', title: __( 'Get your shot', 'uamswp-flowchart' ), details: '', type: 'next', next: '', choices: [] },
				],
			},
		},
		{
			name: 'yes-or-no-decision',
			title: __( 'Yes or no decision', 'uamswp-flowchart' ),
			description: __( 'A question with two answers, each leading to its own last step.', 'uamswp-flowchart' ),
			attributes: {
				title: __( 'Do you need to call the clinic?', 'uamswp-flowchart' ),
				steps: [
					{
						id: 'decision-1',
						title: __( 'Do you have a fever over 101 degrees?', 'uamswp-flowchart' ),
						details: '',
						type: 'decision',
						next: '',
						choices: [
							{ label: __( 'Yes', 'uamswp-flowchart' ), target: 'decision-2' },
							{ label: __( 'No', 'uamswp-flowchart' ), target: 'decision-3' },
						],
					},
					{ id: 'decision-2', title: __( 'Call the clinic today', 'uamswp-flowchart' ), details: '', type: 'next', next: 'end', choices: [] },
					{ id: 'decision-3', title: __( 'Rest and check again tomorrow', 'uamswp-flowchart' ), details: '', type: 'next', next: '', choices: [] },
				],
			},
		},
		{
			name: 'referral-path',
			title: __( 'Referral path', 'uamswp-flowchart' ),
			description: __( 'A question whose "no" answer leads to an extra step and back to the main path.', 'uamswp-flowchart' ),
			attributes: {
				title: __( 'Getting a referral to a specialist', 'uamswp-flowchart' ),
				steps: [
					{ id: 'referral-1', title: __( 'Talk to your primary care provider', 'uamswp-flowchart' ), details: __( 'Ask whether a referral is right for you.', 'uamswp-flowchart' ), type: 'next', next: '', choices: [] },
					{
						id: 'referral-2',
						title: __( 'Do you have a referral?', 'uamswp-flowchart' ),
						details: '',
						type: 'decision',
						next: '',
						choices: [
							{ label: __( 'Yes', 'uamswp-flowchart' ), target: 'referral-4' },
							{ label: __( 'No', 'uamswp-flowchart' ), target: 'referral-3' },
						],
					},
					{ id: 'referral-3', title: __( 'Ask for a referral', 'uamswp-flowchart' ), details: '', type: 'next', next: 'referral-2', choices: [] },
					{ id: 'referral-4', title: __( 'Schedule your visit', 'uamswp-flowchart' ), details: '', type: 'next', next: '', choices: [] },
				],
			},
		},
	];

	/* Plain copies of a template's attributes, so no two blocks share one object. */
	function templateAttributes( template ) {
		return JSON.parse( JSON.stringify( template.attributes ) );
	}

	/*
	 * A step as a message names it: "Step 4, 'Call the clinic'," or, with no
	 * title, "Step 4". The same strings as Renderer::stepName() in PHP.
	 */
	function stepName( number, title, start ) {
		if ( title === '' ) {
			/* translators: %d: a step number, starting a sentence. */
			return start ? sprintf( __( 'Step %d', 'uamswp-flowchart' ), number ) : sprintf( __( 'step %d', 'uamswp-flowchart' ), number );
		}
		return start
			? /* translators: 1: a step number, 2: the step's title. Starts a sentence. */
			  sprintf( __( "Step %1$d, '%2$s',", 'uamswp-flowchart' ), number, title )
			: /* translators: 1: a step number, 2: the step's title. Inside a sentence. */
			  sprintf( __( "step %1$d, '%2$s',", 'uamswp-flowchart' ), number, title );
	}

	/* A problem from checks.js as the sentence editors read. The same strings as Renderer::problem() in PHP. */
	function problemMessage( problem ) {
		switch ( problem.code ) {
			case 'no_title':
				return __( 'Add a title. Screen reader users find the flowchart by it.', 'uamswp-flowchart' );
			case 'no_steps':
				return __( 'Add a step.', 'uamswp-flowchart' );
			case 'step_no_title':
				/* translators: %d: a step number. */
				return sprintf( __( 'Step %d has no title. Add one.', 'uamswp-flowchart' ), problem.step );
			case 'choice_no_label':
				/* translators: 1: a choice number, 2: the step, as "step 3, 'Title',". */
				return sprintf( __( 'Choice %1$d of %2$s has no label. Add one.', 'uamswp-flowchart' ), problem.choice, stepName( problem.step, problem.title, false ) );
			case 'choice_no_target':
				/* translators: 1: a choice number, 2: the step, as "step 3, 'Title',". */
				return sprintf( __( 'Choice %1$d of %2$s does not go to a step. Choose one.', 'uamswp-flowchart' ), problem.choice, stepName( problem.step, problem.title, false ) );
			case 'next_no_target':
				/* translators: %s: the step, as "Step 3, 'Title',". */
				return sprintf( __( '%s goes to a step that is not in this flowchart. Choose another.', 'uamswp-flowchart' ), stepName( problem.step, problem.title, true ) );
			case 'too_few_choices':
				/* translators: %s: the step, as "Step 3, 'Title',". */
				return sprintf( __( '%s is a decision with fewer than two choices. Add a choice, or make it a step.', 'uamswp-flowchart' ), stepName( problem.step, problem.title, true ) );
			case 'unreachable':
				/* translators: %s: the step, as "Step 3, 'Title',". */
				return sprintf( __( '%s cannot be reached from step 1. Point a choice or a next step to it, or remove it.', 'uamswp-flowchart' ), stepName( problem.step, problem.title, true ) );
			default:
				return __( 'No path from step 1 ends. Make at least one step the last step.', 'uamswp-flowchart' );
		}
	}

	/* The block's name in the save notice: its title, or a description when it has none. */
	function blockName( title ) {
		return title
			? /* translators: %s: the flowchart's title. */
			  sprintf( __( "The Flowchart block '%s'", 'uamswp-flowchart' ), title )
			: __( 'A Flowchart block with no title', 'uamswp-flowchart' );
	}

	function lockMessage( title, problems ) {
		/* translators: 1: the block's name, 2: the first problem. */
		var message = sprintf( __( '%1$s cannot be saved yet. %2$s', 'uamswp-flowchart' ), blockName( title ), problemMessage( problems[ 0 ] ) );
		var more = problems.length - 1;
		if ( more > 0 ) {
			/* translators: %d: how many more problems there are. */
			message += ' ' + sprintf( _n( '%d more problem is listed in the block.', '%d more problems are listed in the block.', more, 'uamswp-flowchart' ), more );
		}
		return message;
	}

	/*
	 * A step in a menu: "Step 4: Schedule your visit", or "Step 4 (no title yet)".
	 */
	function menuLabel( step, index ) {
		var title = text( step.title ).trim();
		return title
			? /* translators: 1: a step number, 2: the step's title. */
			  sprintf( __( 'Step %1$d: %2$s', 'uamswp-flowchart' ), index + 1, title )
			: /* translators: %d: a step number. */
			  sprintf( __( 'Step %d (no title yet)', 'uamswp-flowchart' ), index + 1 );
	}

	/*
	 * The other steps as menu options, by id. A step with no id cannot be a
	 * target. The step itself is offered only when it is already the target,
	 * so a menu always shows what is stored.
	 */
	function stepOptions( steps, self, current ) {
		var options = [];
		steps.forEach( function ( step, index ) {
			var id = text( step.id );
			if ( id !== '' && ( index !== self || id === current ) ) {
				options.push( { value: step.id, label: menuLabel( step, index ) } );
			}
		} );
		return options;
	}

	function hasStep( steps, id ) {
		return steps.some( function ( step ) {
			return text( step.id ) === id;
		} );
	}

	/* An option for a stored target that names no step, so the menu shows it rather than a wrong choice. */
	var REMOVED_OPTION_LABEL = __( 'A step that was removed: choose another', 'uamswp-flowchart' );

	/* The menu for where a next step leads. */
	function nextOptions( steps, index ) {
		var step = steps[ index ];
		var next = text( step.next );
		var last = index === steps.length - 1;
		var options = [];

		if ( next !== '' && next !== 'end' && ! hasStep( steps, next ) ) {
			options.push( { value: next, label: REMOVED_OPTION_LABEL } );
		}
		if ( last ) {
			options.push( { value: '', label: __( 'End here: this is the last step', 'uamswp-flowchart' ) } );
		} else {
			options.push( {
				value: '',
				/* translators: %s: the step below, as "Step 4: Schedule your visit". */
				label: sprintf( __( 'Go on to the step below (%s)', 'uamswp-flowchart' ), menuLabel( steps[ index + 1 ], index + 1 ) ),
			} );
			options.push( { value: 'end', label: __( 'End here: this is the last step', 'uamswp-flowchart' ) } );
		}
		stepOptions( steps, index, next ).forEach( function ( option ) {
			/* translators: %s: a step, as "Step 4: Schedule your visit". */
			options.push( { value: option.value, label: sprintf( __( 'Go to %s', 'uamswp-flowchart' ), option.label ) } );
		} );
		return options;
	}

	/* The menu for where a choice leads. */
	function choiceOptions( steps, index, target ) {
		var options = [ { value: '', label: __( 'Choose a step', 'uamswp-flowchart' ) } ];
		if ( target !== '' && ! hasStep( steps, target ) ) {
			options.push( { value: target, label: REMOVED_OPTION_LABEL } );
		}
		return options.concat( stepOptions( steps, index, target ) );
	}

	/* The steps that lead to a step id, by number. */
	function leadingTo( steps, id ) {
		var numbers = [];
		steps.forEach( function ( step, index ) {
			var leads =
				step.type === 'decision'
					? choiceList( step ).some( function ( choice ) {
							return text( choice.target ) === id;
					  } )
					: text( step.next ) === id;
			if ( leads ) {
				numbers.push( index + 1 );
			}
		} );
		return numbers;
	}

	/*
	 * Steps with a step removed. Choices that led to it lose their target, which
	 * the checks report. A next step that led to it keeps the removed id, so the
	 * check reports it and its menu says to choose another; an empty target
	 * would instead mean "the step below" and pass unnoticed.
	 */
	function withoutStep( steps, index ) {
		var id = text( steps[ index ].id );
		return removed( steps, index ).map( function ( step ) {
			if ( step.type !== 'decision' || id === '' ) {
				return step;
			}
			return Object.assign( {}, step, {
				choices: choiceList( step ).map( function ( choice ) {
					return text( choice.target ) === id ? Object.assign( {}, choice, { target: '' } ) : choice;
				} ),
			} );
		} );
	}

	/*
	 * Move focus to an element of the block's editing form after the next render,
	 * by id. The form renders in the editor canvas, which is an iframe, so the
	 * element is found through the form's own document.
	 */
	function useFocusAfterRender( rootRef ) {
		var state = useState( null );
		var target = state[ 0 ];
		var setTarget = state[ 1 ];

		useEffect(
			function () {
				if ( ! target || ! rootRef.current ) {
					return;
				}
				var node = rootRef.current.ownerDocument.getElementById( target );
				if ( node ) {
					node.focus();
				}
				setTarget( null );
			},
			[ target ]
		);

		return setTarget;
	}

	/* Move and remove buttons. Their visible text is short; their names include the item. */
	function ItemButtons( props ) {
		return el(
			'div',
			{ className: 'uamswp-fc-editor__buttons' },
			el(
				components.Button,
				{
					id: props.idPrefix + '-up',
					variant: 'secondary',
					size: 'compact',
					disabled: props.index === 0,
					accessibleWhenDisabled: true,
					label: props.upLabel,
					showTooltip: false,
					onClick: props.onUp,
				},
				__( 'Move up', 'uamswp-flowchart' )
			),
			el(
				components.Button,
				{
					id: props.idPrefix + '-down',
					variant: 'secondary',
					size: 'compact',
					disabled: props.index === props.count - 1,
					accessibleWhenDisabled: true,
					label: props.downLabel,
					showTooltip: false,
					onClick: props.onDown,
				},
				__( 'Move down', 'uamswp-flowchart' )
			),
			el(
				components.Button,
				{
					id: props.idPrefix + '-remove',
					variant: 'secondary',
					size: 'compact',
					isDestructive: true,
					label: props.removeLabel,
					showTooltip: false,
					onClick: props.onRemove,
				},
				__( 'Remove', 'uamswp-flowchart' )
			)
		);
	}

	/* An add button, disabled with a reason at the limit. */
	function AddButton( props ) {
		var atLimit = props.count >= props.max;
		return el(
			'div',
			{ className: 'uamswp-fc-editor__add' },
			el(
				components.Button,
				{
					id: props.id,
					variant: props.variant || 'primary',
					disabled: atLimit,
					accessibleWhenDisabled: true,
					'aria-describedby': atLimit ? props.id + '-limit' : undefined,
					label: props.name,
					showTooltip: false,
					onClick: props.onAdd,
				},
				props.label
			),
			atLimit ? el( 'p', { id: props.id + '-limit', className: 'uamswp-fc-editor__limit' }, props.limitText ) : null
		);
	}

	/*
	 * How buttons name a step: "step 3, 'Ask for a referral'," inside a name
	 * ("Move step 3, 'Ask for a referral', up"), "step 3, 'Ask for a referral'"
	 * at the end of one ("Remove step 3, 'Ask for a referral'"), and "step 3"
	 * for a step with no title.
	 */
	function buttonStepName( step, index, inside ) {
		var title = text( step.title ).trim();
		var name = stepName( index + 1, title, false );
		return inside ? name : name.replace( /,$/, '' );
	}

	function ChoicesEditor( props ) {
		var steps = props.steps;
		var index = props.index;
		var step = steps[ index ];
		var choices = choiceList( step );
		var id = props.idPrefix;
		var addId = id + '-add-choice';
		var stepLabel = buttonStepName( step, index, false );
		var stepInside = buttonStepName( step, index, true );

		function setChoices( list ) {
			props.onChange( Object.assign( {}, step, { choices: list } ) );
		}

		function update( choiceIndex, key, value ) {
			var choice = Object.assign( {}, choices[ choiceIndex ] );
			choice[ key ] = value;
			setChoices( replaced( choices, choiceIndex, choice ) );
		}

		return el(
			'div',
			{ className: 'uamswp-fc-editor__choices' },
			el(
				'p',
				{ className: 'uamswp-fc-editor__help' },
				/* translators: %d: the most choices a decision has. */
				sprintf( __( 'Each choice is an answer to the question and leads to a step. A decision has 2 to %d choices.', 'uamswp-flowchart' ), limits.choices )
			),
			choices.map( function ( choice, choiceIndex ) {
				var choiceId = id + '-choice-' + choiceIndex;
				var label = text( choice.label ).trim();
				/* translators: 1: a choice number, 2: the step, as "step 3, 'Title',". */
				var inside = sprintf( __( 'choice %1$d of %2$s', 'uamswp-flowchart' ), choiceIndex + 1, stepInside );
				/* translators: 1: a choice number, 2: the step, as "step 3, 'Title'". */
				var name = sprintf( __( 'choice %1$d of %2$s', 'uamswp-flowchart' ), choiceIndex + 1, stepLabel );
				return el(
					'fieldset',
					{ key: choiceIndex, className: 'uamswp-fc-editor__item uamswp-fc-editor__choice' },
					el(
						'legend',
						null,
						label
							? /* translators: 1: a choice number, 2: the choice's label. */
							  sprintf( __( 'Choice %1$d: %2$s', 'uamswp-flowchart' ), choiceIndex + 1, label )
							: /* translators: %d: a choice number. */
							  sprintf( __( 'Choice %d', 'uamswp-flowchart' ), choiceIndex + 1 )
					),
					el(
						components.TextControl,
						withSize( {
							id: choiceId + '-label',
							label: __( 'Label', 'uamswp-flowchart' ),
							/* translators: %d: the most characters a label has. */
							help: sprintf( __( 'The answer, such as "Yes" or "Insured through Arkansas Medicaid". Up to %d characters.', 'uamswp-flowchart' ), limits.label ),
							maxLength: limits.label,
							value: text( choice.label ),
							onChange: function ( value ) {
								update( choiceIndex, 'label', value );
							},
						} )
					),
					el(
						components.SelectControl,
						withSize( {
							id: choiceId + '-target',
							label: __( 'Goes to', 'uamswp-flowchart' ),
							help: __( 'The step a reader with this answer goes to next.', 'uamswp-flowchart' ),
							value: text( choice.target ),
							options: choiceOptions( steps, index, text( choice.target ) ),
							onChange: function ( value ) {
								update( choiceIndex, 'target', value );
							},
						} )
					),
					el( ItemButtons, {
						idPrefix: choiceId,
						index: choiceIndex,
						count: choices.length,
						/* translators: %s: the choice, as "choice 2 of step 3, 'Title',". */
						upLabel: sprintf( __( 'Move %s up', 'uamswp-flowchart' ), inside ),
						/* translators: %s: the choice, as "choice 2 of step 3, 'Title',". */
						downLabel: sprintf( __( 'Move %s down', 'uamswp-flowchart' ), inside ),
						/* translators: %s: the choice, as "choice 2 of step 3, 'Title'". */
						removeLabel: sprintf( __( 'Remove %s', 'uamswp-flowchart' ), name ),
						onUp: function () {
							setChoices( moved( choices, choiceIndex, choiceIndex - 1 ) );
							props.focus( id + '-choice-' + ( choiceIndex - 1 ) + '-up' );
						},
						onDown: function () {
							setChoices( moved( choices, choiceIndex, choiceIndex + 1 ) );
							props.focus( id + '-choice-' + ( choiceIndex + 1 ) + '-down' );
						},
						onRemove: function () {
							setChoices( removed( choices, choiceIndex ) );
							props.focus( choiceIndex > 0 ? id + '-choice-' + ( choiceIndex - 1 ) + '-label' : addId );
						},
					} )
				);
			} ),
			el( AddButton, {
				id: addId,
				variant: 'secondary',
				label: __( 'Add a choice', 'uamswp-flowchart' ),
				/* translators: %s: the step, as "step 3, 'Title'". */
				name: sprintf( __( 'Add a choice to %s', 'uamswp-flowchart' ), stepLabel ),
				count: choices.length,
				max: limits.choices,
				/* translators: %d: the most choices a decision has. */
				limitText: sprintf( __( 'A decision has at most %d choices.', 'uamswp-flowchart' ), limits.choices ),
				onAdd: function () {
					setChoices( choices.concat( [ { label: '', target: '' } ] ) );
					props.focus( id + '-choice-' + choices.length + '-label' );
				},
			} )
		);
	}

	function StepItem( props ) {
		var steps = props.steps;
		var index = props.index;
		var step = steps[ index ];
		var id = props.prefix + '-step-' + index;
		var title = text( step.title ).trim();
		var name = buttonStepName( step, index, false );
		var inside = buttonStepName( step, index, true );
		var decision = step.type === 'decision';

		function change( values ) {
			props.onChange( index, Object.assign( {}, step, values ) );
		}

		return el(
			'fieldset',
			{ className: 'uamswp-fc-editor__item uamswp-fc-editor__step' },
			el(
				'legend',
				null,
				title
					? /* translators: 1: a step number, 2: the step's title. */
					  sprintf( __( 'Step %1$d: %2$s', 'uamswp-flowchart' ), index + 1, title )
					: /* translators: %d: a step number. */
					  sprintf( __( 'Step %d', 'uamswp-flowchart' ), index + 1 )
			),
			el(
				components.TextControl,
				withSize( {
					id: id + '-title',
					label: __( 'Step title', 'uamswp-flowchart' ),
					/* translators: %d: the most characters a title has. */
					help: sprintf( __( 'What the reader does or answers, such as "Call the clinic" or "Do you have a referral?" Up to %d characters.', 'uamswp-flowchart' ), limits.title ),
					maxLength: limits.title,
					value: text( step.title ),
					onChange: function ( value ) {
						change( { title: value } );
					},
				} )
			),
			el(
				components.TextareaControl,
				{
					__nextHasNoMarginBottom: true,
					id: id + '-details',
					label: __( 'Details (optional)', 'uamswp-flowchart' ),
					/* translators: %d: the most characters details have. */
					help: sprintf( __( 'Shown under the title in the numbered list, not in the chart. Plain text, up to %d characters.', 'uamswp-flowchart' ), limits.details ),
					maxLength: limits.details,
					rows: 2,
					value: text( step.details ),
					onChange: function ( value ) {
						change( { details: value } );
					},
				}
			),
			el(
				components.SelectControl,
				withSize( {
					id: id + '-type',
					label: __( 'Kind of step', 'uamswp-flowchart' ),
					help: decision
						? __( 'A decision asks a question, and each choice leads to its own step.', 'uamswp-flowchart' )
						: __( 'A step leads to one other step, or ends the flowchart.', 'uamswp-flowchart' ),
					value: decision ? 'decision' : 'next',
					options: [
						{ value: 'next', label: __( 'A step', 'uamswp-flowchart' ) },
						{ value: 'decision', label: __( 'A decision with choices', 'uamswp-flowchart' ) },
					],
					onChange: function ( value ) {
						var values = { type: value };
						if ( value === 'decision' ) {
							var choices = choiceList( step );
							while ( choices.length < 2 ) {
								choices = choices.concat( [ { label: '', target: '' } ] );
							}
							values.choices = choices;
						}
						change( values );
					},
				} )
			),
			decision
				? el( ChoicesEditor, {
						steps: steps,
						index: index,
						idPrefix: id,
						focus: props.focus,
						onChange: function ( next ) {
							props.onChange( index, next );
						},
				  } )
				: el(
						components.SelectControl,
						withSize( {
							id: id + '-next',
							label: __( 'After this step', 'uamswp-flowchart' ),
							help: __( 'Where the reader goes next. The menu names steps by number and title.', 'uamswp-flowchart' ),
							value: index === steps.length - 1 && text( step.next ) === 'end' ? '' : text( step.next ),
							options: nextOptions( steps, index ),
							onChange: function ( value ) {
								change( { next: value } );
							},
						} )
				  ),
			el( ItemButtons, {
				idPrefix: id,
				index: index,
				count: steps.length,
				/* translators: %s: the step, as "step 3, 'Title',". */
				upLabel: sprintf( __( 'Move %s up', 'uamswp-flowchart' ), inside ),
				/* translators: %s: the step, as "step 3, 'Title',". */
				downLabel: sprintf( __( 'Move %s down', 'uamswp-flowchart' ), inside ),
				/* translators: %s: the step, as "step 3, 'Title'". */
				removeLabel: sprintf( __( 'Remove %s', 'uamswp-flowchart' ), name ),
				onUp: props.onUp,
				onDown: props.onDown,
				onRemove: props.onRemove,
			} )
		);
	}

	function StepsEditor( props ) {
		var steps = props.steps;
		var prefix = props.prefix;
		var focus = props.focus;
		var addId = prefix + '-add-step';
		var pending = useState( null );
		var removing = pending[ 0 ];
		var setRemoving = pending[ 1 ];

		function setSteps( list ) {
			props.setAttributes( { steps: list } );
		}

		function remove( index ) {
			setSteps( withoutStep( steps, index ) );
			focus( index > 0 ? prefix + '-step-' + ( index - 1 ) + '-title' : addId );
		}

		function askToRemove( index ) {
			var id = text( steps[ index ].id );
			var leading =
				id === ''
					? []
					: leadingTo( steps, id ).filter( function ( number ) {
							return number !== index + 1;
					  } );
			if ( leading.length === 0 ) {
				remove( index );
				return;
			}
			var question = removeQuestion( steps, index, leading );
			if ( ConfirmDialog ) {
				setRemoving( { index: index, question: question } );
			} else if ( window.confirm( question ) ) {
				remove( index );
			}
		}

		return el(
			'div',
			{ className: 'uamswp-fc-editor__group', role: 'group', 'aria-labelledby': prefix + '-steps-heading' },
			el( 'h3', { id: prefix + '-steps-heading', className: 'uamswp-fc-editor__group-title' }, __( 'Steps', 'uamswp-flowchart' ) ),
			el(
				'p',
				{ className: 'uamswp-fc-editor__help' },
				/* translators: %d: the most steps a flowchart has. */
				sprintf( __( 'The page lists the steps in this order, numbered, and draws the chart from them. Up to %d steps.', 'uamswp-flowchart' ), limits.steps )
			),
			steps.map( function ( step, index ) {
				return el( StepItem, {
					key: index,
					steps: steps,
					index: index,
					prefix: prefix,
					focus: focus,
					onChange: function ( at, next ) {
						setSteps( replaced( steps, at, next ) );
					},
					onUp: function () {
						setSteps( moved( steps, index, index - 1 ) );
						focus( prefix + '-step-' + ( index - 1 ) + '-up' );
					},
					onDown: function () {
						setSteps( moved( steps, index, index + 1 ) );
						focus( prefix + '-step-' + ( index + 1 ) + '-down' );
					},
					onRemove: function () {
						askToRemove( index );
					},
				} );
			} ),
			el( AddButton, {
				id: addId,
				label: __( 'Add a step', 'uamswp-flowchart' ),
				name: __( 'Add a step', 'uamswp-flowchart' ),
				count: steps.length,
				max: limits.steps,
				/* translators: %d: the most steps a flowchart has. */
				limitText: sprintf( __( 'A flowchart has at most %d steps. A longer process is usually two flowcharts.', 'uamswp-flowchart' ), limits.steps ),
				onAdd: function () {
					setSteps( steps.concat( [ blankStep( steps ) ] ) );
					focus( prefix + '-step-' + steps.length + '-title' );
				},
			} ),
			removing && ConfirmDialog
				? el(
						ConfirmDialog,
						{
							isOpen: true,
							confirmButtonText: __( 'Remove the step', 'uamswp-flowchart' ),
							cancelButtonText: __( 'Keep it', 'uamswp-flowchart' ),
							onConfirm: function () {
								var index = removing.index;
								setRemoving( null );
								remove( index );
							},
							onCancel: function () {
								var index = removing.index;
								setRemoving( null );
								focus( prefix + '-step-' + index + '-remove' );
							},
						},
						removing.question
				  )
				: null
		);
	}

	function removeQuestion( steps, index, leading ) {
		var name = stepName( index + 1, text( steps[ index ].title ).trim(), true ).replace( /,$/, '' );
		var list = leading
			.map( function ( number ) {
				return String( number );
			} )
			.join( ', ' );
		/* translators: 1: the step, as "Step 3, 'Title'", 2: a list of step numbers, as "2, 5". */
		return sprintf( _n( '%1$s is where step %2$s leads. Remove it anyway? That step will need a new target.', '%1$s is where steps %2$s lead. Remove it anyway? Those steps will need a new target.', leading.length, 'uamswp-flowchart' ), name, list );
	}

	/* Shown in an empty block: the starter templates and a blank start. */
	function Starter( props ) {
		var prefix = props.prefix;
		return el(
			'div',
			{ className: 'uamswp-fc-editor__group', role: 'group', 'aria-labelledby': prefix + '-start-heading' },
			el( 'h3', { id: prefix + '-start-heading', className: 'uamswp-fc-editor__group-title' }, __( 'Start the flowchart', 'uamswp-flowchart' ) ),
			el(
				'p',
				{ className: 'uamswp-fc-editor__help' },
				__( 'Start from a template and replace its example text, or start with one empty step.', 'uamswp-flowchart' )
			),
			el(
				'div',
				{ className: 'uamswp-fc-editor__buttons' },
				TEMPLATES.map( function ( template ) {
					return el(
						components.Button,
						{
							key: template.name,
							id: prefix + '-template-' + template.name,
							variant: 'secondary',
							'aria-describedby': prefix + '-template-' + template.name + '-description',
							onClick: function () {
								var values = templateAttributes( template );
								if ( text( props.attributes.title ).trim() !== '' ) {
									delete values.title;
								}
								props.setAttributes( values );
								props.focus( prefix + '-step-0-title' );
							},
						},
						template.title
					);
				} ),
				el(
					components.Button,
					{
						id: prefix + '-start-blank',
						variant: 'secondary',
						onClick: function () {
							props.setAttributes( { steps: [ blankStep( [] ) ] } );
							props.focus( prefix + '-step-0-title' );
						},
					},
					__( 'Start with one empty step', 'uamswp-flowchart' )
				)
			),
			el(
				'ul',
				{ className: 'uamswp-fc-editor__templates' },
				TEMPLATES.map( function ( template ) {
					return el(
						'li',
						{ key: template.name, id: prefix + '-template-' + template.name + '-description' },
						el( 'strong', null, template.title + ': ' ),
						template.description
					);
				} )
			)
		);
	}

	/* The problems that lock saving, each with a button that moves to the field to fix. */
	function ProblemList( props ) {
		if ( props.problems.length === 0 ) {
			return null;
		}
		var intro = __( 'Fix these before the page can be saved:', 'uamswp-flowchart' );
		return el(
			components.Notice,
			{
				status: 'warning',
				isDismissible: false,
				className: 'uamswp-fc-editor__problems',
				// Notice speaks its children by rendering them to a string, and the
				// buttons in this list use hooks, which break that render. Speak the
				// sentences as text instead.
				spokenMessage: [ intro ].concat( props.problems.map( problemMessage ) ).join( ' ' ),
			},
			el( 'p', null, intro ),
			el(
				'ul',
				null,
				props.problems.map( function ( problem, index ) {
					var target = null;
					if ( problem.code === 'no_title' ) {
						target = props.prefix + '-title';
					} else if ( problem.code === 'no_steps' ) {
						target = props.prefix + '-start-blank';
					} else if ( problem.step > 0 ) {
						var base = props.prefix + '-step-' + ( problem.step - 1 );
						if ( problem.code === 'choice_no_label' ) {
							target = base + '-choice-' + ( problem.choice - 1 ) + '-label';
						} else if ( problem.code === 'choice_no_target' ) {
							target = base + '-choice-' + ( problem.choice - 1 ) + '-target';
						} else if ( problem.code === 'next_no_target' ) {
							target = base + '-next';
						} else {
							target = base + '-title';
						}
					}
					return el(
						'li',
						{ key: index },
						el( 'span', { className: 'uamswp-fc-editor__problem' }, problemMessage( problem ) ),
						target
							? el(
									Fragment,
									null,
									' ',
									el(
										components.Button,
										{
											variant: 'link',
											onClick: function () {
												props.focus( target );
											},
										},
										problem.step > 0
											? /* translators: %d: a step number. */
											  sprintf( __( 'Go to step %d', 'uamswp-flowchart' ), problem.step )
											: __( 'Go to the field', 'uamswp-flowchart' )
									)
							  )
							: null
					);
				} )
			)
		);
	}

	/*
	 * Lock saving while a check fails, with a notice that names the block and the
	 * problem. Only the post editor has the lock; elsewhere this does nothing.
	 */
	function useSaveLock( clientId, title, problems ) {
		var key = 'uamswp-flowchart-' + clientId;
		var message = problems.length ? lockMessage( title, problems ) : '';

		useEffect(
			function () {
				var editor = wp.data.dispatch( 'core/editor' );
				var notices = wp.data.dispatch( 'core/notices' );
				if ( ! editor || typeof editor.lockPostSaving !== 'function' ) {
					return;
				}
				if ( message ) {
					editor.lockPostSaving( key );
					if ( notices ) {
						notices.createNotice( 'warning', message, { id: key, isDismissible: false } );
					}
				} else {
					editor.unlockPostSaving( key );
					if ( notices ) {
						notices.removeNotice( key );
					}
				}
			},
			[ message ]
		);

		useEffect( function () {
			return function () {
				var editor = wp.data.dispatch( 'core/editor' );
				var notices = wp.data.dispatch( 'core/notices' );
				if ( editor && typeof editor.unlockPostSaving === 'function' ) {
					editor.unlockPostSaving( key );
				}
				if ( notices ) {
					notices.removeNotice( key );
				}
			};
		}, [] );

		return message;
	}

	/*
	 * Mermaid, loaded once per editor screen the first time a Flowchart block
	 * mounts. A failed load is forgotten, so the next change tries again.
	 */
	var mermaidLoading = null;
	var renderQueue = Promise.resolve();
	var renderCount = 0;

	function loadMermaid() {
		if ( window.mermaid && typeof window.mermaid.render === 'function' ) {
			return Promise.resolve( window.mermaid );
		}
		if ( ! mermaidLoading ) {
			mermaidLoading = new Promise( function ( resolve, reject ) {
				if ( ! settings.mermaidUrl ) {
					reject( new Error( 'No Mermaid address' ) );
					return;
				}
				var script = document.createElement( 'script' );
				script.src = settings.mermaidUrl;
				script.async = true;
				script.dataset.uamswpFlowchart = 'mermaid';
				script.onload = function () {
					if ( window.mermaid && typeof window.mermaid.render === 'function' ) {
						resolve( window.mermaid );
					} else {
						reject( new Error( 'Mermaid did not start' ) );
					}
				};
				script.onerror = function () {
					reject( new Error( 'Mermaid did not load' ) );
				};
				document.head.appendChild( script );
			} ).catch( function ( error ) {
				mermaidLoading = null;
				throw error;
			} );
		}
		return mermaidLoading;
	}

	/* The SVG for a definition. Renders one at a time, since Mermaid keeps state between renders. */
	function renderChart( definition ) {
		var job = renderQueue.then( function () {
			return loadMermaid().then( function ( mermaid ) {
				mermaid.initialize( fc.MERMAID_CONFIG );
				renderCount++;
				return mermaid.render( 'uamswp-fc-render-' + renderCount, definition );
			} );
		} );
		renderQueue = job.catch( function () {} );
		return job.then( function ( result ) {
			return result.svg;
		} );
	}

	/* Bytes as base64, in pieces so a large chart does not overflow the call stack. */
	function base64( bytes ) {
		var binary = '';
		for ( var i = 0; i < bytes.length; i += 0x8000 ) {
			binary += String.fromCharCode.apply( null, bytes.subarray( i, i + 0x8000 ) );
		}
		return window.btoa( binary );
	}

	/* Store the chart without making its own undo step: it follows the steps. */
	function setQuietly( setAttributes, values ) {
		var store = wp.data.dispatch( 'core/block-editor' );
		if ( store && typeof store.__unstableMarkNextChangeAsNotPersistent === 'function' ) {
			store.__unstableMarkNextChangeAsNotPersistent();
		}
		setAttributes( values );
	}

	/*
	 * Draw the chart when the steps change and pass the checks. Returns its
	 * state: 'waiting' (the checks fail), 'drawing', 'drawn', 'failed' (Mermaid
	 * could not load or draw) or 'too-large'.
	 */
	function useChart( attributes, setAttributes, blocked ) {
		var state = useState( 'drawing' );
		var status = state[ 0 ];
		var setStatus = state[ 1 ];
		var stepsKey = JSON.stringify( attributes.steps || [] );

		useEffect( function () {
			loadMermaid().catch( function () {} );
		}, [] );

		useEffect(
			function () {
				if ( blocked ) {
					setStatus( 'waiting' );
					return;
				}
				var cancelled = false;
				var steps = attributes.steps || [];
				var timer = window.setTimeout( function () {
					fc.fingerprint( steps )
						.then( function ( fingerprint ) {
							if ( cancelled ) {
								return null;
							}
							if ( attributes.chart && fingerprint === attributes.chartFingerprint ) {
								setStatus( 'drawn' );
								return null;
							}
							setStatus( 'drawing' );
							return renderChart( fc.toMermaid( steps ) ).then(
								function ( svg ) {
									if ( cancelled ) {
										return;
									}
									var bytes = new window.TextEncoder().encode( svg );
									if ( bytes.length > limits.chartBytes ) {
										setQuietly( setAttributes, { chart: '', chartFingerprint: '' } );
										setStatus( 'too-large' );
										return;
									}
									setQuietly( setAttributes, { chart: base64( bytes ), chartFingerprint: fingerprint } );
									setStatus( 'drawn' );
								},
								function () {
									if ( cancelled ) {
										return;
									}
									setQuietly( setAttributes, { chart: '', chartFingerprint: '' } );
									setStatus( 'failed' );
								}
							);
						} )
						.catch( function () {
							if ( ! cancelled ) {
								setQuietly( setAttributes, { chart: '', chartFingerprint: '' } );
								setStatus( 'failed' );
							}
						} );
				}, 400 );

				return function () {
					cancelled = true;
					window.clearTimeout( timer );
				};
			},
			[ stepsKey, blocked ]
		);

		return status;
	}

	var CHART_STATUS = {
		waiting: __( 'The chart is drawn once the problems listed in the block are fixed.', 'uamswp-flowchart' ),
		drawing: __( 'Drawing the chart.', 'uamswp-flowchart' ),
		drawn: __( 'The chart is drawn from the current steps and saved with the page.', 'uamswp-flowchart' ),
		failed: __( 'The chart could not be drawn. The page can still be saved, and shows the numbered list without a chart. Try again by changing a step, or reload the editor.', 'uamswp-flowchart' ),
		'too-large': __( 'The chart is too large to save. The page shows the numbered list without it. Shorten some step titles, or split the process into two flowcharts.', 'uamswp-flowchart' ),
	};

	/*
	 * Give every step an id no other step has. Steps added here always have one;
	 * this repairs a block whose steps were pasted or imported without them, so
	 * every step can be a target.
	 */
	function useStepIds( steps, setAttributes ) {
		var key = JSON.stringify(
			steps.map( function ( step ) {
				return text( step.id );
			} )
		);
		useEffect(
			function () {
				var seen = {};
				var changed = false;
				var repaired = steps.slice();
				repaired.forEach( function ( step, index ) {
					var id = text( step.id );
					if ( id === '' || seen[ id ] ) {
						repaired[ index ] = Object.assign( {}, step, { id: newId( repaired ) } );
						changed = true;
					}
					seen[ text( repaired[ index ].id ) ] = true;
				} );
				if ( changed ) {
					setQuietly( setAttributes, { steps: repaired } );
				}
			},
			[ key ]
		);
	}

	/*
	 * Keep the arrow keys in a menu. The editor moves focus between fields when
	 * an arrow key is pressed in a block, so without this a keyboard user could
	 * not change a menu's choice by its arrow keys: the key leaves the menu
	 * instead. A native listener on the form runs before the editor's, which
	 * listens on an element around the block.
	 */
	var MENU_KEYS = [ 'ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight', 'Home', 'End', 'PageUp', 'PageDown' ];

	function useMenuKeys( formRef, active ) {
		useEffect(
			function () {
				var node = formRef.current;
				if ( ! node ) {
					return undefined;
				}
				function keep( event ) {
					if ( event.target.tagName === 'SELECT' && MENU_KEYS.indexOf( event.key ) !== -1 ) {
						event.stopPropagation();
					}
				}
				node.addEventListener( 'keydown', keep );
				return function () {
					node.removeEventListener( 'keydown', keep );
				};
			},
			[ active ]
		);
	}

	function Sidebar( props ) {
		var attributes = props.attributes;
		var setAttributes = props.setAttributes;
		var level = [ 2, 3, 4, 5 ].indexOf( attributes.headingLevel ) === -1 ? 2 : attributes.headingLevel;

		return el(
			blockEditor.InspectorControls,
			null,
			el(
				components.PanelBody,
				{ title: __( 'Heading', 'uamswp-flowchart' ) },
				el(
					components.SelectControl,
					withSize( {
						label: __( 'Heading level of the title', 'uamswp-flowchart' ),
						help: __( 'Match the page outline: one level below the heading this flowchart sits under. On a page with no other headings, use Heading 2.', 'uamswp-flowchart' ),
						value: String( level ),
						options: [ 2, 3, 4, 5 ].map( function ( n ) {
							/* translators: %d: a heading level. */
							return { value: String( n ), label: sprintf( __( 'Heading %d', 'uamswp-flowchart' ), n ) };
						} ),
						onChange: function ( value ) {
							setAttributes( { headingLevel: parseInt( value, 10 ) } );
						},
					} )
				)
			),
			el(
				components.PanelBody,
				{ title: __( 'Chart', 'uamswp-flowchart' ) },
				el( 'p', { className: 'uamswp-fc-editor__chart-status' }, CHART_STATUS[ props.chartStatus ] ),
				el(
					'p',
					null,
					__( 'The chart is a picture of the steps. Screen readers, small screens and high contrast modes get the numbered list, which always shows.', 'uamswp-flowchart' )
				)
			),
			el(
				components.PanelBody,
				{ title: __( 'Width and background', 'uamswp-flowchart' ), initialOpen: false },
				el(
					components.SelectControl,
					withSize( {
						label: __( 'Content width', 'uamswp-flowchart' ),
						help: __( 'The background always runs the full width of the page. The content stops at this width.', 'uamswp-flowchart' ),
						value: offered( attributes.contentWidth, widths, 'wide' ),
						options: widths,
						onChange: function ( value ) {
							setAttributes( { contentWidth: value } );
						},
					} )
				),
				el(
					components.SelectControl,
					withSize( {
						label: __( 'Background color', 'uamswp-flowchart' ),
						help: __( 'Auto alternates white and gray with the UAMS blocks next to it. The colors come from the UAMS 2020 theme.', 'uamswp-flowchart' ),
						value: offered( attributes.backgroundColor, backgrounds, 'bg-auto' ),
						options: backgrounds,
						onChange: function ( value ) {
							setAttributes( { backgroundColor: value } );
						},
					} )
				)
			)
		);
	}

	function Edit( props ) {
		var attributes = props.attributes;
		var setAttributes = props.setAttributes;
		var blockProps = blockEditor.useBlockProps( { className: 'uamswp-fc-editor-wrap' } );
		var formRef = useRef( null );
		var focus = useFocusAfterRender( formRef );
		var prefix = 'uamswp-fc-' + props.clientId;
		var steps = stepList( attributes.steps );
		var normalized = fc.normalize( attributes );
		var problems = fc.check( normalized );
		var lockText = useSaveLock( props.clientId, normalized.title, problems );
		var chartStatus = useChart( attributes, setAttributes, problems.length > 0 || normalized.warnings > 0 );

		useStepIds( steps, setAttributes );
		useMenuKeys( formRef, props.isSelected );

		var statusNotice =
			chartStatus === 'failed' || chartStatus === 'too-large'
				? el(
						components.Notice,
						{ status: 'warning', isDismissible: false, className: 'uamswp-fc-editor__chart-notice' },
						CHART_STATUS[ chartStatus ]
				  )
				: null;

		return el(
			'div',
			blockProps,
			el( Sidebar, { attributes: attributes, setAttributes: setAttributes, chartStatus: chartStatus } ),
			props.isSelected
				? el(
						'div',
						{ className: 'uamswp-fc-editor', ref: formRef },
						el( ProblemList, { problems: problems, prefix: prefix, focus: focus } ),
						statusNotice,
						el(
							components.TextControl,
							withSize( {
								id: prefix + '-title',
								label: __( 'Flowchart title', 'uamswp-flowchart' ),
								help: __( 'Shown as a heading above the steps. Screen reader users find the flowchart by it.', 'uamswp-flowchart' ),
								value: text( attributes.title ),
								onChange: function ( value ) {
									setAttributes( { title: value } );
								},
							} )
						),
						el(
							components.TextareaControl,
							{
								__nextHasNoMarginBottom: true,
								id: prefix + '-intro',
								label: __( 'Introduction (optional)', 'uamswp-flowchart' ),
								help: __( 'One short paragraph shown before the steps, such as who the process is for.', 'uamswp-flowchart' ),
								rows: 2,
								value: text( attributes.intro ),
								onChange: function ( value ) {
									setAttributes( { intro: value } );
								},
							}
						),
						steps.length === 0
							? el( Starter, { prefix: prefix, attributes: attributes, setAttributes: setAttributes, focus: focus } )
							: el( StepsEditor, { steps: steps, prefix: prefix, focus: focus, setAttributes: setAttributes } )
				  )
				: el(
						Fragment,
						null,
						lockText ? el( components.Notice, { status: 'warning', isDismissible: false }, lockText ) : null,
						statusNotice
				  ),
			el(
				components.Disabled,
				null,
				el( ServerSideRender, {
					block: 'uamswp/flowchart',
					attributes: attributes,
					httpMethod: 'POST',
					skipBlockSupportAttributes: true,
				} )
			)
		);
	}

	wp.blocks.registerBlockType( 'uamswp/flowchart', {
		edit: Edit,
		save: function () {
			return null;
		},
		variations: TEMPLATES.map( function ( template ) {
			return {
				name: template.name,
				title: template.title,
				description: template.description,
				icon: 'networking',
				keywords: [ __( 'flowchart', 'uamswp-flowchart' ) ],
				scope: [ 'inserter' ],
				attributes: templateAttributes( template ),
			};
		} ),
	} );
} )( window.wp, window.uamswpFlowchart );
