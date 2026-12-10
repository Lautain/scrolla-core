<?php
/**
 * Module Voorkant: kleine, generieke verbeteringen voor elke Elementor-site.
 * - <main id="content"> rond de inhoud van pagina's met de sjabloon "Elementor header en footer" (toegankelijkheid).
 * - Skiplink van Hello uit (die wijst naar #content, die met Theme Builder vaak niet bestaat).
 * - Lazy afbeeldingen krijgen sizes="auto": de browser kiest het formaat dat echt nodig is.
 * - Afbeelding-widget met klasse m-lcp: loading eager en fetchpriority high (LCP).
 * - Shortcode [scrolla_leestijd] (alias [post-read-time]): "3 min".
 * - Per site (REST /scrolla/v1/instellingen): jquery_footer (jQuery onderaan), preload_home (ID's van de
 *   home-hero voor desktop en mobiel), media_quality, media_max, revisions.
 */

defined( 'ABSPATH' ) || exit;

class Scrolla_Front {

	const OPTION = 'scrolla_core_instellingen';

	public static function opt( string $k, $def = null ) {
		$o = get_option( self::OPTION, [] );
		return is_array( $o ) && array_key_exists( $k, $o ) ? $o[ $k ] : $def;
	}

	public function __construct() {
		add_action( 'elementor/page_templates/header-footer/before_content', [ $this, 'main_open' ] );
		add_action( 'elementor/page_templates/header-footer/after_content', [ $this, 'main_close' ] );
		add_filter( 'hello_elementor_enable_skip_link', '__return_false' );
		add_filter( 'wp_get_attachment_image_attributes', [ $this, 'sizes' ], 20 );
		add_shortcode( 'scrolla_leestijd', [ $this, 'leestijd' ] );
		if ( ! shortcode_exists( 'post-read-time' ) ) {
			add_shortcode( 'post-read-time', [ $this, 'leestijd' ] );
		}
		add_action( 'wp_enqueue_scripts', [ $this, 'jquery_footer' ], 100 );
		add_action( 'wp_head', [ $this, 'preload' ], 1 );
		add_action( 'rest_api_init', [ $this, 'routes' ] );
		add_filter( 'elementor/widget/render_content', [ $this, 'lcp' ], 10, 2 );
	}

	/** Afbeelding met klasse m-lcp (bijv. hero-achtergrond): niet lazy, voorrang bij laden. */
	public function lcp( $content, $widget ) {
		if ( 'image' !== $widget->get_name() ) {
			return $content;
		}
		$cls = (string) $widget->get_settings( '_css_classes' );
		if ( ! preg_match( '/(^|\s)m-lcp(\s|$)/', $cls ) ) {
			return $content;
		}
		$content = str_replace( [ ' loading="lazy"', ' decoding="async"' ], [ ' loading="eager"', ' decoding="sync"' ], $content );
		return str_contains( $content, 'fetchpriority=' ) ? $content : preg_replace( '/<img /', '<img fetchpriority="high" ', $content, 1 );
	}

	public function main_open(): void {
		echo '<main id="content" class="site-main">';
	}

	public function main_close(): void {
		echo '</main>';
	}

	public function sizes( $attr ) {
		if ( ( $attr['loading'] ?? '' ) === 'lazy' && ! empty( $attr['sizes'] ) && ! str_starts_with( (string) $attr['sizes'], 'auto' ) ) {
			$attr['sizes'] = 'auto, ' . $attr['sizes'];
		}
		return $attr;
	}

	public function leestijd(): string {
		$words = str_word_count( wp_strip_all_tags( (string) get_post_field( 'post_content', get_the_ID() ) ) );
		return max( 1, (int) ceil( $words / 200 ) ) . ' min';
	}

	public function jquery_footer(): void {
		if ( is_admin() || ! self::opt( 'jquery_footer' ) || isset( $_GET['elementor-preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		foreach ( [ 'jquery', 'jquery-core', 'jquery-migrate' ] as $h ) {
			wp_scripts()->add_data( $h, 'group', 1 );
		}
	}

	public function preload(): void {
		$ids = self::opt( 'preload_home' );
		if ( ! is_front_page() || ! is_array( $ids ) ) {
			return;
		}
		// [desktop, mobiel, laptop]: afbeeldingen die al op maat zijn (niet breder dan nodig) gaan als origineel, grotere als WordPress-formaat.
		$url = static function ( $id, int $max, string $size ): string {
			$id = (int) $id;
			if ( ! $id ) {
				return '';
			}
			$meta = wp_get_attachment_metadata( $id );
			return (string) ( ! empty( $meta['width'] ) && (int) $meta['width'] <= $max ? wp_get_attachment_url( $id ) : wp_get_attachment_image_url( $id, $size ) );
		};
		$desk = $url( $ids[0] ?? 0, 2048, '2048x2048' );
		$mob  = $url( $ids[1] ?? 0, 1024, 'large' );
		$lap  = $url( $ids[2] ?? 0, 1536, '1536x1536' );
		$tpl  = '<link rel="preload" as="image" href="%s" fetchpriority="high"%s>' . "\n";
		if ( $desk ) {
			printf( $tpl, esc_url( $desk ), $lap ? ' media="(min-width: 1367px)"' : ( $mob ? ' media="(min-width: 768px)"' : '' ) );
		}
		if ( $lap ) {
			printf( $tpl, esc_url( $lap ), ' media="(min-width: 768px) and (max-width: 1366px)"' );
		}
		if ( $mob ) {
			printf( $tpl, esc_url( $mob ), ' media="(max-width: 767px)"' );
		}
	}

	public function routes(): void {
		register_rest_route( 'scrolla/v1', '/instellingen', [
			[ 'methods' => 'GET', 'callback' => fn() => get_option( self::OPTION, [] ), 'permission_callback' => fn() => scrolla_is_scrolla_user() ],
			[
				'methods'             => 'POST',
				'permission_callback' => fn() => scrolla_is_scrolla_user(),
				'callback'            => function ( WP_REST_Request $r ) {
					$o = get_option( self::OPTION, [] );
					$o = is_array( $o ) ? $o : [];
					foreach ( (array) $r->get_json_params() as $k => $v ) {
						switch ( $k ) {
							case 'jquery_footer':
								$o[ $k ] = (bool) $v;
								break;
							case 'preload_home':
								$o[ $k ] = array_map( 'absint', array_slice( (array) $v, 0, 3 ) );
								break;
							case 'media_quality':
							case 'media_max':
							case 'revisions':
								if ( null === $v || '' === $v ) {
									unset( $o[ $k ] );
								} else {
									$o[ $k ] = (int) $v;
								}
								break;
						}
					}
					update_option( self::OPTION, $o, true );
					return $o;
				},
			],
		] );
	}
}

new Scrolla_Front();
