<?php
/**
 * Module SEO: vindbaarheid voor zoekmachines en AI (GEO/AEO) bovenop Rank Math.
 *
 * - Vult het bedrijfsschema van Rank Math aan met gegevens uit Algemeen (telefoon, e-mail, socials)
 *   en met de instellingen hieronder (werkgebied, prijsklasse, omschrijving, coördinaten, openingstijden).
 * - Voegt per dienst (berichttype "diensten") een Service-schema toe en noemt de diensten in het bedrijfsschema.
 * - Serveert /llms.txt: een korte, actuele samenvatting van de site voor AI-crawlers.
 *
 * Instellingen via REST: GET/POST /wp-json/scrolla/v1/seo (alleen beheerders).
 * Velden: omschrijving, werkgebied (lijst), prijsklasse, lat, lng, openingstijden (lijst van
 * {dagen:["Monday",...], open:"09:00", dicht:"17:00"}), sameas (extra URL's), diensten_type (berichttype, standaard "diensten"),
 * cases_type (standaard "projecten"), llms_extra (vrije tekst onderaan llms.txt).
 */

defined( 'ABSPATH' ) || exit;

class Scrolla_SEO {

	const OPTION = 'scrolla_seo';

	public function __construct() {
		add_filter( 'rank_math/json_ld', [ $this, 'schema' ], 99, 2 );
		add_action( 'rest_api_init', [ $this, 'rest' ] );
		add_action( 'init', [ $this, 'llms_route' ], 1 );
		add_action( 'save_post', [ $this, 'flush' ] );
		add_action( 'update_option_' . self::OPTION, [ $this, 'flush' ] );
		add_action( 'update_option_scrolla_algemeen', [ $this, 'flush' ] );
	}

	public static function get(): array {
		return wp_parse_args( (array) get_option( self::OPTION, [] ), [
			'omschrijving'   => '',
			'werkgebied'     => [],
			'prijsklasse'    => '',
			'lat'            => '',
			'lng'            => '',
			'openingstijden' => [],
			'sameas'         => [],
			'diensten_type'  => 'diensten',
			'cases_type'     => 'projecten',
			'llms_extra'     => '',
		] );
	}

	private function algemeen( string $key ): string {
		return class_exists( 'Scrolla_Algemeen' ) ? trim( Scrolla_Algemeen::value( $key ) ) : '';
	}

	private function socials(): array {
		$s = self::get();
		$out = [];
		foreach ( [ 'facebook', 'instagram', 'linkedin', 'youtube', 'tiktok', 'x', 'pinterest', 'vimeo' ] as $k ) {
			$v = $this->algemeen( $k );
			if ( $v && filter_var( $v, FILTER_VALIDATE_URL ) ) {
				$out[] = $v;
			}
		}
		foreach ( (array) $s['sameas'] as $u ) {
			if ( filter_var( $u, FILTER_VALIDATE_URL ) ) {
				$out[] = $u;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/** Diensten als lijst [titel, url, omschrijving]. */
	private function diensten(): array {
		$type = self::get()['diensten_type'];
		if ( ! post_type_exists( $type ) ) {
			return [];
		}
		$out = [];
		foreach ( get_posts( [ 'post_type' => $type, 'numberposts' => 50, 'orderby' => 'menu_order', 'order' => 'ASC' ] ) as $p ) {
			$out[] = [ get_the_title( $p ), get_permalink( $p ), $this->omschrijving( $p ) ];
		}
		return $out;
	}

	private function omschrijving( WP_Post $p ): string {
		$d = (string) get_post_meta( $p->ID, 'rank_math_description', true );
		if ( '' === $d ) {
			$d = has_excerpt( $p ) ? get_the_excerpt( $p ) : '';
		}
		return trim( wp_strip_all_tags( $d ) );
	}

	private function is_business( array $e ): bool {
		$types = (array) ( $e['@type'] ?? [] );
		foreach ( $types as $t ) {
			if ( preg_match( '/Organization|LocalBusiness|ProfessionalService|Store|Service$/', (string) $t ) && 'Service' !== $t ) {
				return true;
			}
		}
		return false;
	}

	public function schema( $data, $jsonld ) {
		if ( ! is_array( $data ) ) {
			return $data;
		}
		$s        = self::get();
		$org_id   = '';
		$has_org  = false;
		$diensten = $this->diensten();
		foreach ( $data as $k => $e ) {
			if ( ! is_array( $e ) || ! $this->is_business( $e ) ) {
				continue;
			}
			$org_id  = $e['@id'] ?? $org_id;
			$has_org = true;
			$tel    = $this->algemeen( 'telefoon' );
			$mail   = $this->algemeen( 'email' );
			if ( $tel && empty( $e['telephone'] ) ) {
				$e['telephone'] = $tel;
			}
			if ( $mail && empty( $e['email'] ) ) {
				$e['email'] = $mail;
			}
			$same = $this->socials();
			if ( $same ) {
				$e['sameAs'] = array_values( array_unique( array_merge( (array) ( $e['sameAs'] ?? [] ), $same ) ) );
			}
			if ( $s['omschrijving'] && empty( $e['description'] ) ) {
				$e['description'] = $s['omschrijving'];
			}
			if ( $s['werkgebied'] ) {
				$e['areaServed'] = array_map( function ( $g ) {
					return [ '@type' => 'AdministrativeArea', 'name' => $g ];
				}, (array) $s['werkgebied'] );
			}
			if ( $s['prijsklasse'] ) {
				$e['priceRange'] = $s['prijsklasse'];
			}
			if ( $s['lat'] && $s['lng'] ) {
				$e['geo'] = [ '@type' => 'GeoCoordinates', 'latitude' => (float) $s['lat'], 'longitude' => (float) $s['lng'] ];
			}
			if ( $s['openingstijden'] ) {
				$e['openingHoursSpecification'] = array_map( function ( $o ) {
					return [ '@type' => 'OpeningHoursSpecification', 'dayOfWeek' => (array) ( $o['dagen'] ?? [] ), 'opens' => $o['open'] ?? '', 'closes' => $o['dicht'] ?? '' ];
				}, (array) $s['openingstijden'] );
			}
			$kvk = $this->algemeen( 'kvk' );
			if ( $kvk ) {
				$e['identifier'] = [ '@type' => 'PropertyValue', 'propertyID' => 'KvK', 'value' => $kvk ];
			}
			if ( $diensten ) {
				$e['knowsAbout']      = wp_list_pluck( $diensten, 0 );
				$e['hasOfferCatalog'] = [
					'@type'           => 'OfferCatalog',
					'name'            => 'Diensten',
					'itemListElement' => array_map( function ( $d ) {
						return [ '@type' => 'Offer', 'itemOffered' => [ '@type' => 'Service', 'name' => $d[0], 'url' => $d[1] ] ];
					}, $diensten ),
				];
			}
			$data[ $k ] = $e;
		}

		// Geen bedrijfsentiteit in deze graph (bijv. schema uit voor dit berichttype): verwijs naar die van Rank Math.
		if ( ! $has_org ) {
			$org_id = home_url( '/#organization' );
		}

		// Dienstpagina: eigen Service-schema.
		if ( is_singular( $s['diensten_type'] ) ) {
			$p       = get_queried_object();
			$service = [
				'@type'       => 'Service',
				'@id'         => get_permalink( $p ) . '#service',
				'name'        => get_the_title( $p ),
				'url'         => get_permalink( $p ),
				'description' => $this->omschrijving( $p ),
				'serviceType' => get_the_title( $p ),
			];
			if ( $org_id ) {
				$service['provider'] = [ '@id' => $org_id ];
			}
			if ( $s['werkgebied'] ) {
				$service['areaServed'] = array_map( function ( $g ) {
					return [ '@type' => 'AdministrativeArea', 'name' => $g ];
				}, (array) $s['werkgebied'] );
			}
			$img = get_the_post_thumbnail_url( $p, 'large' );
			if ( $img ) {
				$service['image'] = $img;
			}
			$found = false;
			foreach ( $data as $k => $e ) {
				if ( is_array( $e ) && in_array( 'Service', (array) ( $e['@type'] ?? [] ), true ) ) {
					$data[ $k ] = array_merge( $service, array_filter( $e ) );
					$found      = true;
				}
			}
			if ( ! $found ) {
				$data['scrolla_service'] = $service;
			}
		}

		// Case: CreativeWork met opdrachtgever en dienst.
		if ( is_singular( $s['cases_type'] ) ) {
			$p    = get_queried_object();
			$work = [
				'@type'       => 'CreativeWork',
				'@id'         => get_permalink( $p ) . '#case',
				'name'        => get_the_title( $p ),
				'url'         => get_permalink( $p ),
				'description' => $this->omschrijving( $p ),
			];
			if ( $org_id ) {
				$work['creator'] = [ '@id' => $org_id ];
			}
			$klant = (string) get_post_meta( $p->ID, 'klant', true );
			if ( $klant ) {
				$work['sourceOrganization'] = [ '@type' => 'Organization', 'name' => $klant ];
			}
			$plaats = (string) get_post_meta( $p->ID, 'plaats', true );
			if ( $plaats ) {
				$work['locationCreated'] = [ '@type' => 'Place', 'name' => $plaats ];
			}
			$dienst = (string) get_post_meta( $p->ID, 'dienst', true );
			if ( $dienst ) {
				$work['genre'] = $dienst;
			}
			$img = get_the_post_thumbnail_url( $p, 'large' );
			if ( $img ) {
				$work['image'] = $img;
			}
			$data['scrolla_case'] = $work;
		}
		return $data;
	}

	/* ---------- llms.txt ---------- */

	public function llms_route(): void {
		$path = wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ); // phpcs:ignore
		if ( '/llms.txt' !== $path ) {
			return;
		}
		add_action( 'wp_loaded', function () {
			nocache_headers();
			header( 'Content-Type: text/plain; charset=utf-8' );
			header( 'X-Robots-Tag: noindex' );
			echo $this->llms(); // phpcs:ignore
			exit;
		} );
	}

	public function flush(): void {
		delete_transient( 'scrolla_llms' );
	}

	public function llms(): string {
		$cached = get_transient( 'scrolla_llms' );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}
		$s     = self::get();
		$naam  = $this->algemeen( 'bedrijfsnaam' ) ?: get_bloginfo( 'name' );
		$oms   = $s['omschrijving'] ?: get_bloginfo( 'description' );
		$lines = [ '# ' . $naam, '' ];
		if ( $oms ) {
			$lines[] = '> ' . $oms;
			$lines[] = '';
		}
		$adres = trim( implode( ', ', array_filter( [ $this->algemeen( 'adres' ), trim( $this->algemeen( 'postcode' ) . ' ' . $this->algemeen( 'plaats' ) ) ] ) ) );
		$feit  = array_filter( [
			$adres ? 'Adres: ' . $adres : '',
			$s['werkgebied'] ? 'Werkgebied: ' . implode( ', ', (array) $s['werkgebied'] ) : '',
			$this->algemeen( 'telefoon' ) ? 'Telefoon: ' . $this->algemeen( 'telefoon' ) : '',
			$this->algemeen( 'email' ) ? 'E-mail: ' . $this->algemeen( 'email' ) : '',
			$this->algemeen( 'kvk' ) ? 'KvK: ' . $this->algemeen( 'kvk' ) : '',
			'Website: ' . home_url( '/' ),
		] );
		foreach ( $feit as $f ) {
			$lines[] = '- ' . $f;
		}
		$lines[] = '';

		$diensten = $this->diensten();
		if ( $diensten ) {
			$lines[] = '## Diensten';
			$lines[] = '';
			foreach ( $diensten as $d ) {
				$lines[] = '- [' . $d[0] . '](' . $d[1] . ')' . ( $d[2] ? ': ' . $d[2] : '' );
			}
			$lines[] = '';
		}

		if ( post_type_exists( $s['cases_type'] ) ) {
			$cases = get_posts( [ 'post_type' => $s['cases_type'], 'numberposts' => 30 ] );
			if ( $cases ) {
				$lines[] = '## Cases';
				$lines[] = '';
				foreach ( $cases as $p ) {
					$bits = array_filter( [ get_post_meta( $p->ID, 'dienst', true ), get_post_meta( $p->ID, 'plaats', true ) ] );
					$o    = $this->omschrijving( $p );
					$lines[] = '- [' . get_the_title( $p ) . '](' . get_permalink( $p ) . ')' . ( $bits ? ' (' . implode( ', ', $bits ) . ')' : '' ) . ( $o ? ': ' . $o : '' );
				}
				$lines[] = '';
			}
		}

		$pages = get_posts( [ 'post_type' => 'page', 'numberposts' => 30, 'orderby' => 'menu_order title', 'order' => 'ASC', 'post_status' => 'publish' ] );
		$pages = array_filter( $pages, function ( $p ) {
			return 'noindex' !== get_post_meta( $p->ID, 'rank_math_robots', true ) && ! in_array( 'noindex', (array) get_post_meta( $p->ID, 'rank_math_robots', true ), true );
		} );
		if ( $pages ) {
			$lines[] = '## Pagina\'s';
			$lines[] = '';
			foreach ( $pages as $p ) {
				$o       = $this->omschrijving( $p );
				$lines[] = '- [' . get_the_title( $p ) . '](' . get_permalink( $p ) . ')' . ( $o ? ': ' . $o : '' );
			}
			$lines[] = '';
		}

		$posts = get_posts( [ 'post_type' => 'post', 'numberposts' => 20 ] );
		if ( $posts ) {
			$lines[] = '## Artikelen';
			$lines[] = '';
			foreach ( $posts as $p ) {
				$o       = $this->omschrijving( $p );
				$lines[] = '- [' . get_the_title( $p ) . '](' . get_permalink( $p ) . ')' . ( $o ? ': ' . $o : '' );
			}
			$lines[] = '';
		}

		$same = $this->socials();
		if ( $same ) {
			$lines[] = '## Elders online';
			$lines[] = '';
			foreach ( $same as $u ) {
				$lines[] = '- ' . $u;
			}
			$lines[] = '';
		}
		if ( $s['llms_extra'] ) {
			$lines[] = trim( $s['llms_extra'] );
			$lines[] = '';
		}
		$out = html_entity_decode( implode( "\n", $lines ), ENT_QUOTES, 'UTF-8' );
		set_transient( 'scrolla_llms', $out, DAY_IN_SECONDS );
		return $out;
	}

	/* ---------- REST ---------- */

	public function rest(): void {
		// Rank Math-instellingen lezen en per sleutel bijwerken (alleen opties rank-math-options-*).
		register_rest_route( 'scrolla/v1', '/seo/rankmath', [
			[
				'methods'             => 'GET',
				'callback'            => function ( WP_REST_Request $r ) {
					$opt = sanitize_key( (string) $r->get_param( 'option' ) );
					if ( 0 !== strpos( $opt, 'rank-math-options-' ) ) {
						return new WP_Error( 'ongeldig', 'Alleen rank-math-options-*.', [ 'status' => 400 ] );
					}
					$all = (array) get_option( $opt, [] );
					$f   = (string) $r->get_param( 'filter' );
					return $f ? array_filter( $all, function ( $k ) use ( $f ) {
						return false !== strpos( $k, $f );
					}, ARRAY_FILTER_USE_KEY ) : $all;
				},
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
			],
			[
				'methods'             => 'POST',
				'callback'            => function ( WP_REST_Request $r ) {
					$p   = (array) $r->get_json_params();
					$opt = sanitize_key( (string) ( $p['option'] ?? '' ) );
					if ( 0 !== strpos( $opt, 'rank-math-options-' ) || empty( $p['set'] ) || ! is_array( $p['set'] ) ) {
						return new WP_Error( 'ongeldig', 'Geef option (rank-math-options-*) en set {sleutel: waarde}.', [ 'status' => 400 ] );
					}
					$all = (array) get_option( $opt, [] );
					foreach ( $p['set'] as $k => $v ) {
						$all[ sanitize_key( $k ) ] = is_array( $v ) ? map_deep( $v, 'sanitize_text_field' ) : sanitize_text_field( (string) $v );
					}
					update_option( $opt, $all );
					return array_intersect_key( $all, $p['set'] );
				},
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
			],
		] );
		register_rest_route( 'scrolla/v1', '/seo', [
			[
				'methods'             => 'GET',
				'callback'            => function () {
					return self::get();
				},
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
			],
			[
				'methods'             => 'POST',
				'callback'            => function ( WP_REST_Request $r ) {
					$in  = (array) $r->get_json_params();
					$cur = self::get();
					foreach ( $in as $k => $v ) {
						if ( ! array_key_exists( $k, $cur ) ) {
							continue;
						}
						if ( in_array( $k, [ 'werkgebied', 'sameas' ], true ) ) {
							$cur[ $k ] = array_values( array_filter( array_map( 'sanitize_text_field', (array) $v ) ) );
						} elseif ( 'openingstijden' === $k ) {
							$cur[ $k ] = array_map( function ( $o ) {
								return [
									'dagen' => array_map( 'sanitize_text_field', (array) ( $o['dagen'] ?? [] ) ),
									'open'  => sanitize_text_field( $o['open'] ?? '' ),
									'dicht' => sanitize_text_field( $o['dicht'] ?? '' ),
								];
							}, (array) $v );
						} elseif ( 'llms_extra' === $k || 'omschrijving' === $k ) {
							$cur[ $k ] = sanitize_textarea_field( (string) $v );
						} else {
							$cur[ $k ] = sanitize_text_field( (string) $v );
						}
					}
					update_option( self::OPTION, $cur, false );
					$this->flush();
					return $cur;
				},
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
			],
		] );
	}
}

new Scrolla_SEO();
