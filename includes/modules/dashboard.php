<?php
/**
 * Module Dashboard: een overzicht in de huisstijl bovenaan het dashboard, per site uniek in te delen.
 *
 * Core levert de bouwstenen en een standaardindeling:
 * - hero: groet, korte uitleg en knoppen;
 * - tegels: getallen met context (formulierberichten, berichttypes, pagina's);
 * - blokken: lijsten (laatste formulierberichten, laatst bewerkt);
 * - snel: snelkoppelingen naar wat deze gebruiker mag beheren;
 * - hulp: contactgegevens van Scrolla.
 *
 * Per site aanpassen in de siteplug-in met het filter scrolla_dashboard, bijvoorbeeld:
 *
 *   add_filter( 'scrolla_dashboard', function ( array $d ) {
 *       $d['hero']['tekst'] = 'Hier pas je de website aan: teksten, vacatures en contactgegevens.';
 *       $d['tegels'][]      = [ 'getal' => 12, 'label' => 'Vacatures online', 'sub' => '3 sluiten binnen 14 dagen', 'url' => admin_url( 'edit.php?post_type=vacature' ) ];
 *       return $d;
 *   } );
 *
 * Een heel eigen onderdeel onder de kop: add_action( 'scrolla_dashboard_boven', fn() => print '...' ).
 *
 * Hulpfuncties voor de siteplug-in: Scrolla_Dashboard::inzendingen(), ::recent(), ::telling().
 * Het oude welkomstblok vervalt; Scrolla-beheerders houden het Systeemoverzicht eronder.
 */

defined( 'ABSPATH' ) || exit;

class Scrolla_Dashboard {

	public function __construct() {
		add_action( 'admin_notices', [ $this, 'toon' ], 1 );
		add_action( 'admin_head-index.php', [ $this, 'css' ] );
	}

	/* ------------------------------------------------------------ gegevens */

	/** Formulierinzendingen van Elementor Pro: aantal laatste 30 dagen, ongelezen en de laatste rijen. Null als er geen tabel is. */
	public static function inzendingen( int $aantal = 5 ): ?array {
		global $wpdb;
		$tabel  = $wpdb->prefix . 'e_submissions';
		$waarde = $wpdb->prefix . 'e_submissions_values';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $tabel ) ) !== $tabel ) {
			return null;
		}
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$dertig = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tabel} WHERE status NOT LIKE '%trash%' AND created_at_gmt >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 DAY)" );
		$nieuw  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tabel} WHERE status NOT LIKE '%trash%' AND is_read = 0" );
		$rijen  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, form_name, created_at_gmt, is_read FROM {$tabel} WHERE status NOT LIKE '%%trash%%' ORDER BY created_at_gmt DESC LIMIT %d", $aantal ) );
		$items  = [];
		foreach ( $rijen as $r ) {
			$velden = (array) $wpdb->get_results( $wpdb->prepare( "SELECT `key`, `value` FROM {$waarde} WHERE submission_id = %d ORDER BY id ASC", $r->id ) );
			$naam   = '';
			$tekst  = '';
			foreach ( $velden as $v ) {
				$k = strtolower( (string) $v->key );
				$w = trim( wp_strip_all_tags( (string) $v->value ) );
				if ( '' === $w || 'attached' === $w ) {
					continue;
				}
				if ( ! $naam && preg_match( '/^(naam|name|voornaam|first_?name|bedrijf)/', $k ) ) {
					$naam = $w;
				} elseif ( ! is_email( $w ) && ! preg_match( '/^[\d\s+()-]+$/', $w ) && mb_strlen( $w ) > mb_strlen( $tekst ) ) {
					$tekst = $w;
				}
			}
			$items[] = [
				'titel' => $naam ?: ( $r->form_name ?: 'Formulier' ),
				'sub'   => $tekst ? wp_trim_words( $tekst, 12 ) : (string) $r->form_name,
				'tijd'  => date_i18n( 'j M', strtotime( $r->created_at_gmt . ' UTC' ) ),
				'url'   => class_exists( 'Scrolla_Inzendingen' ) ? Scrolla_Inzendingen::url() : admin_url( 'admin.php?page=e-form-submissions#/' . (int) $r->id ),
				'nieuw' => ! (int) $r->is_read,
			];
		}
		// phpcs:enable
		return [ 'dertig' => $dertig, 'nieuw' => $nieuw, 'items' => $items ];
	}

	/** Laatst bewerkte items van de opgegeven types die de gebruiker mag bewerken. */
	public static function recent( array $types = [], int $aantal = 5 ): array {
		if ( ! $types ) {
			$types = [ 'page' ];
			if ( class_exists( 'Scrolla_Types' ) ) {
				$types = array_merge( $types, array_keys( Scrolla_Types::config() ) );
			}
		}
		$posts = get_posts( [ 'post_type' => $types, 'post_status' => [ 'publish', 'draft', 'pending', 'future' ], 'posts_per_page' => $aantal * 2, 'orderby' => 'modified' ] );
		$items = [];
		foreach ( $posts as $p ) {
			if ( ! current_user_can( 'edit_post', $p->ID ) ) {
				continue;
			}
			$type    = get_post_type_object( $p->post_type );
			$items[] = [
				'titel' => get_the_title( $p ) ?: '(zonder titel)',
				'sub'   => ( $type ? $type->labels->singular_name : '' ) . ( 'publish' !== $p->post_status ? ' · ' . strtolower( (string) get_post_status_object( $p->post_status )->label ) : '' ),
				'tijd'  => human_time_diff( strtotime( $p->post_modified_gmt . ' UTC' ) ) . ' geleden',
				'url'   => (string) get_edit_post_link( $p->ID, 'raw' ),
				'thumb' => (string) get_the_post_thumbnail_url( $p, 'thumbnail' ),
				'icoon' => 'page' === $p->post_type ? 'dashicons-admin-page' : self::icoon( $p->post_type ),
			];
			if ( count( $items ) >= $aantal ) {
				break;
			}
		}
		return $items;
	}

	/** Aantal gepubliceerde en concepten van een type. */
	public static function telling( string $type ): array {
		$c = wp_count_posts( $type );
		return [ 'online' => (int) ( $c->publish ?? 0 ), 'concept' => (int) ( $c->draft ?? 0 ) ];
	}

	/** Dashicon van een berichttype (alleen dashicons-klassen, anders een standaardicoon). */
	private static function icoon( string $type ): string {
		$o = get_post_type_object( $type );
		$i = $o ? (string) $o->menu_icon : '';
		return 0 === strpos( $i, 'dashicons-' ) ? $i : 'dashicons-admin-post';
	}

	private static function in_menu( string $slug ): bool {
		return method_exists( 'Scrolla_Beheer', 'in_menu' ) ? Scrolla_Beheer::in_menu( $slug ) : true;
	}

	/* ------------------------------------------------------------ standaardindeling */

	public static function standaard(): array {
		$u     = wp_get_current_user();
		$naam  = $u->first_name ?: strtok( (string) $u->display_name, ' ' );
		$uur   = (int) current_time( 'G' );
		$groet = $uur < 12 ? 'Goedemorgen' : ( $uur < 18 ? 'Goedemiddag' : 'Goedenavond' );
		$types = class_exists( 'Scrolla_Types' ) ? Scrolla_Types::config() : [];
		$eigen = class_exists( 'Scrolla_Inzendingen' ) && Scrolla_Inzendingen::kan() && self::in_menu( 'admin.php?page=' . Scrolla_Inzendingen::SLUG );
		$inz_url = $eigen ? Scrolla_Inzendingen::url() : admin_url( 'admin.php?page=e-form-submissions' );
		$inz   = $eigen || self::in_menu( 'admin.php?page=e-form-submissions' ) ? self::inzendingen() : null;
		$mail  = class_exists( 'Scrolla_Algemeen' ) ? Scrolla_Algemeen::value( 'email' ) : '';

		$d = [
			'hero'    => [
				'label'   => class_exists( 'Scrolla_Huisstijl' ) ? Scrolla_Huisstijl::get()['naam'] : get_bloginfo( 'name' ),
				'titel'   => trim( $groet . ', ' . $naam, ', ' ),
				'tekst'   => 'Hier pas je de website aan: teksten, afbeeldingen, contactgegevens en het menu.',
				'knoppen' => [ [ 'tekst' => 'Bekijk website', 'url' => home_url( '/' ), 'extern' => true ] ],
			],
			'status'  => [
				[ 'label' => 'Website', 'waarde' => (string) wp_parse_url( home_url(), PHP_URL_HOST ), 'ok' => true ],
				[ 'label' => 'Vindbaar in Google', 'waarde' => get_option( 'blog_public' ) ? 'Ja' : 'Nee, staat uit', 'ok' => (bool) get_option( 'blog_public' ) ],
				[ 'label' => 'Onderhoudspagina', 'waarde' => get_option( 'scrolla_onderhoud' ) ? 'Aan, bezoekers zien de site niet' : 'Uit', 'ok' => ! get_option( 'scrolla_onderhoud' ) ],
			],
			'tegels'  => [],
			'blokken' => [],
			'snel'    => [],
			'hulp'    => true,
		];
		if ( self::in_menu( 'admin.php?page=scrolla-algemeen' ) ) {
			$d['hero']['knoppen'][] = [ 'tekst' => 'Contactgegevens wijzigen', 'url' => admin_url( 'admin.php?page=scrolla-algemeen' ) ];
		}

		if ( null !== $inz ) {
			$d['tegels'][] = [
				'getal' => $inz['dertig'],
				'label' => 'Berichten via formulieren',
				'sub'   => $inz['nieuw'] ? $inz['nieuw'] . ' ongelezen' : 'In de laatste 30 dagen',
				'url'   => $inz_url,
				'icoon' => 'dashicons-email-alt',
				'accent' => (bool) $inz['nieuw'],
			];
			$d['blokken'][] = [
				'titel' => 'Laatste berichten',
				'items' => $inz['items'],
				'leeg'  => 'Nog geen berichten.' . ( $mail ? ' Nieuwe berichten komen ook binnen op ' . $mail . '.' : '' ),
				'meer'  => $inz['items'] ? [ 'tekst' => 'Alle berichten', 'url' => $inz_url ] : null,
			];
		}
		foreach ( $types as $pt => $t ) {
			if ( ! self::in_menu( 'edit.php?post_type=' . $pt ) ) {
				continue;
			}
			$n             = self::telling( $pt );
			$d['tegels'][] = [
				'getal' => $n['online'],
				'label' => ( $t['meervoud'] ?? $pt ) . ' online',
				'sub'   => $n['concept'] ? $n['concept'] . ' in concept' : 'Bekijken en bewerken',
				'url'   => admin_url( 'edit.php?post_type=' . $pt ),
				'icoon' => self::icoon( $pt ),
			];
		}
		if ( class_exists( 'WooCommerce' ) && self::in_menu( 'admin.php?page=wc-orders' ) ) {
			$d['tegels'][] = [ 'getal' => count( wc_get_orders( [ 'status' => [ 'processing' ], 'limit' => -1, 'return' => 'ids' ] ) ), 'label' => 'Bestellingen te verwerken', 'sub' => 'Status "In behandeling"', 'url' => admin_url( 'admin.php?page=wc-orders&status=wc-processing' ) ];
		}
		$pag           = self::telling( 'page' );
		$d['tegels'][] = [ 'getal' => $pag['online'], 'label' => 'Pagina\'s online', 'sub' => $pag['concept'] ? $pag['concept'] . ' in concept' : 'Teksten en afbeeldingen', 'url' => admin_url( 'edit.php?post_type=page' ), 'icoon' => 'dashicons-admin-page' ];

		$d['blokken'][] = [ 'titel' => 'Laatst bewerkt', 'items' => self::recent(), 'leeg' => 'Nog niets bewerkt.' ];

		$snel = [];
		foreach ( $types as $pt => $t ) {
			$snel[] = [ 'tekst' => $t['meervoud'] ?? $pt, 'url' => 'edit.php?post_type=' . $pt, 'nieuw' => 'post-new.php?post_type=' . $pt ];
		}
		if ( class_exists( 'WooCommerce' ) ) {
			$snel[] = [ 'tekst' => 'Producten', 'url' => 'edit.php?post_type=product' ];
		}
		$snel = array_merge( $snel, [
			[ 'tekst' => 'Pagina\'s', 'url' => 'edit.php?post_type=page', 'nieuw' => 'post-new.php?post_type=page' ],
			[ 'tekst' => 'Berichten', 'url' => 'edit.php', 'nieuw' => 'post-new.php' ],
			[ 'tekst' => 'Algemeen (adres, telefoon, mail)', 'url' => 'admin.php?page=scrolla-algemeen' ],
			[ 'tekst' => 'Media', 'url' => 'upload.php' ],
			[ 'tekst' => 'Menu', 'url' => 'nav-menus.php' ],
		] );
		foreach ( $snel as $s ) {
			if ( self::in_menu( $s['url'] ) ) {
				$d['snel'][] = [ 'tekst' => $s['tekst'], 'url' => admin_url( $s['url'] ), 'nieuw' => ! empty( $s['nieuw'] ) ? admin_url( $s['nieuw'] ) : '' ];
			}
		}
		return $d;
	}

	/* ------------------------------------------------------------ weergave */

	public function toon(): void {
		$s = get_current_screen();
		if ( ! $s || 'dashboard' !== $s->id || ! apply_filters( 'scrolla_dashboard_aan', ! scrolla_eigen_beheer() ) ) {
			return;
		}
		$d = (array) apply_filters( 'scrolla_dashboard', self::standaard() );
		$h = (array) ( $d['hero'] ?? [] );
		echo '<div class="sc-dash sc-keep">';

		echo '<section class="sc-dash__hero"><div class="sc-dash__intro">';
		if ( ! empty( $h['label'] ) ) {
			echo '<p class="sc-dash__label">' . esc_html( $h['label'] ) . '</p>';
		}
		echo '<h1 class="sc-dash__titel">' . esc_html( (string) ( $h['titel'] ?? '' ) ) . '</h1>';
		if ( ! empty( $h['tekst'] ) ) {
			echo '<p class="sc-dash__tekst">' . esc_html( $h['tekst'] ) . '</p>';
		}
		if ( ! empty( $h['knoppen'] ) ) {
			echo '<div class="sc-dash__knoppen">';
			foreach ( (array) $h['knoppen'] as $i => $k ) {
				printf( '<a class="sc-dash__knop%s" href="%s"%s>%s</a>', 0 === $i ? ' sc-dash__knop--licht' : '', esc_url( $k['url'] ), ! empty( $k['extern'] ) ? ' target="_blank" rel="noopener"' : '', esc_html( $k['tekst'] ) );
			}
			echo '</div>';
		}
		echo '</div>';
		if ( ! empty( $d['status'] ) ) {
			echo '<dl class="sc-dash__status">';
			foreach ( (array) $d['status'] as $st ) {
				printf( '<div class="%s"><dt>%s</dt><dd>%s</dd></div>', empty( $st['ok'] ) ? 'is-let-op' : 'is-ok', esc_html( (string) ( $st['label'] ?? '' ) ), esc_html( (string) ( $st['waarde'] ?? '' ) ) );
			}
			echo '</dl>';
		}
		echo '</section>';

		/** Plek direct onder de kop voor een plug-in met iets dat de klant elke dag gebruikt (agenda, reserveringen, bestellingen). */
		do_action( 'scrolla_dashboard_boven', $d );

		if ( ! empty( $d['tegels'] ) ) {
			echo '<div class="sc-dash__tegels">';
			foreach ( (array) $d['tegels'] as $t ) {
				printf(
					'<a class="sc-dash__tegel%s" href="%s"><span class="sc-dash__icoon dashicons %s" aria-hidden="true"></span><span class="sc-dash__getal">%s</span><span class="sc-dash__naam">%s</span><span class="sc-dash__sub">%s</span><span class="sc-dash__pijl" aria-hidden="true">&rarr;</span></a>',
					! empty( $t['accent'] ) ? ' is-accent' : '',
					esc_url( $t['url'] ?? '#' ),
					esc_attr( (string) ( $t['icoon'] ?? 'dashicons-admin-post' ) ),
					esc_html( (string) ( $t['getal'] ?? '' ) ),
					esc_html( (string) ( $t['label'] ?? '' ) ),
					esc_html( (string) ( $t['sub'] ?? '' ) )
				);
			}
			echo '</div>';
		}

		echo '<div class="sc-dash__kolommen">';
		foreach ( (array) ( $d['blokken'] ?? [] ) as $b ) {
			echo '<section class="sc-dash__blok"><h2 class="sc-dash__kop">' . esc_html( (string) ( $b['titel'] ?? '' ) ) . '</h2>';
			if ( empty( $b['items'] ) ) {
				echo '<p class="sc-dash__leeg">' . esc_html( (string) ( $b['leeg'] ?? '' ) ) . '</p>';
			} else {
				echo '<ul class="sc-dash__lijst">';
				foreach ( (array) $b['items'] as $it ) {
					printf(
						'<li>%s<a href="%s"><span class="sc-dash__regel"><strong>%s</strong>%s</span><span class="sc-dash__fragment">%s</span></a><time>%s</time></li>',
						! empty( $it['thumb'] ) ? '<img class="sc-dash__thumb" src="' . esc_url( $it['thumb'] ) . '" alt="" loading="lazy" width="44" height="44">' : ( array_key_exists( 'thumb', $it ) ? '<span class="sc-dash__thumb dashicons ' . esc_attr( (string) ( $it['icoon'] ?? 'dashicons-admin-page' ) ) . '" aria-hidden="true"></span>' : '' ),
						esc_url( $it['url'] ?? '#' ),
						esc_html( (string) ( $it['titel'] ?? '' ) ),
						! empty( $it['nieuw'] ) ? '<span class="sc-dash__nieuw">Nieuw</span>' : '',
						esc_html( (string) ( $it['sub'] ?? '' ) ),
						esc_html( (string) ( $it['tijd'] ?? '' ) )
					);
				}
				echo '</ul>';
				if ( ! empty( $b['meer'] ) ) {
					printf( '<a class="sc-dash__meer" href="%s">%s</a>', esc_url( $b['meer']['url'] ), esc_html( $b['meer']['tekst'] ) );
				}
			}
			echo '</section>';
		}
		if ( ! empty( $d['snel'] ) || ! empty( $d['hulp'] ) ) {
			echo '<section class="sc-dash__blok sc-dash__blok--smal">';
			if ( ! empty( $d['snel'] ) ) {
				echo '<h2 class="sc-dash__kop">Snel naar</h2><ul class="sc-dash__snel">';
				foreach ( (array) $d['snel'] as $s ) {
					printf( '<li><a href="%s">%s</a>%s</li>', esc_url( $s['url'] ), esc_html( $s['tekst'] ), ! empty( $s['nieuw'] ) ? '<a class="sc-dash__plus" href="' . esc_url( $s['nieuw'] ) . '" aria-label="' . esc_attr( 'Nieuw toevoegen bij ' . $s['tekst'] ) . '">+ Nieuw</a>' : '' );
				}
				echo '</ul>';
			}
			if ( ! empty( $d['hulp'] ) ) {
				echo '<div class="sc-dash__hulp"><strong>Hulp nodig?</strong><span>Mail <a href="mailto:support@scrolla.nl">support@scrolla.nl</a> of bel <a href="tel:+31850160806">085 016 08 06</a>.</span></div>';
			}
			echo '</section>';
		}
		echo '</div></div>';
	}

	public function css(): void {
		if ( ! apply_filters( 'scrolla_dashboard_aan', ! scrolla_eigen_beheer() ) ) {
			return;
		}
		$c = class_exists( 'Scrolla_Huisstijl' ) && method_exists( 'Scrolla_Huisstijl', 'beheer_kleuren' ) ? Scrolla_Huisstijl::beheer_kleuren() : [
			'menu' => '#1d2327', 'op_menu' => '#ffffff', 'actief' => '#2271b1', 'op_actief' => '#ffffff', 'accent' => '#72aee6', 'tekst' => '#1d2327',
			'achter' => '#f0f0f1', 'rand' => '#dcdcde', 'zacht' => '#f6f7f7', 'radius' => '6px', 'vlak' => '6px', 'veld_r' => '4px', 'font' => 'system-ui,sans-serif', 'font_kop' => 'system-ui,sans-serif',
		];
		$gedempt = $c['gedempt'] ?? Scrolla_Huisstijl::leesbaar( $c['tekst'], '#f2f2f2', 4.6 );
		$lijn    = Scrolla_Huisstijl::mix( $c['tekst'], '#ffffff', 0.92 );
		$hero_s  = $c['op_menu'];
		$css     = '
		.index-php .wrap>h1,.index-php #screen-options-link-wrap,.index-php #scrolla_welkom{display:none!important}
		.index-php #dashboard-widgets .postbox-container:has(.meta-box-sortables:empty){display:none}
		.index-php #dashboard-widgets .postbox-container:has(.postbox){width:50%}
		.index-php #dashboard-widgets .empty-container{display:none!important}
		.index-php .e-notice{display:none!important}
		.sc-dash{margin:12px 20px 24px 0;font-family:' . $c['font'] . '}
		.sc-dash *{box-sizing:border-box}
		.sc-dash a,.sc-dash a:hover{text-decoration:none}
		.sc-dash p{padding:0}
		.sc-dash__hero{display:grid;grid-template-columns:minmax(0,1fr) minmax(260px,360px);gap:32px 48px;align-items:end;background:' . $c['menu'] . ';color:' . $c['op_menu'] . ';padding:40px 44px 44px;border-radius:' . $c['vlak'] . '}
		.sc-dash__status{margin:0;display:flex;flex-direction:column}
		.sc-dash__status div{display:flex;justify-content:space-between;gap:16px;padding:11px 0;border-top:1px solid ' . ( '#ffffff' === $c['op_menu'] ? 'rgba(255,255,255,.18)' : 'rgba(29,29,31,.16)' ) . ';font-size:13px;line-height:1.4}
		.sc-dash__status div:last-child{border-bottom:1px solid ' . ( '#ffffff' === $c['op_menu'] ? 'rgba(255,255,255,.18)' : 'rgba(29,29,31,.16)' ) . '}
		.sc-dash__status dt{color:' . $hero_s . '}
		.sc-dash__status dd{margin:0;font-weight:600;text-align:right;display:flex;align-items:center;gap:8px}
		.sc-dash__status .is-let-op dd{padding:2px 8px;background:' . $c['op_menu'] . ';color:' . $c['menu'] . ';border-radius:' . $c['veld_r'] . '}
		.sc-dash__status .is-let-op dd::before{content:"!";font-weight:700}
		@media (max-width:1100px){.sc-dash__hero{grid-template-columns:1fr}}
		.sc-dash .sc-dash__label{display:inline-block;margin:0 0 14px;padding:5px 10px;background:' . $c['actief'] . ';color:' . $c['op_actief'] . '!important;font-size:11px;font-weight:600;letter-spacing:.08em;text-transform:uppercase;line-height:1.2;border-radius:' . $c['veld_r'] . '}
		.sc-dash .sc-dash__titel{margin:0 0 10px;padding:0;color:' . $c['op_menu'] . '!important;font-family:' . $c['font_kop'] . ';font-size:32px;line-height:1.15;font-weight:600}
		.sc-dash .sc-dash__tekst{margin:0 0 24px;max-width:560px;color:' . $hero_s . '!important;font-size:15px;line-height:1.55}
		.sc-dash__knoppen{display:flex;flex-wrap:wrap;gap:12px}
		.sc-dash .sc-dash__knop{display:inline-flex;align-items:center;min-height:44px;padding:0 20px;background:' . $c['actief'] . ';color:' . $c['op_actief'] . '!important;font-size:14px;font-weight:600;border-radius:' . $c['radius'] . ';transition:background .2s ease,color .2s ease}
		.sc-dash .sc-dash__knop:hover{background:' . $c['accent'] . ';color:' . Scrolla_Huisstijl::contrast( $c['accent'] ) . '!important}
		.sc-dash .sc-dash__knop--licht{background:#fff;color:' . $c['tekst'] . '!important}
		.sc-dash__tegels{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:16px;margin:16px 0}
		.sc-dash .sc-dash__tegel{position:relative}
		.sc-dash__icoon{position:absolute;top:20px;right:20px;width:20px;height:20px;font-size:20px;color:' . $gedempt . ';transition:opacity .2s ease}
		.sc-dash__pijl{position:absolute;top:18px;right:20px;font-size:18px;line-height:1;opacity:0;transform:translateX(-6px);transition:opacity .2s ease,transform .3s ease}
		.sc-dash__tegel:hover .sc-dash__icoon,.sc-dash__tegel:focus-visible .sc-dash__icoon{opacity:0}
		.sc-dash__tegel:hover .sc-dash__pijl,.sc-dash__tegel:focus-visible .sc-dash__pijl{opacity:1;transform:none}
		.sc-dash .sc-dash__tegel.is-accent{border-color:' . $c['actief'] . ';box-shadow:inset 0 3px 0 ' . $c['actief'] . '}
		.sc-dash .sc-dash__tegel{display:flex;flex-direction:column;gap:4px;padding:22px 24px;background:#fff;border:1px solid ' . $c['rand'] . ';border-radius:' . $c['vlak'] . ';color:' . $c['tekst'] . '!important;transition:background .2s ease,border-color .2s ease}
		.sc-dash .sc-dash__tegel:hover{background:' . $c['zacht'] . ';border-color:' . $c['zacht'] . '}
		.sc-dash__getal{font-family:' . $c['font_kop'] . ';font-size:34px;line-height:1;font-weight:600}
		.sc-dash__naam{margin-top:6px;font-size:15px;font-weight:600}
		.sc-dash__sub{font-size:13px;color:' . $gedempt . '}
		.sc-dash__kolommen{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:16px;align-items:start}
		.sc-dash__blok{display:flex;flex-direction:column}
		.sc-dash__blok .sc-dash__hulp{margin-top:auto}
		.sc-dash__lijst li{align-items:center!important}
		.sc-dash__lijst li>a{flex:1}
		.sc-dash__thumb{flex:none;width:44px;height:44px;object-fit:cover;background:' . $c['zacht'] . ';border-radius:' . $c['veld_r'] . '}
		span.sc-dash__thumb{display:flex;align-items:center;justify-content:center;font-size:20px;color:' . $gedempt . '}
		.sc-dash a:focus-visible{outline:2px solid ' . $c['tekst'] . ';outline-offset:2px}
		.sc-dash__hero a:focus-visible{outline-color:' . $c['op_menu'] . '}
		.sc-dash__lijst a:hover strong,.sc-dash__snel a:hover{text-decoration:underline;text-underline-offset:3px}
		.sc-dash__snel li{display:flex;align-items:center;justify-content:space-between;gap:12px}
		.sc-dash__snel li>a:first-child{flex:1}
		.sc-dash .sc-dash__plus{flex:none;padding:4px 10px;font-size:12px;font-weight:600;color:' . $c['tekst'] . ';border:1px solid ' . $c['rand'] . ';border-radius:' . $c['veld_r'] . ';transition:background .2s ease,color .2s ease}
		.sc-dash .sc-dash__plus:hover{background:' . $c['actief'] . ';border-color:' . $c['actief'] . ';color:' . $c['op_actief'] . '}
		.sc-dash .sc-dash__leeg{padding:18px;background:' . $c['zacht'] . ';border-radius:' . $c['vlak'] . ';line-height:1.55}
		.sc-dash__blok{background:#fff;border:1px solid ' . $c['rand'] . ';border-radius:' . $c['vlak'] . ';padding:24px}
		.sc-dash .sc-dash__kop{margin:0 0 14px;padding:0;font-size:13px;font-weight:600;letter-spacing:.06em;text-transform:uppercase;color:' . $gedempt . '}
		.sc-dash__lijst,.sc-dash__snel{margin:0;padding:0;list-style:none}
		.sc-dash__lijst li{display:flex;justify-content:space-between;gap:12px;align-items:flex-start;margin:0;padding:12px 0;border-top:1px solid ' . $lijn . '}
		.sc-dash__lijst li:first-child{border-top:0;padding-top:0}
		.sc-dash__lijst a{display:flex;flex-direction:column;gap:2px;min-width:0;color:' . $c['tekst'] . '}
		.sc-dash__lijst strong{font-size:14px;font-weight:600}
		
		.sc-dash__fragment{font-size:13px;color:' . $gedempt . ';overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
		.sc-dash__lijst time{flex:none;font-size:12px;color:' . $gedempt . ';white-space:nowrap}
		.sc-dash__regel{display:flex;align-items:center;gap:8px;min-width:0}
		.sc-dash__nieuw{flex:none;padding:2px 6px;background:' . $c['accent'] . ';color:' . Scrolla_Huisstijl::contrast( $c['accent'] ) . ';font-size:11px;font-weight:600;border-radius:' . $c['veld_r'] . '}
		.sc-dash .sc-dash__leeg{margin:0;font-size:14px;color:' . $gedempt . '}
		.sc-dash .sc-dash__meer{display:inline-block;margin-top:14px;font-size:13px;font-weight:600;text-decoration:underline;text-underline-offset:3px}
		.sc-dash__snel{margin:0 0 20px}
		.sc-dash__snel li{margin:0;border-top:1px solid ' . $lijn . '}.sc-dash__snel li:first-child{border-top:0}
		.sc-dash__snel a{display:block;padding:10px 0;font-size:14px;color:' . $c['tekst'] . '}
		.sc-dash__hulp{display:flex;flex-direction:column;gap:4px;padding:16px;background:' . $c['achter'] . ';font-size:13px;line-height:1.5;border-radius:' . $c['vlak'] . '}
		.sc-dash .sc-dash__hulp a{text-decoration:underline;text-underline-offset:2px}
		@media (max-width:782px){.sc-dash{margin-right:10px}.sc-dash__hero{padding:28px 24px 30px}.sc-dash .sc-dash__titel{font-size:26px}.index-php #dashboard-widgets .postbox-container:has(.postbox){width:100%}}';
		echo '<style id="scrolla-dashboard">' . preg_replace( '/\s+/', ' ', $css ) . '</style>'; // phpcs:ignore
	}
}

new Scrolla_Dashboard();
