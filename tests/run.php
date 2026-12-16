<?php
/**
 * Tests for the plugin's pure logic.
 *
 * Run with: php tests/run.php
 *
 * Deliberately dependency-free. This repository has no Composer setup and
 * vendors its one library by hand; a test suite that needs an install step
 * before it can run is a test suite that stops being run.
 *
 * @package ErudaToolkit
 */

require_once __DIR__ . '/bootstrap.php';

use ErudaToolkit\Toolkit;
use ErudaToolkit\Modules\Duplicator\Duplicator;
use ErudaToolkit\Modules\Impact\Impact_Content;
use ErudaToolkit\Modules\Explainer\Explainer_Content;
use ErudaToolkit\Modules\Compare\Compare_Content;
use ErudaToolkit\Modules\Schematic\Schematic_Content;
use ErudaToolkit\Modules\Schematic\Schematic_Svg;
use ErudaToolkit\Modules\Motion\Motion_Presets;
use ErudaToolkit\Modules\Badge\Spin_Controls;
use ErudaToolkit\Modules\Motion\Motion_Controls;
use ErudaToolkit\Modules\SmoothScroll\SmoothScroll_Module;
use ErudaToolkit\Fields;
use ErudaToolkit\Modules\Transitions\Transitions_Fields;
use ErudaToolkit\Modules\Industry\Industry_Content;
use ErudaToolkit\Modules\Header\Header_Links;
use ErudaToolkit\Elementor_Module;
use ErudaToolkit\Module;
use ErudaToolkit\Modules\Steps\Steps_Module;
use ErudaToolkit\Modules\Table\Table_Module;

/**
 * Undo wp_slash(), so a round trip can be asserted.
 *
 * @param mixed $value Value.
 * @return mixed
 */
function wp_unslash_stub( $value ) {
	if ( is_array( $value ) ) {
		return array_map( 'wp_unslash_stub', $value );
	}

	if ( is_string( $value ) ) {
		return stripslashes( $value );
	}

	return $value;
}

$passed = 0;
$failed = array();

/**
 * Assert two values match.
 *
 * @param string $name     Test name.
 * @param mixed  $expected Expected.
 * @param mixed  $actual   Actual.
 */
function check( $name, $expected, $actual ) {
	global $passed, $failed;

	if ( $expected === $actual ) {
		++$passed;
		return;
	}

	$failed[] = sprintf(
		"%s\n    expected: %s\n    actual:   %s",
		$name,
		var_export( $expected, true ),
		var_export( $actual, true )
	);
}

/* ------------------------------------------------ Toolkit::is_enabled --- */

check( 'missing key counts as enabled', true, Toolkit::is_enabled( 'duplicator', array() ) );
check( 'a new module is on by default', true, Toolkit::is_enabled( 'future', array( 'accordion' => true ) ) );
check( 'explicit true is enabled', true, Toolkit::is_enabled( 'accordion', array( 'accordion' => true ) ) );
check( 'explicit false is disabled', false, Toolkit::is_enabled( 'accordion', array( 'accordion' => false ) ) );
check( 'stored "0" is disabled', false, Toolkit::is_enabled( 'accordion', array( 'accordion' => '0' ) ) );
check( 'a corrupt option counts as enabled', true, Toolkit::is_enabled( 'accordion', 'not an array' ) );

/* ------------------------------------------------- Duplicator::filter_meta --- */

$denied = Duplicator::denied_meta_keys();

foreach ( array( '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date' ) as $key ) {
	check( "denylist contains {$key}", true, in_array( $key, $denied, true ) );
}

// The three Elementor caches keyed to the source post id. Copying any of them
// makes the duplicate serve the original's stale CSS.
foreach ( array( '_elementor_css', '_elementor_page_assets', '_elementor_element_cache' ) as $key ) {
	check( "denylist contains {$key}", true, in_array( $key, $denied, true ) );
}

// The layout itself, and everything needed to render it, must survive.
foreach ( array( '_elementor_data', '_elementor_page_settings', '_elementor_edit_mode', '_elementor_template_type', '_elementor_version', '_thumbnail_id', '_wp_page_template' ) as $key ) {
	check( "denylist does not contain {$key}", false, in_array( $key, $denied, true ) );
}

$meta = Duplicator::filter_meta(
	array(
		'_elementor_data' => array( '[{"id":"a1"}]' ),
		'_elementor_css'  => array( 'stale' ),
		'_edit_lock'      => array( '1234:1' ),
		'_thumbnail_id'   => array( '42' ),
	)
);

check( 'denied keys are dropped', array( '_elementor_data', '_thumbnail_id' ), array_keys( $meta ) );

check(
	'a bare scalar is normalised to a list',
	array( 'x' => array( 'y' ) ),
	Duplicator::filter_meta( array( 'x' => 'y' ) )
);

check( 'a non-array argument yields no meta', array(), Duplicator::filter_meta( 'nonsense' ) );
check( 'null yields no meta', array(), Duplicator::filter_meta( null ) );

/*
 * The one that matters. _elementor_data is slashed JSON in the database.
 * get_post_meta() unslashes on read and add_post_meta() unslashes again on
 * write, so without a re-slash every escaped quote in the layout loses its
 * backslash and the JSON stops parsing. Assert the round trip is lossless.
 */
$layout = '[{"id":"a1","settings":{"title":"He said \"hello\"","path":"C:\\temp"}}]';

$round_tripped = wp_unslash_stub( Duplicator::filter_meta( array( '_elementor_data' => array( $layout ) ) ) );

check( 'slashing survives the meta round trip', array( '_elementor_data' => array( $layout ) ), $round_tripped );
check( 'the round-tripped layout is still valid JSON', true, null !== json_decode( $round_tripped['_elementor_data'][0], true ) );

$nested = array( 'a' => array( 'b' => 'quote " here' ) );
check(
	'nested array values are slashed too',
	array( 'k' => array( $nested ) ),
	wp_unslash_stub( Duplicator::filter_meta( array( 'k' => array( $nested ) ) ) )
);

check(
	'non-string values pass through untouched',
	array( 'n' => array( 7 ) ),
	Duplicator::filter_meta( array( 'n' => array( 7 ) ) )
);

/* --------------------------------------------------- Duplicator::copy_title --- */

check( 'title gains a suffix', 'About us (Copy)', Duplicator::copy_title( 'About us' ) );
check( 'an empty title still gets a suffix', ' (Copy)', Duplicator::copy_title( '' ) );

/* --------------------------------------------------- Duplicator::build_args --- */

$source = array(
	'ID'                    => 12,
	'post_title'            => 'Pricing',
	'post_content'          => '<p>hi</p>',
	'post_content_filtered' => 'filtered',
	'post_excerpt'          => 'short',
	'post_type'             => 'page',
	'post_parent'           => '3',
	'menu_order'            => '5',
	'comment_status'        => 'open',
	'ping_status'           => 'open',
	'post_password'         => 'secret',
	'post_status'           => 'publish',
	'post_author'           => '9',
	'post_name'             => 'pricing',
	'post_date'             => '2020-01-01 00:00:00',
);

$args = Duplicator::build_args( $source, 4 );

check( 'the copy is always a draft', 'draft', $args['post_status'] );
check( 'the copy belongs to whoever clicked', 4, $args['post_author'] );
check( 'the title is suffixed', 'Pricing (Copy)', $args['post_title'] );
check( 'content carries over', '<p>hi</p>', $args['post_content'] );
check( 'filtered content carries over', 'filtered', $args['post_content_filtered'] );
check( 'the excerpt carries over', 'short', $args['post_excerpt'] );
check( 'the post type carries over', 'page', $args['post_type'] );
check( 'the parent carries over as an int', 3, $args['post_parent'] );
check( 'menu order carries over as an int', 5, $args['menu_order'] );
check( 'comment status carries over', 'open', $args['comment_status'] );
check( 'the password carries over', 'secret', $args['post_password'] );

// Left out so WordPress generates them; copying the slug would collide with
// the source.
check( 'the slug is not copied', false, array_key_exists( 'post_name', $args ) );
check( 'the date is not copied', false, array_key_exists( 'post_date', $args ) );
check( 'the source id is not copied', false, array_key_exists( 'ID', $args ) );

$sparse = Duplicator::build_args( array( 'post_title' => 'Bare' ), 1 );

check( 'a sparse source still yields a draft', 'draft', $sparse['post_status'] );
check( 'post type defaults to post', 'post', $sparse['post_type'] );
check( 'parent defaults to zero', 0, $sparse['post_parent'] );
check( 'comment status defaults to closed', 'closed', $sparse['comment_status'] );


/* ------------------------------------------------ Impact_Content::parse_list --- */

check( 'an empty list yields nothing', array(), Impact_Content::parse_list( '' ) );
check( 'whitespace only yields nothing', array(), Impact_Content::parse_list( "  \n\t\n " ) );
check( 'a non-string yields nothing', array(), Impact_Content::parse_list( null ) );

check(
	'a single line becomes one item with no sub-bullets',
	array( array( 'text' => 'Minimal permitting complexity', 'sub' => array() ) ),
	Impact_Content::parse_list( 'Minimal permitting complexity' )
);

check(
	'two lines become two items',
	array(
		array( 'text' => 'Minimal permitting complexity', 'sub' => array() ),
		array( 'text' => 'Designed for retrofit and new-build applications', 'sub' => array() ),
	),
	Impact_Content::parse_list( "Minimal permitting complexity\nDesigned for retrofit and new-build applications" )
);

// Card 6 of the source artwork: one check item carrying two nested bullets.
check(
	'a dash-prefixed line nests under the item above it',
	array(
		array(
			'text' => 'Cloud-connected ThermStar Power Intelligence',
			'sub'  => array( 'Real-time performance monitoring', 'Decarbonization reporting' ),
		),
	),
	Impact_Content::parse_list( "Cloud-connected ThermStar Power Intelligence\n- Real-time performance monitoring\n- Decarbonization reporting" )
);

check(
	'nesting resets at the next top-level line',
	array(
		array( 'text' => 'First', 'sub' => array( 'One' ) ),
		array( 'text' => 'Second', 'sub' => array() ),
	),
	Impact_Content::parse_list( "First\n- One\nSecond" )
);

check(
	'bullet, en dash and asterisk all mark a sub-bullet',
	array( array( 'text' => 'Top', 'sub' => array( 'a', 'b', 'c' ) ) ),
	Impact_Content::parse_list( "Top\n* a\n\xe2\x80\xa2 b\n\xe2\x80\x93 c" )
);

/*
 * Content must never vanish silently. A list whose very first line is already
 * a sub-bullet has nothing to nest under, so it is promoted rather than
 * dropped -- an editor who indents everything still sees all of their text.
 */
check(
	'a leading sub-bullet is promoted rather than dropped',
	array( array( 'text' => 'Orphan', 'sub' => array() ) ),
	Impact_Content::parse_list( '- Orphan' )
);

check(
	'blank lines between items are ignored',
	array(
		array( 'text' => 'One', 'sub' => array() ),
		array( 'text' => 'Two', 'sub' => array() ),
	),
	Impact_Content::parse_list( "One\n\n\nTwo\n" )
);

check(
	'carriage returns are handled',
	array(
		array( 'text' => 'One', 'sub' => array( 'a' ) ),
		array( 'text' => 'Two', 'sub' => array() ),
	),
	Impact_Content::parse_list( "One\r\n-\ta\r\nTwo\r\n" )
);

// A dash inside the text is only a marker at the start of the line.
check(
	'an internal dash is left alone',
	array( array( 'text' => 'More exhaust heat = more recoverable energy', 'sub' => array() ) ),
	Impact_Content::parse_list( 'More exhaust heat = more recoverable energy' )
);

check(
	'a line of nothing but a marker is dropped',
	array( array( 'text' => 'Top', 'sub' => array() ) ),
	Impact_Content::parse_list( "Top\n-\n-   " )
);

/* --------------------------------------------- Impact_Content::is_countable --- */

// Every figure printed on the source artwork must animate.
foreach ( array( '165,000,000', '26,015', '30,400', '57,352,423', '5,631,400' ) as $figure ) {
	check( "{$figure} counts up", true, Impact_Content::is_countable( $figure ) );
}

check( 'a bare integer counts up', true, Impact_Content::is_countable( '400' ) );
check( 'a decimal counts up', true, Impact_Content::is_countable( '26.5' ) );
check( 'a grouped decimal counts up', true, Impact_Content::is_countable( '1,234.56' ) );
check( 'surrounding spaces are tolerated', true, Impact_Content::is_countable( '  30,400 ' ) );

check( 'an approximation is left static', false, Impact_Content::is_countable( '~5' ) );
check( 'a range is left static', false, Impact_Content::is_countable( '10-20' ) );
check( 'a figure with a suffix is left static', false, Impact_Content::is_countable( '30,400+' ) );
check( 'a percentage is left static', false, Impact_Content::is_countable( '45%' ) );
check( 'text is left static', false, Impact_Content::is_countable( 'Varies' ) );
check( 'an empty value is left static', false, Impact_Content::is_countable( '' ) );
check( 'a non-string is left static', false, Impact_Content::is_countable( array() ) );
check( 'mis-grouped digits are left static', false, Impact_Content::is_countable( '1,23,456' ) );

/* -------------------------------------------- Impact_Content::format_number --- */

check( 'plain numbering starts at one', '1', Impact_Content::format_number( 0, 'plain', 1 ) );
check( 'plain numbering follows position', '6', Impact_Content::format_number( 5, 'plain', 1 ) );
check( 'padded numbering pads to two digits', '01', Impact_Content::format_number( 0, 'pad', 1 ) );
check( 'padded numbering stops padding past nine', '10', Impact_Content::format_number( 9, 'pad', 1 ) );
check( 'numbering can start elsewhere', '7', Impact_Content::format_number( 0, 'plain', 7 ) );
check( 'numbering can be switched off', '', Impact_Content::format_number( 0, 'none', 1 ) );


/* --------------------------------------- Impact_Content::icon_sizes_attr --- */

/*
 * The icon is requested at its full size so the width control is never capped
 * by the intrinsic width of a scaled-down file. That would leave the browser
 * free to pull a 4000px original for a 150px slot, so the display width is
 * handed over as an explicit sizes hint.
 */
check( 'a pixel width becomes a sizes hint', '150px', Impact_Content::icon_sizes_attr( array( 'size' => 150, 'unit' => 'px' ) ) );
check( 'a numeric string works too', '220px', Impact_Content::icon_sizes_attr( array( 'size' => '220', 'unit' => 'px' ) ) );
check( 'a fractional width is kept', '150.5px', Impact_Content::icon_sizes_attr( array( 'size' => 150.5, 'unit' => 'px' ) ) );

// A percentage is of the card, whose width is not known here. Saying nothing
// lets WordPress fall back to its own default rather than assert a wrong one.
check( 'a percentage yields no hint', '', Impact_Content::icon_sizes_attr( array( 'size' => 60, 'unit' => '%' ) ) );
check( 'a missing unit yields no hint', '', Impact_Content::icon_sizes_attr( array( 'size' => 150 ) ) );
check( 'a missing size yields no hint', '', Impact_Content::icon_sizes_attr( array( 'unit' => 'px' ) ) );
check( 'an empty size yields no hint', '', Impact_Content::icon_sizes_attr( array( 'size' => '', 'unit' => 'px' ) ) );
check( 'a zero width yields no hint', '', Impact_Content::icon_sizes_attr( array( 'size' => 0, 'unit' => 'px' ) ) );
check( 'a negative width yields no hint', '', Impact_Content::icon_sizes_attr( array( 'size' => -10, 'unit' => 'px' ) ) );
check( 'a non-numeric size yields no hint', '', Impact_Content::icon_sizes_attr( array( 'size' => 'big', 'unit' => 'px' ) ) );
check( 'an empty array yields no hint', '', Impact_Content::icon_sizes_attr( array() ) );
check( 'a non-array yields no hint', '', Impact_Content::icon_sizes_attr( null ) );

/* --------------------------------------------------- Motion_Presets --- */

$presets = Motion_Presets::all();

check( 'twelve presets including none', 12, count( $presets ) );
check( 'none is present', true, isset( $presets['none'] ) );

foreach ( array( 'fade-in', 'words-up', 'words-fade', 'words-build', 'scroll-highlight', 'chars-cascade', 'chars-flip', 'lines-mask', 'blur-in', 'scale-pop', 'slide-left' ) as $value ) {
	check( "preset {$value} exists", true, isset( $presets[ $value ] ) );
}

foreach ( $presets as $value => $preset ) {
	check( "preset {$value} has a label", true, isset( $preset['label'] ) && '' !== $preset['label'] );
	check(
		"preset {$value} has a valid split mode",
		true,
		in_array(
			isset( $preset['split'] ) ? $preset['split'] : null,
			array( Motion_Presets::SPLIT_NONE, Motion_Presets::SPLIT_WORDS, Motion_Presets::SPLIT_CHARS, Motion_Presets::SPLIT_LINES ),
			true
		)
	);
}

check( 'options() maps every value to its label', array_keys( $presets ), array_keys( Motion_Presets::options() ) );
check( 'words-up splits by word', Motion_Presets::SPLIT_WORDS, Motion_Presets::split_mode( 'words-up' ) );
check( 'chars-flip splits by character', Motion_Presets::SPLIT_CHARS, Motion_Presets::split_mode( 'chars-flip' ) );
check( 'lines-mask splits by line', Motion_Presets::SPLIT_LINES, Motion_Presets::split_mode( 'lines-mask' ) );
check( 'blur-in does not split', Motion_Presets::SPLIT_NONE, Motion_Presets::split_mode( 'blur-in' ) );
check( 'words-build splits by word', Motion_Presets::SPLIT_WORDS, Motion_Presets::split_mode( 'words-build' ) );
check( 'scroll-highlight splits by word', Motion_Presets::SPLIT_WORDS, Motion_Presets::split_mode( 'scroll-highlight' ) );

// A scrubbed preset takes its timing from the scrollbar, so the controls that
// would do nothing are hidden rather than left sitting there.
check( 'the scrubbed presets', array( 'scroll-highlight' ), Motion_Presets::scrubbed() );

foreach ( Motion_Presets::scrubbed() as $value ) {
	check( "the scrubbed preset {$value} is a real preset", true, Motion_Presets::is_valid( $value ) );
}
check( 'fade-in does not split', Motion_Presets::SPLIT_NONE, Motion_Presets::split_mode( 'fade-in' ) );

// Direction only means something for a preset that moves as one block.
check( 'the directional presets', array( 'fade-in', 'words-fade' ), Motion_Presets::directional() );
check( 'five directions', 5, count( Motion_Presets::directions() ) );
check( 'the default direction exists', true, isset( Motion_Presets::directions()['up'] ) );
check( 'a direction for no movement exists', true, isset( Motion_Presets::directions()['none'] ) );

foreach ( Motion_Presets::directional() as $value ) {
	check( "the directional preset {$value} is a real preset", true, Motion_Presets::is_valid( $value ) );
}

// An unknown value must degrade to "do nothing", never to a split mode.
check( 'an unknown preset does not split', Motion_Presets::SPLIT_NONE, Motion_Presets::split_mode( 'nonsense' ) );
check( 'null does not split', Motion_Presets::SPLIT_NONE, Motion_Presets::split_mode( null ) );

check( 'a known preset is valid', true, Motion_Presets::is_valid( 'scale-pop' ) );
check( 'an unknown preset is not valid', false, Motion_Presets::is_valid( 'nonsense' ) );
check( 'an array is not a valid preset', false, Motion_Presets::is_valid( array() ) );
check( 'null is not a valid preset', false, Motion_Presets::is_valid( null ) );

$easings = Motion_Presets::easings();

check( 'six easings', 6, count( $easings ) );
check( 'the default easing exists', true, isset( $easings['natural'] ) );
check( 'the earlier default is still offered', true, isset( $easings['out-expo'] ) );

/* -------------------------------------------------- Motion_Controls --- */

check(
	'only the two plain-text widgets are supported',
	array( 'heading', 'text-editor' ),
	Motion_Controls::supported_widgets()
);

check( 'heading is supported', true, Motion_Controls::is_supported( 'heading' ) );
check( 'text-editor is supported', true, Motion_Controls::is_supported( 'text-editor' ) );
check( 'a button is not supported', false, Motion_Controls::is_supported( 'button' ) );
check( 'an icon box is not supported', false, Motion_Controls::is_supported( 'icon-box' ) );
check( "this plugin's own accordion is not supported", false, Motion_Controls::is_supported( 'nacc-numbered-accordion' ) );
check( 'an empty name is not supported', false, Motion_Controls::is_supported( '' ) );
check( 'null is not supported', false, Motion_Controls::is_supported( null ) );

// The filter is the documented extension point. A site adding a widget must
// work, and a site returning nonsense must not produce a PHP warning.
$GLOBALS['eruda_test_filters']['eruda_motion_supported_widgets'] = function ( $list ) {
	$list[] = 'button';
	return $list;
};

check( 'the filter can add a widget', true, Motion_Controls::is_supported( 'button' ) );
check( 'the filter keeps the defaults', true, Motion_Controls::is_supported( 'heading' ) );

$GLOBALS['eruda_test_filters']['eruda_motion_supported_widgets'] = function () {
	return array();
};

check( 'a filter can switch the section off entirely', false, Motion_Controls::is_supported( 'heading' ) );

$GLOBALS['eruda_test_filters']['eruda_motion_supported_widgets'] = function () {
	return 'not an array';
};

check( 'a corrupt filter return supports nothing', false, Motion_Controls::is_supported( 'heading' ) );

unset( $GLOBALS['eruda_test_filters']['eruda_motion_supported_widgets'] );

check( 'the defaults come back once the filter is gone', true, Motion_Controls::is_supported( 'heading' ) );

// The 2.3.0 regression. The common controls stack is not a widget: Elementor
// registers it once, named 'common', and merges it into everything. A guard
// that sees that name must not conclude it is looking at a Heading -- and the
// hook it arrived on must be one that fires on the real widget.
foreach ( array( 'common', 'common-base', 'common-optimized' ) as $stack ) {
	check( "the {$stack} stack is not mistaken for a widget", false, Motion_Controls::is_supported( $stack ) );
}

check( 'a supported widget is injected once', true, Motion_Controls::should_inject( 'heading', false ) );
check( 'the same widget is never injected twice', false, Motion_Controls::should_inject( 'heading', true ) );
check( 'an unsupported widget is never injected', false, Motion_Controls::should_inject( 'button', false ) );
check( 'the common stack is never injected', false, Motion_Controls::should_inject( 'common', false ) );

$controls = Motion_Controls::control_definitions();

check(
	'the section carries exactly the frozen control ids',
	array( 'eanm_preset', 'eanm_trigger', 'eanm_replay_preview', 'eanm_dim', 'eanm_direction', 'eanm_distance', 'eanm_duration', 'eanm_stagger', 'eanm_delay', 'eanm_ease', 'eanm_threshold', 'eanm_replay' ),
	array_keys( $controls )
);

check( 'the preset control offers every preset', array_keys( Motion_Presets::all() ), array_keys( $controls['eanm_preset']['options'] ) );
check( 'the preset control defaults to none', 'none', $controls['eanm_preset']['default'] );
check( 'the preset control writes the wrapper class', 'eanm-preset-', $controls['eanm_preset']['prefix_class'] );
check( 'the easing control offers every easing', array_keys( Motion_Presets::easings() ), array_keys( $controls['eanm_ease']['options'] ) );

// Everything but the preset dropdown stays hidden until a preset is chosen,
// so the section reads as a single control when it is not in use.
foreach ( $controls as $id => $definition ) {
	if ( 'eanm_preset' === $id ) {
		check( 'the preset control is never conditional', false, isset( $definition['condition'] ) );
		continue;
	}

	// The directional pair names the presets it serves outright, which is a
	// stricter condition than "anything but none".
	if ( isset( $definition['condition']['eanm_preset'] ) ) {
		check(
			"{$id} names the presets it applies to",
			true,
			is_array( $definition['condition']['eanm_preset'] ) && ! in_array( 'none', $definition['condition']['eanm_preset'], true )
		);
		continue;
	}

	$hidden_for = isset( $definition['condition']['eanm_preset!'] ) ? $definition['condition']['eanm_preset!'] : array();

	check( "{$id} is hidden while the preset is none", true, in_array( 'none', (array) $hidden_for, true ) );
	check( "{$id} is hidden for a scrubbed preset", true, in_array( 'scroll-highlight', (array) $hidden_for, true ) );
}

check( 'the dim control is shown only for scrubbed presets', Motion_Presets::scrubbed(), $controls['eanm_dim']['condition']['eanm_preset'] );
check( 'dim writes --eanm-dim as a fraction', array( '{{WRAPPER}}' => '--eanm-dim: calc({{SIZE}} / 100);' ), $controls['eanm_dim']['selectors'] );
check( 'dim defaults to 30 per cent: dimmer and the sentence is unreadable while it waits', 30, $controls['eanm_dim']['default']['size'] );

// Neither of these means anything for an animation that fires on load.
foreach ( array( 'eanm_threshold', 'eanm_replay' ) as $id ) {
	check(
		"{$id} is hidden unless the trigger is scroll",
		'scroll',
		isset( $controls[ $id ]['condition']['eanm_trigger'] ) ? $controls[ $id ]['condition']['eanm_trigger'] : null
	);
}

// Every value has to reach the DOM somehow: a class, or a custom property.
// A control with neither is a control that does nothing -- except the Replay
// button, which stores no value at all and fires an editor event instead.
foreach ( $controls as $id => $definition ) {
	if ( 'button' === $definition['type'] ) {
		check( 'the replay button fires an editor event', 'eanm:replay', $definition['event'] );
		check( 'the replay button stores no value', false, isset( $definition['default'] ) );
		continue;
	}

	check(
		"{$id} reaches the DOM",
		true,
		isset( $definition['prefix_class'] ) || isset( $definition['selectors'] )
	);
}

// The custom properties the stylesheet and the script read by name.
check(
	'duration writes --eanm-duration',
	array( '{{WRAPPER}}' => '--eanm-duration: {{SIZE}}ms;' ),
	$controls['eanm_duration']['selectors']
);
check(
	'stagger writes --eanm-stagger',
	array( '{{WRAPPER}}' => '--eanm-stagger: {{SIZE}}ms;' ),
	$controls['eanm_stagger']['selectors']
);
check(
	'delay writes --eanm-delay',
	array( '{{WRAPPER}}' => '--eanm-delay: {{SIZE}}ms;' ),
	$controls['eanm_delay']['selectors']
);
check(
	'threshold writes --eanm-threshold',
	array( '{{WRAPPER}}' => '--eanm-threshold: {{SIZE}};' ),
	$controls['eanm_threshold']['selectors']
);

// The reference recipe this is modelled on: 500ms, 60ms apart, power2.out.
check( 'duration defaults to 500ms', 500, $controls['eanm_duration']['default']['size'] );
check( 'easing defaults to power2.out', 'natural', $controls['eanm_ease']['default'] );
check( 'stagger defaults to 60ms', 60, $controls['eanm_stagger']['default']['size'] );
check( 'delay defaults to none', 0, $controls['eanm_delay']['default']['size'] );
check( 'threshold defaults to 20 per cent', 20, $controls['eanm_threshold']['default']['size'] );
check( 'replay is off by default', '', $controls['eanm_replay']['default'] );

check( 'direction offers every direction', array_keys( Motion_Presets::directions() ), array_keys( $controls['eanm_direction']['options'] ) );
check( 'direction writes the wrapper class', 'eanm-dir-', $controls['eanm_direction']['prefix_class'] );
check( 'direction defaults to coming from below', 'up', $controls['eanm_direction']['default'] );
check( 'travel writes --eanm-distance', array( '{{WRAPPER}}' => '--eanm-distance: {{SIZE}}px;' ), $controls['eanm_distance']['selectors'] );
check( 'travel defaults to 24px', 24, $controls['eanm_distance']['default']['size'] );

// Both are shown only for the presets that can use them, and travel is
// pointless once the direction is "no movement".
check( 'direction is shown only for the directional presets', Motion_Presets::directional(), $controls['eanm_direction']['condition']['eanm_preset'] );
check( 'travel is shown only for the directional presets', Motion_Presets::directional(), $controls['eanm_distance']['condition']['eanm_preset'] );
check( 'travel hides when nothing moves', 'none', $controls['eanm_distance']['condition']['eanm_direction!'] );

/* --------------------------------------------------- Spin_Controls --- */

check( 'the image widget can be turned', true, Spin_Controls::is_supported( 'image' ) );
check( 'so can a button', true, Spin_Controls::is_supported( 'button' ) );
check( 'a heading cannot', false, Spin_Controls::is_supported( 'heading' ) );
check( 'nor can a nonsense name', false, Spin_Controls::is_supported( '' ) );

$spin = Spin_Controls::control_definitions();

check( 'the switch that turns it on', true, isset( $spin['espin_on'] ) );

/*
 * Every value reaches the DOM through prefix_class or selectors, never through
 * markup. A control that did neither would be one the front end cannot see --
 * which is how a whole feature shipped doing nothing in 2.3.0.
 */
foreach ( $spin as $id => $definition ) {
	check(
		"{$id} reaches the page",
		true,
		isset( $definition['prefix_class'] ) || isset( $definition['selectors'] )
	);
}

// The class the stylesheet and the script both look for.
check( 'the prefix that makes the widget spin', 'espin-', $spin['espin_on']['prefix_class'] );
check( 'and the value it is given', 'yes', $spin['espin_on']['return_value'] );
check( 'off by default, so no widget starts turning on its own', '', $spin['espin_on']['default'] );
check( 'reduced motion stops it unless a widget asks to slow', 'stop', $spin['espin_reduced']['default'] );
check( 'the reduced-motion class the stylesheet and script read', 'espin-rm-', $spin['espin_reduced']['prefix_class'] );

// Changing any of these changes which element is animated or how, so the
// widget has to be rebuilt rather than restyled.
foreach ( array( 'espin_on', 'espin_target', 'espin_direction', 'espin_hover', 'espin_reduced' ) as $id ) {
	check( "{$id} re-renders rather than restyles", 'template', $spin[ $id ]['render_type'] );
}

// Everything but the switch is hidden until it is on.
foreach ( $spin as $id => $definition ) {
	if ( 'espin_on' === $id ) {
		continue;
	}

	check( "{$id} is hidden until the switch is on", 'yes', $definition['condition']['espin_on'] );
}

check(
	'the stopping time is hidden when it is set to keep turning',
	'stop',
	$spin['espin_ramp']['condition']['espin_hover']
);

/* ------------------------------------------------- Toolkit registry --- */

check( 'the motion module is registered', true, in_array( 'motion', Toolkit::instance()->ids(), true ) );
check( 'the smooth scroll module is registered', true, in_array( 'smoothscroll', Toolkit::instance()->ids(), true ) );
check( 'the scroll story module is registered', true, in_array( 'story', Toolkit::instance()->ids(), true ) );
check( 'the scroll rail module is registered', true, in_array( 'rail', Toolkit::instance()->ids(), true ) );
check( 'the spin module is registered', true, in_array( 'badge', Toolkit::instance()->ids(), true ) );
check( 'the mega header module is registered', true, in_array( 'header', Toolkit::instance()->ids(), true ) );
check( 'the split explainer module is registered', true, in_array( 'explainer', Toolkit::instance()->ids(), true ) );
check( 'the image compare module is registered', true, in_array( 'compare', Toolkit::instance()->ids(), true ) );
check( 'the flow schematic module is registered', true, in_array( 'schematic', Toolkit::instance()->ids(), true ) );
check( 'the data table module is registered', true, in_array( 'table', Toolkit::instance()->ids(), true ) );
check( 'the process steps module is registered', true, in_array( 'steps', Toolkit::instance()->ids(), true ) );
check( 'the page transitions module is registered', true, in_array( 'transitions', Toolkit::instance()->ids(), true ) );
check( 'the industry showcase module is registered', true, in_array( 'industry', Toolkit::instance()->ids(), true ) );
check( 'the partner diagram module is registered', true, in_array( 'partners', Toolkit::instance()->ids(), true ) );
check( 'the customer logo tabs module is registered', true, in_array( 'logotabs', Toolkit::instance()->ids(), true ) );
check( 'the case anatomy module is registered', true, in_array( 'anatomy', Toolkit::instance()->ids(), true ) );
check( 'the case studies module is registered', true, in_array( 'casestudies', Toolkit::instance()->ids(), true ) );
check( 'the document shelf module is registered', true, in_array( 'docshelf', Toolkit::instance()->ids(), true ) );
check( 'the news module is registered', true, in_array( 'news', Toolkit::instance()->ids(), true ) );
check( 'the journey timeline module is registered', true, in_array( 'journey', Toolkit::instance()->ids(), true ) );
check( 'the company chain module is registered', true, in_array( 'chain', Toolkit::instance()->ids(), true ) );
check( 'the award wall module is registered', true, in_array( 'awards', Toolkit::instance()->ids(), true ) );
check( 'twenty-eight modules ship', 28, count( Toolkit::instance()->ids() ) );
check( 'motion is on by default', true, Toolkit::is_enabled( 'motion', array() ) );
check( 'motion can be switched off', false, Toolkit::is_enabled( 'motion', array( 'motion' => false ) ) );

/* ----------------------------------------------------- auto update --- */

// A missing key means yes, which is what turns it on for sites installed
// before the setting existed.
check( 'auto update is on by default', true, Toolkit::auto_update_enabled( array() ) );
check( 'a new install inherits it', true, Toolkit::auto_update_enabled( array( 'accordion' => true ) ) );
check( 'it can be switched off', false, Toolkit::auto_update_enabled( array( Toolkit::AUTO_UPDATE => false ) ) );
check( 'stored "0" is off', false, Toolkit::auto_update_enabled( array( Toolkit::AUTO_UPDATE => '0' ) ) );
check( 'stored "1" is on', true, Toolkit::auto_update_enabled( array( Toolkit::AUTO_UPDATE => '1' ) ) );
check( 'a corrupt option falls back to on', true, Toolkit::auto_update_enabled( 'not an array' ) );

// It lives in the module option but must never be mistaken for a module.
check( 'the key is reserved', '_auto_update', Toolkit::AUTO_UPDATE );
check( 'it is not a module id', false, in_array( Toolkit::AUTO_UPDATE, Toolkit::instance()->ids(), true ) );

foreach ( Toolkit::instance()->ids() as $id ) {
	check( "module id {$id} cannot collide with the reserved key", true, 0 !== strpos( $id, '_' ) );
}

/* --------------------------------------------------- panel category --- */

// Every widget belongs in the plugin's own section of the panel, not
// scattered through Elementor's General.
foreach ( array(
	'modules/accordion/widgets/class-numbered-accordion-widget.php',
	'modules/impact/widgets/class-impact-grid-widget.php',
	'modules/story/widgets/class-scroll-story-widget.php',
	'modules/rail/widgets/class-scroll-rail-widget.php',
	'modules/partners/widgets/class-partner-diagram-widget.php',
	'modules/logotabs/widgets/class-customer-logo-tabs-widget.php',
	'modules/anatomy/widgets/class-case-anatomy-widget.php',
	'modules/casestudies/widgets/class-case-studies-widget.php',
	'modules/docshelf/widgets/class-document-shelf-widget.php',
	'modules/news/widgets/class-news-widget.php',
	'modules/journey/widgets/class-journey-timeline-widget.php',
	'modules/chain/widgets/class-company-chain-widget.php',
	'modules/awards/widgets/class-award-wall-widget.php',
	'modules/elements/widgets/class-elements-widget.php', // Both widgets inherit it.
	'modules/process/widgets/class-process-stepper-widget.php',
	'modules/assess/widgets/class-assessment-form-widget.php',
) as $relative ) {
	$source = (string) file_get_contents( dirname( __DIR__ ) . '/' . $relative );

	check( "{$relative} uses the plugin's panel category", true, false !== strpos( $source, 'Panel_Category::SLUG' ) );
	check( "{$relative} is no longer in General", false, false !== strpos( $source, "array( 'general' )" ) );
}

check( 'the category slug', 'eruda-toolkit', \ErudaToolkit\Panel_Category::SLUG );

/* ------------------------------------------- module / widget wiring --- */

/*
 * Every widget class a module registers must actually exist.
 *
 * Both 2.3.0 and 2.6.0 shipped a feature that was simply absent from the
 * Elementor panel, because register_widgets() is guarded by class_exists() and
 * a name that matches nothing fails silently. The widget files cannot be
 * loaded here -- they extend Elementor's Widget_Base -- so this reads the
 * names out of the source instead, which is enough to catch a typo or a
 * rename.
 */
$module_files = array(
	'modules/accordion/class-accordion-module.php',
	'modules/impact/class-impact-module.php',
	'modules/story/class-story-module.php',
	'modules/rail/class-rail-module.php',
	'modules/header/class-header-module.php',
	'modules/partners/class-partners-module.php',
	'modules/logotabs/class-logotabs-module.php',
	'modules/anatomy/class-anatomy-module.php',
	'modules/casestudies/class-casestudies-module.php',
	'modules/docshelf/class-docshelf-module.php',
	'modules/news/class-news-module.php',
	'modules/journey/class-journey-module.php',
	'modules/chain/class-chain-module.php',
	'modules/awards/class-awards-module.php',
	'modules/elements/class-elements-module.php',
	'modules/process/class-process-module.php',
	'modules/assess/class-assess-module.php',
);

foreach ( $module_files as $relative ) {
	$source = (string) file_get_contents( dirname( __DIR__ ) . '/' . $relative );

	// The fully-qualified names this module expects to instantiate.
	preg_match_all( '/class_exists\(\s*\x27(\\\\ErudaToolkit\\\\Modules\\\\[A-Za-z_\\\\]+)\x27/', $source, $matches );

	$wanted = isset( $matches[1] ) ? $matches[1] : array();

	check( "{$relative} names a widget class", true, count( $wanted ) > 0 );

	foreach ( $wanted as $fqn ) {
		$short = substr( $fqn, strrpos( $fqn, '\\' ) + 1 );

		// It must also be the one new'd up a line later.
		check(
			"{$relative} instantiates {$short}",
			true,
			false !== strpos( $source, 'new Widgets\\' . $short . '(' )
		);

		// And a file in that module must declare it.
		$module_dir = dirname( __DIR__ ) . '/' . dirname( $relative ) . '/widgets';
		$declared   = false;

		foreach ( (array) glob( $module_dir . '/*.php' ) as $widget_file ) {
			if ( preg_match( '/class\s+' . preg_quote( $short, '/' ) . '\s+extends/', (string) file_get_contents( $widget_file ) ) ) {
				$declared = true;
				break;
			}
		}

		check( "{$short} is declared by a file in {$module_dir}", true, $declared );
	}
}

/* ------------------------------------------------ Mega_Header_Widget --- */

/*
 * A panel's links are fields now -- a label, a URL control and a line of small
 * print, ten slots of them inside the repeater row, because Elementor cannot
 * nest a repeater in one. What follows covers the list they used to be, which
 * still has to render for every header saved before the fields existed, and
 * which is also where a link left without a label gets named from.
 */
require_once __DIR__ . '/stubs/elementor.php';
require_once dirname( __DIR__ ) . '/modules/header/widgets/class-mega-header-widget.php';

/**
 * Stand-in for WordPress's slug and ID lookup.
 *
 * @param string $ref Slug path, or `#` and a post ID.
 * @return array{url: string, label: string}
 */
function header_page_lookup( $ref ) {
	$pages = array(
		'waste-heat-recovery' => array(
			'url'   => 'https://thermstar.test/services/waste-heat-recovery/',
			'label' => 'Waste Heat Recovery',
		),
		'#42'                 => array(
			'url'   => 'https://thermstar.test/about/',
			'label' => 'About ThermStar',
		),
	);

	return isset( $pages[ $ref ] ) ? $pages[ $ref ] : array(
		'url'   => '',
		'label' => '',
	);
}

$links = function ( $raw, $resolver = null, $host = '' ) {
	return Header_Links::parse( $raw, $resolver, $host );
};

check( 'no text is no links', array(), $links( '' ) );
check( 'whitespace is no links', array(), $links( "  \n \t \n " ) );
check( 'a non-string is no links', array(), $links( null ) );

check(
	'label, url and note',
	array(
		array(
			'label'   => 'Feasibility',
			'url'     => '/f',
			'note'    => 'What it costs',
			'new_tab' => false,
		),
	),
	$links( 'Feasibility | /f | What it costs' )
);

// A label on its own is a valid row: a heading inside a list of links is a
// reasonable thing to want, and dropping it would silently eat a line.
check(
	'a label alone still counts',
	array(
		array(
			'label'   => 'Services',
			'url'     => '',
			'note'    => '',
			'new_tab' => false,
		),
	),
	$links( 'Services' )
);

check(
	'blank lines between rows are skipped',
	2,
	count( $links( "One | /one\n\n\nTwo | /two" ) )
);

// Windows and old Mac line endings both reach a textarea through a browser.
check( 'CRLF splits', 2, count( $links( "One | /one\r\nTwo | /two" ) ) );
check( 'CR splits', 2, count( $links( "One | /one\rTwo | /two" ) ) );

// Trailing pipes are what you get from deleting a description but not the
// separator, and they must not become an empty note in the markup.
check( 'a trailing pipe leaves an empty note', '', $links( 'One | /one |' )[0]['note'] );

// Extra pipes past the third field are ignored rather than shifting the row.
check( 'a fourth field is ignored', 'note', $links( 'One | /one | note | extra' )[0]['note'] );

check( 'surrounding spaces are trimmed', 'One', $links( '   One   |   /one   ' )[0]['label'] );

/*
 * What a saved line may look like.
 *
 * The plain form -- `Label | /url | note`, in that order, with a real URL typed
 * out -- is the first case above and has to keep working: it is what every
 * header saved before the link fields contains. The rest are forms that used
 * to be a broken link or a dropped line.
 */

// A slug or a page ID is looked up on render, so a line can be written the way
// the page is known rather than the way its URL reads today. Moving the page
// then cannot leave the header pointing at where it used to be.
check( 'a slug becomes a permalink', 'https://thermstar.test/services/waste-heat-recovery/', $links( 'Waste heat | waste-heat-recovery', 'header_page_lookup' )[0]['url'] );
check( 'a typed label wins over the page title', 'Waste heat', $links( 'Waste heat | waste-heat-recovery', 'header_page_lookup' )[0]['label'] );
check( 'a slug on its own takes the page title', 'Waste Heat Recovery', $links( 'waste-heat-recovery', 'header_page_lookup' )[0]['label'] );
check( 'a page ID resolves too', 'https://thermstar.test/about/', $links( '#42', 'header_page_lookup' )[0]['url'] );
check( 'with its title', 'About ThermStar', $links( '#42', 'header_page_lookup' )[0]['label'] );
check( 'a resolved page on this site stays in this tab', false, $links( 'Waste heat | waste-heat-recovery', 'header_page_lookup', 'thermstar.test' )[0]['new_tab'] );

// An unknown slug becomes the path it reads like rather than vanishing: a
// dropped link renders as a heading, which looks deliberate and is the harder
// mistake to spot.
check( 'an unresolved slug falls back to its path', '/help-centre', $links( 'Support | help-centre', 'header_page_lookup' )[0]['url'] );
check( 'and does so with no resolver at all', '/help-centre', $links( 'Support | help-centre' )[0]['url'] );
check( 'an unresolved page ID links nowhere', '', $links( 'Support | #999', 'header_page_lookup' )[0]['url'] );

// Either way round, because a pasted list of URLs is the common case and
// nobody should have to reorder it by hand.
check( 'the url may come first', '/services/feasibility', $links( '/services/feasibility | Feasibility | What it costs' )[0]['url'] );
check( 'with the label second', 'Feasibility', $links( '/services/feasibility | Feasibility | What it costs' )[0]['label'] );
check( 'and the note still third', 'What it costs', $links( '/services/feasibility | Feasibility | What it costs' )[0]['note'] );

// A link with no label names itself, which is also what a leading pipe -- a
// description deleted but not its separator -- now produces instead of a
// silently dropped row.
check( 'a bare path names itself', 'Waste Heat', $links( '/services/waste-heat' )[0]['label'] );
check( 'a leading pipe names the link rather than dropping it', 'Nowhere', $links( ' | /nowhere | orphaned' )[0]['label'] );
check( 'a file extension is not part of the name', 'Brochure', $links( '/files/brochure.pdf' )[0]['label'] );
check( 'a query string is not either', 'Contact', $links( '/contact?ref=header' )[0]['label'] );
check( 'an anchor names itself', 'Our System', $links( '#our-system' )[0]['label'] );
check( 'an anchor is left alone as a url', '#our-system', $links( '#our-system' )[0]['url'] );
check( 'a mailto names the address', 'hello@thermstar.test', $links( 'mailto:hello@thermstar.test' )[0]['label'] );
check( 'a bare host gets a scheme', 'https://www.example.com/x', $links( 'Example | www.example.com/x' )[0]['url'] );
check( 'a line with neither label nor link is not a row', array(), $links( ' |  | ' ) );

// A pipe is the separator, so a label that needs one escapes it.
check( 'an escaped pipe stays in the label', 'Heat | power', $links( 'Heat \| power | /chp' )[0]['label'] );
check( 'and does not eat the url', '/chp', $links( 'Heat \| power | /chp' )[0]['url'] );

// Two ways to get a new tab: ask for one, or link to somebody else's site.
check( 'a caret asks for a new tab', true, $links( 'Datasheet | /files/x.pdf^' )[0]['new_tab'] );
check( 'and is not part of the url', '/files/x.pdf', $links( 'Datasheet | /files/x.pdf^' )[0]['url'] );
check( 'another host opens in a new tab', true, $links( 'Standard | https://iso.org/1234', null, 'thermstar.test' )[0]['new_tab'] );
check( 'our own host does not', false, $links( 'News | https://thermstar.test/news', null, 'thermstar.test' )[0]['new_tab'] );
check( 'www is the same host', false, $links( 'News | https://www.thermstar.test/news', null, 'thermstar.test' )[0]['new_tab'] );
check( 'without a host to compare, nothing is outside', false, $links( 'Standard | https://iso.org/1234' )[0]['new_tab'] );

// What tells a label from a link, which is the one judgement the parser makes.
check( 'a word is a label, not a target', false, Header_Links::is_target( 'Services' ) );
check( 'a path is a target', true, Header_Links::is_target( '/services' ) );
check( 'a slug is a reference to look up', true, Header_Links::is_reference( 'services/feasibility' ) );
check( 'a path is not a reference', false, Header_Links::is_reference( '/services' ) );
check( 'a full url is not a reference', false, Header_Links::is_reference( 'https://x.test/y' ) );
check( 'a hyphenated word is slug-shaped', true, Header_Links::is_slug_path( 'waste-heat-recovery' ) );
check( 'a nested slug is too', true, Header_Links::is_slug_path( 'services/feasibility' ) );
check( 'a single word is not', false, Header_Links::is_slug_path( 'Services' ) );
check( 'nor is a phrase', false, Header_Links::is_slug_path( 'Waste heat recovery' ) );
check( 'so a word on its own is still a heading', '', $links( 'Services' )[0]['url'] );
check( 'while a slug on its own is a link', '/help-centre', $links( 'help-centre' )[0]['url'] );

/* ------------------------------------------- a panel's link fields --- */

/*
 * Ten slots inside the repeater row, because Elementor cannot nest a repeater
 * in one. Each is a label, a real URL control and a line of small print, and
 * every row the widget builds carries Elementor's own link value so the
 * new-tab and nofollow switches print themselves.
 */
$header = new \ErudaToolkit\Modules\Header\Widgets\Mega_Header_Widget();
// No setAccessible(): it has done nothing since PHP 8.1 and is deprecated as
// of 8.5, which turns a clean run into a wall of notices.
$panel_rows = new ReflectionMethod( $header, 'panel_rows' );

/**
 * One filled link slot, as Elementor saves it.
 *
 * @param int    $slot  Which slot.
 * @param string $label Label.
 * @param string $url   URL.
 * @param string $note  Small print.
 * @param string $blank Whether the link opens in a new tab: 'on' or ''.
 * @return array<string, mixed>
 */
function header_slot( $slot, $label, $url = '', $note = '', $blank = '' ) {
	return array(
		'panel_link_' . $slot . '_label' => $label,
		'panel_link_' . $slot . '_url'   => array(
			'url'         => $url,
			'is_external' => $blank,
			'nofollow'    => '',
		),
		'panel_link_' . $slot . '_note'  => $note,
	);
}

$rows = $panel_rows->invoke(
	$header,
	header_slot( 1, 'Waste heat recovery', '/services/waste-heat', 'Capture the stack' )
	+ header_slot( 2, 'Feasibility', '/services/feasibility' )
);
check( 'the slots are read in order', 2, count( $rows ) );
check( 'label comes from its field', 'Waste heat recovery', $rows[0]['label'] );
check( 'small print comes from its field', 'Capture the stack', $rows[0]['note'] );
check( 'and the link is kept whole for link_attrs', '/services/waste-heat', $rows[0]['link']['url'] );
check( 'the second slot follows the first', 'Feasibility', $rows[1]['label'] );

check( 'an item with nothing in it has no links', array(), $panel_rows->invoke( $header, array() ) );
check( 'an empty slot is not a link', array(), $panel_rows->invoke( $header, header_slot( 1, '', '' ) ) );

// Emptying the third of five links hides the fourth and fifth in the panel but
// does not clear them, so a gap must be stepped over rather than stopped at.
$gapped = header_slot( 1, 'One', '/one' ) + header_slot( 2, '', '' ) + header_slot( 3, 'Three', '/three' );
$rows   = $panel_rows->invoke( $header, $gapped );
check( 'a gap between slots is stepped over', 2, count( $rows ) );
check( 'and the order is kept', 'Three', $rows[1]['label'] );

// A label on its own is a heading in the middle of a list, which is why an
// empty URL control is not on its own a reason to drop the row.
$rows = $panel_rows->invoke( $header, header_slot( 1, 'What we do not do', '' ) );
check( 'a label with no link is still a row', 1, count( $rows ) );
check( 'and links nowhere', '', $rows[0]['link']['url'] );

// The other way round: a page picked from the URL control names itself. There
// is no WordPress here, so this falls through to naming it from the path.
$rows = $panel_rows->invoke( $header, header_slot( 1, '', '/services/waste-heat' ) );
check( 'a link with no label names itself', 'Waste Heat', $rows[0]['label'] );

check(
	'the new-tab switch survives into the row',
	'on',
	$panel_rows->invoke( $header, header_slot( 1, 'Datasheet', '/x.pdf', '', 'on' ) )[0]['link']['is_external']
);

check( 'the last slot is usable', 1, count( $panel_rows->invoke( $header, header_slot( 10, 'Tenth', '/ten' ) ) ) );
check( 'ten slots are offered', 10, \ErudaToolkit\Modules\Header\Widgets\Mega_Header_Widget::PANEL_LINKS );

/*
 * And the list a panel used to be still renders, for the headers saved before
 * the fields existed. Its control is only shown to a panel that already has
 * one, so this is the path that keeps those panels alive rather than one
 * anybody is offered.
 */
$rows = $panel_rows->invoke( $header, array( 'panel_links' => "Feasibility | /f | What it costs\nStandards | https://iso.org/1234^" ) );
check( 'a saved typed list still renders', 2, count( $rows ) );
check( 'with its label', 'Feasibility', $rows[0]['label'] );
check( 'its link', '/f', $rows[0]['link']['url'] );
check( 'its small print', 'What it costs', $rows[0]['note'] );
check( 'and a new tab where the line asked for one', 'on', $rows[1]['link']['is_external'] );

// The fields win, because a panel that has both was mid-move and the fields are
// where it was going.
$rows = $panel_rows->invoke(
	$header,
	header_slot( 1, 'From a field', '/field' ) + array( 'panel_links' => 'From the list | /list' )
);
check( 'a filled slot beats the old list', 1, count( $rows ) );
check( 'and it is the field that renders', 'From a field', $rows[0]['label'] );

/*
 * Every slider offers its units, and writes whichever one was picked.
 *
 * A control with several `size_units` but a selector that hardcodes `px` looks
 * like it works -- the unit buttons appear, you click one, and nothing happens,
 * because the value still reaches the page as pixels. The two have to be kept
 * in step, and this is the check that keeps them there.
 *
 * Four controls are deliberately single-unit: their value is also read in PHP
 * into a data attribute that the script parses as a bare number, so "0.3"
 * meaning seconds would be treated as 0.3 milliseconds.
 */
$header_src = (string) file_get_contents( dirname( __DIR__ ) . '/modules/header/widgets/class-mega-header-widget.php' );
$frozen     = array( 'stick_at', 'grab', 'intent', 'scramble_step' );

preg_match_all(
	"/\t\t\t'([a-z_]+)',\n\t\t\tarray\(\n(.*?)\n\t\t\t\)\n\t\t\);/s",
	$header_src,
	$controls,
	PREG_SET_ORDER
);

check( 'the header widget has controls to read', true, count( $controls ) > 30 );

$multi = 0;

foreach ( $controls as $control ) {
	list( , $id, $body ) = $control;

	if ( false === strpos( $body, 'size_units' ) || false === strpos( $body, 'selectors' ) ) {
		continue;
	}

	preg_match( "/'size_units'\s*=> array\(([^)]*)\)/", $body, $um );
	$units = isset( $um[1] ) ? preg_split( '/\s*,\s*/', trim( $um[1] ), -1, PREG_SPLIT_NO_EMPTY ) : array();

	if ( count( $units ) < 2 ) {
		continue;
	}

	$multi++;

	// The selector must not pin a unit of its own.
	$pinned = (bool) preg_match( '/\{\{SIZE\}\}(px|%|ms|em|rem|vw|vh)/', $body );

	check( "{$id} writes the unit that was picked", false, $pinned );

	// And every unit offered needs a range, or the slider falls back to 0-100
	// and a pixel width becomes unreachable.
	preg_match( "/'range'\s*=> array\((.*?)\),\n/s", $body, $rm );
	$ranged = isset( $rm[1] ) ? $rm[1] : '';

	foreach ( $units as $unit ) {
		$bare = trim( $unit, "' " );

		check(
			"{$id} gives {$bare} a range of its own",
			true,
			false !== strpos( $ranged, "'{$bare}'" )
		);
	}
}

check( 'most of the header\'s sliders take more than one unit', true, $multi >= 30 );

foreach ( $frozen as $id ) {
	$found = '';

	foreach ( $controls as $control ) {
		if ( $control[1] === $id ) {
			$found = $control[2];
		}
	}

	check( "{$id} is still declared", true, '' !== $found );

	preg_match( "/'size_units'\s*=> array\(([^)]*)\)/", $found, $um );
	$units = isset( $um[1] ) ? preg_split( '/\s*,\s*/', trim( $um[1] ), -1, PREG_SPLIT_NO_EMPTY ) : array();

	// Single-unit on purpose. See the note above.
	check( "{$id} stays on one unit, because the script reads it as a number", 1, count( $units ) );
}

/* ------------------------------------------------- SmoothScroll_Module --- */

// Needs no Elementor: a classic theme gets the same benefit.
check( 'smooth scrolling is always available', true, SmoothScroll_Module::is_available() );
check( 'smooth scrolling reports no unmet requirements', array(), SmoothScroll_Module::requirement_messages() );
check( 'smooth scrolling is on by default', true, Toolkit::is_enabled( 'smoothscroll', array() ) );

check( 'the default duration', 1.1, SmoothScroll_Module::options()['duration'] );

// The filter is the tuning surface, and a bad value from it must not reach
// the library: zero would divide by nothing inside Lenis.
$cases = array(
	'0 falls back'          => array( 0, 1.1 ),
	'negative falls back'   => array( -3, 1.1 ),
	'absurd falls back'     => array( 99, 1.1 ),
	'a sane value is kept'  => array( 1.6, 1.6 ),
	'a string is coerced'   => array( '0.9', 0.9 ),
);

foreach ( $cases as $name => $case ) {
	$GLOBALS['eruda_test_filters']['eruda_smooth_scroll_options'] = function () use ( $case ) {
		return array( 'duration' => $case[0] );
	};

	check( "duration: {$name}", $case[1], SmoothScroll_Module::options()['duration'] );
}

$GLOBALS['eruda_test_filters']['eruda_smooth_scroll_options'] = function () {
	return 'not an array';
};

check( 'a corrupt filter return falls back', 1.1, SmoothScroll_Module::options()['duration'] );

unset( $GLOBALS['eruda_test_filters']['eruda_smooth_scroll_options'] );

/* ------------------------------------------------- split explainer --- */

/* ------------------------------------- Explainer_Content::has_step --- */

// The correction that started this widget: the numbers are a control, and an
// empty one takes the gap with it rather than leaving a hole behind.
check( 'an empty number is no number', false, Explainer_Content::has_step( '' ) );
check( 'whitespace is no number either', false, Explainer_Content::has_step( "  \t " ) );
check( 'a number is a number', true, Explainer_Content::has_step( '01' ) );
check( 'so is a word', true, Explainer_Content::has_step( 'Step one' ) );
check( 'null is no number', false, Explainer_Content::has_step( null ) );
check( 'an array is no number', false, Explainer_Content::has_step( array( '01' ) ) );
check( 'the number is trimmed', '01', Explainer_Content::step_text( '  01 ' ) );
check( 'zero counts', true, Explainer_Content::has_step( '0' ) );

check(
	'an empty number closes its own gap',
	'eexp-step eexp-step--bare',
	Explainer_Content::step_classes( '' )
);
check(
	'a number keeps the gap',
	'eexp-step',
	Explainer_Content::step_classes( '02' )
);

/* ------------------------------ Explainer_Content::text and ::rows --- */

check( 'a setting is trimmed', 'Flow', Explainer_Content::text( array( 'k' => '  Flow ' ), 'k' ) );
check( 'a missing setting is empty', '', Explainer_Content::text( array(), 'k' ) );
check( 'a non-array is empty', '', Explainer_Content::text( 'nope', 'k' ) );
check( 'an array value is empty', '', Explainer_Content::text( array( 'k' => array( 'x' ) ), 'k' ) );
check( 'a number comes back as a string', '5', Explainer_Content::text( array( 'k' => 5 ), 'k' ) );

check( 'rows come back whole', array( array( 'a' => 1 ) ), Explainer_Content::rows( array( 'r' => array( array( 'a' => 1 ) ) ), 'r' ) );
check( 'a missing repeater is no rows', array(), Explainer_Content::rows( array(), 'r' ) );
check( 'a scalar repeater is no rows', array(), Explainer_Content::rows( array( 'r' => 'x' ), 'r' ) );

/* ------------------------------ Explainer_Content::title_classes --- */

check( 'solid is the default and adds nothing', 'eexp-heading eexp-panel__title', Explainer_Content::title_classes( 'solid' ) );
check( 'an unsaved widget is solid too', 'eexp-heading eexp-panel__title', Explainer_Content::title_classes( '' ) );
check( 'gradient', 'eexp-heading eexp-panel__title eexp-panel__title--gradient', Explainer_Content::title_classes( 'gradient' ) );
check(
	'reveal also takes the class the script watches for',
	'eexp-heading eexp-panel__title eexp-panel__title--reveal eexp-anim',
	Explainer_Content::title_classes( 'reveal' )
);

/* ------------------------------- Explainer_Content::heading_words --- */

$words = Explainer_Content::heading_words( 'How Lepido™ works' );

check( 'one span per word', 3, count( $words ) );
check( 'the first word', '<span>How</span>', $words[0] );
check( 'the trademark keeps its own element', '<span>Lepido<i class="eexp-tm">™</i></span>', $words[1] );
check( 'a registered sign too', array( '<span>Norrel<i class="eexp-tm">®</i></span>' ), Explainer_Content::heading_words( 'Norrel®' ) );
check( 'an empty heading makes no spans', array(), Explainer_Content::heading_words( '   ' ) );
check( 'runs of whitespace make no empty spans', 2, count( Explainer_Content::heading_words( "How    works" ) ) );
check(
	'markup in a heading is escaped, not run',
	array( '<span>&lt;script&gt;alert(1)&lt;/script&gt;</span>' ),
	Explainer_Content::heading_words( '<script>alert(1)</script>' )
);

/* ------------------------------- Explainer_Content::pill_classes --- */

check( 'the lit dot is the default and carries no modifier', 'eexp-loads', Explainer_Content::pill_classes( 'dot' ) );
check( 'filled', 'eexp-loads eexp-loads--solid', Explainer_Content::pill_classes( 'solid' ) );
check( 'glass', 'eexp-loads eexp-loads--glass', Explainer_Content::pill_classes( 'glass' ) );
check( 'plain', 'eexp-loads eexp-loads--plain', Explainer_Content::pill_classes( 'plain' ) );
check( 'an unsaved widget falls back to the default', 'eexp-loads', Explainer_Content::pill_classes( '' ) );
check( 'so does a style that no longer exists', 'eexp-loads', Explainer_Content::pill_classes( 'neon' ) );
check( 'and a non-string', 'eexp-loads', Explainer_Content::pill_classes( array( 'solid' ) ) );

/* ----------------------------------- Explainer_Content::mote_style --- */

check( 'no motes asked for, none drawn', 0, Explainer_Content::mote_count( 0 ) );
check( 'the default five', 5, Explainer_Content::mote_count( 5 ) );
check( 'a negative count is none', 0, Explainer_Content::mote_count( -3 ) );
check( 'the count is capped', 7, Explainer_Content::mote_count( 99 ) );
check( 'a non-number is none', 0, Explainer_Content::mote_count( array() ) );

check(
	'the first mote carries its whole character, not just a position',
	'top:26%;--eexp-mote-size:8px;--eexp-mote-dur:7.5s;--eexp-mote-peak:0.92;--eexp-mote-wander:14px;animation-delay:0s',
	Explainer_Content::mote_style( 0, 5 )
);

// Depth: no two neighbours share a size, a speed or a brightness, or the row
// reads as a conveyor belt rather than as air.
$sizes  = array();
$speeds = array();
$peaks  = array();

for ( $i = 0; $i < 7; $i++ ) {
	preg_match( '/--eexp-mote-size:([0-9.]+)px/', Explainer_Content::mote_style( $i, 7 ), $m );
	$sizes[] = $m[1];
	preg_match( '/--eexp-mote-dur:([0-9.]+)s/', Explainer_Content::mote_style( $i, 7 ), $m );
	$speeds[] = $m[1];
	preg_match( '/--eexp-mote-peak:([0-9.]+)/', Explainer_Content::mote_style( $i, 7 ), $m );
	$peaks[] = $m[1];
}

check( 'seven motes, seven sizes', 7, count( array_unique( $sizes ) ) );
check( 'seven speeds', 7, count( array_unique( $speeds ) ) );
check( 'seven brightnesses', 7, count( array_unique( $peaks ) ) );

// The delays are negative, which starts each mote partway across rather than
// leaving the plate empty until the first one arrives.
check(
	'the first starts at the edge',
	true,
	(bool) preg_match( '/animation-delay:0s$/', Explainer_Content::mote_style( 0, 5 ) )
);
check(
	'the rest start already in flight',
	true,
	(bool) preg_match( '/animation-delay:-[0-9.]+s$/', Explainer_Content::mote_style( 2, 5 ) )
);

// Deterministic: the same page must look the same on every load.
check(
	'the same index gives the same style twice',
	Explainer_Content::mote_style( 3, 5 ),
	Explainer_Content::mote_style( 3, 5 )
);

$styles = array();

for ( $i = 0; $i < 7; $i++ ) {
	$styles[] = Explainer_Content::mote_style( $i, 7 );
}

check( 'seven motes, seven different styles', 7, count( array_unique( $styles ) ) );

check(
	'an index past the end wraps its layer',
	'top:26%',
	substr( Explainer_Content::mote_style( 7, 7 ), 0, 7 )
);

/* ---------------------------- Explainer_Content::panel_sizes_attr --- */

check(
	'the sizes hint follows the slab',
	'(max-width: 767px) 92vw, (max-width: 1200px) 88vw, 44vw',
	Explainer_Content::panel_sizes_attr()
);

/* ------------------------------- Compare_Content::clamp_position --- */

check( 'the middle by default', 50.0, Compare_Content::clamp_position( null ) );
check( 'a slider array is read', 30.0, Compare_Content::clamp_position( array( 'size' => 30 ) ) );
check( 'an empty slider array falls back', 50.0, Compare_Content::clamp_position( array() ) );
check( 'a number passes through', 12.5, Compare_Content::clamp_position( 12.5 ) );
check( 'a numeric string passes through', 80.0, Compare_Content::clamp_position( '80' ) );
check( 'below zero is zero', 0.0, Compare_Content::clamp_position( -20 ) );
check( 'above a hundred is a hundred', 100.0, Compare_Content::clamp_position( 240 ) );
check( 'nonsense falls back to the middle', 50.0, Compare_Content::clamp_position( 'halfway' ) );

/* ----------------------------------- Compare_Content::clip_inset --- */

// The second picture is cut back to the divider: from the left when the
// divider runs up and down, from the top when it runs across.
check( 'side to side', 'inset(0 0 0 50%)', Compare_Content::clip_inset( 50, 'horizontal' ) );
check( 'up and down', 'inset(50% 0 0 0)', Compare_Content::clip_inset( 50, 'vertical' ) );
check( 'a fraction keeps its decimals', 'inset(0 0 0 33.33%)', Compare_Content::clip_inset( 33.333, 'horizontal' ) );
check( 'a whole number loses its zeros', 'inset(0 0 0 40%)', Compare_Content::clip_inset( 40.0, 'horizontal' ) );
check( 'fully closed', 'inset(0 0 0 0%)', Compare_Content::clip_inset( 0, 'horizontal' ) );
check( 'fully open', 'inset(0 0 0 100%)', Compare_Content::clip_inset( 100, 'horizontal' ) );

check(
	'the frame carries both the position and the clip',
	'--ecmp-pos:25%;--ecmp-n:25;--ecmp-clip:inset(0 0 0 25%)',
	Compare_Content::frame_style( 25, 'horizontal' )
);

/* --------------------------------- Compare_Content::root_classes --- */

check( 'plain', 'ecmp', Compare_Content::root_classes( 'horizontal', 'drag' ) );
check( 'vertical', 'ecmp ecmp--vertical', Compare_Content::root_classes( 'vertical', 'drag' ) );
check( 'hover', 'ecmp ecmp--hover', Compare_Content::root_classes( 'horizontal', 'hover' ) );
check( 'both', 'ecmp ecmp--vertical ecmp--hover', Compare_Content::root_classes( 'vertical', 'hover' ) );
check( 'an unknown direction is the usual one', 'ecmp', Compare_Content::root_classes( 'sideways', 'drag' ) );

/* -------------------------------- Compare_Content::slider_label --- */

check(
	'the control says what it swaps between',
	'Reveal Before or After',
	Compare_Content::slider_label( 'Before', 'After' )
);
check(
	'with a label missing it still says something',
	'Compare the two pictures',
	Compare_Content::slider_label( 'Before', '' )
);

/* ------------------------------------ Schematic_Content::columns --- */

/*
 * The column model is the whole diagram. Everything else -- the return path,
 * the monitoring bar, the arrow out to the targets -- is placed by naming
 * columns, so if this is wrong the drawing is wrong in a way no amount of CSS
 * can rescue.
 */

check(
	'two stages between a source and its targets take seven columns',
	7,
	Schematic_Content::total_columns( 2, true, true )
);
check(
	'without either end they take three',
	3,
	Schematic_Content::total_columns( 2, false, false )
);
check(
	'a source pushes the first stage to column three',
	3,
	Schematic_Content::stage_column( 1, true )
);
check(
	'and without one it starts at column one',
	1,
	Schematic_Content::stage_column( 1, false )
);
check(
	'stages sit two columns apart, with the connector between',
	5,
	Schematic_Content::stage_column( 2, true )
);
check(
	'the connector after a stage is the column following it',
	4,
	Schematic_Content::link_column( 1, true )
);
check(
	'the targets sit two past the last stage',
	7,
	Schematic_Content::outputs_column( 2, true )
);
check(
	'the track list names a floor for every node and lets the runs stretch',
	'minmax(110px, 0.85fr) 0.9fr minmax(150px, 1.05fr) 1.4fr minmax(150px, 1.05fr) 0.8fr minmax(130px, 0.9fr)',
	Schematic_Content::columns( 2, true, true )
);
check(
	'a single stage has no run between anything',
	'minmax(150px, 1.05fr)',
	Schematic_Content::columns( 1, false, false )
);
check(
	'more stages than the row can carry are dropped, not squeezed',
	Schematic_Content::MAX_STAGES,
	Schematic_Content::stage_count( array_fill( 0, 9, array() ) )
);

/* --------------------------------------- Schematic_Content::span --- */

check(
	'a band over two stages spans from the first to past the second',
	array( 3, 6 ),
	Schematic_Content::span( 1, 2, 2, true )
);
check(
	'the numbers typed in backwards still describe the same band',
	array( 3, 6 ),
	Schematic_Content::span( 2, 1, 2, true )
);
check(
	'a stage that is not there is pulled back to one that is',
	array( 3, 6 ),
	Schematic_Content::span( 1, 7, 2, true )
);
check(
	'a band over one stage still has width',
	array( 3, 4 ),
	Schematic_Content::span( 1, 1, 2, true )
);

/* ------------------------------ Schematic_Content::clamp_spread --- */

check( 'the run between stages has a default', 1.4, Schematic_Content::clamp_spread( null ) );
check( 'a slider value is read out of its array', 2.5, Schematic_Content::clamp_spread( array( 'size' => 2.5 ) ) );
check( 'a run too short to draw is opened up', 0.4, Schematic_Content::clamp_spread( 0.05 ) );
check( 'and one long enough to break the row is reined in', 4.0, Schematic_Content::clamp_spread( 99 ) );
check( 'nonsense lands on the default', 1.4, Schematic_Content::clamp_spread( 'wide' ) );

/* ----------------------------- Schematic_Content::clamp_percent --- */

check( 'the boundary defaults to the middle', 50.0, Schematic_Content::clamp_percent( 'x' ) );
check( 'and cannot be pushed off either edge', 100.0, Schematic_Content::clamp_percent( 140 ) );

/* --------------------------------------- Schematic_Content::number --- */

check( 'a width is written the way CSS reads it', '1.4', Schematic_Content::number( 1.4 ) );
check( 'with no trailing zeroes', '2', Schematic_Content::number( 2.0 ) );

/* ----------------------------------------- Schematic_Svg::sanitise --- */

/*
 * Printing a file into the page gives up the isolation an <img> provides, so
 * this is the thing replacing it. Every assertion here is a way that isolation
 * used to be doing the work.
 */

$dirty = '<?xml version="1.0"?><!-- a comment --><svg xmlns="http://www.w3.org/2000/svg" '
	. 'viewBox="0 0 10 10" width="10" height="10">'
	. '<script>alert(1)</script>'
	. '<foreignObject><body onload="alert(2)">hi</body></foreignObject>'
	. '<title>A drawing</title>'
	. '<path d="M0 0 L10 10" fill="#fff" stroke-width="2" font-family="Inter" onclick="alert(3)"/>'
	. '<a href="https://example.com/evil"><rect x="1" y="1" width="2" height="2"/></a>'
	. '<use href="#thing"/><use href="https://elsewhere/thing"/>'
	. '<rect style="fill:url(https://elsewhere/x)" x="0" y="0" width="1" height="1"/>'
	. '</svg>';

$clean = Schematic_Svg::sanitise( $dirty, 'efs__art' );

check( 'a script element does not survive', false, false !== strpos( $clean, '<script' ) );
check( 'nor does foreignObject, which can carry a whole document', false, false !== strpos( $clean, 'foreignObject' ) );
check( 'nor a handler attribute', false, false !== strpos( $clean, 'onclick' ) );
check( 'nor the one inside the element that was removed', false, false !== strpos( $clean, 'onload' ) );
check( 'nor a comment', false, false !== strpos( $clean, 'a comment' ) );
check( 'an element with no business drawing is dropped with its subtree', false, false !== strpos( $clean, '<a ' ) );
check( 'a reference inside the file is kept', true, false !== strpos( $clean, 'href="#thing"' ) );
check( 'a reference out of it is not', false, false !== strpos( $clean, 'elsewhere/thing' ) );
check( 'a style that fetches something is dropped', false, false !== strpos( $clean, 'url(' ) );

check( 'the drawing itself survives', true, false !== strpos( $clean, 'd="M0 0 L10 10"' ) );
check( 'so do its presentation attributes', true, false !== strpos( $clean, 'stroke-width="2"' ) );
check( 'and the typeface, which is the entire point of inlining', true, false !== strpos( $clean, 'font-family="Inter"' ) );
check( 'the title survives, because it is the accessible name', true, false !== strpos( $clean, '<title>A drawing</title>' ) );
check( 'the viewBox survives', true, false !== strpos( $clean, 'viewBox="0 0 10 10"' ) );
check( 'the class asked for is added', true, false !== strpos( $clean, 'efs__art' ) );

// width and height give an <img> its ratio; inlined they only fight the
// stylesheet for the size.
check( 'a fixed width is dropped', false, false !== strpos( $clean, 'width="10"' ) );
check( 'and a fixed height with it', false, false !== strpos( $clean, 'height="10"' ) );

check(
	'something that is not an SVG at all yields nothing',
	'',
	Schematic_Svg::sanitise( '<html><body>no</body></html>' )
);
check( 'and neither does a file that will not parse', '', Schematic_Svg::sanitise( '<svg><unclosed>' ) );
check( 'an empty string yields nothing', '', Schematic_Svg::sanitise( '' ) );
check( 'a path that is not a file yields nothing', '', Schematic_Svg::inline( '/no/such/file.svg' ) );

check( 'letter-spacing counts as a presentation attribute', true, Schematic_Svg::allowed_attribute( 'letter-spacing' ) );
check( 'text-anchor does too', true, Schematic_Svg::allowed_attribute( 'text-anchor' ) );
check( 'and formaction does not', false, Schematic_Svg::allowed_attribute( 'formaction' ) );

/* ----------------------------------------- Mega_Header_Widget markup --- */

/*
 * The shape of a panel, proven from the widget's own render().
 *
 * A panel is two sides: the list of links, and the picture with whatever the
 * panel says about itself underneath it. Which of the two it actually has
 * decides the layout, and the layout is a class the stylesheet keys off -- so
 * the class being right is the whole of the contract between the PHP and the
 * CSS, and it is not something reading either one on its own can confirm.
 */
foreach ( array( 'esc_html', 'esc_attr', 'esc_url' ) as $fn ) {
	if ( ! function_exists( $fn ) ) {
		eval( 'function ' . $fn . '( $v ) { return htmlspecialchars( (string) $v, ENT_QUOTES, "UTF-8" ); }' ); // phpcs:ignore
	}
}

if ( ! function_exists( 'esc_attr__' ) ) {
	/**
	 * @param string $text   Text.
	 * @param string $domain Domain.
	 * @return string
	 */
	function esc_attr__( $text, $domain = 'default' ) { // phpcs:ignore
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

/**
 * The widget with a settings array pushed into it.
 *
 * render() is protected and reads its settings through Elementor; a subclass
 * is the whole of what it takes to call it without either.
 */
class Header_Render_Probe extends \ErudaToolkit\Modules\Header\Widgets\Mega_Header_Widget {

	/**
	 * @var array
	 */
	public $feed = array();

	/**
	 * @return array
	 */
	public function get_settings_for_display() {
		return $this->feed;
	}

	/**
	 * @param array $settings Settings to render with.
	 * @return string
	 */
	public function markup( $settings ) {
		$this->feed = $settings;

		ob_start();
		( new ReflectionMethod( $this, 'render' ) )->invoke( $this );

		return (string) ob_get_clean();
	}
}

/**
 * One menu item, with whatever panel parts are asked for.
 *
 * @param array $parts Panel parts to include.
 * @return string
 */
function header_panel_markup( $parts ) {
	$probe = new Header_Render_Probe();

	$item = array(
		'label'     => 'Systems',
		'has_panel' => 'yes',
	);

	if ( ! empty( $parts['links'] ) ) {
		$item['panel_links'] = "How it works | /how\nSpecifications | /spec";
	}

	if ( ! empty( $parts['image'] ) ) {
		$item['panel_image'] = array( 'url' => 'https://example.test/p.jpg' );
	}

	if ( ! empty( $parts['blurb'] ) ) {
		$item['panel_blurb'] = 'What it does.';
	}

	return $probe->markup( array( 'items' => array( $item ) ) );
}

// The narrow stylesheet is generated, so it must never drift from its source.
require_once dirname( __DIR__ ) . '/bin/build-header-css.php';
$ehdr_css = dirname( __DIR__ ) . '/modules/header/assets/css/';
check( 'the narrow header stylesheet is up to date (run bin/build-header-css.php)', true,
	eruda_narrow_header_css( (string) file_get_contents( $ehdr_css . 'mega-header.css' ) ) === (string) file_get_contents( $ehdr_css . 'mega-header-narrow.css' ) );
$ehdr_item = array( array( 'label' => 'About' ) );
check( 'the drawer breakpoint is left alone by default', false, (bool) strpos( ( new Header_Render_Probe() )->markup( array( 'items' => $ehdr_item ) ), 'data-ehdr-drawer-at' ) );
check( 'and written when the menu is kept on small laptops', true, (bool) strpos( ( new Header_Render_Probe() )->markup( array( 'items' => $ehdr_item, 'drawer_at' => '1049' ) ), 'data-ehdr-drawer-at="1049"' ) );

$both  = header_panel_markup( array( 'links' => true, 'image' => true, 'blurb' => true ) );
$only  = header_panel_markup( array( 'links' => true ) );
$noimg = header_panel_markup( array( 'links' => true, 'blurb' => true ) );

check( 'a panel with both sides is not marked solo', false, (bool) strpos( $both, 'ehdr__panel-inner--solo' ) );

/*
 * And the pictures a link swaps in.
 *
 * The layer's number and the link's have to be the same number, and nothing
 * either file says on its own can promise that: the slots are numbered one to
 * ten in the panel, the links are numbered by where they end up in the list,
 * and a link with no picture between two that have one is exactly where those
 * two ways of counting come apart.
 */
$swap_probe = new Header_Render_Probe();
$swapped    = $swap_probe->markup(
	array(
		'items' => array(
			array(
				'label'       => 'Services',
				'has_panel'   => 'yes',
				'panel_image' => array( 'url' => 'https://example.test/rest.jpg' ),
			)
			+ header_slot( 1, 'First', '/one' )
			+ array( 'panel_link_1_image' => array( 'url' => 'https://example.test/one.jpg' ) )
			+ header_slot( 2, 'Second', '/two' )
			+ header_slot( 3, 'Third', '/three' )
			+ array( 'panel_link_3_image' => array( 'url' => 'https://example.test/three.jpg' ) ),
		),
	)
);

check( 'a panel with a hover picture says so on its figure', 1, preg_match( '/<figure class="ehdr__figure ehdr__figure--swap">/', $swapped ) );
check( 'the resting picture is the panel\'s own', 1, preg_match( '/data-ehdr-rest src="https:\/\/example\.test\/rest\.jpg"/', $swapped ) );
check( 'a layer is added for each link that carries one', 2, preg_match_all( '/class="ehdr__figure-img" data-ehdr-i=/', $swapped ) );
check( 'the layers are not fetched by the markup', 0, preg_match( '/data-ehdr-i="\d+" src=/', $swapped ) );
check( 'they carry their source for the script instead', 1, preg_match( '/data-ehdr-i="1" data-ehdr-src="https:\/\/example\.test\/one\.jpg"/', $swapped ) );

// The third link, not the second: the second has no picture, and a layer
// numbered by slot while its link is numbered by position would put the third
// link's picture behind the second link.
check( 'the third link owns the third layer', 1, preg_match( '/data-ehdr-swap="3"[^>]*>(?:(?!<\/a>).)*Third/s', $swapped ) );
check( 'and the second link owns none', 0, preg_match( '/data-ehdr-swap="2"/', $swapped ) );
check( 'so exactly two links claim a layer', 2, preg_match_all( '/data-ehdr-swap="/', $swapped ) );
check( 'and every layer has a link that claims it', true, 1 === preg_match( '/data-ehdr-i="1"/', $swapped ) && 1 === preg_match( '/data-ehdr-swap="1"/', $swapped ) && 1 === preg_match( '/data-ehdr-i="3"/', $swapped ) && 1 === preg_match( '/data-ehdr-swap="3"/', $swapped ) );

// A panel whose only pictures are on its links still gets a side to show them
// in, resting on the first of them.
$rest_from_link = $swap_probe->markup(
	array(
		'items' => array(
			array(
				'label'     => 'Services',
				'has_panel' => 'yes',
			)
			+ header_slot( 1, 'First', '/one' )
			+ array( 'panel_link_1_image' => array( 'url' => 'https://example.test/one.jpg' ) ),
		),
	)
);

check( 'a panel with no picture of its own rests on the first link\'s', 1, preg_match( '/data-ehdr-rest src="https:\/\/example\.test\/one\.jpg"/', $rest_from_link ) );
check( 'and that earns it an aside', false, (bool) strpos( $rest_from_link, 'ehdr__panel-inner--solo' ) );

// Nothing swapping, nothing added: this is what every saved header renders.
check( 'a panel with no hover pictures is not marked as swapping', false, (bool) strpos( $both, 'ehdr__figure--swap' ) );
check( 'and no link claims a layer', 0, preg_match( '/data-ehdr-swap/', $both ) );
check( 'and not marked as a short dropdown either', false, (bool) strpos( $both, 'ehdr__item--drop' ) );

// The picture and the caption are one column, so they have to be one element.
check( 'the picture and the blurb are in the same side', 1, preg_match(
	'/<div class="ehdr__panel-aside">.*?<figure class="ehdr__figure">.*?<\/figure>.*?<p class="ehdr__blurb">.*?<\/p>.*?<\/div>/s',
	$both
) );

check( 'the picture comes before the words under it', true,
	strpos( $both, 'ehdr__figure' ) < strpos( $both, 'ehdr__blurb' ) );

check( 'a links-only panel is one column', true, (bool) strpos( $only, 'ehdr__panel-inner--solo' ) );
check( 'and its item is a short dropdown', true, (bool) strpos( $only, 'ehdr__item--drop' ) );
check( 'with no empty second side left behind', false, (bool) strpos( $only, 'ehdr__panel-aside' ) );

// A blurb with no picture is still a second side; it is only the drop-down
// form that needs the item to have nothing but links.
check( 'a blurb without a picture still makes two sides', false, (bool) strpos( $noimg, 'ehdr__panel-inner--solo' ) );
check( 'and that is not a short dropdown', false, (bool) strpos( $noimg, 'ehdr__item--drop' ) );

/*
 * The drawer's chevron, which is why the label above it can be a link.
 *
 * On a phone the trigger used to be a toggle both ways -- one tap opened the
 * panel, the next closed it -- so the page the word names could not be reached
 * from the menu at all. The button carries a second copy of the caret because
 * the one in the link belongs to the desktop, where it is part of the label
 * and takes the underline with it; exactly one of the two is ever displayed.
 */
check( 'an item with a panel gets a chevron button', 1, substr_count( $both, 'ehdr__toggle' ) );
check( 'it is a button rather than a link', 1, preg_match( '/<button class="ehdr__toggle" type="button"/', $both ) );
check( 'it starts closed', 1, preg_match( '/class="ehdr__toggle"[^>]*aria-expanded="false"/', $both ) );
check( 'it says which menu it opens', 1, preg_match( '/aria-label="Open the Systems menu"/', $both ) );
check( 'and it sits outside the link, not inside it', 1, preg_match( '/<\/a>\s*(?:<\?php.*?\?>\s*)?.*?<button class="ehdr__toggle"/s', $both ) );

// Two carets in the markup, one per breakpoint -- never two on one row.
check( 'the caret is in both the link and the button', 2, substr_count( $both, 'ehdr__caret' ) );

// An item with no panel has nothing to open, so it gets no chevron.
$plain = ( new Header_Render_Probe() )->markup( array(
	'items' => array( array( 'label' => 'News' ) ),
) );
check( 'an item without a panel gets no chevron', false, (bool) strpos( $plain, 'ehdr__toggle' ) );
check( 'and no caret either', false, (bool) strpos( $plain, 'ehdr__caret' ) );

// An eyebrow on its own used to be dropped: the emptiness test named the
// blurb and the picture and forgot it, so a panel carrying only a heading
// rendered a caret over nothing.
$eyebrow = ( new Header_Render_Probe() )->markup( array(
	'items' => array( array( 'label' => 'Systems', 'has_panel' => 'yes', 'panel_eyebrow' => 'What we do' ) ),
) );
check( 'a panel with only an eyebrow still opens', true, (bool) strpos( $eyebrow, 'ehdr__panel' ) );

/* ------------------------------------------------- Table_Content --- */

/*
 * How wide the table is, and how a row is fitted to it.
 *
 * Elementor never forgets a repeater field. A row saved while the table was
 * three columns wide still carries its third cell after the third heading has
 * been cleared, so "how many columns" and "which cells" have to be decided
 * from the headings rather than from whatever the rows happen to hold -- or
 * the ghost cell comes back as an extra column in the markup.
 */
require_once dirname( __DIR__ ) . '/modules/table/class-table-content.php';

use ErudaToolkit\Modules\Table\Table_Content;

$three = array( 'head_1' => 'Measured', 'head_2' => 'What it tells you', 'head_3' => 'Source of the value' );
$two   = array( 'head_1' => 'Measured', 'head_2' => 'What it tells you', 'head_3' => '' );

check( 'three headings is a three-column table', 3, Table_Content::column_count( $three ) );
check( 'clearing the last heading makes it two', 2, Table_Content::column_count( $two ) );
check( 'whitespace in a heading is not a heading', 2, Table_Content::column_count(
	array( 'head_1' => 'A', 'head_2' => 'B', 'head_3' => "  \n\t " )
) );

// A gap in the middle is somebody's unfinished work, not a two-column table.
// Closing it would shift their third column under the second heading.
check( 'an empty middle heading still leaves three columns', 3, Table_Content::column_count(
	array( 'head_1' => 'A', 'head_2' => '', 'head_3' => 'C' )
) );
check( 'and the empty one is kept in place', array( 'A', '', 'C' ), Table_Content::headings(
	array( 'head_1' => 'A', 'head_2' => '', 'head_3' => 'C' )
) );

// With the header row off there are no headings to count, so the widest row
// decides instead. A table is never narrower than one column.
check( 'with no headings the widest row sets the width', 3, Table_Content::column_count(
	array( 'rows' => array(
		array( 'cell_1' => 'one' ),
		array( 'cell_1' => 'a', 'cell_2' => 'b', 'cell_3' => 'c' ),
	) )
) );
check( 'an empty table is still one column wide', 1, Table_Content::column_count( array() ) );

// The ghost cell.
check( 'a row is cut to the table it is in', array( 'a', 'b' ), Table_Content::cells(
	array( 'cell_1' => 'a', 'cell_2' => 'b', 'cell_3' => 'left over' ), 2
) );
check( 'and padded out when the table is wider than the row', array( 'a', '', '' ), Table_Content::cells(
	array( 'cell_1' => 'a' ), 3
) );
check( 'a row asked for no width trims its own blanks', array( 'a' ), Table_Content::cells(
	array( 'cell_1' => 'a', 'cell_2' => '', 'cell_3' => '' )
) );
check( 'a count past the maximum is held at it', 3, count( Table_Content::cells( array(), 9 ) ) );

// A row added and then left alone should not draw a blank stripe.
check( 'an empty row is not a row', false, Table_Content::row_has_content( array( 'cell_1' => '', 'cell_2' => '  ' ) ) );
check( 'a row with anything in it is', true, Table_Content::row_has_content( array( 'cell_1' => '', 'cell_3' => 'x' ) ) );
check( 'and the empty ones are dropped before rendering', 1, count( Table_Content::visible_rows(
	array( 'rows' => array( array( 'cell_1' => 'keep' ), array( 'cell_1' => '', 'cell_2' => '' ) ) )
) ) );

// The label a folded cell carries. Out of range is empty rather than a notice.
check( 'a cell takes its label from its column', 'Source of the value', Table_Content::cell_label( array( 'A', 'B', 'Source of the value' ), 2 ) );
check( 'a column with no heading has no label', '', Table_Content::cell_label( array( 'A' ), 2 ) );
check( 'and neither does a heading that is not a string', '', Table_Content::cell_label( array( array() ), 0 ) );

// The template: typed wins, otherwise the shape follows the column count.
check( 'a typed column setting is used as written', '2fr 1fr', Table_Content::template( array( 'columns' => '2fr 1fr' ), 3 ) );
check( 'two columns get an even default', 'minmax(0, 1fr) minmax(0, 1fr)', Table_Content::template( array(), 2 ) );
check( 'three do not', true, false !== strpos( Table_Content::template( array(), 3 ), '0.8fr' ) );

/* --------------------------------------------- Data_Table_Widget markup --- */

/*
 * A real table, and the attributes that make it one.
 *
 * The layout is a grid, which is exactly the arrangement that tempts you to
 * build it out of divs. What a <table> buys is the association: a screen
 * reader says "Source of the value, Field sensors" only because the th and
 * the td are joined by the markup, and someone copying it into a spreadsheet
 * gets columns rather than one run of text. None of that survives divs, and
 * none of it is visible in a screenshot -- so it is checked here.
 */
require_once dirname( __DIR__ ) . '/modules/table/widgets/class-data-table-widget.php';

/**
 * The widget with a settings array pushed into it.
 */
class Table_Render_Probe extends \ErudaToolkit\Modules\Table\Widgets\Data_Table_Widget {

	/**
	 * @var array
	 */
	public $feed = array();

	/**
	 * @return array
	 */
	public function get_settings_for_display() {
		return $this->feed;
	}

	/**
	 * @param array $settings Settings to render with.
	 * @return string
	 */
	public function markup( $settings ) {
		$this->feed = $settings;

		ob_start();
		( new ReflectionMethod( $this, 'render' ) )->invoke( $this );

		return (string) ob_get_clean();
	}
}

/**
 * Repeater rows from a plain list.
 *
 * @param array $rows Rows.
 * @return array
 */
function table_rows( $rows ) {
	$out = array();

	foreach ( $rows as $row ) {
		$out[] = array(
			'cell_1' => isset( $row[0] ) ? $row[0] : '',
			'cell_2' => isset( $row[1] ) ? $row[1] : '',
			'cell_3' => isset( $row[2] ) ? $row[2] : '',
		);
	}

	return $out;
}

$tbl   = new Table_Render_Probe();
$three = $tbl->markup( array(
	'head_1'    => 'Measured',
	'head_2'    => 'What it tells you',
	'head_3'    => 'Source of the value',
	'show_head' => 'yes',
	'band'      => 'yes',
	'rows'      => table_rows( array( array( 'Fluid flow', 'Circulation against the design case', 'Field sensors' ) ) ),
) );

check( 'the table is a table', 1, preg_match( '/<table class="etbl__table">/', $three ) );
check( 'with a real header row', 1, preg_match( '/<thead>.*<tr class="etbl__tr etbl__tr--head">/s', $three ) );
check( 'and column headers that say they are columns', 3, substr_count( $three, 'scope="col"' ) );
check( 'the rows are in a tbody', 1, preg_match( '/<tbody>.*<tr class="etbl__tr">/s', $three ) );
check( 'three headings give three cells', 3, substr_count( $three, '<td class="etbl__td"' ) );
check( 'the column count is on the wrapper', 1, preg_match( '/class="etbl etbl--cols-3/', $three ) );
check( 'banding is a class, not a style', 1, preg_match( '/class="[^"]*etbl--banded/', $three ) );

// Each cell carries its heading, for the phone layout to draw. Written once
// into the markup rather than repeated as visible text, so a desktop screen
// reader is not read every heading twice.
check( 'every cell carries its own heading', 1, preg_match(
	'/<td class="etbl__td" data-etbl-label="Source of the value">Field sensors<\/td>/', $three ) );

// The ghost cell: a row saved three columns wide, in a table now two wide.
$ghost = $tbl->markup( array(
	'head_1'    => 'Measured',
	'head_2'    => 'What it tells you',
	'head_3'    => '',
	'show_head' => 'yes',
	'rows'      => table_rows( array( array( 'Fluid flow', 'Circulation', 'Field sensors' ) ) ),
) );

check( 'clearing the last heading gives a two-column table', 1, preg_match( '/etbl--cols-2/', $ghost ) );
check( 'and the orphaned third cell is not rendered', 2, substr_count( $ghost, '<td class="etbl__td"' ) );
check( 'nor is its content', false, (bool) strpos( $ghost, 'Field sensors' ) );

// No header row: the thead goes, and with it the labels, because there is
// nothing left to label the folded cells with.
$bare = $tbl->markup( array(
	'head_1'    => 'Measured',
	'head_2'    => 'What it tells you',
	'show_head' => '',
	'rows'      => table_rows( array( array( 'Fluid flow', 'Circulation' ) ) ),
) );

check( 'the header row can be switched off', false, (bool) strpos( $bare, '<thead>' ) );
check( 'but the cells keep their labels for the phone', true, (bool) strpos( $bare, 'data-etbl-label="Measured"' ) );

// A caption is the one piece of text that tells a screen reader what it is
// about to read before it starts reading cells.
$cap = $tbl->markup( array(
	'head_1'  => 'Stage',
	'caption' => 'Commissioning runs in four stages.',
	'rows'    => table_rows( array( array( 'Survey' ) ) ),
) );
check( 'a caption is a real caption element', 1, preg_match( '/<caption class="etbl__caption">Commissioning runs in four stages\.<\/caption>/', $cap ) );
check( 'and there is none when nobody wrote one', false, (bool) strpos( $three, '<caption' ) );

// Nothing at all should render nothing at all, not an empty shell.
check( 'a table with no rows renders nothing', '', $tbl->markup( array( 'head_1' => 'Measured', 'rows' => array() ) ) );
check( 'and neither do rows with nothing in them', '', $tbl->markup( array(
	'head_1' => 'Measured',
	'rows'   => table_rows( array( array( '', '', '' ), array( '  ', '' ) ) ),
) ) );

// The column template is written inline because it depends on a count made at
// render time, which is after Elementor's selectors have already run.
check( 'the column template is written onto the wrapper', 1, preg_match( '/--etbl-cols-default: minmax\(0, 1\.05fr\)/', $three ) );
check( 'and a two-column table gets an even one', 1, preg_match( '/--etbl-cols-default: minmax\(0, 1fr\) minmax\(0, 1fr\);/', $ghost ) );

// Escaping. A table is the one widget people paste supplier data into.
$nasty = $tbl->markup( array(
	'head_1'    => '<script>alert(1)</script>',
	'head_2'    => 'Reading',
	'show_head' => 'yes',
	'rows'      => table_rows( array( array( 'Fluid " flow', 'A & B' ) ) ),
) );
check( 'a heading cannot carry markup', false, (bool) strpos( $nasty, '<script>' ) );
check( 'a quote in a cell cannot break out of its label', false, (bool) strpos( $nasty, 'label="Fluid " flow"' ) );
check( 'and an ampersand survives as an ampersand', true, (bool) strpos( $nasty, 'A &amp; B' ) );

/* ------------------------------------------------- Steps_Content --- */

/*
 * The figure table, and the two things about it that are easy to get wrong.
 *
 * Every figure spends the accent exactly once. An accent on three elements out
 * of five is not an accent, it is a second body colour -- and the first draft
 * of the converge figure filled a 104px plane with it and stopped being about
 * the choice it was drawn to show.
 *
 * And every part's coordinates are numbers in the table rather than something
 * worked out from an index in CSS, because calc() has no modulo operator: the
 * first version's `var(--i) % 2` was invalid, every declaration carrying it
 * was dropped, and five sensors rendered stacked on one spot looking like one.
 */
require_once dirname( __DIR__ ) . '/modules/steps/class-steps-content.php';

use ErudaToolkit\Modules\Steps\Steps_Content;

$figures = Steps_Content::figures();

check( 'five illustrations ship', 5, count( $figures ) );

foreach ( $figures as $id => $figure ) {
	$keys = 0;

	foreach ( $figure['parts'] as $part ) {
		if ( ! empty( $part['key'] ) ) {
			$keys++;
		}
	}

	check( 'the ' . $id . ' figure spends the accent exactly once', 1, $keys );
	check( 'and it is made of something', true, count( $figure['parts'] ) > 0 );
}

// A preset id that no longer exists should leave a drawing in place rather
// than a hole in the page.
check( 'an unknown figure falls back rather than vanishing', true, is_array( Steps_Content::figure( 'nope' ) ) );
check( 'and a step asking for one gets a real id', true,
	in_array( Steps_Content::figure_id( array( 'figure' => 'nope' ) ), Steps_Content::figure_ids(), true ) );
check( 'a step asking for a real one keeps it', 'datum', Steps_Content::figure_id( array( 'figure' => 'datum' ) ) );

// Numbering: typed wins, otherwise it counts, padded to two digits so 01 and
// 10 are the same width in a column.
check( 'steps count from one', '01', Steps_Content::number( array(), 0 ) );
check( 'and pad to two digits', '09', Steps_Content::number( array(), 8 ) );
check( 'but stop padding past nine', '10', Steps_Content::number( array(), 9 ) );
check( 'a typed number wins', 'A', Steps_Content::number( array( 'number' => 'A' ), 3 ) );
check( 'and whitespace is not a typed number', '04', Steps_Content::number( array( 'number' => '  ' ), 3 ) );

// A step added and then left empty should not draw a row with a figure in it.
check( 'an empty step is not a step', false, Steps_Content::step_has_content( array( 'title' => '', 'body' => '  ' ) ) );
check( 'a step with only a heading is', true, Steps_Content::step_has_content( array( 'title' => 'Agree the method' ) ) );
check( 'and the empty ones are dropped before rendering', 1, count( Steps_Content::visible_steps(
	array( 'steps' => array( array( 'title' => 'Keep' ), array( 'title' => '', 'body' => '' ) ) )
) ) );

// Custom properties reach CSS through a style attribute, which is one of the
// few places a settings string could otherwise arrive unexamined.
check( 'a part writes its coordinates as custom properties', '--i:0;--x:-64;--y:-30;--z:14',
	Steps_Content::part_style( array( 'vars' => array( 'i' => 0, 'x' => -64, 'y' => -30, 'z' => 14 ) ) ) );
check( 'a part with no coordinates writes no style', '', Steps_Content::part_style( array( 'class' => 'estp__plane' ) ) );
check( 'anything that is not a number is dropped', '--i:1',
	Steps_Content::part_style( array( 'vars' => array( 'i' => 1, 'x' => '12px; color:red' ) ) ) );
// The name is stripped of everything but letters rather than truncated at the
// first bad character, so `x:red;--y` comes out as the harmless `--xredy`.
// What matters is that no punctuation survives: without a colon or a semicolon
// there is nothing to close the property with and nothing to open another.
$hostile = Steps_Content::part_style( array( 'vars' => array( 'x:red;--y' => 5 ) ) );
check( 'a property name cannot carry punctuation out', '--xredy:5', $hostile );
check( 'so it cannot close its own declaration', 1, substr_count( $hostile, ':' ) );
check( 'nor start another', 0, substr_count( $hostile, ';' ) );

check( 'a key part says so in its class', 'estp__part estp__node estp__part--key',
	Steps_Content::part_class( array( 'class' => 'estp__node', 'key' => true ) ) );
check( 'and an ordinary one does not', 'estp__part',
	Steps_Content::part_class( array() ) );

/* ------------------------------------------------------------ Fields --- */

$decl = array(
	array( 'id' => 'color',  'type' => 'color',    'default' => '#111111' ),
	array( 'id' => 'count',  'type' => 'number',   'default' => 6, 'min' => 1, 'max' => 12, 'step' => 1 ),
	array( 'id' => 'speed',  'type' => 'number',   'default' => 0.18, 'min' => 0.05, 'max' => 1.5, 'step' => 0.01 ),
	array( 'id' => 'on',     'type' => 'checkbox', 'default' => true ),
	array( 'id' => 'image',  'type' => 'media',    'default' => 0 ),
);

check( 'a six-digit colour survives', '#0042ff', Fields::color( '#0042FF' ) );
check( 'shorthand is expanded', '#00ff00', Fields::color( '#0f0' ) );
check( 'surrounding space is ignored', '#112233', Fields::color( '  #112233 ' ) );
check( 'a named colour is refused', null, Fields::color( 'red' ) );
check( 'a function is refused', null, Fields::color( 'rgb(0,0,0)' ) );
check( 'a four-digit value is refused', null, Fields::color( '#0042' ) );
check( 'a non-string is refused', null, Fields::color( array( '#fff' ) ) );

// The colour is printed into a style attribute, so anything that could close
// it has to be turned away rather than escaped and hoped about.
check( 'a value that would close the attribute is refused', null, Fields::color( '#fff;x:y' ) );
check( 'so is one carrying a quote', null, Fields::color( '#fff"' ) );

check( 'an unusable colour falls back to the default',
	'#111111', Fields::values( $decl, array( 'color' => 'nonsense' ) )['color'] );
check( 'a usable one is kept',
	'#0042ff', Fields::values( $decl, array( 'color' => '#0042ff' ) )['color'] );
check( 'a missing value falls back',
	'#111111', Fields::values( $decl, array() )['color'] );
check( 'a corrupt option falls back throughout',
	array( 'color' => '#111111', 'count' => 6, 'speed' => 0.18, 'on' => true, 'image' => 0 ),
	Fields::values( $decl, 'not an array' ) );

check( 'a number above its range is clamped', 12, Fields::values( $decl, array( 'count' => 99 ) )['count'] );
check( 'a number below its range is clamped', 1, Fields::values( $decl, array( 'count' => -4 ) )['count'] );
check( 'a whole-stepped number comes back an int', 7, Fields::values( $decl, array( 'count' => '7' ) )['count'] );
check( 'and rounds rather than truncating', 8, Fields::values( $decl, array( 'count' => 7.6 ) )['count'] );
check( 'a fractional-stepped number stays a float', 0.42, Fields::values( $decl, array( 'speed' => '0.42' ) )['speed'] );
check( 'a non-numeric number falls back', 6, Fields::values( $decl, array( 'count' => 'six' ) )['count'] );
check( 'a boolean is not a number', 6, Fields::values( $decl, array( 'count' => true ) )['count'] );

check( 'a stored falsey checkbox is false', false, Fields::values( $decl, array( 'on' => '0' ) )['on'] );
check( 'a stored truthy checkbox is true', true, Fields::values( $decl, array( 'on' => '1' ) )['on'] );

// Unchecked boxes never reach the POST body, so sanitising has to rebuild the
// set from the declarations the way the module switches already do.
check( 'an absent checkbox sanitises to false', false, Fields::sanitize( $decl, array() )['on'] );
check( 'a present checkbox sanitises to true', true, Fields::sanitize( $decl, array( 'on' => '1' ) )['on'] );
check( 'an absent number sanitises to its default', 6, Fields::sanitize( $decl, array() )['count'] );
check( 'an undeclared key is dropped', false,
	array_key_exists( 'sneaky', Fields::sanitize( $decl, array( 'sneaky' => 'x' ) ) ) );
check( 'a non-array submission yields defaults',
	array( 'color' => '#111111', 'count' => 6, 'speed' => 0.18, 'on' => false, 'image' => 0 ),
	Fields::sanitize( $decl, 'nonsense' ) );

// A media field is an attachment id. Zero means nothing chosen, which is a
// state somebody can deliberately return to, so it is the floor and not an
// error.
check( 'an attachment id survives', 42, Fields::values( $decl, array( 'image' => '42' ) )['image'] );
check( 'nothing chosen is zero', 0, Fields::values( $decl, array( 'image' => 0 ) )['image'] );
check( 'a negative id is floored', 0, Fields::values( $decl, array( 'image' => -8 ) )['image'] );
check( 'a non-numeric id falls back', 0, Fields::values( $decl, array( 'image' => 'cat.png' ) )['image'] );
check( 'a boolean is not an id', 0, Fields::values( $decl, array( 'image' => true ) )['image'] );
check( 'an array is not an id', 0, Fields::values( $decl, array( 'image' => array( 3 ) ) )['image'] );
check( 'an absent media field sanitises to its default', 0, Fields::sanitize( $decl, array() )['image'] );
check( 'a media field is a known type', 1, count( Fields::valid( array( array( 'id' => 'a', 'type' => 'media', 'default' => 0 ) ) ) ) );

check( 'a declaration with no id is dropped', array(), Fields::valid( array( array( 'type' => 'color', 'default' => '#fff' ) ) ) );
check( 'a declaration with no default is dropped', array(), Fields::valid( array( array( 'id' => 'a', 'type' => 'color' ) ) ) );
check( 'a declaration with an unknown type is dropped', array(), Fields::valid( array( array( 'id' => 'a', 'type' => 'wysiwyg', 'default' => '' ) ) ) );
check( 'a non-array declaration is dropped', array(), Fields::valid( array( 'nope' ) ) );
check( 'non-array declarations yield nothing', array(), Fields::valid( 'nope' ) );

// One malformed field must not cost a module its other fields.
check( 'a good declaration beside a bad one survives', 1,
	count( Fields::valid( array( array( 'id' => 'a', 'type' => 'color', 'default' => '#fff' ), array( 'id' => 'b' ) ) ) ) );

/* --------------------------------------------- Transitions_Fields --- */

$opts = Transitions_Fields::options( array() );

check( 'the curtain defaults to near-black', '#111111', $opts['color'] );
check( 'six columns by default', 6, $opts['columns'] );
check( 'a phone gets four', 4, $opts['mobileColumns'] );
check( 'the preloader is on by default', true, $opts['preloader'] );
check( 'the percentage is on by default', true, $opts['percentage'] );

// The sweep is what the last column finishes at, and it is what the fallback
// timer is sized from. Six columns, 0.18s each, 0.05s apart.
check( 'the sweep spans every column', 0.43, round( $opts['sweep'], 5 ) );

$kit = Transitions_Fields::options( array(), '#c46a2d' );
check( 'a kit colour is adopted when nothing is stored', '#c46a2d', $kit['color'] );
check( 'a stored colour beats the kit', '#0042ff', Transitions_Fields::options( array( 'color' => '#0042ff' ), '#c46a2d' )['color'] );
check( 'an unusable kit colour falls back', '#111111', Transitions_Fields::options( array(), 'chartreuse' )['color'] );

check( 'fewer columns than the phone cap means the phone shows fewer', 2,
	Transitions_Fields::options( array( 'columns' => 2 ) )['mobileColumns'] );

// A maximum under the minimum is contradictory. The maximum is the promise
// that matters to a visitor, so it wins.
$inverted = Transitions_Fields::options( array( 'minimum' => 4000, 'maximum' => 1000 ) );
check( 'an inverted pair collapses onto the maximum', 1000, $inverted['minimum'] );
check( 'and the maximum is untouched', 1000, $inverted['maximum'] );

check( 'a stored zero stagger is honoured', 0.0, Transitions_Fields::options( array( 'stagger' => 0 ) )['stagger'] );
check( 'and makes every column move together', 0.18, round( Transitions_Fields::options( array( 'stagger' => 0 ) )['sweep'], 5 ) );

check( 'every declared field has a value', true,
	count( array_diff(
		array( 'color', 'columns', 'travel', 'stagger', 'preloader', 'logo', 'logo_scale', 'minimum', 'maximum', 'percentage' ),
		array_keys( $opts )
	) ) === 0 );

// No logo chosen is the normal state: the module falls back to the site logo,
// so zero has to survive rather than being treated as unset.
check( 'no preloader logo is chosen by default', 0, $opts['logo'] );

// The logo is sized against the bar, as a percentage somebody types.
check( 'the logo is 70% of the bar by default', 70, $opts['logo_scale'] );
check( 'a wider setting is kept', 120, Transitions_Fields::options( array( 'logo_scale' => 120 ) )['logo_scale'] );
check( 'an absurd one is clamped down', 300, Transitions_Fields::options( array( 'logo_scale' => 5000 ) )['logo_scale'] );
check( 'and a vanishing one is clamped up', 10, Transitions_Fields::options( array( 'logo_scale' => 0 ) )['logo_scale'] );
check( 'a whole-stepped percentage stays an int', 65, Transitions_Fields::options( array( 'logo_scale' => '65' ) )['logo_scale'] );
check( 'a chosen one is kept', 91, Transitions_Fields::options( array( 'logo' => '91' ) )['logo'] );

/* ------------------------------------------- Industry_Content --- */

// A half-filled repeater row is not content. Without a name it cannot be
// chosen from the list; without a heading it has nothing to say once chosen.
check( 'a complete item is kept', 1, count( Industry_Content::usable( array(
	array( 'name' => 'Foundries', 'heading' => 'Furnace heat back into the process' ),
) ) ) );
check( 'a nameless item is dropped', 0, count( Industry_Content::usable( array(
	array( 'name' => '', 'heading' => 'Something' ),
) ) ) );
check( 'a headingless item is dropped', 0, count( Industry_Content::usable( array(
	array( 'name' => 'Foundries', 'heading' => '   ' ),
) ) ) );
check( 'a missing key counts as empty', 0, count( Industry_Content::usable( array( array( 'name' => 'Foundries' ) ) ) ) );
check( 'a non-array row is dropped', 0, count( Industry_Content::usable( array( 'nope' ) ) ) );
check( 'a non-array argument yields nothing', array(), Industry_Content::usable( 'nonsense' ) );

$many = array();
for ( $i = 0; $i < 30; $i++ ) {
	$many[] = array( 'name' => 'N' . $i, 'heading' => 'H' . $i );
}
check( 'the list is capped', Industry_Content::MAX_ITEMS, count( Industry_Content::usable( $many ) ) );

// The section is one viewport for the pinned panel plus a stretch per item.
check( 'six items at the default pace', 610, Industry_Content::height( 6 ) );
check( 'a faster pace is shorter', 460, Industry_Content::height( 6, 0.6 ) );
check( 'an absurd pace is clamped', 1000, Industry_Content::height( 6, 9 ) );
check( 'and a vanishing one too', 400, Industry_Content::height( 6, 0.01 ) );

// One item has nothing to scroll between, so it is just the panel. A section
// taller than the viewport with nothing to advance to is dead scrolling.
check( 'one item is a single viewport', 100, Industry_Content::height( 1 ) );
check( 'no items need no section', 0, Industry_Content::height( 0 ) );
check( 'a negative count needs none either', 0, Industry_Content::height( -3 ) );

// Progress 1.0 must land on the last item, not one past it.
check( 'the start is the first item', 0, Industry_Content::index( 0, 6 ) );
check( 'the end is the last item', 5, Industry_Content::index( 1, 6 ) );
check( 'just under the end is still the last', 5, Industry_Content::index( 0.99, 6 ) );
// Halfway through six items is the boundary between the third and fourth, and
// floor puts it on the third.
check( 'halfway is the third of six', 2, Industry_Content::index( 0.5, 6 ) );
check( 'past the end is clamped', 5, Industry_Content::index( 4.2, 6 ) );
check( 'before the start is clamped', 0, Industry_Content::index( -2, 6 ) );
check( 'a nonsense progress is the first item', 0, Industry_Content::index( NAN, 6 ) );
check( 'no items means index zero', 0, Industry_Content::index( 0.5, 0 ) );

// Clicking a name should land on the item, not on the boundary where the next
// one is about to take over.
check( 'the anchor is mid-band, not its start', 0.375, Industry_Content::anchor( 1, 4 ) );
check( 'the first anchor is not zero', 0.125, Industry_Content::anchor( 0, 4 ) );
check( 'the last anchor is not one', 0.875, Industry_Content::anchor( 3, 4 ) );
check( 'an out-of-range index is clamped', 0.875, Industry_Content::anchor( 99, 4 ) );

// Every anchor has to resolve back to the item it belongs to, or clicking a
// name would land on its neighbour.
$round_trips = true;
for ( $n = 1; $n <= 12; $n++ ) {
	for ( $i = 0; $i < $n; $i++ ) {
		if ( Industry_Content::index( Industry_Content::anchor( $i, $n ), $n ) !== $i ) {
			$round_trips = false;
		}
	}
}
check( 'every anchor resolves to its own item', true, $round_trips );

check( 'the counter is padded', '04 / 06', Industry_Content::counter( 3, 6 ) );
check( 'and widens together past ninety-nine', '004 / 100', Industry_Content::counter( 3, 100 ) );
check( 'an empty showcase has no counter', '', Industry_Content::counter( 0, 0 ) );

/* --------------------------------------------- Elementor_Module --- */

// Thirteen modules carried the same four methods character for character.
// They come from one place now, and these check the behaviour survived rather
// than only that the files still parse.

check( 'a widget module still satisfies the contract', true, is_subclass_of( Steps_Module::class, Module::class, true ) );
check( 'and gets its answers from the shared base', true, is_subclass_of( Steps_Module::class, Elementor_Module::class, true ) );
check( 'a second one, the same way', true, is_subclass_of( Table_Module::class, Elementor_Module::class, true ) );

// Elementor absent: the module must say so rather than run.
$GLOBALS['eruda_test_actions'] = array();
check( 'without Elementor it cannot run', false, Steps_Module::is_available() );
check( 'and says which of the two reasons it is',
	array( 'Elementor is not installed or not activated.' ),
	Steps_Module::requirement_messages() );

// Elementor present but too old. ERUDA_MIN_ELEMENTOR is 3.5.0 here.
$GLOBALS['eruda_test_actions'] = array( 'elementor/loaded' => 1 );
define( 'ELEMENTOR_VERSION', '3.0.0' );
check( 'an old Elementor still cannot run', false, Steps_Module::is_available() );
check( 'and the message names the version wanted',
	array( 'Elementor 3.5.0 or greater is required.' ),
	Steps_Module::requirement_messages() );

// The modules that need nothing but a browser keep their own answer, which is
// why they were left out of the base class.
check( 'a standalone module is always available', true, SmoothScroll_Module::is_available() );
check( 'and reports nothing missing', array(), SmoothScroll_Module::requirement_messages() );
check( 'it does not inherit the Elementor base', false, is_subclass_of( SmoothScroll_Module::class, Elementor_Module::class, true ) );

// Identity is per module and must survive the refactor: the registry keys on
// it, and a changed id would silently switch a module off on every site that
// had ever saved the settings screen.
check( 'the steps module keeps its id', 'steps', Steps_Module::id() );
check( 'the table module keeps its id', 'table', Table_Module::id() );
check( 'their handles are still their own', true, Steps_Module::STYLE_HANDLE !== Table_Module::STYLE_HANDLE );


/* ------------------------------------------------ Partner Diagram --- */

require_once dirname( __DIR__ ) . '/modules/partners/class-partners-content.php';
require_once dirname( __DIR__ ) . '/modules/partners/widgets/class-partner-diagram-widget.php';

use ErudaToolkit\Modules\Partners\Partners_Content;

// The layout has exactly five places, and every one has approved wording.
check( 'five card slots', array( 'source', 'core', 'site', 'partner_one', 'partner_two' ), Partners_Content::SLOTS );
check( 'every slot has defaults', Partners_Content::SLOTS, array_keys( Partners_Content::defaults() ) );
check( 'the core card says the system', 'The ThermStar System', Partners_Content::defaults()['core']['title'] );
check( 'the facility card has no logo file, so it draws the factory', '', Partners_Content::defaults()['site']['logo'] );

foreach ( Partners_Content::defaults() as $slot => $card ) {
	if ( '' !== $card['logo'] ) {
		check( "the {$slot} logo ships with the plugin", true, is_file( dirname( __DIR__ ) . '/modules/partners/assets/img/' . $card['logo'] ) );
	}
}

check( 'the backdrop ships with the plugin', true, is_file( dirname( __DIR__ ) . '/modules/partners/assets/img/facility-backdrop.webp' ) );

// Both partners look alike but can still be told apart for the bracket.
check( 'a partner card has the shared class and its own', 'epdg__card epdg__card--partner epdg__card--partner-one', Partners_Content::card_class( 'partner_one' ) );
check( 'the core card', 'epdg__card epdg__card--core', Partners_Content::card_class( 'core' ) );
check( 'an unknown slot lands somewhere real', 'epdg__card epdg__card--source', Partners_Content::card_class( 'nonsense' ) );

// Motion: off switches the pulse off too, whatever the pulse switch says.
check( 'everything on', 'epdg epdg--blur epdg--animate epdg--flow', Partners_Content::root_classes( 'yes', 'yes', 'yes' ) );
check( 'no motion means no pulse', 'epdg epdg--blur', Partners_Content::root_classes( 'yes', '', 'yes' ) );
check( 'motion without the pulse', 'epdg epdg--animate', Partners_Content::root_classes( '', 'yes', '' ) );
check( 'garbage is off', 'epdg', Partners_Content::root_classes( array( 'yes' ), null, 1 ) );

// The photograph lands inside url("...") inside an attribute.
check( 'a backdrop url', 'background-image:url("https://x.test/a.webp")', Partners_Content::backdrop_style( ' https://x.test/a.webp ' ) );
check( 'no picture, no style', '', Partners_Content::backdrop_style( '' ) );
check( 'quotes cannot end the declaration', 'background-image:url("https://x.test/a);color:red.webp")', Partners_Content::backdrop_style( 'https://x.test/a");color:red\'.webp' ) );
check( 'an array is not a url', '', Partners_Content::backdrop_style( array( 'url' => 'x' ) ) );

// Settings read defensively: a page saved before a control existed has none.
$pd_empty = Partners_Content::card( array(), 'core' );
check( 'an unsaved card is empty, not broken', array( '', 0, '', '', '', '', false, false ), array_values( $pd_empty ) );

$pd_card = Partners_Content::card(
	array(
		'core_logo'  => array( 'url' => 'https://x.test/l.png', 'id' => '42' ),
		'core_name'  => ' ThermStar ',
		'core_title' => 'Title',
		'core_text'  => array( 'not text' ),
		'core_link'  => array( 'url' => '/system/', 'is_external' => 'on', 'nofollow' => '' ),
	),
	'core'
);
check( 'the logo id is a number', 42, $pd_card['logo_id'] );
check( 'names are trimmed', 'ThermStar', $pd_card['name'] );
check( 'a non-scalar text is empty', '', $pd_card['text'] );
check( 'the link is read', '/system/', $pd_card['link'] );
check( 'external is on', true, $pd_card['external'] );
check( 'nofollow is off', false, $pd_card['nofollow'] );

/**
 * The widget with a settings array pushed into it.
 */
class Partners_Render_Probe extends \ErudaToolkit\Modules\Partners\Widgets\Partner_Diagram_Widget {

	/**
	 * @var array
	 */
	public $feed = array();

	/**
	 * @return array
	 */
	public function get_settings_for_display() {
		return $this->feed;
	}

	/**
	 * @param array $settings Settings to render with.
	 * @return string
	 */
	public function markup( $settings ) {
		$this->feed = $settings;

		ob_start();
		( new ReflectionMethod( $this, 'render' ) )->invoke( $this );

		return (string) ob_get_clean();
	}
}

$pd_settings = array(
	'background_image' => array( 'url' => 'https://x.test/bg.webp' ),
	'blur'             => 'yes',
	'animate'          => 'yes',
	'flow'             => 'yes',
	'join_label'       => 'Partners',
	'aria_label'       => 'How the partners connect',
);

foreach ( Partners_Content::defaults() as $slot => $card ) {
	$pd_settings[ $slot . '_logo' ]  = array( 'url' => '' === $card['logo'] ? '' : 'https://x.test/' . $card['logo'] );
	$pd_settings[ $slot . '_name' ]  = $card['name'];
	$pd_settings[ $slot . '_title' ] = $card['title'];
	$pd_settings[ $slot . '_text' ]  = $card['text'];
}

$pd_settings['partner_two_link'] = array( 'url' => 'https://edgecom.ai/', 'is_external' => 'on' );

$pd     = new Partners_Render_Probe();
$pd_out = $pd->markup( $pd_settings );

check( 'the root carries its classes', true, false !== strpos( $pd_out, 'class="epdg epdg--blur epdg--animate epdg--flow"' ) );
check( 'the figure is named for a screen reader', true, false !== strpos( $pd_out, 'aria-label="How the partners connect"' ) );
check( 'five cards render', 5, substr_count( $pd_out, 'class="epdg__card ' ) );
check( 'two arrows render', 2, substr_count( $pd_out, 'class="epdg__arrow ' ) );
check( 'arrows are hidden from screen readers', 2, substr_count( $pd_out, 'epdg__arrow--in" aria-hidden="true"' ) + substr_count( $pd_out, 'epdg__arrow--out" aria-hidden="true"' ) );
check( 'the cards are in reading order', true,
	strpos( $pd_out, 'epdg__card--source' ) < strpos( $pd_out, 'epdg__card--core' )
	&& strpos( $pd_out, 'epdg__card--core' ) < strpos( $pd_out, 'epdg__card--site' )
	&& strpos( $pd_out, 'epdg__card--site' ) < strpos( $pd_out, 'epdg__card--partner-one' ) );
check( 'a logo is named by its organisation', true, false !== strpos( $pd_out, 'alt="Enjay Systems"' ) );
check( 'the facility draws its factory', true, false !== strpos( $pd_out, 'class="epdg__icon"' ) );
check( 'the backdrop is set', true, false !== strpos( $pd_out, 'background-image:url(&quot;https://x.test/bg.webp&quot;)' ) );
check( 'a linked card is a link', true, 1 === preg_match( '/<a class="epdg__card epdg__card--partner epdg__card--partner-two"\s+href="https:\/\/edgecom.ai\/"\s+target="_blank"\s+rel="noopener"/', $pd_out ) );
check( 'an unlinked card is not', 1, substr_count( $pd_out, '<a class="epdg__card' ) );
check( 'the phone label renders', true, false !== strpos( $pd_out, '<div class="epdg__join"><span>Partners</span></div>' ) );

$pd_bare = $pd->markup( array() );
check( 'a widget with nothing saved still renders five cards', 5, substr_count( $pd_bare, 'class="epdg__card ' ) );
check( 'and no empty aria-label', false, false !== strpos( $pd_bare, 'aria-label' ) );
check( 'and no phone label', false, false !== strpos( $pd_bare, 'epdg__join' ) );
check( 'and nothing moves', true, false !== strpos( $pd_bare, 'class="epdg"' ) );


/* --------------------------------------------- Customer Logo Tabs --- */

require_once dirname( __DIR__ ) . '/modules/logotabs/class-logotabs-content.php';
require_once dirname( __DIR__ ) . '/modules/logotabs/widgets/class-customer-logo-tabs-widget.php';

use ErudaToolkit\Modules\LogoTabs\LogoTabs_Content;

if ( ! function_exists( 'esc_attr_e' ) ) {
	/**
	 * @param string $text   Text.
	 * @param string $domain Domain.
	 */
	function esc_attr_e( $text, $domain = 'default' ) { // phpcs:ignore
		echo htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}
}

// Industrial first: the client's one hard rule for this widget.
check( 'Industrial is the first tab', 'Industrial', LogoTabs_Content::default_tabs()[0]['title'] );
check( 'three tabs ship', array( 'ind', 'rest', 'hosp' ), array_column( LogoTabs_Content::default_tabs(), 'key' ) );
check( 'sixty-one logos ship', 61, count( LogoTabs_Content::default_logos() ) );

$lt_files = array_filter( array_column( LogoTabs_Content::default_logos(), 'file' ) );
check( 'fifty-eight of them are files', 58, count( $lt_files ) );

$lt_missing = array();
foreach ( $lt_files as $file ) {
	if ( ! is_file( dirname( __DIR__ ) . '/' . LogoTabs_Content::LOGO_DIR . $file ) ) {
		$lt_missing[] = $file;
	}
}
check( 'every shipped logo file is in the plugin', array(), $lt_missing );

$lt_words = array();
foreach ( LogoTabs_Content::default_logos() as $logo ) {
	if ( '' !== $logo['word'] ) {
		$lt_words[] = $logo['word'] . '/' . $logo['word_style'];
	}
}
check( 'three wordmarks stand in for missing files', array( 'VOLVO/serif', 'DE BRUYN/sans', 'DISHOOM/serif' ), $lt_words );

$lt_dark = array();
foreach ( LogoTabs_Content::default_logos() as $logo ) {
	if ( $logo['dark'] ) {
		$lt_dark[] = $logo['name'];
	}
}
check( 'only Battersea is on a dark tile', array( 'Battersea Power Station' ), $lt_dark );

$lt_unsure = array();
foreach ( LogoTabs_Content::default_logos() as $logo ) {
	if ( false !== stripos( $logo['name'], 'confirm' ) ) {
		$lt_unsure[] = $logo['name'];
	}
}
check( 'no "name to confirm" reaches a screen reader', array(), $lt_unsure );

// Optical sizing: min(118, sqrt(4000a), 58a).
check( 'a square badge is 58 wide', 58, LogoTabs_Content::optical_width( 1 ) );
check( 'Mondelez by the area rule', 91, LogoTabs_Content::optical_width( 360 / 173 ) );
check( 'a long wordmark stops at 118', 118, LogoTabs_Content::optical_width( 360 / 33 ) );
check( 'a tall mark is held to 58 high', 33, LogoTabs_Content::optical_width( 113 / 200 ) );
check( 'an unknown shape is left to the script', 0, LogoTabs_Content::optical_width( 0 ) );
check( 'nonsense is left to the script', 0, LogoTabs_Content::optical_width( 'wide' ) );

check( 'a bundled logo is recognised by name', 1.0, LogoTabs_Content::bundled_aspect( 'https://x.test/wp-content/plugins/p/modules/logotabs/assets/logos/schuld.webp?ver=2' ) );
check( 'a library upload is not', 0.0, LogoTabs_Content::bundled_aspect( 'https://x.test/wp-content/uploads/schuld.webp' ) );

check( 'a slug', 'casual-and-fine-dining', LogoTabs_Content::slug( 'Casual & fine dining' ) );
check( 'an empty slug falls back', 'tab-2', LogoTabs_Content::slug( '  ', 'tab-2' ) );

// The flat list folds back into tabs and segments.
$lt_built = LogoTabs_Content::build(
	array(
		array( 'title' => 'One', 'subline' => 'a', 'key' => 'ind' ),
		array( 'title' => 'Two', 'key' => 'ind' ),
		array( 'title' => 'Food & drink' ),
	),
	array(
		array( 'tab' => '1', 'segment' => 'B', 'image' => array( 'url' => 'b.png' ), 'name' => 'Bee' ),
		array( 'tab' => '1', 'segment' => 'A', 'word' => 'AY' ),
		array( 'tab' => '1', 'segment' => 'B', 'image' => array( 'url' => 'b2.png' ) ),
		array( 'tab' => '9', 'segment' => 'X', 'image' => array( 'url' => 'lost.png' ) ),
		array( 'tab' => '2', 'segment' => 'C' ),
		array( 'tab' => '3', 'segment' => '', 'image' => array( 'url' => 'c.png' ), 'dark' => 'yes', 'width' => array( 'size' => 70 ) ),
	)
);
check( 'three tabs built', 3, count( $lt_built ) );
check( 'a repeated key is made unique', array( 'ind', 'ind-2', 'food-and-drink' ), array_column( $lt_built, 'key' ) );
check( 'segments in the order they first appear', array( 'b' => 'B', 'a' => 'A' ), $lt_built[0]['segments'] );
check( 'every logo of a tab is kept', 3, count( $lt_built[0]['logos'] ) );
check( 'a logo in a tab that does not exist is dropped', 0, count( $lt_built[1]['logos'] ) );
check( 'a logo with nothing to show is dropped', array(), $lt_built[1]['segments'] );
check( 'an unnamed segment is Other', array( 'other' => 'Other' ), $lt_built[2]['segments'] );
check( 'dark is read', true, $lt_built[2]['logos'][0]['dark'] );
check( 'a width override is read', 70, $lt_built[2]['logos'][0]['width'] );
check( 'nothing saved builds nothing', array(), LogoTabs_Content::build( null, 'x' ) );

check( 'opens on the tab asked for', 1, LogoTabs_Content::default_index( '2', 3 ) );
check( 'out of range opens the first', 0, LogoTabs_Content::default_index( 7, 3 ) );
check( 'zero opens the first', 0, LogoTabs_Content::default_index( 0, 3 ) );

/**
 * The widget with a settings array pushed into it.
 */
class LogoTabs_Render_Probe extends \ErudaToolkit\Modules\LogoTabs\Widgets\Customer_Logo_Tabs_Widget {

	/**
	 * @var array
	 */
	public $feed = array();

	/**
	 * @return array
	 */
	public function get_settings_for_display() {
		return $this->feed;
	}

	/**
	 * @return array
	 */
	public function shipped() {
		return ( new ReflectionMethod( $this, 'default_logos' ) )->invoke( $this );
	}

	/**
	 * @param array $settings Settings to render with.
	 * @return string
	 */
	public function markup( $settings ) {
		$this->feed = $settings;

		ob_start();
		( new ReflectionMethod( $this, 'render' ) )->invoke( $this );

		return (string) ob_get_clean();
	}
}

$lt      = new LogoTabs_Render_Probe();
$lt_base = array(
	'tabs'          => LogoTabs_Content::default_tabs(),
	'logos'         => $lt->shipped(),
	'default_tab'   => 1,
	'show_all'      => 'yes',
	'all_label'     => 'All',
	'tablist_label' => 'Customers by sector',
	'animate'       => 'yes',
);
$lt_out = $lt->markup( $lt_base );

check( 'shipped rows point at the bundled files', 'https://example.test/wp-content/plugins/numbered-accordion-elementor/modules/logotabs/assets/logos/schuld.webp', $lt->shipped()[0]['image']['url'] );
check( 'one tablist', 1, substr_count( $lt_out, 'role="tablist"' ) );
check( 'three tabs', 3, substr_count( $lt_out, 'role="tab"' ) );
check( 'three panels, all in the page', 3, substr_count( $lt_out, 'role="tabpanel"' ) );
check( 'two of them hidden', 2, preg_match_all( '/role="tabpanel"[^>]*\shidden/s', $lt_out ) );
check( 'every logo is in the page', 61, substr_count( $lt_out, 'class="eclt__tile' ) );
check( 'Industrial is selected', 1, preg_match( '/aria-selected="true"\s+tabindex="0"\s+data-key="ind"/', $lt_out ) );
check( 'two tabs have chips, hospitality does not', 2, substr_count( $lt_out, 'class="eclt__chips"' ) );
check( 'All leads, pressed', 2, substr_count( $lt_out, 'data-seg="all" aria-pressed="true">All<' ) );
check( 'a bundled logo is sized on the server', true, false !== strpos( $lt_out, 'alt="Mondelēz International" loading="lazy" decoding="async" style="width:91px"' ) );
check( 'no logo is left for the script', false, false !== strpos( $lt_out, 'data-eclt-fit' ) );
check( 'Volvo is a wordmark', true, false !== strpos( $lt_out, '<span class="eclt__word eclt__word--serif" role="img" aria-label="Volvo">VOLVO</span>' ) );
check( 'Battersea is dark', true, false !== strpos( $lt_out, 'class="eclt__tile eclt__tile--dark"' ) );
check( 'no counts in the tabs or chips', 0, preg_match( '/<(strong|button[^>]*eclt__chip[^>]*)>[^<]*\d/', $lt_out ) );
check( 'no tile is hidden while All is on', 0, preg_match( '/<li [^>]*hidden/', $lt_out ) );

$lt_other                = $lt_base;
$lt_other['show_all']    = '';
$lt_other['default_tab'] = 3;
$lt_other['logos'][0]['image'] = array( 'url' => 'https://x.test/uploads/mark.svg' );
$lt_other_out = $lt->markup( $lt_other );

check( 'the default tab can be the third', 1, preg_match( '/aria-selected="true"\s+tabindex="0"\s+data-key="hosp"/', $lt_other_out ) );
check( 'without All there is no All', false, false !== strpos( $lt_other_out, 'data-seg="all"' ) );
check( 'the first segment is pressed instead', true, false !== strpos( $lt_other_out, 'data-seg="food-processing" aria-pressed="true"' ) );
check( 'the rest are hidden from the server', 7 + 28, preg_match_all( '/<li [^>]*hidden/', $lt_other_out ) );
check( 'an image the server cannot measure goes to the script', 1, substr_count( $lt_other_out, 'data-eclt-fit' ) );
check( 'no tabs, nothing at all', '', trim( $lt->markup( array() ) ) );


/* --------------------------------------------------- Case Anatomy --- */

require_once dirname( __DIR__ ) . '/modules/anatomy/class-anatomy-content.php';
require_once dirname( __DIR__ ) . '/modules/anatomy/widgets/class-case-anatomy-widget.php';

use ErudaToolkit\Modules\Anatomy\Anatomy_Content;

check( 'six questions', 6, count( Anatomy_Content::default_labels() ) );
check( 'the last question is the result', 'Approved result', Anatomy_Content::default_labels()[5] );
check( 'three projects ship', array( 'CWS Workwear', 'Lantmännen', 'Bruzaholms' ), array_column( Anatomy_Content::default_projects(), 'name' ) );

foreach ( Anatomy_Content::default_projects() as $project ) {
	check( "{$project['name']} answers all six", 6, count( array_filter( $project['answers'] ) ) );
	check( "{$project['name']}'s logo ships", true, is_file( dirname( __DIR__ ) . '/' . Anatomy_Content::LOGO_DIR . $project['file'] ) );
}

check( 'only Bruzaholms is on the dark chip', array( 'Bruzaholms' ), array_values( array_column( array_filter( Anatomy_Content::default_projects(), function ( $p ) { return $p['dark']; } ), 'name' ) ) );

// The approved figures are the part a typo would make untrue.
$an_results = array_map( function ( $p ) { return $p['answers'][5]; }, Anatomy_Content::default_projects() );
check( 'CWS result', '63% less gas per kg of laundry (0.019 → 0.007 kWh/kg).', $an_results[0] );
check( 'Lantmännen result', '614,900 kWh a year recovered, 99% of the heat demand.', $an_results[1] );
check( 'Bruzaholms result', '95 kW recovered, 85% of the heating need, about 90 t less fossil CO₂ a year.', $an_results[2] );

check( 'unsaved labels fall back', Anatomy_Content::default_labels(), Anatomy_Content::labels( array() ) );
check( 'an emptied label stays empty', '', Anatomy_Content::labels( array( 'label_2' => '' ) )[1] );
check( 'an edited label is used', 'Why', Anatomy_Content::labels( array( 'label_1' => ' Why ' ) )[0] );

$an_built = Anatomy_Content::build(
	array(
		array( 'name' => 'A', 'answer_1' => 'one', 'answer_4' => 'four', 'answer_6' => 'six', 'dark' => 'yes', 'link' => array( 'url' => '/a.pdf', 'is_external' => 'on' ), 'link_text' => 'Read' ),
		array( 'answer_1' => 'nothing to put on the tab' ),
		array( 'logo' => array( 'url' => 'b.png', 'id' => '5' ), 'answer_2' => array( 'no' ) ),
		array( 'name' => 'C' ),
		array( 'name' => 'D' ),
		array( 'name' => 'E, the fifth' ),
	),
	Anatomy_Content::default_labels(),
	true
);
check( 'a project with no logo and no name is dropped', array( 'A', '', 'C', 'D' ), array_column( $an_built, 'name' ) );
check( 'no more than four projects', 4, count( $an_built ) );
check( 'missing answers keep the rest numbered', array( '01', '04', '06' ), array_column( $an_built[0]['tiles'], 'number' ) );
check( 'the sixth is the result', array( false, false, true ), array_column( $an_built[0]['tiles'], 'result' ) );
check( 'each tile carries its label', 'The solution', $an_built[0]['tiles'][1]['label'] );
check( 'dark is read', true, $an_built[0]['dark'] );
check( 'the link is read', array( '/a.pdf', 'Read', true ), array( $an_built[0]['link'], $an_built[0]['link_text'], $an_built[0]['external'] ) );
check( 'a non-text answer is left out', array(), $an_built[1]['tiles'] );
check( 'the logo id is a number', 5, $an_built[1]['logo_id'] );

$an_plain = Anatomy_Content::build( array( array( 'name' => 'A', 'answer_6' => 'six' ) ), Anatomy_Content::default_labels(), false );
check( 'highlight off marks nothing', false, $an_plain[0]['tiles'][0]['result'] );
check( 'nothing saved builds nothing', array(), Anatomy_Content::build( 'x', array(), true ) );

check( 'opens on the project asked for', 2, Anatomy_Content::default_index( 3, 3 ) );
check( 'out of range opens the first', 0, Anatomy_Content::default_index( 5, 3 ) );

/**
 * The widget with a settings array pushed into it.
 */
class Anatomy_Render_Probe extends \ErudaToolkit\Modules\Anatomy\Widgets\Case_Anatomy_Widget {

	/**
	 * @var array
	 */
	public $feed = array();

	/**
	 * @return array
	 */
	public function get_settings_for_display() {
		return $this->feed;
	}

	/**
	 * @return array
	 */
	public function shipped() {
		return ( new ReflectionMethod( $this, 'default_projects' ) )->invoke( $this );
	}

	/**
	 * @param array $settings Settings to render with.
	 * @return string
	 */
	public function markup( $settings ) {
		$this->feed = $settings;

		ob_start();
		( new ReflectionMethod( $this, 'render' ) )->invoke( $this );

		return (string) ob_get_clean();
	}
}

$an     = new Anatomy_Render_Probe();
$an_out = $an->markup(
	array(
		'projects'      => $an->shipped(),
		'default_tab'   => 1,
		'tablist_label' => 'Choose a project',
		'highlight'     => 'yes',
		'animate'       => 'yes',
	)
);

check( 'shipped rows point at the bundled logos', 'https://example.test/wp-content/plugins/numbered-accordion-elementor/modules/anatomy/assets/logos/bruzaholms.svg', $an->shipped()[2]['logo']['url'] );
check( 'shipped rows carry the PDF links', 'https://norrelinc.com/wp-content/uploads/2026/03/Case-Study-CWS-laundry.pdf', $an->shipped()[0]['link']['url'] );
check( 'one tablist, named', 1, substr_count( $an_out, 'role="tablist" aria-label="Choose a project"' ) );
check( 'three tabs, three panels', array( 3, 3 ), array( substr_count( $an_out, 'role="tab"' ), substr_count( $an_out, 'role="tabpanel"' ) ) );
check( 'two panels hidden, all in the page', 2, preg_match_all( '/role="tabpanel"[^>]*\shidden/s', $an_out ) );
check( 'eighteen answers in the page', 18, substr_count( $an_out, 'class="ecan__answer"' ) );
check( 'three result tiles, one per project', 3, substr_count( $an_out, 'ecan__tile--result' ) );
check( 'the first project is selected', 1, preg_match( '/aria-selected="true"\s+tabindex="0"/', $an_out ) );
check( 'the dark chip is on Bruzaholms', true, false !== strpos( $an_out, 'class="ecan__logo ecan__logo--dark" src="https://example.test/wp-content/plugins/numbered-accordion-elementor/modules/anatomy/assets/logos/bruzaholms.svg" alt="Bruzaholms"' ) );
check( 'numbers are hidden from screen readers, the list numbers itself', 18, substr_count( $an_out, '<b class="ecan__num" aria-hidden="true">' ) );
check( 'the stagger count is on the root', true, false !== strpos( $an_out, 'style="--ecan-count:3"' ) );
check( 'no projects, nothing at all', '', trim( $an->markup( array() ) ) );


/* --------------------------------------------------- Case Studies --- */

require_once dirname( __DIR__ ) . '/modules/casestudies/class-casestudies-content.php';

use ErudaToolkit\Modules\CaseStudies\CaseStudies_Content;

check( 'the post type', 'case_study', CaseStudies_Content::POST_TYPE );
check( 'the taxonomy', 'case_sector', CaseStudies_Content::TAXONOMY );
check( 'sector slugs match the industry pages and the form', array( 'industrial-laundry', 'food-manufacturing', 'pet-food-manufacturing', 'foundries', 'manufacturing', 'restaurants-commercial-kitchens' ), array_keys( CaseStudies_Content::sectors() ) );

// The edit form.
$cs_group  = CaseStudies_Content::field_group();
$cs_fields = array();
foreach ( $cs_group['fields'] as $field ) {
	$cs_fields[ $field['key'] ] = $field;
}
$cs_names = array_values( array_filter( array_column( $cs_group['fields'], 'name' ) ) );

check( 'the form is on case studies only', 'case_study', $cs_group['location'][0][0]['value'] );
check( 'every field is named cs_*', count( $cs_names ), count( preg_grep( '/^cs_[a-z_]+$/', $cs_names ) ) );
check( 'field keys are unique', count( $cs_group['fields'] ), count( array_unique( array_column( $cs_group['fields'], 'key' ) ) ) );
check( 'field names are unique', count( $cs_names ), count( array_unique( $cs_names ) ) );
check( 'a published result needs its basis', 1, $cs_fields['field_ecs_basis']['required'] );
check( 'the basis is asked for only when published', 'published', $cs_fields['field_ecs_basis']['conditional_logic'][0][0]['value'] );
check( 'the figure is required when published', 1, $cs_fields['field_ecs_figure']['required'] );
check( 'the sector is required and saved as the real term', array( 1, 1, 1 ), array( $cs_fields['field_ecs_sector']['required'], $cs_fields['field_ecs_sector']['save_terms'], $cs_fields['field_ecs_sector']['load_terms'] ) );
check( 'nobody can invent a sector from the form', 0, $cs_fields['field_ecs_sector']['add_term'] );
check( 'the PDF field takes PDFs only', 'pdf', $cs_fields['field_ecs_pdf']['mime_types'] );
check( 'there is no money field', array(), preg_grep( '/cost|price|saving|dollar|money|eur|usd/i', $cs_names ) );
check( 'every conditional names a real field', true, array_reduce( $cs_group['fields'], function ( $ok, $f ) use ( $cs_fields ) {
	return $ok && ( empty( $f['conditional_logic'] ) || isset( $cs_fields[ $f['conditional_logic'][0][0]['field'] ] ) );
}, true ) );

// A saved case becomes a card.
$cs_sector = array( array( 'slug' => 'industrial-laundry', 'name' => 'Industrial laundry' ) );
$cs_card   = CaseStudies_Content::card(
	array(
		'title'   => ' CWS Workwear ',
		'meta'    => array(
			'cs_status'       => 'published',
			'cs_figure'       => '63%',
			'cs_figure_label' => 'less gas',
			'cs_basis'        => 'per kg',
			'cs_location'     => 'Den Bosch, Netherlands',
			'cs_logo'         => '12',
			'cs_logo_dark'    => '1',
			'cs_link_url'     => '/ignored/',
		),
		'sectors' => $cs_sector,
		'pdf_url' => 'https://x.test/cws.pdf',
	)
);
check( 'the title is trimmed', 'CWS Workwear', $cs_card['title'] );
check( 'the tag is sector · location', 'Industrial laundry · Den Bosch, Netherlands', $cs_card['tag'] );
check( 'a PDF wins over the plain link', array( 'https://x.test/cws.pdf', true ), array( $cs_card['link'], $cs_card['link_is_pdf'] ) );
check( 'an unset link text reads as a PDF', 'Read the case (PDF)', $cs_card['link_text'] );
check( 'the logo id and dark badge', array( 12, true ), array( $cs_card['logo_id'], $cs_card['logo_dark'] ) );
check( 'the sector slugs travel with the card', array( 'industrial-laundry' ), $cs_card['sectors'] );

check( 'a published case with no figure is no card', null, CaseStudies_Content::card( array( 'meta' => array( 'cs_status' => 'published' ), 'sectors' => $cs_sector ) ) );

$cs_ongoing = CaseStudies_Content::card(
	array(
		'meta'    => array( 'cs_status' => 'ongoing', 'cs_link_url' => '/manufacturing/', 'cs_figure' => '' ),
		'sectors' => array(),
		'pdf_url' => 'https://x.test/stale.pdf',
	)
);
check( 'an ongoing case needs no figure', 'ongoing', $cs_ongoing['status'] );
check( 'an ongoing case uses its plain link, not a leftover PDF', array( '/manufacturing/', false ), array( $cs_ongoing['link'], $cs_ongoing['link_is_pdf'] ) );
check( 'and says "Learn more" when no text is set', 'Learn more', $cs_ongoing['link_text'] );
check( 'no sector, no location: no tag', '', $cs_ongoing['tag'] );
check( 'an unknown status is published', 'published', CaseStudies_Content::card( array( 'meta' => array( 'cs_status' => 'draft', 'cs_figure' => '1%' ) ) )['status'] );
check( 'garbage is no card', null, CaseStudies_Content::card( 'x' ) );

// Chips follow the cards.
$cs_cards = array(
	array( 'sectors' => array( 'foundries' ), 'sector_names' => array( 'Foundries' ) ),
	array( 'sectors' => array( 'industrial-laundry', 'foundries' ), 'sector_names' => array( 'Industrial laundry', 'Foundries' ) ),
	array( 'sectors' => array(), 'sector_names' => array() ),
);
check( 'chips in the order the cards first use them', array( 'foundries' => 'Foundries', 'industrial-laundry' => 'Industrial laundry' ), CaseStudies_Content::chips( $cs_cards ) );

// The estimate link.
check( 'the form address gets the sector', '/request-assessment/?sector=foundries', CaseStudies_Content::estimate_url( '/request-assessment/', 'foundries' ) );
check( 'an existing query is kept', '/form/?a=1&sector=foundries', CaseStudies_Content::estimate_url( '/form/?a=1', 'foundries' ) );
check( 'a hash stays at the end', '/form/?sector=foundries#start', CaseStudies_Content::estimate_url( '/form/#start', 'foundries' ) );
check( 'no sector, just the form', '/form/', CaseStudies_Content::estimate_url( '/form/', '' ) );
check( 'no form, no button', '', CaseStudies_Content::estimate_url( '', 'foundries' ) );

// The seed data holds to the content rules.
$cs_seed = require dirname( __DIR__ ) . '/tests/browser/casestudies-data.php';
check( 'five cases', 5, count( $cs_seed ) );
check( 'the confidential Pancake Factory study is not among them', array(), preg_grep( '/pancake/i', array_column( $cs_seed, 'pdf' ) ) );
check( 'every case is in a real sector', array(), array_diff( array_column( $cs_seed, 'sector' ), array_keys( CaseStudies_Content::sectors() ) ) );
check( 'industrial first, restaurants last', array( 10, 20, 30, 40, 90 ), array_column( $cs_seed, 'order' ) );
foreach ( $cs_seed as $case ) {
	if ( 'published' === $case['meta']['cs_status'] ) {
		check( "{$case['title']} has a basis", true, '' !== $case['meta']['cs_basis'] );
		check( "{$case['title']} has its PDF", true, is_file( '/Users/Robiu/Documents/ThermStar/2-client-material/documents/' . $case['pdf'] ) || ! is_dir( '/Users/Robiu/Documents/ThermStar' ) );
	}
	check( "{$case['title']} has its photo", true, is_file( dirname( __DIR__ ) . '/tests/browser/casestudies-img/' . $case['photo'] ) );
}


/* ------------------------------------------------- Document Shelf --- */

require_once dirname( __DIR__ ) . '/modules/docshelf/class-docshelf-content.php';
require_once dirname( __DIR__ ) . '/modules/docshelf/widgets/class-document-shelf-widget.php';

use ErudaToolkit\Modules\DocShelf\DocShelf_Content;

check( 'the post type', 'resource_document', DocShelf_Content::POST_TYPE );
check( 'the taxonomy', 'document_type', DocShelf_Content::TAXONOMY );
check( 'filter slugs are the #docs- hash keys', array( 'white', 'product', 'industry', 'perf', 'company' ), array_keys( DocShelf_Content::filters() ) );

// The seed.
$ds_docs = DocShelf_Content::default_docs();
check( 'twelve documents seed the site', 12, count( $ds_docs ) );
check( 'in the page 26 order', array( 'white', 'white', 'product', 'industry', 'industry', 'industry', 'perf', 'perf', 'perf', 'perf', 'perf', 'company' ), array_column( $ds_docs, 'key' ) );
check( 'every seed document has its file on this site', 12, count( preg_grep( '#^/wp-content/uploads/\d{4}/\d{2}/[^/]+\.pdf$#', array_column( $ds_docs, 'url' ) ) ) );
check( 'no confidential or internal document is seeded', array(), preg_grep( '/pancake|preston/i', array_column( $ds_docs, 'url' ) ) );
check( 'every seed filter exists', array(), array_diff( array_column( $ds_docs, 'key' ), array_keys( DocShelf_Content::filters() ) ) );
foreach ( $ds_docs as $doc ) {
	check( "the {$doc['cover']} cover ships for seeding", true, is_file( dirname( __DIR__ ) . '/' . DocShelf_Content::COVER_DIR . $doc['cover'] ) );
}

// The form.
$ds_group  = DocShelf_Content::field_group();
$ds_fields = array();
foreach ( $ds_group['fields'] as $field ) {
	$ds_fields[ $field['key'] ] = $field;
}
$ds_names = array_values( array_filter( array_column( $ds_group['fields'], 'name' ) ) );
check( 'the form is on documents only', 'resource_document', $ds_group['location'][0][0]['value'] );
check( 'every field is named doc_*', count( $ds_names ), count( preg_grep( '/^doc_[a-z_]+$/', $ds_names ) ) );
check( 'field keys are unique', count( $ds_group['fields'] ), count( array_unique( array_column( $ds_group['fields'], 'key' ) ) ) );
check( 'no key collides with the case study form', array(), array_intersect( array_column( $ds_group['fields'], 'key' ), array_column( \ErudaToolkit\Modules\CaseStudies\CaseStudies_Content::field_group()['fields'], 'key' ) ) );
check( 'the filter is required and saved as the real term', array( 1, 1, 1, 0 ), array( $ds_fields['field_edoc_filter']['required'], $ds_fields['field_edoc_filter']['save_terms'], $ds_fields['field_edoc_filter']['load_terms'], $ds_fields['field_edoc_filter']['add_term'] ) );
check( 'the file field takes PDFs only', 'pdf', $ds_fields['field_edoc_file']['mime_types'] );
check( 'new tab defaults on, download off', array( 1, 0 ), array( $ds_fields['field_edoc_new_tab']['default_value'], $ds_fields['field_edoc_download']['default_value'] ) );

// A saved document becomes a card.
$ds_filter = array( array( 'slug' => 'perf', 'name' => 'Performance evidence' ) );
$ds_card   = DocShelf_Content::card(
	array(
		'title'    => ' CWS ',
		'meta'     => array( 'doc_type' => 'Case study', 'doc_meta' => '15 pages', 'doc_new_tab' => '1', 'doc_download' => '1' ),
		'filters'  => $ds_filter,
		'file_url' => '/wp-content/uploads/cws.pdf',
		'cover_id' => '7',
	)
);
check( 'the title is trimmed', 'CWS', $ds_card['title'] );
check( 'the filter and its label travel with the card', array( 'perf', 'Performance evidence' ), array( $ds_card['key'], $ds_card['key_name'] ) );
check( 'the uploaded file is the link', '/wp-content/uploads/cws.pdf', $ds_card['url'] );
check( 'download works on our own file', true, $ds_card['download'] );
check( 'the cover id is a number', 7, $ds_card['cover_id'] );

$ds_share = DocShelf_Content::card(
	array(
		'title'    => 'Brochure',
		'meta'     => array( 'doc_url' => 'https://norrel.sharepoint.com/x.pdf', 'doc_download' => '1', 'doc_new_tab' => '0' ),
		'filters'  => array(),
		'file_url' => '/wp-content/uploads/old.pdf',
	)
);
check( 'a link wins over an uploaded file', 'https://norrel.sharepoint.com/x.pdf', $ds_share['url'] );
check( 'download is off for a link elsewhere', false, $ds_share['download'] );
check( 'new tab can be switched off', false, $ds_share['new_tab'] );
check( 'no filter is Other', array( 'other', 'Other' ), array( $ds_share['key'], $ds_share['key_name'] ) );

$ds_soon = DocShelf_Content::card( array( 'title' => 'Soon', 'meta' => array() ) );
check( 'neither file nor link: no url (Coming soon)', '', $ds_soon['url'] );
check( 'a never-saved new-tab switch is on', true, $ds_soon['new_tab'] );
check( 'no title, no card', null, DocShelf_Content::card( array( 'title' => '  ' ) ) );
check( 'garbage is no card', null, DocShelf_Content::card( 'x' ) );

check( 'chips in first-use order with their own labels', array( 'perf' => 'Performance evidence', 'other' => 'Other' ), DocShelf_Content::chips( array( $ds_card, $ds_share, $ds_card ) ) );
check( 'the link name', 'CWS, PDF, 15 pages, opens in a new tab', DocShelf_Content::link_label( $ds_card ) );
check( 'the link name without meta or new tab', 'Brochure, PDF', DocShelf_Content::link_label( $ds_share ) );
check( 'a filter key', 'press-kit', DocShelf_Content::key( ' Press  Kit! ' ) );

/**
 * The widget, handed documents instead of a database.
 */
class DocShelf_Render_Probe extends \ErudaToolkit\Modules\DocShelf\Widgets\Document_Shelf_Widget {

	/**
	 * @var array
	 */
	public $feed = array();

	/**
	 * @var array
	 */
	public $docs = array();

	/**
	 * @return array
	 */
	public function get_settings_for_display() {
		return $this->feed;
	}

	/**
	 * @param array $settings Settings.
	 * @return array
	 */
	protected function get_docs( $settings ) {
		return $this->docs;
	}

	/**
	 * @param array $settings Settings to render with.
	 * @param array $docs     Cards.
	 * @return string
	 */
	public function markup( $settings, $docs ) {
		$this->feed = $settings;
		$this->docs = $docs;

		ob_start();
		( new ReflectionMethod( $this, 'render' ) )->invoke( $this );

		return (string) ob_get_clean();
	}
}

$ds_cards = array();
foreach ( $ds_docs as $doc ) {
	$ds_cards[] = DocShelf_Content::card(
		array(
			'title'    => $doc['title'],
			'meta'     => array( 'doc_type' => $doc['type'], 'doc_desc' => $doc['desc'], 'doc_meta' => $doc['meta'] ),
			'filters'  => array( array( 'slug' => $doc['key'], 'name' => DocShelf_Content::filters()[ $doc['key'] ] ) ),
			'file_url' => $doc['url'],
			'cover_url' => 'c.webp',
		)
	);
}
$ds_cards[2]['url'] = '';

$ds     = new DocShelf_Render_Probe();
$ds_out = $ds->markup( array( 'show_chips' => 'yes', 'show_all' => 'yes' ), $ds_cards );

check( 'twelve cards', 12, substr_count( $ds_out, 'class="edoc__card' ) );
check( 'eleven are links', 11, substr_count( $ds_out, '<a class="edoc__card"' ) );
check( 'the one without a file is Coming soon, not a link', 1, substr_count( $ds_out, '<div class="edoc__card is-soon"' ) );
check( 'no dead links', 0, substr_count( $ds_out, 'href=""' ) );
check( 'links open a new tab safely', 11, substr_count( $ds_out, 'target="_blank" rel="noopener"' ) );
check( 'covers are decorative', 12, substr_count( $ds_out, 'alt=""' ) );
check( 'chips come from the filters, in order', 'all,white,product,industry,perf,company', implode( ',', ( preg_match_all( '/class="edoc__chip" data-seg="([a-z-]+)"/', $ds_out, $ds_m ) ? $ds_m[1] : array() ) ) );
check( 'All leads, pressed', 1, substr_count( $ds_out, 'data-seg="all" aria-pressed="true"' ) );
check( 'the hash prefix is on the root', true, false !== strpos( $ds_out, 'data-hash-prefix="docs-"' ) );

$ds_no_all = $ds->markup( array( 'show_chips' => 'yes', 'show_all' => '' ), $ds_cards );
check( 'without All the first filter is pressed', 1, substr_count( $ds_no_all, 'data-seg="white" aria-pressed="true"' ) );
check( 'and the other ten cards start hidden', 10, preg_match_all( '/edoc__card[^>]*\shidden/', $ds_no_all ) );
check( 'no documents, nothing on the page', '', trim( $ds->markup( array(), array() ) ) );


/* ------------------------------------------------------------- News --- */

require_once dirname( __DIR__ ) . '/modules/news/class-news-content.php';
require_once dirname( __DIR__ ) . '/modules/news/class-news-render.php';

use ErudaToolkit\Modules\News\News_Content;
use ErudaToolkit\Modules\News\News_Render;

check( 'three categories, in chip order', array( 'insights', 'updates', 'media' ), array_keys( News_Content::categories() ) );
check( 'each carries its content-doc H2', 'Customer and partner updates', News_Content::categories()['updates']['description'] );
check( 'six topics', array( 'Basics', 'Equipment', 'Fouling', 'Boilers', 'Monitoring', 'Efficiency' ), News_Content::topics() );

// The form.
$nw_group  = News_Content::field_group();
$nw_fields = array();
foreach ( $nw_group['fields'] as $field ) {
	$nw_fields[ $field['name'] ] = $field;
}
check( 'the form is on posts', 'post', $nw_group['location'][0][0]['value'] );
check( 'the eight fields of the plan', array( 'nw_audio', 'nw_audio_credit', 'nw_audio_quote', 'nw_featured', 'nw_layout', 'nw_related', 'nw_source_name', 'nw_source_url' ), ( function ( $n ) { sort( $n ); return $n; } )( array_keys( $nw_fields ) ) );
check( 'every post needs a related page', array( 1, array( 'page' ) ), array( $nw_fields['nw_related']['required'], $nw_fields['nw_related']['post_type'] ) );
check( 'layout choices', array( 'auto', 'image', 'audio' ), array_keys( $nw_fields['nw_layout']['choices'] ) );
check( 'the quote shows for an audio file or a Podcast card', array( 'field_enws_audio', 'field_enws_layout' ), array( $nw_fields['nw_audio_quote']['conditional_logic'][0][0]['field'], $nw_fields['nw_audio_quote']['conditional_logic'][1][0]['field'] ) );
check( 'no key collides with the other forms', array(), array_intersect( array_column( $nw_group['fields'], 'key' ), array_merge( array_column( \ErudaToolkit\Modules\CaseStudies\CaseStudies_Content::field_group()['fields'], 'key' ), array_column( \ErudaToolkit\Modules\DocShelf\DocShelf_Content::field_group()['fields'], 'key' ) ) ) );

// A post becomes a card.
$nw_make = function ( $id, $title, $date, $cat, $meta = array(), $audio = '' ) {
	return News_Content::card(
		array(
			'id'        => $id,
			'title'     => $title,
			'url'       => '/news/p' . $id . '/',
			'date'      => $date,
			'excerpt'   => 'Excerpt ' . $id,
			'cats'      => $cat ? array( array( 'slug' => $cat, 'name' => ucfirst( $cat ) ) ) : array(),
			'meta'      => $meta,
			'audio_url' => $audio,
			'image'     => '<img src="x.jpg" alt="" />',
		)
	);
};
$nw_bbc  = $nw_make( 1, 'BBC', '2023-05-02 09:00:00', 'media', array( 'nw_featured' => '1', 'nw_source_name' => 'BBC News' ) );
$nw_pod  = $nw_make( 4, 'Podcast', '2023-05-02 08:00:00', 'media', array( 'nw_source_name' => 'BBC Business Daily', 'nw_audio_quote' => '"We were looking…"', 'nw_audio_credit' => 'Matt Manfield' ), '/a.mp3' );
$nw_roi  = $nw_make( 2, 'ROI', '2025-11-20 16:18:06', 'insights' );
$nw_wel  = $nw_make( 3, 'Welcome', '2025-10-27 18:05:33', 'updates' );

check( 'the date reads like the wireframe', array( '20 Nov 2025', '2025-11-20' ), array( $nw_roi['date'], $nw_roi['datetime'] ) );
check( 'featured is read', array( true, false ), array( $nw_bbc['featured'], $nw_roi['featured'] ) );
check( 'type: source, podcast or article', array( 'BBC News', 'Podcast', 'Article' ), array( $nw_bbc['type'], $nw_pod['type'], $nw_roi['type'] ) );
check( 'an unknown layout is automatic', 'auto', $nw_make( 9, 'X', '2020-01-01', 'media', array( 'nw_layout' => 'giant' ) )['layout'] );
check( 'no title, no card', null, $nw_make( 9, ' ', '2020-01-01', 'media' ) );
check( 'no category, no pill', '', $nw_make( 9, 'X', '2020-01-01', '' )['cat_name'] );

// Which card each post gets.
$nw_link = $nw_make( 5, 'Podcast elsewhere', '2023-05-02 07:00:00', 'media', array( 'nw_layout' => 'audio', 'nw_source_url' => 'https://www.bbc.com/audio/play/w3ct4n3g', 'nw_source_name' => 'BBC Business Daily' ) );
check( 'an audio file makes a podcast card, the rest photo cards', array( 'image', 'image', 'image', 'audio' ), News_Content::variants( array( $nw_bbc, $nw_roi, $nw_wel, $nw_pod ) ) );
check( 'a Podcast card with only a Source link is a podcast card', array( 'audio' ), News_Content::variants( array( $nw_link ) ) );
check( 'and says Podcast', 'Podcast', $nw_link['type'] );
check( 'it keeps the link for the Listen button', 'https://www.bbc.com/audio/play/w3ct4n3g', $nw_link['source_url'] );
$nw_forced = $nw_roi;
$nw_forced['layout'] = 'audio';
check( 'Podcast with nothing to play or open falls back to a photo card', array( 'image' ), News_Content::variants( array( $nw_forced ) ) );
$nw_forced = $nw_pod;
$nw_forced['layout'] = 'image';
check( 'Photo card always wins', array( 'image' ), News_Content::variants( array( $nw_forced ) ) );
check( 'the old "Big photo" choice reads as a photo card', 'image', $nw_make( 9, 'X', '2020-01-01', 'media', array( 'nw_layout' => 'wide' ) )['layout'] );

$nw_wave = News_Content::waveform( 3133 );
check( 'a waveform of 36 bars', 36, count( $nw_wave ) );
check( 'bars between 22% and 92%', true, min( $nw_wave ) >= 22 && max( $nw_wave ) <= 92 );
check( 'the same post gets the same waveform', $nw_wave, News_Content::waveform( 3133 ) );
check( 'another post gets another', true, $nw_wave !== News_Content::waveform( 3131 ) );

check( 'chips in the plan order, others after, never Uncategorized', array( 'insights' => 'Insights', 'updates' => 'Updates', 'media' => 'Media', 'awards' => 'Awards' ), News_Content::chips( array( array( 'slug' => 'awards', 'name' => 'Awards' ), array( 'slug' => 'media', 'name' => 'Media' ), array( 'slug' => 'uncategorized', 'name' => 'Uncategorized' ), array( 'slug' => 'insights', 'name' => 'Insights' ), array( 'slug' => 'updates', 'name' => 'Updates' ) ) ) );
check( 'page size clamps', array( 1, 24, 9, 9 ), array( News_Content::per_page( 0 ), News_Content::per_page( 99 ), News_Content::per_page( 'x' ), News_Content::per_page( null ) ) );

// The markup.
$nw_html = News_Render::grid_cards( array( $nw_bbc, $nw_roi, $nw_wel, $nw_link, $nw_pod ) );
check( 'three photo cards, two podcast cards, no big card', array( 3, 2, 0 ), array( substr_count( $nw_html, 'enws-card--image' ), substr_count( $nw_html, 'enws-card--audio' ), substr_count( $nw_html, 'enws-card--wide' ) ) );
check( 'cards carry their category for the chips', 3, substr_count( $nw_html, 'data-cat="media"' ) );
check( 'a photo card links to its post', true, false !== strpos( $nw_html, '<a class="enws-card enws-card--image" href="/news/p1/"' ) );
check( 'date and source on a photo card', true, false !== strpos( $nw_html, '<time datetime="2023-05-02">2 May 2023</time> · BBC News' ) );
check( 'a podcast card is not one big link (it holds a player)', true, false !== strpos( $nw_html, '<article class="enws-card enws-card--audio"' ) );
check( 'with a file, the player plays it', true, 1 === preg_match( '#<div class="enws-player" data-audio-src="/a\.mp3"[^>]*>.*<button type="button" class="enws-player__btn" aria-label="Play: Podcast">.*<input class="enws-player__seek" type="range"[^>]*aria-label="Position in Podcast" />.*<audio preload="none" src="/a\.mp3"></audio></div>#s', $nw_html ) );
check( 'without one, the player opens the episode page', true, false !== strpos( $nw_html, '<a class="enws-player enws-player--link" href="https://www.bbc.com/audio/play/w3ct4n3g" target="_blank" rel="noopener" data-context="grid" aria-label="Listen on BBC Business Daily: Podcast elsewhere (opens in a new tab)">' ) );
check( 'and the Listen button goes there too', true, false !== strpos( $nw_html, '<a class="enws-listen" href="https://www.bbc.com/audio/play/w3ct4n3g" target="_blank" rel="noopener">Listen on BBC Business Daily <span aria-hidden="true">↗</span></a>' ) );
check( 'no Listen button without a link', 1, substr_count( $nw_html, 'class="enws-listen"' ) );
check( 'the waveform: lit and unlit rows of 36 bars', 2 * 2 * 36, substr_count( $nw_html, '<i style="--h:' ) );
check( 'the quote gets one set of curly quotes', true, false !== strpos( $nw_html, '<blockquote>“We were looking…”<cite>Matt Manfield</cite></blockquote>' ) );
check( 'the podcast pill', 2, substr_count( $nw_html, '>Media · Podcast</span>' ) );
check( 'the Listen wording can change', true, false !== strpos( News_Render::grid_cards( array( $nw_link ), array( 'listen' => 'Hear it on %s' ) ), 'Hear it on BBC Business Daily' ) );

$GLOBALS['eruda_test_filters']['eruda_news_audio_player'] = function ( $html ) {
	return '<div class="robiu-player"></div>';
};
check( 'a player can be replaced through the filter', true, false !== strpos( News_Render::player( $nw_pod, 'source', News_Render::labels() ), 'robiu-player' ) );
unset( $GLOBALS['eruda_test_filters']['eruda_news_audio_player'] );

$nw_car = News_Render::carousel_card( $nw_link, 'Read' );
check( 'a carousel podcast card: a Podcast pill and no player', array( true, false ), array( false !== strpos( $nw_car, '<i>Podcast</i>' ), false !== strpos( $nw_car, 'enws-player' ) ) );

check( 'the press defaults are the three old tiles', array( 'BBC News', 'Forbes', 'Premier Construction' ), ( function () {
	require_once dirname( __DIR__ ) . '/modules/news/widgets/class-press-quotes-widget.php';
	return array_column( \ErudaToolkit\Modules\News\Widgets\Press_Quotes_Widget::default_quotes(), 'outlet' );
} )() );
check( 'only the BBC quote has a link so far', array( 'https://www.bbc.com/news/business-65328579', '', '' ), array_map( function ( $q ) { return $q['link']['url']; }, \ErudaToolkit\Modules\News\Widgets\Press_Quotes_Widget::default_quotes() ) );


// No widget may declare the same control id twice: Elementor keeps one, and
// a second control with the same id silently takes the first's default.
foreach ( glob( dirname( __DIR__ ) . '/modules/*/widgets/*.php' ) as $nw_file ) {
	$nw_src = (string) file_get_contents( $nw_file );
	// Lists of settings looped into controls count too, but only where the
	// loop uses the list's keys as the ids unchanged ($id, not 'colour_' . $key).
	$nw_word_ids = array( 1 => array() );
	if ( preg_match( '/add_(?:responsive_)?control\(\s*\$id\s*,/', $nw_src ) ) {
		preg_match_all( "/^\t{3}'([a-z_0-9]+)'\s*=>\s*array\(\s*esc_html__\(/m", $nw_src, $nw_word_ids );
	}
	// Widget-level controls only: a repeater's fields have their own ids.
	preg_match_all( "/\$this->add_(?:responsive_)?control\(\s*'([a-z_0-9]+)'/", $nw_src, $nw_ctrl_ids );
	$nw_ids  = array_merge( $nw_word_ids[1], $nw_ctrl_ids[1] );
	$nw_dups = array_keys( array_filter( array_count_values( $nw_ids ), function ( $n ) { return $n > 1; } ) );
	check( basename( $nw_file ) . ' declares each control id once', array(), $nw_dups );
}


/* ------------------------------------------ Journey Timeline + Chain --- */

require_once dirname( __DIR__ ) . '/modules/journey/class-journey-content.php';
require_once dirname( __DIR__ ) . '/modules/chain/class-chain-content.php';
require_once dirname( __DIR__ ) . '/modules/journey/widgets/class-journey-timeline-widget.php';
require_once dirname( __DIR__ ) . '/modules/chain/widgets/class-company-chain-widget.php';

use ErudaToolkit\Modules\Journey\Journey_Content;
use ErudaToolkit\Modules\Chain\Chain_Content;

check( 'three milestones, verbatim', array( '2016 Invented in Sweden', '2021 Into industry', '2025 North America' ), array_map( function ( $i ) { return $i['year'] . ' ' . $i['title']; }, Journey_Content::default_items() ) );
check( 'only the last is current', array( false, false, true ), array_column( Journey_Content::default_items(), 'current' ) );
$jn = Journey_Content::build( array(
	array( 'year' => ' 1999 ', 'title' => 'A', 'text' => 'x', 'current' => 'yes', 'link' => array( 'url' => '/a/', 'is_external' => 'on' ) ),
	array( 'year' => '', 'title' => '' ),
	array( 'title' => 'No year' ),
) );
check( 'a row needs a year or a title', 2, count( $jn ) );
check( 'fields are read and trimmed', array( '1999', true, '/a/', true ), array( $jn[0]['year'], $jn[0]['current'], $jn[0]['link'], $jn[0]['external'] ) );
check( 'draw time from a slider', 900, Journey_Content::duration( array( 'size' => 900 ) ) );
check( 'draw time is clamped', array( 300, 4000, 1200 ), array( Journey_Content::duration( 10 ), Journey_Content::duration( 99999 ), Journey_Content::duration( 'slow' ) ) );

/**
 * A widget with settings pushed in.
 */
class Journey_Render_Probe extends \ErudaToolkit\Modules\Journey\Widgets\Journey_Timeline_Widget {
	/** @var array */
	public $feed = array();
	/** @return array */
	public function get_settings_for_display() {
		return $this->feed;
	}
	/**
	 * @param array $s Settings.
	 * @return string
	 */
	public function markup( $s ) {
		$this->feed = $s;
		ob_start();
		( new ReflectionMethod( $this, 'render' ) )->invoke( $this );
		return (string) ob_get_clean();
	}
}
$jn_items = array();
foreach ( Journey_Content::default_items() as $it ) {
	$jn_items[] = array( 'year' => $it['year'], 'title' => $it['title'], 'text' => $it['text'], 'current' => $it['current'] ? 'yes' : '' );
}
$jn_html = ( new Journey_Render_Probe() )->markup( array( 'items' => $jn_items, 'animate' => 'yes', 'pulse' => 'yes', 'duration' => array( 'size' => 1200 ), 'list_label' => 'Timeline' ) );
check( 'an ordered list of three', array( 1, 3 ), array( substr_count( $jn_html, '<ol class="ejny ejny--animate ejny--pulse" style="--ejny-dur:1200ms" aria-label="Timeline">' ), substr_count( $jn_html, '<li class="ejny__item' ) ) );
check( 'only list items inside the list', 0, preg_match( '#<ol[^>]*>\s*<(?!li)#', $jn_html ) );
check( 'the current step is marked', 1, substr_count( $jn_html, 'class="ejny__item is-current" aria-current="step"' ) );
check( 'no rows, nothing', '', trim( ( new Journey_Render_Probe() )->markup( array() ) ) );

check( 'three chain cards, verbatim', array( 'Enjay Systems', 'Norrel Inc.', 'Your facility' ), array_column( Chain_Content::default_items(), 'name' ) );
check( 'Norrel is the highlighted one', array( false, true, false ), array_column( Chain_Content::default_items(), 'highlight' ) );
$ch_cards = Chain_Content::build( array(
	array( 'label' => 'A', 'name' => ' One ', 'highlight' => '', 'logo' => array( 'url' => 'l.svg' ) ),
	array( 'label' => 'B' ),
	array( 'name' => 'Two', 'highlight' => 'yes', 'link' => array( 'url' => '/two/' ) ),
) );
check( 'a card needs a name', array( 'One', 'Two' ), array_column( $ch_cards, 'name' ) );
check( 'columns: cards with an arrow between, the highlight wider', 'minmax(0, 1fr) auto minmax(0, 1.15fr)', Chain_Content::columns( $ch_cards ) );
check( 'stack width from a slider, clamped', array( 600, 240, 1200, 520 ), array( Chain_Content::stack_at( array( 'size' => 600 ) ), Chain_Content::stack_at( 5 ), Chain_Content::stack_at( 5000 ), Chain_Content::stack_at( null ) ) );

/**
 * A widget with settings pushed in.
 */
class Chain_Render_Probe extends \ErudaToolkit\Modules\Chain\Widgets\Company_Chain_Widget {
	/** @var array */
	public $feed = array();
	/** @return array */
	public function get_settings_for_display() {
		return $this->feed;
	}
	/**
	 * @param array $s Settings.
	 * @return string
	 */
	public function markup( $s ) {
		$this->feed = $s;
		ob_start();
		( new ReflectionMethod( $this, 'render' ) )->invoke( $this );
		return (string) ob_get_clean();
	}
}
$ch_items = array();
foreach ( Chain_Content::default_items() as $it ) {
	$ch_items[] = array( 'label' => $it['label'], 'name' => $it['name'], 'sub' => $it['sub'], 'highlight' => $it['highlight'] ? 'yes' : '' );
}
$ch_html = ( new Chain_Render_Probe() )->markup( array( 'items' => $ch_items, 'animate' => 'yes', 'stack_at' => array( 'size' => 520 ), 'chain_label' => 'How the companies connect' ) );
check( 'three cards and two arrows', array( 3, 2 ), array( substr_count( $ch_html, 'role="listitem"' ), substr_count( $ch_html, 'class="echn__arrow' ) ) );
check( 'the entrance order: card 0, arrow 1, card 2, arrow 3, card 4', array( '0', '1', '2', '3', '4' ), ( preg_match_all( '/--echn-i:(\d)/', $ch_html, $m ) ? $m[1] : array() ) );
check( 'arrows are hidden from screen readers', 2, substr_count( $ch_html, '" aria-hidden="true"><svg' ) );
check( 'the stack width travels to the script', 1, substr_count( $ch_html, 'data-stack-at="520"' ) );
check( 'the highlighted card', 1, substr_count( $ch_html, 'class="echn__card is-hi"' ) );
check( 'no cards, nothing', '', trim( ( new Chain_Render_Probe() )->markup( array() ) ) );


/* ------------------------------------------------------ Award Wall --- */

require_once dirname( __DIR__ ) . '/modules/awards/class-awards-content.php';
require_once dirname( __DIR__ ) . '/modules/awards/widgets/class-award-wall-widget.php';

use ErudaToolkit\Modules\Awards\Awards_Content;

$aw = Awards_Content::default_items();
check( 'eight awards ship', 8, count( $aw ) );
check( 'in date order, as the awards page lists them', array( '2018', '2019', '2019', '2020', '2020', '2020', '2020', '2022' ), array_column( $aw, 'year' ) );
check( 'Nordic stays 2019 until the client says otherwise', '2019', $aw[1]['year'] );
check( 'only Perpetuum is a dark badge', array( 'Perpetuum Energy Efficiency Prize' ), array_values( array_column( array_filter( $aw, function ( $a ) { return $a['dark']; } ), 'name' ) ) );
foreach ( $aw as $a ) {
	check( "the {$a['file']} badge ships", true, is_file( dirname( __DIR__ ) . '/' . Awards_Content::BADGE_DIR . $a['file'] ) );
}

$aw_cards = Awards_Content::build( array(
	array( 'name' => ' A ', 'year' => '2021', 'dark' => 'yes', 'badge' => array( 'url' => 'a.webp', 'id' => '4' ), 'link' => array( 'url' => '/a/', 'is_external' => 'on' ) ),
	array( 'year' => '2030' ),
	array( 'name' => 'B', 'year' => 'Spring 2016' ),
	array( 'name' => 'C', 'year' => 'soon' ),
) );
check( 'a card needs a name', array( 'A', 'B', 'C' ), array_column( $aw_cards, 'name' ) );
check( 'fields are read', array( true, 4, '/a/', true ), array( $aw_cards[0]['dark'], $aw_cards[0]['badge_id'], $aw_cards[0]['link'], $aw_cards[0]['external'] ) );
check( 'the range comes from the years found, joined so it never breaks', "2016\u{2060}–\u{2060}2021", Awards_Content::year_range( $aw_cards ) );
check( 'the shipped range', "2018\u{2060}–\u{2060}2022", Awards_Content::year_range( $aw ) );
check( 'one year is just the year', '2021', Awards_Content::year_range( array( $aw_cards[0] ) ) );
check( 'no years, no range', '', Awards_Content::year_range( array( $aw_cards[2] ) ) );
check( 'junk in the list is skipped', '', Awards_Content::year_range( array( null, 'x' ) ) );
check( 'the number is the count', 8, Awards_Content::number( 'count', 99, 8 ) );
check( 'or typed', 12, Awards_Content::number( 'manual', '12', 8 ) );
check( 'a typed nonsense falls back to the count', 8, Awards_Content::number( 'manual', 'lots', 8 ) );
check( 'the line fills its tokens', 'awards for Lepido, 2018–2022 (8)', Awards_Content::line( 'awards for Lepido, {years} ({count})', '2018–2022', 8 ) );
check( 'an empty range leaves no dangling comma', 'awards for Lepido', Awards_Content::line( 'awards for Lepido, {years}', '', 8 ) );

/**
 * A widget with settings pushed in.
 */
class Awards_Render_Probe extends \ErudaToolkit\Modules\Awards\Widgets\Award_Wall_Widget {
	/** @var array */
	public $feed = array();
	/** @return array */
	public function get_settings_for_display() {
		return $this->feed;
	}
	/**
	 * @param array $s Settings.
	 * @return string
	 */
	public function markup( $s ) {
		$this->feed = $s;
		ob_start();
		( new ReflectionMethod( $this, 'render' ) )->invoke( $this );
		return (string) ob_get_clean();
	}
}
$aw_items = array();
foreach ( $aw as $a ) {
	$aw_items[] = array( 'badge' => array( 'url' => 'x/' . $a['file'] ), 'year' => $a['year'], 'name' => $a['name'], 'detail' => $a['detail'], 'dark' => $a['dark'] ? 'yes' : '' );
}
$aw_html = ( new Awards_Render_Probe() )->markup( array( 'items' => $aw_items, 'show_lead' => 'yes', 'number_mode' => 'count', 'line' => 'awards, {years}', 'animate' => 'yes' ) );
check( 'the count is printed and handed to the script', 1, substr_count( $aw_html, '<b class="eaw__num" data-to="8">8</b>' ) );
check( 'eight cards in an ordered list', array( 1, 8 ), array( substr_count( $aw_html, '<ol class="eaw__grid">' ), substr_count( $aw_html, '<li class="eaw__item"' ) ) );
check( 'one dark card', 1, substr_count( $aw_html, 'class="eaw__card is-dark"' ) );
check( 'badges carry their award as alt text', 1, substr_count( $aw_html, 'alt="WWF Climate Solver badge"' ) );
$aw_nolead = ( new Awards_Render_Probe() )->markup( array( 'items' => $aw_items, 'show_lead' => '' ) );
check( 'the number can be switched off', array( 0, 1 ), array( substr_count( $aw_nolead, 'eaw__lead' ), substr_count( $aw_nolead, 'eaw--no-lead' ) ) );
check( 'no awards, nothing', '', trim( ( new Awards_Render_Probe() )->markup( array() ) ) );

$aw_linked = Awards_Content::build( array( array( 'name' => 'S', 'about_link' => array( 'url' => ' https://a.example/label ', 'is_external' => 'on' ), 'entry_link' => array( 'url' => '' ) ) ) );
check( 'an about link is read, an empty one is not', array( 'https://a.example/label', true, null ), array( $aw_linked[0]['about']['url'], $aw_linked[0]['about']['external'], $aw_linked[0]['entry'] ) );
$aw_links_html = ( new Awards_Render_Probe() )->markup( array(
	'items' => array(
		array( 'name' => 'Solar', 'link' => array( 'url' => '/card/' ), 'about_link' => array( 'url' => 'https://a.example/label', 'is_external' => 'on' ), 'entry_link' => array( 'url' => 'https://a.example/lepido', 'is_external' => 'on' ) ),
		array( 'name' => 'Plain', 'link' => array( 'url' => '/whole/' ) ),
	),
	'about_text' => 'What is this award?',
	'entry_text' => 'See the award',
) );
check( 'links under a card, in order, opening a new tab', 1, preg_match( '#class="eaw__links">\s*<a class="eaw__link eaw__link--about" href="https://a.example/label" target="_blank" rel="noopener">What is this award\?.*?<a class="eaw__link eaw__link--entry" href="https://a.example/lepido" target="_blank" rel="noopener">See the award#s', $aw_links_html ) );
check( 'a card with links under it is not itself a link', array( 0, 1 ), array( substr_count( $aw_links_html, 'href="/card/"' ), substr_count( $aw_links_html, '<a class="eaw__card" href="/whole/"' ) ) );
check( 'a link with no words is left out', 0, substr_count( ( new Awards_Render_Probe() )->markup( array( 'items' => array( array( 'name' => 'S', 'about_link' => array( 'url' => 'https://a.example/' ) ) ), 'about_text' => ' ' ) ), 'eaw__links' ) );

/* ---------------------------------------- Element List, Annotated Mark --- */

require_once dirname( __DIR__ ) . '/modules/elements/class-elements-content.php';
require_once dirname( __DIR__ ) . '/modules/elements/widgets/class-element-list-widget.php';
require_once dirname( __DIR__ ) . '/modules/elements/widgets/class-annotated-mark-widget.php';

use ErudaToolkit\Modules\Elements\Elements_Content;

$el = Elements_Content::default_items();
check( 'four elements ship, in the About order', array( 'air', 'fire', 'water', 'earth' ), array_column( $el, 'key' ) );
check( 'every default icon exists', true, count( array_intersect( array_column( $el, 'icon' ), array_keys( Elements_Content::icons() ) ) ) === 4 );
check( 'one label in each corner', array( 'bl', 'br', 'tl', 'tr' ), ( function ( $c ) { sort( $c ); return $c; } )( array_column( $el, 'corner' ) ) );
check( 'the mark ships', true, is_file( dirname( __DIR__ ) . '/' . Elements_Content::LOGO ) );
check( 'keys are cleaned', 'fire-heat', Elements_Content::key( ' Fire & Heat ' ) );
check( 'a key falls back', 'x', Elements_Content::key( '!!', 'x' ) );
check( 'only hex colours reach a style', array( '#E8823F', '', '' ), array( Elements_Content::colour( '#E8823F' ), Elements_Content::colour( 'red;background:url(x)' ), Elements_Content::colour( array() ) ) );
check( 'percent reads a slider and clamps', array( 42.5, 100.0, 0.0, 7.0 ), array( Elements_Content::percent( array( 'size' => 42.5 ), 1 ), Elements_Content::percent( 140, 1 ), Elements_Content::percent( -3, 1 ), Elements_Content::percent( array( 'size' => '' ), 7 ) ) );

$el_built = Elements_Content::build( array(
	array( 'name' => 'Fire', 'key' => 'fire' ),
	array( 'name' => 'Fire again', 'key' => 'fire' ),
	array( 'name' => '' ),
	array( 'name' => 'Wind Power', 'corner' => 'nonsense', 'icon' => 'nope' ),
	'junk',
) );
check( 'nameless and junk rows are skipped', 3, count( $el_built ) );
check( 'clashing keys are made unique, empty keys come from the name', array( 'fire', 'fire-2', 'wind-power' ), array_column( $el_built, 'key' ) );
check( 'a bad corner and icon fall back', array( 'tl', '' ), array( $el_built[2]['corner'], $el_built[2]['icon'] ) );
check( 'the guessed line: tag edge, elbow, dot', 'M16 21.2 L30.3 21.2 L42.1 39.6', Elements_Content::guess_path( Elements_Content::build( array( $el[1] ) )[0] ) );
check( 'right-hand labels come in from the right', 'M84 13.5 L69.7 13.5 L61.8 28.1', Elements_Content::guess_path( Elements_Content::build( array( $el[2] ) )[0] ) );

/**
 * Widgets with settings pushed in.
 */
trait Elements_Render_Feed {
	/** @var array */
	public $feed = array();
	/** @return array */
	public function get_settings_for_display() {
		return $this->feed;
	}
	/**
	 * @param array $s Settings.
	 * @return string
	 */
	public function markup( $s ) {
		$this->feed = $s;
		ob_start();
		( new ReflectionMethod( $this, 'render' ) )->invoke( $this );
		return (string) ob_get_clean();
	}
}
class Element_List_Probe extends \ErudaToolkit\Modules\Elements\Widgets\Element_List_Widget {
	use Elements_Render_Feed;
}
class Annotated_Mark_Probe extends \ErudaToolkit\Modules\Elements\Widgets\Annotated_Mark_Widget {
	use Elements_Render_Feed;
}

$el_list = ( new Element_List_Probe() )->markup( array( 'items' => $el, 'link_group' => 'logo-elements', 'cycle' => 'yes' ) );
check( 'the list joins its group and cycles when asked', 1, substr_count( $el_list, '<ol class="eel" data-link-group="logo-elements" data-cycle="3000">' ) );
check( 'four focusable rows, keyed and coloured', 4, preg_match_all( '/<li class="eel__row" data-key="[a-z]+" tabindex="0" style="--eel-c:#[0-9A-F]{6}">/', $el_list ) );
check( 'descriptions verbatim', 1, substr_count( $el_list, 'recovering waste heat and transforming it into reusable heat energy' ) );
check( 'no cycling unless asked', 0, substr_count( ( new Element_List_Probe() )->markup( array( 'items' => $el ) ), 'data-cycle' ) );
check( 'an empty group falls back to the shared one', 1, substr_count( ( new Element_List_Probe() )->markup( array( 'items' => $el, 'link_group' => '  ' ) ), 'data-link-group="logo-elements"' ) );

$el_mark_items = array();
foreach ( $el as $e ) {
	$el_mark_items[] = array_merge( $e, array( 'tag_y' => array( 'unit' => '%', 'size' => $e['tag_y'] ), 'dot_x' => array( 'unit' => '%', 'size' => $e['dot_x'] ), 'dot_y' => array( 'unit' => '%', 'size' => $e['dot_y'] ) ) );
}
$el_mark = ( new Annotated_Mark_Probe() )->markup( array( 'items' => $el_mark_items, 'link_group' => 'logo-elements', 'logo' => array( 'url' => 'x/mark.webp' ), 'logo_alt' => 'ThermStar logo mark', 'rings' => 'yes', 'glow' => '', 'animate' => 'yes' ) );
check( 'the mark joins the same group', 1, substr_count( $el_mark, 'class="eam eam--rings eam--animate" data-link-group="logo-elements"' ) );
check( 'a line, a dot and a focusable tag per element', array( 4, 4, 4 ), array( substr_count( $el_mark, '<path data-key=' ), substr_count( $el_mark, '<span class="eam__dot" data-key=' ), substr_count( $el_mark, 'tabindex="0"' ) ) );
check( 'the fire dot sits where the wireframe put it', 1, substr_count( $el_mark, 'left:42.1%;top:39.6%' ) );
check( 'the logo carries its alt', 1, substr_count( $el_mark, 'alt="ThermStar logo mark"' ) );
check( 'no glow, no rings, when switched off', array( 0, 0 ), ( function ( $h ) { return array( substr_count( $h, 'eam--glow' ), substr_count( $h, 'eam__rings' ) ); } )( ( new Annotated_Mark_Probe() )->markup( array( 'items' => $el_mark_items, 'logo' => array( 'url' => 'x' ) ) ) ) );
check( 'no logo and no labels, nothing', '', trim( ( new Annotated_Mark_Probe() )->markup( array() ) ) );
check( 'no rows, no list', '', trim( ( new Element_List_Probe() )->markup( array() ) ) );

/* -------------------------------------------------- Process Stepper --- */

require_once dirname( __DIR__ ) . '/modules/process/class-process-content.php';
require_once dirname( __DIR__ ) . '/modules/process/widgets/class-process-stepper-widget.php';

use ErudaToolkit\Modules\Process\Process_Content;

$ps = Process_Content::default_items();
check( 'eight stages ship, in order', array( 'Opportunity screening', 'Technical data review', 'Preliminary assessment', 'Configuration', 'Proposal', 'Implementation coordination', 'Commissioning', 'Measurement' ), array_column( $ps, 'title' ) );
check( 'only the first is the start', array( true, false, false, false, false, false, false, false ), array_column( $ps, 'start' ) );
check( 'four stages link to their service pages', array( '/services/thermal-energy-opportunity-screen/', '/services/technical-data-review/', '/services/configuration-implementation-verification/', '/heat-recovery-systems/thermstar-power-intelligence/' ), array_values( array_filter( array_column( $ps, 'link' ) ) ) );

$ps_built = Process_Content::build( array(
	array( 'title' => 'One' ),
	array( 'title' => '' ),
	array( 'title' => 'Two', 'number' => 'B', 'link' => array( 'url' => '/x/', 'is_external' => 'on' ), 'link_text' => 'Go', 'start' => 'yes' ),
	array( 'title' => 'Three' ),
	'junk',
) );
check( 'untitled rows and junk are skipped', 3, count( $ps_built ) );
check( 'numbers count the stages kept; a typed one wins', array( '01', 'B', '03' ), array_column( $ps_built, 'number' ) );
check( 'links read the URL control', array( '/x/', true, 'Go' ), array( $ps_built[1]['link']['url'], $ps_built[1]['link']['external'], $ps_built[1]['link_text'] ) );
check( 'link text defaults', 'Learn more →', $ps_built[0]['link_text'] );
check( 'start reads the switcher', array( false, true, false ), array_column( $ps_built, 'start' ) );
check( 'initial: the start stage when not typed', 1, Process_Content::initial( '', $ps_built ) );
check( 'initial: a typed stage, 1-based, clamped', array( 0, 2, 2 ), array( Process_Content::initial( 1, $ps_built ), Process_Content::initial( 3, $ps_built ), Process_Content::initial( 99, $ps_built ) ) );
check( 'initial: no start, the first', 0, Process_Content::initial( null, Process_Content::build( array( array( 'title' => 'x' ) ) ) ) );
check( 'interval in ms, kept readable', array( 4000, 2000, 15000, 2500 ), array( Process_Content::interval( null ), Process_Content::interval( 0.5 ), Process_Content::interval( 60 ), Process_Content::interval( array( 'size' => 2.5 ) ) ) );
check( 'breakpoints default and stay in order', array( array( 900, 560 ), array( 700, 700 ) ), array( Process_Content::breakpoints( null, null ), Process_Content::breakpoints( array( 'size' => 500 ), array( 'size' => 700 ) ) ) );

/**
 * A widget with settings pushed in.
 */
class Process_Render_Probe extends \ErudaToolkit\Modules\Process\Widgets\Process_Stepper_Widget {
	/** @var array */
	public $feed = array();
	/** @return array */
	public function get_settings_for_display() {
		return $this->feed;
	}
	/** @return string */
	public function get_id() {
		return 'ab12';
	}
	/**
	 * @param array $s Settings.
	 * @return string
	 */
	public function markup( $s ) {
		$this->feed = $s;
		ob_start();
		( new ReflectionMethod( $this, 'render' ) )->invoke( $this );
		return (string) ob_get_clean();
	}
}
$ps_items = array();
foreach ( $ps as $p ) {
	$ps_items[] = array( 'title' => $p['title'], 'text' => $p['text'], 'link' => array( 'url' => $p['link'] ), 'start' => $p['start'] ? 'yes' : '' );
}
$ps_base = array( 'items' => $ps_items, 'badge' => 'You start here', 'fallback_text' => 'Request an Assessment', 'fallback_link' => array( 'url' => '/request-assessment/' ), 'animate' => 'yes' );
$ps_html = ( new Process_Render_Probe() )->markup( $ps_base );
check( 'the stepper carries its count, pick and breakpoints', 1, substr_count( $ps_html, 'class="eps eps--animate" id="eps-ab12" data-mode="h" data-scroll-below="900" data-vertical-below="560" style="--eps-n:8;--eps-k:0"' ) );
check( 'eight stage buttons, one in the tab order, one current', array( 8, 1, 1 ), array( substr_count( $ps_html, '<button type="button" class="eps__stage"' ), substr_count( $ps_html, 'tabindex="0"' ), substr_count( $ps_html, 'aria-current="step"' ) ) );
check( 'one slide shown, seven hidden', array( 8, 7 ), array( substr_count( $ps_html, 'class="eps__slide' ), substr_count( $ps_html, ' hidden>' ) ) );
check( 'the panel is a polite live region', 1, substr_count( $ps_html, '<div class="eps__panel" aria-live="polite">' ) );
check( 'the badge only on the start stage', 1, substr_count( $ps_html, '<span class="eps__badge">You start here</span>' ) );
check( 'own links, in the panel and the vertical rows', 8, substr_count( $ps_html, 'class="eps__link" href=' ) );
check( 'the quiet fallback on the other four, twice each', 8, substr_count( $ps_html, '<a class="eps__link eps__link--quiet" href="/request-assessment/">Request an Assessment</a>' ) );
check( 'the layout is picked before first paint', 1, substr_count( $ps_html, "<script>(function(r){var w=r&&r.clientWidth;" ) );
$ps_nofb = ( new Process_Render_Probe() )->markup( array_merge( $ps_base, array( 'fallback_text' => '', 'initial' => 3, 'auto' => 'yes', 'interval' => array( 'size' => 6 ) ) ) );
check( 'no fallback: those slides go wide, no button', array( 4, 0 ), array( substr_count( $ps_nofb, 'eps__slide eps__slide--wide' ), substr_count( $ps_nofb, 'eps__link--quiet' ) ) );
check( 'opens on the typed stage, earlier ones done', array( 1, 2 ), array( substr_count( $ps_nofb, '--eps-k:2"' ), substr_count( $ps_nofb, ' is-done"' ) ) );
check( 'auto-advance hands its pace to the script', 1, substr_count( $ps_nofb, 'data-auto="6000"' ) );
check( 'no stages, nothing', '', trim( ( new Process_Render_Probe() )->markup( array() ) ) );
check( 'one stage: no line', 1, substr_count( ( new Process_Render_Probe() )->markup( array( 'items' => array( $ps_items[0] ) ) ), 'eps--single' ) );

/* -------------------------------------------------- Assessment Form --- */

require_once dirname( __DIR__ ) . '/modules/assess/class-assess-content.php';
foreach ( array(
	'wp_strip_all_tags' => 'function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); }',
	'sanitize_email'    => 'function sanitize_email( $e ) { return filter_var( trim( (string) $e ), FILTER_SANITIZE_EMAIL ); }',
	'is_email'          => 'function is_email( $e ) { return false !== filter_var( $e, FILTER_VALIDATE_EMAIL ); }',
	'esc_url_raw'       => 'function esc_url_raw( $u ) { return filter_var( (string) $u, FILTER_SANITIZE_URL ); }',
) as $fn => $code ) {
	if ( ! function_exists( $fn ) ) {
		eval( $code ); // phpcs:ignore Squiz.PHP.Eval
	}
}

use ErudaToolkit\Modules\Assess\Assess_Content;

// Process air recovers 50–70%: 1.08 × 4,000 × 170 × 4,160 h = 3,055 MMBtu of exhaust heat a year.
$ae = Assess_Content::estimate( array( 'temp' => 230, 'cfm' => 4000, 'hours' => 16, 'days' => 5, 'uses' => array( 'process-air' ) ), 1.0 );
check( 'estimate: heat recovered, two significant figures', array( 1500, 2100 ), $ae['mmbtu'] );
check( 'estimate: dollars a year at the set gas price', array( 19000, 27000 ), $ae['dollars'] );
check( 'estimate: CO2 avoided', array( 101.2, 141.7 ), $ae['tco2'] );
check( 'estimate: operating hours over 52 weeks', 4160, $ae['hours'] );
check( 'estimate: the share used is reported', array( 50, 70 ), $ae['share'] );
check( 'each use has the client\'s range', array( array( 0.5, 0.7 ), array( 0.3, 0.5 ), array( 0.3, 0.5 ), array( 0.45, 0.65 ), array( 0.2, 0.4 ), array( 0.3, 0.5 ) ), array_values( Assess_Content::shares() ) );
check( 'every use offered has a range', array_keys( Assess_Content::uses() ), array_keys( Assess_Content::shares() ) );
check( 'several uses: lowest low, highest high', array( 0.2, 0.65 ), Assess_Content::share( array( 'space', 'boiler' ) ) );
check( 'nothing picked counts as not sure', array( 0.3, 0.5 ), Assess_Content::share( array() ) );
check( 'unknown uses are ignored', array( 0.45, 0.65 ), Assess_Content::share( array( 'boiler', 'bogus' ) ) );
check( 'space heating alone runs all year at its own range', array( 4160, array( 20, 40 ) ), array_values( array_intersect_key( Assess_Content::estimate( array( 'temp' => 230, 'cfm' => 4000, 'hours' => 16, 'days' => 5, 'uses' => array( 'space' ) ), 1.0 ), array_flip( array( 'hours', 'share' ) ) ) ) );
check( 'inputs are held to the slider ranges', array( 450.0, 500.0, 24.0, 7.0 ), array( Assess_Content::clamp( 9999, Assess_Content::TEMP ), Assess_Content::clamp( 3, Assess_Content::CFM ), Assess_Content::clamp( 99, Assess_Content::HOURS ), Assess_Content::clamp( 'x', array( 1, 7, 1, 7 ) ) ) );
check( 'a nonsense price falls back to $1.00', 1.0, Assess_Content::estimate( array(), 'free' )['price'] );
check( 'rounding keeps two significant figures', array( 15000.0, 1200.0, 99.0, 0 ), array( Assess_Content::round2( 14873 ), Assess_Content::round2( 1222.07 ), Assess_Content::round2( 99.4 ), Assess_Content::round2( -5 ) ) );

$ac = Assess_Content::clean( array( 'first' => ' Dana ', 'last' => 'Reyes<script>', 'email' => 'dana@example.com', 'company' => 'Acme', 'location' => 'Several sites', 'industry' => 'foundries', 'contaminants' => array( 'lint', 'bogus' ), 'uses' => 'boiler', 'temp' => '300', 'notes' => '<b>hi</b>' ) );
check( 'clean: a complete request has no errors', array(), $ac['errors'] );
check( 'clean: text is trimmed and stripped of tags', array( 'Dana', 'Reyes', 'hi' ), array( $ac['data']['first'], $ac['data']['last'], $ac['data']['notes'] ) );
check( 'clean: only known choices survive', array( array( 'lint' ), array( 'boiler' ) ), array( $ac['data']['contaminants'], $ac['data']['uses'] ) );
$ac2 = Assess_Content::clean( array( 'email' => 'not-an-email', 'industry' => 'mining' ) );
check( 'clean: required fields are reported, location among them', array( 'first', 'last', 'email', 'company', 'industry', 'location' ), array_keys( $ac2['errors'] ) );
$as = Assess_Content::summary( $ac['data'], $ae );
check( 'the team email carries the estimate and the answers', true, false !== strpos( $as, 'Industry: Foundry' ) && false !== strpos( $as, '$19,000–$27,000/yr at $1.00/therm' ) && false !== strpos( $as, '(50–70% of the exhaust heat recovered)' ) && false !== strpos( $as, Assess_Content::WEATHER_NOTE ) && false !== strpos( $as, 'In the exhaust: Lint' ) );

// The visitor's email: ThermStar's own copy with their numbers.
require_once dirname( __DIR__ ) . '/modules/assess/class-assess-email.php';
use ErudaToolkit\Modules\Assess\Assess_Email;

check( 'estimate: therms of fuel displaced', array( 19000, 27000 ), $ae['therms'] );
$em_data = array_merge( $ac['data'], array( 'first' => 'Tom', 'last' => 'Ray', 'company' => 'Norrel <Inc>', 'uses' => array( 'process-air' ), 'contaminants' => array( 'soot', 'grease' ), 'industry' => 'industrial-laundry', 'location' => 'Toronto, ON', 'role' => '' ) );
$em_rows = Assess_Content::rows( $em_data );
check( 'the inputs table, in ThermStar\'s order', array( 'Exhaust Air Temperature (°F)', 'Exhaust Airflow (CFM)', 'Hours of Operation per Day', 'Days of Operation per Week', 'Heat Usage Type', 'Industry Type', 'What’s in the Air?', 'Name', 'Company', 'Email', 'Site Location', 'Job Title' ), array_column( $em_rows, 0 ) );
check( 'the inputs table reads like people write', array( 'Process air', 'Industrial laundry', 'Soot, Grease', 'Tom Ray' ), array( $em_rows[4][1], $em_rows[5][1], $em_rows[6][1], $em_rows[7][1] ) );
$em_links = array( 'book' => 'https://book.example/x', 'again' => 'https://site.example/#assessment' );
$em_text  = Assess_Email::text( $em_data, $ae, $em_links );
$em_html  = Assess_Email::html( $em_data, $ae, $em_links );
check( 'email text: greeting, therms and savings', true, false !== strpos( $em_text, 'Hello Tom,' ) && false !== strpos( $em_text, '19,000 to 27,000 Therms per year' ) && false !== strpos( $em_text, 'a typical $1.00 per Therm for natural gas, you could be saving $19,000 to $27,000 per year.' ) );
check( 'email text: booking and calculator links', true, false !== strpos( $em_text, 'SCHEDULE YOUR PERSONALIZED ANALYSIS: https://book.example/x' ) && false !== strpos( $em_text, 'https://site.example/#assessment' ) );
check( 'email html: the copy, the button and the table', true, false !== strpos( $em_html, '>Tom, with the ThermStar System<sup style="font-size:60%;line-height:0;vertical-align:super;">TM</sup> you could save:' ) && false !== strpos( $em_html, 'href="https://book.example/x"' ) && false !== strpos( $em_html, 'Click here to use the savings calculator again.' ) && false !== strpos( $em_html, 'Toronto, ON' ) );
check( 'email html: no U+2122, which Outlook turns into a giant emoji', false, strpos( $em_html, '™' ) );
$em_team = Assess_Email::html( array_merge( $em_data, array( 'phone' => '555 0100', 'notes' => 'Two dryers', 'source' => '/industries/laundry/' ) ), $ae, array( 'team' => true ) + $em_links );
check( 'team html: the visitor\'s letter with a who-and-how band on top', true, false !== strpos( $em_team, 'New assessment request</strong> from Tom Ray, Norrel &lt;Inc&gt;.' ) && false !== strpos( $em_team, 'Your heat recovery estimate' ) && false !== strpos( $em_team, 'href="https://book.example/x"' ) );
check( 'team html: phone, notes and source page that the visitor copy leaves out', true, false !== strpos( $em_team, '555 0100' ) && false !== strpos( $em_team, 'Two dryers' ) && false !== strpos( $em_team, '/industries/laundry/' ) );
check( 'visitor html: no team band, no phone row', true, false === strpos( $em_html, 'New assessment request' ) && false === strpos( $em_html, '>Phone<' ) );
check( 'email html: what the visitor typed is escaped', array( true, false ), array( false !== strpos( $em_html, 'Norrel &lt;Inc&gt;' ), false !== strpos( $em_html, 'Norrel <Inc>' ) ) );
check( 'email html: both figures sit in the summary', true, false !== strpos( $em_html, '>19,000 to 27,000</p>' ) && false !== strpos( $em_html, '>$19,000 to $27,000</p>' ) && false !== strpos( $em_html, 'per year at $1.00 per Therm' ) );
check( 'email html: a preheader for the inbox preview', true, false !== strpos( $em_html, 'Your estimate: 19,000 to 27,000 therms a year, about $19,000 to $27,000 a year at $1.00 per therm.' ) );
check( 'email html: the weather note goes too', true, false !== strpos( $em_html, Assess_Content::WEATHER_NOTE ) );
check( 'email: no booking page, no button', false, strpos( Assess_Email::html( $em_data, $ae, array() ), 'Schedule your personalized analysis' ) );
check( 'email: the assumptions line from the result screen goes too', true, false !== strpos( $em_html, 'with 50% to 70% of it recovered for the uses you chose, displacing fuel burned at 80% efficiency.' ) && false !== strpos( $em_text, Assess_Content::basis( $ae ) ) );

// Bots: a signed start token the browser cannot fake, and link spam.
$tk = Assess_Content::token( 1791500000, 'secret' );
check( 'token: its age is read back', 7, Assess_Content::token_age( $tk, 1791500007, 'secret' ) );
check( 'token: another key cannot have signed it', null, Assess_Content::token_age( $tk, 1791500007, 'other' ) );
check( 'token: an earlier time with the same signature is forged', null, Assess_Content::token_age( '1791400000' . substr( $tk, 10 ), 1791500007, 'secret' ) );
check( 'token: missing or junk is no token', array( null, null, null ), array( Assess_Content::token_age( null, 1, 'secret' ), Assess_Content::token_age( '', 1, 'secret' ), Assess_Content::token_age( array( $tk ), 1, 'secret' ) ) );
check( 'spam: a web address in a name or company', array( true, true, false ), array( Assess_Content::is_spam( array( 'first' => 'Visit http://x.ru' ) ), Assess_Content::is_spam( array( 'company' => 'www.cheap-seo.biz' ) ), Assess_Content::is_spam( $ac['data'] ) ) );
check( 'spam: a note may carry a link or two, not a list', array( false, true ), array( Assess_Content::is_spam( array( 'notes' => 'See https://a.com and https://b.com' ) ), Assess_Content::is_spam( array( 'notes' => 'http://a http://b http://c' ) ) ) );
check( 'email html: empty answers show a dash', true, false !== strpos( $em_html, 'vertical-align:top;">Job Title</td>' ) && false !== strpos( $em_html, 'vertical-align:top;">&mdash;</td>' ) );

/* ------------------------------------------------------------- report --- */


echo "\n";

if ( empty( $failed ) ) {
	printf( "OK — %d assertions passed\n\n", $passed );
	exit( 0 );
}

printf( "FAILED — %d passed, %d failed\n\n", $passed, count( $failed ) );

foreach ( $failed as $failure ) {
	echo '  ' . $failure . "\n\n";
}

exit( 1 );
