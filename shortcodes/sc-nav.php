<?php
/**
 * Provides a shortcode for the .nav class
 **/
if ( ! class_exists( 'NavSC' ) ) {
	class NavSC extends ATHENA_SC_Shortcode {
		public
			$command = 'nav',
			$name = 'Nav',
			$desc = 'Wraps content in an Athena nav.',
			$content = true,
			$group = 'Athena Framework - Navs';

		/**
		 * Returns the shortcode's fields.
		 *
		 * @author Jo Dickson
		 * @since 1.0.0
		 *
		 * @return Array | The shortcode's fields.
		 **/
		public function fields() {
			return array(
				array(
					'param'   => 'element_type',
					'name'    => 'Element Type',
					'desc'    => 'Specify the type of element to use for the nav. Unordered lists (ul) are used by default.',
					'type'    => 'select',
					'options' => $this->element_type_options(),
					'default' => 'ul'
				),
				array(
					'param'   => 'class',
					'name'    => 'CSS Classes',
					'type'    => 'text'
				),
				array(
					'param'   => 'style',
					'name'    => 'Inline Styles',
					'desc'    => 'Any additional styles for the nav.',
					'type'    => 'text'
				),
				array(
					'param'   => 'tablist',
					'name'    => 'Controls Tab Panes',
					'desc'    => 'Check this checkbox if the nav contains links that toggle tab panes when clicked. Applies role="tablist" to the generated nav element.',
					'type'    => 'checkbox'
				),
				array(
					'param'   => 'label',
					'name'    => 'Label (ARIA)',
					'desc'    => 'Short descriptive text for this nav; required if Element Type is set to "nav (semantic navigation element)".',
					'type'    => 'text'
				)
			);
		}

		public function element_type_options() {
			return array(
				'ul'  => 'ul (unordered list)',
				'nav' => 'nav (semantic navigation element)',
				'div' => 'div'
			);
		}

		/**
		 * Wraps content inside of an element with class .nav
		 **/
		public function callback( $atts, $content='' ) {
			$atts = shortcode_atts( $this->defaults(), $atts );

			$styles     = $atts['style'];
			$classes    = array_unique( array_merge( array( 'nav' ), explode( ' ', $atts['class'] ) ) );
			$elem       = array_key_exists( $atts['element_type'], $this->element_type_options() ) ? $atts['element_type'] : $this->defaults( 'element_type' );
			$tablist    = filter_var( $atts['tablist'], FILTER_VALIDATE_BOOLEAN );
			$label      = $atts['label'];
			$attributes = array();

			if ( $tablist ) {
				// Set the "role" attribute, if applicable
				$attributes[] = 'role="tablist"';

				// If this is a dynamic, vertical tablist, add `aria-orientation` attr
				if ( in_array( 'flex-column', $classes ) ) {
					$attributes[] = 'aria-orientation="vertical"';
				}
			}

			if ( $elem === 'nav' ) {
				// If this is a semantic <nav> element, add `aria-label` attr
				$attributes[] = 'aria-label="' . $label . '"';
			}

			ob_start();
		?>
			<<?php echo $elem; ?> class="<?php echo implode( ' ', $classes ); ?>"
			<?php if ( $styles ) { echo 'style="' . $styles . '"'; } ?>
			<?php if ( $attributes ) { echo implode( ' ', $attributes ); } ?>
			>
				<?php echo do_shortcode( $content ); ?>
			</<?php echo $elem; ?>>
		<?php
			return ob_get_clean();
		}
	}
}


/**
 * Provides a shortcode for the .nav-item class
 **/
if ( ! class_exists( 'NavItemSC' ) ) {
	class NavItemSC extends ATHENA_SC_Shortcode {
		public
			$command = 'nav-item',
			$name = 'Nav Item',
			$desc = 'Wraps content in an Athena nav-item.',
			$content = true,
			$group = 'Athena Framework - Navs';

		/**
		 * Returns the shortcode's fields.
		 *
		 * @author Jo Dickson
		 * @since 1.0.0
		 *
		 * @return Array | The shortcode's fields.
		 **/
		public function fields() {
			return array(
				array(
					'param'   => 'element_type',
					'name'    => 'Element Type',
					'desc'    => 'Specify the type of element to use for the nav item. List items (li) are used by default.',
					'type'    => 'select',
					'options' => $this->element_type_options(),
					'default' => 'li'
				),
				array(
					'param'   => 'class',
					'name'    => 'CSS Classes',
					'type'    => 'text'
				),
				array(
					'param'   => 'style',
					'name'    => 'Inline Styles',
					'desc'    => 'Any additional styles for the nav item.',
					'type'    => 'text'
				)
			);
		}

		public function element_type_options() {
			return array(
				'li'  => 'li (list item)',
				'div' => 'div'
			);
		}

		/**
		 * Wraps content inside of an element with class .nav-item
		 **/
		public function callback( $atts, $content='' ) {
			$atts = shortcode_atts( $this->defaults(), $atts );

			$styles     = $atts['style'];
			$attributes = array();
			$classes    = array_unique( array_merge( array( 'nav-item' ), explode( ' ', $atts['class'] ) ) );
			$elem       = array_key_exists( $atts['element_type'], $this->element_type_options() ) ? $atts['element_type'] : $this->defaults( 'element_type' );

			// Check the nav item's inner contents and see if it corresponds
			// to a single nav link with a data-toggle attribute.  If so, we
			// assume that this whole nav represents a dynamic tabbed
			// interface, which requires the outer nav and each inner nav link
			// to have specific roles with a parent/child relationship
			// (e.g. role="tablist" and role="tab").
			//
			// Thus, we must set role="presentation" on the nav item
			// surrounding each nav link so that screenreaders (and
			// accessibility scanners) can properly detect the parent/child
			// role relationship.
			$content_formatted = do_shortcode( $content );
			$has_child_data_toggle = false;

			// If there is some inner shortcode content, attempt to parse
			// through it.  Don't pass empty strings to DomDocument->loadHTML
			if ( trim( $content_formatted ) ) {
				$dom = new DomDocument();

				// DomDocument->loadHTML complains about HTML5 elements, so we
				// have to suppress errors. https://stackoverflow.com/a/41845049
				libxml_clear_errors();
				$error_settings_cached = libxml_use_internal_errors( true );

				// Parse the formatted HTML string
				$dom->loadHTML( $content_formatted );
				$node = null;

				// Find a valid child element; see if it has a data-toggle attr
				$child_nodes = $dom->getElementsByTagName('body')->item(0)->childNodes;

				if ( count( $child_nodes ) > 0 ) {
					$node = $child_nodes->item(0);

					// libxml before 2.15 wraps leading text in a <p>, which
					// never has data-toggle. 2.15 and later leave it as a
					// text node, which has no attributes at all. Treat both
					// the same way.
					if ( $node instanceof DOMElement ) {
						// On v2, [nav-link] outputs data-bs-toggle, but
						// content that hasn't been migrated may still use
						// data-toggle, so check both. On v1, only
						// data-toggle counts, as in 0.7.12.
						$has_child_data_toggle = $node->getAttribute( 'data-toggle' )
							|| ( athena_sc_get_framework_version() === 'v2' && $node->getAttribute( 'data-bs-toggle' ) );
					}
				}

				// Clean up libxml error handling
				libxml_clear_errors();
				libxml_use_internal_errors( $error_settings_cached );
			}

			if ( $has_child_data_toggle ) {
				$attributes[] = 'role="presentation"';
			}

			ob_start();
		?>
			<<?php echo $elem; ?> class="<?php echo implode( ' ', $classes ); ?>"
			<?php if ( $styles ) { echo 'style="' . $styles . '"'; } ?>
			<?php if ( $attributes ) { echo implode( ' ', $attributes ); } ?>
			>
				<?php echo do_shortcode( $content ); ?>
			</<?php echo $elem; ?>>
		<?php
			return ob_get_clean();
		}
	}
}


/**
 * Provides a shortcode for the .nav-link class
 **/
if ( ! class_exists( 'NavLinkSC' ) ) {
	class NavLinkSC extends ATHENA_SC_Shortcode {
		public
			$command = 'nav-link',
			$name = 'Nav Link',
			$desc = 'Wraps content in an Athena nav-link.',
			$content = true,
			$group = 'Athena Framework - Navs';

		/**
		 * Returns the shortcode's fields.
		 *
		 * @author Jo Dickson
		 * @since 1.0.0
		 *
		 * @return Array | The shortcode's fields.
		 **/
		public function fields() {
			return array(
				array(
					'param'   => 'href',
					'name'    => 'Nav Link URL',
					'type'    => 'text'
				),
				array(
					'param'   => 'new_window',
					'name'    => 'If checked, opens link in a new window.',
					'type'    => 'checkbox',
					'default' => false
				),
				array(
					'param'   => 'rel',
					'name'    => 'Link object relationship (rel)',
					'desc'    => 'The relationship between the link and target object. Separate each link type with a single space.',
					'type'    => 'text'
				),
				array(
					'param'   => 'class',
					'name'    => 'CSS Classes',
					'type'    => 'text'
				),
				array(
					'param'   => 'id',
					'name'    => 'ID',
					'desc'    => 'ID attribute for the link. Must be unique. This value is required if this nav link opens a tab pane.',
					'type'    => 'text'
				),
				array(
					'param'   => 'style',
					'name'    => 'Inline Styles',
					'desc'    => 'Any additional styles for the nav link.',
					'type'    => 'text'
				),
				array(
					'param'   => 'data_toggle',
					'name'    => 'Data-Toggle',
					'desc'    => 'Type of toggling functionality the nav link should have.',
					'type'    => 'select',
					'options' => $this->data_toggle_options()
				)
			);
		}

		public function data_toggle_options() {
			return array(
				''         => '---',
				'pill'     => 'pill',
				'tab'      => 'tab',
				'dropdown' => 'dropdown'
			);
		}

		/**
		 * Wraps content inside of a link with class .nav-link
		 **/
		public function callback( $atts, $content='' ) {
			$atts = shortcode_atts( $this->defaults(), $atts );

			$href       = $atts['href'];
			$new_window = filter_var( $atts['new_window'], FILTER_VALIDATE_BOOLEAN );
			$id         = $atts['id'];
			$styles     = $atts['style'];
			$rel        = $atts['rel'];
			$attributes = array();
			$classes    = array_unique( array_merge( array( 'nav-link' ), explode( ' ', $atts['class'] ) ) );

			// Get any data-attributes, if applicable
			if ( $atts['data_toggle'] && array_key_exists( $atts['data_toggle'], $this->data_toggle_options() ) ) {
				$attributes[] = athena_sc_data_attribute( 'toggle' ) . '="' . $atts['data_toggle'] . '"';
			}

			// Set the link's "role" attribute
			if ( $href == '' || $href == '#' || $atts['data_toggle'] == 'dropdown' ) {
				$attributes[] = 'role="button"';
			}
			else if ( $atts['data_toggle'] == 'tab' || $atts['data_toggle'] == 'pill' ) {
				$attributes[] = 'role="tab"';
			}

			// Set aria attributes as necessary
			if ( $atts['data_toggle'] == 'dropdown' ) {
				$attributes[] = 'aria-haspopup="true"';
				$attributes[] = 'aria-expanded="false"';
			}
			else if (
				( $atts['data_toggle'] == 'tab' || $atts['data_toggle'] == 'pill' )
				&& ( strlen( $href ) > 1 && substr( $href, 0, 1 ) == '#' )
			) {
				$attributes[] = 'aria-controls="' . substr( $href, 1 ) . '"';

				if ( in_array( 'active', $classes ) ) {
					$attributes[] = 'aria-selected="true"';
				}
				else {
					$attributes[] = 'aria-selected="false"';
				}
			}

			ob_start();
		?>
			<a class="<?php echo implode( ' ', $classes ); ?>"
			<?php if ( $href ) { echo 'href="' . $href . '"'; } ?>
			<?php if ( $id ) { echo 'id="' . $id . '"'; } ?>
			<?php if ( $new_window ) { echo 'target="_blank"'; } ?>
			<?php if ( $styles ) { echo 'style="' . $styles . '"'; } ?>
			<?php if ( $rel ) { echo 'rel="' . $rel . '"'; } ?>
			<?php if ( $attributes ) { echo implode( ' ', $attributes ); } ?>
			>
				<?php echo do_shortcode( $content ); ?>
			</a>
		<?php
			return ob_get_clean();
		}
	}
}


/**
 * Provides a shortcode for the .tab-content class
 **/
if ( ! class_exists( 'TabContentSC' ) ) {
	class TabContentSC extends ATHENA_SC_Shortcode {
		public
			$command = 'tab-content',
			$name = 'Nav Tab Content',
			$desc = 'Wraps content in an Athena tab-content wrapper.',
			$content = true,
			$group = 'Athena Framework - Navs';

		/**
		 * Returns the shortcode's fields.
		 *
		 * @author Jo Dickson
		 * @since 1.0.0
		 *
		 * @return Array | The shortcode's fields.
		 **/
		public function fields() {
			return array(
				array(
					'param'   => 'class',
					'name'    => 'CSS Classes',
					'type'    => 'text'
				),
				array(
					'param'   => 'style',
					'name'    => 'Inline Styles',
					'desc'    => 'Any additional styles for the tab-content element.',
					'type'    => 'text'
				)
			);
		}

		/**
		 * Wraps content inside of a div with class .tab-content
		 **/
		public function callback( $atts, $content='' ) {
			$atts = shortcode_atts( $this->defaults(), $atts );

			$styles  = $atts['style'];
			$classes = array_unique( array_merge( array( 'tab-content' ), explode( ' ', $atts['class'] ) ) );

			ob_start();
		?>
			<div class="<?php echo implode( ' ', $classes ); ?>"
			<?php if ( $styles ) { echo 'style="' . $styles . '"'; } ?>
			>
				<?php echo do_shortcode( $content ); ?>
			</div>
		<?php
			return ob_get_clean();
		}
	}
}


/**
 * Provides a shortcode for the .tab-pane class
 **/
if ( ! class_exists( 'TabPaneSC' ) ) {
	class TabPaneSC extends ATHENA_SC_Shortcode {
		public
			$command = 'tab-pane',
			$name = 'Nav Tab Pane',
			$desc = 'Wraps content in an Athena tab-pane.',
			$content = true,
			$group = 'Athena Framework - Navs';

		/**
		 * Returns the shortcode's fields.
		 *
		 * @author Jo Dickson
		 * @since 1.0.0
		 *
		 * @return Array | The shortcode's fields.
		 **/
		public function fields() {
			return array(
				array(
					'param'   => 'class',
					'name'    => 'CSS Classes',
					'type'    => 'text'
				),
				array(
					'param'   => 'id',
					'name'    => 'ID',
					'desc'    => 'A unique ID for the tab pane. Required for the pane to be properly activated when toggled.',
					'type'    => 'text'
				),
				array(
					'param'   => 'labelledby',
					'name'    => 'Labelled By (ARIA)',
					'desc'    => 'ID of an element that provides label or title text for the tab pane. In most cases, this value should be the ID of the pane\'s corresponding [nav-link]. Required for accessibility purposes.',
					'type'    => 'text'
				),
				array(
					'param'   => 'style',
					'name'    => 'Inline Styles',
					'desc'    => 'Any additional styles for the tab-pane element.',
					'type'    => 'text'
				)
			);
		}

		/**
		 * Wraps content inside of a div with class .tab-pane
		 **/
		public function callback( $atts, $content='' ) {
			$atts = shortcode_atts( $this->defaults(), $atts );

			$id         = $atts['id'];
			$labelledby = $atts['labelledby'];
			$styles     = $atts['style'];
			$classes    = array_unique( array_merge( array( 'tab-pane' ), explode( ' ', $atts['class'] ) ) );

			ob_start();
		?>
			<div class="<?php echo implode( ' ', $classes ); ?>" role="tabpanel" id="<?php echo $id; ?>"
			<?php if ( $labelledby ) { echo 'aria-labelledby="' . $labelledby . '"'; } ?>
			<?php if ( $styles ) { echo 'style="' . $styles . '"'; } ?>
			>
				<?php echo do_shortcode( $content ); ?>
			</div>
		<?php
			return ob_get_clean();
		}
	}
}
