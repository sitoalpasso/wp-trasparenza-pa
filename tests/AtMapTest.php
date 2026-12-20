<?php
/**
 * Mappa dei link della sezione (at_map) e riga ATmap del robots.
 *
 * Righe di collaudo T-203..T-207.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa\Tests;

use TrasparenzaPa\AtMap;
use TrasparenzaPa\Avvio;
use TrasparenzaPa\Blocco;
use TrasparenzaPa\CartellaSito;
use TrasparenzaPa\ControlloRobots;
use TrasparenzaPa\PaginaPubblica;
use TrasparenzaPa\Permessi;
use TrasparenzaPa\SchermataMappaLink;
use TrasparenzaPa\VecchiIndirizzi;
use WP_UnitTestCase;

use const TrasparenzaPa\FILE_ALBERATURA;
use const TrasparenzaPa\FILE_AT_MAP;
use const TrasparenzaPa\SEZIONE;

/**
 * Il file dice dove sta ogni voce del modello dell'Autorita, ed esce solo se lo schema lo accetta.
 */
class AtMapTest extends WP_UnitTestCase {

	/**
	 * Cartella temporanea delle prove.
	 *
	 * @var string
	 */
	private $cartella;

	/**
	 * Albero vero, sezione registrata, chi amministra la sezione corrente.
	 */
	public function set_up(): void {
		parent::set_up();

		if ( ! Avvio::registrata() ) {
			\Conformita_Core_Sezioni::azzera();
			Avvio::azzera();
			update_option( 'active_plugins', array( plugin_basename( \TrasparenzaPa\FILE_PRINCIPALE ) ) );
			Avvio::esegui();
		}

		PaginaPubblica::fissa_file( FILE_ALBERATURA );
		PaginaPubblica::da_init();

		$this->cartella = get_temp_dir() . 'trasparenza-at-map-' . wp_generate_password( 8, false ) . '/';
		wp_mkdir_p( $this->cartella );
		AtMap::fissa( null, $this->cartella );
		ControlloRobots::fissa_file( $this->cartella . 'robots.txt' );

		$utente = self::factory()->user->create( array( 'role' => 'administrator' ) );
		get_user_by( 'id', $utente )->add_cap( Permessi::AMMINISTRAZIONE );
		wp_set_current_user( $utente );
	}

	/**
	 * Niente lasciato in giro.
	 */
	public function tear_down(): void {
		global $wpdb;

		remove_all_filters( 'query' );
		$wpdb->suppress_errors( false );
		Blocco::rilascia();
		AtMap::fissa( null );
		ControlloRobots::fissa_file( null );
		$this->set_permalink_structure( '' );
		delete_option( VecchiIndirizzi::OPZIONE_SEZIONE );
		delete_option( AtMap::OPZIONE_DATA );
		delete_option( AtMap::OPZIONE_ROBOTS );
		delete_option( AtMap::OPZIONE_REGOLA );
		array_map( 'unlink', (array) glob( $this->cartella . '*' ) );
		rmdir( $this->cartella );
		PaginaPubblica::fissa_file( __DIR__ . '/dati/albero-finto.json' );
		PaginaPubblica::da_init();

		parent::tear_down();
	}

	/**
	 * La pagina della sezione, scelta, con gli indirizzi belli e la regola scritta.
	 *
	 * @param string $slug Nome della pagina nell'indirizzo.
	 * @return int
	 */
	private function sezione( string $slug = 'amministrazione-trasparente' ): int {
		$this->set_permalink_structure( '/%postname%/' );

		$pagina = (int) self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_name'    => $slug,
				'post_title'   => 'Amministrazione trasparente',
				'post_content' => '[amministrazione_trasparente]',
			)
		);

		update_option( VecchiIndirizzi::OPZIONE_SEZIONE, (string) $pagina );
		AtMap::da_init();
		AtMap::da_wp_loaded();

		return $pagina;
	}

	/**
	 * La mappa generata, decodificata.
	 *
	 * @return array<string, string>
	 */
	private function mappa(): array {
		$json = AtMap::mappa_json();

		$this->assertIsString( $json, is_wp_error( $json ) ? $json->get_error_message() : '' );

		return json_decode( $json, true );
	}

	/**
	 * Una corrispondenza cambiata, scritta accanto a una copia dello schema.
	 *
	 * @param callable $cambia Riceve e restituisce i dati del file.
	 */
	private function corrispondenza( callable $cambia ): void {
		$dati = json_decode( (string) file_get_contents( FILE_AT_MAP ), true );
		$dati = $cambia( $dati );

		copy( dirname( FILE_AT_MAP ) . '/' . $dati['schema'], $this->cartella . $dati['schema'] );
		file_put_contents( $this->cartella . 'at-map.json', (string) wp_json_encode( $dati ) );
		AtMap::fissa( $this->cartella . 'at-map.json', $this->cartella );
	}

	/**
	 * T-203: la mappa e valida, ha le voci del modello per le amministrazioni e ogni indirizzo porta alla voce giusta.
	 */
	public function test_t203_mappa_valida(): void {
		$this->sezione();

		$mappa   = $this->mappa();
		$modello = json_decode( (string) substr( (string) file_get_contents( __DIR__ . '/dati/at-map/urlmap-c1.v2.0.json' ), 3 ), true );
		$voci    = json_decode( (string) file_get_contents( FILE_AT_MAP ), true )['voci'];

		$this->assertTrue( AtMap::valida( (string) wp_json_encode( $mappa ) ) );
		$this->assertSame( $modello['$schema'], $mappa['$schema'] );
		$this->assertSame( wp_date( 'd/m/Y' ), $mappa['data_ultima_modifica'] );

		// Le chiavi del modello ufficiale, piu il 23-bis che lo schema ammette.
		$attese = array_merge( array_keys( $modello ), array( 'controlli_attivita_economiche' ) );
		sort( $attese );
		$chiavi = array_keys( $mappa );
		sort( $chiavi );
		$this->assertSame( $attese, $chiavi );
		$this->assertCount( 78, $mappa );

		// Le voci dell'albero fuori dal modello non compaiono.
		foreach ( array( 'burocrazia_zero', 'benessere_organizzativo', 'piano_della_performance', 'IBAN_e_pagamenti_informatici', 'personale_non_tempo_indeterminato' ) as $fuori ) {
			$this->assertArrayNotHasKey( $fuori, $mappa );
		}

		// Ogni indirizzo apre la pagina della sezione sulla voce della corrispondenza.
		foreach ( $voci as $chiave => $voce ) {
			$this->go_to( $mappa[ $chiave ] );
			$this->assertTrue( is_page(), $chiave );
			$this->assertSame( $voce, PaginaPubblica::voce_chiesta( wp_unslash( $_GET ) ), $chiave ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- lettura della richiesta di prova.
		}

		// I nomi cambiati, e lo scambio dei nuclei di valutazione.
		$this->assertStringContainsString( 'voce=nuclei_di_valutazione', $mappa['organismi_indipendenti_valutazione'] );
		$this->assertStringContainsString( 'voce=nuclei_valutazione_investimenti_pubblici', $mappa['nuclei_di_valutazione'] );
		$this->assertStringContainsString( 'voce=titolari_incarichi_dirigenziali_non_generali', $mappa['titolari_incarichi_dirigenziali'] );
		$this->assertStringContainsString( 'voce=piano_triennale_prevenzione_corruzione_e_trasparenza', $mappa['piao_yyyy'] );
		$this->assertSame( get_permalink( (int) get_option( VecchiIndirizzi::OPZIONE_SEZIONE ) ), $mappa['amministrazione_trasparente'] );
	}

	/**
	 * T-204: senza pagina della sezione, o con una corrispondenza che lo schema rifiuta, il file non esce e la bacheca lo dice.
	 */
	public function test_t204_mappa_che_non_esce(): void {
		// Senza pagina della sezione.
		$this->assertSame( 'trasparenza_at_map_sezione', AtMap::mappa_json()->get_error_code() );
		$this->go_to( add_query_arg( AtMap::PARAMETRO, '1', home_url( '/' ) ) );
		$this->assertNull( AtMap::chiesto() );
		$this->assertStringContainsString( 'non è scelta la pagina della sezione', implode( ' ', AtMap::problemi() ) );
		ob_start();
		AtMap::mostra_avvisi();
		$this->assertSame( '', (string) ob_get_clean(), 'La sezione non ancora scelta la dice la schermata della mappa, non ogni pagina della bacheca.' );

		$this->sezione();
		$this->assertIsString( AtMap::mappa_json() );

		// Una voce del modello senza voce dell'albero.
		$this->corrispondenza(
			static function ( array $dati ): array {
				$dati['voci']['atti_generali'] = 'voce_che_non_esiste';

				return $dati;
			}
		);
		$this->assertSame( 'trasparenza_at_map_voce', AtMap::mappa_json()->get_error_code() );

		// Una voce del modello mancante: lo schema la chiede.
		$this->corrispondenza(
			static function ( array $dati ): array {
				unset( $dati['voci']['atti_generali'] );

				return $dati;
			}
		);
		$this->assertSame( 'trasparenza_at_map_difforme', AtMap::mappa_json()->get_error_code() );

		// Una voce di un'altra variante: il file vale per due e quindi per nessuna.
		$this->corrispondenza(
			static function ( array $dati ): array {
				$dati['voci']['IBAN_e_pagamenti_informatici'] = 'IBAN_e_pagamenti_informatici';

				return $dati;
			}
		);
		$this->assertSame( 'trasparenza_at_map_difforme', AtMap::mappa_json()->get_error_code() );
		$this->go_to( home_url( '/at_map.json' ) );
		$this->assertNull( AtMap::chiesto(), 'Un file che lo schema rifiuta non esce.' );
		ob_start();
		AtMap::mostra_avvisi();
		$this->assertStringContainsString( 'class="notice notice-warning trasparenza-at-map"', (string) ob_get_clean() );

		// Lo schema cambiato dopo la dichiarazione della sua impronta.
		$this->corrispondenza(
			static function ( array $dati ): array {
				return $dati;
			}
		);
		file_put_contents( $this->cartella . 'urlmap-v2.0.schema.json', "\n", FILE_APPEND );
		AtMap::fissa( $this->cartella . 'at-map.json', $this->cartella );
		$this->assertSame( 'trasparenza_at_map_guasta', AtMap::mappa_json()->get_error_code() );

		// La corrispondenza scritta male.
		file_put_contents( $this->cartella . 'at-map.json', '{"formato": 2}' );
		AtMap::fissa( $this->cartella . 'at-map.json', $this->cartella );
		$this->assertSame( 'trasparenza_at_map_guasta', AtMap::mappa_json()->get_error_code() );
	}

	/**
	 * T-205: l'indirizzo nella cartella principale con gli indirizzi belli, il parametro altrimenti; un file vero lo si dice.
	 */
	public function test_t205_indirizzo(): void {
		$this->sezione();

		$this->assertSame( home_url( '/at_map.json' ), AtMap::indirizzo() );
		$this->go_to( home_url( '/at_map.json' ) );
		$this->assertSame( AtMap::mappa_json(), AtMap::chiesto()['corpo'] );
		$this->assertSame( 'application/json', AtMap::chiesto()['tipo'] );
		$this->assertSame( array(), AtMap::problemi() );

		// Un altro valore del parametro non e la mappa.
		$this->go_to( add_query_arg( AtMap::PARAMETRO, '2', home_url( '/' ) ) );
		$this->assertNull( AtMap::chiesto() );

		// Indirizzi che passano da index.php: il parametro, e l'avviso.
		$this->set_permalink_structure( '/index.php/%postname%/' );
		$this->assertSame( add_query_arg( AtMap::PARAMETRO, '1', home_url( '/' ) ), AtMap::indirizzo() );
		$this->assertStringContainsString( 'index.php', implode( ' ', AtMap::problemi() ) );

		// Indirizzi semplici: il parametro porta alla stessa mappa.
		$this->set_permalink_structure( '' );
		$this->assertSame( add_query_arg( AtMap::PARAMETRO, '1', home_url( '/' ) ), AtMap::indirizzo() );
		$this->go_to( AtMap::indirizzo() );
		$this->assertSame( AtMap::mappa_json(), AtMap::chiesto()['corpo'] );

		// Un file vero con lo stesso nome nella cartella del sito.
		$this->set_permalink_structure( '/%postname%/' );
		file_put_contents( $this->cartella . 'at_map.json', '{}' );
		$this->assertStringContainsString( 'c\'è già un file at_map.json', implode( ' ', AtMap::problemi() ) );
	}

	/**
	 * T-205: la data di ultima modifica cambia solo quando cambia il contenuto.
	 */
	public function test_t205_data_di_ultima_modifica(): void {
		$pagina = $this->sezione();

		$this->assertSame( wp_date( 'd/m/Y' ), $this->mappa()['data_ultima_modifica'] );

		// Stesso contenuto, data di un altro giorno: resta quella.
		$salvata         = get_option( AtMap::OPZIONE_DATA );
		$salvata['data'] = '01/12/2026';
		update_option( AtMap::OPZIONE_DATA, $salvata, false );
		$this->assertSame( '01/12/2026', $this->mappa()['data_ultima_modifica'] );
		$this->assertSame( '01/12/2026', $this->mappa()['data_ultima_modifica'] );

		// La pagina della sezione cambia indirizzo: cambia la mappa, e la data.
		wp_update_post(
			array(
				'ID'        => $pagina,
				'post_name' => 'trasparenza',
			)
		);
		$mappa = $this->mappa();
		$this->assertStringContainsString( '/trasparenza/', $mappa['amministrazione_trasparente'] );
		$this->assertSame( wp_date( 'd/m/Y' ), $mappa['data_ultima_modifica'] );

		// Scrittura della data fallita: niente mappa, perche domani la data sarebbe di nuovo nuova.
		global $wpdb;

		delete_option( AtMap::OPZIONE_DATA );
		$wpdb->suppress_errors( true );
		add_filter(
			'query',
			static function ( $sql ) {
				return str_contains( (string) $sql, AtMap::OPZIONE_DATA ) && 1 === preg_match( '/\A\s*(INSERT|UPDATE)/', (string) $sql ) ? 'SELECT 1 FROM tabella_inesistente_per_prova' : $sql;
			}
		);
		$this->assertSame( 'trasparenza_at_map_data', AtMap::mappa_json()->get_error_code() );
		$this->go_to( home_url( '/at_map.json' ) );
		$this->assertNull( AtMap::chiesto() );
		$this->assertStringContainsString( 'non si è potuta conservare', implode( ' ', AtMap::problemi() ) );
		remove_all_filters( 'query' );
		$this->assertIsString( AtMap::mappa_json() );

		// Lettura della data fallita: niente mappa, non una data inventata.
		$wpdb->suppress_errors( true );
		add_filter(
			'query',
			static function ( $sql ) {
				return str_contains( (string) $sql, AtMap::OPZIONE_DATA ) && 0 === strpos( ltrim( (string) $sql ), 'SELECT' ) ? 'SELECT 1 FROM tabella_inesistente_per_prova' : $sql;
			}
		);
		$this->assertWPError( AtMap::mappa_json() );
		remove_all_filters( 'query' );
	}

	/**
	 * T-206: la riga ATmap compare solo se accesa e se la mappa esce; con un robots scritto a mano, l'avviso con la riga.
	 */
	public function test_t206_riga_atmap(): void {
		$this->sezione();

		$this->assertStringNotContainsString( 'ATmap', (string) ControlloRobots::testo(), 'Spenta all\'inizio.' );

		update_option( AtMap::OPZIONE_ROBOTS, '1' );
		$this->assertStringContainsString( "\nATmap: " . home_url( '/at_map.json' ) . "\n", (string) ControlloRobots::testo() );
		$this->assertStringStartsWith( 'http', substr( AtMap::riga(), strlen( 'ATmap: ' ) ), 'Indirizzo assoluto.' );
		$this->assertSame( array(), AtMap::problemi() );

		// Mappa che non esce: niente riga.
		delete_option( VecchiIndirizzi::OPZIONE_SEZIONE );
		$this->assertStringNotContainsString( 'ATmap', (string) ControlloRobots::testo() );
		$this->sezione( 'altra-sezione' );

		// Un robots.txt scritto a mano: il componente non lo cambia, la bacheca da la riga da copiare.
		file_put_contents( $this->cartella . 'robots.txt', "User-agent: *\nDisallow:\n" );
		$this->assertStringNotContainsString( 'ATmap', (string) ControlloRobots::testo() );
		$this->assertStringContainsString( 'Aggiungerci questa riga: ' . AtMap::riga(), implode( ' ', AtMap::problemi() ) );

		// Con la riga copiata, l'avviso sparisce.
		file_put_contents( $this->cartella . 'robots.txt', "User-agent: *\nDisallow:\n\n" . AtMap::riga() . "\n" );
		$this->assertSame( array(), AtMap::problemi() );
	}

	/**
	 * T-207: la schermata dice dove sta la mappa e accende la riga con permesso, nonce, registro e controllo del conflitto.
	 */
	public function test_t207_schermata(): void {
		$this->sezione();

		$schermata = SchermataMappaLink::schermata();
		$this->assertStringContainsString( esc_url( home_url( '/at_map.json' ) ), $schermata );
		$this->assertStringContainsString( 'La mappa esce, valida', $schermata );

		$invia = static function ( array $campi ): array {
			return SchermataMappaLink::salva( array_merge( array( '_wpnonce' => wp_create_nonce( SchermataMappaLink::AZIONE ) ), $campi ) );
		};

		$this->assertSame( 'nonce', SchermataMappaLink::salva( array( '_wpnonce' => 'sbagliato' ) )['codice'] );
		$this->assertSame( 'dati', $invia( array( SchermataMappaLink::CAMPO => '1' ) )['codice'] );
		$this->assertSame(
			'conflitto',
			$invia(
				array(
					SchermataMappaLink::CAMPO          => '1',
					SchermataMappaLink::CAMPO_PARTENZA => '1',
				)
			)['codice']
		);
		$this->assertFalse( AtMap::riga_accesa() );

		$this->assertSame(
			'salvato',
			$invia(
				array(
					SchermataMappaLink::CAMPO          => '1',
					SchermataMappaLink::CAMPO_PARTENZA => '0',
				)
			)['codice']
		);
		$this->assertTrue( AtMap::riga_accesa() );
		$this->assertStringContainsString( 'checked', SchermataMappaLink::schermata() );

		$this->assertSame( 'salvato', $invia( array( SchermataMappaLink::CAMPO_PARTENZA => '1' ) )['codice'] );
		$this->assertFalse( AtMap::riga_accesa() );

		// Il registro che non accetta il cambio: niente cambia.
		global $wpdb;

		$tabella = $wpdb->prefix . 'conformita_core_registro';
		$wpdb->suppress_errors( true );
		add_filter(
			'query',
			static function ( $sql ) use ( $tabella ) {
				return 0 === strpos( ltrim( (string) $sql ), 'INSERT INTO `' . $tabella . '`' ) ? 'INSERT INTO `' . $tabella . '_inesistente` VALUES (1)' : $sql;
			}
		);
		$this->assertSame(
			'registro',
			$invia(
				array(
					SchermataMappaLink::CAMPO          => '1',
					SchermataMappaLink::CAMPO_PARTENZA => '0',
				)
			)['codice']
		);
		remove_all_filters( 'query' );
		$wpdb->suppress_errors( false );
		$this->assertFalse( AtMap::riga_accesa() );

		$tracce = conformita_core_voci_registro(
			array(
				'sezione' => SEZIONE,
				'azione'  => SchermataMappaLink::AZIONE_REGISTRO,
			)
		);
		$this->assertCount( 2, $tracce );

		// Chi non amministra la sezione non cambia niente.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame(
			'permesso',
			$invia(
				array(
					SchermataMappaLink::CAMPO          => '1',
					SchermataMappaLink::CAMPO_PARTENZA => '0',
				)
			)['codice']
		);
		$this->assertFalse( AtMap::riga_accesa() );

		// Senza pagina della sezione la schermata dice perche la mappa non esce.
		delete_option( VecchiIndirizzi::OPZIONE_SEZIONE );
		$this->assertStringContainsString( 'Oggi la mappa non esce', SchermataMappaLink::schermata() );
	}

	/**
	 * T-208: i file chiesti alla radice si cercano nella cartella che risponde all'indirizzo del sito, anche con WordPress in una sottocartella.
	 */
	public function test_t208_cartella_del_sito(): void {
		update_option( 'home', 'http://example.org' );
		update_option( 'siteurl', 'http://example.org' );
		$this->assertSame( '/srv/sito/', CartellaSito::percorso( '/srv/sito' ) );
		$this->assertSame( trailingslashit( ABSPATH ), CartellaSito::percorso() );

		// WordPress in una sottocartella, sito servito dalla radice.
		update_option( 'siteurl', 'http://example.org/wp' );
		$this->assertSame( '/srv/sito/', CartellaSito::percorso( '/srv/sito/wp/' ) );

		update_option( 'home', 'http://example.org/ente' );
		update_option( 'siteurl', 'http://example.org/ente/codice/wp' );
		$this->assertSame( '/srv/sito/', CartellaSito::percorso( '/srv/sito/codice/wp' ) );

		// Sottocartella che non si riconosce nel percorso, o indirizzi slegati: la cartella di WordPress.
		$this->assertSame( '/srv/altro/', CartellaSito::percorso( '/srv/altro' ) );
		update_option( 'home', 'http://example.org/ente' );
		update_option( 'siteurl', 'http://example.org/wp' );
		$this->assertSame( '/srv/sito/wp/', CartellaSito::percorso( '/srv/sito/wp' ) );
		update_option( 'home', 'http://example.org/ab' );
		update_option( 'siteurl', 'http://example.org/abc/wp' );
		$this->assertSame( '/srv/x/c/wp/', CartellaSito::percorso( '/srv/x/c/wp' ), 'Un indirizzo che comincia con le stesse lettere non e una sottocartella.' );
		update_option( 'home', 'http://example.org/sito/wp' );
		update_option( 'siteurl', 'http://example.org/sito' );
		$this->assertSame( '/srv/sito/', CartellaSito::percorso( '/srv/sito' ) );

		update_option( 'home', 'http://example.org' );
		update_option( 'siteurl', 'http://example.org' );
	}
}
