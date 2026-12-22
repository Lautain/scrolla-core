<?php
/**
 * Herhaalvelden, opgemaakte tekst, keuzes en optiepagina's, plus de weergave ervan op de voorkant.
 * Hoort bij types.php (zie daar het configuratieformaat). Leest ook wat JetEngine heeft opgeslagen:
 * rijen als item-0, item-1, ... en keuzes als lijst of als [ sleutel => 'true' ].
 *
 * Voorkant:
 *   [scrolla_faq bron="optie:faq/vraag_en_antwoord" vraag="faq_vraag" antwoord="faq_antwoord" filter="faq_categorie:populair"]
 *   [scrolla_faq bron="veld:kennisbank_faq" vraag="kennisbank_vraag" antwoord="kennisbank_antwoord"]
 *   [scrolla_logos bron="optie:logos/partners" beeld="logo_van_de_partner" naam="naam_van_de_partner" snelheid="40"]
 *
 * FAQ: <details>, werkt zonder JavaScript, en één FAQPage-schema per pagina. Zonder vragen geeft de shortcode
 * een onzichtbare markering; een sectie met de klasse sc-verberg-leeg verdwijnt dan helemaal.
 */

defined( 'ABSPATH' ) || exit;

class Scrolla_Herhaal {

	private static array $faq = [];

	public function __construct() {
		add_action( 'admin_menu', [ $this, 'optiepaginas' ] );
		add_action( 'admin_post_scrolla_optie', [ $this, 'optie_opslaan' ] );
		add_action( 'admin_print_footer_scripts', [ $this, 'script' ], 60 );
		add_shortcode( 'scrolla_faq', [ $this, 'faq' ] );
		add_shortcode( 'scrolla_logos', [ $this, 'logos' ] );
		add_action( 'wp_footer', [ $this, 'faq_schema' ], 5 );
	}

	/* ---------- waarden ---------- */

	/** Bijlage-ID uit een ID, een array met id/url, of een URL. */
	public static function beeld_id( $v ): int {
		if ( is_array( $v ) ) {
			$v = $v['id'] ?? $v['url'] ?? '';
		}
		if ( is_numeric( $v ) ) {
			return absint( $v );
		}
		return is_string( $v ) && '' !== $v ? (int) attachment_url_to_postid( $v ) : 0;
	}

	/** Gekozen sleutels, uit een lijst of uit [ sleutel => 'true' ]. */
	public static function keuzes( $v ): array {
		if ( is_string( $v ) ) {
			return '' === $v ? [] : [ $v ];
		}
		$out = [];
		foreach ( (array) $v as $k => $w ) {
			if ( is_int( $k ) ) {
				$out[] = (string) $w;
			} elseif ( filter_var( $w, FILTER_VALIDATE_BOOLEAN ) ) {
				$out[] = $k;
			}
		}
		return $out;
	}

	public static function opmaak( string $v ): string {
		return do_shortcode( wpautop( wptexturize( wp_kses_post( $v ) ) ) );
	}

	private static function rijen( string $bron ): array {
		[ $soort, $pad ] = array_pad( explode( ':', $bron, 2 ), 2, '' );
		if ( 'optie' === $soort ) {
			[ $optie, $veld ] = array_pad( explode( '/', $pad, 2 ), 2, '' );
			// Alleen optiepagina's uit de configuratie: een shortcode mag niet elke willekeurige optie lezen.
			if ( ! isset( Scrolla_Types::config()[ '@' . sanitize_key( $optie ) ] ) ) {
				return [];
			}
			$v = ( (array) get_option( sanitize_key( $optie ), [] ) )[ $veld ] ?? [];
		} else {
			if ( 'repeater' !== ( Scrolla_Types::all_fields()[ $pad ]['type'] ?? '' ) ) {
				return [];
			}
			$v = get_post_meta( get_the_ID(), $pad, true );
		}
		return array_values( array_filter( (array) $v, 'is_array' ) );
	}

	/* ---------- beheer ---------- */

	public static function veld( array $f, string $name, $v ): void {
		switch ( $f['type'] ) {
			case 'repeater':
				$gal = self::is_galerij( $f );
				echo ( $gal ? '<p class="sc-foto-uitleg">Sleep foto\'s in de juiste volgorde. Klik op een foto om hem te vervangen. Vergeet niet op te slaan.</p>' : '' ) . '<div class="sc-rep' . ( $gal ? ' sc-galerij' : '' ) . '" data-naam="' . esc_attr( $name ) . '"><div class="sc-rep-rijen">';
				foreach ( array_values( array_filter( (array) $v, 'is_array' ) ) as $i => $rij ) {
					self::rij( $f, $name, (string) $i, $rij );
				}
				echo '</div><template>';
				self::rij( $f, $name, '__i__', [] );
				// Lege markering: zo is "alle rijen verwijderd" te onderscheiden van "veld niet meegestuurd".
				echo '</template><input type="hidden" name="' . esc_attr( $name ) . '[_]" value="1"><button type="button" class="button ' . ( $gal ? 'sc-foto-nieuw">Foto\'s toevoegen' : 'sc-rep-nieuw">Toevoegen' ) . '</button></div>';
				break;
			case 'keuzes':
				$aan = self::keuzes( $v );
				foreach ( $f['keuzes'] ?? [] as $k => $label ) {
					printf( '<label style="margin-right:14px"><input type="checkbox" name="%s[]" value="%s" %s> %s</label>', esc_attr( $name ), esc_attr( $k ), checked( in_array( (string) $k, $aan, true ), true, false ), esc_html( $label ) );
				}
				break;
			case 'html':
				printf( '<textarea name="%s" rows="%d" class="large-text sc-html">%s</textarea>', esc_attr( $name ), str_contains( $name, '][' ) ? 6 : 18, esc_textarea( is_string( $v ) ? wpautop( $v ) : '' ) );
				break;
			case 'textarea':
				printf( '<textarea name="%s" rows="4" class="large-text">%s</textarea>', esc_attr( $name ), esc_textarea( is_scalar( $v ) ? (string) $v : '' ) );
				break;
			case 'image':
				$id  = self::beeld_id( $v );
				$src = $id ? (string) wp_get_attachment_image_url( $id, 'thumbnail' ) : '';
				printf(
					'<div class="sc-img"><img src="%1$s" alt="" style="max-width:120px;max-height:80px;display:%2$s;margin-bottom:6px"><input type="hidden" name="%3$s" value="%4$s"><button type="button" class="button sc-img-kies">Kies afbeelding</button> <button type="button" class="button-link sc-img-weg">Verwijderen</button></div>',
					esc_url( $src ), $src ? 'block' : 'none', esc_attr( $name ), $id ? (int) $id : ''
				);
				break;
			default:
				printf( '<input type="text" name="%s" value="%s" class="large-text">', esc_attr( $name ), esc_attr( is_scalar( $v ) ? (string) $v : '' ) );
		}
	}

	/** Een herhaalveld met alleen één afbeelding is een fotogalerij: tegels met grote foto's in plaats van uitklapregels. */
	private static function is_galerij( array $f ): bool {
		return 1 === count( $f['velden'] ?? [] ) && 'image' === ( current( $f['velden'] )['type'] ?? '' );
	}

	private static function rij( array $f, string $name, string $i, array $rij ): void {
		if ( self::is_galerij( $f ) ) {
			$k   = array_key_first( $f['velden'] );
			$id  = self::beeld_id( $rij[ $k ] ?? '' );
			$src = $id ? (string) wp_get_attachment_image_url( $id, 'medium_large' ) : '';
			printf(
				'<div class="sc-rij sc-foto sc-img"><button type="button" class="sc-foto-b sc-img-kies" aria-label="Foto vervangen"><img src="%s" alt="%s" loading="lazy"></button><input type="hidden" name="%s" value="%s"><button type="button" class="sc-rep-weg" aria-label="Foto verwijderen">&times;</button></div>',
				esc_url( $src ), esc_attr( $id ? (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) : '' ), esc_attr( $name . '[' . $i . '][' . $k . ']' ), $id ?: ''
			);
			return;
		}
		$eerste = array_filter( $f['velden'], fn( $s ) => 'text' === $s['type'] );
		$titel  = $eerste ? (string) ( $rij[ array_key_first( $eerste ) ] ?? '' ) : '';
		printf( '<details class="sc-rij"%s><summary><span class="sc-rij-t">%s</span><button type="button" class="button-link sc-rep-weg">Verwijderen</button></summary>', '__i__' === $i ? ' open' : '', esc_html( $titel ?: 'Nieuw' ) );
		foreach ( $f['velden'] as $k => $s ) {
			echo '<p><strong>' . esc_html( $s['label'] ) . '</strong></p>';
			self::veld( $s, $name . '[' . $i . '][' . $k . ']', $rij[ $k ] ?? '' );
		}
		echo '</details>';
	}

	/** Invoer opschonen; rijen krijgen dezelfde sleutels als bij JetEngine (item-0, item-1, ...). */
	public static function schoon( array $f, $raw ) {
		switch ( $f['type'] ) {
			case 'repeater':
				$out = [];
				foreach ( is_array( $raw ) ? $raw : [] as $i => $rij ) {
					if ( ! is_array( $rij ) || '_' === $i || '__i__' === $i ) {
						continue;
					}
					$nieuw = [];
					foreach ( $f['velden'] as $k => $s ) {
						$nieuw[ $k ] = self::schoon( $s, $rij[ $k ] ?? '' );
					}
					if ( array_filter( $nieuw ) ) {
						$out[ 'item-' . count( $out ) ] = $nieuw;
					}
				}
				return $out;
			case 'keuzes':
				return array_values( array_intersect( array_map( 'strval', array_keys( $f['keuzes'] ?? [] ) ), is_array( $raw ) ? array_map( 'strval', $raw ) : [] ) );
			case 'html':
				return is_string( $raw ) ? trim( wp_kses_post( $raw ) ) : '';
			case 'image':
				return is_scalar( $raw ) && absint( $raw ) ? absint( $raw ) : '';
			case 'url':
				return is_string( $raw ) ? esc_url_raw( $raw ) : '';
			case 'textarea':
				return is_string( $raw ) ? sanitize_textarea_field( $raw ) : '';
			default:
				return is_string( $raw ) ? sanitize_text_field( $raw ) : '';
		}
	}

	private static function opties(): array {
		return array_filter( Scrolla_Types::config(), fn( $t ) => 'optie' === $t['soort'] );
	}

	public function optiepaginas(): void {
		if ( class_exists( 'Jet_Engine' ) ) {
			return; // JetEngine heeft deze pagina's nog zelf
		}
		foreach ( self::opties() as $t ) {
			add_menu_page( $t['enkelvoud'], $t['enkelvoud'], 'edit_others_posts', 'scrolla-' . $t['optie'], fn() => $this->optiepagina( $t ), $t['icon'], 22 );
		}
	}

	private function optiepagina( array $t ): void {
		wp_enqueue_media();
		wp_enqueue_editor();
		$v = (array) get_option( $t['optie'], [] );
		echo '<div class="wrap"><h1>' . esc_html( $t['enkelvoud'] ) . '</h1>';
		if ( isset( $_GET['opgeslagen'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice notice-success"><p>Opgeslagen.</p></div>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="scrolla_optie"><input type="hidden" name="optie" value="' . esc_attr( $t['optie'] ) . '">';
		wp_nonce_field( 'scrolla_optie_' . $t['optie'] );
		foreach ( $t['velden'] as $k => $f ) {
			echo '<h2>' . esc_html( $f['label'] ) . '</h2>';
			self::veld( $f, 'scrolla_veld[' . $k . ']', $v[ $k ] ?? '' );
		}
		submit_button( 'Opslaan' );
		echo '</form></div>';
	}

	public function optie_opslaan(): void {
		$slug = sanitize_key( wp_unslash( $_POST['optie'] ?? '' ) );
		check_admin_referer( 'scrolla_optie_' . $slug );
		$t = self::opties()[ '@' . $slug ] ?? null;
		if ( ! $t || ! current_user_can( 'edit_others_posts' ) ) {
			wp_die( 'Geen toegang.', 403 );
		}
		$v = (array) get_option( $slug, [] ); // onbekende sleutels blijven staan
		foreach ( $t['velden'] as $k => $f ) {
			if ( isset( $_POST['scrolla_veld'][ $k ] ) || 'keuzes' === $f['type'] ) {
				$v[ $k ] = self::schoon( $f, wp_unslash( $_POST['scrolla_veld'][ $k ] ?? '' ) );
			}
		}
		update_option( $slug, $v );
		do_action( 'litespeed_purge_all' ); // de inhoud staat op meerdere pagina's
		wp_safe_redirect( admin_url( 'admin.php?page=scrolla-' . $slug . '&opgeslagen=1' ) );
		exit;
	}

	public function script(): void {
		$s = get_current_screen();
		if ( ! $s || ! ( 'post' === $s->base || str_contains( $s->id, 'page_scrolla-' ) ) || class_exists( 'Jet_Engine' ) ) {
			return;
		}
		?>
		<style>.sc-rij{background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:10px 14px;margin:0 0 8px;max-width:1000px}.sc-rij summary{cursor:pointer;font-weight:600}.sc-rij .sc-rep-weg{float:right;color:#b32d2e}
		.sc-galerij .sc-rep-rijen{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:14px;max-width:1200px;margin-bottom:16px}
		.sc-foto-uitleg{font-size:14px}
		.sc-foto.sc-foto{position:relative;padding:0;margin:0;border-radius:12px;overflow:hidden;aspect-ratio:4/3;cursor:grab}
		.sc-foto-b{display:block;width:100%;height:100%;padding:0;border:0;background:#eee;cursor:inherit}
		.sc-foto-b img{display:block!important;width:100%;height:100%;object-fit:cover}
		.sc-foto .sc-rep-weg{position:absolute;top:8px;right:8px;float:none;width:34px;height:34px;padding:0;border:0;border-radius:50%;background:rgba(0,0,0,.72);color:#fff;font-size:22px;line-height:1;cursor:pointer}
		.sc-foto .sc-rep-weg:hover{background:#b32d2e}
		.sc-foto-plek{border-radius:12px;border:2px dashed #a7aaad;aspect-ratio:4/3}</style>
		<script>
		jQuery(function($){
			var nr=0;
			function editors(w){if(!window.wp||!wp.editor||!wp.editor.initialize)return;w.find('textarea.sc-html').each(function(){if(this.id||$(this).closest('details:not([open])').length)return;this.id='sc-html-'+(nr++);wp.editor.initialize(this.id,{tinymce:{wpautop:false,toolbar1:'formatselect,bold,italic,bullist,numlist,link,unlink,undo,redo'},quicktags:true,mediaButtons:true});});}
			editors($(document.body));
			// Een editor start pas als de rij open gaat: tientallen editors tegelijk maken de pagina traag.
			document.addEventListener('toggle',function(e){if(e.target.matches&&e.target.matches('details.sc-rij')&&e.target.open)editors($(e.target));},true);
			$(document).on('click','.sc-rep-nieuw',function(){var w=$(this).closest('.sc-rep'),r=w.children('.sc-rep-rijen'),i='n'+Date.now();r.append(w.children('template').html().split('__i__').join(i));editors(r.children().last());});
			$(document).on('click','.sc-rep-weg',function(e){e.preventDefault();$(this).closest('.sc-rij').remove();});
			$(document).on('submit','form',function(){if(window.tinymce)tinymce.triggerSave();});
			// Fotogalerij: meerdere foto's in één keer toevoegen en slepen.
			$(document).on('click','.sc-foto-nieuw',function(){var w=$(this).closest('.sc-rep'),r=w.children('.sc-rep-rijen'),f=wp.media({title:'Kies foto\'s',button:{text:'Toevoegen'},multiple:'add',library:{type:'image'}});
				f.on('select',function(){f.state().get('selection').each(function(m,i){var a=m.toJSON(),z=a.sizes||{},e=$(w.children('template').html().split('__i__').join('n'+Date.now()+i));e.find('input').val(a.id);e.find('img').attr({src:(z.medium_large||z.large||z.medium||a).url,alt:a.alt||''});r.append(e);});});f.open();});
			if($.fn.sortable)$('.sc-galerij .sc-rep-rijen').sortable({items:'.sc-foto',cancel:'.sc-rep-weg',placeholder:'sc-foto-plek',tolerance:'pointer'});
			if($('.sc-rep-rijen').sortable)$('.sc-rep:not(.sc-galerij) > .sc-rep-rijen').sortable({handle:'summary',start:function(e,u){u.item.removeAttr('open');}});
			if(!$('#scrolla-velden').length){
				$(document).on('click','.sc-img-kies',function(e){e.preventDefault();var w=$(this).closest('.sc-img'),f=wp.media({title:'Kies afbeelding',multiple:false,library:{type:'image'}});
					f.on('select',function(){var a=f.state().get('selection').first().toJSON();w.find('input').val(a.id);w.find('img').attr('src',(a.sizes&&a.sizes.thumbnail?a.sizes.thumbnail.url:a.url)).show();});f.open();});
				$(document).on('click','.sc-img-weg',function(e){e.preventDefault();var w=$(this).closest('.sc-img');w.find('input').val('');w.find('img').hide();});
			}
		});
		</script>
		<?php
	}

	/* ---------- voorkant ---------- */

	public function faq( $a ): string {
		$a = shortcode_atts( [ 'bron' => '', 'vraag' => 'vraag', 'antwoord' => 'antwoord', 'filter' => '', 'schema' => 'ja' ], $a, 'scrolla_faq' );
		[ $fk, $fw ] = array_pad( explode( ':', $a['filter'], 2 ), 2, '' );
		$html        = '';
		foreach ( self::rijen( $a['bron'] ) as $rij ) {
			$vraag    = trim( wp_strip_all_tags( (string) ( $rij[ $a['vraag'] ] ?? '' ) ) );
			$antwoord = (string) ( $rij[ $a['antwoord'] ] ?? '' );
			if ( '' === $vraag || '' === trim( $antwoord ) || ( $fk && ! in_array( $fw, self::keuzes( $rij[ $fk ] ?? [] ), true ) ) ) {
				continue;
			}
			$antwoord = self::opmaak( $antwoord );
			if ( 'ja' === $a['schema'] ) {
				self::$faq[ $vraag ] = $antwoord;
			}
			$html .= '<details class="sc-faq-item"><summary><span>' . esc_html( $vraag ) . '</span><i class="sc-faq-icoon" aria-hidden="true"></i></summary><div class="sc-faq-antwoord">' . $antwoord . '</div></details>';
		}
		return $html ? '<div class="sc-faq">' . $html . '</div>' : '<span class="sc-leeg" hidden></span><style>.sc-verberg-leeg:has(.sc-leeg){display:none!important}</style>';
	}

	public function faq_schema(): void {
		if ( ! self::$faq ) {
			return;
		}
		$q = [];
		foreach ( self::$faq as $vraag => $antwoord ) {
			$q[] = [ '@type' => 'Question', 'name' => (string) $vraag, 'acceptedAnswer' => [ '@type' => 'Answer', 'text' => trim( $antwoord ) ] ];
		}
		echo '<script type="application/ld+json">' . wp_json_encode( [ '@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $q ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . '</script>' . "\n"; // phpcs:ignore
	}

	/** Doorlopende logoband in pure CSS: twee gelijke helften, de tweede verborgen voor schermlezers. */
	public function logos( $a ): string {
		$a    = shortcode_atts( [ 'bron' => '', 'beeld' => 'beeld', 'naam' => 'naam', 'snelheid' => '40' ], $a, 'scrolla_logos' );
		$html = '';
		foreach ( self::rijen( $a['bron'] ) as $rij ) {
			$id   = self::beeld_id( $rij[ $a['beeld'] ] ?? '' );
			$src  = $id ? wp_get_attachment_url( $id ) : '';
			$naam = (string) ( $rij[ $a['naam'] ] ?? '' );
			if ( $src ) {
				$html .= '<li><img src="' . esc_url( $src ) . '" alt="' . esc_attr( $naam ?: (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) . '" loading="lazy" decoding="async"></li>';
			}
		}
		if ( ! $html ) {
			return '';
		}
		return '<div class="sc-logos" style="--sc-duur:' . max( 5, absint( $a['snelheid'] ) ) . 's"><ul>' . $html . '</ul><ul aria-hidden="true">' . preg_replace( '/ alt="[^"]*"/', ' alt=""', $html ) . '</ul></div>'
			. '<style>.sc-logos{display:flex;overflow:hidden}.sc-logos ul{display:flex;flex:none;align-items:center;gap:var(--sc-gat,64px);min-width:100%;justify-content:space-around;margin:0;padding:0 var(--sc-gat,64px) 0 0;list-style:none;animation:sc-logos var(--sc-duur) linear infinite}.sc-logos img{display:block;height:var(--sc-hoogte,32px);width:auto;max-width:none}@keyframes sc-logos{to{transform:translateX(-100%)}}@media (prefers-reduced-motion:reduce){.sc-logos{overflow-x:auto}.sc-logos ul{animation:none}.sc-logos ul+ul{display:none}}</style>';
	}
}

new Scrolla_Herhaal();
