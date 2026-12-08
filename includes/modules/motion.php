<?php
/**
 * Module Animaties (motion).
 * GSAP + ScrollTrigger + SplitText, zelf gehost, uitgesteld geladen en alleen op de voorkant.
 * Staat per site aan via optie scrolla_motion (REST: POST /scrolla/v1/motion {"aan":true,"auto":true}).
 *
 * Gebruik in Elementor: zet een CSS-klasse op een widget of container.
 *   m-split     koppen regel voor regel omhoog (SplitText, met masker)
 *   m-chars     koppen letter voor letter (voor de hero)
 *   m-scrub     tekst kleurt woord voor woord mee met scrollen
 *   m-up        omhoog infaden
 *   m-stagger   kinderen (ook loop-items) na elkaar infaden
 *   m-clip      afbeelding of video onthullen met clip-path en lichte zoom
 *   m-parallax  afbeelding verschuift met scrollen (scrub)
 *   m-zoom      achtergrond zoomt rustig uit bij laden (hero)
 *   m-count     getallen tellen op (houdt komma en tekst eromheen)
 *   m-tilt      kinderen kantelen en vallen op hun plek
 *   m-pixels    kinderen verschijnen in willekeurige volgorde en zweven licht
 *   m-spin      draait mee met scrollen (ronde tekst)
 *   m-magnet    knop beweegt licht mee met de muis (alleen desktop)
 *   m-none      nooit animeren (ook niet automatisch)
 * Met auto aan krijgen h1/h2-koppen, tekst, knoppen en loop-grids vanzelf een passende animatie.
 * prefers-reduced-motion en de Elementor-editor: geen animaties, alles direct zichtbaar.
 */

defined( 'ABSPATH' ) || exit;

class Scrolla_Motion {

	const OPTION = 'scrolla_motion';

	public static function settings(): array {
		$o = get_option( self::OPTION, [] );
		$o = is_array( $o ) ? $o : [];
		return [
			'aan'  => ! empty( $o['aan'] ),
			'auto' => ! array_key_exists( 'auto', $o ) || ! empty( $o['auto'] ),
		];
	}

	public function __construct() {
		add_action( 'rest_api_init', [ $this, 'routes' ] );
		add_action( 'wp_head', [ $this, 'head' ], 1 );
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue' ], 20 );
		add_filter( 'script_loader_tag', [ $this, 'defer' ], 10, 2 );
	}

	private function active(): bool {
		if ( is_admin() || ! self::settings()['aan'] ) {
			return false;
		}
		if ( isset( $_GET['elementor-preview'] ) || ( class_exists( '\Elementor\Plugin' ) && \Elementor\Plugin::$instance->preview && \Elementor\Plugin::$instance->preview->is_preview_mode() ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return false;
		}
		return (bool) apply_filters( 'scrolla_motion_active', true );
	}

	public function routes(): void {
		register_rest_route( 'scrolla/v1', '/motion', [
			[ 'methods' => 'GET', 'callback' => fn() => self::settings(), 'permission_callback' => fn() => scrolla_is_scrolla_user() ],
			[
				'methods'             => 'POST',
				'permission_callback' => fn() => scrolla_is_scrolla_user(),
				'callback'            => function ( WP_REST_Request $r ) {
					$cur = self::settings();
					$new = [
						'aan'  => null === $r->get_param( 'aan' ) ? $cur['aan'] : (bool) $r->get_param( 'aan' ),
						'auto' => null === $r->get_param( 'auto' ) ? $cur['auto'] : (bool) $r->get_param( 'auto' ),
					];
					update_option( self::OPTION, $new, true );
					return $new;
				},
			],
		] );
	}

	/** Vroeg in de head: klasse op <html> zodat elementen verborgen starten (geen flits). Vangnet na 3 s. */
	public function head(): void {
		if ( ! $this->active() ) {
			return;
		}
		$auto = self::settings()['auto'] ? ' m-auto' : '';
		echo "<script>(function(d){if(window.matchMedia&&matchMedia('(prefers-reduced-motion: reduce)').matches)return;var h=d.documentElement;h.className+=' m-on" . esc_js( $auto ) . "';setTimeout(function(){if(!h.classList.contains('m-ready'))h.classList.remove('m-on')},3000)})(document);</script>\n";
		echo '<style id="scrolla-motion-css">' . $this->css() . "</style>\n"; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	private function css(): string {
		$hide = '.m-on .m-up,.m-on .m-split,.m-on .m-chars,.m-on .m-clip,.m-on .m-stagger>*,.m-on .m-stagger .e-loop-item:not(.swiper-slide),.m-on .m-tilt>*,.m-on .m-pixels>*'
			. ',.m-on.m-auto .elementor-widget-heading:not(.m-none) :is(h1,h2).elementor-heading-title'
			. ',.m-on.m-auto .elementor-widget-button:not(.m-none),.m-on.m-auto .elementor-widget-text-editor:not(.m-none)'
			. ',.m-on.m-auto .elementor-widget-loop-grid:not(.m-none) .e-loop-item';
		return $hide . '{visibility:hidden}'
			. '.m-line-mask{padding-bottom:.12em;margin-bottom:-.12em}'
			. '.m-clip,.m-parallax{overflow:hidden}'
			. '@media (prefers-reduced-motion:reduce){.m-on *{visibility:visible!important}}';
	}

	public function enqueue(): void {
		if ( ! $this->active() ) {
			return;
		}
		$url = SCROLLA_CORE_URL . 'assets/motion/';
		$v   = SCROLLA_CORE_VERSION;
		wp_enqueue_script( 'scrolla-gsap', $url . 'gsap.min.js', [], '3.15.1', true );
		wp_enqueue_script( 'scrolla-gsap-st', $url . 'ScrollTrigger.min.js', [ 'scrolla-gsap' ], '3.15.1', true );
		wp_enqueue_script( 'scrolla-gsap-split', $url . 'SplitText.min.js', [ 'scrolla-gsap' ], '3.15.1', true );
		wp_enqueue_script( 'scrolla-motion', $url . 'motion.js', [ 'scrolla-gsap', 'scrolla-gsap-st', 'scrolla-gsap-split' ], $v, true );
	}

	public function defer( string $tag, string $handle ): string {
		if ( str_starts_with( $handle, 'scrolla-gsap' ) || 'scrolla-motion' === $handle ) {
			return str_contains( $tag, ' defer' ) ? $tag : str_replace( ' src=', ' defer src=', $tag );
		}
		return $tag;
	}
}

new Scrolla_Motion();
