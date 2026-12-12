<?php
/**
 * Module Rustige beheerlijsten. Overzichten van pagina's, berichten en eigen berichttypes
 * tonen alleen wat de klant nodig heeft: titel, status en datum. SEO regelt Claude per pagina
 * in de editor; die kolommen, filters en weergaven van Rank Math horen niet in de lijst.
 * Uitzetten per site: add_filter( 'scrolla_lijsten_aan', '__return_false' ).
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_init', function () {
	if ( ! apply_filters( 'scrolla_lijsten_aan', true ) ) {
		return;
	}

	$types = get_post_types( [ 'show_ui' => true ] );
	foreach ( $types as $pt ) {
		if ( in_array( $pt, [ 'attachment', 'elementor_library', 'wp_block', 'wp_navigation' ], true ) ) {
			continue;
		}
		// Kolommen: Rank Math (SEO details, titel, omschrijving) en auteur weg.
		add_filter( "manage_{$pt}_posts_columns", function ( $kolommen ) {
			foreach ( array_keys( $kolommen ) as $k ) {
				if ( 0 === strpos( $k, 'rank_math' ) || 'author' === $k ) {
					unset( $kolommen[ $k ] );
				}
			}
			return $kolommen;
		}, 999 );
		// Weergave "Pilaar inhoud" weg.
		add_filter( "views_edit-{$pt}", function ( $views ) {
			foreach ( array_keys( $views ) as $k ) {
				if ( false !== strpos( $k, 'pillar' ) ) {
					unset( $views[ $k ] );
				}
			}
			return $views;
		}, 999 );
	}

	// Postlabel "Elementor" achter de titel weg (Voorpagina, Concept e.d. blijven).
	add_filter( 'display_post_states', function ( $states ) {
		unset( $states['elementor'] );
		return $states;
	}, 999 );
} );

add_action( 'admin_head', function () {
	if ( ! apply_filters( 'scrolla_lijsten_aan', true ) ) {
		return;
	}
	$scherm = get_current_screen();
	?>
	<style id="scrolla-lijsten">
		/* Reclame en tips van Elementor in de hele beheeromgeving weg */
		.e-notice,.elementor-message[data-notice_id],.notice.e-notice--extended{display:none!important}
		<?php if ( $scherm && 'edit' === $scherm->base ) : ?>
		/* Rank Math-filter in de lijst weg, rustige regels */
		.tablenav select[name="seo-filter"],.tablenav select[name="schema-filter"],.tablenav select[name="rank_math_filter"]{display:none!important}
		.wp-list-table td,.wp-list-table th{padding-top:14px;padding-bottom:14px;vertical-align:middle}
		.wp-list-table .column-date{width:190px}
		.wp-list-table .row-title{font-size:15px}
		<?php endif; ?>
	</style>
	<?php
} );
