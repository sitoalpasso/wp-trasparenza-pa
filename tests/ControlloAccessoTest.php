<?php
/**
 * Accesso libero in HTTPS agli indirizzi della sezione.
 *
 * Righe di collaudo T-209..T-213.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa\Tests;

use TrasparenzaPa\AtMap;
use TrasparenzaPa\Avvio;
use TrasparenzaPa\ControlloAccesso;
use TrasparenzaPa\DatiPubblici;
use TrasparenzaPa\PaginaPubblica;
use TrasparenzaPa\Permessi;
use TrasparenzaPa\SchermataMappaLink;
use TrasparenzaPa\VecchiIndirizzi;
use WP_Error;
use WP_UnitTestCase;

use const TrasparenzaPa\FILE_ALBERATURA;
use const TrasparenzaPa\FILE_PRINCIPALE;

/**
 * Il sito si chiede da solo i suoi indirizzi e dice in bacheca cosa ferma chi legge.
 */
class ControlloAccessoTest extends WP_UnitTestCase {

	/**
	 * Cartella temporanea delle prove.
	 *
	 * @var string
	 */
	private $cartella;

	/**
	 * Richieste fatte, con i loro parametri.
	 *
	 * @var array<int, array{indirizzo: string, parametri: array<string, mixed>}>
	 */
	private $richieste = array();

	/**
	 * Risposte finte per indirizzo; le altre rispondono 200.
	 *
	 * @var array<string, array<string, mixed>|WP_Error>
	 */
	private $risposte = array();

	/**
	 * Risposta di chi non e nell'elenco: 200, oppure un errore.
	 *
	 * @var WP_Error|null
	 */
	private $guasto = null;

	/**
	 * Albero vero, sezione registrata, chi amministra la sezione corrente, rete finta.
	 */
	public function set_up(): void {
		parent::set_up();

		if ( ! Avvio::registrata() ) {
			\Conformita_Core_Sezioni::azzera();
			Avvio::azzera();
			update_option( 'active_plugins', array( plugin_basename( FILE_PRINCIPALE ) ) );
			Avvio::esegui();
		}

		PaginaPubblica::fissa_file( FILE_ALBERATURA );
		PaginaPubblica::da_init();

		$this->cartella = get_temp_dir() . 'trasparenza-accesso-' . wp_generate_password( 8, false ) . '/';
		wp_mkdir_p( $this->cartella );
		AtMap::fissa( null, $this->cartella );

		$utente = self::factory()->user->create( array( 'role' => 'administrator' ) );
		get_user_by( 'id', $utente )->add_cap( Permessi::AMMINISTRAZIONE );
		wp_set_current_user( $utente );

		add_filter( 'pre_http_request', array( $this, 'rete' ), 10, 3 );
	}

	/**
	 * Niente lasciato in giro.
	 */
	public function tear_down(): void {
		remove_filter( 'pre_http_request', array( $this, 'rete' ), 10 );
		ControlloAccesso::fissa_orologio( null );
		ControlloAccesso::fissa_limite( null );
		DatiPubblici::fissa_fine( null );
		unset( $_SERVER['HTTPS'] );
		remove_all_filters( 'query' );
		$GLOBALS['wpdb']->suppress_errors( false );
		wp_clear_scheduled_hook( ControlloAccesso::EVENTO );
		AtMap::fissa( null );
		$this->set_permalink_structure( '' );
		delete_option( VecchiIndirizzi::OPZIONE_SEZIONE );
		delete_option( AtMap::OPZIONE_DATA );
		delete_option( AtMap::OPZIONE_REGOLA );
		delete_option( ControlloAccesso::OPZIONE );
		update_option( 'home', 'http://' . WP_TESTS_DOMAIN );
		update_option( 'siteurl', 'http://' . WP_TESTS_DOMAIN );
		array_map( 'unlink', (array) glob( $this->cartella . '*' ) );
		rmdir( $this->cartella );
		PaginaPubblica::fissa_file( __DIR__ . '/dati/albero-finto.json' );
		PaginaPubblica::da_init();

		parent::tear_down();
	}

	/**
	 * La rete finta: registra la richiesta e risponde.
	 *
	 * @param mixed                $prima     Risposta gia decisa.
	 * @param array<string, mixed> $parametri Parametri.
	 * @param string               $indirizzo Indirizzo.
	 * @return array<string, mixed>|WP_Error
	 */
	public function rete( $prima, array $parametri, string $indirizzo ) {
		$this->richieste[] = array(
			'indirizzo' => $indirizzo,
			'parametri' => $parametri,
		);

		if ( isset( $this->risposte[ $indirizzo ] ) ) {
			return $this->risposte[ $indirizzo ];
		}

		return $this->guasto ?? self::risposta( 200 );
	}

	/**
	 * Una risposta finta.
	 *
	 * @param int                  $codice  Codice.
	 * @param array<string, mixed> $campi   Campi della risposta, in minuscolo.
	 * @return array<string, mixed>
	 */
	private static function risposta( int $codice, array $campi = array() ): array {
		return array(
			'headers'  => $campi,
			'body'     => '',
			'response' => array(
				'code'    => $codice,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * Il sito in HTTPS.
	 */
	private function https(): void {
		update_option( 'home', 'https://' . WP_TESTS_DOMAIN );
		update_option( 'siteurl', 'https://' . WP_TESTS_DOMAIN );
	}

	/**
	 * La pagina della sezione, scelta, con gli indirizzi belli e la regola scritta.
	 *
	 * @return int
	 */
	private function sezione(): int {
		$this->set_permalink_structure( '/%postname%/' );

		$pagina = (int) self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_name'    => 'amministrazione-trasparente',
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
	 * Gli indirizzi che il controllo deve chiedere: la mappa e quelli che contiene.
	 *
	 * @return array<int, string>
	 */
	private function attesi(): array {
		$attesi = array_merge( array( AtMap::indirizzo() ), array_values( AtMap::indirizzi() ) );

		return array_values( array_unique( $attesi ) );
	}

	/**
	 * Gli avvisi della bacheca dati dal controllo.
	 *
	 * @return string
	 */
	private function avvisi(): string {
		ob_start();
		ControlloAccesso::mostra_avvisi();

		return (string) ob_get_clean();
	}

	/**
	 * I motivi dei problemi, per indirizzo.
	 *
	 * @param array<string, mixed> $esito Esito.
	 * @return array<string, string>
	 */
	private static function motivi( array $esito ): array {
		$motivi = array();

		foreach ( $esito['problemi'] as $problema ) {
			$motivi[ $problema['indirizzo'] ] = $problema['motivo'];
		}

		return $motivi;
	}

	/**
	 * T-209: avviso in bacheca se il sito non e in HTTPS, solo con la pagina della sezione scelta.
	 */
	public function test_t209_sito_senza_https(): void {
		$this->assertStringNotContainsString( 'trasparenza-accesso-http', $this->avvisi(), 'Senza pagina della sezione non esce niente da leggere.' );

		$this->sezione();
		$this->assertNotNull( ControlloAccesso::avviso_http() );
		$this->assertStringContainsString( 'trasparenza-accesso-http', $this->avvisi() );
		$this->assertStringContainsString( 'https://', $this->avvisi() );
		$this->assertStringContainsString( 'trasparenza-accesso-http', ControlloAccesso::riquadro() );

		$this->https();
		$this->assertNull( ControlloAccesso::avviso_http() );
		$this->assertSame( '', $this->avvisi() );
		$this->assertStringNotContainsString( 'trasparenza-accesso-http', ControlloAccesso::riquadro() );

		// Bacheca in HTTPS con il sito pubblico in http: l'avviso c'e, e il pulsante trova indirizzi in http.
		update_option( 'home', 'http://' . WP_TESTS_DOMAIN );
		update_option( 'siteurl', 'http://' . WP_TESTS_DOMAIN );
		$_SERVER['HTTPS'] = 'on';
		$this->assertStringStartsWith( 'https://', home_url( '/' ), 'La richiesta in HTTPS cambia home_url().' );
		$this->assertStringContainsString( 'trasparenza-accesso-http', $this->avvisi() );
		$this->richieste = array();
		$esito           = ControlloAccesso::controlla();
		$this->assertSame( array(), $this->richieste );
		$this->assertSame( 'problemi', $esito['stato'] );
		$this->assertSame( array( 'http' ), array_values( array_unique( array_column( $esito['problemi'], 'motivo' ) ) ) );
		$this->https();
		$this->assertSame( '', $this->avvisi() );
		$this->assertSame( 'buono', ControlloAccesso::controlla()['stato'] );
		unset( $_SERVER['HTTPS'] );

		// Chi non amministra il sito non vede avvisi.
		update_option( 'home', 'http://' . WP_TESTS_DOMAIN );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( '', $this->avvisi() );
	}

	/**
	 * T-210: tutto libero, poi un problema per ogni motivo, in bacheca e nella schermata.
	 */
	public function test_t210_esiti(): void {
		$this->https();
		$this->sezione();
		$attesi = $this->attesi();

		$this->assertGreaterThan( 70, count( $attesi ), 'La mappa e ogni voce del modello.' );

		// Tutto libero.
		$esito = ControlloAccesso::controlla();
		$this->assertSame( 'buono', $esito['stato'] );
		$this->assertSame( count( $attesi ), $esito['controllati'] );
		$this->assertSame( array(), $esito['problemi'] );
		$this->assertTrue( ControlloAccesso::conserva( $esito ) );
		$this->assertSame( '', $this->avvisi() );
		$this->assertStringContainsString( 'rispondono liberamente', ControlloAccesso::riquadro() );

		// Un problema per motivo.
		$this->risposte = array(
			$attesi[0] => self::risposta( 401 ),
			$attesi[1] => self::risposta( 403 ),
			$attesi[2] => self::risposta( 429 ),
			$attesi[3] => self::risposta( 503 ),
			$attesi[4] => self::risposta( 302, array( 'location' => 'https://' . WP_TESTS_DOMAIN . '/wp-login.php' ) ),
			$attesi[5] => self::risposta( 200, array( 'x-robots-tag' => 'noindex, nofollow' ) ),
			$attesi[6] => self::risposta( 500 ),
			$attesi[7] => self::risposta( 200, array( 'x-robots-tag' => array( 'noarchive', 'googlebot: none' ) ) ),
			$attesi[8] => self::risposta( 200, array( 'x-robots-tag' => 'noarchive' ) ),
			$attesi[9] => self::risposta( 404 ),
		);

		$esito  = ControlloAccesso::controlla();
		$motivi = self::motivi( $esito );

		$this->assertSame( 'problemi', $esito['stato'] );
		$this->assertSame(
			array(
				$attesi[0] => 'password',
				$attesi[1] => 'rifiuto',
				$attesi[2] => 'rifiuto',
				$attesi[3] => 'rifiuto',
				$attesi[4] => 'rinvio',
				$attesi[5] => 'noindex',
				$attesi[6] => 'codice',
				$attesi[7] => 'noindex',
				$attesi[9] => 'codice',
			),
			$motivi,
			'Il campo noarchive da solo non vieta l\'indicizzazione.'
		);
		$this->assertStringContainsString( 'wp-login.php', $esito['problemi'][4]['dettaglio'] );
		$this->assertSame( '403', $esito['problemi'][1]['dettaglio'] );

		$this->assertTrue( ControlloAccesso::conserva( $esito ) );

		$avvisi = $this->avvisi();
		$this->assertStringContainsString( 'trasparenza-accesso-problemi', $avvisi );
		$this->assertStringContainsString( '9 indirizzi', $avvisi );
		$this->assertStringContainsString( 'page=' . SchermataMappaLink::PAGINA, $avvisi );

		$riquadro = ControlloAccesso::riquadro();
		foreach ( array_keys( $motivi ) as $indirizzo ) {
			$this->assertStringContainsString( esc_html( $indirizzo ), $riquadro );
		}
		$this->assertStringContainsString( 'chiede una password', $riquadro );
		$this->assertStringContainsString( 'X-Robots-Tag', $riquadro );

		// La schermata "Mappa dei link" porta il riquadro.
		$this->assertStringContainsString( 'Controlla adesso', SchermataMappaLink::schermata() );
	}

	/**
	 * T-210: richieste a se stesso che non riescono, del tutto o in parte, e mappa che non esce.
	 */
	public function test_t210_non_verificabile(): void {
		// Senza pagina della sezione la mappa non esce: niente da chiedere.
		$esito = ControlloAccesso::controlla();
		$this->assertSame( 'non_verificabile', $esito['stato'] );
		$this->assertStringContainsString( 'la mappa dei link non esce', $esito['motivo'] );
		$this->assertSame( array(), $this->richieste );

		$this->https();
		$this->sezione();

		// Nessuna risposta: non verificabile, e non e un guasto da avviso.
		$this->guasto = new WP_Error( 'http_request_failed', 'cURL error 6: Could not resolve host' );
		$esito        = ControlloAccesso::controlla();
		$this->assertSame( 'non_verificabile', $esito['stato'] );
		$this->assertSame( array( 'non_verificabile' ), array_values( array_unique( self::motivi( $esito ) ) ) );
		ControlloAccesso::conserva( $esito );
		$this->assertSame( '', $this->avvisi() );
		$this->assertStringContainsString( 'non verificabile', ControlloAccesso::riquadro() );
		$this->assertStringContainsString( 'Could not resolve host', ControlloAccesso::riquadro() );

		// Qualcuna risponde: incompleto, ancora senza avviso.
		$this->guasto                         = null;
		$this->risposte[ $this->attesi()[3] ] = new WP_Error( 'http_request_failed', 'timeout' );
		$esito                                = ControlloAccesso::controlla();
		$this->assertSame( 'incompleto', $esito['stato'] );
		ControlloAccesso::conserva( $esito );
		$this->assertSame( '', $this->avvisi() );

		// Un blocco vero con altri non controllati: problemi, con l'avviso.
		$this->risposte[ $this->attesi()[4] ] = self::risposta( 401 );
		ControlloAccesso::conserva( ControlloAccesso::controlla() );
		$this->assertStringContainsString( '1 indirizzo che', $this->avvisi() );
	}

	/**
	 * T-211: si chiedono solo gli indirizzi della mappa, come visitatore anonimo, con tempo massimo e senza seguire rinvii.
	 */
	public function test_t211_richieste(): void {
		$this->https();
		$this->sezione();

		// Come visitatore anonimo, anche se chi preme il pulsante e collegato.
		$_COOKIE['wordpress_logged_in_prova'] = 'chi-amministra';
		ControlloAccesso::controlla();
		unset( $_COOKIE['wordpress_logged_in_prova'] );

		$chiesti = array_column( $this->richieste, 'indirizzo' );
		$this->assertSame( $this->attesi(), $chiesti );

		foreach ( $this->richieste as $richiesta ) {
			$this->assertSame( WP_TESTS_DOMAIN, wp_parse_url( $richiesta['indirizzo'], PHP_URL_HOST ) );
			$this->assertSame( 'https', wp_parse_url( $richiesta['indirizzo'], PHP_URL_SCHEME ) );
			$this->assertSame( ControlloAccesso::TEMPO_RICHIESTA, $richiesta['parametri']['timeout'] );
			$this->assertSame( 0, $richiesta['parametri']['redirection'] );
			$this->assertTrue( $richiesta['parametri']['reject_unsafe_urls'] );
			$this->assertSame( array(), $richiesta['parametri']['cookies'] );
			$this->assertSame( ControlloAccesso::BYTE_LETTI, $richiesta['parametri']['limit_response_size'] );
		}

		// Un indirizzo di un altro sito, o senza HTTPS, non si chiede.
		$this->richieste = array();
		$esito           = ControlloAccesso::controlla_indirizzi(
			array(
				'https://altro.example/at_map.json',
				'https://' . WP_TESTS_DOMAIN . '.altro.example/',
				'http://' . WP_TESTS_DOMAIN . '/at_map.json',
				'non un indirizzo',
			)
		);
		$this->assertSame( array(), $this->richieste );
		$this->assertSame( array( 'fuori', 'fuori', 'http', 'fuori' ), array_column( $esito['problemi'], 'motivo' ) );
		$this->assertSame( 'problemi', $esito['stato'] );

		// Sito in http: nessuna richiesta, ogni indirizzo segnalato.
		update_option( 'home', 'http://' . WP_TESTS_DOMAIN );
		update_option( 'siteurl', 'http://' . WP_TESTS_DOMAIN );
		$esito = ControlloAccesso::controlla();
		$this->assertSame( array(), $this->richieste );
		$this->assertSame( array( 'http' ), array_values( array_unique( array_column( $esito['problemi'], 'motivo' ) ) ) );
		$this->assertSame( 'problemi', $esito['stato'] );
		$this->https();

		// Tempo finito: gli indirizzi restanti non si chiedono.
		$adesso = 1000.0;
		ControlloAccesso::fissa_orologio(
			static function () use ( &$adesso ): float {
				$adesso += 25;

				return $adesso;
			}
		);
		$esito = ControlloAccesso::controlla();
		$this->assertCount( 2, $this->richieste, 'Tre letture dell\'orologio stanno nel minuto: inizio, prima e seconda richiesta.' );
		$this->assertSame( 'incompleto', $esito['stato'] );
		$this->assertSame( array( 'tempo' ), array_values( array_unique( array_column( $esito['problemi'], 'motivo' ) ) ) );
		$this->assertCount( count( $this->attesi() ) - 2, $esito['problemi'] );

		// Tempo massimo di PHP stretto: il controllo si ferma prima e l'esito si salva.
		$this->assertSame( (float) ControlloAccesso::TEMPO_TOTALE, ControlloAccesso::tempo_disponibile(), 'Senza limite di PHP, il minuto intero.' );
		ControlloAccesso::fissa_limite( 0 );
		$this->assertSame( (float) ControlloAccesso::TEMPO_TOTALE, ControlloAccesso::tempo_disponibile() );
		ControlloAccesso::fissa_limite( 300 );
		$this->assertSame( (float) ControlloAccesso::TEMPO_TOTALE, ControlloAccesso::tempo_disponibile() );
		ControlloAccesso::fissa_limite( 20 );
		$this->assertSame( 5.0, ControlloAccesso::tempo_disponibile(), 'Tolti il margine e l\'ultima richiesta.' );
		ControlloAccesso::fissa_limite( 12 );
		$this->assertSame( 0.0, ControlloAccesso::tempo_disponibile() );
		ControlloAccesso::fissa_limite( 20 );
		$adesso = 1000.0;
		ControlloAccesso::fissa_orologio(
			static function () use ( &$adesso ): float {
				$adesso += 2;

				return $adesso;
			}
		);
		$this->richieste = array();
		$this->assertSame( 'salvato', ControlloAccesso::premi( array( '_wpnonce' => wp_create_nonce( ControlloAccesso::AZIONE ) ) )['codice'] );
		$casa = home_url( '/' );
		$this->assertSame( $casa, $this->richieste[0]['indirizzo'], 'Il pulsante chiede prima la pagina iniziale, fuori dal tempo degli indirizzi (T-233).' );
		$this->assertCount( 1, wp_list_filter( $this->richieste, array( 'indirizzo' => $casa ) ) );
		$this->assertCount( 2, wp_list_filter( $this->richieste, array( 'indirizzo' => $casa ), 'NOT' ), 'Con 5 secondi: inizio, poi due richieste a 2 e 4 secondi.' );
		$this->assertSame( 'incompleto', ControlloAccesso::esito()['stato'] );
	}

	/**
	 * T-212: pulsante con permesso e nonce, compito giornaliero, tolto alla disattivazione.
	 */
	public function test_t212_pulsante_e_compito(): void {
		$this->https();
		$this->sezione();

		$this->assertStringContainsString( 'Nessun controllo fatto finora', ControlloAccesso::riquadro() );
		$this->assertStringContainsString( 'value="' . ControlloAccesso::AZIONE . '"', ControlloAccesso::riquadro() );

		// Nonce sbagliato o mancante: niente controllato.
		$this->assertSame( 'nonce', ControlloAccesso::premi( array( '_wpnonce' => 'sbagliato' ) )['codice'] );
		$this->assertSame( 'nonce', ControlloAccesso::premi( array() )['codice'] );
		$this->assertSame( 'nonce', ControlloAccesso::premi( array( '_wpnonce' => wp_create_nonce( SchermataMappaLink::AZIONE ) ) )['codice'] );
		$this->assertSame( array(), $this->richieste );
		$this->assertFalse( get_option( ControlloAccesso::OPZIONE ) );

		// Chi non amministra la sezione.
		$amministra = get_current_user_id();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 'permesso', ControlloAccesso::premi( array( '_wpnonce' => wp_create_nonce( ControlloAccesso::AZIONE ) ) )['codice'] );
		$this->assertSame( array(), $this->richieste );
		wp_set_current_user( $amministra );

		// Riuscito.
		$this->assertSame( 'salvato', ControlloAccesso::premi( array( '_wpnonce' => wp_create_nonce( ControlloAccesso::AZIONE ) ) )['codice'] );
		$this->assertSame( 'buono', ControlloAccesso::esito()['stato'] );
		$this->assertNotEmpty( $this->richieste );

		// Esito che non si scrive.
		$filtro = static function ( $nuovo, $vecchio ) {
			return $vecchio;
		};
		add_filter( 'pre_update_option_' . ControlloAccesso::OPZIONE, $filtro, 10, 2 );
		$this->risposte[ $this->attesi()[0] ] = self::risposta( 401 );
		$this->assertSame( 'scrittura', ControlloAccesso::premi( array( '_wpnonce' => wp_create_nonce( ControlloAccesso::AZIONE ) ) )['codice'] );
		$this->assertSame( 'buono', ControlloAccesso::esito()['stato'], 'Resta l\'esito di prima.' );
		remove_filter( 'pre_update_option_' . ControlloAccesso::OPZIONE, $filtro, 10 );

		// Esito che non si legge: lo si dice, non sembra "nessun controllo".
		global $wpdb;
		$this->risposte = array( $this->attesi()[0] => self::risposta( 401 ) );
		ControlloAccesso::conserva( ControlloAccesso::controlla() );
		$this->assertStringContainsString( 'trasparenza-accesso-problemi', $this->avvisi() );
		$wpdb->suppress_errors( true );
		add_filter(
			'query',
			static function ( $sql ) {
				return str_contains( (string) $sql, ControlloAccesso::OPZIONE ) && 0 === strpos( ltrim( (string) $sql ), 'SELECT' ) ? 'SELECT 1 FROM tabella_inesistente_per_prova' : $sql;
			}
		);
		$this->assertWPError( ControlloAccesso::esito() );
		$this->assertStringContainsString( 'trasparenza-accesso-illeggibile', $this->avvisi() );
		$this->assertStringNotContainsString( 'trasparenza-accesso-problemi', $this->avvisi() );
		$this->assertStringContainsString( 'trasparenza-accesso-illeggibile', ControlloAccesso::riquadro() );
		$this->assertStringNotContainsString( 'Nessun controllo fatto finora', ControlloAccesso::riquadro() );
		remove_all_filters( 'query' );
		$wpdb->suppress_errors( false );

		// Esito scritto male: lo stesso.
		update_option( ControlloAccesso::OPZIONE, array( 'stato' => 'buono' ), false );
		$this->assertWPError( ControlloAccesso::esito() );
		$this->assertStringContainsString( 'trasparenza-accesso-illeggibile', $this->avvisi() );
		delete_option( ControlloAccesso::OPZIONE );
		$this->assertNull( ControlloAccesso::esito(), 'Nullo solo se non c\'è.' );
		$this->assertSame( '', $this->avvisi() );
		$this->risposte = array();
		$this->assertSame( 'salvato', ControlloAccesso::premi( array( '_wpnonce' => wp_create_nonce( ControlloAccesso::AZIONE ) ) )['codice'] );
		$this->risposte = array( $this->attesi()[0] => self::risposta( 401 ) );

		// Esito vecchio: il compito giornaliero potrebbe essere fermo.
		$vecchio           = ControlloAccesso::esito();
		$vecchio['quando'] = time() - 3 * DAY_IN_SECONDS;
		ControlloAccesso::conserva( $vecchio );
		$this->assertStringContainsString( 'trasparenza-accesso-fermo', ControlloAccesso::riquadro() );

		// Il compito giornaliero.
		wp_clear_scheduled_hook( ControlloAccesso::EVENTO );
		ControlloAccesso::pianifica();
		$quando = wp_next_scheduled( ControlloAccesso::EVENTO );
		$this->assertIsInt( $quando );
		$this->assertSame( 'daily', wp_get_schedule( ControlloAccesso::EVENTO ) );
		ControlloAccesso::pianifica();
		$this->assertSame( $quando, wp_next_scheduled( ControlloAccesso::EVENTO ), 'Una volta sola.' );
		wp_clear_scheduled_hook( ControlloAccesso::EVENTO );
		wp_schedule_event( time() + 10, 'daily', ControlloAccesso::EVENTO );
		ControlloAccesso::pianifica();
		$this->assertSame( time() + 10, wp_next_scheduled( ControlloAccesso::EVENTO ), 'Un compito gia pianificato non si ripianifica.' );
		$volte = 0;
		foreach ( _get_cron_array() as $agganci ) {
			$volte += count( $agganci[ ControlloAccesso::EVENTO ] ?? array() );
		}
		$this->assertSame( 1, $volte, 'Un solo compito in coda.' );

		$this->richieste = array();
		do_action( ControlloAccesso::EVENTO ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- il compito del componente, con il suo prefisso.
		$this->assertNotEmpty( $this->richieste );
		$this->assertSame( 'problemi', ControlloAccesso::esito()['stato'] );

		// Tolto alla disattivazione.
		$this->assertNotFalse( has_action( 'deactivate_' . plugin_basename( FILE_PRINCIPALE ), array( ControlloAccesso::class, 'da_disattivazione' ) ) );
		ControlloAccesso::da_disattivazione();
		$this->assertFalse( wp_next_scheduled( ControlloAccesso::EVENTO ) );

		// Sezione non avviata: niente compito e niente controllo.
		Avvio::azzera();
		ControlloAccesso::pianifica();
		$this->assertFalse( wp_next_scheduled( ControlloAccesso::EVENTO ) );
		$this->richieste = array();
		do_action( ControlloAccesso::EVENTO ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- il compito del componente, con il suo prefisso.
		$this->assertSame( array(), $this->richieste );
		$this->assertSame( 'sezione', ControlloAccesso::premi( array( '_wpnonce' => wp_create_nonce( ControlloAccesso::AZIONE ) ) )['codice'] );
	}

	/**
	 * T-213: lettura da altri siti permessa sui file dei dati e sulla mappa, non sulle pagine.
	 */
	public function test_t213_lettura_da_altri_siti(): void {
		$this->assertSame( '*', DatiPubblici::intestazioni( 'dato.json' )['Access-Control-Allow-Origin'] );
		$this->assertSame( '*', DatiPubblici::intestazioni( 'dato.csv', 'text/csv' )['Access-Control-Allow-Origin'] );
		$this->assertSame( '*', AtMap::intestazioni()['Access-Control-Allow-Origin'] );
		$this->assertArrayNotHasKey( 'Access-Control-Allow-Credentials', DatiPubblici::intestazioni( 'dato.json' ) );

		// Solo quei due punti mandano l'intestazione: le pagine non passano da li.
		$dove = array();

		foreach ( (array) glob( dirname( __DIR__ ) . '/src/*.php' ) as $file ) {
			if ( str_contains( (string) file_get_contents( $file ), 'Access-Control-' ) ) {
				$dove[] = basename( $file );
			}
		}

		sort( $dove );
		$this->assertSame( array( 'class-at-map.php', 'class-dati-pubblici.php' ), $dove );

		// Le intestazioni mandate davvero, dall'unico punto da cui escono i file.
		$fine = static function () {
			throw new \RuntimeException( 'fine della richiesta' );
		};
		DatiPubblici::fissa_fine( $fine );

		foreach ( array(
			'application/json' => 'dato.json',
			'text/csv'         => 'dato.csv',
		) as $tipo => $nome ) {
			ob_start();
			try {
				DatiPubblici::servi(
					array(
						'nome'  => $nome,
						'corpo' => 'contenuto',
						'tipo'  => $tipo,
					)
				);
				$this->fail( 'Il file chiude la richiesta.' );
			} catch ( \RuntimeException $chiusa ) {
				$this->assertSame( 'fine della richiesta', $chiusa->getMessage() );
			}
			$this->assertSame( 'contenuto', (string) ob_get_clean() );
			$this->assertSame( '*', DatiPubblici::mandate()['Access-Control-Allow-Origin'] ?? null, $tipo );
			$this->assertSame( $tipo . '; charset=UTF-8', DatiPubblici::mandate()['Content-Type'] );
		}

		$this->https();
		$this->sezione();
		DatiPubblici::fissa_fine( $fine );
		$this->go_to( AtMap::indirizzo() );
		ob_start();
		try {
			AtMap::da_template_redirect();
			$this->fail( 'La mappa chiude la richiesta.' );
		} catch ( \RuntimeException $chiusa ) {
			$this->assertSame( 'fine della richiesta', $chiusa->getMessage() );
		}
		$this->assertSame( AtMap::mappa_json(), (string) ob_get_clean() );
		$this->assertSame( '*', DatiPubblici::mandate()['Access-Control-Allow-Origin'] ?? null );
		$this->assertSame( 'application/json; charset=UTF-8', DatiPubblici::mandate()['Content-Type'] );

		$this->go_to( get_permalink( (int) get_option( VecchiIndirizzi::OPZIONE_SEZIONE ) ) );
		$this->assertArrayNotHasKey( 'Access-Control-Allow-Origin', apply_filters( 'wp_headers', array(), $GLOBALS['wp'] ) );
	}
}
