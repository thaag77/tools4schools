<?php
/**
 * sync.php – speichert den Lernstand der Tools auf dem Server (als Textdatei).
 * Läuft überall, wo PHP verfügbar ist – mit oder ohne WordPress.
 *
 * Speicherort:
 *   - innerhalb von WordPress:  wp-content/uploads/tools4schools/
 *     (dieser Ordner bleibt bei Plugin-Updates erhalten)
 *   - sonst:                     ./daten/  neben dieser Datei
 *
 * Passwort: Standard ist T4S_STANDARD_PASSWORT. Es kann in den Einstellungen der App
 * geändert werden; dann steht nur noch ein Hash in daten/config.php.
 */

const T4S_STANDARD_PASSWORT = 'sumimasen';
const T4S_MAX_GROESSE       = 1048576;  // 1 MB pro Lernstand
const T4S_MAX_FEHLVERSUCHE  = 5;        // danach Sperre …
const T4S_SPERRE_SEKUNDEN   = 900;      // … für 15 Minuten

header( 'Content-Type: application/json; charset=utf-8' );
header( 'Cache-Control: no-store' );
header( 'X-Content-Type-Options: nosniff' );

function t4s_antwort( $daten, $status = 200 ) {
	http_response_code( $status );
	echo json_encode( $daten, JSON_UNESCAPED_UNICODE );
	exit;
}

/* ---------- Datenordner ---------- */
function t4s_ordner() {
	$pfad = str_replace( '\\', '/', __DIR__ );
	$pos  = strpos( $pfad, '/wp-content/plugins/' );
	$dir  = false !== $pos ? substr( $pfad, 0, $pos ) . '/wp-content/uploads/tools4schools' : __DIR__ . '/daten';
	if ( ! is_dir( $dir ) && ! @mkdir( $dir, 0755, true ) ) {
		t4s_antwort( array( 'ok' => false, 'fehler' => 'Datenordner kann nicht angelegt werden.' ), 500 );
	}
	// zusätzlicher Schutz gegen direkten Aufruf
	if ( ! file_exists( "$dir/.htaccess" ) ) {
		@file_put_contents( "$dir/.htaccess", "Require all denied\nDeny from all\n" );
	}
	if ( ! file_exists( "$dir/index.html" ) ) {
		@file_put_contents( "$dir/index.html", '' );
	}
	return $dir;
}

/* Textdateien beginnen mit einer PHP-Sperrzeile: direkt aufgerufen zeigen sie nichts. */
const T4S_SPERRZEILE = "<?php exit; ?>\n";

function t4s_lesen( $datei ) {
	if ( ! is_file( $datei ) ) {
		return null;
	}
	$inhalt = file_get_contents( $datei );
	if ( 0 === strpos( $inhalt, T4S_SPERRZEILE ) ) {
		$inhalt = substr( $inhalt, strlen( T4S_SPERRZEILE ) );
	}
	$daten = json_decode( $inhalt, true );
	return is_array( $daten ) ? $daten : null;
}

function t4s_schreiben( $datei, $daten ) {
	$tmp = $datei . '.' . bin2hex( random_bytes( 4 ) ) . '.tmp';
	$ok  = false !== file_put_contents( $tmp, T4S_SPERRZEILE . json_encode( $daten, JSON_UNESCAPED_UNICODE ), LOCK_EX );
	return $ok && rename( $tmp, $datei );
}

/* Vor jedem Überschreiben eine Kopie ablegen (höchstens eine pro 10 Minuten, die letzten 50 bleiben). */
function t4s_sichern( $dir, $app, $datei ) {
	$ordner = "$dir/sicherung";
	if ( ! is_dir( $ordner ) && ! @mkdir( $ordner, 0755, true ) ) {
		return;
	}
	$alle = glob( "$ordner/stand-$app-*.json.php" ) ?: array();
	sort( $alle );
	$letzte = end( $alle );
	if ( $letzte && time() - filemtime( $letzte ) < 600 ) {
		return;
	}
	@copy( $datei, "$ordner/stand-$app-" . gmdate( 'Ymd-His' ) . '.json.php' );
	$alle = glob( "$ordner/stand-$app-*.json.php" ) ?: array();
	sort( $alle );
	foreach ( array_slice( $alle, 0, max( 0, count( $alle ) - 50 ) ) as $weg ) {
		@unlink( $weg );
	}
}

/* ---------- Konfiguration (Passwort-Hash + Geheimnis für Anmelde-Token) ---------- */
function t4s_config( $dir ) {
	$cfg = t4s_lesen( "$dir/config.json.php" );
	if ( ! $cfg || empty( $cfg['hash'] ) || empty( $cfg['geheimnis'] ) ) {
		$cfg = array(
			'hash'      => password_hash( T4S_STANDARD_PASSWORT, PASSWORD_DEFAULT ),
			'geheimnis' => bin2hex( random_bytes( 32 ) ),
		);
		if ( ! t4s_schreiben( "$dir/config.json.php", $cfg ) ) {
			t4s_antwort( array( 'ok' => false, 'fehler' => 'Konfiguration kann nicht gespeichert werden.' ), 500 );
		}
	}
	return $cfg;
}

function t4s_token( $cfg ) {
	return hash_hmac( 'sha256', 'besitzer', $cfg['geheimnis'] );
}

/* ---------- Schutz vor Durchprobieren ---------- */
function t4s_ip() {
	return isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : 'unbekannt';
}
function t4s_gesperrt( $dir ) {
	$f = t4s_lesen( "$dir/fehlversuche.json.php" ) ?: array();
	$e = isset( $f[ t4s_ip() ] ) ? $f[ t4s_ip() ] : null;
	return $e && $e['n'] >= T4S_MAX_FEHLVERSUCHE && time() - $e['t'] < T4S_SPERRE_SEKUNDEN;
}
function t4s_fehlversuch( $dir, $zuruecksetzen = false ) {
	$f   = t4s_lesen( "$dir/fehlversuche.json.php" ) ?: array();
	$ip  = t4s_ip();
	$now = time();
	foreach ( $f as $k => $e ) {  // alte Einträge aufräumen
		if ( $now - $e['t'] > T4S_SPERRE_SEKUNDEN ) {
			unset( $f[ $k ] );
		}
	}
	if ( $zuruecksetzen ) {
		unset( $f[ $ip ] );
	} else {
		$n        = isset( $f[ $ip ] ) ? $f[ $ip ]['n'] + 1 : 1;
		$f[ $ip ] = array( 'n' => $n, 't' => $now );
	}
	t4s_schreiben( "$dir/fehlversuche.json.php", $f );
}

/* ---------- Anfrage ---------- */
if ( 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
	t4s_antwort( array( 'ok' => true, 'sync' => true ) );  // Lebenszeichen für die App
}
$req = json_decode( file_get_contents( 'php://input' ), true );
if ( ! is_array( $req ) || empty( $req['aktion'] ) ) {
	t4s_antwort( array( 'ok' => false, 'fehler' => 'Ungültige Anfrage.' ), 400 );
}

$dir = t4s_ordner();
$cfg = t4s_config( $dir );

switch ( $req['aktion'] ) {

	case 'ping':
		t4s_antwort( array( 'ok' => true, 'sync' => true ) );

	case 'login':
		if ( t4s_gesperrt( $dir ) ) {
			t4s_antwort( array( 'ok' => false, 'fehler' => 'Zu viele Fehlversuche. Bitte 15 Minuten warten.' ), 429 );
		}
		if ( ! isset( $req['passwort'] ) || ! password_verify( (string) $req['passwort'], $cfg['hash'] ) ) {
			t4s_fehlversuch( $dir );
			t4s_antwort( array( 'ok' => false, 'fehler' => 'Falsches Passwort.' ), 401 );
		}
		t4s_fehlversuch( $dir, true );
		t4s_antwort( array( 'ok' => true, 'token' => t4s_token( $cfg ) ) );
}

/* Ab hier nur mit gültigem Token */
if ( empty( $req['token'] ) || ! hash_equals( t4s_token( $cfg ), (string) $req['token'] ) ) {
	t4s_antwort( array( 'ok' => false, 'fehler' => 'Nicht angemeldet.' ), 401 );
}
$app = isset( $req['app'] ) ? (string) $req['app'] : '';
if ( ! preg_match( '/^[a-z0-9-]{1,40}$/', $app ) && 'passwort' !== $req['aktion'] ) {
	t4s_antwort( array( 'ok' => false, 'fehler' => 'Ungültiger App-Name.' ), 400 );
}
$datei = "$dir/stand-$app.json.php";

/* Versionsschutz: Eine ältere App-Fassung (andere Wort-Reihenfolge) bekommt einen neueren Stand nicht
   und darf ihn nicht überschreiben – sonst würden Gürtel falschen Wörtern zugeordnet. */
$version = isset( $req['version'] ) ? (int) $req['version'] : 0;
if ( 'laden' === $req['aktion'] || 'speichern' === $req['aktion'] ) {
	$vorhanden = t4s_lesen( $datei );
	$stand_version = ( $vorhanden && isset( $vorhanden['daten']['order'] ) ) ? (int) $vorhanden['daten']['order'] : 0;
	$neu_version   = isset( $req['daten']['order'] ) ? (int) $req['daten']['order'] : $version;
	if ( $stand_version > $version || ( 'speichern' === $req['aktion'] && $neu_version < $stand_version ) ) {
		t4s_antwort( array( 'ok' => false, 'fehler' => 'Veraltete App-Fassung – bitte Seite neu laden.' ), 426 );
	}
}

switch ( $req['aktion'] ) {

	case 'laden':
		$stand = t4s_lesen( $datei );
		t4s_antwort( array( 'ok' => true, 'stand' => $stand ? $stand['daten'] : null, 'aktualisiert' => $stand ? $stand['aktualisiert'] : null ) );

	case 'speichern':
		if ( ! isset( $req['daten'] ) || ! is_array( $req['daten'] ) ) {
			t4s_antwort( array( 'ok' => false, 'fehler' => 'Keine Daten.' ), 400 );
		}
		if ( strlen( json_encode( $req['daten'] ) ) > T4S_MAX_GROESSE ) {
			t4s_antwort( array( 'ok' => false, 'fehler' => 'Lernstand zu groß.' ), 413 );
		}
		$alt = t4s_lesen( $datei );
		// Nur überschreiben, wenn das Gerät den aktuellen Server-Stand kennt – sonst erst zusammenführen lassen.
		$basis = array_key_exists( 'basis', $req ) ? $req['basis'] : false;
		if ( $alt && ( false === $basis || (string) $basis !== (string) $alt['aktualisiert'] ) ) {
			t4s_antwort( array( 'ok' => false, 'fehler' => 'Neuerer Stand auf dem Server.', 'stand' => $alt['daten'], 'aktualisiert' => $alt['aktualisiert'] ), 409 );
		}
		if ( $alt ) {
			t4s_sichern( $dir, $app, $datei );
		}
		$zeit = isset( $req['aktualisiert'] ) ? (string) $req['aktualisiert'] : gmdate( 'c' );
		if ( $alt && $zeit === (string) $alt['aktualisiert'] ) {
			$zeit = gmdate( 'Y-m-d\TH:i:s' ) . substr( microtime(), 1, 4 ) . 'Z';
		}
		if ( ! t4s_schreiben( $datei, array( 'aktualisiert' => $zeit, 'daten' => $req['daten'] ) ) ) {
			t4s_antwort( array( 'ok' => false, 'fehler' => 'Speichern fehlgeschlagen.' ), 500 );
		}
		t4s_antwort( array( 'ok' => true, 'aktualisiert' => $zeit ) );

	case 'passwort':
		$neu = isset( $req['neu'] ) ? (string) $req['neu'] : '';
		if ( mb_strlen( $neu ) < 6 ) {
			t4s_antwort( array( 'ok' => false, 'fehler' => 'Das neue Passwort braucht mindestens 6 Zeichen.' ), 400 );
		}
		$cfg = array( 'hash' => password_hash( $neu, PASSWORD_DEFAULT ), 'geheimnis' => bin2hex( random_bytes( 32 ) ) );
		if ( ! t4s_schreiben( "$dir/config.json.php", $cfg ) ) {
			t4s_antwort( array( 'ok' => false, 'fehler' => 'Passwort konnte nicht gespeichert werden.' ), 500 );
		}
		t4s_antwort( array( 'ok' => true, 'token' => t4s_token( $cfg ) ) );
}

t4s_antwort( array( 'ok' => false, 'fehler' => 'Unbekannte Aktion.' ), 400 );
