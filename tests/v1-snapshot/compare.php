<?php
/**
 * Prepares two snapshot renders for diffing.
 *
 *   php compare.php <fixtures.json> <baseline.html> <current.html> <out-dir>
 *
 * Fails if either render is missing a fixture case or repeats one, so a
 * case can't silently drop out of the comparison. Otherwise writes
 * baseline.cmp and current.cmp to <out-dir>. Cases that threw an
 * error under the baseline are left out of both, because the baseline has
 * no output for them to match. Their names are printed to STDOUT.
 */

list( , $fixtures_file, $baseline_file, $current_file, $out_dir ) = array_pad( $argv, 5, null );
if ( ! $fixtures_file || ! $baseline_file || ! $current_file || ! $out_dir ) {
	fwrite( STDERR, "Usage: php compare.php <fixtures.json> <baseline.html> <current.html> <out-dir>\n" );
	exit( 1 );
}

/**
 * Splits a render into an ordered map of case name => output.
 */
function athena_sc_snapshot_split( $file ) {
	$cases  = array();
	$blocks = preg_split( '/^=== /m', file_get_contents( $file ) );
	// Anything before the first case (such as a PHP notice from WP-CLI
	// itself) isn't plugin output.
	array_shift( $blocks );
	foreach ( $blocks as $block ) {
		list( $name, $output ) = array_pad( explode( "\n", $block, 2 ), 2, '' );
		if ( isset( $cases[ $name ] ) ) {
			fwrite( STDERR, "Case \"$name\" appears more than once in $file\n" );
			exit( 1 );
		}
		$cases[ $name ] = $output;
	}
	return $cases;
}

$baseline = athena_sc_snapshot_split( $baseline_file );
$current  = athena_sc_snapshot_split( $current_file );

$fixture_names = array_column( json_decode( file_get_contents( $fixtures_file ), true ), 'name' );
foreach ( array( $baseline_file => $baseline, $current_file => $current ) as $file => $cases ) {
	$missing = array_diff( $fixture_names, array_keys( $cases ) );
	if ( $missing ) {
		fwrite( STDERR, count( $missing ) . " fixture cases are missing from $file, starting with \"" . reset( $missing ) . "\"\n" );
		exit( 1 );
	}
}
if ( array_keys( $baseline ) !== array_keys( $current ) ) {
	fwrite( STDERR, "The two renders have different cases or a different order.\n" );
	exit( 1 );
}

$skipped = array();
foreach ( $baseline as $name => $output ) {
	if ( strpos( $output, '!!! ' ) === 0 ) {
		$skipped[] = $name;
	}
}

foreach ( array( 'baseline' => $baseline, 'current' => $current ) as $label => $cases ) {
	$text = '';
	foreach ( $cases as $name => $output ) {
		if ( ! in_array( $name, $skipped, true ) ) {
			$text .= "=== $name\n$output";
		}
	}
	file_put_contents( "$out_dir/$label.cmp", $text );
}

foreach ( $skipped as $name ) {
	echo "$name: {$baseline[ $name ]}";
}
