<?php
/**
 * Server-side rendering for the designer blocks.
 *
 * @package Simbe_AI
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Simbe_Render
 */
class Simbe_Render {

	/**
	 * Render a designer block.
	 *
	 * @param array  $attrs   Block attributes.
	 * @param string $content Inner content (unused).
	 * @param object $block   Block object.
	 * @return string
	 */
	public static function render( $attrs, $content, $block ) {
		$name = isset( $block->name ) ? $block->name : '';

		switch ( $name ) {
			case 'simbe/hero':
				return self::hero( $attrs );
			case 'simbe/features':
				return self::features( $attrs );
			case 'simbe/pricing':
				return self::pricing( $attrs );
			case 'simbe/testimonials':
				return self::testimonials( $attrs );
			case 'simbe/faq':
				return self::faq( $attrs );
			case 'simbe/cta':
				return self::cta( $attrs );
			case 'simbe/stats':
				return self::stats( $attrs );
			case 'simbe/contact':
				return self::contact( $attrs );
		}

		return '';
	}

	/**
	 * Wrap inner markup in a section element.
	 *
	 * @param string $class Extra classes.
	 * @param string $bg    Background variant.
	 * @param string $inner Inner HTML.
	 * @return string
	 */
	private static function section( $class, $bg, $inner ) {
		return sprintf(
			'<section class="sb-block sb-%s sb-bg-%s"><div class="sb-container">%s</div></section>',
			esc_attr( $class ),
			esc_attr( $bg ),
			$inner
		);
	}

	/**
	 * Section heading.
	 *
	 * @param string $title Title.
	 * @param string $sub   Subtitle.
	 * @return string
	 */
	private static function heading( $title, $sub = '' ) {
		$out = '';
		if ( $title ) {
			$out .= '<h2 class="sb-heading">' . esc_html( $title ) . '</h2>';
		}
		if ( $sub ) {
			$out .= '<p class="sb-sub">' . esc_html( $sub ) . '</p>';
		}
		return $out ? '<div class="sb-head">' . $out . '</div>' : '';
	}

	/**
	 * Hero block.
	 *
	 * @param array $a Attributes.
	 * @return string
	 */
	private static function hero( $a ) {
		$a = wp_parse_args(
			(array) $a,
			array(
				'eyebrow' => '', 'title' => '', 'subtitle' => '',
				'primary_label' => '', 'primary_url' => '',
				'secondary_label' => '', 'secondary_url' => '',
				'align' => 'center', 'background' => 'light',
			)
		);
		$inner  = $a['eyebrow'] ? '<div class="sb-eyebrow">' . esc_html( $a['eyebrow'] ) . '</div>' : '';
		$inner .= $a['title'] ? '<h1 class="sb-title">' . esc_html( $a['title'] ) . '</h1>' : '';
		$inner .= $a['subtitle'] ? '<p class="sb-lead">' . esc_html( $a['subtitle'] ) . '</p>' : '';
		if ( $a['primary_label'] || $a['secondary_label'] ) {
			$inner .= '<div class="sb-buttons">';
			if ( $a['primary_label'] ) {
				$inner .= '<a class="sb-btn sb-btn-primary" href="' . esc_url( $a['primary_url'] ) . '">' . esc_html( $a['primary_label'] ) . '</a>';
			}
			if ( $a['secondary_label'] ) {
				$inner .= '<a class="sb-btn sb-btn-ghost" href="' . esc_url( $a['secondary_url'] ) . '">' . esc_html( $a['secondary_label'] ) . '</a>';
			}
			$inner .= '</div>';
		}
		$align = in_array( $a['align'], array( 'center', 'left' ), true ) ? $a['align'] : 'center';
		return sprintf(
			'<section class="sb-block sb-hero sb-align-%s sb-bg-%s"><div class="sb-container">%s</div></section>',
			esc_attr( $align ),
			esc_attr( $a['background'] ),
			$inner
		);
	}

	/**
	 * Features block.
	 *
	 * @param array $a Attributes.
	 * @return string
	 */
	private static function features( $a ) {
		$items = isset( $a['columns'] ) && is_array( $a['columns'] ) ? $a['columns'] : array();
		if ( empty( $items ) ) {
			return '';
		}
		$grid = '';
		foreach ( $items as $item ) {
			$icon = isset( $item['icon'] ) && $item['icon'] ? '<div class="sb-icon">' . esc_html( $item['icon'] ) . '</div>' : '';
			$grid .= '<div class="sb-card">' . $icon
				. '<h3 class="sb-card-title">' . esc_html( isset( $item['title'] ) ? $item['title'] : '' ) . '</h3>'
				. '<p class="sb-card-text">' . esc_html( isset( $item['text'] ) ? $item['text'] : '' ) . '</p>'
				. '</div>';
		}
		return self::section( 'features', 'light', self::heading( isset( $a['title'] ) ? $a['title'] : '', isset( $a['subtitle'] ) ? $a['subtitle'] : '' ) . '<div class="sb-grid sb-grid-3">' . $grid . '</div>' );
	}

	/**
	 * Pricing block.
	 *
	 * @param array $a Attributes.
	 * @return string
	 */
	private static function pricing( $a ) {
		$plans = isset( $a['plans'] ) && is_array( $a['plans'] ) ? $a['plans'] : array();
		if ( empty( $plans ) ) {
			return '';
		}
		$grid = '';
		foreach ( $plans as $plan ) {
			$features = '';
			if ( isset( $plan['features'] ) && is_array( $plan['features'] ) ) {
				foreach ( $plan['features'] as $f ) {
					$feature_text = is_array( $f ) && isset( $f['item'] ) ? $f['item'] : $f;
					$features    .= '<li>' . esc_html( $feature_text ) . '</li>';
				}
			}
			$cta_url = isset( $plan['cta_url'] ) ? $plan['cta_url'] : '';
			$cta     = isset( $plan['cta'] ) && $plan['cta'] ? '<a class="sb-btn sb-btn-primary" href="' . esc_url( $cta_url ) . '">' . esc_html( $plan['cta'] ) . '</a>' : '';
			$card = '<div class="sb-card' . ( ! empty( $plan['featured'] ) ? ' sb-card-featured' : '' ) . '">'
				. '<h3 class="sb-card-title">' . esc_html( isset( $plan['name'] ) ? $plan['name'] : '' ) . '</h3>'
				. '<div class="sb-price">' . esc_html( isset( $plan['price'] ) ? $plan['price'] : '' )
				. ( isset( $plan['period'] ) && $plan['period'] ? '<span class="sb-period">' . esc_html( $plan['period'] ) . '</span>' : '' ) . '</div>'
				. ( $features ? '<ul class="sb-list">' . $features . '</ul>' : '' )
				. $cta . '</div>';
			$grid .= $card;
		}
		return self::section( 'pricing', 'accent', self::heading( isset( $a['title'] ) ? $a['title'] : '', isset( $a['subtitle'] ) ? $a['subtitle'] : '' ) . '<div class="sb-grid sb-grid-3">' . $grid . '</div>' );
	}

	/**
	 * Testimonials block.
	 *
	 * @param array $a Attributes.
	 * @return string
	 */
	private static function testimonials( $a ) {
		$items = isset( $a['items'] ) && is_array( $a['items'] ) ? $a['items'] : array();
		if ( empty( $items ) ) {
			return '';
		}
		$grid = '';
		foreach ( $items as $item ) {
			$grid .= '<figure class="sb-card">'
				. '<blockquote class="sb-quote">&ldquo;' . esc_html( isset( $item['quote'] ) ? $item['quote'] : '' ) . '&rdquo;</blockquote>'
				. '<figcaption class="sb-author">' . esc_html( isset( $item['name'] ) ? $item['name'] : '' )
				. ( isset( $item['role'] ) && $item['role'] ? ' <span class="sb-role">&middot; ' . esc_html( $item['role'] ) . '</span>' : '' ) . '</figcaption>'
				. '</figure>';
		}
		return self::section( 'testimonials', 'light', self::heading( isset( $a['title'] ) ? $a['title'] : '' ) . '<div class="sb-grid sb-grid-3">' . $grid . '</div>' );
	}

	/**
	 * FAQ block.
	 *
	 * @param array $a Attributes.
	 * @return string
	 */
	private static function faq( $a ) {
		$items = isset( $a['items'] ) && is_array( $a['items'] ) ? $a['items'] : array();
		if ( empty( $items ) ) {
			return '';
		}
		$list = '<div class="sb-faq">';
		foreach ( $items as $item ) {
			$list .= '<details class="sb-faq-item"><summary>' . esc_html( isset( $item['question'] ) ? $item['question'] : '' ) . '</summary>'
				. '<p>' . esc_html( isset( $item['answer'] ) ? $item['answer'] : '' ) . '</p></details>';
		}
		$list .= '</div>';
		return self::section( 'faq', 'light', self::heading( isset( $a['title'] ) ? $a['title'] : '' ) . $list );
	}

	/**
	 * CTA block.
	 *
	 * @param array $a Attributes.
	 * @return string
	 */
	private static function cta( $a ) {
		$a   = wp_parse_args(
			(array) $a,
			array( 'title' => '', 'text' => '', 'button_label' => '', 'button_url' => '', 'background' => 'accent' )
		);
		$btn = '';
		if ( $a['button_label'] ) {
			$btn = '<a class="sb-btn sb-btn-inverse" href="' . esc_url( $a['button_url'] ) . '">' . esc_html( $a['button_label'] ) . '</a>';
		}
		$inner = '<h2 class="sb-title">' . esc_html( $a['title'] ) . '</h2>'
			. ( $a['text'] ? '<p class="sb-lead">' . esc_html( $a['text'] ) . '</p>' : '' )
			. ( $btn ? '<div class="sb-buttons">' . $btn . '</div>' : '' );
		return sprintf(
			'<section class="sb-block sb-cta sb-bg-%s sb-align-center"><div class="sb-container">%s</div></section>',
			esc_attr( $a['background'] ),
			$inner
		);
	}

	/**
	 * Stats block.
	 *
	 * @param array $a Attributes.
	 * @return string
	 */
	private static function stats( $a ) {
		$items = isset( $a['items'] ) && is_array( $a['items'] ) ? $a['items'] : array();
		if ( empty( $items ) ) {
			return '';
		}
		$row = '';
		foreach ( $items as $item ) {
			$row .= '<div class="sb-stat"><div class="sb-stat-value">' . esc_html( isset( $item['value'] ) ? $item['value'] : '' ) . '</div>'
				. '<div class="sb-stat-label">' . esc_html( isset( $item['label'] ) ? $item['label'] : '' ) . '</div></div>';
		}
		return self::section( 'stats', 'dark', self::heading( isset( $a['title'] ) ? $a['title'] : '' ) . '<div class="sb-stats">' . $row . '</div>' );
	}

	/**
	 * Contact block.
	 *
	 * @param array $a Attributes.
	 * @return string
	 */
	private static function contact( $a ) {
		$a   = wp_parse_args(
			(array) $a,
			array( 'title' => '', 'text' => '', 'email' => '', 'phone' => '', 'address' => '', 'button_label' => '' )
		);
		$rows = '';
		if ( $a['email'] ) {
			$rows .= '<li><strong>' . esc_html__( 'Email', 'draftpilot-ai-site-editor' ) . '</strong><a href="mailto:' . esc_attr( $a['email'] ) . '">' . esc_html( $a['email'] ) . '</a></li>';
		}
		if ( $a['phone'] ) {
			$rows .= '<li><strong>' . esc_html__( 'Phone', 'draftpilot-ai-site-editor' ) . '</strong>' . esc_html( $a['phone'] ) . '</li>';
		}
		if ( $a['address'] ) {
			$rows .= '<li><strong>' . esc_html__( 'Address', 'draftpilot-ai-site-editor' ) . '</strong>' . esc_html( $a['address'] ) . '</li>';
		}

		$inner = self::heading( $a['title'], $a['text'] );
		if ( $rows ) {
			$inner .= '<ul class="sb-contact">' . $rows . '</ul>';
		}
		if ( $a['email'] ) {
			$inner .= '<a class="sb-btn sb-btn-primary" href="mailto:' . esc_attr( $a['email'] ) . '">' . esc_html( $a['button_label'] ? $a['button_label'] : __( 'Get in touch', 'draftpilot-ai-site-editor' ) ) . '</a>';
		}
		return self::section( 'contact', 'light', $inner );
	}
}
