<?php
/**
 * Block registry + validation + serialization.
 *
 * The AI may only emit block types listed here. Everything it produces is
 * validated and sanitized before it touches the database.
 *
 * @package Simbe_AI
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Simbe_Registry
 */
class Simbe_Registry {

	/**
	 * Core blocks the AI is allowed to emit.
	 *
	 * @return string[]
	 */
	public static function core_allowed() {
		return array(
			'core/heading',
			'core/paragraph',
			'core/buttons',
			'core/quote',
			'core/spacer',
			'core/separator',
			'core/image',
		);
	}

	/**
	 * Custom designer blocks.
	 *
	 * @return string[]
	 */
	public static function designer_allowed() {
		return array(
			'simbe/hero',
			'simbe/features',
			'simbe/pricing',
			'simbe/testimonials',
			'simbe/faq',
			'simbe/cta',
			'simbe/stats',
			'simbe/contact',
		);
	}

	/**
	 * Full allowed list.
	 *
	 * @return string[]
	 */
	public static function allowed() {
		return array_merge( self::core_allowed(), self::designer_allowed() );
	}

	/**
	 * Human-readable list for prompts.
	 *
	 * @return string
	 */
	public static function allowed_human() {
		return implode( ', ', self::allowed() );
	}

	/**
	 * Validate a raw block (from the LLM) into a safe, typed block.
	 * Returns null if the block type is not allowed or is invalid.
	 *
	 * @param mixed $raw Raw block.
	 * @return array|null
	 */
	public static function validate_block( $raw ) {
		if ( ! is_array( $raw ) ) {
			return null;
		}
		$type = isset( $raw['block'] ) ? $raw['block'] : ( isset( $raw['type'] ) ? $raw['type'] : '' );
		$type = sanitize_text_field( $type );

		if ( ! in_array( $type, self::allowed(), true ) ) {
			return null;
		}

		$attrs = isset( $raw['attrs'] ) && is_array( $raw['attrs'] ) ? $raw['attrs'] : array();

		switch ( $type ) {
			case 'core/heading':
				$content = self::inline_content( isset( $attrs['content'] ) ? $attrs['content'] : '' );
				if ( '' === $content ) {
					return null;
				}
				return array(
					'block' => $type,
					'attrs' => array(
						'content' => $content,
						'level'   => isset( $attrs['level'] ) ? max( 2, min( 4, (int) $attrs['level'] ) ) : 2,
						'align'   => self::align( $attrs, '' ),
					),
				);

			case 'core/paragraph':
				$content = self::inline_content( isset( $attrs['content'] ) ? $attrs['content'] : '' );
				if ( '' === $content ) {
					return null;
				}
				return array(
					'block' => $type,
					'attrs' => array(
						'content' => $content,
						'align'   => self::align( $attrs, '' ),
					),
				);

			case 'core/buttons':
				$buttons = array();
				$items   = isset( $attrs['items'] ) && is_array( $attrs['items'] ) ? $attrs['items'] : array();
				if ( isset( $attrs['buttons'] ) && is_array( $attrs['buttons'] ) ) {
					$items = $attrs['buttons'];
				}
				foreach ( $items as $item ) {
					if ( ! is_array( $item ) || empty( $item['text'] ) ) {
						continue;
					}
					$buttons[] = array(
						'text' => wp_kses_post( $item['text'] ),
						'url'  => self::safe_url( isset( $item['url'] ) ? $item['url'] : '' ),
					);
				}
				if ( empty( $buttons ) ) {
					return null;
				}
				return array( 'block' => $type, 'attrs' => array( 'items' => $buttons ) );

			case 'core/quote':
				$value = self::inline_content( isset( $attrs['value'] ) ? $attrs['value'] : '' );
				if ( '' === $value ) {
					return null;
				}
				return array(
					'block' => $type,
					'attrs' => array(
						'value'     => $value,
						'citation' => self::inline_content( isset( $attrs['citation'] ) ? $attrs['citation'] : '' ),
					),
				);

			case 'core/spacer':
				return array(
					'block' => $type,
					'attrs' => array(
						'height' => isset( $attrs['height'] ) ? max( 8, min( 200, (int) $attrs['height'] ) ) : 40,
					),
				);

			case 'core/separator':
				return array( 'block' => $type, 'attrs' => array() );

			case 'core/image':
				$url = self::safe_url( isset( $attrs['url'] ) ? $attrs['url'] : '' );
				if ( ! $url ) {
					return null;
				}
				return array(
					'block' => $type,
					'attrs' => array(
						'url'   => $url,
						'alt'   => isset( $attrs['alt'] ) ? sanitize_text_field( $attrs['alt'] ) : '',
						'align' => self::align( $attrs, '' ),
					),
				);

			default:
				// Designer blocks.
				return self::validate_designer( $type, $attrs );
		}
	}

	/**
	 * Validate a designer block's attrs.
	 *
	 * @param string $type  Block name.
	 * @param array  $attrs Attributes.
	 * @return array|null
	 */
	private static function validate_designer( $type, $attrs ) {
		$clean = array();

		foreach ( self::designer_fields( $type ) as $field => $spec ) {
			$raw = isset( $attrs[ $field ] ) ? $attrs[ $field ] : '';
			$clean[ $field ] = self::sanitize_field( $spec, $raw );
		}

		// A designer block with no real content is useless.
		$has_content = false;
		foreach ( $clean as $value ) {
			if ( is_array( $value ) && ! empty( $value ) ) {
				$has_content = true;
			} elseif ( is_string( $value ) && '' !== trim( $value ) ) {
				$has_content = true;
			}
		}
		if ( ! $has_content ) {
			return null;
		}

		return array( 'block' => $type, 'attrs' => $clean );
	}

	/**
	 * Field spec for each designer block (mirrors the JS config).
	 *
	 * @param string $type Block name.
	 * @return array
	 */
	public static function designer_fields( $type ) {
		$text     = array( 'type' => 'text' );
		$longtext = array( 'type' => 'longtext' );

		$fields = array(
			'simbe/hero'       => array(
				'eyebrow'         => $text,
				'title'           => $text,
				'subtitle'        => $longtext,
				'primary_label'   => $text,
				'primary_url'     => array( 'type' => 'url' ),
				'secondary_label' => $text,
				'secondary_url'   => array( 'type' => 'url' ),
				'align'           => array( 'type' => 'select', 'options' => array( 'center', 'left' ) ),
				'background'      => array( 'type' => 'select', 'options' => array( 'light', 'accent', 'dark' ) ),
			),
			'simbe/features'   => array(
				'title'    => $text,
				'subtitle' => $longtext,
				'columns'  => array(
					'type'   => 'repeat',
					'fields' => array(
						'title' => $text,
						'text'  => $longtext,
						'icon'  => $text,
					),
				),
			),
			'simbe/pricing'    => array(
				'title'    => $text,
				'subtitle' => $longtext,
				'plans'    => array(
					'type'   => 'repeat',
					'fields' => array(
						'name'     => $text,
						'price'    => $text,
						'period'   => $text,
						'features' => array(
							'type'   => 'repeat',
							'fields' => array( 'item' => $text ),
						),
						'cta'      => $text,
						'cta_url'  => array( 'type' => 'url' ),
						'featured' => array( 'type' => 'bool' ),
					),
				),
			),
			'simbe/testimonials' => array(
				'title' => $text,
				'items' => array(
					'type'   => 'repeat',
					'fields' => array(
						'quote' => $longtext,
						'name'  => $text,
						'role'  => $text,
					),
				),
			),
			'simbe/faq'        => array(
				'title' => $text,
				'items' => array(
					'type'   => 'repeat',
					'fields' => array(
						'question' => $text,
						'answer'   => $longtext,
					),
				),
			),
			'simbe/cta'        => array(
				'title'        => $text,
				'text'         => $longtext,
				'button_label' => $text,
				'button_url'   => array( 'type' => 'url' ),
				'background'   => array( 'type' => 'select', 'options' => array( 'accent', 'dark', 'light' ) ),
			),
			'simbe/stats'      => array(
				'title' => $text,
				'items' => array(
					'type'   => 'repeat',
					'fields' => array(
						'value' => $text,
						'label' => $text,
					),
				),
			),
			'simbe/contact'    => array(
				'title'        => $text,
				'text'         => $longtext,
				'email'        => array( 'type' => 'email' ),
				'phone'        => $text,
				'address'      => $longtext,
				'button_label' => $text,
			),
		);

		return isset( $fields[ $type ] ) ? $fields[ $type ] : array();
	}

	/**
	 * Sanitize one field by spec.
	 *
	 * @param array $spec Field spec.
	 * @param mixed $raw  Raw value.
	 * @return mixed
	 */
	private static function sanitize_field( $spec, $raw ) {
		$type = isset( $spec['type'] ) ? $spec['type'] : 'text';

		switch ( $type ) {
			case 'longtext':
				return wp_kses_post( (string) $raw );
			case 'url':
				return self::safe_url( $raw );
			case 'email':
				return is_email( $raw ) ? sanitize_email( $raw ) : '';
			case 'bool':
				return ! empty( $raw );
			case 'select':
				$options = isset( $spec['options'] ) ? $spec['options'] : array();
				$raw     = sanitize_text_field( (string) $raw );
				return in_array( $raw, $options, true ) ? $raw : '';
			case 'repeat':
				if ( ! is_array( $raw ) ) {
					return array();
				}
				$subfields = isset( $spec['fields'] ) ? $spec['fields'] : array();
				$items     = array();
				foreach ( $raw as $item ) {
					if ( ! is_array( $item ) ) {
						continue;
					}
					$clean_item = array();
					foreach ( $subfields as $key => $subspec ) {
						$clean_item[ $key ] = isset( $item[ $key ] ) ? self::sanitize_field( $subspec, $item[ $key ] ) : self::sanitize_field( $subspec, '' );
					}
					$items[] = $clean_item;
				}
				return $items;
			case 'text':
			default:
				return sanitize_text_field( (string) $raw );
		}
	}

	/**
	 * Normalize an alignment value.
	 *
	 * @param array  $attrs  Attributes.
	 * @param string $default Default.
	 * @return string
	 */
	private static function align( $attrs, $default ) {
		$align = isset( $attrs['align'] ) ? sanitize_key( $attrs['align'] ) : $default;
		return in_array( $align, array( 'left', 'center', 'right' ), true ) ? $align : $default;
	}

	/**
	 * Inline-only kses allowlist for heading/paragraph/quote content.
	 * Block-level tags are stripped so AI output cannot nest e.g. <p> inside <h2>.
	 *
	 * @return array
	 */
	private static function inline_allowed() {
		static $allowed = null;
		if ( null === $allowed ) {
			$allowed = wp_kses_allowed_html( 'post' );
			foreach ( array( 'p', 'div', 'blockquote', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'dl', 'dt', 'dd', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'section', 'article', 'header', 'footer', 'aside', 'nav', 'figure', 'figcaption', 'pre', 'form', 'input', 'textarea', 'select', 'button', 'video', 'audio', 'iframe', 'embed', 'object', 'hr' ) as $tag ) {
				unset( $allowed[ $tag ] );
			}
		}
		return $allowed;
	}

	/**
	 * Sanitize short-form text content to inline HTML only.
	 *
	 * @param mixed $content Raw content.
	 * @return string
	 */
	public static function inline_content( $content ) {
		return trim( wp_kses( (string) $content, self::inline_allowed() ) );
	}

	/**
	 * Allow only http/https URLs.
	 *
	 * @param mixed $url Raw url.
	 * @return string
	 */
	public static function safe_url( $url ) {
		if ( ! is_string( $url ) || '' === trim( $url ) ) {
			return '';
		}
		$url = esc_url_raw( trim( $url ) );
		if ( '' === $url ) {
			return '';
		}
		$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return '';
		}
		return $url;
	}

	/**
	 * Validate a list of blocks, dropping invalid ones.
	 *
	 * @param mixed $blocks Raw blocks.
	 * @return array
	 */
	public static function validate_blocks( $blocks ) {
		if ( ! is_array( $blocks ) ) {
			return array();
		}
		$out = array();
		foreach ( $blocks as $block ) {
			$valid = self::validate_block( $block );
			if ( $valid ) {
				$out[] = $valid;
			}
		}
		return $out;
	}

	/**
	 * Serialize validated blocks into Gutenberg comment markup.
	 *
	 * @param array $blocks Validated blocks.
	 * @return string
	 */
	public static function serialize_blocks( $blocks ) {
		$content = '';
		foreach ( $blocks as $block ) {
			$content .= self::serialize_block( $block );
		}
		return $content;
	}

	/**
	 * Serialize a single validated block.
	 *
	 * @param array $block Validated block.
	 * @return string
	 */
	private static function serialize_block( $block ) {
		$type  = $block['block'];
		$attrs = isset( $block['attrs'] ) ? $block['attrs'] : array();

		// Dynamic (designer) blocks are void.
		if ( in_array( $type, self::designer_allowed(), true ) ) {
			$json = empty( $attrs ) ? '' : wp_json_encode( $attrs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			return '<!-- wp:' . $type . ' ' . $json . ' /-->' . "\n\n";
		}

		switch ( $type ) {
			case 'core/heading':
				$level = isset( $attrs['level'] ) ? (int) $attrs['level'] : 2;
				$class = 'wp-block-heading';
				if ( ! empty( $attrs['align'] ) ) {
					$class .= ' has-text-align-' . $attrs['align'];
				}
				$meta  = array( 'level' => $level );
				if ( ! empty( $attrs['align'] ) ) {
					$meta['textAlign'] = $attrs['align'];
				}
				return '<!-- wp:' . $type . ' ' . wp_json_encode( $meta ) . ' -->'
					. '<h' . $level . ' class="' . esc_attr( $class ) . '">' . $attrs['content'] . '</h' . $level . '>'
					. '<!-- /wp:' . $type . ' -->' . "\n\n";

			case 'core/paragraph':
				$meta = array();
				if ( ! empty( $attrs['align'] ) ) {
					$meta['align'] = $attrs['align'];
				}
				$open  = empty( $meta ) ? '<!-- wp:paragraph -->' : '<!-- wp:paragraph ' . wp_json_encode( $meta ) . ' -->';
				$class = empty( $attrs['align'] ) ? '' : ' has-text-align-' . $attrs['align'];
				return $open . '<p' . ( $class ? ' class="' . esc_attr( trim( $class ) ) . '"' : '' ) . '>' . $attrs['content'] . '</p><!-- /wp:paragraph -->' . "\n\n";

			case 'core/buttons':
				$out   = '<!-- wp:buttons -->' . "\n" . '<div class="wp-block-buttons">';
				foreach ( $attrs['items'] as $btn ) {
					$out .= "\n" . '<!-- wp:button -->' . "\n"
						. '<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="' . esc_url( $btn['url'] ) . '">' . $btn['text'] . '</a></div>' . "\n"
						. '<!-- /wp:button -->';
				}
				$out .= "\n" . '</div>' . "\n" . '<!-- /wp:buttons -->' . "\n\n";
				return $out;

			case 'core/quote':
				return '<!-- wp:quote -->'
					. '<blockquote class="wp-block-quote"><p>' . $attrs['value'] . '</p>'
					. ( ! empty( $attrs['citation'] ) ? '<cite>' . $attrs['citation'] . '</cite>' : '' )
					. '</blockquote><!-- /wp:quote -->' . "\n\n";

			case 'core/spacer':
				$h = isset( $attrs['height'] ) ? (int) $attrs['height'] : 40;
				return '<!-- wp:spacer {"height":"' . $h . 'px"} -->'
					. '<div style="height:' . $h . 'px" aria-hidden="true" class="wp-block-spacer"></div>'
					. '<!-- /wp:spacer -->' . "\n\n";

			case 'core/separator':
				return '<!-- wp:separator -->' . "\n" . '<hr class="wp-block-separator has-alpha-channel-opacity"/>' . "\n" . '<!-- /wp:separator -->' . "\n\n";

			case 'core/image':
				$alt = isset( $attrs['alt'] ) ? $attrs['alt'] : '';
				$class = empty( $attrs['align'] ) ? 'wp-block-image' : 'wp-block-image align' . $attrs['align'];
				return '<!-- wp:image {"align":"' . ( isset( $attrs['align'] ) ? $attrs['align'] : '' ) . '"} -->'
					. '<figure class="' . esc_attr( $class ) . '"><img src="' . esc_url( $attrs['url'] ) . '" alt="' . esc_attr( $alt ) . '"/></figure>'
					. '<!-- /wp:image -->' . "\n\n";
		}

		return '';
	}
}
