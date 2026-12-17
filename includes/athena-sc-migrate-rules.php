<?php
/**
 * The Athena v1 to v2 markup rules used by `wp athena-sc migrate`.
 *
 * Every rule comes from Athena v2's migration guide. A class or
 * attribute falls into one of these categories:
 *
 * - rename:  a one-to-one replacement that `migrate run` can apply.
 * - manual:  no exact equivalent, or markup that needs a restructure.
 * - brand:   a retired brand class with no mapping. The mapped ones
 *            (see $brand_renames) are renames, and `run` applies them.
 * - v2-only: a Bootstrap 5 class Athena v1 never had. It did nothing
 *            under v1 and starts working under v2.
 **/
if ( ! class_exists( 'ATHENA_SC_Migrate_Rules' ) ) {
	class ATHENA_SC_Migrate_Rules {

		const RENAME  = 'rename';
		const MANUAL  = 'manual';
		const BRAND   = 'brand';
		const V2_ONLY = 'v2-only';

		/**
		 * Breakpoint infixes used by v1's responsive classes.
		 */
		const BP = '(-(?:sm|md|lg|xl))?';

		/**
		 * Exact class renames. An empty string removes the class.
		 *
		 * @var array
		 */
		private static $renames = array(
			'no-gutters'                 => 'g-0',
			'embed-responsive'           => 'ratio',
			'embed-responsive-21by9'     => 'ratio-21x9',
			'embed-responsive-16by9'     => 'ratio-16x9',
			'embed-responsive-4by3'      => 'ratio-4x3',
			'embed-responsive-1by1'      => 'ratio-1x1',
			'embed-responsive-item'      => '',
			'border-left-0'              => 'border-start-0',
			'border-right-0'             => 'border-end-0',
			'rounded-left'               => '',
			'rounded-right'              => '',
			'hidden-print'               => 'd-print-none',
			'visible-print-block'        => 'd-none d-print-block',
			'visible-print-inline'       => 'd-none d-print-inline',
			'visible-print-inline-block' => 'd-none d-print-inline-block',
			'sr-only'                    => 'visually-hidden',
			'sr-only-focusable'          => 'visually-hidden-focusable',
			'pointer-events-none'        => 'pe-none',
			'pointer-events-auto'        => 'pe-auto',
			'position-sticky-top'        => 'sticky-top',
			'object-fit-scale-down'      => 'object-fit-scale',
			'font-weight-light'          => 'fw-light',
			'font-weight-normal'         => 'fw-normal',
			'font-weight-bold'           => 'fw-bold',
			'font-weight-black'          => 'fw-black',
			'font-italic'                => 'fst-italic',
			'text-inverse'               => 'text-white',
			'hover-text-inverse'         => 'hover-text-white',
			'hover-child-text-inverse'   => 'hover-child-text-white',
			'bg-faded'                   => 'bg-body-tertiary',
			'blockquote-reverse'         => 'text-end',
			'btn-inverse'                => 'btn-light',
			'btn-outline-inverse'        => 'btn-outline-light',
			'card-block'                 => 'card-body',
			'card-faded'                 => 'bg-body-tertiary',
			'navbar-light'               => '',
			'navbar-toggleable-xs'       => 'navbar-expand-sm',
			'navbar-toggleable-sm'       => 'navbar-expand-md',
			'navbar-toggleable-md'       => 'navbar-expand-lg',
			'navbar-toggleable-lg'       => 'navbar-expand-xl',
			'form-control-label'         => 'form-label',
			'col-form-legend'            => 'col-form-label',
			'form-control-static'        => 'form-control-plaintext',
			'form-control-file'          => 'form-control',
			'form-control-range'         => 'form-range',
			'custom-select'              => 'form-select',
			'input-group-addon'          => 'input-group-text',
			'table-inverse'              => 'table-dark',
			'thead-inverse'              => 'table-dark',
			'thead-default'              => 'table-light',
			'dropdown-menu-right'        => 'dropdown-menu-end',
			'dropdown-menu-left'         => 'dropdown-menu-start',
			'popover-title'              => 'popover-header',
			'popover-content'            => 'popover-body',
			// White in v1 and black in v2. `migrate run` happens once,
			// on content written for v1, so these always meant white.
			'bg-secondary'               => 'bg-white',
			'card-secondary'             => '',
		);

		/**
		 * Retired brand classes, mapped the way Athena v2's compatibility
		 * layer (framework-v1-compat.scss) displays them, so a migrated
		 * page with compat off looks like the unmigrated page with compat
		 * on. An empty string removes the class. Metallic Gold and
		 * .bg-complementary-t-* are handled in classify_class().
		 *
		 * @var array
		 */
		private static $brand_renames = array(
			// Complementary blue → black.
			'bg-complementary'            => 'text-bg-secondary',
			'bg-complementary-link'       => 'bg-secondary-link',
			'text-complementary'          => 'text-black',
			'text-complementary-aw'       => 'text-black',
			'badge-complementary'         => 'text-bg-secondary',
			'card-complementary'          => 'text-bg-secondary border-secondary',
			'card-outline-complementary'  => 'border-secondary',
			'btn-complementary'           => 'btn-secondary',
			'btn-outline-complementary'   => 'btn-outline-secondary',
			'btn-outline-i-complementary' => 'btn-outline-light',
			// The serif faces fall back to the body face.
			'font-serif'                  => '',
			'font-slab-serif'             => '',
			// Neither v2 nor its compatibility layer has pills or circles.
			'badge-pill'                  => '',
			'rounded-circle'              => '',
		);

		/**
		 * Classes that need a person to fix them, with the reason.
		 *
		 * @var array
		 */
		private static $manual = array(
			'card-deck'               => 'Use grid columns or .row-cols-*',
			'card-columns'            => 'Use grid columns or .row-cols-*',
			'card-blockquote'         => 'Use a .blockquote inside .card-body',
			'card-inverse'            => 'Use .text-bg-dark or data-bs-theme="dark"',
			'card-outline-inverse'    => 'No v2 equivalent',
			'card-outline-i-complementary' => 'No v2 equivalent',
			'media'                   => 'Use flex utilities (.d-flex)',
			'media-body'              => 'Use flex utilities (.flex-grow-1)',
			'text-hide'               => 'Removed; use visually hidden text',
			'text-justify'            => 'Removed in v2',
			'text-gray-dark'          => 'Use .text-body-secondary or .text-dark',
			'text-inverse-aw'         => 'No v2 equivalent',
			'bg-inverse'              => 'Use .bg-dark, .text-bg-dark or data-bs-theme="dark"',
			'bg-inverse-link'         => 'No v2 equivalent',
			'bg-secondary-link'       => 'No v2 equivalent',
			'badge-inverse'           => 'No v2 equivalent',
			'navbar-inverse'          => 'Use data-bs-theme="dark" with .bg-dark',
			'navbar-toggleable'       => 'Use .navbar-expand-*',
			'navbar-toggleable-xl'    => 'No v2 equivalent (v2 has no xxl breakpoint)',
			'navbar-toggler-left'     => 'Removed; order the toggler in markup',
			'navbar-toggler-right'    => 'Removed; order the toggler in markup',
			'navbar-toggle'           => 'Use .navbar-toggler',
			'pre-scrollable'          => 'Use a max-height with .overflow-y-auto',
			'btn-block'               => 'Use .w-100, or wrap buttons in .d-grid',
			'close'                   => 'Use .btn-close (an empty button with aria-label)',
			'jumbotron-hr'            => 'No v2 equivalent',
			'list-group-item-heading' => 'No v2 equivalent',
			'list-group-item-text'    => 'No v2 equivalent',
			'form-group'              => 'Use spacing utilities, such as .mb-3',
			'form-inline'             => 'Use grid or flex utilities',
			'form-control-feedback'   => 'Use .valid-feedback or .invalid-feedback',
			'form-control-success'    => 'Use .is-valid on the control',
			'form-control-warning'    => 'Use .is-valid or .is-invalid on the control',
			'form-control-danger'     => 'Use .is-invalid on the control',
			'has-success'             => 'Use .is-valid on the control, or .was-validated on the form',
			'has-warning'             => 'Use .is-valid or .is-invalid on the control',
			'has-danger'              => 'Use .is-invalid on the control, or .was-validated on the form',
			'has-feedback'            => 'Use .valid-feedback or .invalid-feedback',
			'custom-control'          => 'Use .form-check',
			'custom-checkbox'         => 'Use .form-check with .form-check-input',
			'custom-radio'            => 'Use .form-check with .form-check-input',
			'custom-control-input'    => 'Use .form-check-input',
			'custom-control-indicator'   => 'Use .form-check-input',
			'custom-control-description' => 'Use .form-check-label',
			'custom-controls-stacked' => 'Use stacked .form-check elements',
			'custom-select-sm'        => 'Use .form-select-sm',
			'custom-select-lg'        => 'Use .form-select-lg',
			'custom-file'             => 'Use .form-control with type="file"',
			'custom-file-input'       => 'Use .form-control with type="file"',
			'custom-file-control'     => 'Use .form-control with type="file"',
			'input-group-btn'         => 'Place the .btn directly inside .input-group',
			'btn-group-toggle'        => 'Rebuild as .btn-check inputs with .btn labels',
		);

		/**
		 * Bootstrap 5 classes Athena v1 never defined.
		 *
		 * @var array
		 */
		private static $v2_only = array(
			'text-dark', 'text-light', 'bg-dark', 'bg-light',
			'shadow', 'shadow-sm', 'shadow-lg',
		);

		/**
		 * The data- attributes each Bootstrap component reads from its
		 * toggle, keyed by `data-toggle` value. Other scripts (lightboxes,
		 * for example) use data-toggle too, and an attribute is only
		 * renamed when the component on that element reads it, so any
		 * other script reading the same attribute keeps working.
		 *
		 * @var array
		 */
		private static $toggle_attributes = array(
			'collapse' => array( 'toggle', 'target' ),
			'modal'    => array( 'toggle', 'target', 'backdrop', 'keyboard', 'focus' ),
			'dropdown' => array( 'toggle', 'offset', 'boundary', 'reference', 'display' ),
			'tab'      => array( 'toggle', 'target' ),
			'pill'     => array( 'toggle', 'target' ),
			'button'   => array( 'toggle' ),
			'tooltip'  => array( 'toggle', 'placement', 'title', 'trigger', 'html', 'container', 'delay', 'animation', 'selector', 'offset', 'boundary' ),
			'popover'  => array( 'toggle', 'placement', 'title', 'content', 'trigger', 'html', 'container', 'delay', 'animation', 'selector', 'offset', 'boundary' ),
		);

		/**
		 * Returns the rule for a single class, or null if it needs no change.
		 *
		 * @since 1.0.0
		 * @param string $class A class name.
		 * @return array|null Keys: category, to (rename only), note.
		 */
		public static function classify_class( $class ) {
			$bp = self::BP;

			if ( isset( self::$renames[ $class ] ) ) {
				return self::rule( self::RENAME, self::$renames[ $class ] );
			}

			if ( isset( self::$manual[ $class ] ) ) {
				return self::rule( self::MANUAL, null, self::$manual[ $class ] );
			}

			if ( in_array( $class, self::$v2_only, true ) ) {
				return self::rule( self::V2_ONLY, null, 'Did nothing under v1; takes effect under v2' );
			}

			// Retired brand elements: complementary blue, Metallic
			// Gold, the serif faces, pills and circles.
			if ( isset( self::$brand_renames[ $class ] ) ) {
				return self::rule( self::RENAME, self::$brand_renames[ $class ], 'Retired brand class' );
			}

			if ( preg_match( '/^bg-complementary-t-(\d)$/', $class, $m ) ) {
				return self::rule( self::RENAME, 'bg-secondary-t-' . $m[1], 'Retired brand class' );
			}

			// Metallic Gold → the matching Bold Gold shade, which v2
			// names after its primary color.
			if (
				preg_match( '/^(bg)-metallic(-(?:lightest|lighter|darker|darkest))?(-link|-t-\d)?$/', $class, $m )
				|| preg_match( '/^(text)-metallic(-(?:lightest|lighter|darker|darkest))?$/', $class, $m )
			) {
				return self::rule( self::RENAME, $m[1] . '-primary' . ( isset( $m[2] ) ? $m[2] : '' ) . ( isset( $m[3] ) ? $m[3] : '' ), 'Retired brand class' );
			}

			if ( preg_match( '/(^|-)(complementary|metallic)(-|$)/', $class ) ) {
				return self::rule( self::BRAND, null, 'Retired brand class with no v2 equivalent' );
			}

			$patterns = array(
				// Spacing: .ml-* .mr-* .pl-* .pr-* → .ms-* .me-* .ps-* .pe-*
				'/^m(l|r)' . $bp . '-(\d+|auto)$/' => function ( $m ) {
					return 'm' . ( $m[1] === 'l' ? 's' : 'e' ) . $m[2] . '-' . $m[3];
				},
				'/^p(l|r)' . $bp . '-(\d+)$/'      => function ( $m ) {
					return 'p' . ( $m[1] === 'l' ? 's' : 'e' ) . $m[2] . '-' . $m[3];
				},
				'/^float' . $bp . '-(left|right)$/' => function ( $m ) {
					return 'float' . $m[1] . '-' . ( $m[2] === 'left' ? 'start' : 'end' );
				},
				'/^text' . $bp . '-(left|right)$/'  => function ( $m ) {
					return 'text' . $m[1] . '-' . ( $m[2] === 'left' ? 'start' : 'end' );
				},
				'/^flex' . $bp . '-(first|last|unordered)$/' => function ( $m ) {
					$order = array( 'first' => 'first', 'last' => 'last', 'unordered' => '0' );
					return 'order' . $m[1] . '-' . $order[ $m[2] ];
				},
				'/^hidden-(xs|sm|md|lg|xl)-up$/'   => function ( $m ) {
					return $m[1] === 'xs' ? 'd-none' : 'd-' . $m[1] . '-none';
				},
				'/^text-(primary|secondary|default|success|info|warning|danger)-aw$/' => function ( $m ) {
					return 'text-' . $m[1] . '-emphasis';
				},
				'/^badge-(primary|secondary|default|success|info|warning|danger)$/' => function ( $m ) {
					return 'text-bg-' . $m[1];
				},
				'/^card-(primary|default|success|info|warning|danger)$/' => function ( $m ) {
					return 'text-bg-' . $m[1];
				},
				'/^card-outline-(primary|secondary|default|success|info|warning|danger)$/' => function ( $m ) {
					return 'border-' . $m[1];
				},
			);

			foreach ( $patterns as $pattern => $to ) {
				if ( preg_match( $pattern, $class, $m ) ) {
					return self::rule( self::RENAME, $to( $m ) );
				}
			}

			if ( preg_match( '/^hidden-(xs|sm|md|lg|xl)-down$/', $class ) ) {
				return self::rule( self::MANUAL, null, 'Use .d-none with a .d-{breakpoint}-* display class' );
			}

			if ( preg_match( '/^(push|pull)' . $bp . '(-\d+)?$/', $class ) ) {
				return self::rule( self::MANUAL, null, 'Use .order-* (and .offset-*)' );
			}

			if ( preg_match( '/^bg-(inverse|secondary)-t-\d$/', $class ) ) {
				return self::rule( self::MANUAL, null, 'No exact v2 equivalent; for dark surfaces use .bg-dark-t-*' );
			}

			return null;
		}

		/**
		 * Returns the findings for one element's class list. Handles the
		 * cases where a class's rule depends on the classes around it.
		 *
		 * @since 1.0.0
		 * @param array $classes The element's classes.
		 * @return array A list of findings (item, category, to, note).
		 */
		public static function classify_classes( $classes ) {
			$classes  = array_values( array_unique( array_filter( array_map( 'trim', $classes ), 'strlen' ) ) );
			$findings = array();

			foreach ( $classes as $class ) {
				$rule = self::classify_class( $class );

				// v1 used .sr-only and .sr-only-focusable together.
				// v2's .visually-hidden-focusable does both jobs, and
				// keeping .visually-hidden would hide it on focus too.
				if ( $class === 'sr-only' && in_array( 'sr-only-focusable', $classes, true ) ) {
					$rule = self::rule( self::RENAME, '' );
				}

				// Under v2, .fade without .show is fully transparent,
				// so the hover helpers would never reveal the element.
				if ( $class === 'fade' && array_intersect( array( 'hover-hide', 'hover-child-hide' ), $classes ) ) {
					$rule = self::rule( self::RENAME, '' );
				}

				if ( $rule ) {
					$findings[] = array( 'kind' => 'class', 'item' => $class ) + $rule;
				}
			}

			return $findings;
		}

		/**
		 * Returns the findings for one element's data- attributes.
		 *
		 * Only elements that Bootstrap's JavaScript reads are renamed, so
		 * a lightbox's data-toggle is left alone.
		 *
		 * @since 1.0.0
		 * @param array $attributes data- attribute values, keyed by name without the prefix.
		 * @param array $classes The element's classes.
		 * @return array A list of findings (item, category, to, note).
		 */
		public static function classify_data_attributes( $attributes, $classes ) {
			$findings = array();
			$value    = function ( $name ) use ( $attributes ) {
				return isset( $attributes[ $name ] ) && is_string( $attributes[ $name ] ) ? strtolower( trim( $attributes[ $name ] ) ) : '';
			};

			$toggle = $value( 'toggle' );
			$names  = isset( self::$toggle_attributes[ $toggle ] ) ? self::$toggle_attributes[ $toggle ] : array();

			if ( in_array( $value( 'dismiss' ), array( 'alert', 'modal' ), true ) ) {
				$names[] = 'dismiss';
			}

			if ( $value( 'spy' ) === 'scroll' ) {
				$names = array_merge( $names, array( 'spy', 'target', 'offset' ) );
			}

			// Options set on the component itself rather than its toggle.
			if ( in_array( 'collapse', $classes, true ) ) {
				$names[] = 'parent';
			}

			if ( in_array( 'modal', $classes, true ) ) {
				$names = array_merge( $names, array( 'backdrop', 'keyboard', 'focus' ) );
			}

			// v1 put data-parent on the toggle. Bootstrap 5 reads it
			// from the .collapse element, so it has to move.
			if ( $toggle === 'collapse' && isset( $attributes['parent'] ) && ! isset( $attributes['bs-parent'] ) ) {
				$findings[] = array( 'kind' => 'attribute', 'item' => 'data-parent' ) + self::rule( self::MANUAL, null, 'Move to the .collapse element as data-bs-parent' );
			}

			// Bootstrap 5 dropped checkbox and radio button groups. A
			// renamed attribute would do nothing, so a person rebuilds
			// the group with .btn-check inputs instead.
			if ( $toggle === 'buttons' && ! isset( $attributes['bs-toggle'] ) ) {
				$findings[] = array( 'kind' => 'attribute', 'item' => 'data-toggle' ) + self::rule( self::MANUAL, null, 'data-toggle="buttons" was removed in v2; rebuild as .btn-check inputs with .btn labels' );
			}

			foreach ( array_unique( $names ) as $name ) {
				if ( ! array_key_exists( $name, $attributes ) || array_key_exists( 'bs-' . $name, $attributes ) ) {
					continue;
				}

				$findings[] = array( 'kind' => 'attribute', 'item' => 'data-' . $name ) + self::rule( self::RENAME, 'data-bs-' . $name );
			}

			return $findings;
		}

		/**
		 * Returns the findings for a shortcode's attributes.
		 *
		 * @since 1.0.0
		 * @param string $tag The shortcode tag.
		 * @param array  $atts Parsed attributes.
		 * @return array A list of findings (item, category, to, note).
		 */
		public static function classify_shortcode( $tag, $atts ) {
			$findings = array();

			if ( ! is_array( $atts ) ) {
				return $findings;
			}

			$classes = array();

			if ( isset( $atts['class'] ) && is_string( $atts['class'] ) ) {
				$classes = preg_split( '/\s+/', $atts['class'] );
			}

			// [jumbotron] and [container] output their type as a class,
			// and content sometimes adds more classes there.
			if ( in_array( $tag, array( 'jumbotron', 'container' ), true ) && isset( $atts['type'] ) && is_string( $atts['type'] ) ) {
				$classes = array_merge( $classes, preg_split( '/\s+/', $atts['type'] ) );
			}

			$findings = self::classify_classes( $classes );

			// These still output their v1 class on v2; the markup needs
			// restructuring, so they are reported.
			if ( in_array( $tag, array( 'card-deck', 'card-columns' ), true ) ) {
				$findings[] = array( 'kind' => 'class', 'item' => $tag ) + self::classify_class( $tag );
			}

			// [col]'s push and pull options output .push-* and .pull-*.
			if ( $tag === 'col' ) {
				foreach ( array( 'xs', 'sm', 'md', 'lg', 'xl' ) as $bp ) {
					foreach ( array( 'push', 'pull' ) as $type ) {
						$key = $bp . '_' . $type;
						if ( isset( $atts[ $key ] ) && $atts[ $key ] !== '' ) {
							$class      = $type . ( $bp === 'xs' ? '' : '-' . $bp ) . ( $atts[ $key ] === 'none' ? '' : '-' . $atts[ $key ] );
							$rule       = self::classify_class( $class );
							if ( $rule ) {
								$findings[] = array( 'kind' => 'class', 'item' => $class ) + $rule;
							}
						}
					}
				}
			}

			return $findings;
		}

		/**
		 * Returns the findings in a stylesheet or script: v1 class
		 * selectors, v1 data- attribute selectors and jQuery plugin calls.
		 *
		 * @since 1.0.0
		 * @param string $text CSS or JavaScript source.
		 * @return array A list of findings (item, category, to, note).
		 */
		public static function classify_source( $text ) {
			$findings = array();

			if ( preg_match_all( '/\.(-?[_a-zA-Z][_a-zA-Z0-9-]*)/', $text, $matches ) ) {
				foreach ( $matches[1] as $class ) {
					$rule = self::classify_class( $class );
					if ( $rule && $rule['category'] !== self::V2_ONLY ) {
						$findings[] = array( 'kind' => 'selector', 'item' => '.' . $class ) + $rule;
					}
				}
			}

			// Only the attributes that identify a Bootstrap component;
			// names like data-title are too common in other scripts.
			if ( preg_match_all( '/data-(toggle|target|dismiss|parent|spy)\b/', $text, $matches ) ) {
				foreach ( $matches[1] as $name ) {
					$findings[] = array( 'kind' => 'selector', 'item' => 'data-' . $name ) + self::rule( self::MANUAL, null, 'Use data-bs-' . $name . ' if this targets Bootstrap' );
				}
			}

			if ( preg_match_all( '/\.(modal|collapse|dropdown|tab|tooltip|popover|alert|button|scrollspy)\(/', $text, $matches ) ) {
				foreach ( $matches[1] as $plugin ) {
					$findings[] = array( 'kind' => 'script', 'item' => '.' . $plugin . '()' ) + self::rule( self::MANUAL, null, 'jQuery plugin call; use Bootstrap 5\'s plain JavaScript API' );
				}
			}

			return $findings;
		}

		private static function rule( $category, $to = null, $note = '' ) {
			return array(
				'category' => $category,
				'to'       => $to,
				'note'     => $note,
			);
		}
	}
}
