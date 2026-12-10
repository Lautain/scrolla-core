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
		add_action( 'wp_body_open', [ $this, 'skip_link' ], 1 );
		foreach ( [ 'single', 'archive' ] as $loc ) {
			add_action( "elementor/theme/before_do_{$loc}", [ $this, 'main_open' ], 1 );
			add_action( "elementor/theme/after_do_{$loc}", [ $this, 'main_close' ], 99 );
		}
		add_filter( 'elementor/widget/render_content', [ $this, 'linknaam' ], 30, 2 );
		add_action( 'elementor/frontend/after_enqueue_scripts', [ $this, 'config_vangnet' ], 99 );
		add_filter( 'elementor/widget/render_content', [ $this, 'formulier_vlag' ], 10, 2 );
		add_action( 'wp_footer', [ $this, 'formulier_script' ], 6 );
		add_filter( 'wp_get_attachment_image_attributes', [ $this, 'sizes' ], 20 );
		add_shortcode( 'scrolla_leestijd', [ $this, 'leestijd' ] );
		if ( ! shortcode_exists( 'post-read-time' ) ) {
			add_shortcode( 'post-read-time', [ $this, 'leestijd' ] );
		}
		add_action( 'wp_enqueue_scripts', [ $this, 'jquery_footer' ], 100 );
		add_action( 'wp_head', [ $this, 'preload' ], 1 );
		add_action( 'rest_api_init', [ $this, 'routes' ] );
		add_filter( 'elementor/widget/render_content', [ $this, 'lcp' ], 10, 2 );
		add_filter( 'elementor/widget/render_content', [ $this, 'carrousel_lui' ], 20, 2 );
		add_action( 'wp_footer', [ $this, 'carrousel_lui_script' ], 5 );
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

	/**
	 * Carrousels: alleen de eerste dia's laden hun afbeelding direct. De rest wacht tot de dia bijna in beeld schuift.
	 * (De browser ziet dia's die horizontaal buiten beeld staan als "dichtbij" en laadt ze anders allemaal.)
	 */
	public function carrousel_lui( $content, $widget ) {
		if ( ! in_array( $widget->get_name(), [ 'loop-carousel', 'media-carousel', 'image-carousel' ], true ) || is_admin() || ( class_exists( '\Elementor\Plugin' ) && \Elementor\Plugin::$instance->preview->is_preview_mode() ) ) {
			return $content;
		}
		$direct = (int) apply_filters( 'scrolla_carrousel_direct', 3, $widget );
		$n      = 0;
		$leeg   = "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 3 2'%3E%3C/svg%3E";
		$out    = preg_replace_callback( '/<img\b[^>]*>/i', function ( $m ) use ( &$n, $direct, $leeg ) {
			$tag = $m[0];
			if ( ++$n <= $direct || false !== strpos( $tag, 'data-m-src' ) || ! preg_match( '/\ssrc="([^"]+)"/', $tag, $src ) || 0 === strpos( $src[1], 'data:' ) || preg_match( '/\.svg(\?|$)/i', $src[1] ) ) {
				return $tag;
			}
			$tag = preg_replace( '/\ssrc="[^"]+"/', ' src="' . $leeg . '" data-m-src="' . $src[1] . '"', $tag, 1 );
			$tag = preg_replace( '/\ssrcset="([^"]+)"/', ' data-m-srcset="$1"', $tag, 1 );
			return $tag;
		}, $content );
		if ( null === $out ) {
			return $content;
		}
		if ( $n > $direct ) {
			$this->lui = true;
		}
		return $out;
	}

	private $lui = false;

	public function carrousel_lui_script(): void {
		if ( ! $this->lui ) {
			return;
		}
		echo "<script>(function(){var d=document;function zet(i){var s=i.getAttribute('data-m-srcset'),u=i.getAttribute('data-m-src');if(!u)return;i.removeAttribute('data-m-src');i.removeAttribute('data-m-srcset');if(s)i.srcset=s;i.src=u}"
			. "if(!('IntersectionObserver' in window)){d.querySelectorAll('img[data-m-src]').forEach(zet);return}"
			. "var io=new IntersectionObserver(function(l){l.forEach(function(e){if(e.isIntersecting){io.unobserve(e.target);zet(e.target)}})},{rootMargin:'300px 500px'});"
			. "var gezien=new WeakSet();function scan(){d.querySelectorAll('img[data-m-src]').forEach(function(i){if(!gezien.has(i)){gezien.add(i);io.observe(i)}})}"
			. "scan();addEventListener('load',function(){scan();setTimeout(scan,1500)});"
			. "if('MutationObserver' in window){var t;new MutationObserver(function(){clearTimeout(t);t=setTimeout(scan,200)}).observe(d.body,{childList:true,subtree:true})}})();</script>\n";
	}

	/** Eigen skiplink (WCAG 2.4.1): onzichtbaar tot hij met Tab focus krijgt. */
	public function skip_link(): void {
		echo '<a class="sc-skip" href="#content">Naar de inhoud</a>'
			. '<style>.sc-skip{position:fixed;left:16px;top:-80px;z-index:2147483000;padding:12px 18px;background:#111;color:#fff;font:600 15px/1.2 system-ui,sans-serif;text-decoration:none;transition:top .2s}.sc-skip:focus{top:16px;outline:2px solid #fff;outline-offset:2px;color:#fff}</style>';
	}

	/**
	 * Op de berichtenpagina mist Elementor soms settings.page; dat geeft een consolefout (scroll_snap).
	 */
	public function config_vangnet(): void {
		wp_add_inline_script( 'elementor-frontend', 'window.elementorFrontendConfig&&elementorFrontendConfig.settings&&!elementorFrontendConfig.settings.page&&(elementorFrontendConfig.settings.page={});', 'before' );
	}

	private $formulier = false;

	public function formulier_vlag( $content, $widget ) {
		if ( 'form' === $widget->get_name() ) {
			$this->formulier = true;
		}
		return $content;
	}

	/**
	 * Formulieren: velden direct controleren (e-mail, telefoon, verplicht) en per veld sc-ok / sc-fout zetten voor de vormgeving.
	 */
	public function formulier_script(): void {
		if ( ! $this->formulier ) {
			return;
		}
		echo '<script>' . <<<'JS'
(function(){var d=document;function hint(f){return((f.name||'')+' '+(f.id||'')+' '+(f.placeholder||'')).toLowerCase()}
function check(f){var v=(f.value||'').trim();if(f.tagName==='SELECT'){var o=f.options[0];var ph=o&&/^(kies|selecteer|maak|-)/i.test(o.text.trim());return ph?f.selectedIndex>0:v!==''}
if(!v){return null}var mail=/^[^\s@]+@[^\s@]+\.[a-z]{2,}$/i.test(v);var tel=/^[\d\s()+\-.]+$/.test(v)&&v.replace(/\D/g,'').length>=8;var h=hint(f);
if(f.type==='email'){return mail?true:'Vul een geldig e-mailadres in.'}if(f.type==='tel'){return tel?true:'Vul een geldig telefoonnummer in.'}
var m=/mail/.test(h),t=/tel|bel|mobiel|phone/.test(h);if(m&&t){return(mail||tel)?true:'Vul een geldig telefoonnummer of e-mailadres in.'}if(m){return mail?true:'Vul een geldig e-mailadres in.'}if(t){return tel?true:'Vul een geldig telefoonnummer in.'}
if(f.tagName==='TEXTAREA'){return v.length>=10?true:'Vertel iets meer (minimaal 10 tekens).'}return v.length>=2?true:'Vul dit veld in.'}
function zet(f,toon){var g=f.closest('.elementor-field-group');if(!g){return true}var r=check(f);var req=f.required||g.classList.contains('elementor-field-required');var fout=(r!==true&&r!==null&&r!==false)||(r===false&&req)||(r===null&&req);
g.classList.toggle('sc-ok',r===true);if(toon||r===true){g.classList.toggle('sc-fout',toon&&fout)}
f.setCustomValidity(typeof r==='string'?r:'');f.setAttribute('aria-invalid',g.classList.contains('sc-fout')?'true':'false');return!fout}
function velden(form){return[].slice.call(form.querySelectorAll('.elementor-field-group input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=file]),.elementor-field-group select,.elementor-field-group textarea'))}
d.addEventListener('input',function(e){if(e.target.closest&&e.target.closest('.elementor-form')){zet(e.target,false)}});
d.addEventListener('change',function(e){if(e.target.closest&&e.target.closest('.elementor-form')){zet(e.target,e.target.tagName==='SELECT')}});
d.addEventListener('focusout',function(e){if(e.target.closest&&e.target.closest('.elementor-form .elementor-field-group')&&e.target.value!==undefined){zet(e.target,true)}});
d.addEventListener('submit',function(e){var form=e.target;if(!form.classList||!form.classList.contains('elementor-form')){return}var eerste=null;velden(form).forEach(function(f){if(!zet(f,true)&&!eerste){eerste=f}});if(eerste){e.preventDefault();e.stopImmediatePropagation();eerste.focus();if(eerste.reportValidity){eerste.reportValidity()}}},true);
d.addEventListener('submit_success',function(e){[].slice.call(d.querySelectorAll('.elementor-form .sc-ok')).forEach(function(g){g.classList.remove('sc-ok')})});
})();
JS
		. '</script>';
	}

	private $main = false;

	public function main_open(): void {
		if ( $this->main ) {
			return;
		}
		$this->main = true;
		echo '<main id="content" class="site-main">';
	}

	public function main_close(): void {
		if ( ! $this->main ) {
			return;
		}
		$this->main = false;
		echo '</main>';
	}

	/**
	 * Links met alleen een icoon krijgen een naam voor schermlezers (WCAG 2.4.4 / 4.1.2).
	 */
	public function linknaam( $content, $widget ) {
		if ( is_admin() || ! in_array( $widget->get_name(), [ 'icon', 'icon-list', 'social-icons' ], true ) || false === strpos( $content, '<a' ) ) {
			return $content;
		}
		return preg_replace_callback( '/<a\b([^>]*)>(.*?)<\/a>/is', function ( $m ) {
			if ( false !== stripos( $m[1], 'aria-label' ) || '' !== trim( wp_strip_all_tags( $m[2] ) ) ) {
				return $m[0];
			}
			$href = preg_match( '/href=["\']([^"\']*)["\']/i', $m[1], $h ) ? html_entity_decode( $h[1] ) : '';
			$naam = self::naam_voor_link( $href );
			return '' === $naam ? $m[0] : '<a' . $m[1] . ' aria-label="' . esc_attr( $naam ) . '">' . $m[2] . '</a>';
		}, $content );
	}

	private static function naam_voor_link( string $href ): string {
		if ( '' === $href ) {
			return '';
		}
		if ( false !== strpos( $href, 'elementor-action' ) ) {
			return false !== strpos( $href, 'lightbox' ) ? 'Video afspelen' : '';
		}
		if ( 0 === strpos( $href, 'tel:' ) ) {
			return 'Bel ' . substr( $href, 4 );
		}
		if ( 0 === strpos( $href, 'mailto:' ) ) {
			return 'Mail ' . strtok( substr( $href, 7 ), '?' );
		}
		$host = strtolower( (string) wp_parse_url( $href, PHP_URL_HOST ) );
		$eigen = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( '' === $host || $host === $eigen ) {
			$pad = trim( (string) wp_parse_url( $href, PHP_URL_PATH ), '/' );
			if ( '' === $pad ) {
				return get_bloginfo( 'name' ) . ', naar de homepagina';
			}
			$id = url_to_postid( home_url( '/' . $pad . '/' ) );
			if ( $id ) {
				return get_the_title( $id );
			}
			return ucfirst( str_replace( '-', ' ', basename( $pad ) ) );
		}
		$bekend = [ 'instagram' => 'Instagram', 'facebook' => 'Facebook', 'linkedin' => 'LinkedIn', 'youtube' => 'YouTube', 'youtu.be' => 'YouTube', 'vimeo' => 'Vimeo', 'tiktok' => 'TikTok', 'pinterest' => 'Pinterest', 'x.com' => 'X', 'twitter' => 'X', 'wa.me' => 'WhatsApp', 'whatsapp' => 'WhatsApp', 'google' => 'Google', 'spotify' => 'Spotify', 'behance' => 'Behance' ];
		foreach ( $bekend as $k => $v ) {
			if ( false !== strpos( $host, $k ) ) {
				return get_bloginfo( 'name' ) . ' op ' . $v;
			}
		}
		return preg_replace( '/^www\./', '', $host );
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
			$this->preload_achtergrond();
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

	/**
	 * Overige pagina's: de achtergrondafbeelding van de eerste sectie direct laten ophalen (staat anders pas in de CSS, dus laat ontdekt: trage LCP).
	 * Per breekpunt als de sectie daar een eigen afbeelding heeft.
	 */
	private function preload_achtergrond(): void {
		if ( ! is_singular() || ! class_exists( '\\Elementor\\Plugin' ) ) {
			return;
		}
		$doc = \Elementor\Plugin::$instance->documents->get( get_queried_object_id() );
		if ( ! $doc || ! $doc->is_built_with_elementor() ) {
			return;
		}
		$data = $doc->get_elements_data();
		$s    = is_array( $data ) && isset( $data[0]['settings'] ) && is_array( $data[0]['settings'] ) ? $data[0]['settings'] : [];
		if ( 'classic' !== ( $s['background_background'] ?? '' ) ) {
			return;
		}
		$u    = static fn( string $k ): string => (string) ( $s[ $k ]['url'] ?? '' );
		$desk = $u( 'background_image' );
		if ( '' === $desk ) {
			return;
		}
		$tab = $u( 'background_image_tablet' );
		$mob = $u( 'background_image_mobile' );
		$tpl = '<link rel="preload" as="image" href="%s" fetchpriority="high"%s>' . "\n";
		printf( $tpl, esc_url( $desk ), $tab ? ' media="(min-width: 1025px)"' : ( $mob ? ' media="(min-width: 768px)"' : '' ) );
		if ( $tab ) {
			printf( $tpl, esc_url( $tab ), $mob ? ' media="(min-width: 768px) and (max-width: 1024px)"' : ' media="(max-width: 1024px)"' );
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
