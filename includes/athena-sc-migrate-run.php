<?php
/**
 * Rewrites a site's stored Athena v1 markup to Athena v2, and puts it back.
 *
 * Used by `wp athena-sc migrate run` and `revert`. Only the findings
 * that ATHENA_SC_Migrate_Rules classes as renames are applied, in the
 * same records `migrate audit` scans.
 *
 * Content is edited in place: HTML attributes through
 * WP_HTML_Tag_Processor and shortcode attributes through the shortcode
 * regex, so nothing but the renamed values changes. Serialized values
 * are unserialized, rewritten and serialized again. Writes go straight
 * to the database, because WP-CLI has no unfiltered_html and the post
 * and term APIs would run kses over the content.
 **/
if ( ! class_exists( 'ATHENA_SC_Migrate_Run' ) ) {
	class ATHENA_SC_Migrate_Run {

		/**
		 * Meta key holding a post's or term's original values.
		 */
		const BACKUP_KEY = '_athena_sc_v1_original';

		/**
		 * Option holding original option values.
		 */
		const BACKUP_OPTION = 'athena_sc_v1_originals';

		/**
		 * Records that have renames but can't be rewritten safely.
		 *
		 * @var array
		 */
		public $skipped = array();

		/**
		 * Finds every stored record that `run` would change.
		 *
		 * @since 1.0.0
		 * @return array A list of changes. Each has the record's store
		 *               (post, term or option), the store's id, a field
		 *               key, a label and title for the report, the old and
		 *               new stored values, the changed strings and a count.
		 */
		public function find_changes() {
			$this->skipped = array();

			return array_merge(
				$this->post_changes(),
				$this->post_meta_changes(),
				$this->menu_item_changes(),
				$this->term_changes(),
				$this->option_changes()
			);
		}

		/**
		 * Applies changes from find_changes(), saving each original first.
		 *
		 * Stops at the first record that can't be written, before the site
		 * is marked as migrated or set to v2. The records written before it
		 * have their originals saved, so `revert` can undo them.
		 *
		 * @since 1.0.0
		 * @param array $changes The changes to apply.
		 * @return void
		 * @throws RuntimeException When a record can't be written.
		 */
		public function apply( $changes ) {
			foreach ( $changes as $done => $change ) {
				$previous = $this->save_backup( $change );

				if ( ! $this->write( $change['store'], $change['store_id'], $change['field'], $change['new'] ) ) {
					$this->set_backup_fields( $change['store'], $change['store_id'], $previous );

					throw new RuntimeException( sprintf(
						'Could not write %s, so the migration stopped. %d %s before it %s rewritten; run `wp athena-sc migrate revert --yes` to undo %s. The framework option and the migrated marker were not changed.',
						$change['label'],
						$done,
						$done === 1 ? 'record' : 'records',
						$done === 1 ? 'was' : 'were',
						$done === 1 ? 'it' : 'them'
					) );
				}
			}

			update_option( ATHENA_SC_Config::$migrated_option, gmdate( 'c' ), false );
			update_option( ATHENA_SC_Config::$option_prefix . 'framework_version', 'v2' );

			self::purge_page_cache();
		}

		/**
		 * Finds every record `revert` would restore, and the ones edited
		 * since `run` wrote them.
		 *
		 * @since 1.0.0
		 * @param bool $force Restore records edited since `run`, too.
		 * @return array Keys: restore and skip, each a list of records.
		 */
		public function find_reverts( $force = false ) {
			$result = array( 'restore' => array(), 'skip' => array() );

			foreach ( $this->backups() as $backup ) {
				foreach ( $backup['fields'] as $field => $saved ) {
					$current = $this->read( $backup['store'], $backup['store_id'], $field );
					$record  = array(
						'store'    => $backup['store'],
						'store_id' => $backup['store_id'],
						'field'    => $field,
						'title'    => $this->title( $backup['store'], $backup['store_id'] ),
						'original' => $saved['original'],
					);

					if ( $current === null ) {
						$result['skip'][] = $record + array( 'reason' => 'no longer exists' );
					} elseif ( ! $force && md5( $current ) !== $saved['hash'] ) {
						$result['skip'][] = $record + array( 'reason' => 'edited since `migrate run`' );
					} else {
						$result['restore'][] = $record;
					}
				}
			}

			return $result;
		}

		/**
		 * Restores records from find_reverts() and removes their backups.
		 * Backups of skipped records are kept for a later `revert --force`.
		 *
		 * @since 1.0.0
		 * A record that can't be written keeps its backup, so running
		 * `revert` again retries it.
		 *
		 * @param array $reverts The result of find_reverts().
		 * @return array The records that could not be written.
		 */
		public function revert( $reverts ) {
			$done   = array();
			$failed = array();

			foreach ( $reverts['restore'] as $record ) {
				if ( ! $this->write( $record['store'], $record['store_id'], $record['field'], $record['original'] ) ) {
					$failed[] = $record + array( 'reason' => 'could not be written' );
					continue;
				}

				$done[ $record['store'] . '|' . $record['store_id'] ][] = $record['field'];
			}

			foreach ( $this->backups() as $backup ) {
				$key = $backup['store'] . '|' . $backup['store_id'];

				if ( isset( $done[ $key ] ) ) {
					$this->set_backup_fields(
						$backup['store'],
						$backup['store_id'],
						array_diff_key( $backup['fields'], array_flip( $done[ $key ] ) )
					);
				}
			}

			// The site counts as migrated while any migrated content is left.
			if ( ! $reverts['skip'] && ! $failed ) {
				delete_option( ATHENA_SC_Config::$migrated_option );
			}

			update_option( ATHENA_SC_Config::$option_prefix . 'framework_version', 'v1' );

			self::purge_page_cache();

			return $failed;
		}

		/**
		 * Rewrites the v1 classes and data- attributes in a piece of
		 * stored content.
		 *
		 * @since 1.0.0
		 * @param string $text  Stored content.
		 * @param int    $count Incremented by the number of renames.
		 * @return string The rewritten content.
		 */
		public static function rewrite_text( $text, &$count = 0 ) {
			if ( ! is_string( $text ) || $text === '' ) {
				return $text;
			}

			if ( strpos( $text, '[' ) !== false ) {
				$text = self::rewrite_shortcodes( $text, $count );
			}

			if ( strpos( $text, '<' ) !== false ) {
				$text = self::rewrite_html( $text, $count );
			}

			return $text;
		}

		/**
		 * Rewrites class and data- attributes on HTML tags. The tag
		 * processor changes only the attributes it is told to, so text,
		 * scripts and iframes come out exactly as they went in.
		 */
		private static function rewrite_html( $text, &$count ) {
			$tags    = new WP_HTML_Tag_Processor( $text );
			$changed = false;

			while ( $tags->next_tag() ) {
				$class   = $tags->get_attribute( 'class' );
				$classes = is_string( $class ) ? preg_split( '/\s+/', trim( $class ), -1, PREG_SPLIT_NO_EMPTY ) : array();

				$attributes = array();
				foreach ( (array) $tags->get_attribute_names_with_prefix( 'data-' ) as $name ) {
					$attributes[ substr( $name, 5 ) ] = $tags->get_attribute( $name );
				}

				$map = self::rename_map( ATHENA_SC_Migrate_Rules::classify_classes( $classes ) );

				if ( $map ) {
					$value = self::apply_map( $classes, $map, $count );

					if ( $value === '' ) {
						$tags->remove_attribute( 'class' );
					} else {
						$tags->set_attribute( 'class', $value );
					}

					$changed = true;
				}

				if ( $attributes ) {
					foreach ( self::rename_map( ATHENA_SC_Migrate_Rules::classify_data_attributes( $attributes, $classes ) ) as $from => $to ) {
						$value = $tags->get_attribute( $from );
						$tags->remove_attribute( $from );
						$tags->set_attribute( $to, $value );
						$count++;
						$changed = true;
					}
				}
			}

			return $changed ? $tags->get_updated_html() : $text;
		}

		/**
		 * Rewrites the class attributes of every registered shortcode in
		 * the text, including nested ones. Everything outside the
		 * attribute values is copied through unchanged.
		 */
		private static function rewrite_shortcodes( $text, &$count ) {
			return preg_replace_callback( '/' . get_shortcode_regex() . '/', function ( $m ) use ( &$count ) {
				// [[tag]] is an escaped shortcode.
				if ( $m[1] === '[' && $m[6] === ']' ) {
					return $m[0];
				}

				$atts = $m[3];
				$map  = self::rename_map( ATHENA_SC_Migrate_Rules::classify_shortcode( $m[2], shortcode_parse_atts( $atts ) ) );

				if ( $map ) {
					// Same attributes classify_shortcode() reads.
					$names = in_array( $m[2], array( 'jumbotron', 'container' ), true ) ? 'class|type' : 'class';
					$atts  = preg_replace_callback(
						'/(^|\s)(' . $names . ')(\s*=\s*)(?:"([^"]*)"|\'([^\']*)\'|([^\s"\']+))/i',
						function ( $a ) use ( $map, &$count ) {
							if ( $a[4] !== null ) {
								list( $quote, $value ) = array( '"', $a[4] );
							} elseif ( $a[5] !== null ) {
								list( $quote, $value ) = array( '\'', $a[5] );
							} else {
								list( $quote, $value ) = array( '', $a[6] );
							}

							$before = $count;
							$new    = self::apply_map( preg_split( '/\s+/', trim( $value ), -1, PREG_SPLIT_NO_EMPTY ), $map, $count );

							// Leave attributes with nothing to rename as they are.
							if ( $count === $before ) {
								return $a[0];
							}

							// An unquoted value can't hold the space a
							// multi-class rename adds.
							if ( $quote === '' && strpos( $new, ' ' ) !== false ) {
								$quote = '"';
							}

							return $a[1] . $a[2] . $a[3] . $quote . $new . $quote;
						},
						$atts,
						-1,
						$unused,
						PREG_UNMATCHED_AS_NULL
					);
				}

				$rest = substr( $m[0], 1 + strlen( $m[1] ) + strlen( $m[2] ) + strlen( $m[3] ) );

				// $rest is "]", the content, then the closing tag.
				if ( isset( $m[5] ) && $m[5] !== '' ) {
					$rest = ']' . self::rewrite_shortcodes( $m[5], $count ) . substr( $rest, 1 + strlen( $m[5] ) );
				}

				return '[' . $m[1] . $m[2] . $atts . $rest;
			}, $text );
		}

		/**
		 * Returns the renames among a list of findings, from => to.
		 */
		private static function rename_map( $findings ) {
			$map = array();

			foreach ( $findings as $finding ) {
				if ( $finding['category'] === ATHENA_SC_Migrate_Rules::RENAME ) {
					$map[ $finding['item'] ] = $finding['to'];
				}
			}

			return $map;
		}

		/**
		 * Applies class renames to a list of classes, keeping their order.
		 *
		 * @return string The new class list.
		 */
		private static function apply_map( $classes, $map, &$count ) {
			$out = array();

			foreach ( $classes as $class ) {
				if ( array_key_exists( $class, $map ) ) {
					$count++;
					$out = array_merge( $out, preg_split( '/\s+/', $map[ $class ], -1, PREG_SPLIT_NO_EMPTY ) );
				} else {
					$out[] = $class;
				}
			}

			return implode( ' ', array_unique( $out ) );
		}

		/**
		 * Rewrites a stored value that may be serialized.
		 *
		 * @param string $raw   The value as stored.
		 * @param string $label Describes the record for the skipped list.
		 * @param callable|null $rewrite Rewrites one string; defaults to rewrite_text().
		 * @return array|null Keys: new, strings, count. Null when nothing changes.
		 */
		private function rewrite_value( $raw, $label, $rewrite = null ) {
			$strings = array();
			$count   = 0;
			$rewrite = $rewrite ?: array( __CLASS__, 'rewrite_text' );
			$walk    = function ( $value ) use ( &$walk, &$strings, &$count, $rewrite ) {
				if ( is_string( $value ) ) {
					$c   = 0;
					$new = call_user_func_array( $rewrite, array( $value, &$c ) );
					if ( $new !== $value ) {
						$strings[] = array( $value, $new );
						$count    += $c;
					}
					return $new;
				}

				if ( is_array( $value ) ) {
					foreach ( $value as $key => $item ) {
						$value[ $key ] = $walk( $item );
					}
				}

				// Objects are left alone; has_objects() skips the record.
				return $value;
			};

			if ( ! is_serialized( $raw ) ) {
				$new = $walk( $raw );
				return $strings ? compact( 'new', 'strings', 'count' ) : null;
			}

			$value = @unserialize( trim( $raw ), array( 'allowed_classes' => false ) ); // phpcs:ignore
			$new   = $walk( $value );

			if ( ! $strings ) {
				return null;
			}

			if ( serialize( $value ) !== $raw ) {
				$this->skipped[] = array( 'record' => $label, 'reason' => 'serialized value does not round-trip; fix by hand' );
				return null;
			}

			if ( self::has_objects( $value ) ) {
				$this->skipped[] = array( 'record' => $label, 'reason' => 'serialized value holds PHP objects; fix by hand' );
				return null;
			}

			$new = serialize( $new );

			return compact( 'new', 'strings', 'count' );
		}

		private static function has_objects( $value ) {
			if ( is_object( $value ) ) {
				return true;
			}

			if ( is_array( $value ) ) {
				foreach ( $value as $item ) {
					if ( self::has_objects( $item ) ) {
						return true;
					}
				}
			}

			return false;
		}

		private static function change( $store, $store_id, $field, $label, $title, $old, $result ) {
			return array(
				'store'    => $store,
				'store_id' => $store_id,
				'field'    => $field,
				'label'    => $label,
				'title'    => $title,
				'old'      => $old,
				'new'      => $result['new'],
				'strings'  => $result['strings'],
				'count'    => $result['count'],
			);
		}

		/**
		 * Post content for every post type `audit` scans.
		 */
		private function post_changes() {
			global $wpdb;

			$changes = array();
			$last    = 0;
			$where   = ATHENA_SC_Migrate_Audit::post_where( 'p' );

			do {
				$posts = $wpdb->get_results( $wpdb->prepare(
					"SELECT p.ID, p.post_type, p.post_title, p.post_content FROM {$wpdb->posts} p WHERE p.ID > %d AND {$where} ORDER BY p.ID LIMIT 200",
					$last
				) );

				foreach ( $posts as $post ) {
					$last   = (int) $post->ID;
					$label  = $post->post_type . ' ' . $post->ID . ' post_content';
					$result = $this->rewrite_value( $post->post_content, $label );

					if ( $result ) {
						$changes[] = self::change( 'post', (int) $post->ID, 'post_content', $label, $post->post_title, $post->post_content, $result );
					}
				}
			} while ( count( $posts ) === 200 );

			return $changes;
		}

		/**
		 * Post meta `audit` scans, such as ACF fields.
		 */
		private function post_meta_changes() {
			global $wpdb;

			$changes = array();
			$last    = 0;
			$where   = ATHENA_SC_Migrate_Audit::post_where( 'p' );

			do {
				$rows = $wpdb->get_results( $wpdb->prepare(
					"SELECT m.meta_id, m.post_id, m.meta_key, m.meta_value, p.post_title FROM {$wpdb->postmeta} m
					INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id
					WHERE m.meta_id > %d AND {$where} AND m.meta_key NOT LIKE %s
					AND ( m.meta_value LIKE %s OR m.meta_value LIKE %s )
					ORDER BY m.meta_id LIMIT 500",
					$last,
					$wpdb->esc_like( '_' ) . '%',
					'%<%',
					'%[%'
				) );

				foreach ( $rows as $row ) {
					$last   = (int) $row->meta_id;
					$label  = 'postmeta ' . $row->post_id . ' ' . $row->meta_key;
					$result = $this->rewrite_value( $row->meta_value, $label );

					if ( $result ) {
						$changes[] = self::change( 'post', (int) $row->post_id, 'meta:' . $row->meta_id, $label, $row->post_title, $row->meta_value, $result );
					}
				}
			} while ( count( $rows ) === 500 );

			return $changes;
		}

		/**
		 * Nav menu item classes, stored as a serialized list.
		 */
		private function menu_item_changes() {
			global $wpdb;

			$changes = array();
			$rows    = $wpdb->get_results(
				"SELECT m.meta_id, m.post_id, m.meta_value, p.post_title FROM {$wpdb->postmeta} m
				INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id
				WHERE m.meta_key = '_menu_item_classes' AND p.post_type = 'nav_menu_item'
				AND p.post_status NOT IN ( 'auto-draft', 'trash' )"
			);

			foreach ( $rows as $row ) {
				$value = is_serialized( $row->meta_value ) ? @unserialize( trim( $row->meta_value ), array( 'allowed_classes' => false ) ) : null; // phpcs:ignore

				if ( ! is_array( $value ) ) {
					continue;
				}

				// Each item is a list of classes, rewritten as one element's
				// class list so that rules like .sr-only-focusable apply.
				$classes = array_values( array_filter( $value, 'is_string' ) );
				$map     = self::rename_map( ATHENA_SC_Migrate_Rules::classify_classes( $classes ) );

				if ( ! $map ) {
					continue;
				}

				$count = 0;
				$new   = self::apply_map( $classes, $map, $count );
				$label = 'nav_menu_item ' . $row->post_id . ' _menu_item_classes';

				if ( serialize( $value ) !== $row->meta_value || count( $classes ) !== count( $value ) ) {
					$this->skipped[] = array( 'record' => $label, 'reason' => 'serialized value does not round-trip; fix by hand' );
					continue;
				}

				$changes[] = self::change( 'post', (int) $row->post_id, 'meta:' . $row->meta_id, $label, $row->post_title, $row->meta_value, array(
					'new'     => serialize( $new === '' ? array( '' ) : explode( ' ', $new ) ),
					'strings' => array( array( implode( ' ', $classes ), $new ) ),
					'count'   => $count,
				) );
			}

			return $changes;
		}

		/**
		 * Term descriptions and term meta.
		 */
		private function term_changes() {
			global $wpdb;

			$changes = array();
			$terms   = $wpdb->get_results( $wpdb->prepare(
				"SELECT tt.term_id, tt.taxonomy, tt.description, t.name FROM {$wpdb->term_taxonomy} tt
				INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
				WHERE tt.description LIKE %s OR tt.description LIKE %s",
				'%<%',
				'%[%'
			) );

			foreach ( $terms as $term ) {
				$label  = 'term:' . $term->taxonomy . ' ' . $term->term_id . ' description';
				$result = $this->rewrite_value( $term->description, $label );

				if ( $result ) {
					$changes[] = self::change( 'term', (int) $term->term_id, 'description:' . $term->taxonomy, $label, $term->name, $term->description, $result );
				}
			}

			$meta = $wpdb->get_results( $wpdb->prepare(
				"SELECT m.meta_id, m.term_id, m.meta_key, m.meta_value, t.name FROM {$wpdb->termmeta} m
				INNER JOIN {$wpdb->terms} t ON t.term_id = m.term_id
				WHERE m.meta_key NOT LIKE %s AND ( m.meta_value LIKE %s OR m.meta_value LIKE %s )",
				$wpdb->esc_like( '_' ) . '%',
				'%<%',
				'%[%'
			) );

			foreach ( $meta as $row ) {
				$label  = 'termmeta ' . $row->term_id . ' ' . $row->meta_key;
				$result = $this->rewrite_value( $row->meta_value, $label );

				if ( $result ) {
					$changes[] = self::change( 'term', (int) $row->term_id, 'meta:' . $row->meta_id, $label, $row->name, $row->meta_value, $result );
				}
			}

			return $changes;
		}

		/**
		 * Widget, ACF options page and theme mod options.
		 */
		private function option_changes() {
			global $wpdb;

			$changes  = array();
			$patterns = apply_filters( 'athena_sc_migrate_option_patterns', array( 'widget_%', 'options_%', 'theme_mods_%' ) );
			$names    = array();

			foreach ( $patterns as $pattern ) {
				$names[] = $wpdb->prepare( 'option_name LIKE %s', str_replace( '_', '\\_', $pattern ) );
			}

			$options = $wpdb->get_results( $wpdb->prepare(
				"SELECT option_name, option_value FROM {$wpdb->options}
				WHERE ( " . implode( ' OR ', $names ) . ' ) AND ( option_value LIKE %s OR option_value LIKE %s )',
				'%<%',
				'%[%'
			) );

			foreach ( $options as $option ) {
				$label  = 'option ' . $option->option_name;
				$result = $this->rewrite_value( $option->option_value, $label );

				if ( $result ) {
					$changes[] = self::change( 'option', $option->option_name, $option->option_name, $label, '', $option->option_value, $result );
				}
			}

			return $changes;
		}

		/**
		 * Saves a record's original value and a hash of what `run` writes.
		 *
		 * A record `run --force` changes again keeps its first original.
		 * If it was edited since the last run, it also keeps the old hash,
		 * so `revert` lists it as edited and restores it only with --force,
		 * rather than discarding the edit without asking.
		 *
		 * @return array The record's backup fields before this change.
		 */
		private function save_backup( $change ) {
			$previous = $this->get_backup_fields( $change['store'], $change['store_id'] );
			$saved    = isset( $previous[ $change['field'] ] ) ? $previous[ $change['field'] ] : null;
			$fields   = $previous;

			$fields[ $change['field'] ] = array(
				'original' => $saved ? $saved['original'] : $change['old'],
				'hash'     => ! $saved || md5( $change['old'] ) === $saved['hash'] ? md5( $change['new'] ) : $saved['hash'],
			);

			$this->set_backup_fields( $change['store'], $change['store_id'], $fields );

			return $previous;
		}

		private function get_backup_fields( $store, $store_id ) {
			if ( $store === 'option' ) {
				$all = get_option( self::BACKUP_OPTION, array() );
				return isset( $all[ $store_id ] ) ? $all[ $store_id ] : array();
			}

			$fields = get_metadata( $store, $store_id, self::BACKUP_KEY, true );
			return is_array( $fields ) ? $fields : array();
		}

		private function set_backup_fields( $store, $store_id, $fields ) {
			if ( $store === 'option' ) {
				$all = get_option( self::BACKUP_OPTION, array() );
				if ( $fields ) {
					$all[ $store_id ] = $fields;
				} else {
					unset( $all[ $store_id ] );
				}

				if ( $all ) {
					update_option( self::BACKUP_OPTION, $all, false );
				} else {
					delete_option( self::BACKUP_OPTION );
				}
				return;
			}

			if ( $fields ) {
				update_metadata( $store, $store_id, self::BACKUP_KEY, wp_slash( $fields ) );
			} else {
				delete_metadata( $store, $store_id, self::BACKUP_KEY );
			}
		}

		/**
		 * Every saved backup on the site.
		 *
		 * @return array Keys: store, store_id, fields.
		 */
		private function backups() {
			global $wpdb;

			$backups = array();

			foreach ( array( 'post' => $wpdb->postmeta, 'term' => $wpdb->termmeta ) as $store => $table ) {
				$column = $store . '_id';
				$ids    = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT {$column} FROM {$table} WHERE meta_key = %s ORDER BY {$column}", self::BACKUP_KEY ) );

				foreach ( $ids as $id ) {
					$fields = $this->get_backup_fields( $store, (int) $id );
					if ( $fields ) {
						$backups[] = array( 'store' => $store, 'store_id' => (int) $id, 'fields' => $fields );
					}
				}
			}

			foreach ( get_option( self::BACKUP_OPTION, array() ) as $name => $fields ) {
				$backups[] = array( 'store' => 'option', 'store_id' => $name, 'fields' => $fields );
			}

			return $backups;
		}

		/**
		 * Reads a field's value as stored, or null if it is gone.
		 */
		private function read( $store, $store_id, $field ) {
			global $wpdb;

			list( $type, $key ) = array_pad( explode( ':', $field, 2 ), 2, '' );

			if ( $store === 'option' ) {
				return $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $store_id ) );
			}

			if ( $type === 'meta' ) {
				$table = $store === 'post' ? $wpdb->postmeta : $wpdb->termmeta;
				return $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$table} WHERE meta_id = %d AND {$store}_id = %d", $key, $store_id ) );
			}

			if ( $store === 'post' ) {
				return $wpdb->get_var( $wpdb->prepare( "SELECT post_content FROM {$wpdb->posts} WHERE ID = %d", $store_id ) );
			}

			return $wpdb->get_var( $wpdb->prepare( "SELECT description FROM {$wpdb->term_taxonomy} WHERE term_id = %d AND taxonomy = %s", $store_id, $key ) );
		}

		/**
		 * Writes a field's stored value and clears its object cache.
		 *
		 * @return bool Whether the field now holds the value. False if the
		 *              query failed or the record no longer exists.
		 */
		private function write( $store, $store_id, $field, $value ) {
			global $wpdb;

			list( $type, $key ) = array_pad( explode( ':', $field, 2 ), 2, '' );

			if ( $store === 'option' ) {
				$wpdb->update( $wpdb->options, array( 'option_value' => $value ), array( 'option_name' => $store_id ) );
				wp_cache_delete( $store_id, 'options' );
				wp_cache_delete( 'alloptions', 'options' );
				return $this->read( $store, $store_id, $field ) === $value;
			}

			if ( $type === 'meta' ) {
				$table = $store === 'post' ? $wpdb->postmeta : $wpdb->termmeta;
				$wpdb->update( $table, array( 'meta_value' => $value ), array( 'meta_id' => (int) $key ) );
				wp_cache_delete( $store_id, $store . '_meta' );
			} elseif ( $store === 'post' ) {
				$wpdb->update( $wpdb->posts, array( 'post_content' => $value ), array( 'ID' => $store_id ) );
			} else {
				$wpdb->update( $wpdb->term_taxonomy, array( 'description' => $value ), array( 'term_id' => $store_id, 'taxonomy' => $key ) );
			}

			if ( $store === 'post' ) {
				clean_post_cache( $store_id );
			} else {
				clean_term_cache( $store_id, $type === 'description' ? $key : '' );
			}

			// $wpdb->update() returns 0 both when nothing matched and when
			// the value was already there, so check what is stored.
			return $this->read( $store, $store_id, $field ) === $value;
		}

		private function title( $store, $store_id ) {
			if ( $store === 'post' ) {
				return get_the_title( $store_id );
			}

			if ( $store === 'term' ) {
				$term = get_term( $store_id );
				return $term && ! is_wp_error( $term ) ? $term->name : '';
			}

			return '';
		}

		/**
		 * Purges the page cache once, after every record is written.
		 */
		private static function purge_page_cache() {
			if ( function_exists( 'pantheon_wp_clear_edge_all' ) ) {
				pantheon_wp_clear_edge_all();
			}

			/**
			 * Fires after `migrate run` or `revert` changes a site's content,
			 * for hosts whose page cache needs purging another way.
			 */
			do_action( 'athena_sc_migrate_purge_cache' );
		}
	}
}
