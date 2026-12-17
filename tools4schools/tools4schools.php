<?php
/**
 * Plugin Name:       Tools4Schools
 * Description:       Stellt Unterrichts-Tools (Blockprogrammierung, PAP-Editor, Japanisch-Karteikasten, Englisch-Uhrzeiten …) bereit. Übersicht mit dem Shortcode [tools4schools] (oder [tools]), ein einzelnes Tool eingebettet mit [tool datei="…"].
 * Version:           1.27.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Thomas Haag
 * Update URI:        https://github.com/thaag77/tools4schools
 * License:           GPL-2.0-or-later
 * Text Domain:       tools4schools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'T4S_PLUGIN_VERSION', '1.27.0' );
define( 'T4S_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'T4S_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Bekannte Tools mit Beschreibung und Symbol.
 * Weitere .html-Dateien im Ordner "apps" werden automatisch erkannt
 * (Name = <title> der Datei).
 */
function t4s_bekannte() {
	return array(
		'Blockprogrammierung'    => array(
			'name'  => 'Blockprogrammierung',
			'text'  => 'Programme aus Blöcken zusammenbauen und als Python-Code ansehen.',
			'icon'  => '🧩',
			'farbe' => '#232c3d',
		),
		'PAP-Editor'             => array(
			'name'  => 'PAP-Editor',
			'text'  => 'Programmablaufpläne zeichnen und bearbeiten.',
			'icon'  => '◇',
			'farbe' => '#232c3d',
		),
		'Japanisch-Karteikasten' => array(
			'name'  => 'Shoshin',
			'text'  => 'Japanisch lernen: 840 Wörter in 20 Paketen plus Starterpaket mit Begrüßungen, nach dem Karteikasten-Prinzip – mit Beispielsätzen und Eselsbrücken –, dazu 21 Grammatik-Lektionen, Kana-Tabellen und Kana-Quiz.',
			'icon'  => '日',
			'farbe' => '#9e2a22',
		),
		'Englisch-Uhrzeiten'     => array(
			'name'  => 'Englisch: Uhrzeiten',
			'text'  => 'Uhrzeiten auf Englisch lesen, sagen und stellen – mit Spieluhr, Regeln und Übungen in 4 Stufen.',
			'icon'  => '🕒',
			'farbe' => '#232c3d',
		),
	);
}

/**
 * Alle Tools im Ordner "apps" einsammeln.
 *
 * @return array slug => [name, text, icon, farbe, url]
 */
function t4s_liste() {
	$bekannt = t4s_bekannte();
	$liste   = array();
	$dateien = glob( T4S_PLUGIN_DIR . 'apps/*.html' );
	if ( ! $dateien ) {
		return $liste;
	}
	sort( $dateien, SORT_NATURAL | SORT_FLAG_CASE );

	foreach ( $dateien as $pfad ) {
		$slug = basename( $pfad, '.html' );
		if ( isset( $bekannt[ $slug ] ) ) {
			$info = $bekannt[ $slug ];
		} else {
			$name = $slug;
			$kopf = file_get_contents( $pfad, false, null, 0, 4096 );
			if ( $kopf && preg_match( '#<title>([^<]+)</title>#i', $kopf, $m ) ) {
				$name = trim( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ) );
			}
			$info = array(
				'name'  => $name,
				'text'  => '',
				'icon'  => mb_substr( $name, 0, 1 ),
				'farbe' => '#232c3d',
			);
		}
		// ?v=… sorgt dafür, dass Browser nach einem Update die neue Fassung laden statt einer zwischengespeicherten
		$info['url']    = T4S_PLUGIN_URL . 'apps/' . rawurlencode( $slug ) . '.html?v=' . T4S_PLUGIN_VERSION . '-' . filemtime( $pfad );
		$liste[ $slug ] = $info;
	}

	// Bekannte Tools in fester Reihenfolge zuerst.
	$sortiert = array();
	foreach ( array_keys( $bekannt ) as $slug ) {
		if ( isset( $liste[ $slug ] ) ) {
			$sortiert[ $slug ] = $liste[ $slug ];
			unset( $liste[ $slug ] );
		}
	}
	return $sortiert + $liste;
}

/** Stylesheet nur registrieren; geladen wird es erst, wenn ein Shortcode vorkommt. */
function t4s_styles_registrieren() {
	wp_register_style( 't4s', T4S_PLUGIN_URL . 'assets/tools.css', array(), T4S_PLUGIN_VERSION );
}
add_action( 'wp_enqueue_scripts', 't4s_styles_registrieren' );

/**
 * [tools4schools] (bzw. [tools]) – Übersicht aller Tools als Kacheln.
 * Attribute:
 *   fenster="neu"    (Standard) öffnet ein Tool in einem neuen Tab
 *   fenster="gleich" öffnet es im selben Tab
 */
function t4s_shortcode_uebersicht( $atts ) {
	$atts = shortcode_atts( array( 'fenster' => 'neu' ), $atts, 'tools4schools' );
	wp_enqueue_style( 't4s' );

	$liste = t4s_liste();
	if ( empty( $liste ) ) {
		return '<p>Keine Tools gefunden. Lege .html-Dateien in den Ordner <code>apps</code> des Plugins.</p>';
	}

	$ziel = ( 'gleich' === $atts['fenster'] ) ? '' : ' target="_blank" rel="noopener"';

	$html = '<div class="tools-grid">';
	foreach ( $liste as $tool ) {
		$html .= sprintf(
			'<a class="tools-kachel" href="%1$s"%2$s>'
			. '<span class="tools-icon" style="background:%3$s">%4$s</span>'
			. '<span class="tools-name">%5$s</span>'
			. '%6$s'
			. '<span class="tools-oeffnen">Öffnen →</span>'
			. '</a>',
			esc_url( $tool['url'] ),
			$ziel,
			esc_attr( $tool['farbe'] ),
			esc_html( $tool['icon'] ),
			esc_html( $tool['name'] ),
			$tool['text'] ? '<span class="tools-text">' . esc_html( $tool['text'] ) . '</span>' : ''
		);
	}
	$html .= '</div>';
	return $html;
}
add_shortcode( 'tools4schools', 't4s_shortcode_uebersicht' );
add_shortcode( 'tools', 't4s_shortcode_uebersicht' ); // alter Name, damit bestehende Seiten weiter funktionieren

/**
 * [tool datei="Japanisch-Karteikasten" hoehe="850"] – ein Tool direkt in die Seite einbetten.
 */
function t4s_shortcode_einzeln( $atts ) {
	$atts = shortcode_atts(
		array(
			'datei' => '',
			'hoehe' => '850',
		),
		$atts,
		'tool'
	);
	wp_enqueue_style( 't4s' );

	$slug  = sanitize_file_name( preg_replace( '/\.html$/i', '', $atts['datei'] ) );
	$liste = t4s_liste();
	if ( ! isset( $liste[ $slug ] ) ) {
		return '<p>Tool „' . esc_html( $atts['datei'] ) . '“ nicht gefunden. Verfügbar: '
			. esc_html( implode( ', ', array_keys( $liste ) ) ) . '</p>';
	}
	$tool  = $liste[ $slug ];
	$hoehe = max( 300, absint( $atts['hoehe'] ) );

	return sprintf(
		'<div class="tools-einbettung"><iframe src="%1$s" title="%2$s" style="height:%3$dpx" loading="lazy"></iframe>'
		. '<a class="tools-vollbild" href="%1$s" target="_blank" rel="noopener">Im eigenen Fenster öffnen ↗</a></div>',
		esc_url( $tool['url'] ),
		esc_attr( $tool['name'] ),
		$hoehe
	);
}
add_shortcode( 'tool', 't4s_shortcode_einzeln' );

/** Hilfeseite im Backend unter Werkzeuge → Unterrichts-Tools. */
function t4s_admin_menue() {
	add_management_page( 'Tools4Schools', 'Tools4Schools', 'edit_posts', 'tools4schools', 't4s_admin_seite' );
}
add_action( 'admin_menu', 't4s_admin_menue' );

function t4s_admin_seite() {
	$liste = t4s_liste();
	echo '<div class="wrap"><h1>Tools4Schools</h1>';
	echo '<p>Von Thomas Haag · Version ' . esc_html( T4S_PLUGIN_VERSION ) . '</p>';
	echo '<p><strong>Lernstand-Abgleich:</strong> Der Japanisch-Karteikasten speichert den Stand von „Thomas“ über <code>apps/sync.php</code> in <code>wp-content/uploads/tools4schools/</code>. Dieser Ordner bleibt bei Updates erhalten. Das Passwort lässt sich in der App unter Einstellungen ändern.</p>';
	printf(
		'<p><strong>Eigene Startseite ohne Theme</strong> (ohne Menü, Kopfbereich und Slider): <a href="%1$s" target="_blank" rel="noopener">%1$s</a></p>',
		esc_url( t4s_startseite_url() )
	);
	echo '<p>Füge auf einer beliebigen Seite den Shortcode <code>[tools4schools]</code> ein (der alte Shortcode <code>[tools]</code> funktioniert weiterhin). Dort erscheinen alle Tools als Kacheln.</p>';
	echo '<p>Mit <code>[tools4schools fenster="gleich"]</code> öffnen sich die Tools im selben Tab statt in einem neuen.</p>';
	echo '<p>Ein einzelnes Tool direkt in eine Seite einbetten: <code>[tool datei="Name" hoehe="850"]</code></p>';
	echo '<h2>Verfügbare Tools</h2><table class="widefat striped"><thead><tr><th>Tool</th><th>Shortcode zum Einbetten</th><th>Direktlink</th></tr></thead><tbody>';
	foreach ( $liste as $slug => $tool ) {
		printf(
			'<tr><td>%1$s</td><td><code>[tool datei="%2$s"]</code></td><td><a href="%3$s" target="_blank" rel="noopener">öffnen ↗</a></td></tr>',
			esc_html( $tool['name'] ),
			esc_html( $slug ),
			esc_url( $tool['url'] )
		);
	}
	echo '</tbody></table>';
	echo '<p style="margin-top:1em">Neue Tools: einfach eine weitere .html-Datei in den Plugin-Ordner <code>wp-content/plugins/tools4schools/apps/</code> legen. Sie erscheint dann automatisch.</p>';
	echo '</div>';
}

/** Link "Anleitung" in der Plugin-Liste. */
function t4s_plugin_links( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'tools.php?page=tools4schools' ) ) . '">Anleitung</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 't4s_plugin_links' );

/* ------------------------------------------------------------------
 * Automatische Updates über GitHub
 * WordPress fragt regelmäßig das neueste Release von
 * github.com/thaag77/tools4schools ab. Ist dort eine höhere
 * Version als installiert, erscheint "Update verfügbar" – mit
 * aktivierten automatischen Updates installiert WordPress es selbst.
 * ------------------------------------------------------------------ */
define( 'T4S_GITHUB_REPO', 'thaag77/tools4schools' );

/** Neuestes Release von GitHub holen (6 Stunden zwischengespeichert). */
function t4s_github_release( $neu_laden = false ) {
	$cache = get_site_transient( 't4s_github_release' );
	if ( ! $neu_laden && is_array( $cache ) ) {
		return $cache;
	}
	$antwort = wp_remote_get(
		'https://api.github.com/repos/' . T4S_GITHUB_REPO . '/releases/latest',
		array(
			'timeout' => 10,
			'headers' => array(
				'Accept'     => 'application/vnd.github+json',
				'User-Agent' => 'WordPress-Plugin-Tools4Schools',
			),
		)
	);
	if ( is_wp_error( $antwort ) || 200 !== wp_remote_retrieve_response_code( $antwort ) ) {
		set_site_transient( 't4s_github_release', array(), HOUR_IN_SECONDS ); // bei Fehlern später erneut versuchen
		return array();
	}
	$daten = json_decode( wp_remote_retrieve_body( $antwort ), true );
	$paket = '';
	if ( ! empty( $daten['assets'] ) ) {
		foreach ( $daten['assets'] as $asset ) {
			if ( 'tools4schools.zip' === $asset['name'] ) {
				$paket = $asset['browser_download_url'];
			}
		}
	}
	$release = array(
		'version' => isset( $daten['tag_name'] ) ? ltrim( $daten['tag_name'], 'vV' ) : '',
		'paket'   => $paket,
		'seite'   => isset( $daten['html_url'] ) ? $daten['html_url'] : 'https://github.com/' . T4S_GITHUB_REPO,
		'notiz'   => isset( $daten['body'] ) ? $daten['body'] : '',
		'datum'   => isset( $daten['published_at'] ) ? $daten['published_at'] : '',
	);
	set_site_transient( 't4s_github_release', $release, 6 * HOUR_IN_SECONDS );
	return $release;
}

/** Update in die WordPress-Update-Liste eintragen. */
function t4s_update_pruefen( $transient ) {
	if ( empty( $transient ) || ! is_object( $transient ) ) {
		return $transient;
	}
	$basis   = plugin_basename( __FILE__ );
	$release = t4s_github_release();
	$eintrag = (object) array(
		'id'          => 'github.com/' . T4S_GITHUB_REPO,
		'slug'        => 'tools4schools',
		'plugin'      => $basis,
		'new_version' => T4S_PLUGIN_VERSION,
		'url'         => 'https://github.com/' . T4S_GITHUB_REPO,
		'package'     => '',
	);
	if ( ! empty( $release['version'] ) && ! empty( $release['paket'] )
		&& version_compare( $release['version'], T4S_PLUGIN_VERSION, '>' ) ) {
		$eintrag->new_version = $release['version'];
		$eintrag->package     = $release['paket'];
		$eintrag->url         = $release['seite'];
		$transient->response[ $basis ] = $eintrag;
	} else {
		// "kein Update" melden – nötig, damit der Schalter für automatische Updates erscheint
		$transient->no_update[ $basis ] = $eintrag;
	}
	return $transient;
}
add_filter( 'pre_set_site_transient_update_plugins', 't4s_update_pruefen' );

/** Infos für das Fenster "Details ansehen". */
function t4s_update_details( $ergebnis, $aktion, $args ) {
	if ( 'plugin_information' !== $aktion || empty( $args->slug ) || 'tools4schools' !== $args->slug ) {
		return $ergebnis;
	}
	$release = t4s_github_release();
	return (object) array(
		'name'          => 'Tools4Schools',
		'slug'          => 'tools4schools',
		'version'       => ! empty( $release['version'] ) ? $release['version'] : T4S_PLUGIN_VERSION,
		'author'        => 'Thomas Haag',
		'homepage'      => 'https://github.com/' . T4S_GITHUB_REPO,
		'download_link' => ! empty( $release['paket'] ) ? $release['paket'] : '',
		'last_updated'  => ! empty( $release['datum'] ) ? $release['datum'] : '',
		'requires'      => '5.8',
		'requires_php'  => '7.4',
		'sections'      => array(
			'description' => 'Unterrichts-Tools für die Schule. Übersicht mit dem Shortcode [tools4schools].',
			'changelog'   => ! empty( $release['notiz'] ) ? nl2br( esc_html( $release['notiz'] ) ) : '',
		),
	);
}
add_filter( 'plugins_api', 't4s_update_details', 10, 3 );

/** Nach einem Update den Zwischenspeicher leeren. */
function t4s_update_fertig( $upgrader, $optionen ) {
	if ( isset( $optionen['type'], $optionen['plugins'] ) && 'plugin' === $optionen['type']
		&& in_array( plugin_basename( __FILE__ ), (array) $optionen['plugins'], true ) ) {
		delete_site_transient( 't4s_github_release' );
	}
}
add_action( 'upgrader_process_complete', 't4s_update_fertig', 10, 2 );

/** Link "Nach Updates suchen" in der Plugin-Liste. */
function t4s_update_link( $links, $datei ) {
	if ( plugin_basename( __FILE__ ) === $datei && current_user_can( 'update_plugins' ) ) {
		$url     = wp_nonce_url( admin_url( 'plugins.php?t4s_update_check=1' ), 't4s_update_check' );
		$links[] = '<a href="' . esc_url( $url ) . '">Nach Updates suchen</a>';
	}
	return $links;
}
add_filter( 'plugin_row_meta', 't4s_update_link', 10, 2 );

function t4s_update_jetzt_pruefen() {
	if ( isset( $_GET['t4s_update_check'] ) && current_user_can( 'update_plugins' ) ) {
		check_admin_referer( 't4s_update_check' );
		delete_site_transient( 't4s_github_release' );
		delete_site_transient( 'update_plugins' );
		wp_safe_redirect( admin_url( 'plugins.php' ) );
		exit;
	}
}
add_action( 'admin_init', 't4s_update_jetzt_pruefen' );


/* ------------------------------------------------------------------
 * Eigene Startseite ohne Theme
 * Erreichbar unter  https://deine-seite.de/tools4schools/
 * (oder https://deine-seite.de/?tools4schools=1).
 * Die Seite wird komplett vom Plugin ausgegeben – ohne Kopfbereich,
 * Menü, Slider (z. B. LayerSlider) oder Fußzeile des Themes.
 * ------------------------------------------------------------------ */
function t4s_startseite_url() {
	return get_option( 'permalink_structure' ) ? home_url( '/tools4schools/' ) : add_query_arg( 'tools4schools', '1', home_url( '/' ) );
}

function t4s_rewrite() {
	add_rewrite_rule( '^tools4schools/?$', 'index.php?tools4schools=1', 'top' );
	// Nach einem (automatischen) Update die Adressregeln einmalig neu aufbauen.
	if ( get_option( 't4s_rewrite_version' ) !== T4S_PLUGIN_VERSION ) {
		flush_rewrite_rules( false );
		update_option( 't4s_rewrite_version', T4S_PLUGIN_VERSION );
	}
}
add_action( 'init', 't4s_rewrite' );

function t4s_query_vars( $vars ) {
	$vars[] = 'tools4schools';
	return $vars;
}
add_filter( 'query_vars', 't4s_query_vars' );

function t4s_aktivieren() {
	t4s_rewrite();
	flush_rewrite_rules( false );
}
register_activation_hook( __FILE__, 't4s_aktivieren' );
register_deactivation_hook( __FILE__, 'flush_rewrite_rules' );

function t4s_startseite_ausgeben() {
	if ( ! get_query_var( 'tools4schools' ) ) {
		return;
	}
	status_header( 200 );
	nocache_headers();
	header( 'Content-Type: text/html; charset=utf-8' );
	echo t4s_startseite_html();
	exit;
}
add_action( 'template_redirect', 't4s_startseite_ausgeben', 0 );

function t4s_startseite_html() {
	$kacheln = '';
	foreach ( t4s_liste() as $tool ) {
		$kacheln .= sprintf(
			'<a class="tool" href="%1$s"><span class="icon" style="background:%2$s">%3$s</span><h2>%4$s</h2>%5$s<span class="open">Öffnen →</span></a>',
			esc_url( $tool['url'] ),
			esc_attr( $tool['farbe'] ),
			esc_html( $tool['icon'] ),
			esc_html( $tool['name'] ),
			$tool['text'] ? '<p>' . esc_html( $tool['text'] ) . '</p>' : ''
		);
	}
	if ( '' === $kacheln ) {
		$kacheln = '<p>Noch keine Tools vorhanden.</p>';
	}
	$site = esc_html( get_bloginfo( 'name' ) );
	$home = esc_url( home_url( '/' ) );

	return '<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Tools4Schools</title>
<style>
  :root{--kinari:#e7dec9;--card:#f4eee0;--sumi:#2a2622;--muted:#6f675a;--line:#cdbfa2;--ai:#1f2f4a;--shu:#a8402a}
  *{box-sizing:border-box}
  body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Helvetica,Arial,sans-serif;color:var(--sumi);background:var(--kinari)}
  header{background:var(--ai);color:#ece6d8;border-bottom:4px solid var(--shu)}
  .head{max-width:1000px;margin:0 auto;padding:1.6rem 1.5rem}
  h1{margin:0;font-size:1.7rem;font-weight:600;letter-spacing:.02em}
  .sub{color:#b8bfcc;margin-top:.3rem}
  main{max-width:1000px;margin:0 auto;padding:2rem 1.5rem;display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:1rem}
  a.tool{display:flex;flex-direction:column;gap:.5rem;text-decoration:none;color:inherit;background:var(--card);border:1px solid var(--line);border-left:5px solid var(--ai);border-radius:4px;padding:1.3rem 1.2rem}
  a.tool:hover{border-color:var(--sumi)}
  a.tool:focus-visible{outline:2px solid var(--shu);outline-offset:2px}
  .icon{width:44px;height:44px;border-radius:4px;color:#ece6d8;display:grid;place-items:center;font-size:1.3rem;font-weight:700}
  h2{margin:.3rem 0 0;font-size:1.12rem;font-weight:600}
  p{margin:0;color:var(--muted);font-size:.93rem;line-height:1.45}
  .open{margin-top:auto;padding-top:.6rem;font-size:.9rem;font-weight:600}
  footer{text-align:center;color:var(--muted);font-size:.82rem;padding:0 1.5rem 2rem}
  footer a{color:inherit}
</style>
</head>
<body>
<header><div class="head"><h1>Tools4Schools</h1><div class="sub">Unterrichts-Tools – ein Tool auswählen, um es zu öffnen.</div></div></header>
<main>' . $kacheln . '</main>
<footer><a href="' . $home . '">← zurück zu ' . $site . '</a> · Tools4Schools von Thomas Haag</footer>
</body>
</html>';
}
