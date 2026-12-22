<?php
/**
 * Module Inzendingen: berichten van Elementor-formulieren voor de klant.
 *
 * Elementor toont inzendingen alleen aan beheerders (manage_options). Deze pagina laat ze ook zien aan de klantrol en
 * redacteuren: filter per formulier, details openklappen, mailen of bellen, gelezen markeren en verwijderen (prullenbak van Elementor).
 * Uitzetten per site: add_filter( 'scrolla_inzendingen_aan', '__return_false' ).
 */

defined( 'ABSPATH' ) || exit;

class Scrolla_Inzendingen {

	const SLUG = 'scrolla-inzendingen';
	const CAP  = 'edit_others_pages';
	const PER  = 25;

	public function __construct() {
		add_action( 'admin_menu', [ $this, 'menu' ], 20 );
		add_action( 'admin_post_scrolla_inzending', [ $this, 'actie' ] );
		add_filter( 'scrolla_menu_website', fn( $m ) => array_merge( [ self::SLUG ], (array) $m ) );
	}

	public static function url( array $args = [] ): string {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::SLUG ) );
	}

	/** Bestaat de tabel van Elementor Pro? */
	public static function kan(): bool {
		global $wpdb;
		static $kan = null;
		if ( null === $kan ) {
			$t   = $wpdb->prefix . 'e_submissions';
			$kan = apply_filters( 'scrolla_inzendingen_aan', ! scrolla_eigen_beheer() ) && $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $t ) ) ) === $t;
		}
		return $kan;
	}

	public function menu(): void {
		if ( ! self::kan() ) {
			return;
		}
		global $wpdb;
		$n = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}e_submissions WHERE status NOT LIKE '%trash%' AND is_read = 0" ); // phpcs:ignore
		add_menu_page( 'Inzendingen', 'Inzendingen' . ( $n ? ' <span class="awaiting-mod">' . $n . '</span>' : '' ), self::CAP, self::SLUG, [ $this, 'pagina' ], 'dashicons-email-alt', 26 );
	}

	/** Leesbare naam van een veld-id. */
	private static function label( string $k ): string {
		$vast = [ 'e_mailadres' => 'E-mailadres', 'email' => 'E-mailadres', 'e_mail' => 'E-mailadres', 'telefoonnummer' => 'Telefoon', 'cv' => 'Cv' ];
		return $vast[ strtolower( $k ) ] ?? ucfirst( str_replace( [ '_', '-' ], ' ', $k ) );
	}

	private static function waarde( string $v ): string {
		$v = trim( $v );
		if ( 'attached' === $v ) {
			return 'Meegestuurd als bijlage bij de mail'; // Elementor bewaart het bestand dan niet op de site
		}
		if ( is_email( $v ) ) {
			return '<a href="mailto:' . esc_attr( $v ) . '">' . esc_html( $v ) . '</a>';
		}
		if ( preg_match( '/^[\d\s+()-]{9,20}$/', $v ) ) {
			return '<a href="tel:' . esc_attr( preg_replace( '/[^\d+]/', '', $v ) ) . '">' . esc_html( $v ) . '</a>';
		}
		if ( preg_match( '#^https?://\S+$#', $v ) ) {
			return '<a href="' . esc_url( $v ) . '" target="_blank" rel="noopener">' . esc_html( rawurldecode( basename( (string) wp_parse_url( $v, PHP_URL_PATH ) ) ) ?: $v ) . '</a>';
		}
		return nl2br( esc_html( $v ) );
	}

	public function actie(): void {
		global $wpdb;
		$id  = absint( $_POST['id'] ?? 0 );
		$doe = sanitize_key( $_POST['doe'] ?? '' );
		check_admin_referer( 'scrolla_inzending_' . $id );
		if ( ! current_user_can( self::CAP ) || ! self::kan() ) {
			wp_die( 'Geen toegang.', '', [ 'response' => 403 ] );
		}
		$t = $wpdb->prefix . 'e_submissions';
		if ( 'gelezen' === $doe || 'ongelezen' === $doe ) {
			$wpdb->update( $t, [ 'is_read' => 'gelezen' === $doe ? 1 : 0 ], [ 'id' => $id ] );
		} elseif ( 'weg' === $doe ) {
			$wpdb->update( $t, [ 'status' => 'trash' ], [ 'id' => $id ] );
		} elseif ( 'terug' === $doe ) {
			$wpdb->update( $t, [ 'status' => 'new' ], [ 'id' => $id ] );
		}
		wp_safe_redirect( self::url( array_filter( [ 'formulier' => rawurlencode( sanitize_text_field( wp_unslash( $_POST['formulier'] ?? '' ) ) ), 'weg' => 'weg' === $doe ? $id : 0 ] ) ) );
		exit;
	}

	private static function knop( int $id, string $doe, string $tekst, string $form ): string {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'scrolla_inzending_' . $id, '_wpnonce', true, false )
			. '<input type="hidden" name="action" value="scrolla_inzending"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="doe" value="' . esc_attr( $doe ) . '"><input type="hidden" name="formulier" value="' . esc_attr( $form ) . '"><button class="button">' . esc_html( $tekst ) . '</button></form>';
	}

	public function pagina(): void {
		global $wpdb;
		$t    = $wpdb->prefix . 'e_submissions';
		$form = sanitize_text_field( wp_unslash( $_GET['formulier'] ?? '' ) ); // phpcs:ignore
		$pag  = max( 1, absint( $_GET['paged'] ?? 1 ) ); // phpcs:ignore
		$weg  = absint( $_GET['weg'] ?? 0 ); // phpcs:ignore
		// phpcs:disable WordPress.DB.PreparedSQL
		$forms = (array) $wpdb->get_results( "SELECT form_name naam, COUNT(*) n FROM $t WHERE status NOT LIKE '%trash%' GROUP BY form_name ORDER BY n DESC" );
		$waar  = "status NOT LIKE '%%trash%%'" . ( $form ? ' AND form_name = %s' : '' );
		$args  = $form ? [ $form ] : [];
		$tot   = array_sum( array_map( fn( $f ) => ! $form || $f->naam === $form ? (int) $f->n : 0, $forms ) );
		$rijen = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, form_name, referer_title, created_at_gmt, is_read FROM $t WHERE $waar ORDER BY created_at_gmt DESC LIMIT %d OFFSET %d", array_merge( $args, [ self::PER, ( $pag - 1 ) * self::PER ] ) ) );
		$velden = [];
		if ( $rijen ) {
			$ids = implode( ',', array_map( fn( $r ) => (int) $r->id, $rijen ) );
			foreach ( (array) $wpdb->get_results( "SELECT submission_id, `key` k, `value` v FROM {$wpdb->prefix}e_submissions_values WHERE submission_id IN ($ids) ORDER BY id" ) as $v ) {
				if ( '' !== trim( (string) $v->v ) ) {
					$velden[ $v->submission_id ][ $v->k ] = (string) $v->v;
				}
			}
		}
		// phpcs:enable
		$this->css();
		echo '<div class="wrap sc-inz"><h1>Inzendingen</h1><p class="sc-inz__uitleg">Berichten die via de formulieren op de website zijn verstuurd. Ze komen ook per mail binnen.</p>';
		if ( $weg ) {
			echo '<div class="notice notice-success"><p>De inzending is verwijderd. ' . self::knop( $weg, 'terug', 'Ongedaan maken', $form ) . '</p></div>'; // phpcs:ignore
		}
		if ( count( $forms ) > 1 ) {
			echo '<nav class="sc-inz__filter" aria-label="Formulier">';
			printf( '<a href="%s"%s>Alles</a>', esc_url( self::url() ), $form ? '' : ' aria-current="page"' );
			foreach ( $forms as $f ) {
				printf( '<a href="%s"%s>%s <span>%d</span></a>', esc_url( self::url( [ 'formulier' => rawurlencode( $f->naam ) ] ) ), $form === $f->naam ? ' aria-current="page"' : '', esc_html( $f->naam ?: 'Formulier' ), (int) $f->n );
			}
			echo '</nav>';
		}
		if ( ! $rijen ) {
			echo '<p class="sc-inz__leeg">Nog geen inzendingen.</p>';
		}
		foreach ( $rijen as $r ) {
			$v    = $velden[ $r->id ] ?? [];
			$naam = trim( ( $v['voornaam'] ?? $v['naam'] ?? $v['name'] ?? '' ) . ' ' . ( $v['achternaam'] ?? '' ) );
			$mail = current( array_filter( $v, 'is_email' ) );
			$rest = array_diff_key( $v, [ 'voornaam' => 1, 'achternaam' => 1, 'naam' => 1, 'name' => 1 ] );
			$kort = '';
			foreach ( $rest as $x ) {
				if ( 'attached' !== $x && ! is_email( $x ) && ! preg_match( '#^([\d\s+()-]+|https?://\S+)$#', $x ) && mb_strlen( $x ) > mb_strlen( $kort ) ) {
					$kort = $x;
				}
			}
			$ts = strtotime( $r->created_at_gmt . ' UTC' );
			printf( '<details class="sc-inz__rij%s"><summary><strong>%s</strong><span class="sc-inz__form">%s</span><span class="sc-inz__kort">%s</span><time>%s</time></summary><div class="sc-inz__in"><dl>', $r->is_read ? '' : ' is-nieuw', esc_html( $naam ?: ( $mail ?: 'Zonder naam' ) ), esc_html( $r->form_name ), esc_html( wp_trim_words( $kort, 14 ) ), esc_html( wp_date( 'j M Y, H:i', $ts ) ) );
			foreach ( $rest as $k => $x ) {
				echo '<div><dt>' . esc_html( self::label( $k ) ) . '</dt><dd>' . self::waarde( $x ) . '</dd></div>'; // phpcs:ignore
			}
			if ( $r->referer_title ) {
				echo '<div><dt>Verstuurd vanaf</dt><dd>' . esc_html( $r->referer_title ) . '</dd></div>';
			}
			echo '</dl><div class="sc-inz__acties">';
			if ( $mail ) {
				echo '<a class="button button-primary" href="mailto:' . esc_attr( $mail ) . '">Beantwoorden</a>';
			}
			echo self::knop( (int) $r->id, $r->is_read ? 'ongelezen' : 'gelezen', $r->is_read ? 'Markeer als ongelezen' : 'Markeer als gelezen', $form ) . self::knop( (int) $r->id, 'weg', 'Verwijderen', $form ) . '</div></div></details>'; // phpcs:ignore
		}
		if ( $tot > self::PER ) {
			echo '<div class="sc-inz__pag">' . paginate_links( [ 'base' => add_query_arg( 'paged', '%#%', self::url( $form ? [ 'formulier' => rawurlencode( $form ) ] : [] ) ), 'format' => '', 'current' => $pag, 'total' => (int) ceil( $tot / self::PER ), 'prev_text' => 'Vorige', 'next_text' => 'Volgende' ] ) . '</div>'; // phpcs:ignore
		}
		echo '</div>';
	}

	private function css(): void {
		$c = Scrolla_Huisstijl::beheer_kleuren();
		$v = $c['vlak'];
		echo '<style>
		.sc-inz{max-width:1100px}.sc-inz h1{font:600 30px/1.2 ' . $c['font_kop'] . '!important;padding:12px 0 4px!important}
		.sc-inz__uitleg{margin:0 0 18px;font-size:15px;color:' . $c['gedempt'] . '}
		.sc-inz__filter{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px}
		.sc-inz__filter a{padding:9px 16px;border:1px solid ' . $c['rand'] . ';border-radius:40px;background:#fff;text-decoration:none;font-size:14px}
		.sc-inz__filter a[aria-current]{background:' . $c['menu'] . ';border-color:' . $c['menu'] . ';color:' . $c['op_menu'] . '!important}
		.sc-inz__leeg{padding:28px;background:#fff;border:1px solid ' . $c['rand'] . ';border-radius:' . $v . ';font-size:15px}
		.sc-inz__rij{margin-bottom:8px;background:#fff;border:1px solid ' . $c['rand'] . ';border-radius:' . $v . ';font-size:15px}
		.sc-inz__rij summary{display:grid;grid-template-columns:minmax(150px,220px) 130px minmax(0,1fr) auto;gap:16px;align-items:center;min-height:56px;padding:10px 22px;cursor:pointer;list-style:none;border-radius:' . $v . '}
		.sc-inz__rij summary::-webkit-details-marker{display:none}
		.sc-inz__rij strong{font-weight:400;overflow:hidden;text-overflow:ellipsis}.is-nieuw strong{font-weight:600}
		.is-nieuw strong::before{content:"";display:inline-block;width:9px;height:9px;margin-right:9px;border-radius:50%;background:' . $c['actief'] . '}
		.sc-inz__form,.sc-inz__kort,.sc-inz__rij time{color:' . $c['gedempt'] . '}.sc-inz__kort{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.sc-inz__rij time{font-size:14px;white-space:nowrap}
		.sc-inz__in{padding:4px 22px 20px;border-top:1px solid ' . $c['rand'] . '}
		.sc-inz dl{margin:0}.sc-inz dl div{display:grid;grid-template-columns:170px minmax(0,1fr);gap:16px;padding:10px 0;border-bottom:1px solid ' . $c['achter'] . '}
		.sc-inz dt{color:' . $c['gedempt'] . '}.sc-inz dd{margin:0;overflow-wrap:anywhere;line-height:1.55}
		.sc-inz__acties{display:flex;gap:8px;flex-wrap:wrap;margin-top:16px}.sc-inz form{display:inline}.sc-inz .button{min-height:40px;padding:4px 18px;font-size:14px}
		.sc-inz__pag{margin-top:16px;display:flex;gap:6px}.sc-inz__pag .page-numbers{padding:8px 14px;border-radius:40px;background:#fff;border:1px solid ' . $c['rand'] . ';text-decoration:none}.sc-inz__pag .current{background:' . $c['menu'] . ';color:' . $c['op_menu'] . '}
		@media(max-width:782px){.sc-inz__rij summary{grid-template-columns:minmax(0,1fr) auto;gap:2px 12px;padding:12px 16px}.sc-inz__form{order:3}.sc-inz__kort{display:none}.sc-inz dl div{grid-template-columns:1fr;gap:2px}.sc-inz__in{padding:4px 16px 16px}}
		</style>';
	}
}

new Scrolla_Inzendingen();
