<?php
/**
 * WP-CLI commands.
 **/
if ( ! class_exists( 'ATHENA_SC_Migrate_Command' ) ) {
	/**
	 * Migrates a site's content from Athena v1 to Athena v2 markup.
	 */
	class ATHENA_SC_Migrate_Command {

		/**
		 * The report's columns, in order.
		 */
		const FIELDS = array( 'site', 'source', 'id', 'field', 'title', 'origin', 'kind', 'item', 'category', 'to', 'note', 'count' );

		/**
		 * Reports Athena v1 markup in a site's content without changing anything.
		 *
		 * Scans post content for every post type, post and term meta (such
		 * as ACF fields), nav menu item classes, term descriptions, and
		 * widget, ACF options page and theme mod options. Each finding is:
		 *
		 * - rename: `wp athena-sc migrate run` will rewrite it.
		 * - manual: no exact v2 equivalent, or the markup needs restructuring.
		 * - brand: a retired brand class, reported until a mapping is approved.
		 * - v2-only: a Bootstrap 5 class Athena v1 never had, which starts working under v2.
		 * - review: Additional CSS, Page Assets files, block markup and feed
		 *   content, which a person should check.
		 *
		 * ## OPTIONS
		 *
		 * [--render]
		 * : Also render each viewable post through `the_content` with the
		 * framework set to v2, and report v1 markup that isn't in the stored
		 * content. That markup comes from other plugins and the theme, and is
		 * attributed to the shortcode that generated it where possible. A
		 * clean result is necessary before turning off Athena's compatibility
		 * layer, but not sufficient. Run it after `migrate run` for the
		 * clearest result: before that, shortcodes that pull in other posts,
		 * such as [ucf-section], also report those posts' stored markup.
		 * Feed shortcodes may make HTTP requests.
		 *
		 * [--network]
		 * : Audit every site in the network. Sites without this plugin active are skipped.
		 * If any other site's audit fails, the report is still written and the
		 * command exits with an error naming those sites.
		 *
		 * [--format=<format>]
		 * : `table` prints a summary. `csv` and `json` print one row per record and finding.
		 * ---
		 * default: table
		 * options:
		 *   - table
		 *   - csv
		 *   - json
		 * ---
		 *
		 * ## EXAMPLES
		 *
		 *     # Summarize the current site.
		 *     $ wp athena-sc migrate audit
		 *
		 *     # Audit one site of a network, including rendered output, as CSV.
		 *     $ wp athena-sc migrate audit --url=example.com/admissions --render --format=csv > admissions.csv
		 *
		 *     # Audit every site in the network as JSON.
		 *     $ wp athena-sc migrate audit --network --format=json > network.json
		 *
		 * @when after_wp_load
		 */
		public function audit( $args, $assoc_args ) {
			$render  = \WP_CLI\Utils\get_flag_value( $assoc_args, 'render', false );
			$network = \WP_CLI\Utils\get_flag_value( $assoc_args, 'network', false );
			$format  = \WP_CLI\Utils\get_flag_value( $assoc_args, 'format', 'table' );

			if ( ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
				WP_CLI::error( 'The audit needs WordPress 6.2 or later.' );
			}

			if ( $network ) {
				if ( ! is_multisite() ) {
					WP_CLI::error( '--network only works on a multisite install.' );
				}

				$sites = $this->audit_network( $render, $format );
			} else {
				$audit = new ATHENA_SC_Migrate_Audit();
				$rows  = $audit->run( $render );
				$sites = array(
					array(
						'url'     => home_url( '/' ),
						'rows'    => $rows,
						'scanned' => $audit->scanned,
					),
				);
			}

			if ( $format === 'table' ) {
				foreach ( $sites as $site ) {
					$this->print_summary( $site, $render );
				}

				foreach ( array( 'Skipped' => $this->skipped, 'Failed' => $this->failed ) as $heading => $list ) {
					if ( $list ) {
						WP_CLI::log( '' );
						WP_CLI::log( WP_CLI::colorize( '%Y' . $heading . '%n' ) );
						foreach ( $list as $url => $error ) {
							WP_CLI::log( sprintf( '%s: %s', $url, $error ) );
						}
					}
				}
			} else {
				$rows = array();
				foreach ( $sites as $site ) {
					$rows = array_merge( $rows, $site['rows'] );
				}

				\WP_CLI\Utils\format_items( $format, $rows, self::FIELDS );
			}

			// Fail after the report is written, so a partial report is
			// still usable but can't be mistaken for a complete one.
			if ( $this->failed ) {
				WP_CLI::error( sprintf(
					'%d %s could not be audited, so this report is incomplete: %s',
					count( $this->failed ),
					count( $this->failed ) === 1 ? 'site' : 'sites',
					implode( ', ', array_keys( $this->failed ) )
				) );
			}
		}

		/**
		 * Sites the network audit skipped because this plugin isn't active
		 * there, keyed by URL.
		 *
		 * @var array
		 */
		private $skipped = array();

		/**
		 * Sites whose audit failed, keyed by URL, with the error.
		 *
		 * @var array
		 */
		private $failed = array();

		/**
		 * Audits each site in its own process, so that each one loads its
		 * own theme and plugins.
		 *
		 * @param bool   $render Whether to include the render pass.
		 * @param string $format The output format.
		 * @return array Per-site results.
		 */
		private function audit_network( $render, $format ) {
			$results = array();
			$command = 'athena-sc migrate audit --format=json' . ( $render ? ' --render' : '' );

			foreach ( get_sites( array( 'number' => 0, 'deleted' => 0 ) ) as $site ) {
				$url = get_home_url( $site->blog_id, '/' );

				// Keep csv and json output clean.
				if ( $format === 'table' ) {
					WP_CLI::log( 'Auditing ' . $url );
				}

				$result = WP_CLI::runcommand( $command, array(
					'launch'       => true,
					'return'       => 'all',
					'exit_error'   => false,
					'command_args' => array( '--url=' . $url ),
				) );

				// Notices printed before the report would break the JSON.
				$json = preg_match( '/^\[.*$/ms', $result->stdout, $m ) ? $m[0] : $result->stdout;
				$data = json_decode( $json, true );

				$lines = array_values( array_filter( array_map( 'trim', explode( "\n", $result->stderr ) ) ) );

				if ( $result->return_code !== 0 || ! is_array( $data ) ) {
					$error = self::child_error( $lines, $result->return_code );

					// The only expected failures: the plugin isn't active on
					// this site, or the site runs a WordPress older than 6.2.
					if ( strpos( $error, 'is not a registered wp command' ) !== false || strpos( $error, 'needs WordPress 6.2' ) !== false ) {
						$this->skipped[ $url ] = $error;
						WP_CLI::warning( sprintf( 'Skipped %s: %s', $url, $error ) );
					} else {
						$this->failed[ $url ] = $error;
						WP_CLI::warning( sprintf( 'Failed %s: %s', $url, $error ) );
					}
					continue;
				}

				// Pass on the site's own warnings, such as posts that
				// couldn't be rendered.
				foreach ( $lines as $line ) {
					if ( strpos( $line, 'Warning: ' ) === 0 ) {
						WP_CLI::warning( $url . ': ' . substr( $line, strlen( 'Warning: ' ) ) );
					}
				}

				$results[] = array(
					'url'     => $url,
					'rows'    => $data,
					'scanned' => null,
				);
			}

			return $results;
		}

		/**
		 * Picks the error out of a child process's stderr.
		 *
		 * WP-CLI prints "Error: ..." last; a PHP fatal prints "PHP Fatal
		 * error: ..." and may be followed by a stack trace.
		 *
		 * @param array $lines The child's non-empty stderr lines.
		 * @param int   $code  The child's exit code.
		 * @return string
		 */
		private static function child_error( $lines, $code ) {
			foreach ( array_reverse( $lines ) as $line ) {
				if ( strpos( $line, 'Error: ' ) === 0 ) {
					return substr( $line, strlen( 'Error: ' ) );
				}
			}

			foreach ( $lines as $line ) {
				if ( stripos( $line, 'Fatal error' ) !== false ) {
					return $line;
				}
			}

			if ( $lines ) {
				return end( $lines );
			}

			return $code !== 0 ? sprintf( 'exited with code %d and no error message', $code ) : 'no report returned';
		}

		/**
		 * Prints one site's summary.
		 *
		 * @param array $site The site's URL, rows and scanned count.
		 * @param bool  $render Whether the render pass ran.
		 */
		private function print_summary( $site, $render ) {
			$rows    = $site['rows'];
			$stored  = array_filter( $rows, function ( $row ) {
				return $row['origin'] === 'stored';
			} );
			$records = function ( $rows ) {
				$keys = array();
				foreach ( $rows as $row ) {
					$keys[ $row['source'] . '|' . $row['id'] . '|' . $row['field'] ] = true;
				}
				return count( $keys );
			};

			WP_CLI::log( '' );
			WP_CLI::log( WP_CLI::colorize( '%B' . $site['url'] . '%n' ) );

			if ( $site['scanned'] !== null ) {
				WP_CLI::log( sprintf( '%d records scanned; %d have v1 markup or need review.', $site['scanned'], $records( $stored ) ) );
			} else {
				WP_CLI::log( sprintf( '%d records have v1 markup or need review.', $records( $stored ) ) );
			}

			$this->print_group(
				'Rewritten by `wp athena-sc migrate run`',
				self::by_category( $stored, array( ATHENA_SC_Migrate_Rules::RENAME ) ),
				array( 'item', 'to', 'count', 'records' ),
				$records
			);

			$this->print_group(
				'Reported only',
				self::by_category( $stored, array( ATHENA_SC_Migrate_Rules::MANUAL, ATHENA_SC_Migrate_Rules::BRAND, ATHENA_SC_Migrate_Rules::V2_ONLY ) ),
				array( 'category', 'item', 'note', 'count', 'records' ),
				$records
			);

			$review = self::by_category( $stored, array( ATHENA_SC_Migrate_Audit::REVIEW ) );
			$this->print_review( $review );

			if ( $render ) {
				$rendered = array_filter( $rows, function ( $row ) {
					return $row['origin'] !== 'stored';
				} );

				$this->print_group(
					'Generated at render time (not in stored content)',
					$rendered,
					array( 'origin', 'category', 'item', 'to', 'count', 'records' ),
					$records,
					array( 'origin' )
				);
			}
		}

		private static function by_category( $rows, $categories ) {
			return array_filter( $rows, function ( $row ) use ( $categories ) {
				return in_array( $row['category'], $categories, true );
			} );
		}

		/**
		 * Prints findings aggregated by item.
		 */
		private function print_group( $heading, $rows, $fields, $records, $group_by = array() ) {
			WP_CLI::log( '' );
			WP_CLI::log( WP_CLI::colorize( '%Y' . $heading . '%n' ) );

			if ( ! $rows ) {
				WP_CLI::log( 'None.' );
				return;
			}

			$groups = array();
			foreach ( $rows as $row ) {
				$key = implode( '|', array_merge(
					array_map( function ( $field ) use ( $row ) {
						return $row[ $field ];
					}, $group_by ),
					array( $row['category'], $row['kind'], $row['item'], (string) $row['to'] )
				) );

				$groups[ $key ][] = $row;
			}

			$items = array();
			foreach ( $groups as $group ) {
				$first = $group[0];
				$items[] = array(
					'origin'   => $first['origin'],
					'category' => $first['category'],
					'item'     => $first['item'],
					'to'       => $first['to'] === '' ? '(remove)' : $first['to'],
					'note'     => $first['note'],
					'count'    => array_sum( wp_list_pluck( $group, 'count' ) ),
					'records'  => $records( $group ),
				);
			}

			usort( $items, function ( $a, $b ) {
				return array( $a['origin'], $a['category'], $b['count'] ) <=> array( $b['origin'], $b['category'], $a['count'] );
			} );

			\WP_CLI\Utils\format_items( 'table', $items, $fields );
		}

		/**
		 * Prints the records a person should check, one line per record.
		 */
		private function print_review( $rows ) {
			WP_CLI::log( '' );
			WP_CLI::log( WP_CLI::colorize( '%Y' . 'Listed for review' . '%n' ) );

			if ( ! $rows ) {
				WP_CLI::log( 'None.' );
				return;
			}

			$records = array();
			foreach ( $rows as $row ) {
				$key = $row['source'] . '|' . $row['id'] . '|' . $row['field'];

				if ( ! isset( $records[ $key ] ) ) {
					$records[ $key ] = array(
						'source' => $row['source'],
						'id'     => $row['id'],
						'title'  => $row['title'],
						'found'  => array(),
					);
				}

				$records[ $key ]['found'][] = $row['kind'] === 'record'
					? $row['item'] . ': ' . $row['note']
					: $row['item'] . ( $row['count'] > 1 ? ' ×' . $row['count'] : '' );
			}

			foreach ( $records as &$record ) {
				$record['found'] = implode( ', ', $record['found'] );
			}

			\WP_CLI\Utils\format_items( 'table', array_values( $records ), array( 'source', 'id', 'title', 'found' ) );
		}
	}

	WP_CLI::add_command( 'athena-sc migrate', 'ATHENA_SC_Migrate_Command' );
}
