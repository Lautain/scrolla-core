<?php
/**
 * Module Animaties (motion).
 * GSAP + ScrollTrigger + SplitText, zelf gehost, uitgesteld geladen en alleen op de voorkant.
 * Staat per site aan via optie scrolla_motion:
 *   POST /wp-json/scrolla/v1/motion {"aan":true,"auto":true,"overgang":true,"cursor":true,"kleur":"#1F1E25","logo":"https://…/logo.svg"}
 *
 * Auto (standaard aan): intro bij laden (header, hero), koppen regel voor regel, tekst per regel, knoppen,
 * afbeeldingen met gordijn en parallax, loop-items met clip-reveal en 3D-tilt, carrousels, FAQ-regels,
 * tekst-roll op knoppen en menu, hero-uitloop bij scrollen, footer-reveal.
 * Overgang: paginaovergang met een vlak in de merkkleur (alleen bij interne links, niet bij het eerste bezoek).
 * Cursor: volgende cirkel met labels (Bekijk, Play, Sleep), alleen desktop met muis.
 *
 * Extra presets via CSS-klasse in Elementor:
 *   m-split, m-chars, m-scrub, m-up, m-stagger, m-clip, m-parallax, m-zoom, m-count, m-tilt, m-pixels,
 *   (m-hero: tekst en knoppen in de hero blijven zichtbaar en bewegen alleen, zodat LCP niet wacht op JS)
 *   m-play (video speelt in het kader van de sectie in plaats van in een lightbox)
 *   m-fan (foto's waaieren uit), m-logo (SVG-logo inline en geanimeerd), .pixel-grid automatisch
 *   m-spin, m-magnet, m-marquee (tekst of logo's die meelopen met de scrollsnelheid), m-steps (stappen met
 *   lijn die meeloopt), m-hero (forceer hero), m-none (nooit animeren).
 *   data-cursor="Tekst" op een element geeft de cursor een eigen label.
 * prefers-reduced-motion en de Elementor-editor: geen animaties, alles direct zichtbaar.
 */

defined( 'ABSPATH' ) || exit;

class Scrolla_Motion {

	const OPTION = 'scrolla_motion';

	public static function settings(): array {
		$o = get_option( self::OPTION, [] );
		$o = is_array( $o ) ? $o : [];
		$b = fn( $k, $def ) => array_key_exists( $k, $o ) ? ! empty( $o[ $k ] ) : $def;
		return [
			'aan'      => $b( 'aan', false ),
			'auto'     => $b( 'auto', true ),
			'overgang' => $b( 'overgang', true ),
			'cursor'   => $b( 'cursor', true ),
			'kleur'    => isset( $o['kleur'] ) && preg_match( '/^#[0-9a-f]{3,8}$/i', (string) $o['kleur'] ) ? $o['kleur'] : '',
			'logo'     => isset( $o['logo'] ) ? esc_url_raw( (string) $o['logo'] ) : '',
		];
	}

	public function __construct() {
		add_action( 'rest_api_init', [ $this, 'routes' ] );
		add_action( 'wp_head', [ $this, 'head' ], 1 );
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue' ], 20 );
		add_filter( 'script_loader_tag', [ $this, 'defer' ], 10, 2 );
	}

	private function active(): bool {
		if ( is_admin() || ! self::settings()['aan'] || is_customize_preview() ) {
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
					$new = self::settings();
					foreach ( [ 'aan', 'auto', 'overgang', 'cursor' ] as $k ) {
						if ( null !== $r->get_param( $k ) ) {
							$new[ $k ] = (bool) $r->get_param( $k );
						}
					}
					foreach ( [ 'kleur', 'logo' ] as $k ) {
						if ( null !== $r->get_param( $k ) ) {
							$new[ $k ] = (string) $r->get_param( $k );
						}
					}
					update_option( self::OPTION, $new, true );
					return self::settings();
				},
			],
		] );
	}

	private static function logo(): string {
		$s = self::settings();
		if ( $s['logo'] ) {
			return $s['logo'];
		}
		$kit = (int) get_option( 'elementor_active_kit' );
		$set = $kit ? get_post_meta( $kit, '_elementor_page_settings', true ) : [];
		$id  = (int) ( is_array( $set ) ? ( $set['site_logo']['id'] ?? 0 ) : 0 );
		$id  = $id ? $id : (int) get_theme_mod( 'custom_logo' );
		return $id ? (string) wp_get_attachment_image_url( $id, 'medium' ) : '';
	}

	/** Vroeg in de head: klassen op <html> (geen flits), paginaovergang en vangnet na 3 s. */
	public function head(): void {
		if ( ! $this->active() ) {
			return;
		}
		$s    = self::settings();
		$cls  = ' m-on m-js' . ( $s['auto'] ? ' m-auto' : '' );
		$veil = $s['overgang'] ? 1 : 0;
		echo "<script>(function(d,w){var h=d.documentElement;if(w.matchMedia&&matchMedia('(prefers-reduced-motion: reduce)').matches)return;h.className+='" . esc_js( $cls ) . "';"
			. 'if(' . $veil . "){try{if(sessionStorage.getItem('m-veil')){sessionStorage.removeItem('m-veil');h.className+=' m-enter';var g=0,go=function(){if(g)return;g=1;requestAnimationFrame(function(){h.classList.add('m-enter-go');setTimeout(function(){h.classList.remove('m-enter','m-enter-go')},1100)})};d.readyState!='loading'?go():d.addEventListener('DOMContentLoaded',go);setTimeout(go,1500)}}catch(e){}}"
			. "setTimeout(function(){h.classList.remove('m-js');if(!h.classList.contains('m-ready'))h.classList.remove('m-on')},3000)})(document,window);</script>\n";
		echo '<style id="scrolla-motion-css">' . $this->css( $s ) . "</style>\n"; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	private function css( array $s ): string {
		/* Eerste sectie van de pagina (zonder eigen m-hero): niet verbergen tot het script er is, maar met CSS in beeld laten komen. Scheelt seconden LCP. */
		$doc  = ':is([data-elementor-type^="wp-"],[data-elementor-type^="single"],[data-elementor-type="archive"],[data-elementor-type="search-results"],[data-elementor-type="error-404"])';
		$t1   = $doc . '>.elementor-element:first-child:not(.m-hero):not(:has(.m-hero))';
		$t2   = $doc . '>.elementor-element:first-child:not(.m-hero):not(:has(.m-hero))+.elementor-element';
		$hide = [
			'.m-on .m-up', '.m-on .m-split', '.m-on .m-chars', '.m-on .m-clip', '.m-on .m-stagger>*',
			'.m-on .m-stagger .e-loop-item:not(.swiper-slide)', '.m-on .m-tilt>*', '.m-on .m-pixels>*', '.m-on .m-steps>*',
			'.m-on.m-auto .elementor-widget-heading:not(.m-none):not(.e-loop-item *):not(' . $t1 . ' *) :is(h1,h2).elementor-heading-title',
			'.m-on.m-auto .elementor-widget-button:not(.m-none):not(.e-loop-item *):not(.m-hero *):not(' . $t1 . ' *)', '.m-on.m-auto .elementor-widget-text-editor:not(.m-none):not(.e-loop-item *):not(.m-hero *):not(' . $t1 . ' *)',
			'.m-on.m-auto .elementor-widget-loop-grid:not(.m-none):not(' . $t1 . ' *):not(' . $t2 . ' *) .e-loop-item',
			'.m-on.m-auto .e-n-accordion-item',
			'.m-on.m-auto .elementor-location-header .e-con>.elementor-element',
			'.m-cwait .swiper-slide',
		];
		$veil = $s['kleur'] ? $s['kleur'] : 'var(--e-global-color-secondary,#111)';
		$logo = self::logo();
		return implode( ',', $hide ) . '{visibility:hidden}'
			. '@keyframes m-top{from{opacity:0;transform:translateY(18px)}to{opacity:1;transform:none}}'
			. '.m-on.m-auto ' . $t1 . ' :is(.elementor-widget-heading,.elementor-widget-text-editor,.elementor-widget-button,.elementor-widget-image,.elementor-widget-form,.e-loop-item):not(.m-none):not(.e-loop-item *),.m-on.m-auto ' . $t2 . ' .elementor-widget-loop-grid:not(.m-none) .e-loop-item{animation:m-top .9s var(--m-ease) both}'
			. '.m-on.m-auto ' . $t1 . ' .elementor-element:nth-child(2):not(.e-con),.m-on.m-auto ' . $t2 . ' .e-loop-item:nth-child(2){animation-delay:.07s}'
			. '.m-on.m-auto ' . $t1 . ' .elementor-element:nth-child(3):not(.e-con),.m-on.m-auto ' . $t2 . ' .e-loop-item:nth-child(3){animation-delay:.14s}'
			. '.m-on.m-auto ' . $t1 . ' .elementor-element:nth-child(n+4):not(.e-con),.m-on.m-auto ' . $t2 . ' .e-loop-item:nth-child(n+4){animation-delay:.21s}'
			. ':root{--m-ease:cubic-bezier(.16,1,.3,1);--m-io:cubic-bezier(.76,0,.24,1)}'
			. '.m-line-mask{padding-bottom:.12em;margin-bottom:-.12em}'
			. '.m-clip,.m-parallax,.m-img{overflow:hidden}'
			. 'html.m-enter::after,html.m-leave::after{content:"";position:fixed;inset:0;z-index:2147483000;background:' . $veil . ( $logo ? ' url("' . esc_url( $logo ) . '") no-repeat center/min(160px,30vw) auto' : '' ) . ';pointer-events:none}'
			. 'html.m-enter::after{clip-path:inset(0 0 0 0);transition:clip-path .95s var(--m-io)}'
			. 'html.m-enter.m-enter-go::after{clip-path:inset(0 0 100% 0)}'
			. 'html.m-leave::after{clip-path:inset(100% 0 0 0);transition:clip-path .6s var(--m-io);pointer-events:all}'
			. 'html.m-leave.m-leave-go::after{clip-path:inset(0 0 0 0)}'
			. '.m-roll{display:inline-grid;overflow:hidden;vertical-align:top}'
			. '.m-roll>span{grid-area:1/1;transition:transform .6s var(--m-ease)}'
			. '.m-roll-b{transform:translateY(110%)}'
			. ':is(a,button,.m-roll-host):hover .m-roll-a{transform:translateY(-110%)}'
			. ':is(a,button,.m-roll-host):hover .m-roll-b{transform:none}'
			. '.m-js .m-logo:not(.m-logo-go) :is(img,svg){visibility:hidden}'
			. '.m-play-stage{position:absolute;inset:0;z-index:20;background:#0b0b0e;container-type:size;display:flex;align-items:center;justify-content:center}'
			. '.m-play-stage :is(iframe,video){display:block;border:0;width:min(100cqw,177.78cqh);aspect-ratio:16/9;height:auto;max-height:100%;background:#000}'
			. '.m-play-close{position:absolute;top:20px;right:20px;width:52px;height:52px;display:flex;align-items:center;justify-content:center;padding:0;border:1px solid rgba(255,255,255,.4);border-radius:0;background:rgba(11,11,14,.55);color:#fff;font:400 24px/1 system-ui,sans-serif;cursor:pointer;transition:background .3s,color .3s,transform .5s var(--m-ease)}'
			. '.m-play-close:hover,.m-play-close:focus-visible{background:#fff;color:#111;transform:rotate(90deg)}'
			. '.elementor-lightbox.dialog-lightbox-widget{z-index:2147481000!important;background:rgba(18,17,22,.9)!important;-webkit-backdrop-filter:blur(16px);backdrop-filter:blur(16px)}'
			. '.m-lb .elementor-lightbox .dialog-close-button{position:fixed;top:24px;right:24px;margin:0;width:52px;height:52px;display:flex;align-items:center;justify-content:center;border:1px solid rgba(255,255,255,.4);background:rgba(11,11,14,.55);color:#fff;font-size:18px;line-height:1;opacity:1;cursor:pointer;transition:background .3s,color .3s,transform .5s var(--m-ease)}'
			. '.m-lb .elementor-lightbox .dialog-close-button:hover,.m-lb .elementor-lightbox .dialog-close-button:focus-visible{background:#fff;color:#111!important;transform:rotate(90deg)}'
			. '.m-lb .elementor-lightbox .dialog-close-button svg{width:18px;height:18px;fill:currentColor!important}.m-lb .elementor-lightbox .dialog-close-button svg path{fill:currentColor!important}.m-lb .elementor-lightbox .dialog-close-button i,.m-lb .elementor-lightbox .dialog-close-button i:before{color:inherit!important}'
			. '.m-lb .elementor-lightbox .elementor-video-wrapper{opacity:0;transform:scale(.94);transition:opacity .5s ease,transform .8s var(--m-ease);box-shadow:0 30px 80px rgba(0,0,0,.45)}'
			. '.m-lb .elementor-lightbox .elementor-video-wrapper.m-ar-ok{opacity:1;transform:none}'
			. '.m-lb .elementor-lightbox .elementor-video-wrapper{width:min(88vw,calc(84vh * var(--video-aspect-ratio,1.7778)))!important;height:auto!important;max-height:84vh!important;aspect-ratio:var(--video-aspect-ratio,1.7778)!important;margin:auto}'
			. '.m-lb .elementor-lightbox .elementor-video-wrapper iframe,.m-lb .elementor-lightbox .elementor-video-wrapper video{width:100%!important;height:100%!important}'
			. '.elementor-lightbox .dialog-lightbox-close-button{top:24px!important;right:24px!important;width:52px;height:52px;display:flex!important;align-items:center;justify-content:center;border:1px solid rgba(255,255,255,.35);font-size:18px!important;transition:background .3s,color .3s,transform .5s var(--m-ease)}'
			. '.elementor-lightbox .dialog-lightbox-close-button:hover{background:#fff;color:#111!important;transform:rotate(90deg)}'
			. '.m-cursor{position:fixed;left:0;top:0;z-index:2147482000;pointer-events:none;opacity:0;transition:opacity .3s;mix-blend-mode:difference}.m-cursor.is-label{mix-blend-mode:normal}'
			. '.m-cursor.is-on{opacity:1}'
			. '.m-cursor-dot{position:absolute;left:-6px;top:-6px;width:12px;height:12px;border-radius:0;background:#fff;transition:transform .5s var(--m-ease),background-color .3s}'
			. '.m-cursor.is-label .m-cursor-dot{transform:scale(8);background:var(--e-global-color-nzklich,#eee)}'
			. '.m-cursor-label{position:absolute;left:0;top:0;transform:translate(-50%,-50%) scale(.4);opacity:0;font:500 12px/1 var(--e-global-typography-nzklabl-font-family,inherit),sans-serif;letter-spacing:.12em;text-transform:uppercase;color:var(--e-global-color-secondary,#111);white-space:nowrap;transition:transform .5s var(--m-ease),opacity .3s}'
			. '.m-cursor.is-label .m-cursor-label{opacity:1;transform:translate(-50%,-50%) scale(1)}'
			. '.m-cursor.is-down .m-cursor-dot{transform:scale(.7) rotate(45deg)}'
			. '.m-cursor.is-label.is-down .m-cursor-dot{transform:scale(7)}'
			. '.m-cursor.is-link .m-cursor-dot{transform:scale(3.6) rotate(90deg)}'
			. '.m-cursor.is-btn .m-cursor-dot{transform:scale(0) rotate(90deg)}'
			. '.m-marquee{overflow:hidden;white-space:nowrap}'
			. '.m-mq-track{display:inline-flex;flex-wrap:nowrap;will-change:transform}'
			. '.m-steps{position:relative}.m-steps-line{position:absolute;left:0;right:0;top:0;height:1px;background:currentColor;transform:scaleX(0);transform-origin:0 50%;opacity:.45;pointer-events:none}'
			. '.elementor-location-footer{overflow:clip}'
			. '@media (prefers-reduced-motion:reduce){.m-on *{visibility:visible!important}html.m-enter::after{display:none}}';
	}

	public function enqueue(): void {
		if ( ! $this->active() ) {
			return;
		}
		$url = SCROLLA_CORE_URL . 'assets/motion/';
		$v   = SCROLLA_CORE_VERSION;
		$s   = self::settings();
		wp_enqueue_script( 'scrolla-gsap', $url . 'gsap.min.js', [], '3.15.1', true );
		wp_enqueue_script( 'scrolla-gsap-st', $url . 'ScrollTrigger.min.js', [ 'scrolla-gsap' ], '3.15.1', true );
		wp_enqueue_script( 'scrolla-gsap-split', $url . 'SplitText.min.js', [ 'scrolla-gsap' ], '3.15.1', true );
		wp_enqueue_script( 'scrolla-motion', $url . 'motion.js', [ 'scrolla-gsap', 'scrolla-gsap-st', 'scrolla-gsap-split' ], $v . '.' . filemtime( SCROLLA_CORE_DIR . 'assets/motion/motion.js' ), true );
		wp_add_inline_script( 'scrolla-motion', 'window.scrollaMotion=' . wp_json_encode( [ 'overgang' => $s['overgang'], 'cursor' => $s['cursor'] ] ) . ';', 'before' );
	}

	public function defer( string $tag, string $handle ): string {
		if ( str_starts_with( $handle, 'scrolla-gsap' ) || 'scrolla-motion' === $handle ) {
			return str_contains( $tag, ' defer' ) ? $tag : str_replace( ' src=', ' defer src=', $tag );
		}
		return $tag;
	}
}

new Scrolla_Motion();
