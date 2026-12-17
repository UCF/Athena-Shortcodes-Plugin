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
		 * - brand: a retired brand class with no v2 equivalent. The rest are
		 *   renames, mapped to the brand-conforming class Athena v2's
		 *   compatibility layer shows them as.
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
		 * Rewrites a site's Athena v1 markup to Athena v2 and sets the site to v2.
		 *
		 * Applies every finding `wp athena-sc migrate audit` lists as a
		 * rename, in the same records. Without --yes, prints the changes
		 * and writes nothing.
		 *
		 * Run it once, when the site moves to Athena v2. Everything it sees
		 * then was written for v1, so `bg-secondary` (white in v1, black in
		 * v2) becomes `bg-white`. Afterward the site is marked as migrated,
		 * and a second run is refused without --force so content written for
		 * v2 is never turned white.
		 *
		 * Each record's original is saved for `wp athena-sc migrate revert`.
		 * Only class and data- attribute values change: text, scripts and
		 * iframes are copied through as they are, and modified dates and save
		 * hooks are left alone.
		 *
		 * ## OPTIONS
		 *
		 * [--yes]
		 * : Write the changes. Without it, the command only reports them.
		 *
		 * [--force]
		 * : Run on a site that has already been migrated.
		 *
		 * ## EXAMPLES
		 *
		 *     # See what would change on one site of a network.
		 *     $ wp athena-sc migrate run --url=example.com/admissions > admissions.diff
		 *
		 *     # Make the changes.
		 *     $ wp athena-sc migrate run --url=example.com/admissions --yes
		 *
		 * @when after_wp_load
		 */
		public function run( $args, $assoc_args ) {
			$yes   = \WP_CLI\Utils\get_flag_value( $assoc_args, 'yes', false );
			$force = \WP_CLI\Utils\get_flag_value( $assoc_args, 'force', false );

			if ( ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
				WP_CLI::error( 'The migration needs WordPress 6.2 or later.' );
			}

			$migrated = get_option( ATHENA_SC_Config::$migrated_option );

			if ( $migrated && ! $force ) {
				WP_CLI::error( sprintf(
					'%s was migrated on %s. Running again would treat content written for v2 as v1, and turn its bg-secondary white. Use --force to run anyway.',
					home_url( '/' ),
					$migrated
				) );
			}

			$run     = new ATHENA_SC_Migrate_Run();
			$changes = $run->find_changes();

			if ( ! $yes ) {
				foreach ( $changes as $change ) {
					self::print_diff( $change );
				}
			}

			$this->print_run_summary( $changes, $run->skipped );

			if ( ! $yes ) {
				WP_CLI::log( '' );
				WP_CLI::log( 'Dry run: nothing was changed. Run again with --yes to make these changes and set the site to Athena v2.' );
				return;
			}

			try {
				$run->apply( $changes );
			} catch ( RuntimeException $e ) {
				WP_CLI::error( $e->getMessage() );
			}

			WP_CLI::success( sprintf(
				'Rewrote %d %s and set %s to Athena v2. Run `wp athena-sc migrate audit` to see what is left to fix by hand.',
				count( $changes ),
				count( $changes ) === 1 ? 'record' : 'records',
				home_url( '/' )
			) );
		}

		/**
		 * Restores the content `wp athena-sc migrate run` changed and sets the site back to v1.
		 *
		 * A record is restored only if it still holds what `run` wrote.
		 * Records edited since are listed and left alone unless --force is
		 * given; their originals are kept, so a later `revert --force` can
		 * still restore them. Without --yes, lists what would be restored
		 * and changes nothing.
		 *
		 * ## OPTIONS
		 *
		 * [--yes]
		 * : Restore the records. Without it, the command only lists them.
		 *
		 * [--force]
		 * : Also restore records edited since `run`, discarding those edits.
		 *
		 * ## EXAMPLES
		 *
		 *     $ wp athena-sc migrate revert --url=example.com/admissions --yes
		 *
		 * @when after_wp_load
		 */
		public function revert( $args, $assoc_args ) {
			$yes   = \WP_CLI\Utils\get_flag_value( $assoc_args, 'yes', false );
			$force = \WP_CLI\Utils\get_flag_value( $assoc_args, 'force', false );

			$run     = new ATHENA_SC_Migrate_Run();
			$reverts = $run->find_reverts( $force );
			$fields  = array( 'store', 'store_id', 'field', 'title' );

			WP_CLI::log( WP_CLI::colorize( '%Y' . ( $yes ? 'Restored' : 'Would restore' ) . '%n' ) );
			if ( $reverts['restore'] ) {
				\WP_CLI\Utils\format_items( 'table', $reverts['restore'], $fields );
			} else {
				WP_CLI::log( 'None.' );
			}

			if ( $reverts['skip'] ) {
				WP_CLI::log( '' );
				WP_CLI::log( WP_CLI::colorize( '%Y' . 'Skipped' . '%n' ) );
				\WP_CLI\Utils\format_items( 'table', $reverts['skip'], array_merge( $fields, array( 'reason' ) ) );
			}

			if ( ! $yes ) {
				WP_CLI::log( '' );
				WP_CLI::log( 'Dry run: nothing was changed. Run again with --yes to restore these records and set the site to Athena v1.' );
				return;
			}

			$failed = $run->revert( $reverts );

			if ( $failed ) {
				WP_CLI::log( '' );
				WP_CLI::log( WP_CLI::colorize( '%R' . 'Not restored' . '%n' ) );
				\WP_CLI\Utils\format_items( 'table', $failed, array_merge( $fields, array( 'reason' ) ) );
				$reverts['skip'] = array_merge( $reverts['skip'], $failed );
			}

			if ( $reverts['skip'] ) {
				WP_CLI::warning( sprintf(
					'Set %s to Athena v1, but %d %s migrated content. Run `wp athena-sc migrate revert --yes` again to retry records that could not be written, fix edited records by hand, or add --force to discard their edits.',
					home_url( '/' ),
					count( $reverts['skip'] ),
					count( $reverts['skip'] ) === 1 ? 'record still holds' : 'records still hold'
				) );
				return;
			}

			WP_CLI::success( sprintf( 'Restored %d %s and set %s to Athena v1.', count( $reverts['restore'] ), count( $reverts['restore'] ) === 1 ? 'record' : 'records', home_url( '/' ) ) );
		}

		/**
		 * Prints the lines a change rewrites, old above new.
		 */
		private static function print_diff( $change ) {
			WP_CLI::log( '' );
			WP_CLI::log( WP_CLI::colorize( '%B' . $change['label'] . ( $change['title'] !== '' ? ' (' . $change['title'] . ')' : '' ) . '%n' ) );

			foreach ( $change['strings'] as $pair ) {
				$old = explode( "\n", $pair[0] );
				$new = explode( "\n", $pair[1] );

				// Renames never add or remove lines, except when a class
				// attribute spanning lines is rewritten onto one.
				if ( count( $old ) !== count( $new ) ) {
					$old = array( $pair[0] );
					$new = array( $pair[1] );
				}

				foreach ( $old as $i => $line ) {
					if ( $line !== $new[ $i ] ) {
						WP_CLI::log( WP_CLI::colorize( '%r- %n' ) . $line );
						WP_CLI::log( WP_CLI::colorize( '%g+ %n' ) . $new[ $i ] );
					}
				}
			}
		}

		/**
		 * Prints how many records and renames `run` found, by source.
		 */
		private function print_run_summary( $changes, $skipped ) {
			$sources = array();

			foreach ( $changes as $change ) {
				$source = strtok( $change['label'], ' ' );
				if ( ! isset( $sources[ $source ] ) ) {
					$sources[ $source ] = array( 'source' => $source, 'records' => 0, 'renames' => 0 );
				}
				$sources[ $source ]['records']++;
				$sources[ $source ]['renames'] += $change['count'];
			}

			WP_CLI::log( '' );
			WP_CLI::log( WP_CLI::colorize( '%B' . home_url( '/' ) . '%n' ) );

			if ( $sources ) {
				\WP_CLI\Utils\format_items( 'table', array_values( $sources ), array( 'source', 'records', 'renames' ) );
			} else {
				WP_CLI::log( 'No stored content needs rewriting.' );
			}

			if ( $skipped ) {
				WP_CLI::log( '' );
				WP_CLI::log( WP_CLI::colorize( '%Y' . 'Skipped (not rewritten)' . '%n' ) );
				\WP_CLI\Utils\format_items( 'table', $skipped, array( 'record', 'reason' ) );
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
