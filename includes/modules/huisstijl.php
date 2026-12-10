<?php
/**
 * Module Huisstijl: leest de branding van de site uit de Elementor-kit en Algemeen, zodat inlogpagina,
 * mails, onderhoudspagina en beheeromgeving automatisch in de stijl van de klant staan.
 *
 * Bronnen (in volgorde): Elementor-kit (logo, globale kleuren, globale fonts, knopradius), Algemeen (bedrijfsnaam),
 * WordPress (custom_logo, sitenaam). Ontbreekt iets, dan valt alles terug op neutraal.
 *
 * Per site bij te sturen zonder code: een globale kleur in de kit met de naam "Login achtergrond".
 * De beheeromgeving staat voor iedereen in de huisstijl (menu in de primaire kleur, actief item in de secundaire,
 * hover in de accentkleur, letter uit de kit). Uitzetten per site: filter scrolla_beheer_huisstijl.
 */

defined( 'ABSPATH' ) || exit;

class Scrolla_Huisstijl {

	const NEUTRAAL = [
		'primair'    => '#1d1d1f',
		'secundair'  => '#50575e',
		'tekst'      => '#1d1d1f',
		'accent'     => '#2271b1',
		'achtergrond'=> '#f6f7f9',
	];

	private static ?array $cache = null;

	/** Alle huisstijlgegevens van deze site. */
	public static function get(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$kit   = self::kit();
		$kleur = self::NEUTRAAL;
		foreach ( (array) ( $kit['system_colors'] ?? [] ) as $c ) {
			$map = [ 'primary' => 'primair', 'secondary' => 'secundair', 'text' => 'tekst', 'accent' => 'accent' ];
			if ( isset( $map[ $c['_id'] ?? '' ] ) && self::is_kleur( $c['color'] ?? '' ) ) {
				$kleur[ $map[ $c['_id'] ] ] = $c['color'];
			}
		}
		$login_bg = '';
		foreach ( (array) ( $kit['custom_colors'] ?? [] ) as $c ) {
			if ( self::is_kleur( $c['color'] ?? '' ) && preg_match( '/login/i', (string) ( $c['title'] ?? '' ) ) ) {
				$login_bg = $c['color'];
			}
		}
		$kleur['achtergrond'] = $login_bg ?: self::mix( $kleur['primair'], '#ffffff', 0.94 );

		$font_kop  = '';
		$font_body = '';
		foreach ( (array) ( $kit['system_typography'] ?? [] ) as $t ) {
			$f = (string) ( $t['typography_font_family'] ?? '' );
			if ( 'primary' === ( $t['_id'] ?? '' ) ) {
				$font_kop = $f;
			} elseif ( 'text' === ( $t['_id'] ?? '' ) ) {
				$font_body = $f;
			}
		}

		$radius = $kit['button_border_radius'] ?? null;
		$radius = is_array( $radius ) && '' !== ( $radius['top'] ?? '' ) ? (float) $radius['top'] . ( $radius['unit'] ?? 'px' ) : '6px';

		$naam = class_exists( 'Scrolla_Algemeen' ) ? Scrolla_Algemeen::value( 'bedrijfsnaam' ) : '';

		self::$cache = [
			'naam'       => $naam ?: get_bloginfo( 'name' ),
			'logo'       => self::logo( $kit ),
			'kleur'      => $kleur,
			'op_primair' => self::contrast( $kleur['primair'] ),
			'font_kop'   => $font_kop,
			'font_body'  => $font_body ?: $font_kop,
			'radius'     => $radius,
		];
		return self::$cache;
	}

	/** CSS font-family met veilige terugval. */
	public static function font_stack( string $font ): string {
		$sys = 'system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif';
		return $font ? '"' . str_replace( '"', '', $font ) . '",' . $sys : $sys;
	}

	/** URL van het lokaal opgeslagen Google Font van Elementor, of leeg. */
	public static function font_css_url( string $font ): string {
		if ( ! $font ) {
			return '';
		}
		$up   = wp_get_upload_dir();
		$dir  = trailingslashit( $up['basedir'] ) . 'elementor/google-fonts/css/';
		$want = strtolower( preg_replace( '/[^a-z0-9]/i', '', $font ) );
		foreach ( (array) glob( $dir . '*.css' ) as $file ) {
			if ( strtolower( preg_replace( '/[^a-z0-9]/i', '', basename( $file, '.css' ) ) ) === $want ) {
				return trailingslashit( $up['baseurl'] ) . 'elementor/google-fonts/css/' . basename( $file ) . '?v=' . filemtime( $file );
			}
		}
		return '';
	}

	/** Instellingen van de actieve Elementor-kit. */
	private static function kit(): array {
		$id = (int) get_option( 'elementor_active_kit' );
		$s  = $id ? get_post_meta( $id, '_elementor_page_settings', true ) : [];
		return is_array( $s ) ? $s : [];
	}

	private static function logo( array $kit ): string {
		$id = (int) ( $kit['site_logo']['id'] ?? 0 );
		if ( ! $id ) {
			$id = (int) get_theme_mod( 'custom_logo' );
		}
		if ( ! $id ) {
			$url = (string) ( $kit['site_logo']['url'] ?? '' );
			return $url && ! str_contains( $url, 'placeholder' ) ? $url : '';
		}
		return (string) wp_get_attachment_image_url( $id, 'medium' );
	}

	private static function is_kleur( $c ): bool {
		return is_string( $c ) && (bool) preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $c );
	}

	private static function rgb( string $hex ): array {
		$h = ltrim( $hex, '#' );
		if ( 3 === strlen( $h ) ) {
			$h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
		}
		return [ hexdec( substr( $h, 0, 2 ) ), hexdec( substr( $h, 2, 2 ) ), hexdec( substr( $h, 4, 2 ) ) ];
	}

	/** Meng kleur a met b; $t = aandeel b (0-1). */
	public static function mix( string $a, string $b, float $t ): string {
		[ $r1, $g1, $b1 ] = self::rgb( $a );
		[ $r2, $g2, $b2 ] = self::rgb( $b );
		return sprintf( '#%02x%02x%02x', round( $r1 + ( $r2 - $r1 ) * $t ), round( $g1 + ( $g2 - $g1 ) * $t ), round( $b1 + ( $b2 - $b1 ) * $t ) );
	}

	/** Wit of bijna-zwart, afhankelijk van wat het best leesbaar is op deze kleur. */
	public static function contrast( string $hex ): string {
		$lum = function ( array $rgb ): float {
			$c = array_map( function ( $v ) {
				$v /= 255;
				return $v <= 0.03928 ? $v / 12.92 : ( ( $v + 0.055 ) / 1.055 ) ** 2.4;
			}, $rgb );
			return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
		};
		$l = $lum( self::rgb( $hex ) );
		return ( 1.05 / ( $l + 0.05 ) ) >= ( ( $l + 0.05 ) / 0.05 ) ? '#ffffff' : '#1d1d1f';
	}

	/** Contrastverhouding tussen twee kleuren (WCAG, 1 tot 21). */
	public static function ratio( string $a, string $b ): float {
		$lum = function ( string $hex ): float {
			$c = array_map( function ( $v ) {
				$v /= 255;
				return $v <= 0.03928 ? $v / 12.92 : ( ( $v + 0.055 ) / 1.055 ) ** 2.4;
			}, self::rgb( $hex ) );
			return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
		};
		$l1 = $lum( $a );
		$l2 = $lum( $b );
		return ( max( $l1, $l2 ) + 0.05 ) / ( min( $l1, $l2 ) + 0.05 );
	}

	/** De meest gedempte tint van $fg op $bg die nog aan het minimale contrast voldoet (WCAG AA = 4.5). */
	public static function leesbaar( string $fg, string $bg, float $min = 4.5, float $max_t = 0.45 ): string {
		for ( $t = $max_t; $t > 0; $t -= 0.05 ) {
			$k = self::mix( $fg, $bg, $t );
			if ( self::ratio( $k, $bg ) >= $min ) {
				return $k;
			}
		}
		return $fg;
	}

	public function __construct() {
		add_action( 'admin_enqueue_scripts', [ $this, 'beheer_font' ] );
		add_action( 'admin_head', [ $this, 'beheer_thema' ] );
		add_action( 'wp_head', [ $this, 'balk_thema' ], 99 );
	}

	/** Mag de beheeromgeving in de huisstijl? Uitzetten per site: add_filter( 'scrolla_beheer_huisstijl', '__return_false' ); */
	private static function aan(): bool {
		return (bool) apply_filters( 'scrolla_beheer_huisstijl', true );
	}

	/** Kleuren voor beheer, afgeleid van de kit. */
	public static function beheer_kleuren(): array {
		$h   = self::get();
		$k   = $h['kleur'];
		$p   = $k['primair'];
		$op  = $h['op_primair'];
		$wit = '#ffffff' === $op;
		// Tekst op het menu moet altijd leesbaar zijn (AA): kies zo nodig de andere tekstkleur.
		if ( self::ratio( $op, $p ) < 4.5 ) {
			$op  = self::contrast( $p );
			$wit = '#ffffff' === $op;
		}
		$sub = self::mix( $p, $wit ? '#000000' : '#ffffff', 0.18 );
		return [
			'menu'      => $p,
			'op_menu'   => $op,
			'menu_zacht'=> $op,
			'menu_icoon'=> self::leesbaar( $op, $p, 4.5, 0.3 ),
			'menu_accent' => min( self::ratio( $k['accent'], $p ), self::ratio( $k['accent'], $sub ) ) >= 4.5 ? $k['accent'] : $op,
			'gedempt'   => self::leesbaar( $k['tekst'], self::mix( $p, '#ffffff', 0.9 ), 4.6 ),
			'menu_hover'=> $wit ? 'rgba(255,255,255,.07)' : 'rgba(0,0,0,.06)',
			'sub'       => $sub,
			'actief'    => $k['secundair'],
			'op_actief' => self::contrast( $k['secundair'] ),
			'accent'    => $k['accent'],
			'tekst'     => $k['tekst'],
			'achter'    => self::mix( $p, '#ffffff', 0.96 ),
			'rand'      => self::mix( $k['tekst'], '#ffffff', 0.86 ),
			'veld'      => self::mix( $k['tekst'], '#ffffff', 0.75 ),
			'zacht'     => self::mix( $p, '#ffffff', 0.9 ),
			'radius'    => $h['radius'],
			'font'      => self::font_stack( $h['font_body'] ),
			'font_kop'  => self::font_stack( $h['font_kop'] ),
		];
	}

	public function beheer_font(): void {
		if ( ! self::aan() ) {
			return;
		}
		$h = self::get();
		foreach ( array_unique( array_filter( [ $h['font_body'], $h['font_kop'] ] ) ) as $i => $f ) {
			if ( $url = self::font_css_url( $f ) ) {
				wp_enqueue_style( 'scrolla-beheer-font-' . $i, $url, [], null );
			}
		}
	}

	/** Beheerbalk op de voorkant in dezelfde stijl. */
	public function balk_thema(): void {
		if ( ! self::aan() || ! is_admin_bar_showing() ) {
			return;
		}
		echo '<style id="scrolla-balk">' . self::css_balk( self::beheer_kleuren() ) . '</style>'; // phpcs:ignore
	}

	private static function css_balk( array $c ): string {
		return '#wpadminbar{background:' . $c['menu'] . '}'
			. '#wpadminbar .ab-item,#wpadminbar a.ab-item,#wpadminbar>#wp-toolbar span.ab-label,#wpadminbar>#wp-toolbar span.noticon{color:' . $c['menu_zacht'] . '}'
			. '#wpadminbar .ab-icon:before,#wpadminbar .ab-item:before,#wpadminbar .ab-item:after{color:' . $c['menu_icoon'] . '}'
			. '#wpadminbar .ab-top-menu>li.hover>.ab-item,#wpadminbar .ab-top-menu>li:hover>.ab-item,#wpadminbar .ab-top-menu>li>.ab-item:focus,#wpadminbar.nojq .quicklinks .ab-top-menu>li>.ab-item:focus{background:' . $c['menu_hover'] . ';color:' . $c['op_menu'] . '}'
			. '#wpadminbar .ab-top-menu>li:hover>.ab-item .ab-icon:before{color:' . $c['menu_accent'] . '}'
			. '#wpadminbar .menupop .ab-sub-wrapper,#wpadminbar .shortlink-input{background:' . $c['sub'] . '}'
			. '#wpadminbar .quicklinks .menupop ul li a,#wpadminbar .quicklinks .menupop ul li .ab-item{color:' . $c['menu_zacht'] . '}'
			. '#wpadminbar .quicklinks .menupop ul li a:hover,#wpadminbar .quicklinks .menupop ul li a:focus{color:' . $c['menu_accent'] . ';background:transparent}'
			. '#wpadminbar *,#wpadminbar *:before{font-family:' . $c['font'] . '}'
			. '#wpadminbar .ab-icon:before,#wpadminbar .ab-item:before{font-family:dashicons}'
			. '#wpadminbar *:focus:not(:focus-visible){outline:0!important;box-shadow:none!important}'
			. '#wpadminbar *:focus-visible{outline:2px solid ' . $c['op_menu'] . '!important;outline-offset:-2px;box-shadow:none!important}'
			. '#wpadminbar .quicklinks .menupop ul li a:hover,#wpadminbar .quicklinks .menupop ul li a:focus{text-decoration:underline}';
	}

	/** De hele beheeromgeving in de huisstijl: menu, balk, knoppen, velden, panelen. Geen focusranden. */
	public function beheer_thema(): void {
		if ( ! self::aan() ) {
			return;
		}
		$c = self::beheer_kleuren();
		$css = self::css_balk( $c ) . '
		body.wp-admin{background:' . $c['achter'] . ';color:' . $c['tekst'] . '}
		body.wp-admin,body.wp-admin #wpcontent,body.wp-admin .wrap,body.wp-admin #adminmenu,body.wp-admin .postbox,body.wp-admin input,body.wp-admin select,body.wp-admin textarea,body.wp-admin button,body.wp-admin .button{font-family:' . $c['font'] . '}
		body.wp-admin .wrap h1,body.wp-admin .wrap h2{color:' . $c['tekst'] . ';font-weight:600}
		body.wp-admin a{color:' . $c['tekst'] . '}body.wp-admin a:hover{color:' . $c['actief'] . '}
		body.wp-admin *:focus:not(:focus-visible){outline:0!important;box-shadow:none!important}
		body.wp-admin *:focus-visible{outline:2px solid ' . $c['tekst'] . '!important;outline-offset:2px;box-shadow:none!important}
		#adminmenu *:focus-visible{outline-color:' . $c['op_menu'] . '!important;outline-offset:-2px}
		#adminmenu .wp-submenu a:hover,#adminmenu .wp-submenu a:focus{text-decoration:underline}
		#adminmenu .wp-submenu li.current a{font-weight:600}
		#adminmenu .wp-submenu a,#adminmenu .wp-has-current-submenu .wp-submenu a,#adminmenu .wp-submenu li a:hover,#adminmenu .wp-submenu li.current a{color:' . $c['op_menu'] . '!important}
		#adminmenu li.sc-kop:after{color:' . $c['op_menu'] . '!important}
		body.wp-admin input:focus,body.wp-admin select:focus,body.wp-admin textarea:focus{border-color:' . $c['veld'] . '!important}
		#adminmenuback,#adminmenuwrap,#adminmenu{background:' . $c['menu'] . '}
		#adminmenu a{color:' . $c['menu_zacht'] . '}
		#adminmenu div.wp-menu-image:before{color:' . $c['menu_icoon'] . '}
		#adminmenu li.menu-top:hover,#adminmenu li.opensub>a.menu-top,#adminmenu li>a.menu-top:focus{background:' . $c['menu_hover'] . ';color:' . $c['op_menu'] . '}
		#adminmenu li.menu-top:hover div.wp-menu-image:before,#adminmenu li.opensub div.wp-menu-image:before{color:' . $c['menu_accent'] . '}
		#adminmenu li.wp-has-current-submenu a.wp-has-current-submenu,#adminmenu li.current a.menu-top,#adminmenu .wp-menu-arrow,#adminmenu .wp-menu-arrow div{background:' . $c['actief'] . ';color:' . $c['op_actief'] . '}
		#adminmenu li.wp-has-current-submenu div.wp-menu-image:before,#adminmenu li.current div.wp-menu-image:before,#adminmenu a.current:hover div.wp-menu-image:before{color:' . $c['op_actief'] . '}
		#adminmenu .wp-submenu,#adminmenu .wp-has-current-submenu .wp-submenu,#adminmenu .wp-has-current-submenu.opensub .wp-submenu,#adminmenu a.wp-has-current-submenu:focus+.wp-submenu,.folded #adminmenu .wp-has-current-submenu .wp-submenu,#adminmenu li.wp-has-current-submenu .wp-submenu .wp-submenu-head{background:' . $c['sub'] . '}
		#adminmenu .wp-submenu a{color:' . $c['menu_zacht'] . '}
		#adminmenu .wp-submenu a:hover,#adminmenu .wp-submenu a:focus,#adminmenu .wp-submenu li.current a,#adminmenu .wp-submenu li.current a:hover{color:' . $c['menu_accent'] . '}
		#adminmenu li.wp-has-submenu.wp-not-current-submenu:hover:after,#adminmenu li.wp-has-submenu.wp-not-current-submenu.opensub:hover:after{border-right-color:' . $c['sub'] . '}
		#adminmenu li.wp-has-current-submenu:after,#adminmenu li.current:after{border-right-color:' . $c['achter'] . '!important}
		#adminmenu .awaiting-mod,#adminmenu .update-plugins{background:' . $c['accent'] . ';color:' . self::contrast( $c['accent'] ) . '}
		#adminmenu li.sc-kop:after{color:' . $c['menu_icoon'] . '}
		#collapse-button{color:' . $c['menu_icoon'] . '}#collapse-button:hover{color:' . $c['menu_accent'] . '}
		.wp-core-ui .button,.wp-core-ui .button-secondary{border-radius:' . $c['radius'] . ';border-color:' . $c['menu'] . ';color:' . $c['tekst'] . ';background:#fff}
		.wp-core-ui .button:hover,.wp-core-ui .button-secondary:hover{border-color:' . $c['actief'] . ';color:' . $c['actief'] . ';background:#fff}
		.wp-core-ui .button-primary{border-radius:' . $c['radius'] . ';background:' . $c['menu'] . ';border-color:' . $c['menu'] . ';color:' . $c['op_menu'] . '}
		.wp-core-ui .button-primary:hover,.wp-core-ui .button-primary:focus{background:' . $c['actief'] . ';border-color:' . $c['actief'] . ';color:' . $c['op_actief'] . '}
		.wrap .page-title-action{border-radius:' . $c['radius'] . ';border-color:' . $c['menu'] . ';color:' . $c['tekst'] . ';background:#fff}
		.wrap .page-title-action:hover{border-color:' . $c['actief'] . ';background:' . $c['actief'] . ';color:' . $c['op_actief'] . '}
		body.wp-admin input[type=text],body.wp-admin input[type=email],body.wp-admin input[type=url],body.wp-admin input[type=tel],body.wp-admin input[type=search],body.wp-admin input[type=password],body.wp-admin input[type=number],body.wp-admin select,body.wp-admin textarea{border-radius:' . $c['radius'] . ';border-color:' . $c['veld'] . '}
		body.wp-admin input[type=radio]:checked::before{background:' . $c['menu'] . '}
		.postbox,.wp-list-table,.card,.stuffbox{border-color:' . $c['rand'] . ';box-shadow:none}
		.striped>tbody>:nth-child(odd){background:' . Scrolla_Huisstijl::mix( $c['achter'], '#ffffff', 0.5 ) . '}
		.subsubsub a.current{color:' . $c['tekst'] . ';font-weight:600}
		#wpfooter a{color:' . $c['actief'] . '}';
		echo '<style id="scrolla-beheer">' . preg_replace( '/\s+/', ' ', $css ) . '</style>'; // phpcs:ignore
	}
}

new Scrolla_Huisstijl();
