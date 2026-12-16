<?php
/**
 * Prepares two snapshot renders for diffing.
 *
 *   php compare.php <fixtures.json> <baseline.html> <current.html> <out-dir>
 *
 * Fails if either render is missing a fixture case or repeats one, so a
 * case can't silently drop out of the comparison, or if any case throws
 * in the current render. Otherwise writes
 * baseline.cmp and current.cmp to <out-dir>. A case that threw one of the
 * known errors below under the baseline is left out of both, because the
 * baseline has no output for it to match, and is printed to STDOUT. Any
 * other baseline error fails the comparison, so a change to the test
 * environment can't quietly reduce coverage.
 */

/**
 * Errors the baseline is known to throw, and why. A case is skipped only
 * if its baseline output is exactly one of these. Not every environment
 * throws them, so a run that skips nothing still passes.
 */
const ATHENA_SC_KNOWN_BASELINE_ERRORS = array(
	// On libxml 2.15 and later, [nav-item] content that starts with text
	// becomes a DOMText node, and 0.7.12's lookahead calls getAttribute()
	// on it. The baseline will always throw this. The current code no
	// longer does, and the check below makes sure it never throws.
	'Error: Call to undefined method DOMText::getAttribute() (sc-nav.php:204)',
);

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

// The current render must never throw, including in cases the baseline
// skips, where there's no baseline output to diff against.
$thrown = array();
foreach ( $current as $name => $output ) {
	if ( strpos( $output, '!!! ' ) === 0 ) {
		$thrown[] = "  $name: " . rtrim( $output );
	}
}
if ( $thrown ) {
	fwrite( STDERR, count( $thrown ) . " cases throw an error in the working tree:\n" . implode( "\n", $thrown ) . "\n" );
	exit( 1 );
}

$skipped = array();
$unknown = array();
foreach ( $baseline as $name => $output ) {
	if ( strpos( $output, '!!! ' ) !== 0 ) {
		continue;
	}
	if ( in_array( rtrim( substr( $output, 4 ) ), ATHENA_SC_KNOWN_BASELINE_ERRORS, true ) ) {
		$skipped[] = $name;
	} else {
		$unknown[] = "  $name: " . rtrim( $output );
	}
}
if ( $unknown ) {
	fwrite(
		STDERR,
		count( $unknown ) . " cases throw an unexpected error under the baseline:\n"
		. implode( "\n", $unknown ) . "\n"
		. "Fix the test environment, or add the error to ATHENA_SC_KNOWN_BASELINE_ERRORS in compare.php with a comment saying why.\n"
	);
	exit( 1 );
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
