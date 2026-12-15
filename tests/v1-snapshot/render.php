<?php
/**
 * Renders the v1 snapshot fixture with a given copy of the plugin.
 *
 * Run through WP-CLI with the installed copy of the plugin skipped, so the
 * copy under test is the only one loaded (run.sh does this):
 *   wp --skip-plugins=<plugin-slug> eval-file tests/v1-snapshot/render.php <plugin-dir> <fixtures.json>
 *
 * The framework version option is forced to v1, and every other plugin
 * option is forced to a fixed value, so the output depends only on the
 * plugin code and the site it runs on.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

list( $plugin_dir, $fixtures_file ) = array_pad( $args, 2, null );
if ( ! $plugin_dir || ! $fixtures_file || ! is_readable( "$plugin_dir/athena-shortcodes.php" ) ) {
	fwrite( STDERR, "Usage: wp --skip-plugins=<slug> eval-file render.php <plugin-dir> <fixtures.json>\n" );
	exit( 1 );
}
if ( class_exists( 'ATHENA_SC_Shortcode_Config' ) ) {
	fwrite( STDERR, "Athena Shortcodes is already loaded. Pass --skip-plugins with its slug.\n" );
	exit( 1 );
}

// Fixed option values, applied before the plugin loads.
$forced_options = array(
	'athena_sc_framework_version'           => 'v1',
	'athena_sc_enable_tinymce_formatting'   => true,
	'athena_sc_enable_optin_classes'        => true,
	'athena_sc_enable_responsive_embeds'    => true,
	'athena_sc_remove_image_dims'           => true,
	'athena_sc_disable_the_content_routing' => false
);
foreach ( $forced_options as $name => $value ) {
	add_filter( "pre_option_$name", function() use ( $value ) {
		return $value;
	} );
}

// Load the copy under test and run the hooks it would have run on a
// normal request. plugins_loaded and init have already fired.
require_once "$plugin_dir/athena-shortcodes.php";
athena_sc_init();
athena_sc_tinymce_init();
athena_sc_responsive_videos_init();
athena_sc_image_dims_init();
ATHENA_SC_Shortcode_Config::register_shortcodes();

$cases = json_decode( file_get_contents( $fixtures_file ), true );
if ( ! is_array( $cases ) ) {
	fwrite( STDERR, "Could not read fixtures from $fixtures_file\n" );
	exit( 1 );
}

$out = function( $name, $output ) {
	// WordPress core adds a random secret to embed iframes on each render.
	$output = preg_replace( '/(#\?secret=|data-secret=")[A-Za-z0-9]+/', '$1SECRET', $output );
	echo "=== $name\n", $output, "\n";
};

// A case that throws is recorded as an error line rather than ending the
// run. compare.php skips cases that error under the baseline, since the
// baseline has no output for them to match.
foreach ( $cases as $case ) {
	$ob_level = ob_get_level();
	try {
		$output = $case['mode'] === 'the_content'
			? apply_filters( 'the_content', $case['text'] )
			: do_shortcode( $case['text'] );
	} catch ( Throwable $e ) {
		// A shortcode that throws mid-render leaves its ob_start() buffer
		// open, which would swallow the next cases' output.
		while ( ob_get_level() > $ob_level ) {
			ob_end_clean();
		}
		$output = '!!! ' . get_class( $e ) . ': ' . $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ')';
	}
	$out( $case['name'], $output );
}

// Output that isn't a shortcode but changes on v2 in this release:
// captions, image classes, embeds and the TinyMCE formats menu.
$img = '<img class="alignleft size-full wp-image-1" src="https://example.com/a.jpg" width="300" height="200" alt="">';
foreach ( array( '', 'alignleft', 'aligncenter', 'alignright', 'alignnone' ) as $align ) {
	foreach ( array( '', '300' ) as $width ) {
		$atts = array( 'id' => 'attachment_1', 'align' => $align, 'width' => $width, 'caption' => 'A caption' );
		$out(
			"caption: align=$align width=$width",
			ATHENA_SC_TinyMCE_Config::format_caption_shortcode( '', $atts, str_replace( 'class="', 'class="img-fluid ', $img ) )
		);
	}
	$out( "align_wp_to_athena: $align", ATHENA_SC_TinyMCE_Config::align_wp_to_athena( $align ) );
}
$out( 'caption shortcode (the_content)', apply_filters( 'the_content', '[caption id="attachment_1" align="alignright" width="300"]' . $img . ' A caption[/caption]' ) );
$out( 'get_image_tag_class', apply_filters( 'get_image_tag_class', 'wp-image-1', 1, 'left', 'full' ) );
$out( 'format_image_output', ATHENA_SC_TinyMCE_Config::format_image_output( '<p><img class="img-fluid" src="a.jpg" width="300" height="200" alt=""><img class="other" src="b.jpg" width="10" height="10" alt=""></p>' ) );

foreach ( array( 'video', 'rich', 'photo', 'link' ) as $type ) {
	$out(
		"oembed_dataparse: $type",
		apply_filters( 'oembed_dataparse', '<iframe src="https://example.com/embed"></iframe>', (object) array( 'type' => $type ), 'https://example.com/' )
	);
}
$out( 'wp_video_shortcode', apply_filters( 'wp_video_shortcode', '<div style="width: 640px;" class="wp-video"><video></video></div>', array(), '', 1, 'mediaelement' ) );

$out( 'tiny_mce_before_init', print_r( apply_filters( 'tiny_mce_before_init', array() ), true ) );
$out( 'mce_buttons_2', print_r( apply_filters( 'mce_buttons_2', array( 'formatselect' ) ), true ) );
ob_start();
ATHENA_SC_TinyMCE_Config::get_alignment_styles();
$out( 'get_alignment_styles', ob_get_clean() );
