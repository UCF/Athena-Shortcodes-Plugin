<?php
/**
 * Builds the v1 snapshot fixture and writes it as JSON.
 *
 * Run through WP-CLI with this plugin active (run.sh does this):
 *   wp eval-file tests/v1-snapshot/fixtures.php <output.json>
 *
 * Cases are generated from each shortcode's own fields(), so a field added
 * to any shortcode is covered without editing this file. Nested cases that
 * mirror real page content are written out by hand below.
 */

if ( ! defined( 'ABSPATH' ) || ! class_exists( 'ATHENA_SC_Shortcode_Config' ) ) {
	fwrite( STDERR, "Run with WP-CLI on a site where Athena Shortcodes is active.\n" );
	exit( 1 );
}

$output_file = isset( $args[0] ) ? $args[0] : null;
if ( ! $output_file ) {
	fwrite( STDERR, "Usage: wp eval-file fixtures.php <output.json>\n" );
	exit( 1 );
}

/**
 * Returns the values to try for one field.
 */
function athena_sc_snapshot_field_values( $field ) {
	$param = $field['param'];

	switch ( $field['type'] ) {
		case 'select':
			$values = array_map( 'strval', array_keys( $field['options'] ) );
			$values[] = 'not-an-option';
			return $values;

		case 'checkbox':
			return array( 'true', 'false' );

		case 'number':
			return array( '0', '3' );

		case 'text':
		default:
			switch ( $param ) {
				case 'class':
					$sample = 'snapshot-class bg-secondary text-inverse';
					break;
				case 'id':
					$sample = 'snapshot-id';
					break;
				case 'style':
					$sample = 'color: red;';
					break;
				case 'href':
					$sample = 'https://example.com/path/?a=1&b=2';
					break;
				case 'rel':
					$sample = 'noopener';
					break;
				case 'target':
				case 'data_parent':
				case 'labelledby':
					$sample = '#snapshot-target';
					break;
				default:
					$sample = 'snapshot-' . $param;
					break;
			}
			// A second value checks escaping.
			return array( $sample, "a<b>&c'd" );
	}
}

/**
 * Returns shortcode text for a command, attributes and optional content.
 */
function athena_sc_snapshot_shortcode( $command, $atts, $enclosing ) {
	$attr_string = '';
	foreach ( $atts as $key => $value ) {
		$attr_string .= ' ' . $key . '="' . $value . '"';
	}

	$text = '[' . $command . $attr_string . ']';
	if ( $enclosing ) {
		$text .= 'Snapshot content <strong>bold</strong>[/' . $command . ']';
	}

	return $text;
}

$cases = array();

// Generated cases: every shortcode bare, then each field on its own with
// each of its values, then every field set at once.
foreach ( ATHENA_SC_Shortcode_Config::athena_sc_add_shortcode() as $class ) {
	$shortcode = new $class;
	$fields    = $shortcode->fields();

	foreach ( $shortcode->command_names() as $command ) {
		$cases[] = array(
			'name' => "$command: bare",
			'mode' => 'shortcode',
			'text' => athena_sc_snapshot_shortcode( $command, array(), $shortcode->content )
		);
	}

	$all_atts = array();
	foreach ( $fields as $field ) {
		$values = athena_sc_snapshot_field_values( $field );
		foreach ( $values as $i => $value ) {
			$cases[] = array(
				'name' => "{$shortcode->command}: {$field['param']} #$i",
				'mode' => 'shortcode',
				'text' => athena_sc_snapshot_shortcode( $shortcode->command, array( $field['param'] => $value ), $shortcode->content )
			);
		}
		$all_atts[ $field['param'] ] = $values[ count( $values ) > 2 ? 1 : 0 ];
	}

	if ( $all_atts ) {
		$cases[] = array(
			'name' => "{$shortcode->command}: all fields",
			'mode' => 'shortcode',
			'text' => athena_sc_snapshot_shortcode( $shortcode->command, $all_atts, $shortcode->content )
		);
	}
}

// Hand-written nested cases, rendered both directly and through
// the_content (which adds wpautop and the plugin's <p> cleanup).
$nested = array(
	'grid' => '[container][row class="bg-faded"][col md="6" lg="4" md_push="6" md_pull="0"]One[/col][col md="6" lg="8" md_offset="1" class="hidden-sm-down"]Two[/col][/row][row no_gutters="true"][col]Three[/col][/row][/container]',

	'card' => '[card class="card-outline-primary bg-secondary" id="card-1"]
<img class="card-img-top" src="https://example.com/a.jpg" width="300" height="200" alt="">
[card-header element_type="h2"]Header[/card-header]
[card-block]
[card-title element_type="h3"]Title[/card-title]
[card-subtitle]Subtitle[/card-subtitle]
[card-text]Some <em>text</em> here.[/card-text]
[card-link href="https://example.com/" new_window="true"]Read more[/card-link]
[/card-block]
[card-footer]Footer[/card-footer]
[/card]',

	'card groups' => '[card-group][card][card-block]A[/card-block][/card][card class="card-secondary"][card-block]B[/card-block][/card][/card-group]
[card-deck][card][card-block]C[/card-block][/card][/card-deck]
[card-columns][card][card-block]D[/card-block][/card][/card-columns]',

	'modal' => '[modal-toggle target="#modal-1" class="btn btn-primary"]Open[/modal-toggle]
[modal-toggle element_type="button" target="#modal-1"]Open with a button[/modal-toggle]
[button data_toggle="modal" href="#modal-1"]Button toggle[/button]
[modal id="modal-1" labelledby="modal-1-title" size="modal-lg"]
[modal-header][modal-title element_type="h2" id="modal-1-title"]Title[/modal-title][close data_dismiss="modal"][/modal-header]
[modal-body]Body text.[/modal-body]
[modal-footer][button data_dismiss="modal" class="btn-default"]Close[/button][/modal-footer]
[/modal]',

	'tabs' => '[nav class="nav-tabs" tablist="true" label="Snapshot tabs"]
[nav-item][nav-link href="#tab-1" data_toggle="tab" class="active"]One[/nav-link][/nav-item]
[nav-item][nav-link href="#tab-2" data_toggle="tab"]Two[/nav-link][/nav-item]
[nav-item][nav-link href="#tab-3" data_toggle="pill"]Three[/nav-link][/nav-item]
[/nav]
[tab-content]
[tab-pane id="tab-1" labelledby="tab-1-link" class="active"]Pane one[/tab-pane]
[tab-pane id="tab-2"]Pane two[/tab-pane]
[/tab-content]',

	'nav-item lookahead' => '[nav element_type="nav"][nav-item element_type="div"]<a href="#x" data-toggle="tab">Raw link</a>[/nav-item][nav-item]Plain[/nav-item][/nav]',

	'accordion' => '[accordion id="acc-1"]
[card]
[card-header accordion_toggle="true"][collapse-toggle target="#c-1" is_expanded="true"]First[/collapse-toggle][/card-header]
[collapse id="c-1" data_parent="#acc-1" class="show"][card-block]First body[/card-block][/collapse]
[/card]
[card]
[card-header][collapse-toggle element_type="button" target="#c-2"]Second[/collapse-toggle][/card-header]
[collapse id="c-2" data_parent="#acc-1"][card-block]Second body[/card-block][/collapse]
[/card]
[/accordion]',

	'alert' => '[alert class="alert-warning" role_alert="true"][alert-heading element_type="h2"]Heads up[/alert-heading]Text with [alert-link href="https://example.com/"]a link[/alert-link].[/alert]',

	'media background' => '[media-background-container class="py-5" href="https://example.com/"]
[media-background object_fit="object-fit-scale-down" object_position="50% 25%"]<img src="https://example.com/bg.jpg" width="800" height="600" alt="">[/media-background]
Overlay text
[/media-background-container]',

	'jumbotron and links' => '[jumbotron type="jumbotron-fluid" class="bg-inverse"][container]<h1>Heading</h1>[button href="https://example.com/" class="btn-primary btn-lg" new_window="true" rel="nofollow"]Go[/button] [badge class="badge-primary"]New[/badge] [icon class="fa fa-star"][/container][/jumbotron]
[block-link href="https://example.com/"]Block link alias[/block-link]
[link href="https://example.com/" class="stretched-link"]Link[/link]',

	'raw html in content' => '<div class="bg-secondary text-inverse float-right embed-responsive embed-responsive-16by9" data-toggle="collapse" data-target="#x">[card][card-block]Inside raw HTML[/card-block][/card]</div>'
);

foreach ( $nested as $name => $text ) {
	$cases[] = array( 'name' => "nested: $name", 'mode' => 'shortcode', 'text' => $text );
	$cases[] = array( 'name' => "nested: $name (the_content)", 'mode' => 'the_content', 'text' => $text );
}

file_put_contents( $output_file, json_encode( $cases, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n" );
WP_CLI::log( count( $cases ) . " cases written to $output_file" );
