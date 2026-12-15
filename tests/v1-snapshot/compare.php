<?php
/**
 * Prepares two snapshot renders for diffing.
 *
 *   php compare.php <baseline.html> <current.html> <out-dir>
 *
 * Writes baseline.cmp and current.cmp to <out-dir>. Cases that threw an
 * error under the baseline are left out of both, because the baseline has
 * no output for them to match. Their names are printed to STDOUT.
 */

list( , $baseline_file, $current_file, $out_dir ) = array_pad( $argv, 4, null );
if ( ! $baseline_file || ! $current_file || ! $out_dir ) {
	fwrite( STDERR, "Usage: php compare.php <baseline.html> <current.html> <out-dir>\n" );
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
		$cases[ $name ] = $output;
	}
	return $cases;
}

$baseline = athena_sc_snapshot_split( $baseline_file );
$current  = athena_sc_snapshot_split( $current_file );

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
