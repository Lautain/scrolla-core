<?php
/**
 * Module Rustige beheerlijsten. Overzichten van pagina's, berichten en eigen berichttypes
 * tonen alleen wat de klant nodig heeft: titel, status en datum. SEO regelt Claude per pagina
 * in de editor; die kolommen, filters en weergaven van Rank Math horen niet in de lijst.
 * Uitzetten per site: add_filter( 'scrolla_lijsten_aan', '__return_false' ).
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_init', function () {
	if ( ! apply_filters( 'scrolla_lijsten_aan', ! scrolla_eigen_beheer() ) ) {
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

// Bewerkscherm voor de klant: technische vakken (cache, SEO-instellingen) weg. Scrolla-beheerders houden ze.
add_action( 'add_meta_boxes', function ( $pt ) {
	if ( scrolla_is_scrolla_user() || ! apply_filters( 'scrolla_lijsten_aan', ! scrolla_eigen_beheer() ) ) {
		return;
	}
	foreach ( (array) apply_filters( 'scrolla_verberg_vakken', [ 'litespeed_meta_boxes', 'rank_math_metabox', 'rank_math_metabox_link_suggestions', 'rank_math_metabox_content_ai', 'postcustom', 'slugdiv', 'authordiv', 'commentstatusdiv', 'commentsdiv', 'trackbacksdiv' ] ) as $id ) {
		foreach ( [ 'normal', 'side', 'advanced' ] as $plek ) {
			remove_meta_box( $id, $pt, $plek );
		}
	}
}, 9999 );

add_action( 'admin_head', function () {
	if ( ! apply_filters( 'scrolla_lijsten_aan', ! scrolla_eigen_beheer() ) ) {
		return;
	}
	$scherm = get_current_screen();
	?>
	<style id="scrolla-lijsten">
		/* Reclame en tips van Elementor in de hele beheeromgeving weg */
		<?php if ( ! scrolla_is_scrolla_user() ) : ?>.misc-pub-rank-math-seo-score,.rank-math-seo-score,.rank-math-lock-modified-date-wrapper,#rank-math-lock-modified-date-wrapper,.misc-pub-section.rank-math-seo-score{display:none!important}<?php endif; ?>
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
