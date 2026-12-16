<?php
/**
 * Mega Header widget.
 *
 * @package ErudaToolkit
 */

namespace ErudaToolkit\Modules\Header\Widgets;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Repeater;
use Elementor\Widget_Base;
use ErudaToolkit\Modules\Header\Header_Links;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A sticky bar that frosts on scroll, with mega panels and a phone drawer.
 */
class Mega_Header_Widget extends Widget_Base {

	/**
	 * How many link slots a panel offers.
	 *
	 * A fixed number, because Elementor cannot nest a repeater inside one and
	 * the slots are ordinary controls. Only the filled ones and the next empty
	 * one are ever on screen, so the ceiling costs nothing to raise -- but
	 * never lower it: a panel using the tenth slot would lose that link.
	 */
	const PANEL_LINKS = 10;

	/**
	 * Widget slug. Never change it: live pages carry it in their saved JSON.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'eanm-mega-header';
	}

	/**
	 * Panel title.
	 *
	 * @return string
	 */
	public function get_title() {
		return esc_html__( 'Mega Header', 'numbered-accordion' );
	}

	/**
	 * Panel icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-nav-menu';
	}

	/**
	 * Panel categories.
	 *
	 * @return array
	 */
	public function get_categories() {
		return array( \ErudaToolkit\Panel_Category::SLUG );
	}

	/**
	 * Search keywords.
	 *
	 * @return array
	 */
	public function get_keywords() {
		return array( 'header', 'nav', 'menu', 'mega', 'sticky', 'navigation', 'frosted', 'glass' );
	}

	/**
	 * Stylesheets to enqueue when this widget is on the page.
	 *
	 * @return array
	 */
	public function get_style_depends() {
		// The raw setting, not get_settings(): Elementor also asks the bare
		// widget type for its styles, before any instance or control exists.
		$settings = method_exists( $this, 'get_data' ) ? $this->get_data( 'settings' ) : array();

		return array(
			self::is_narrow_drawer( is_array( $settings ) ? $settings : array() )
				? \ErudaToolkit\Modules\Header\Header_Module::STYLE_HANDLE_NARROW
				: \ErudaToolkit\Modules\Header\Header_Module::STYLE_HANDLE,
		);
	}

	/**
	 * Whether the full menu is kept down to small laptop windows.
	 *
	 * @param array $settings Widget settings.
	 * @return bool
	 */
	private static function is_narrow_drawer( $settings ) {
		return isset( $settings['drawer_at'] ) && '1049' === (string) $settings['drawer_at'];
	}

	/**
	 * Scripts to enqueue when this widget is on the page.
	 *
	 * @return array
	 */
	public function get_script_depends() {
		return array( \ErudaToolkit\Modules\Header\Header_Module::SCRIPT_HANDLE );
	}

	/**
	 * Controls.
	 */
	protected function register_controls() {
		$this->register_brand_controls();
		$this->register_menu_controls();
		$this->register_cta_controls();
		$this->register_behaviour_controls();
		$this->register_bar_style_controls();
		$this->register_link_style_controls();
		$this->register_panel_style_controls();
		$this->register_cta_style_controls();
	}

	/**
	 * The logo and the name beside it.
	 */
	private function register_brand_controls() {
		$this->start_controls_section(
			'section_brand',
			array( 'label' => esc_html__( 'Brand', 'numbered-accordion' ) )
		);

		$this->add_control(
			'logo',
			array(
				'label' => esc_html__( 'Logo', 'numbered-accordion' ),
				'type'  => Controls_Manager::MEDIA,
			)
		);

		$this->add_control(
			'brand_text',
			array(
				'label'       => esc_html__( 'Name beside the logo', 'numbered-accordion' ),
				'description' => esc_html__( 'Leave this empty when the logo already has the name in it.', 'numbered-accordion' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'dynamic'     => array( 'active' => true ),
			)
		);

		$this->add_control(
			'brand_link',
			array(
				'label'   => esc_html__( 'Link', 'numbered-accordion' ),
				'type'    => Controls_Manager::URL,
				'default' => array( 'url' => home_url( '/' ) ),
				'dynamic' => array( 'active' => true ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * The menu itself.
	 */
	private function register_menu_controls() {
		$this->start_controls_section(
			'section_menu',
			array( 'label' => esc_html__( 'Menu', 'numbered-accordion' ) )
		);

		$repeater = new Repeater();

		$repeater->add_control(
			'label',
			array(
				'label'   => esc_html__( 'Label', 'numbered-accordion' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'Menu item', 'numbered-accordion' ),
				'dynamic' => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'link',
			array(
				'label'   => esc_html__( 'Link', 'numbered-accordion' ),
				'type'    => Controls_Manager::URL,
				'dynamic' => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'has_panel',
			array(
				'label'        => esc_html__( 'Opens a panel', 'numbered-accordion' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => '',
				'return_value' => 'yes',
			)
		);

		/*
		 * A panel's links, as fields rather than as typed text.
		 *
		 * Elementor has no nested repeater and is not going to grow one: a
		 * repeater's value is a flat array and the panel UI has nowhere to put
		 * a second level. So the links are a fixed run of slots inside the
		 * item, each one a label, a real URL control and a line of small
		 * print -- which means the page picker, the site's own search, dynamic
		 * tags and the new-tab and nofollow switches, all of which a textarea
		 * cannot offer.
		 *
		 * Only the first empty slot is ever on screen. Each one past the first
		 * appears once the one above it has a label or a link, so an item with
		 * three links shows three filled slots and one waiting, not ten.
		 */
		$repeater->add_control(
			'panel_links_head',
			array(
				'label'     => esc_html__( 'Panel links', 'numbered-accordion' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
				'condition' => array( 'has_panel' => 'yes' ),
			)
		);

		for ( $slot = 1; $slot <= self::PANEL_LINKS; $slot++ ) {
			$terms = array(
				array(
					'name'     => 'has_panel',
					'operator' => '===',
					'value'    => 'yes',
				),
			);

			if ( $slot > 1 ) {
				$above = 'panel_link_' . ( $slot - 1 );

				// A link is worth showing the next slot for even without a
				// label, because a page chosen from the picker names itself.
				$terms[] = array(
					'relation' => 'or',
					'terms'    => array(
						array(
							'name'     => $above . '_label',
							'operator' => '!==',
							'value'    => '',
						),
						array(
							'name'     => $above . '_url[url]',
							'operator' => '!==',
							'value'    => '',
						),
					),
				);
			}

			$conditions = array(
				'relation' => 'and',
				'terms'    => $terms,
			);

			$repeater->add_control(
				'panel_link_' . $slot . '_label',
				array(
					/* translators: %d: which link in the panel, counting from one. */
					'label'       => sprintf( esc_html__( 'Link %d', 'numbered-accordion' ), $slot ),
					'type'        => Controls_Manager::TEXT,
					'placeholder' => esc_html__( 'Label', 'numbered-accordion' ),
					'label_block' => true,
					'dynamic'     => array( 'active' => true ),
					'separator'   => $slot > 1 ? 'before' : 'default',
					'conditions'  => $conditions,
				)
			);

			$repeater->add_control(
				'panel_link_' . $slot . '_url',
				array(
					'label'       => esc_html__( 'Goes to', 'numbered-accordion' ),
					'type'        => Controls_Manager::URL,
					'placeholder' => esc_html__( 'Search for a page, or paste a link', 'numbered-accordion' ),
					'label_block' => true,
					'dynamic'     => array( 'active' => true ),
					'conditions'  => $conditions,
				)
			);

			$repeater->add_control(
				'panel_link_' . $slot . '_note',
				array(
					'label'       => esc_html__( 'Small print', 'numbered-accordion' ),
					'type'        => Controls_Manager::TEXT,
					'label_block' => true,
					'dynamic'     => array( 'active' => true ),
					'conditions'  => $conditions,
				)
			);

			$repeater->add_control(
				'panel_link_' . $slot . '_image',
				array(
					'label'       => esc_html__( 'Picture on hover', 'numbered-accordion' ),
					'description' => esc_html__( 'Replaces the panel picture while this link is hovered or focused. Leave it empty and the panel picture stays put.', 'numbered-accordion' ),
					'type'        => Controls_Manager::MEDIA,
					'conditions'  => $conditions,
				)
			);
		}

		/*
		 * The list this widget used to take, kept for the panels that already
		 * hold one.
		 *
		 * It is only on screen when it has something in it, so a new panel
		 * never meets it, and a panel is done with it the moment it is
		 * emptied. Removing the control outright would have left saved text
		 * rendering with nowhere to edit it, which is the worse of the two.
		 */
		$repeater->add_control(
			'panel_links',
			array(
				'label'       => esc_html__( 'The old typed list', 'numbered-accordion' ),
				'description' => esc_html__( 'One per line: Label | link | optional small print. Kept because this panel already has one. Fill in the link fields above and this is ignored; clear it and it goes away.', 'numbered-accordion' ),
				'type'        => Controls_Manager::TEXTAREA,
				'rows'        => 6,
				'default'     => '',
				'separator'   => 'before',
				'condition'   => array(
					'has_panel'   => 'yes',
					'panel_links!' => '',
				),
			)
		);

		$repeater->add_control(
			'panel_eyebrow',
			array(
				'label'     => esc_html__( 'Panel heading', 'numbered-accordion' ),
				'type'      => Controls_Manager::TEXT,
				'condition' => array( 'has_panel' => 'yes' ),
				'dynamic'   => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'panel_blurb',
			array(
				'label'     => esc_html__( 'Panel text', 'numbered-accordion' ),
				'type'      => Controls_Manager::TEXTAREA,
				'rows'      => 3,
				'condition' => array( 'has_panel' => 'yes' ),
				'dynamic'   => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'panel_image',
			array(
				'label'     => esc_html__( 'Panel picture', 'numbered-accordion' ),
				'type'      => Controls_Manager::MEDIA,
				'condition' => array( 'has_panel' => 'yes' ),
			)
		);

		$this->add_control(
			'items',
			array(
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'title_field' => '{{{ label }}}<# if ( "yes" === has_panel ) { #> <i class="eicon-caret-down" aria-hidden="true"></i><# } #>',
				'default'     => array(
					array( 'label' => esc_html__( 'Home', 'numbered-accordion' ) ),
					array( 'label' => esc_html__( 'About us', 'numbered-accordion' ) ),
					array(
						'label'     => esc_html__( 'Services', 'numbered-accordion' ),
						'has_panel' => 'yes',
					),
					array( 'label' => esc_html__( 'Our System', 'numbered-accordion' ) ),
					array( 'label' => esc_html__( 'News', 'numbered-accordion' ) ),
					array( 'label' => esc_html__( 'Support', 'numbered-accordion' ) ),
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * The button on the right.
	 */
	private function register_cta_controls() {
		$this->start_controls_section(
			'section_cta',
			array( 'label' => esc_html__( 'Button', 'numbered-accordion' ) )
		);

		$this->add_control(
			'cta_show',
			array(
				'label'        => esc_html__( 'Show the button', 'numbered-accordion' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'cta_text',
			array(
				'label'     => esc_html__( 'Text', 'numbered-accordion' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'Get Started Now', 'numbered-accordion' ),
				'dynamic'   => array( 'active' => true ),
				'condition' => array( 'cta_show' => 'yes' ),
			)
		);

		$this->add_control(
			'cta_link',
			array(
				'label'     => esc_html__( 'Link', 'numbered-accordion' ),
				'type'      => Controls_Manager::URL,
				'dynamic'   => array( 'active' => true ),
				'condition' => array( 'cta_show' => 'yes' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * How it behaves on scroll and under the pointer.
	 */
	private function register_behaviour_controls() {
		$this->start_controls_section(
			'section_behaviour',
			array( 'label' => esc_html__( 'Behaviour', 'numbered-accordion' ) )
		);

		$this->add_control(
			'fill_mode',
			array(
				'label'       => esc_html__( 'What it does on scroll', 'numbered-accordion' ),
				'description' => esc_html__( 'At the very top the bar is always transparent, so it sits on the hero as though it were not there. This is what happens once the page has moved.', 'numbered-accordion' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'frost',
				'options'     => array(
					'frost' => esc_html__( 'Frost — blurs whatever is behind it', 'numbered-accordion' ),
					'solid' => esc_html__( 'Fill — a flat colour, no blur', 'numbered-accordion' ),
					'none'  => esc_html__( 'Nothing — stays transparent', 'numbered-accordion' ),
				),
			)
		);

		$this->add_control(
			'drawer_at',
			array(
				'label'       => esc_html__( 'Switch to the menu button', 'numbered-accordion' ),
				'description' => esc_html__( 'A browser with its tabs down the side leaves a laptop page only about 1,100px wide. The second choice keeps the full menu there, with 16px menu text and tighter gaps between 1050 and 1199px. Check that your own menu fits. The change shows on the live page, not in the editor.', 'numbered-accordion' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => '1199',
				'options'     => array(
					'1199' => esc_html__( 'Below 1200px', 'numbered-accordion' ),
					'1049' => esc_html__( 'Below 1050px — small laptops keep the menu', 'numbered-accordion' ),
				),
			)
		);

		$this->add_control(
			'preview_state',
			array(
				'label'       => esc_html__( 'Preview a state', 'numbered-accordion' ),
				'description' => esc_html__( 'Holds the header in one state so you can see it without scrolling or hovering. It applies on the live page too, so put it back to Normal when you have finished looking.', 'numbered-accordion' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => '',
				'options'     => array(
					''      => esc_html__( 'Normal — reacts to scrolling', 'numbered-accordion' ),
					'stuck' => esc_html__( 'Hold it frosted', 'numbered-accordion' ),
					'open'  => esc_html__( 'Hold a panel open', 'numbered-accordion' ),
				),
			)
		);

		$this->add_control(
			'menu_anim',
			array(
				'label'       => esc_html__( 'Menu item animation', 'numbered-accordion' ),
				'description' => esc_html__( 'The shuffle is the reference\'s own: every frame is an anagram of the label, locking in one letter at a time from the left, so the word sorts itself out rather than flickering as static. The roll is two copies stacked in a box that clips, one sliding out as the other arrives.', 'numbered-accordion' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'scramble',
				'options'     => array(
					'scramble' => esc_html__( 'Shuffle the letters', 'numbered-accordion' ),
					'roll'     => esc_html__( 'Roll the whole word', 'numbered-accordion' ),
					'letters'  => esc_html__( 'Roll letter by letter', 'numbered-accordion' ),
					'none'     => esc_html__( 'Just change colour', 'numbered-accordion' ),
				),
			)
		);

		$this->add_control(
			'roll_ms',
			array(
				'label'      => esc_html__( 'How fast it rolls', 'numbered-accordion' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'ms', 's' ),
				'range'      => array( 'ms' => array( 'min' => 80, 'max' => 900 ), 's' => array( 'min' => 0, 'max' => 3, 'step' => 0.05 ) ),
				'default'    => array( 'unit' => 'ms', 'size' => 340 ),
				'selectors'  => array( '{{WRAPPER}} .ehdr' => '--ehdr-roll-ms: {{SIZE}}{{UNIT}};' ),
				'condition'  => array( 'menu_anim' => array( 'roll', 'letters' ) ),
			)
		);

		$this->add_control(
			'scramble_step',
			array(
				'label'       => esc_html__( 'Time per letter', 'numbered-accordion' ),
				'description' => esc_html__( 'How long each letter takes to lock into place. A whole label settles in this many milliseconds times its length.', 'numbered-accordion' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'ms' ),
				'range'       => array( 'ms' => array( 'min' => 15, 'max' => 140 ) ),
				'default'     => array( 'unit' => 'ms', 'size' => 45 ),
				'condition'   => array( 'menu_anim' => 'scramble' ),
			)
		);

		$this->add_control(
			'roll_step',
			array(
				'label'      => esc_html__( 'Delay between letters', 'numbered-accordion' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'ms', 's' ),
				'range'      => array( 'ms' => array( 'min' => 0, 'max' => 120 ), 's' => array( 'min' => 0, 'max' => 3, 'step' => 0.05 ) ),
				'default'    => array( 'unit' => 'ms', 'size' => 24 ),
				'selectors'  => array( '{{WRAPPER}} .ehdr' => '--ehdr-roll-step: {{SIZE}}{{UNIT}};' ),
				'condition'  => array( 'menu_anim' => 'letters' ),
			)
		);

		$this->add_control(
			'stick_at',
			array(
				'label'       => esc_html__( 'Stays full width for the first', 'numbered-accordion' ),
				'description' => esc_html__( 'The top of the page is always the full-width state, whichever way you were last going.', 'numbered-accordion' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'px' ),
				'range'       => array( 'px' => array( 'min' => 0, 'max' => 400 ) ),
				'default'     => array( 'unit' => 'px', 'size' => 10 ),
				'condition'   => array( 'fill_mode!' => 'none' ),
			)
		);

		$this->add_control(
			'scroll_mode',
			array(
				'label'       => esc_html__( 'What it does as you scroll', 'numbered-accordion' ),
				'description' => esc_html__( 'Getting out of the way is the one to have. The header slides up and off while you read down the page, and slides back in -- already folded -- the moment you turn round, because coming back up is when you want the menu. The top of the page is always the full-width bar, on show.', 'numbered-accordion' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'hide',
				'options'     => array(
					'hide' => esc_html__( 'Get out of the way, and come back folded', 'numbered-accordion' ),
					'up'   => esc_html__( 'Stay put, fold when scrolling up', 'numbered-accordion' ),
					'down' => esc_html__( 'Stay put, fold when scrolling down', 'numbered-accordion' ),
				),
				'condition'   => array( 'fill_mode!' => 'none' ),
			)
		);

		$this->add_control(
			'grab',
			array(
				'label'       => esc_html__( 'Reacts after scrolling', 'numbered-accordion' ),
				'description' => esc_html__( 'Scrolling down compacts the bar; scrolling back up gives it back, wherever you are on the page. This is how far you have to keep going one way before it agrees you meant it -- too low and a trackpad makes it flicker between the two.', 'numbered-accordion' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'px' ),
				'range'       => array( 'px' => array( 'min' => 10, 'max' => 400 ) ),
				'default'     => array( 'unit' => 'px', 'size' => 60 ),
				'condition'   => array( 'fill_mode!' => 'none' ),
				'separator'   => 'after',
			)
		);

		$this->add_control(
			'hold_space',
			array(
				'label'        => esc_html__( 'Hold space for the bar', 'numbered-accordion' ),
				'description'  => esc_html__( 'On by default for anything but a hero that starts at the very top of the page. Off, the first section runs up underneath the bar; on, the page starts below it.', 'numbered-accordion' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => '',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'intent',
			array(
				'label'       => esc_html__( 'Pause before a panel opens', 'numbered-accordion' ),
				'description' => esc_html__( 'Stops every panel flashing open in turn as the pointer crosses the bar on its way somewhere else. It only applies to the first panel: moving between two open ones is immediate.', 'numbered-accordion' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'ms' ),
				'range'       => array( 'ms' => array( 'min' => 0, 'max' => 400 ) ),
				'default'     => array( 'unit' => 'ms', 'size' => 90 ),
				'selectors'   => array( '{{WRAPPER}} .ehdr' => '--ehdr-intent: {{SIZE}}ms;' ),
			)
		);

		$this->add_control(
			'scrim_show',
			array(
				'label'        => esc_html__( 'Blur the page behind a panel', 'numbered-accordion' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'scrim_blur',
			array(
				'label'      => esc_html__( 'How much', 'numbered-accordion' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 30 ), 'em' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ), 'rem' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ) ),
				'default'    => array( 'unit' => 'px', 'size' => 10 ),
				'selectors'  => array( '{{WRAPPER}} .ehdr' => '--ehdr-scrim-blur: {{SIZE}}{{UNIT}};' ),
				'condition'  => array( 'scrim_show' => 'yes' ),
			)
		);

		$this->add_control(
			'scrim_colour',
			array(
				'label'     => esc_html__( 'Tint', 'numbered-accordion' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => 'rgba(8, 26, 43, 0.25)',
				'selectors' => array( '{{WRAPPER}} .ehdr' => '--ehdr-scrim-bg: {{VALUE}};' ),
				'condition' => array( 'scrim_show' => 'yes' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * The bar: its size, and what the frost looks like.
	 */
	private function register_bar_style_controls() {
		$this->start_controls_section(
			'section_bar_style',
			array(
				'label' => esc_html__( 'Bar', 'numbered-accordion' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'pad_y',
			array(
				'label'      => esc_html__( 'Height', 'numbered-accordion' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 48 ), 'em' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ), 'rem' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ) ),
				'default'    => array( 'unit' => 'px', 'size' => 14 ),
				'selectors'  => array( '{{WRAPPER}} .ehdr' => '--ehdr-pad-y: {{SIZE}}{{UNIT}}; --ehdr-pad-y-mobile: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'max_width',
			array(
				'label'       => esc_html__( 'Content width', 'numbered-accordion' ),
				'description' => esc_html__( 'The bar always runs the full width of the window, because the frost has to. This caps what sits inside it, so the logo lines up with the words underneath rather than drifting out to the bezel.', 'numbered-accordion' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'px', '%', 'vw' ),
				'range'       => array( 'px' => array( 'min' => 600, 'max' => 2200 ), '%' => array( 'min' => 0, 'max' => 100 ), 'vw' => array( 'min' => 0, 'max' => 100 ) ),
				'default'     => array( 'unit' => 'px', 'size' => 1440 ),
				'selectors'   => array( '{{WRAPPER}} .ehdr' => '--ehdr-max: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'pad_x',
			array(
				'label'       => esc_html__( 'Side padding', 'numbered-accordion' ),
				'description' => esc_html__( 'Line this up with your sections\' own padding, or the logo will not sit above the words under it.', 'numbered-accordion' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'px', '%', 'em', 'rem', 'vw' ),
				'range'       => array( 'px' => array( 'min' => 0, 'max' => 160 ), '%' => array( 'min' => 0, 'max' => 100 ), 'em' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ), 'rem' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ), 'vw' => array( 'min' => 0, 'max' => 100 ) ),
				'default'     => array( 'unit' => 'px', 'size' => 64 ),
				'selectors'   => array( '{{WRAPPER}} .ehdr' => '--ehdr-pad-x: {{SIZE}}{{UNIT}}; --ehdr-pad-x-mobile: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'float_heading',
			array(
				'label'       => esc_html__( 'Once it frosts', 'numbered-accordion' ),
				'description' => esc_html__( 'The bar comes away from the top edge and narrows into a floating bar, then snaps back to full width the moment a panel opens.', 'numbered-accordion' ),
				'type'        => Controls_Manager::HEADING,
				'separator'   => 'before',
			)
		);

		$this->add_responsive_control(
			'stuck_gap',
			array(
				'label'      => esc_html__( 'Gap from the top', 'numbered-accordion' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 60 ), 'em' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ), 'rem' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ) ),
				'default'    => array( 'unit' => 'px', 'size' => 16 ),
				'selectors'  => array( '{{WRAPPER}} .ehdr' => '--ehdr-stuck-gap: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'stuck_width_mode',
			array(
				'label'       => esc_html__( 'How wide it becomes', 'numbered-accordion' ),
				'description' => esc_html__( 'Fitting the contents sizes the bar to the logo, the menu and the button -- the thing itself, rather than a box it sits in. A share of the window is the other way, and is the one that goes wrong on a very wide monitor.', 'numbered-accordion' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'fit',
				'options'     => array(
					'fit'   => esc_html__( 'Fit the contents', 'numbered-accordion' ),
					'share' => esc_html__( 'A share of the window', 'numbered-accordion' ),
				),
			)
		);

		$this->add_responsive_control(
			'stuck_width',
			array(
				'label'      => esc_html__( 'How much of the window', 'numbered-accordion' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'vw' ),
				'range'      => array( '%' => array( 'min' => 40, 'max' => 100 ), 'px' => array( 'min' => 320, 'max' => 2400 ), 'vw' => array( 'min' => 0, 'max' => 100 ) ),
				'default'    => array( 'unit' => '%', 'size' => 80 ),
				'selectors'  => array( '{{WRAPPER}} .ehdr' => '--ehdr-stuck-width: {{SIZE}}{{UNIT}};' ),
				'condition'  => array( 'stuck_width_mode' => 'share' ),
			)
		);

		$this->add_responsive_control(
			'stuck_inset',
			array(
				'label'       => esc_html__( 'Keep clear of the edges', 'numbered-accordion' ),
				'description' => esc_html__( 'The least space left either side when the bar is sized to its contents, so a wide menu on a narrow window still has air around it.', 'numbered-accordion' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'px', '%', 'em', 'rem', 'vw' ),
				'range'       => array( 'px' => array( 'min' => 0, 'max' => 120 ), '%' => array( 'min' => 0, 'max' => 100 ), 'em' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ), 'rem' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ), 'vw' => array( 'min' => 0, 'max' => 100 ) ),
				'default'     => array( 'unit' => 'px', 'size' => 32 ),
				'selectors'   => array( '{{WRAPPER}} .ehdr' => '--ehdr-stuck-inset: {{SIZE}}{{UNIT}};' ),
				'condition'   => array( 'stuck_width_mode' => 'fit' ),
			)
		);

		$this->add_responsive_control(
			'pad_x_stuck',
			array(
				'label'      => esc_html__( 'Side padding once frosted', 'numbered-accordion' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'em', 'rem', 'vw' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 120 ), '%' => array( 'min' => 0, 'max' => 100 ), 'em' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ), 'rem' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ), 'vw' => array( 'min' => 0, 'max' => 100 ) ),
				'default'    => array( 'unit' => 'px', 'size' => 16 ),
				'selectors'  => array( '{{WRAPPER}} .ehdr' => '--ehdr-pad-x-stuck: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'border_heading',
			array(
				'label'     => esc_html__( 'Border', 'numbered-accordion' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_responsive_control(
			'border_width',
			array(
				'label'       => esc_html__( 'Width', 'numbered-accordion' ),
				'description' => esc_html__( 'On all four sides. The width is always reserved and only its colour arrives with the frost, so nothing shifts by a pixel on the frame it appears.', 'numbered-accordion' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'px', 'em', 'rem' ),
				'range'       => array( 'px' => array( 'min' => 0, 'max' => 8 ), 'em' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ), 'rem' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ) ),
				'default'     => array( 'unit' => 'px', 'size' => 0 ),
				'selectors'   => array( '{{WRAPPER}} .ehdr' => '--ehdr-bw: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'border_bottom_width',
			array(
				'label'       => esc_html__( 'Bottom only', 'numbered-accordion' ),
				'description' => esc_html__( 'The hairline under a full-width bar. Set the width above for a floating one.', 'numbered-accordion' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'px', 'em', 'rem' ),
				'range'       => array( 'px' => array( 'min' => 0, 'max' => 8 ), 'em' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ), 'rem' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ) ),
				'default'     => array( 'unit' => 'px', 'size' => 1 ),
				'selectors'   => array( '{{WRAPPER}} .ehdr' => '--ehdr-bw-bottom: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'bar_radius',
			array(
				'label'      => esc_html__( 'Corner radius once frosted', 'numbered-accordion' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 60 ), '%' => array( 'min' => 0, 'max' => 100 ), 'em' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ), 'rem' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ) ),
				'default'    => array( 'unit' => 'px', 'size' => 0 ),
				'selectors'  => array( '{{WRAPPER}} .ehdr' => '--ehdr-radius-stuck: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'logo_height',
			array(
				'label'      => esc_html__( 'Logo height', 'numbered-accordion' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => 16, 'max' => 120 ), 'em' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ), 'rem' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ) ),
				'default'    => array( 'unit' => 'px', 'size' => 44 ),
				'selectors'  => array( '{{WRAPPER}} .ehdr' => '--ehdr-logo: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'logo_height_stuck',
			array(
				'label'       => esc_html__( 'Logo height once frosted', 'numbered-accordion' ),
				'description' => esc_html__( 'Set this smaller than the one above and the bar tightens as you scroll.', 'numbered-accordion' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'px', 'em', 'rem' ),
				'range'       => array( 'px' => array( 'min' => 16, 'max' => 120 ), 'em' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ), 'rem' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ) ),
				'default'     => array( 'unit' => 'px', 'size' => 44 ),
				'selectors'   => array( '{{WRAPPER}} .ehdr' => '--ehdr-logo-stuck: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'fill_heading',
			array(
				'label'     => esc_html__( 'The frost', 'numbered-accordion' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
				'condition' => array( 'fill_mode!' => 'none' ),
			)
		);

		$this->add_control(
			'fill_colour',
			array(
				'label'       => esc_html__( 'Fill', 'numbered-accordion' ),
				'description' => esc_html__( 'Keep this translucent. A solid colour over a blur makes the blur invisible and costs the same to draw.', 'numbered-accordion' ),
				'type'        => Controls_Manager::COLOR,
				'default'     => 'rgba(255, 255, 255, 0.72)',
				'selectors'   => array( '{{WRAPPER}} .ehdr' => '--ehdr-fill: {{VALUE}}; --ehdr-fill-solid: {{VALUE}};' ),
				'condition'   => array( 'fill_mode!' => 'none' ),
			)
		);

		$this->add_control(
			'blur',
			array(
				'label'      => esc_html__( 'Blur', 'numbered-accordion' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ), 'em' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ), 'rem' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ) ),
				'default'    => array( 'unit' => 'px', 'size' => 16 ),
				'selectors'  => array( '{{WRAPPER}} .ehdr' => '--ehdr-blur: {{SIZE}}{{UNIT}};' ),
				'condition'  => array( 'fill_mode' => 'frost' ),
			)
		);

		$this->add_control(
			'saturate',
			array(
				'label'       => esc_html__( 'Colour lift', 'numbered-accordion' ),
				'description' => esc_html__( 'Saturates what shows through. A little of this is the difference between frosted glass and grey plastic.', 'numbered-accordion' ),
				'type'        => Controls_Manager::SLIDER,
				'range'       => array( 'px' => array( 'min' => 1, 'max' => 2.5, 'step' => 0.05 ) ),
				'default'     => array( 'size' => 1.4 ),
				'selectors'   => array( '{{WRAPPER}} .ehdr' => '--ehdr-sat: {{SIZE}};' ),
				'condition'   => array( 'fill_mode' => 'frost' ),
			)
		);

		$this->add_control(
			'hairline',
			array(
				'label'     => esc_html__( 'Hairline', 'numbered-accordion' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => 'rgba(15, 56, 96, 0.1)',
				'selectors' => array( '{{WRAPPER}} .ehdr' => '--ehdr-hairline: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'sheet',
			array(
				'label'       => esc_html__( 'Panel sheet', 'numbered-accordion' ),
				'description' => esc_html__( 'The colour of an open panel, and of the bar while one is open. This one is opaque on purpose.', 'numbered-accordion' ),
				'type'        => Controls_Manager::COLOR,
				'default'     => '#FFFFFF',
				'selectors'   => array( '{{WRAPPER}} .ehdr' => '--ehdr-sheet: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'z_index',
			array(
				'label'       => esc_html__( 'Stacking order', 'numbered-accordion' ),
				'description' => esc_html__( 'Raise this if something on the page draws over the header.', 'numbered-accordion' ),
				'type'        => Controls_Manager::NUMBER,
				'default'     => 999,
				'min'         => 1,
				'max'         => 99999,
				'selectors'   => array( '{{WRAPPER}} .ehdr' => '--ehdr-z: {{VALUE}};' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * The menu items.
	 */
	private function register_link_style_controls() {
		$this->start_controls_section(
			'section_link_style',
			array(
				'label' => esc_html__( 'Menu items', 'numbered-accordion' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'link_typography',
				'selector' => '{{WRAPPER}} .ehdr__link',
			)
		);

		$this->add_control(
			'link_colour',
			array(
				'label'     => esc_html__( 'Colour', 'numbered-accordion' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#0F3860',
				'selectors' => array( '{{WRAPPER}} .ehdr' => '--ehdr-ink: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'link_colour_hover',
			array(
				'label'     => esc_html__( 'Colour on hover', 'numbered-accordion' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#00A55D',
				'selectors' => array( '{{WRAPPER}} .ehdr' => '--ehdr-ink-hover: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'item_gap',
			array(
				'label'      => esc_html__( 'Space between items', 'numbered-accordion' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 80 ), 'em' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ), 'rem' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ) ),
				'default'    => array( 'unit' => 'px', 'size' => 28 ),
				'selectors'  => array( '{{WRAPPER}} .ehdr' => '--ehdr-item-gap: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'rule_heading',
			array(
				'label'     => esc_html__( 'The underline', 'numbered-accordion' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_control(
			'accent',
			array(
				'label'     => esc_html__( 'Colour', 'numbered-accordion' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#00A55D',
				'selectors' => array( '{{WRAPPER}} .ehdr' => '--ehdr-accent: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'rule_height',
			array(
				'label'      => esc_html__( 'Thickness', 'numbered-accordion' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 8 ), 'em' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ), 'rem' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ) ),
				'default'    => array( 'unit' => 'px', 'size' => 2 ),
				'selectors'  => array( '{{WRAPPER}} .ehdr' => '--ehdr-rule: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'link_ms',
			array(
				'label'      => esc_html__( 'Hover speed', 'numbered-accordion' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'ms', 's' ),
				'range'      => array( 'ms' => array( 'min' => 60, 'max' => 600 ), 's' => array( 'min' => 0, 'max' => 3, 'step' => 0.05 ) ),
				'default'    => array( 'unit' => 'ms', 'size' => 200 ),
				'selectors'  => array( '{{WRAPPER}} .ehdr' => '--ehdr-link-ms: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * The panels.
	 */
	private function register_panel_style_controls() {
		$this->start_controls_section(
			'section_panel_style',
			array(
				'label' => esc_html__( 'Panels', 'numbered-accordion' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		/*
		 * A new id for a control that used to mean something else.
		 *
		 * This was `panel_cols`, and it described three columns: the links,
		 * the text and the picture. The panel has two sides now, and a saved
		 * `1.1fr 1fr 0.9fr` would lay them out in the first two tracks of
		 * three and leave a third of the panel empty. Elementor writes a
		 * control's default into the page as well as an edited value, so
		 * every site that has ever saved this widget is carrying that string,
		 * and changing the default alone would not have reached them.
		 *
		 * Under a new id the old value is orphaned -- kept in the database,
		 * read by nothing -- and the panel gets the two-column default. The
		 * one site that had deliberately tuned the old three has to say so
		 * again, which is the cost of the change and is paid once.
		 */
		$this->add_control(
			'panel_split',
			array(
				'label'       => esc_html__( 'How the two sides divide', 'numbered-accordion' ),
				'description' => esc_html__( 'Any valid grid-template-columns value. The two parts are the list of links and the picture. Leave it alone unless the list is unusually long or unusually short.', 'numbered-accordion' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => 'minmax(0, 1fr) minmax(0, 1.15fr)',
				'selectors'   => array( '{{WRAPPER}} .ehdr' => '--ehdr-panel-cols: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'panel_gap_top',
			array(
				'label'       => esc_html__( 'Gap below the bar', 'numbered-accordion' ),
				'description' => esc_html__( 'Detaches the panel from the bar so the two read as separate cards. The gap stays hoverable, so nothing closes under your hand on the way down to it. On a phone this spaces the drawer the same way.', 'numbered-accordion' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'px', 'em', 'rem' ),
				'range'       => array( 'px' => array( 'min' => 0, 'max' => 48 ), 'em' => array( 'min' => 0, 'max' => 4, 'step' => 0.1 ), 'rem' => array( 'min' => 0, 'max' => 4, 'step' => 0.1 ) ),
				'default'     => array( 'unit' => 'px', 'size' => 10 ),
				'selectors'   => array( '{{WRAPPER}} .ehdr' => '--ehdr-panel-gap-top: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'panel_radius',
			array(
				'label'      => esc_html__( 'Corner radius', 'numbered-accordion' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 48 ), 'em' => array( 'min' => 0, 'max' => 4, 'step' => 0.1 ), 'rem' => array( 'min' => 0, 'max' => 4, 'step' => 0.1 ) ),
				'default'    => array( 'unit' => 'px', 'size' => 16 ),
				'selectors'  => array( '{{WRAPPER}} .ehdr' => '--ehdr-panel-radius: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'panel_inset',
			array(
				'label'       => esc_html__( 'Inset from the sides', 'numbered-accordion' ),
				'description' => esc_html__( 'Nought makes the panel as wide as the bar. Anything more pulls it in from both edges.', 'numbered-accordion' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'px', '%', 'em', 'rem' ),
				'range'       => array( 'px' => array( 'min' => 0, 'max' => 200 ), '%' => array( 'min' => 0, 'max' => 40 ), 'em' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ), 'rem' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ) ),
				'default'     => array( 'unit' => 'px', 'size' => 0 ),
				'selectors'   => array( '{{WRAPPER}} .ehdr' => '--ehdr-panel-inset: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'panel_pad',
			array(
				'label'      => esc_html__( 'Padding', 'numbered-accordion' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 120 ), '%' => array( 'min' => 0, 'max' => 100 ), 'em' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ), 'rem' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ) ),
				'default'    => array( 'unit' => 'px', 'size' => 40 ),
				'selectors'  => array( '{{WRAPPER}} .ehdr' => '--ehdr-panel-pad: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'panel_gap',
			array(
				'label'      => esc_html__( 'Space between columns', 'numbered-accordion' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'em', 'rem', 'vw' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 120 ), '%' => array( 'min' => 0, 'max' => 100 ), 'em' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ), 'rem' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ), 'vw' => array( 'min' => 0, 'max' => 100 ) ),
				'default'    => array( 'unit' => 'px', 'size' => 48 ),
				'selectors'  => array( '{{WRAPPER}} .ehdr' => '--ehdr-panel-gap: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'panel_max',
			array(
				'label'       => esc_html__( 'Content width', 'numbered-accordion' ),
				'description' => esc_html__( 'The panel is full width; this keeps what is inside it lined up with the rest of the page.', 'numbered-accordion' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'px', '%', 'vw' ),
				'range'       => array( 'px' => array( 'min' => 600, 'max' => 2000 ), '%' => array( 'min' => 0, 'max' => 100 ), 'vw' => array( 'min' => 0, 'max' => 100 ) ),
				'default'     => array( 'unit' => 'px', 'size' => 1400 ),
				'selectors'   => array( '{{WRAPPER}} .ehdr' => '--ehdr-panel-max: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'muted',
			array(
				'label'     => esc_html__( 'Secondary text', 'numbered-accordion' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#5B7794',
				'selectors' => array( '{{WRAPPER}} .ehdr' => '--ehdr-muted: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'panel_link_bg',
			array(
				'label'     => esc_html__( 'Row highlight', 'numbered-accordion' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => 'rgba(0, 165, 93, 0.08)',
				'selectors' => array( '{{WRAPPER}} .ehdr' => '--ehdr-panel-link-bg: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'panel_ms',
			array(
				'label'      => esc_html__( 'Opening speed', 'numbered-accordion' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'ms', 's' ),
				'range'      => array( 'ms' => array( 'min' => 80, 'max' => 800 ), 's' => array( 'min' => 0, 'max' => 3, 'step' => 0.05 ) ),
				'default'    => array( 'unit' => 'ms', 'size' => 280 ),
				'selectors'  => array( '{{WRAPPER}} .ehdr' => '--ehdr-panel-ms: {{SIZE}}{{UNIT}};' ),
			)
		);

		/*
		 * A height rather than a shape, and a new id for the same reason as
		 * the split above.
		 *
		 * The picture used to hold an aspect ratio, which is what left a band
		 * of nothing under it whenever the list beside it was taller than the
		 * shape allowed. It fills its side of the panel now and takes its
		 * height from the list, so the only number still worth setting is how
		 * short it is allowed to get when the list is a line or two.
		 */
		$this->add_control(
			'figure_min',
			array(
				'label'      => esc_html__( 'Shortest the picture may be', 'numbered-accordion' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'vh' ),
				'range'      => array( 'px' => array( 'min' => 80, 'max' => 480 ), 'vh' => array( 'min' => 5, 'max' => 60 ) ),
				'default'    => array( 'unit' => 'px', 'size' => 200 ),
				'selectors'  => array( '{{WRAPPER}} .ehdr' => '--ehdr-figure-min: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'figure_zoom',
			array(
				'label'       => esc_html__( 'How far the picture drifts', 'numbered-accordion' ),
				'description' => esc_html__( 'The picture eases in a little while the panel is open. Nought holds it still.', 'numbered-accordion' ),
				'type'        => Controls_Manager::SLIDER,
				'range'       => array( '%' => array( 'min' => 0, 'max' => 12, 'step' => 1 ) ),
				'default'     => array( 'unit' => '%', 'size' => 5 ),
				'selectors'   => array( '{{WRAPPER}} .ehdr' => '--ehdr-figure-zoom: calc(1 + {{SIZE}} / 100);' ),
			)
		);

		/*
		 * How long the picture takes to change under a link that carries one.
		 *
		 * Faster than the panel opening, on purpose: the panel is arriving from
		 * nowhere and can afford to ease, while this is answering a pointer that
		 * is already in the list and has to feel like the same gesture. Nought
		 * cuts between them.
		 */
		$this->add_control(
			'figure_swap_ms',
			array(
				'label'      => esc_html__( 'Picture change on hover', 'numbered-accordion' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'ms', 's' ),
				'range'      => array( 'ms' => array( 'min' => 0, 'max' => 800 ), 's' => array( 'min' => 0, 'max' => 2, 'step' => 0.05 ) ),
				'default'    => array( 'unit' => 'ms', 'size' => 260 ),
				'selectors'  => array( '{{WRAPPER}} .ehdr' => '--ehdr-swap-ms: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * The button, down to the two shadows.
	 */
	private function register_cta_style_controls() {
		$this->start_controls_section(
			'section_cta_style',
			array(
				'label'     => esc_html__( 'Button', 'numbered-accordion' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'cta_show' => 'yes' ),
			)
		);

		/*
		 * The fill, in parts rather than through a background group control.
		 *
		 * The group control was the bug behind "the button colour isn't
		 * applying": it writes background-color and background-image as two
		 * separate declarations, so choosing a flat colour wrote a colour
		 * underneath a gradient that was still sitting on top of it and
		 * nothing appeared to change. Picking Solid here empties the gradient
		 * outright.
		 */
		$this->add_control(
			'cta_fill',
			array(
				'label'   => esc_html__( 'Fill', 'numbered-accordion' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'gradient',
				'options' => array(
					'gradient' => esc_html__( 'Gradient', 'numbered-accordion' ),
					'solid'    => esc_html__( 'Solid colour', 'numbered-accordion' ),
				),
			)
		);

		$this->add_control(
			'cta_from',
			array(
				'label'     => esc_html__( 'From', 'numbered-accordion' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#00A55D',
				'selectors' => array( '{{WRAPPER}} .ehdr' => '--ehdr-cta-from: {{VALUE}};' ),
				'condition' => array( 'cta_fill' => 'gradient' ),
			)
		);

		$this->add_control(
			'cta_to',
			array(
				'label'     => esc_html__( 'To', 'numbered-accordion' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#005465',
				'selectors' => array( '{{WRAPPER}} .ehdr' => '--ehdr-cta-to: {{VALUE}};' ),
				'condition' => array( 'cta_fill' => 'gradient' ),
			)
		);

		$this->add_control(
			'cta_angle',
			array(
				'label'      => esc_html__( 'Angle', 'numbered-accordion' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'deg' ),
				'range'      => array( 'deg' => array( 'min' => 0, 'max' => 360 ) ),
				'default'    => array( 'unit' => 'deg', 'size' => 90 ),
				'selectors'  => array( '{{WRAPPER}} .ehdr' => '--ehdr-cta-angle: {{SIZE}}deg;' ),
				'condition'  => array( 'cta_fill' => 'gradient' ),
			)
		);

		$this->add_control(
			'cta_colour',
			array(
				'label'     => esc_html__( 'Colour', 'numbered-accordion' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#00A55D',
				'selectors' => array( '{{WRAPPER}} .ehdr' => '--ehdr-cta-colour: {{VALUE}};' ),
				'condition' => array( 'cta_fill' => 'solid' ),
			)
		);

		$this->add_control(
			'cta_colour_hover',
			array(
				'label'     => esc_html__( 'Colour on hover', 'numbered-accordion' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .ehdr' => '--ehdr-cta-colour-hover: {{VALUE}};' ),
				'condition' => array( 'cta_fill' => 'solid' ),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'cta_typography',
				'selector' => '{{WRAPPER}} .ehdr__cta',
			)
		);

		$this->add_control(
			'cta_ink',
			array(
				'label'     => esc_html__( 'Text colour', 'numbered-accordion' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#FFFFFF',
				'selectors' => array( '{{WRAPPER}} .ehdr' => '--ehdr-cta-ink: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'cta_ink_hover',
			array(
				'label'     => esc_html__( 'Text colour on hover', 'numbered-accordion' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .ehdr' => '--ehdr-cta-ink-hover: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'cta_track',
			array(
				'label'       => esc_html__( 'Letter spacing', 'numbered-accordion' ),
				'description' => esc_html__( 'In em, not per cent. A percentage is not a valid letter-spacing anywhere and browsers drop it without a word, which is why tracking set in per cent never appears to do anything.', 'numbered-accordion' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'em', 'px', 'rem' ),
				'range'       => array( 'em' => array( 'min' => -0.05, 'max' => 0.3, 'step' => 0.005 ), 'px' => array( 'min' => -2, 'max' => 10, 'step' => 0.1 ), 'rem' => array( 'min' => -0.05, 'max' => 0.3, 'step' => 0.005 ) ),
				'default'     => array( 'unit' => 'em', 'size' => 0.05 ),
				'selectors'   => array( '{{WRAPPER}} .ehdr' => '--ehdr-cta-track: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'cta_border_width',
			array(
				'label'      => esc_html__( 'Border width', 'numbered-accordion' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 8 ), 'em' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ), 'rem' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ) ),
				'default'    => array( 'unit' => 'px', 'size' => 0 ),
				'selectors'  => array( '{{WRAPPER}} .ehdr' => '--ehdr-cta-bw: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'cta_border',
			array(
				'label'     => esc_html__( 'Border colour', 'numbered-accordion' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .ehdr' => '--ehdr-cta-border: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'cta_border_hover',
			array(
				'label'     => esc_html__( 'Border colour on hover', 'numbered-accordion' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .ehdr' => '--ehdr-cta-border-hover: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'cta_radius',
			array(
				'label'      => esc_html__( 'Corner radius', 'numbered-accordion' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 100 ), '%' => array( 'min' => 0, 'max' => 100 ), 'em' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ), 'rem' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ) ),
				'default'    => array( 'unit' => 'px', 'size' => 100 ),
				'selectors'  => array( '{{WRAPPER}} .ehdr' => '--ehdr-cta-radius: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'cta_pad_y',
			array(
				'label'      => esc_html__( 'Padding, top and bottom', 'numbered-accordion' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => 4, 'max' => 40 ), 'em' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ), 'rem' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ) ),
				'default'    => array( 'unit' => 'px', 'size' => 15 ),
				'selectors'  => array( '{{WRAPPER}} .ehdr' => '--ehdr-cta-pad-y: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'cta_pad_x',
			array(
				'label'      => esc_html__( 'Padding, left and right', 'numbered-accordion' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'em', 'rem', 'vw' ),
				'range'      => array( 'px' => array( 'min' => 8, 'max' => 80 ), '%' => array( 'min' => 0, 'max' => 100 ), 'em' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ), 'rem' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ), 'vw' => array( 'min' => 0, 'max' => 100 ) ),
				'default'    => array( 'unit' => 'px', 'size' => 30 ),
				'selectors'  => array( '{{WRAPPER}} .ehdr' => '--ehdr-cta-pad-x: {{SIZE}}{{UNIT}};' ),
			)
		);

		/*
		 * The inner shadow, in four parts.
		 *
		 * This is the thing that makes the pill look moulded rather than
		 * printed, and it is worth the four controls: a dark wash pulled down
		 * from above the top edge, so the top reads as curving away from the
		 * light while the bottom stays bright. The default is the live site's
		 * own -- 2px across, -4px up, 4px of blur at 15% black.
		 */
		$this->add_control(
			'cta_inner_heading',
			array(
				'label'     => esc_html__( 'Inner shadow', 'numbered-accordion' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_control(
			'cta_inner_x',
			array(
				'label'      => esc_html__( 'Across', 'numbered-accordion' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => -20, 'max' => 20 ), 'em' => array( 'min' => -4, 'max' => 10, 'step' => 0.1 ), 'rem' => array( 'min' => -4, 'max' => 10, 'step' => 0.1 ) ),
				'default'    => array( 'unit' => 'px', 'size' => 2 ),
				'selectors'  => array( '{{WRAPPER}} .ehdr' => '--ehdr-cta-inner-x: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'cta_inner_y',
			array(
				'label'      => esc_html__( 'Down', 'numbered-accordion' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => -20, 'max' => 20 ), 'em' => array( 'min' => -4, 'max' => 10, 'step' => 0.1 ), 'rem' => array( 'min' => -4, 'max' => 10, 'step' => 0.1 ) ),
				'default'    => array( 'unit' => 'px', 'size' => -4 ),
				'selectors'  => array( '{{WRAPPER}} .ehdr' => '--ehdr-cta-inner-y: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'cta_inner_blur',
			array(
				'label'      => esc_html__( 'Blur', 'numbered-accordion' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ), 'em' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ), 'rem' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ) ),
				'default'    => array( 'unit' => 'px', 'size' => 4 ),
				'selectors'  => array( '{{WRAPPER}} .ehdr' => '--ehdr-cta-inner-blur: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'cta_inner_colour',
			array(
				'label'     => esc_html__( 'Colour', 'numbered-accordion' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => 'rgba(0, 0, 0, 0.15)',
				'selectors' => array( '{{WRAPPER}} .ehdr' => '--ehdr-cta-inner-colour: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'cta_lift_heading',
			array(
				'label'     => esc_html__( 'Drop shadow', 'numbered-accordion' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_control(
			'cta_lift_y',
			array(
				'label'      => esc_html__( 'Down', 'numbered-accordion' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => -20, 'max' => 40 ), 'em' => array( 'min' => -4, 'max' => 10, 'step' => 0.1 ), 'rem' => array( 'min' => -4, 'max' => 10, 'step' => 0.1 ) ),
				'default'    => array( 'unit' => 'px', 'size' => 4 ),
				'selectors'  => array( '{{WRAPPER}} .ehdr' => '--ehdr-cta-lift-y: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'cta_lift_blur',
			array(
				'label'      => esc_html__( 'Blur', 'numbered-accordion' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 60 ), 'em' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ), 'rem' => array( 'min' => 0, 'max' => 10, 'step' => 0.1 ) ),
				'default'    => array( 'unit' => 'px', 'size' => 10 ),
				'selectors'  => array( '{{WRAPPER}} .ehdr' => '--ehdr-cta-lift-blur: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'cta_lift_colour',
			array(
				'label'     => esc_html__( 'Colour', 'numbered-accordion' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => 'rgba(0, 0, 0, 0.15)',
				'selectors' => array( '{{WRAPPER}} .ehdr' => '--ehdr-cta-lift-colour: {{VALUE}};' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Read a slider's size, with a fallback and a clamp.
	 *
	 * @param array  $settings Widget settings.
	 * @param string $key      Control id.
	 * @param float  $fallback Value when unset.
	 * @param float  $min      Lowest allowed.
	 * @param float  $max      Highest allowed.
	 * @return float
	 */
	private function slider( $settings, $key, $fallback, $min, $max ) {
		$size = isset( $settings[ $key ]['size'] ) && '' !== $settings[ $key ]['size']
			? (float) $settings[ $key ]['size']
			: $fallback;

		return max( $min, min( $size, $max ) );
	}

	/**
	 * A panel's links.
	 *
	 * The slots are read in order and the gaps are skipped, because hiding a
	 * slot in the panel does not clear it: emptying the third of five links
	 * takes the fourth and fifth off screen while their values are still
	 * saved, and dropping them would be losing somebody's work to a condition.
	 *
	 * A row's link is Elementor's own URL value, so `link_attrs()` prints it
	 * with the new-tab and nofollow switches the control offers.
	 *
	 * @param array $item One row of the menu repeater.
	 * @return array<int, array{label: string, note: string, link: array<string, mixed>}>
	 */
	private function panel_rows( $item ) {
		$rows = array();

		for ( $slot = 1; $slot <= self::PANEL_LINKS; $slot++ ) {
			$key   = 'panel_link_' . $slot;
			$label = isset( $item[ $key . '_label' ] ) ? trim( (string) $item[ $key . '_label' ] ) : '';
			$link  = isset( $item[ $key . '_url' ] ) && is_array( $item[ $key . '_url' ] ) ? $item[ $key . '_url' ] : array();
			$note  = isset( $item[ $key . '_note' ] ) ? trim( (string) $item[ $key . '_note' ] ) : '';
			$url   = isset( $link['url'] ) ? trim( (string) $link['url'] ) : '';

			if ( '' === $label && '' === $url ) {
				continue;
			}

			// A page chosen from the picker already knows what it is called,
			// so the label is worth asking for but not worth insisting on.
			if ( '' === $label ) {
				$label = $this->title_for_url( $url );
			}

			if ( '' === $label ) {
				continue;
			}

			$rows[] = array(
				'label' => $label,
				'note'  => $note,
				'link'  => $link,
				'image' => isset( $item[ $key . '_image' ]['url'] ) ? trim( (string) $item[ $key . '_image' ]['url'] ) : '',
			);
		}

		if ( $rows ) {
			return $rows;
		}

		// Nothing in the slots: this is a panel written before the slots
		// existed, and its typed list still has to render.
		return $this->rows_from_list( isset( $item['panel_links'] ) ? $item['panel_links'] : '' );
	}

	/**
	 * The panels written before the link fields existed.
	 *
	 * One link per line, `Label | link | small print`, in whichever order the
	 * label and the link were typed. Kept so a saved header renders unchanged;
	 * the control it reads is only shown to the panels that still have one.
	 *
	 * @param string $raw Textarea contents.
	 * @return array<int, array{label: string, note: string, link: array<string, mixed>}>
	 */
	private function rows_from_list( $raw ) {
		$rows = array();

		foreach ( Header_Links::parse( $raw, array( $this, 'resolve_reference' ), self::home_host() ) as $row ) {
			$rows[] = array(
				'label' => $row['label'],
				'note'  => $row['note'],
				'link'  => array(
					'url'         => $row['url'],
					'is_external' => ! empty( $row['new_tab'] ) ? 'on' : '',
					'nofollow'    => '',
				),
				'image' => '',
			);
		}

		return $rows;
	}

	/**
	 * What the page behind a URL is called, for a link left without a label.
	 *
	 * `url_to_postid()` answers for this site's own permalinks and returns 0
	 * for anything else, in which case the last part of the path is the best
	 * name available -- and it is still better than an empty row.
	 *
	 * @param string $url A finished URL.
	 * @return string
	 */
	private function title_for_url( $url ) {
		if ( '' === $url ) {
			return '';
		}

		if ( function_exists( 'url_to_postid' ) && function_exists( 'get_the_title' ) ) {
			$id = url_to_postid( $url );

			if ( $id ) {
				$title = get_the_title( $id );

				if ( is_string( $title ) && '' !== trim( $title ) ) {
					return $title;
				}
			}
		}

		return Header_Links::label_from_target( $url );
	}

	/**
	 * Turn a page slug or a `#42` page ID into a permalink and a title.
	 *
	 * Only the old typed list needs this: a link field holds a real URL. It is
	 * what lets a saved line say `waste-heat-recovery` and still resolve, and
	 * the lookup happens on render, so moving that page does not leave the
	 * header pointing at where it used to be.
	 *
	 * Answers are kept for the request because a header is rendered once per
	 * page but a panel may name the same page twice.
	 *
	 * @param string $ref A slug path, or `#` followed by a post ID.
	 * @return array{url: string, label: string}
	 */
	public function resolve_reference( $ref ) {
		static $seen = array();

		$ref = trim( (string) $ref );

		if ( isset( $seen[ $ref ] ) ) {
			return $seen[ $ref ];
		}

		$found = array(
			'url'   => '',
			'label' => '',
		);
		$post  = null;

		if ( preg_match( '/^#(\d+)$/', $ref, $m ) && function_exists( 'get_post' ) ) {
			$post = get_post( (int) $m[1] );
		} elseif ( function_exists( 'get_page_by_path' ) ) {
			$types = function_exists( 'get_post_types' )
				? array_values( get_post_types( array( 'public' => true ) ) )
				: array( 'page', 'post' );

			$post = get_page_by_path( trim( $ref, '/' ), OBJECT, $types );
		}

		if ( $post && ! empty( $post->ID ) && function_exists( 'get_permalink' ) ) {
			$url = get_permalink( $post->ID );

			if ( is_string( $url ) && '' !== $url ) {
				$found['url']   = $url;
				$found['label'] = function_exists( 'get_the_title' ) ? get_the_title( $post->ID ) : '';
			}
		}

		$seen[ $ref ] = $found;

		return $found;
	}

	/**
	 * The site's own host, for spotting a link that leaves it.
	 *
	 * @return string
	 */
	private static function home_host() {
		if ( ! function_exists( 'home_url' ) ) {
			return '';
		}

		$host = function_exists( 'wp_parse_url' )
			? wp_parse_url( home_url( '/' ), PHP_URL_HOST )
			: parse_url( home_url( '/' ), PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url

		return is_string( $host ) ? $host : '';
	}

	/**
	 * The path of the page being viewed, normalised to a trailing slash.
	 *
	 * @return string Empty when there is no request to read, as in the editor.
	 */
	private static function current_path() {
		static $path = null;

		if ( null !== $path ) {
			return $path;
		}

		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only compared, never printed.
		$path = '' === $uri || false !== strpos( $uri, 'admin-ajax.php' ) ? '' : self::normalise_path( $uri );

		return $path;
	}

	/**
	 * A URL's path with a single trailing slash, or null when it points off the site.
	 *
	 * @param string $url URL or path.
	 * @return string|null
	 */
	private static function normalise_path( $url ) {
		$parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $url ) : parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url

		if ( ! is_array( $parts ) ) {
			return null;
		}

		if ( ! empty( $parts['host'] ) && strtolower( $parts['host'] ) !== strtolower( self::home_host() ) ) {
			return null;
		}

		$path = isset( $parts['path'] ) ? $parts['path'] : '/';

		return '/' . trim( $path, '/' ) . ( '/' === $path || '' === trim( $path, '/' ) ? '' : '/' );
	}

	/**
	 * Whether a link points at the page being viewed. Anchors and other sites never do.
	 *
	 * @param string $url Link URL.
	 * @return bool
	 */
	private static function is_current( $url ) {
		$here = self::current_path();

		if ( '' === $here || '' === $url || '#' === $url[0] ) {
			return false;
		}

		return self::normalise_path( $url ) === $here;
	}

	/**
	 * Print href, target and rel for one of Elementor's URL controls.
	 *
	 * @param array $link Link control value.
	 */
	private function link_attrs( $link ) {
		$url = isset( $link['url'] ) ? $link['url'] : '';

		if ( '' === $url ) {
			return;
		}

		echo ' href="' . esc_url( $url ) . '"';

		if ( self::is_current( $url ) ) {
			echo ' aria-current="page"';
		}

		if ( ! empty( $link['is_external'] ) ) {
			echo ' target="_blank"';
		}

		$rel = array();

		if ( ! empty( $link['nofollow'] ) ) {
			$rel[] = 'nofollow';
		}

		if ( ! empty( $link['is_external'] ) ) {
			$rel[] = 'noopener';
		}

		if ( $rel ) {
			echo ' rel="' . esc_attr( implode( ' ', $rel ) ) . '"';
		}
	}

	/**
	 * Print a menu label, in whichever animation was chosen.
	 *
	 * The roll is two copies of the word stacked inside a box that clips: the
	 * visible one slides up and out, the one underneath arrives in its place.
	 * The second copy is aria-hidden so the label is not announced twice.
	 *
	 * Per letter, the copies are per character and each carries its index as
	 * `--i`, which the stylesheet turns into a transition delay so the roll
	 * travels the way the word is read. There the real label is carried once
	 * in a visually-hidden span and every character is hidden from assistive
	 * technology, because a word spelt out one letter per element is read out
	 * one letter at a time.
	 *
	 * @param string $label Label text.
	 * @param string $anim  none | roll | letters | scramble.
	 */
	private function label( $label, $anim ) {
		if ( 'roll' === $anim ) {
			printf(
				'<span class="ehdr__roll"><span>%1$s</span><span aria-hidden="true">%1$s</span></span>',
				esc_html( $label )
			);

			return;
		}

		if ( 'letters' === $anim ) {
			echo '<span class="ehdr__roll"><span class="ehdr__sr">' . esc_html( $label ) . '</span>';

			// preg_split on an empty pattern with UTF-8: a label is not
			// guaranteed to be ASCII and str_split would cut a multi-byte
			// character in half.
			$chars = preg_split( '//u', $label, -1, PREG_SPLIT_NO_EMPTY );
			$chars = is_array( $chars ) ? $chars : array();

			foreach ( $chars as $i => $char ) {
				printf(
					'<span class="ehdr__roll-c" aria-hidden="true" style="--i:%1$d"><span>%2$s</span><span>%2$s</span></span>',
					(int) $i,
					esc_html( $char )
				);
			}

			echo '</span>';

			return;
		}

		if ( 'scramble' === $anim ) {
			printf(
				'<span class="ehdr__scramble" data-ehdr-text="%1$s">%1$s</span>',
				esc_attr( $label )
			);

			return;
		}

		echo esc_html( $label );
	}

	/**
	 * The caret and the arrow, as inline SVG.
	 *
	 * Inline because between them they appear once per menu item and once per
	 * panel row; an icon font or a sprite request for two shapes costs more
	 * than the markup does.
	 *
	 * @param string $which 'caret' or 'arrow'.
	 */
	private function icon( $which ) {
		if ( 'caret' === $which ) {
			echo '<svg class="ehdr__caret" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 4.5 6 8l3.5-3.5"/></svg>';

			return;
		}

		echo '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 8h10"/><path d="m9 4 4 4-4 4"/></svg>';
	}

	/**
	 * Render.
	 *
	 * Complete without the script: the panels open on hover and on focus in
	 * CSS alone, so a failed script costs the frost and the scrim rather than
	 * the navigation.
	 */
	protected function render() {
		$settings = $this->get_settings_for_display();
		$items    = isset( $settings['items'] ) && is_array( $settings['items'] ) ? $settings['items'] : array();

		$mode = isset( $settings['fill_mode'] ) ? $settings['fill_mode'] : 'frost';
		$mode = in_array( $mode, array( 'frost', 'solid', 'none' ), true ) ? $mode : 'frost';

		$scrim = ! isset( $settings['scrim_show'] ) || 'yes' === $settings['scrim_show'];
		$cta   = ! isset( $settings['cta_show'] ) || 'yes' === $settings['cta_show'];
		$hold  = isset( $settings['hold_space'] ) && 'yes' === $settings['hold_space'];

		$intent  = $this->slider( $settings, 'intent', 90, 0, 400 );
		$stickAt = $this->slider( $settings, 'stick_at', 10, 0, 400 );

		// "Nothing" is a threshold nothing can cross rather than a branch in
		// the script: one less state for the frost to be in.
		if ( 'none' === $mode ) {
			$stickAt = 100000000;
		}

		$ctaText = isset( $settings['cta_text'] ) ? $settings['cta_text'] : '';
		$ctaLink = isset( $settings['cta_link'] ) ? $settings['cta_link'] : array();

		$anim = isset( $settings['menu_anim'] ) ? $settings['menu_anim'] : 'scramble';
		$anim = in_array( $anim, array( 'none', 'roll', 'letters', 'scramble' ), true ) ? $anim : 'scramble';

		$grab = $this->slider( $settings, 'grab', 60, 10, 400 );

		$scrollMode = isset( $settings['scroll_mode'] ) ? $settings['scroll_mode'] : 'hide';
		$scrollMode = in_array( $scrollMode, array( 'hide', 'up', 'down' ), true ) ? $scrollMode : 'hide';
		$step = $this->slider( $settings, 'scramble_step', 45, 15, 140 );

		$ctaFill = isset( $settings['cta_fill'] ) && 'solid' === $settings['cta_fill'] ? 'solid' : 'gradient';

		// The preview override. Deliberately a real attribute rather than an
		// editor-only one: it is there to be looked at on the page, not just
		// in the panel. The control says to put it back.
		$preview = isset( $settings['preview_state'] ) ? $settings['preview_state'] : '';
		$preview = in_array( $preview, array( 'stuck', 'open' ), true ) ? $preview : '';

		// A gap under the panel makes the two separate cards, and the bar
		// keeps its own bottom corners.
		$detached = $this->slider( $settings, 'panel_gap_top', 10, 0, 400 ) > 0;
		?>
		<div
			class="ehdr"
			data-ehdr-fill="<?php echo esc_attr( $mode ); ?>"
			data-ehdr-anim="<?php echo esc_attr( $anim ); ?>"
			data-ehdr-cta-fill="<?php echo esc_attr( $ctaFill ); ?>"
			data-ehdr-intent="<?php echo esc_attr( (string) $intent ); ?>"
			data-ehdr-stick-at="<?php echo esc_attr( (string) $stickAt ); ?>"
			data-ehdr-grab="<?php echo esc_attr( (string) $grab ); ?>"
			data-ehdr-scroll="<?php echo esc_attr( $scrollMode ); ?>"
			<?php echo self::is_narrow_drawer( $settings ) ? ' data-ehdr-drawer-at="1049"' : ''; ?>
			<?php echo $detached ? ' data-ehdr-detached' : ''; ?>
			data-ehdr-scramble-step="<?php echo esc_attr( (string) $step ); ?>"
			<?php echo '' !== $preview ? ' data-ehdr-preview="' . esc_attr( $preview ) . '"' : ''; ?>
		>
			<?php if ( $scrim ) : ?>
				<div class="ehdr__scrim" aria-hidden="true"></div>
			<?php endif; ?>

			<div class="ehdr__bar">
			<div class="ehdr__inner">
				<?php
				$brand     = isset( $settings['brand_link'] ) ? $settings['brand_link'] : array();
				$logoUrl   = isset( $settings['logo']['url'] ) ? $settings['logo']['url'] : '';
				$brandText = isset( $settings['brand_text'] ) ? $settings['brand_text'] : '';
				?>
				<?php if ( '' !== $logoUrl || '' !== $brandText ) : ?>
					<a class="ehdr__brand"<?php $this->link_attrs( $brand ); ?>>
						<?php if ( '' !== $logoUrl ) : ?>
							<img
								class="ehdr__logo"
								src="<?php echo esc_url( $logoUrl ); ?>"
								alt="<?php echo esc_attr( $brandText ? $brandText : get_bloginfo( 'name' ) ); ?>"
								decoding="async"
							/>
						<?php endif; ?>
						<?php if ( '' !== $brandText ) : ?>
							<span class="ehdr__brand-text"><?php echo esc_html( $brandText ); ?></span>
						<?php endif; ?>
					</a>
				<?php endif; ?>

				<?php
				/*
				 * The burger sits before the menu in the markup, not after.
				 *
				 * On a phone the menu becomes a drawer positioned under the
				 * bar, and a control that opens something should come before
				 * it in reading order -- otherwise a screen reader meets the
				 * drawer's contents first and the button that opens them last.
				 */
				?>
				<button class="ehdr__burger" type="button" aria-label="<?php echo esc_attr__( 'Menu', 'numbered-accordion' ); ?>">
					<span></span><span></span><span></span>
				</button>

				<nav class="ehdr__nav"><div class="ehdr__nav-inner">
				<ul class="ehdr__menu">
					<?php
					foreach ( $items as $index => $item ) :
						$label = isset( $item['label'] ) ? $item['label'] : '';

						if ( '' === $label ) {
							continue;
						}

						$hasPanel = ! empty( $item['has_panel'] ) && 'yes' === $item['has_panel'];
						$links    = $hasPanel ? $this->panel_rows( $item ) : array();
						$blurb    = isset( $item['panel_blurb'] ) ? $item['panel_blurb'] : '';
						$eyebrow  = isset( $item['panel_eyebrow'] ) ? $item['panel_eyebrow'] : '';
						$figure   = isset( $item['panel_image']['url'] ) ? $item['panel_image']['url'] : '';

						/*
						 * The pictures a link swaps in, keyed by its place in
						 * the list, and empty on the panels where no link
						 * carries one -- which is every panel saved before
						 * this, so their markup comes out unchanged.
						 */
						$swaps = array();

						foreach ( $links as $n => $row ) {
							if ( '' !== $row['image'] ) {
								$swaps[ $n + 1 ] = $row['image'];
							}
						}

						// A panel can be nothing but links with pictures on
						// them, in which case the first of those is what the
						// panel rests on and the aside exists because of them.
						if ( '' === $figure && $swaps ) {
							$figure = reset( $swaps );
						}

						// A panel with nothing in it is not a panel. Without
						// this an item switched to "opens a panel" and then
						// left empty gets a caret that opens a white strip.
						$hasPanel = $hasPanel && ( $links || '' !== $blurb || '' !== $eyebrow || '' !== $figure );

						// The panel has two sides: the list, and the picture
						// with whatever the panel says about itself under it.
						// Either can be missing, and when one is the other
						// takes the whole width -- a two-column grid with one
						// thing in it is a panel half full of nothing.
						$aside = ( '' !== $figure || '' !== $blurb || '' !== $eyebrow );
						$split = ( $links && $aside );

						// And a panel that is only links is a dropdown rather
						// than a mega menu: it sizes to its list and hangs
						// under the word that opened it, instead of stretching
						// four short rows across the width of the header.
						$drop = ( $hasPanel && $links && ! $aside );
						?>
						<?php
						// The item a visitor is inside of: its own page, or any page its panel lists.
						$here = self::is_current( isset( $item['link']['url'] ) ? $item['link']['url'] : '' );

						foreach ( $links as $row ) {
							$here = $here || self::is_current( isset( $row['link']['url'] ) ? $row['link']['url'] : '' );
						}
						?>
						<li class="ehdr__item<?php echo $drop ? ' ehdr__item--drop' : ''; ?><?php echo $here ? ' ehdr__item--current' : ''; ?>">
							<a class="ehdr__link"<?php $this->link_attrs( isset( $item['link'] ) ? $item['link'] : array() ); ?>>
								<?php $this->label( $label, $anim ); ?>
								<?php
								if ( $hasPanel ) {
									$this->icon( 'caret' );
								}
								?>
							</a>

							<?php
							/*
							 * The drawer's own way in, and the reason the
							 * label above it can stay a link.
							 *
							 * On a phone the first tap on an item used to open
							 * its panel and the second used to close it again,
							 * so the page behind the word -- /services, the
							 * one someone tapped "Services" to reach -- was
							 * not reachable from the menu at all. Splitting
							 * the row is the arrangement every phone menu has
							 * trained people to expect: the word goes to the
							 * page, the chevron beside it opens the list.
							 *
							 * It is a second copy of the caret rather than the
							 * one in the link moved out here, because on a
							 * desktop the caret belongs inside the link: it is
							 * part of the label, it takes the underline with
							 * it, and a button in the middle of a horizontal
							 * menu row is a tab stop nobody wanted. One of the
							 * two is displayed at any width, never both.
							 */
							?>
							<?php if ( $hasPanel ) : ?>
								<button class="ehdr__toggle" type="button" aria-expanded="false"
									aria-label="<?php echo esc_attr( sprintf( /* translators: %s: the menu item's label. */ __( 'Open the %s menu', 'numbered-accordion' ), $label ) ); ?>">
									<?php $this->icon( 'caret' ); ?>
								</button>
							<?php endif; ?>

							<?php if ( $hasPanel ) : ?>
								<div class="ehdr__panel">
									<div class="ehdr__panel-inner<?php echo $split ? '' : ' ehdr__panel-inner--solo'; ?>">
										<?php if ( $links ) : ?>
											<ul class="ehdr__links">
												<?php foreach ( $links as $row_i => $row ) : ?>
													<?php $row_n = $row_i + 1; ?>
													<li>
														<a class="ehdr__panel-link"<?php $this->link_attrs( $row['link'] ); ?><?php echo isset( $swaps[ $row_n ] ) ? ' data-ehdr-swap="' . esc_attr( (string) $row_n ) . '"' : ''; ?>>
															<span>
																<?php $this->label( $row['label'], 'scramble' === $anim ? 'scramble' : 'none' ); ?>
																<?php if ( '' !== $row['note'] ) : ?>
																	<small><?php echo esc_html( $row['note'] ); ?></small>
																<?php endif; ?>
															</span>
															<?php $this->icon( 'arrow' ); ?>
														</a>
													</li>
												<?php endforeach; ?>
											</ul>
										<?php endif; ?>

										<?php if ( $aside ) : ?>
											<div class="ehdr__panel-aside">
												<?php if ( '' !== $figure ) : ?>
													<?php
													/*
													 * The picture, and the ones a link swaps in
													 * stacked over it.
													 *
													 * The layers carry `data-ehdr-src` rather than
													 * `src`, and the script fills them in when the
													 * panel first opens. A panel is in the page at
													 * full size with only its opacity down, so a
													 * lazy image inside one is in the viewport and
													 * fetched on load like any other -- six photos
													 * for a menu nobody has touched, on every page
													 * of the site. Hydrating on open costs one
													 * fetch at the moment somebody has shown an
													 * interest, and leaves a visitor with no
													 * JavaScript the resting picture, which is
													 * what they had before.
													 */
													?>
													<figure class="ehdr__figure<?php echo $swaps ? ' ehdr__figure--swap' : ''; ?>">
														<img class="ehdr__figure-img is-on" data-ehdr-rest src="<?php echo esc_url( $figure ); ?>" alt="" loading="lazy" decoding="async" />
														<?php foreach ( $swaps as $swap_n => $swap_url ) : ?>
															<img class="ehdr__figure-img" data-ehdr-i="<?php echo esc_attr( (string) $swap_n ); ?>" data-ehdr-src="<?php echo esc_url( $swap_url ); ?>" alt="" decoding="async" />
														<?php endforeach; ?>
													</figure>
												<?php endif; ?>

												<?php if ( '' !== $blurb || '' !== $eyebrow ) : ?>
													<p class="ehdr__blurb">
														<?php if ( '' !== $eyebrow ) : ?>
															<strong><?php echo esc_html( $eyebrow ); ?></strong>
														<?php endif; ?>
														<?php echo esc_html( $blurb ); ?>
													</p>
												<?php endif; ?>
											</div>
										<?php endif; ?>
									</div>
								</div>
							<?php endif; ?>
						</li>
						<?php
					endforeach;
					?>

				</ul>
				<?php if ( $cta && '' !== $ctaText ) : ?>
					<a class="ehdr__cta ehdr__drawer-cta"<?php $this->link_attrs( $ctaLink ); ?>><?php echo esc_html( $ctaText ); ?></a>
				<?php endif; ?>
				</div></nav>

				<?php if ( $cta && '' !== $ctaText ) : ?>
					<a class="ehdr__cta"<?php $this->link_attrs( $ctaLink ); ?>><?php echo esc_html( $ctaText ); ?></a>
				<?php endif; ?>
			</div>
			</div>
		</div>
		<?php if ( $hold ) : ?>
			<div class="ehdr-spacer" data-ehdr-hold></div>
		<?php endif; ?>
		<?php
	}
}
