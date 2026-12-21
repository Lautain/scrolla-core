<?php
/**
 * Module Berichttypes en velden: bewust eenvoudig (geen relaties of query-bouwer).
 * Claude maakt de berichttypes per project aan via REST (POST /wp-json/scrolla/v1/types { config }), in dit formaat:
 *
 *   dienst | Dienst | Diensten | diensten | dashicons-hammer | archief, categorieen
 *     prijs | Prijs vanaf | text
 *     icoon | Icoon | image
 *   vacature | Vacature | Vacatures | vacatures | dashicons-id | archief
 *     uren | Uren per week | number
 *     sluitingsdatum | Sluitingsdatum | date
 *   review | Review | Reviews | reviews | dashicons-star-filled | intern
 *   project | Project | Projecten | projecten | dashicons-format-gallery
 *     fotos | Projectfoto's | gallery
 *
 * Vervanging van JetEngine (zelfde namen, slugs en meta keys, dus URL's en inhoud blijven staan):
 *
 *   kennisbank | Artikel | Kennisbank | kennisbank | dashicons-book | archief, geen-editor, taxonomie=soort-artikel:Soort artikel
 *     content_van_het_artikel | Content | html
 *     kennisbank_faq | FAQ | repeater
 *       kennisbank_vraag | Vraag | text
 *       kennisbank_antwoord | Antwoord | html
 *   @velden 12,34 | Slidercontent            velden op bestaande berichten of pagina's (ID's)
 *     titel_slider | Titel | text
 *   @optie faq | FAQ | dashicons-editor-help optiepagina, opgeslagen in de optie "faq"
 *     vragen | Vragen | repeater
 *       categorie | Categorie | keuzes | populair:Populair; algemeen:Algemeen
 *
 * Subvelden van een repeater springen dieper in dan de repeater zelf. Registreert JetEngine een type al,
 * dan doet deze module daar niets mee: beide kunnen tijdens een overgang naast elkaar staan.
 *
 * Opties: archief, categorieen, geen-editor, taxonomie=naam:Label (eigen taxonomie),
 * titel=... (titel van het archief, als die afwijkt van de menunaam), intern (alleen beheer: geen eigen pagina's, niet in zoeken of sitemap).
 * Veldtypes: text, textarea, url, image, gallery (kommagescheiden bijlage-ID's), number, date, bool, html, keuzes, repeater.
 * Velden zijn in Elementor beschikbaar als dynamic tags (groep Scrolla) en als post meta.
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/herhaal.php';

class Scrolla_Types {

	const OPTION = 'scrolla_types_config';
	const TYPES  = [ 'text', 'textarea', 'url', 'image', 'gallery', 'number', 'date', 'bool', 'html', 'keuzes', 'repeater' ];

	public static function parse( string $config ): array {
		$types = [];
		$cur   = null;
		$rep   = null; // actieve repeater: [ sleutel, inspringing ]
		foreach ( preg_split( '/\r?\n/', $config ) as $line ) {
			if ( '' === trim( $line ) || str_starts_with( trim( $line ), '#' ) ) {
				continue;
			}
			$p = array_map( 'trim', explode( '|', trim( $line ) ) );
			if ( preg_match( '/^@(velden|optie)\s+(.+)$/', $p[0], $m ) ) { // velden op bestaande berichten, of optiepagina
				$rep  = null;
				$ids  = 'velden' === $m[1] ? wp_parse_id_list( $m[2] ) : [];
				$slug = 'optie' === $m[1] ? sanitize_key( $m[2] ) : '';
				if ( ! $ids && ! $slug ) {
					$cur = null;
					continue;
				}
				$cur           = '@' . ( $slug ?: implode( '-', $ids ) );
				$types[ $cur ] = [
					'soort' => $m[1], 'enkelvoud' => $p[1] ?? $m[2], 'meervoud' => $p[1] ?? $m[2], 'icon' => $p[2] ?? 'dashicons-admin-generic',
					'optie' => $slug, 'ids' => $ids, 'velden' => [],
				];
			} elseif ( ! preg_match( '/^\s/', $line ) ) { // berichttype
				$rep = null;
				$cur = null;
				$key = sanitize_key( $p[0] );
				if ( ! $key || strlen( $key ) > 20 ) {
					continue;
				}
				$opts          = array_map( 'trim', explode( ',', strtolower( $p[5] ?? '' ) ) );
				$tax  = '';
				$naam = '';
				foreach ( explode( ',', $p[5] ?? '' ) as $o ) {
					if ( preg_match( '/^\s*taxonomie\s*=\s*(.+)$/i', $o, $m ) ) {
						$tax = trim( $m[1] );
					}
					if ( preg_match( '/^\s*titel\s*=\s*(.+)$/i', $o, $m ) ) {
						$naam = trim( $m[1] );
					}
				}
				$types[ $key ] = [
					'soort'       => 'type',
					'editor'      => ! in_array( 'geen-editor', $opts, true ),
					'taxonomie'   => $tax,
					'naam'        => $naam,
					'enkelvoud'   => $p[1] ?? ucfirst( $key ),
					'meervoud'    => $p[2] ?? ucfirst( $key ),
					'slug'        => sanitize_title( $p[3] ?? $key ),
					'icon'        => $p[4] ?? 'dashicons-admin-post',
					'archief'     => in_array( 'archief', $opts, true ),
					'categorieen' => in_array( 'categorieen', $opts, true ) || in_array( 'categorieën', $opts, true ),
					'intern'      => in_array( 'intern', $opts, true ),
					'velden'      => [],
				];
				$cur = $key;
			} elseif ( $cur ) { // veld
				$fk = sanitize_key( $p[0] );
				$ft = in_array( $p[2] ?? '', self::TYPES, true ) ? $p[2] : 'text';
				if ( ! $fk ) {
					continue;
				}
				$inspr = strlen( $line ) - strlen( ltrim( $line ) );
				$veld  = [ 'label' => $p[1] ?? $fk, 'type' => $ft ];
				if ( 'keuzes' === $ft ) {
					$veld['keuzes'] = [];
					foreach ( array_filter( array_map( 'trim', explode( ';', $p[3] ?? '' ) ) ) as $k ) {
						[ $waarde, $label ]                     = array_pad( array_map( 'trim', explode( ':', $k, 2 ) ), 2, '' );
						$veld['keuzes'][ sanitize_key( $waarde ) ] = $label ?: $waarde;
					}
				}
				if ( $rep && $inspr > $rep[1] ) {
					if ( 'repeater' !== $ft ) { // een repeater in een repeater ondersteunen we niet
						$types[ $cur ]['velden'][ $rep[0] ]['velden'][ $fk ] = $veld;
					}
					continue;
				}
				$rep = 'repeater' === $ft ? [ $fk, $inspr ] : null;
				if ( $rep ) {
					$veld['velden'] = [];
				}
				$types[ $cur ]['velden'][ $fk ] = $veld;
			}
		}
		return $types;
	}

	public static function config(): array {
		static $c = null;
		return $c ??= self::parse( (string) get_option( self::OPTION, '' ) );
	}

	/** Alle velden over alle types, sleutel = meta key. */
	public static function all_fields(): array {
		$out = [];
		foreach ( self::config() as $pt => $t ) {
			if ( 'optie' === $t['soort'] ) {
				continue; // staat niet in post meta
			}
			foreach ( $t['velden'] as $k => $f ) {
				$out[ $k ] = $f + [ 'post_type' => $pt, 'post_type_label' => $t['enkelvoud'] ];
			}
		}
		return $out;
	}

	/** Alleen echte berichttypes (dus zonder @velden en @optie). */
	public static function posttypes(): array {
		return array_filter( self::config(), fn( $t ) => 'type' === $t['soort'] );
	}

	public function __construct() {
		add_action( 'init', [ $this, 'register' ], 11 ); // na JetEngine, zodat een bestaand type herkend wordt
		// Elementor laat elke paginanummering toe; een niet-bestaande archiefpagina hoort 404 te geven.
		add_filter( 'pre_handle_404', function ( $over, $q ) {
			return $q->is_main_query() && $q->is_paged() && ! $q->posts && $q->is_post_type_archive( array_keys( self::posttypes() ) ?: [ '-' ] ) ? false : $over;
		}, 99, 2 );
		add_action( 'add_meta_boxes', [ $this, 'metaboxes' ] );
		add_action( 'save_post', [ $this, 'save_meta' ], 10, 2 );
		add_action( 'admin_enqueue_scripts', function () {
			$s = get_current_screen();
			if ( $s && ( isset( self::posttypes()[ $s->post_type ] ) || 'page' === $s->post_type ) ) {
				wp_enqueue_script( 'jquery-ui-sortable' );
			}
		} );
		add_action( 'rest_api_init', [ $this, 'rest' ] );
		add_action( 'elementor/dynamic_tags/register', [ $this, 'register_tags' ], 20 );
	}

	public function register(): void {
		foreach ( self::posttypes() as $key => $t ) {
			if ( post_type_exists( $key ) ) {
				continue;
			}
			register_post_type( $key, [
				'labels'        => [
					'name' => $t['naam'] ?: $t['meervoud'], 'menu_name' => $t['meervoud'], 'archives' => $t['meervoud'], 'singular_name' => $t['enkelvoud'], 'add_new' => 'Nieuwe ' . strtolower( $t['enkelvoud'] ),
					'add_new_item' => 'Nieuwe ' . strtolower( $t['enkelvoud'] ), 'edit_item' => $t['enkelvoud'] . ' bewerken',
					'all_items' => 'Alle ' . strtolower( $t['meervoud'] ), 'search_items' => 'Zoeken', 'not_found' => 'Niets gevonden',
				],
				'public'              => ! $t['intern'],
				'publicly_queryable'  => ! $t['intern'],
				'exclude_from_search' => $t['intern'],
				'show_ui'             => true,
				'show_in_nav_menus'   => ! $t['intern'],
				'has_archive'         => $t['archief'] && ! $t['intern'] ? $t['slug'] : false,
				'rewrite'             => $t['intern'] ? false : [ 'slug' => $t['slug'], 'with_front' => false ],
				'menu_icon'           => $t['icon'],
				'menu_position'       => 21,
				// custom-fields: zonder deze ondersteuning negeert de REST-API de velden (meta) bij opslaan.
				'supports'            => array_merge( $t['editor'] ? [ 'editor' ] : [], [ 'title', 'thumbnail', 'excerpt', 'page-attributes', 'revisions', 'custom-fields' ] ),
				'show_in_rest'        => true,
			] );
			if ( $t['categorieen'] ) {
				register_taxonomy( $key . '_cat', $key, [
					'labels'            => [ 'name' => 'Categorieën', 'singular_name' => 'Categorie' ],
					'hierarchical'      => true,
					'show_admin_column' => true,
					'show_in_rest'      => true,
					'rewrite'           => [ 'slug' => $t['slug'] . '-categorie', 'with_front' => false ],
				] );
			}
			if ( $t['taxonomie'] ) {
				[ $tx, $label ] = array_pad( array_map( 'trim', explode( ':', $t['taxonomie'], 2 ) ), 2, '' );
				$tx             = sanitize_key( $tx );
				if ( $tx && ! taxonomy_exists( $tx ) ) {
					register_taxonomy( $tx, $key, [
						'labels'            => [ 'name' => $label ?: $tx, 'singular_name' => $label ?: $tx ],
						'hierarchical'      => true,
						'show_admin_column' => true,
						'show_in_rest'      => true,
						'rewrite'           => [ 'slug' => $tx, 'with_front' => false ],
					] );
				}
			}
			foreach ( $t['velden'] as $fk => $f ) {
				if ( in_array( $f['type'], [ 'repeater', 'keuzes' ], true ) ) {
					continue; // lijsten: niet als enkelvoudige waarde in REST
				}
				register_post_meta( $key, $fk, [ 'single' => true, 'type' => in_array( $f['type'], [ 'image', 'number' ], true ) ? 'number' : 'string', 'show_in_rest' => true ] );
			}
		}
		// Elementor mag deze types bewerken.
		$support = (array) get_option( 'elementor_cpt_support', [ 'page', 'post' ] );
		$want    = array_values( array_unique( array_merge( $support, array_keys( self::posttypes() ) ) ) );
		if ( $want !== $support ) {
			update_option( 'elementor_cpt_support', $want );
		}
		if ( get_option( 'scrolla_types_flush' ) ) {
			flush_rewrite_rules();
			delete_option( 'scrolla_types_flush' );
		}
	}

	/** Kommagescheiden bijlage-ID's naar een schone lijst. */
	public static function ids( string $v ): array {
		return array_values( array_filter( array_map( 'absint', explode( ',', $v ) ) ) );
	}

	public function metaboxes(): void {
		global $post;
		if ( class_exists( 'Jet_Engine' ) ) {
			return; // JetEngine toont deze velden nog zelf
		}
		foreach ( self::config() as $key => $t ) {
			if ( 'velden' === $t['soort'] && $post && in_array( (int) $post->ID, $t['ids'], true ) ) {
				add_meta_box( 'scrolla-velden', $t['enkelvoud'], [ $this, 'metabox' ], $post->post_type, 'normal', 'high', $t['velden'] );
			}
			if ( 'type' === $t['soort'] && $t['velden'] ) {
				add_meta_box( 'scrolla-velden', 'Gegevens', [ $this, 'metabox' ], $key, 'normal', 'high', $t['velden'] );
			}
		}
	}

	/** Velden van dit bericht: van het berichttype, of van een @velden-groep met dit ID. */
	private static function velden_van( $post ): array {
		$out = self::posttypes()[ $post->post_type ]['velden'] ?? [];
		foreach ( self::config() as $t ) {
			if ( 'velden' === $t['soort'] && in_array( (int) $post->ID, $t['ids'], true ) ) {
				$out += $t['velden'];
			}
		}
		return $out;
	}

	public function metabox( $post, $box ): void {
		wp_nonce_field( 'scrolla_velden', 'scrolla_velden_nonce' );
		wp_enqueue_media();
		wp_enqueue_editor(); // ook nodig als het type zelf geen editor heeft
		echo '<table class="form-table">';
		foreach ( $box['args'] as $k => $f ) {
			$v    = get_post_meta( $post->ID, $k, true );
			$name = 'scrolla_veld[' . esc_attr( $k ) . ']';
			if ( in_array( $f['type'], [ 'html', 'keuzes', 'repeater' ], true ) ) {
				printf( '<tr><th><label>%s</label></th><td>', esc_html( $f['label'] ) );
				Scrolla_Herhaal::veld( $f, $name, $v );
				echo '</td></tr>';
				continue;
			}
			if ( 'image' === $f['type'] ) {
				$v = Scrolla_Herhaal::beeld_id( $v );
			}
			switch ( $f['type'] ) {
				case 'textarea':
					$in = sprintf( '<textarea name="%s" rows="4" class="large-text">%s</textarea>', $name, esc_textarea( $v ) );
					break;
				case 'bool':
					$in = sprintf( '<label><input type="checkbox" name="%s" value="1" %s> Ja</label>', $name, checked( (bool) $v, true, false ) );
					break;
				case 'gallery':
					$items = '';
					foreach ( self::ids( (string) $v ) as $gid ) {
						$items .= sprintf( '<li data-id="%1$d"><img src="%2$s"><button type="button" class="button-link sc-gal-weg" aria-label="Verwijderen">&times;</button></li>', $gid, esc_url( (string) wp_get_attachment_image_url( $gid, 'thumbnail' ) ) );
					}
					$in = sprintf( '<div class="sc-gal"><ul>%1$s</ul><input type="hidden" name="%2$s" value="%3$s"><button type="button" class="button sc-gal-kies">Foto\'s toevoegen</button> <span class="description">Sleep om de volgorde te wijzigen.</span></div>', $items, $name, esc_attr( implode( ',', self::ids( (string) $v ) ) ) );
					break;
				case 'image':
					$src = $v ? wp_get_attachment_image_url( (int) $v, 'thumbnail' ) : '';
					$in  = sprintf(
						'<div class="sc-img"><img src="%1$s" style="max-width:120px;display:%2$s;margin-bottom:6px"><br><input type="hidden" name="%3$s" value="%4$s"><button type="button" class="button sc-img-kies">Kies afbeelding</button> <button type="button" class="button-link sc-img-weg">Verwijderen</button></div>',
						esc_url( (string) $src ), $src ? 'block' : 'none', $name, esc_attr( $v )
					);
					break;
				default:
					$type = [ 'url' => 'url', 'number' => 'number', 'date' => 'date' ][ $f['type'] ] ?? 'text';
					$in   = sprintf( '<input type="%s" name="%s" value="%s" class="regular-text" %s>', $type, $name, esc_attr( $v ), 'number' === $type ? 'step="any"' : '' );
			}
			printf( '<tr><th><label>%s</label></th><td>%s</td></tr>', esc_html( $f['label'] ), $in ); // phpcs:ignore
		}
		echo '</table>';
		?>
		<style>.sc-gal ul{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 8px}.sc-gal li{position:relative;cursor:move;margin:0}.sc-gal img{width:96px;height:96px;object-fit:cover;display:block}.sc-gal .sc-gal-weg{position:absolute;top:2px;right:4px;color:#fff;text-shadow:0 0 3px #000;text-decoration:none}</style>
		<script>
		jQuery(function($){
			$('.sc-gal ul').each(function(){var $u=$(this),$i=$u.siblings('input');function sync(){$i.val($u.children().map(function(){return $(this).data('id');}).get().join(','));}
				if($u.sortable){$u.sortable({update:sync});}
				$u.on('click','.sc-gal-weg',function(e){e.preventDefault();$(this).closest('li').remove();sync();});
				$u.siblings('.sc-gal-kies').on('click',function(e){e.preventDefault();var f=wp.media({title:'Foto\'s',multiple:'add',library:{type:'image'}});
					f.on('select',function(){f.state().get('selection').each(function(a){a=a.toJSON();var t=(a.sizes&&a.sizes.thumbnail?a.sizes.thumbnail.url:a.url);$u.append('<li data-id="'+a.id+'"><img src="'+t+'"><button type="button" class="button-link sc-gal-weg">&times;</button></li>');});sync();});f.open();});
			});
			$(document).on('click','.sc-img-kies',function(e){e.preventDefault();var w=$(this).closest('.sc-img'),f=wp.media({title:'Kies afbeelding',multiple:false,library:{type:'image'}});
				f.on('select',function(){var a=f.state().get('selection').first().toJSON();w.find('input').val(a.id);w.find('img').attr('src',(a.sizes&&a.sizes.thumbnail?a.sizes.thumbnail.url:a.url)).show();});f.open();});
			$(document).on('click','.sc-img-weg',function(e){e.preventDefault();var w=$(this).closest('.sc-img');w.find('input').val('');w.find('img').hide();});
		});
		</script>
		<?php
	}

	public function save_meta( $post_id, $post ): void {
		if ( ! isset( $_POST['scrolla_velden_nonce'] ) || ! wp_verify_nonce( $_POST['scrolla_velden_nonce'], 'scrolla_velden' ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$fields = self::velden_van( $post );
		foreach ( $fields as $k => $f ) {
			$raw = wp_unslash( $_POST['scrolla_veld'][ $k ] ?? '' );
			if ( in_array( $f['type'], [ 'html', 'keuzes', 'repeater' ], true ) ) {
				$v = Scrolla_Herhaal::schoon( $f, $raw );
				// update_post_meta haalt slashes weg, dus eerst toevoegen (belangrijk voor opgemaakte tekst).
				$v ? update_post_meta( $post_id, $k, wp_slash( $v ) ) : delete_post_meta( $post_id, $k );
				continue;
			}
			$raw = is_string( $raw ) ? $raw : '';
			$v   = match ( $f['type'] ) {
				'url'      => esc_url_raw( $raw ),
				'image'    => absint( $raw ) ?: '',
				'gallery'  => implode( ',', self::ids( $raw ) ),
				'number'   => is_numeric( $raw ) ? $raw + 0 : '',
				'bool'     => $raw ? '1' : '',
				'textarea' => sanitize_textarea_field( $raw ),
				'date'     => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ? $raw : '',
				default    => sanitize_text_field( $raw ),
			};
			'' === $v ? delete_post_meta( $post_id, $k ) : update_post_meta( $post_id, $k, $v );
		}
	}

	public function rest(): void {
		register_rest_route( 'scrolla/v1', '/types', [
			[ 'methods' => 'GET', 'permission_callback' => fn() => scrolla_is_scrolla_user(), 'callback' => fn() => [ 'config' => (string) get_option( self::OPTION, '' ), 'types' => self::config() ] ],
			[ 'methods' => 'POST', 'permission_callback' => fn() => scrolla_is_scrolla_user(), 'callback' => function ( WP_REST_Request $r ) {
				$config = sanitize_textarea_field( (string) ( $r->get_json_params()['config'] ?? '' ) );
				update_option( self::OPTION, $config );
				update_option( 'scrolla_types_flush', 1 );
				return [ 'types' => self::parse( $config ) ];
			} ],
		] );
	}

	public function register_tags( $manager ): void {
		if ( ! self::all_fields() ) {
			return;
		}
		$manager->register_group( 'scrolla', [ 'title' => 'Scrolla' ] );
		require_once __DIR__ . '/elementor-tags.php';
		$manager->register( new Scrolla_Tag_Veld_Tekst() );
		$manager->register( new Scrolla_Tag_Veld_Link() );
		$manager->register( new Scrolla_Tag_Veld_Afbeelding() );
		$manager->register( new Scrolla_Tag_Veld_Galerij() );
	}
}

new Scrolla_Types();
