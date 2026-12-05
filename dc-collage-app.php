<?php
/**
 * Plugin Name: DC Collage App
 * Description: Editor di collage a strisce e griglia (foto e video, JPG e MP4 per Instagram) riservato agli utenti registrati. Pagina: /dcollage/ · Shortcode: [dc_collage_link]
 * Version: 1.10.1
 * Author: Davide Capucci
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Text Domain: dc-collage-app
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class DC_Collage_App {
	const VERSION     = '1.10.1';
	const LANGS       = array( 'en' => 'en_US', 'it' => 'it_IT', 'de' => 'de_DE', 'fr' => 'fr_FR', 'es' => 'es_ES', 'pt' => 'pt_BR' );
	const LANG_NAMES  = array( 'en' => 'English', 'it' => 'Italiano', 'de' => 'Deutsch', 'fr' => 'Français', 'es' => 'Español', 'pt' => 'Português' );
	/** Pagine (slug) che seguono la lingua dell'utente: app + pagine di Ultimate Member. */
	const LANG_PATHS  = array( 'dcollage', 'collage-app', 'accedi', 'sign-in', 'register', 'account', 'user', 'password-reset', 'logout', 'members' );
	const SLUG        = 'dcollage';
	const OLD_SLUG    = 'collage-app'; // vecchio indirizzo: si porta al nuovo con un reindirizzamento.
	const META        = 'dc_collage_models';
	const MAX_MODELS  = 50;
	const MAX_BYTES   = 400000; // circa 400 KB per utente, al massimo.
	const NS          = 'dc-collage/v1';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'migrate_slug' ), 5 );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render_app' ), 1 );
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_shortcode( 'dc_collage_link', array( __CLASS__, 'shortcode_link' ) );
		register_activation_hook( __FILE__, array( __CLASS__, 'activate' ) );
		add_filter( 'locale', array( __CLASS__, 'filter_locale' ), 20 );
		add_action( 'template_redirect', array( __CLASS__, 'um_pages_setup' ), 2 );
		add_filter( 'gettext_ultimate-member', array( __CLASS__, 'um_gettext' ), 10, 2 );
		add_shortcode( 'dc_language_switcher', array( __CLASS__, 'switcher_html' ) );
		add_action(
			'wp_logout',
			function () {
				setcookie( 'dc_persist', '', time() - HOUR_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
			}
		);
	}

	/** Rinomina la pagina esistente da /collage-app/ a /dcollage/ (una sola volta; i sotto-indirizzi login e signup la seguono). */
	public static function migrate_slug() {
		if ( get_option( 'dc_collage_slug_migrated' ) === self::SLUG ) {
			return;
		}
		$id   = (int) get_option( 'dc_collage_page_id' );
		$page = $id ? get_post( $id ) : get_page_by_path( self::OLD_SLUG );
		if ( $page && 'page' === $page->post_type && ! $page->post_parent && self::OLD_SLUG === $page->post_name && ! get_page_by_path( self::SLUG ) ) {
			wp_update_post( array( 'ID' => $page->ID, 'post_name' => self::SLUG ) );
			update_option( 'dc_collage_page_id', $page->ID );
		}
		update_option( 'dc_collage_slug_migrated', self::SLUG );
	}

	/** Crea la pagina /dcollage/ se non esiste. */
	public static function activate() {
		self::migrate_slug();
		$page = get_page_by_path( self::SLUG );
		if ( ! $page ) {
			$id = wp_insert_post(
				array(
					'post_title'   => 'Collage App',
					'post_name'    => self::SLUG,
					'post_status'  => 'publish',
					'post_type'    => 'page',
					'post_content' => '<!-- La pagina viene sostituita dall\'app DC Collage. -->',
				)
			);
			if ( $id && ! is_wp_error( $id ) ) {
				update_option( 'dc_collage_page_id', $id );
			}
		} else {
			update_option( 'dc_collage_page_id', $page->ID );
		}
	}

	private static function page_id() {
		$id = (int) get_option( 'dc_collage_page_id' );
		if ( ! $id ) {
			$p  = get_page_by_path( self::SLUG );
			if ( ! $p ) {
				$p = get_page_by_path( self::OLD_SLUG );
			}
			$id = $p ? $p->ID : 0;
		}
		return $id;
	}

	private static function link( $key, $fallback ) {
		if ( function_exists( 'um_get_core_page' ) ) {
			$u = um_get_core_page( $key );
			if ( $u ) {
				return $u;
			}
		}
		return $fallback;
	}

	/** Mostra l'app a tutto schermo al posto del tema. */
	public static function maybe_render_app() {
		$pid = self::page_id();
		if ( ! $pid || ! is_page( $pid ) ) {
			return;
		}
		$app_url = get_permalink( $pid );

		// Pagina personale: mai in cache (né il reindirizzamento al login, né l'app).
		nocache_headers();
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		do_action( 'litespeed_control_set_nocache', 'dc-collage-app: pagina personale' );

		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( DC_Collage_PWA::auth_url( 'sign-in' ) );
			exit;
		}

		// Accesso "permanente" (1 anno) per gli utenti dell'app: l'icona sul telefono apre subito l'app.
		if ( empty( $_COOKIE['dc_persist'] ) && ! current_user_can( 'edit_posts' ) ) {
			add_action(
				'set_logged_in_cookie',
				function ( $value ) {
					$_COOKIE[ LOGGED_IN_COOKIE ] = $value; // il nonce REST deve usare la nuova sessione
				}
			);
			wp_set_auth_cookie( get_current_user_id(), true, is_ssl() );
			setcookie( 'dc_persist', '1', time() + YEAR_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
		}

		$user   = wp_get_current_user();
		$avatar = get_avatar_url( $user->ID, array( 'size' => 96 ) );
		$cfg    = array(
			'rest'  => esc_url_raw( rest_url( self::NS . '/' ) ),
			'nonce' => wp_create_nonce( 'wp_rest' ),
			'lang'  => self::current_lang(),
			'icon'  => DC_Collage_PWA::icon_urls()['192'],
			'luts'  => plugins_url( 'luts/', __FILE__ ), // LUT ufficiali (Log → Rec.709), caricate solo quando servono.
			'user'  => array(
				'name'   => $user->display_name,
				'avatar' => $avatar,
			),
			'links' => array(
				'profile' => function_exists( 'um_user_profile_url' ) ? um_user_profile_url( $user->ID ) : get_edit_profile_url( $user->ID ),
				'account' => self::link( 'account', get_edit_profile_url( $user->ID ) ),
				'home'    => home_url( '/' ),
				'logout'  => add_query_arg( 'redirect_to', rawurlencode( DC_Collage_PWA::auth_url( 'sign-in', false ) ), self::link( 'logout', wp_logout_url( DC_Collage_PWA::auth_url( 'sign-in', false ) ) ) ),
			),
		);

		$body = file_get_contents( __DIR__ . '/app.html' );
		$icon = get_site_icon_url( 192 );

		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		echo '<!doctype html><html lang="' . esc_attr( self::current_lang() ) . '"><head><meta charset="utf-8">';
		echo '<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">';
		echo '<meta name="robots" content="noindex,nofollow">';
		echo '<title>' . esc_html( DC_Collage_PWA::opts()['name'] ) . '</title>';
		echo DC_Collage_PWA::head_tags(); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<style>html,body{margin:0;background:#16171c}img{max-width:100%}</style>';
		echo '<script>window.DCCOLLAGE=' . wp_json_encode( $cfg ) . ';</script>';
		echo DC_Collage_PWA::sw_script(); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '</head><body>';
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput -- file statico del plugin.
		echo '</body></html>';
		exit;
	}

	/* ---------------- REST: modelli dell'utente ---------------- */

	public static function register_routes() {
		$auth = function () {
			return is_user_logged_in();
		};
		register_rest_route(
			self::NS,
			'/models',
			array(
				array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'rest_list' ), 'permission_callback' => $auth ),
				array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_save' ), 'permission_callback' => $auth ),
			)
		);
		register_rest_route(
			self::NS,
			'/lang',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_lang' ),
				'permission_callback' => $auth,
			)
		);
		register_rest_route(
			self::NS,
			'/models/(?P<id>[a-zA-Z0-9_-]{1,40})',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( __CLASS__, 'rest_delete' ),
				'permission_callback' => $auth,
			)
		);
	}

	private static function get_models( $uid ) {
		$m = get_user_meta( $uid, self::META, true );
		return is_array( $m ) ? $m : array();
	}

	private static function out( $models ) {
		return rest_ensure_response( array( 'models' => array_values( $models ) ) );
	}

	public static function rest_list() {
		return self::out( self::get_models( get_current_user_id() ) );
	}

	public static function rest_save( WP_REST_Request $req ) {
		$uid    = get_current_user_id();
		$models = self::get_models( $uid );
		$p      = $req->get_json_params();

		$name = isset( $p['name'] ) ? sanitize_text_field( wp_unslash( $p['name'] ) ) : '';
		$name = mb_substr( $name, 0, 40 );
		if ( '' === $name ) {
			return new WP_Error( 'dc_invalid', 'Il modello deve avere un nome.', array( 'status' => 400 ) );
		}
		$cfg = isset( $p['cfg'] ) && is_array( $p['cfg'] ) ? $p['cfg'] : null;
		if ( ! $cfg ) {
			return new WP_Error( 'dc_invalid', 'Modello non valido.', array( 'status' => 400 ) );
		}
		// La configurazione è solo dati (numeri, testi, colori): la ripuliamo e ne limitiamo il peso.
		$cfg_json = wp_json_encode( $cfg );
		if ( ! $cfg_json || strlen( $cfg_json ) > 60000 ) {
			return new WP_Error( 'dc_limit', 'Modello troppo grande.', array( 'status' => 400 ) );
		}
		$cfg = json_decode( $cfg_json, true );

		$thumb = isset( $p['thumb'] ) ? (string) $p['thumb'] : '';
		if ( 0 !== strpos( $thumb, 'data:image/jpeg;base64,' ) || strlen( $thumb ) > 40000 ) {
			$thumb = '';
		}

		$id = isset( $p['id'] ) ? preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $p['id'] ) : '';
		if ( '' === $id || ! isset( $models[ $id ] ) ) {
			if ( count( $models ) >= self::MAX_MODELS ) {
				return new WP_Error( 'dc_limit_count', 'Template limit reached.', array( 'status' => 400 ) );
			}
			$id = 'm' . strtolower( wp_generate_password( 10, false, false ) );
		}

		$models[ $id ] = array(
			'id'      => $id,
			'name'    => $name,
			'savedAt' => (int) round( microtime( true ) * 1000 ),
			'thumb'   => $thumb,
			'cfg'     => $cfg,
		);

		if ( strlen( wp_json_encode( $models ) ) > self::MAX_BYTES ) {
			return new WP_Error( 'dc_limit', 'Spazio modelli esaurito: elimina qualche modello.', array( 'status' => 400 ) );
		}
		update_user_meta( $uid, self::META, $models );
		return self::out( $models );
	}

	public static function rest_lang( WP_REST_Request $req ) {
		$l = (string) $req->get_param( 'lang' );
		if ( ! isset( self::LANGS[ $l ] ) ) {
			return new WP_Error( 'dc_invalid', 'Unknown language.', array( 'status' => 400 ) );
		}
		update_user_meta( get_current_user_id(), 'locale', self::LANGS[ $l ] );
		return rest_ensure_response( array( 'lang' => $l ) );
	}

	/* ---------------- Lingua ---------------- */

	private static function request_path_slug() {
		$path = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH );
		$path = trim( $path, '/' );
		$home = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		if ( $home && 0 === strpos( $path, $home ) ) {
			$path = trim( substr( $path, strlen( $home ) ), '/' );
		}
		$first = strtok( $path, '/' );
		return false === $first ? '' : $first;
	}

	/** Indirizzo attuale della pagina dell'app (segue le modifiche fatte da WordPress). */
	public static function app_slug() {
		$id = (int) get_option( 'dc_collage_page_id' );
		if ( $id ) {
			$uri = get_page_uri( $id );
			if ( $uri ) {
				return $uri;
			}
		}
		return self::SLUG;
	}

	private static function is_lang_request() {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return false;
		}
		$slug = self::request_path_slug();
		if ( in_array( strtolower( $slug ), self::LANG_PATHS, true ) || strtolower( $slug ) === strtolower( strtok( self::app_slug(), '/' ) ) ) {
			return true;
		}
		// Chiamate REST dell'app e invii dei moduli UM via AJAX.
		return 'wp-json' === $slug || wp_doing_ajax();
	}

	private static function from_locale( $loc ) {
		$k = array_search( $loc, self::LANGS, true );
		if ( $k ) {
			return $k;
		}
		$two = strtolower( substr( (string) $loc, 0, 2 ) );
		return isset( self::LANGS[ $two ] ) ? $two : '';
	}

	/** Lingua scelta: link ?dc_lang, profilo utente, cookie, lingua del browser, inglese. */
	public static function current_lang() {
		static $cache = null, $busy = false;
		if ( null !== $cache ) {
			return $cache;
		}
		if ( $busy ) {
			return 'en';
		}
		$busy = true;
		$lang = '';
		$uid  = ( function_exists( 'wp_get_current_user' ) && did_action( 'plugins_loaded' ) ) ? get_current_user_id() : 0;

		if ( isset( $_GET['dc_lang'] ) && isset( self::LANGS[ $_GET['dc_lang'] ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$lang = sanitize_key( $_GET['dc_lang'] ); // phpcs:ignore WordPress.Security.NonceVerification
			if ( ! headers_sent() ) {
				setcookie( 'dc_lang', $lang, time() + YEAR_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), false );
			}
			if ( $uid ) {
				update_user_meta( $uid, 'locale', self::LANGS[ $lang ] );
			}
		}
		if ( ! $lang && $uid ) {
			$lang = self::from_locale( get_user_meta( $uid, 'locale', true ) );
		}
		if ( ! $lang && isset( $_COOKIE['dc_lang'] ) && isset( self::LANGS[ $_COOKIE['dc_lang'] ] ) ) {
			$lang = sanitize_key( $_COOKIE['dc_lang'] );
		}
		if ( ! $lang && ! empty( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ) {
			foreach ( explode( ',', (string) $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) as $part ) {
				$two = strtolower( substr( trim( $part ), 0, 2 ) );
				if ( isset( self::LANGS[ $two ] ) ) {
					$lang = $two;
					break;
				}
			}
		}
		$busy  = false;
		$cache = $lang ? $lang : 'en';
		return $cache;
	}

	public static function filter_locale( $loc ) {
		static $in = false;
		if ( $in || ! self::is_lang_request() ) {
			return $loc;
		}
		$in  = true;
		$out = self::LANGS[ self::current_lang() ];
		$in  = false;
		return $out;
	}

	private static function is_um_page() {
		if ( ! function_exists( 'um_is_core_page' ) ) {
			return false;
		}
		foreach ( array( 'login', 'register', 'account', 'user', 'password-reset', 'logout', 'members' ) as $k ) {
			if ( um_is_core_page( $k ) ) {
				return true;
			}
		}
		return false;
	}

	/** Pagine di Ultimate Member: niente cache (cambiano con lingua e utente), stile del sito, selettore lingua. */
	public static function um_pages_setup() {
		if ( ! self::is_um_page() ) {
			return;
		}
		nocache_headers();
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		do_action( 'litespeed_control_set_nocache', 'dc-collage-app: pagine utente multilingua' );
		add_action( 'wp_head', array( __CLASS__, 'print_um_css' ), 99 );
		add_filter( 'the_content', array( __CLASS__, 'append_switcher' ), 99 );
		add_filter(
			'body_class',
			function ( $c ) {
				if ( DC_Collage_PWA::opts()['hide_bar'] ) {
					$c[] = 'dc-hide-bar'; // nasconde la barra mobile del sito (si rimette da Impostazioni → Collage App)
				}
				return $c;
			}
		);
		add_filter( 'the_title', array( __CLASS__, 'translate_title' ), 10, 2 );
		add_filter( 'document_title_parts', array( __CLASS__, 'translate_doc_title' ) );
	}

	const TITLES = array(
		'login'          => array( 'en' => 'Log in', 'it' => 'Accedi', 'de' => 'Anmelden', 'fr' => 'Connexion', 'es' => 'Acceder', 'pt' => 'Entrar' ),
		'register'       => array( 'en' => 'Sign up', 'it' => 'Registrati', 'de' => 'Registrieren', 'fr' => 'Inscription', 'es' => 'Registro', 'pt' => 'Cadastro' ),
		'account'        => array( 'en' => 'Account', 'it' => 'Account', 'de' => 'Konto', 'fr' => 'Compte', 'es' => 'Cuenta', 'pt' => 'Conta' ),
		'user'           => array( 'en' => 'Profile', 'it' => 'Profilo', 'de' => 'Profil', 'fr' => 'Profil', 'es' => 'Perfil', 'pt' => 'Perfil' ),
		'password-reset' => array( 'en' => 'Reset password', 'it' => 'Reimposta password', 'de' => 'Passwort zurücksetzen', 'fr' => 'Réinitialiser le mot de passe', 'es' => 'Restablecer contraseña', 'pt' => 'Redefinir senha' ),
		'members'        => array( 'en' => 'Members', 'it' => 'Membri', 'de' => 'Mitglieder', 'fr' => 'Membres', 'es' => 'Miembros', 'pt' => 'Membros' ),
	);

	private static function title_for_page( $post_id ) {
		if ( ! function_exists( 'UM' ) ) {
			return null;
		}
		foreach ( self::TITLES as $key => $names ) {
			if ( (int) UM()->options()->get( 'core_' . $key ) === (int) $post_id ) {
				return $names[ self::current_lang() ];
			}
		}
		return null;
	}

	public static function translate_title( $title, $post_id = 0 ) {
		$t = $post_id ? self::title_for_page( $post_id ) : null;
		return $t ? $t : $title;
	}

	public static function translate_doc_title( $parts ) {
		$t = self::title_for_page( get_queried_object_id() );
		if ( $t ) {
			$parts['title'] = $t;
		}
		return $parts;
	}

	public static function append_switcher( $content ) {
		if ( ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		return '<div class="dc-um-wrap">' . $content . self::switcher_html() . '</div>';
	}

	public static function switcher_html() {
		$cur  = self::current_lang();
		$html = '<nav class="dc-langs" aria-label="Language">';
		foreach ( self::LANG_NAMES as $k => $name ) {
			$url   = add_query_arg( 'dc_lang', $k );
			$html .= '<a href="' . esc_url( $url ) . '" hreflang="' . esc_attr( $k ) . '" lang="' . esc_attr( $k ) . '"' . ( $k === $cur ? ' class="on" aria-current="true"' : '' ) . '>' . esc_html( $name ) . '</a>';
		}
		return $html . '</nav>';
	}

	public static function print_um_css() {
		$css = file_get_contents( __DIR__ . '/um-style.css' );
		if ( $css ) {
			echo '<style id="dc-um-style">' . $css . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput -- file statico del plugin.
		}
	}

	/** Traduzioni proprie per le frasi di Ultimate Member che non hanno un pacchetto ufficiale (italiano, portoghese) o che arrivano dal database in inglese. */
	public static function um_gettext( $translation, $text ) {
		static $map = null;
		$lang = self::current_lang();
		if ( 'en' === $lang ) {
			return $translation;
		}
		if ( null === $map ) {
			$file = __DIR__ . '/um-strings.php';
			$map  = file_exists( $file ) ? include $file : array();
		}
		if ( isset( $map[ $text ][ $lang ] ) && ( $translation === $text || in_array( $lang, array( 'it', 'pt' ), true ) ) ) {
			return $map[ $text ][ $lang ];
		}
		return $translation;
	}

	public static function rest_delete( WP_REST_Request $req ) {
		$uid    = get_current_user_id();
		$models = self::get_models( $uid );
		unset( $models[ $req['id'] ] );
		update_user_meta( $uid, self::META, $models );
		return self::out( $models );
	}

	/* ---------------- Shortcode per pulsante/link nel sito ---------------- */

	public static function shortcode_link( $atts ) {
		$a   = shortcode_atts( array( 'text' => 'Apri Collage App' ), $atts );
		$url = get_permalink( self::page_id() );
		if ( ! $url ) {
			return '';
		}
		return '<a class="dc-collage-link elementor-button" href="' . esc_url( $url ) . '">' . esc_html( $a['text'] ) . '</a>';
	}
}

DC_Collage_App::init();
require_once __DIR__ . '/pwa.php';
require_once __DIR__ . '/profile.php';
