<?php
/**
 * Denominazione della sezione e collegamento dalla pagina iniziale.
 *
 * Righe di collaudo T-229..T-235.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa\Tests;

use TrasparenzaPa\Alberatura;
use TrasparenzaPa\AtMap;
use TrasparenzaPa\Avvio;
use TrasparenzaPa\ControlloAccesso;
use TrasparenzaPa\PaginaIniziale;
use TrasparenzaPa\PaginaPubblica;
use TrasparenzaPa\Permessi;
use TrasparenzaPa\SchermataMappaLink;
use TrasparenzaPa\VecchiIndirizzi;
use WP_Error;
use WP_UnitTestCase;

use const TrasparenzaPa\FILE_ALBERATURA;
use const TrasparenzaPa\FILE_PRINCIPALE;

/**
 * Il titolo della pagina della sezione e il collegamento dalla pagina iniziale, controllati e detti in bacheca.
 */
class PaginaInizialeTest extends WP_UnitTestCase {

	/**
	 * Cartella temporanea della mappa.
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
	 * Risposta finta della pagina iniziale.
	 *
	 * @var array<string, mixed>|WP_Error
	 */
	private $casa;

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
		PaginaIniziale::registra_codice_breve();

		$this->cartella = get_temp_dir() . 'trasparenza-iniziale-' . wp_generate_password( 8, false ) . '/';
		wp_mkdir_p( $this->cartella );
		AtMap::fissa( null, $this->cartella );

		$utente = self::factory()->user->create( array( 'role' => 'administrator' ) );
		get_user_by( 'id', $utente )->add_cap( Permessi::AMMINISTRAZIONE );
		wp_set_current_user( $utente );

		$this->casa = self::risposta( 200, '' );
		add_filter( 'pre_http_request', array( $this, 'rete' ), 10, 3 );
	}

	/**
	 * Niente lasciato in giro.
	 */
	public function tear_down(): void {
		remove_filter( 'pre_http_request', array( $this, 'rete' ), 10 );
		remove_all_filters( 'query' );
		unset( $_SERVER['HTTPS'] );
		PaginaIniziale::fissa_senza_lettore( false );
		$GLOBALS['wpdb']->suppress_errors( false );
		wp_clear_scheduled_hook( ControlloAccesso::EVENTO );
		AtMap::fissa( null );
		$this->set_permalink_structure( '' );
		delete_option( VecchiIndirizzi::OPZIONE_SEZIONE );
		delete_option( ControlloAccesso::OPZIONE );
		delete_option( PaginaIniziale::OPZIONE );
		update_option( 'show_on_front', 'posts' );
		delete_option( 'page_on_front' );
		update_option( 'home', 'http://' . WP_TESTS_DOMAIN );
		update_option( 'siteurl', 'http://' . WP_TESTS_DOMAIN );
		array_map( 'unlink', (array) glob( $this->cartella . '*' ) );
		rmdir( $this->cartella );
		PaginaPubblica::fissa_file( __DIR__ . '/dati/albero-finto.json' );
		PaginaPubblica::da_init();

		parent::tear_down();
	}

	/**
	 * La rete finta: la pagina iniziale risponde con $casa, il resto 200.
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

		return in_array( $indirizzo, array( home_url( '/' ), set_url_scheme( home_url( '/' ), 'http' ) ), true ) ? $this->casa : self::risposta( 200, '' );
	}

	/**
	 * Una risposta finta.
	 *
	 * @param int                  $codice Codice.
	 * @param string               $corpo  Corpo.
	 * @param array<string, mixed> $campi  Campi della risposta.
	 * @return array<string, mixed>
	 */
	private static function risposta( int $codice, string $corpo, array $campi = array() ): array {
		return array(
			'headers'  => $campi,
			'body'     => $corpo,
			'response' => array(
				'code'    => $codice,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * Una pagina iniziale con questo pezzo nel corpo.
	 *
	 * @param string $pezzo HTML.
	 * @param string $testa HTML della testa.
	 * @return array<string, mixed>
	 */
	private static function casa( string $pezzo, string $testa = '' ): array {
		return self::risposta( 200, '<!DOCTYPE html><html lang="it"><head><meta charset="utf-8"><title>Sito</title>' . $testa . '</head><body><main><p>Notizie</p></main><footer>' . $pezzo . '</footer></body></html>' );
	}

	/**
	 * La pagina della sezione, scelta, con gli indirizzi belli.
	 *
	 * @param array<string, mixed> $campi Campi da cambiare.
	 * @return int
	 */
	private function sezione( array $campi = array() ): int {
		$this->set_permalink_structure( '/%postname%/' );

		$pagina = (int) self::factory()->post->create(
			array_merge(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_name'    => 'amministrazione-trasparente',
					'post_title'   => 'Amministrazione trasparente',
					'post_content' => '[amministrazione_trasparente]',
				),
				$campi
			)
		);

		update_option( VecchiIndirizzi::OPZIONE_SEZIONE, (string) $pagina );

		return $pagina;
	}

	/**
	 * Gli avvisi della bacheca.
	 *
	 * @return string
	 */
	private function avvisi(): string {
		ob_start();
		PaginaIniziale::mostra_avvisi();

		return (string) ob_get_clean();
	}

	/**
	 * Lo stato del controllo con questa pagina iniziale.
	 *
	 * @param string $pezzo HTML del piè di pagina.
	 * @param string $testa HTML della testa.
	 * @return string
	 */
	private function stato( string $pezzo, string $testa = '' ): string {
		$this->casa = self::casa( $pezzo, $testa );

		return PaginaIniziale::controlla()['stato'];
	}

	/**
	 * Fa fallire le letture che contengono questo pezzo di SQL.
	 *
	 * @param string $pezzo Pezzo della query.
	 */
	private function guasto( string $pezzo ): void {
		$GLOBALS['wpdb']->suppress_errors( true );
		add_filter(
			'query',
			static function ( $sql ) use ( $pezzo ) {
				return str_contains( (string) $sql, $pezzo ) && 0 === strpos( ltrim( (string) $sql ), 'SELECT' ) ? 'SELECT 1 FROM tabella_inesistente_per_prova' : $sql;
			}
		);
	}

	/**
	 * Toglie i guasti.
	 */
	private function ripara(): void {
		remove_all_filters( 'query' );
		$GLOBALS['wpdb']->suppress_errors( false );
	}

	/**
	 * T-229: la pagina della sezione non scelta, non aperta, senza codice breve, con un altro titolo, giusta.
	 */
	public function test_t229_nome_della_pagina(): void {
		$this->assertSame( '', $this->avvisi(), 'Senza pagina della sezione la bacheca tace, come per il controllo dell\'accesso.' );
		$this->assertStringContainsString( 'trasparenza-pagina-iniziale-sezione', PaginaIniziale::riquadro(), 'La schermata lo dice.' );
		$this->assertStringContainsString( 'Vecchi indirizzi', PaginaIniziale::riquadro() );

		update_option( VecchiIndirizzi::OPZIONE_SEZIONE, '' );
		$this->assertSame( 'non_scelta', PaginaIniziale::sezione()['stato'] );

		// Scelta e poi eliminata del tutto: la sezione e sparita, e lo si dice.
		update_option( VecchiIndirizzi::OPZIONE_SEZIONE, '999999' );
		$this->assertSame( 'scomparsa', PaginaIniziale::sezione()['stato'] );
		$this->assertStringContainsString( 'non c&#039;è più', $this->avvisi() );
		$eliminata = $this->sezione();
		wp_delete_post( $eliminata, true );
		$this->assertSame( 'scomparsa', PaginaIniziale::sezione()['stato'] );
		$this->assertStringContainsString( 'trasparenza-pagina-iniziale-sezione', $this->avvisi() );
		update_option( VecchiIndirizzi::OPZIONE_SEZIONE, (string) self::factory()->post->create() );
		$this->assertSame( 'scomparsa', PaginaIniziale::sezione()['stato'], 'Un articolo non è una pagina.' );
		update_option( VecchiIndirizzi::OPZIONE_SEZIONE, 'non un numero' );
		$this->assertSame( 'scomparsa', PaginaIniziale::sezione()['stato'] );

		// Lettura fallita dell'opzione, o della sola pagina: non e "mai scelta" ne "eliminata".
		$guasta = $this->sezione();
		$this->guasto( VecchiIndirizzi::OPZIONE_SEZIONE );
		$this->assertSame( 'illeggibile', PaginaIniziale::sezione()['stato'], 'Guasto sull\'opzione.' );
		$this->assertStringContainsString( 'trasparenza-pagina-iniziale-sezione-illeggibile', $this->avvisi() );
		$this->ripara();
		$this->assertSame( 'buona', PaginaIniziale::sezione()['stato'] );
		clean_post_cache( $guasta );
		$this->guasto( "{$GLOBALS['wpdb']->posts} WHERE ID = {$guasta}" );
		$this->assertSame( 'illeggibile', PaginaIniziale::sezione()['stato'], 'Guasto sulla sola pagina.' );
		$avvisi = $this->avvisi();
		$this->assertStringContainsString( 'trasparenza-pagina-iniziale-sezione-illeggibile', $avvisi );
		$this->assertStringNotContainsString( 'non c&#039;è più', $avvisi );
		$this->ripara();
		clean_post_cache( $guasta );
		$this->assertSame( 'buona', PaginaIniziale::sezione()['stato'] );
		wp_delete_post( $guasta, true );

		$pagina = $this->sezione();
		$this->assertSame( 'buona', PaginaIniziale::sezione()['stato'] );
		$this->assertSame( '', $this->avvisi() );

		foreach ( array(
			array( 'post_status' => 'draft' ),
			array( 'post_status' => 'private' ),
			array( 'post_status' => 'trash' ),
			array( 'post_password' => 'segreta' ),
		) as $campi ) {
			wp_update_post( array_merge( array( 'ID' => $pagina ), $campi, array( 'post_status' => $campi['post_status'] ?? 'publish' ) ) );
			$this->assertSame( 'non_aperta', PaginaIniziale::sezione()['stato'], (string) wp_json_encode( $campi ) );
			$avvisi = $this->avvisi();
			$this->assertStringContainsString( 'trasparenza-pagina-iniziale-sezione', $avvisi );
			$this->assertStringContainsString( 'non si apre a chi legge', $avvisi );
			$this->assertStringNotContainsString( 'trasparenza-pagina-iniziale-manca', $avvisi, 'Il collegamento non si controlla.' );
			wp_update_post(
				array(
					'ID'            => $pagina,
					'post_status'   => 'publish',
					'post_password' => '',
				)
			);
		}

		wp_update_post(
			array(
				'ID'           => $pagina,
				'post_content' => 'Pagina senza il codice breve',
			)
		);
		$this->assertSame( 'senza_codice', PaginaIniziale::sezione()['stato'] );
		$this->assertStringContainsString( '[amministrazione_trasparente]', $this->avvisi() );
		wp_update_post(
			array(
				'ID'           => $pagina,
				'post_content' => '[amministrazione_trasparente]',
			)
		);

		// La grafia del PNA 2025, con la T maiuscola, e ammessa come quella della legge.
		wp_update_post(
			array(
				'ID'         => $pagina,
				'post_title' => 'Amministrazione Trasparente',
			)
		);
		$this->assertSame( 'buona', PaginaIniziale::sezione()['stato'] );
		$this->assertStringNotContainsString( 'trasparenza-pagina-iniziale-titolo', $this->avvisi() );

		// Le altre maiuscole contano, come gli spazi in piu e le altre parole.
		foreach ( array( 'AMMINISTRAZIONE TRASPARENTE', 'amministrazione Trasparente', 'Amministrazione  trasparente', 'Trasparenza', 'amministrazione trasparente' ) as $titolo ) {
			wp_update_post(
				array(
					'ID'         => $pagina,
					'post_title' => $titolo,
				)
			);
			$this->assertSame( 'altro_titolo', PaginaIniziale::sezione()['stato'], $titolo );
			$avvisi = $this->avvisi();
			$this->assertStringContainsString( 'trasparenza-pagina-iniziale-titolo', $avvisi, $titolo );
			$this->assertStringContainsString( esc_html( $titolo ), $avvisi );
			$this->assertStringContainsString( 'Amministrazione Trasparente', $avvisi, 'L\'avviso dice tutte e due le grafie.' );
		}

		// Il titolo esce con escaping.
		wp_update_post(
			array(
				'ID'         => $pagina,
				'post_title' => 'Trasparenza <b>x</b>',
			)
		);
		$this->assertStringNotContainsString( '<b>x</b>', $this->avvisi() );
		$this->assertStringNotContainsString( '<b>x</b>', PaginaIniziale::riquadro() );

		wp_update_post(
			array(
				'ID'         => $pagina,
				'post_title' => 'Amministrazione trasparente',
			)
		);
		$this->assertSame( '', $this->avvisi() );

		// Chi non amministra la sezione non vede niente; e il sito nemmeno.
		wp_update_post(
			array(
				'ID'         => $pagina,
				'post_title' => 'Trasparenza',
			)
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( '', $this->avvisi() );
		$this->assertSame( 10, has_action( 'admin_notices', array( PaginaIniziale::class, 'mostra_avvisi' ) ), 'Gli avvisi stanno solo in bacheca.' );
	}

	/**
	 * T-230: collegamenti che portano alla sezione con il testo giusto, nelle forme ammesse.
	 */
	public function test_t230_collegamento_trovato(): void {
		$this->sezione();
		$sezione = home_url( '/amministrazione-trasparente/' );
		$host    = (string) wp_parse_url( home_url(), PHP_URL_HOST );

		foreach ( array(
			'assoluto'          => '<a href="' . $sezione . '">Amministrazione trasparente</a>',
			'senza barra'       => '<a href="' . untrailingslashit( $sezione ) . '">Amministrazione trasparente</a>',
			'relativo'          => '<a href="/amministrazione-trasparente/">Amministrazione trasparente</a>',
			'relativo al posto' => '<a href="amministrazione-trasparente/">Amministrazione trasparente</a>',
			'senza schema'      => '<a href="//' . $host . '/amministrazione-trasparente/">Amministrazione trasparente</a>',
			'https'             => '<a href="https://' . $host . '/amministrazione-trasparente/">Amministrazione trasparente</a>',
			'www'               => '<a href="http://www.' . $host . '/amministrazione-trasparente/">Amministrazione trasparente</a>',
			'dominio maiuscolo' => '<a href="http://' . strtoupper( $host ) . '/amministrazione-trasparente/">Amministrazione trasparente</a>',
			'ancora'            => '<a href="' . $sezione . '#inizio">Amministrazione trasparente</a>',
			'parametri'         => '<a href="' . $sezione . '?da=piede">Amministrazione trasparente</a>',
			'spazi e marcatori' => "<a href=\"$sezione\">\n  <span>Amministrazione</span>&nbsp;<strong>trasparente</strong> </a>",
			'immagine'          => '<a href="' . $sezione . '"><img src="/logo.png" alt="Amministrazione trasparente"></a>',
			'etichetta'         => '<a href="' . $sezione . '" aria-label="Amministrazione trasparente"><svg></svg></a>',
			'piu collegamenti'  => '<a href="' . $sezione . '">Trasparenza</a><a href="' . $sezione . '">Amministrazione trasparente</a>',
			'codice breve'      => do_shortcode( '[' . PaginaIniziale::CODICE_BREVE . ']' ),
		) as $caso => $pezzo ) {
			$this->assertSame( 'presente', $this->stato( $pezzo ), $caso );
		}

		$this->assertSame( 'presente', $this->stato( '<a href="amministrazione-trasparente/">Amministrazione trasparente</a>', '<base href="' . home_url( '/' ) . '">' ), 'Con la base.' );
		$this->assertSame( 'manca', $this->stato( '<a href="amministrazione-trasparente/">Amministrazione trasparente</a>', '<base href="' . home_url( '/altro/' ) . '">' ), 'La base sposta gli indirizzi relativi.' );

		// Indirizzi senza permalink: i parametri della sezione devono esserci uguali.
		$this->set_permalink_structure( '' );
		$pagina = VecchiIndirizzi::sezione();
		$this->assertSame( 'presente', $this->stato( '<a href="' . home_url( '/?page_id=' . $pagina . '&amp;x=1' ) . '">Amministrazione trasparente</a>' ) );
		$this->assertSame( 'manca', $this->stato( '<a href="' . home_url( '/?page_id=' . ( $pagina + 1 ) ) . '">Amministrazione trasparente</a>' ) );
		$this->assertSame( 'manca', $this->stato( '<a href="' . home_url( '/' ) . '">Amministrazione trasparente</a>' ) );

		// Presente: nessun avviso, e la schermata lo dice.
		$this->set_permalink_structure( '/%postname%/' );
		$this->casa = self::casa( '<a href="' . $sezione . '">Amministrazione trasparente</a>' );
		$this->assertTrue( PaginaIniziale::conserva( PaginaIniziale::controlla() ) );
		$this->assertSame( '', $this->avvisi() );
		$this->assertStringContainsString( 'ha il collegamento alla sezione con il testo giusto', PaginaIniziale::riquadro() );
	}

	/**
	 * T-231: cio che non conta come collegamento; collegamento alla sezione con un altro testo.
	 */
	public function test_t231_manca_o_altro_testo(): void {
		$this->sezione();
		$sezione = home_url( '/amministrazione-trasparente/' );

		foreach ( array(
			'niente'             => '<p>Amministrazione trasparente</p>',
			'commento'           => '<!-- <a href="' . $sezione . '">Amministrazione trasparente</a> -->',
			'script'             => '<script>document.write(\'<a href="' . $sezione . '">Amministrazione trasparente</a>\');</script>',
			'stile'              => '<style>/* <a href="' . $sezione . '">Amministrazione trasparente</a> */</style>',
			'altra pagina'       => '<a href="' . home_url( '/trasparenza/' ) . '">Amministrazione trasparente</a>',
			'percorso piu lungo' => '<a href="' . $sezione . 'bandi/">Amministrazione trasparente</a>',
			'altro sito'         => '<a href="https://altro.example/amministrazione-trasparente/">Amministrazione trasparente</a>',
			'sottodominio'       => '<a href="http://at.' . wp_parse_url( home_url(), PHP_URL_HOST ) . '/amministrazione-trasparente/">Amministrazione trasparente</a>',
			'posta'              => '<a href="mailto:x@example.org">Amministrazione trasparente</a>',
			'altro schema'       => '<a href="ftp://' . wp_parse_url( home_url(), PHP_URL_HOST ) . '/amministrazione-trasparente/">Amministrazione trasparente</a>',
			'senza indirizzo'    => '<a>Amministrazione trasparente</a>',
		) as $caso => $pezzo ) {
			$this->assertSame( 'manca', $this->stato( $pezzo ), $caso );
		}

		foreach ( array(
			'Trasparenza'                 => '<a href="' . $sezione . '">Trasparenza</a>',
			'amministrazione Trasparente' => '<a href="' . $sezione . '">amministrazione Trasparente</a>',
			'AMMINISTRAZIONE TRASPARENTE' => '<a href="' . $sezione . '">AMMINISTRAZIONE TRASPARENTE</a>',
		) as $testo => $pezzo ) {
			$this->casa = self::casa( $pezzo );
			$esito      = PaginaIniziale::controlla();
			$this->assertSame( 'altro_testo', $esito['stato'], $testo );
			$this->assertSame( $testo, $esito['trovato'] );
		}

		// La grafia del PNA 2025 vale come quella della legge.
		$this->assertSame( 'presente', $this->stato( '<a href="' . $sezione . '">Amministrazione Trasparente</a>' ) );

		// In bacheca, con il rimedio.
		$this->casa = self::casa( '<p>niente</p>' );
		$this->assertTrue( PaginaIniziale::conserva( PaginaIniziale::controlla() ) );
		$avvisi = $this->avvisi();
		$this->assertStringContainsString( 'trasparenza-pagina-iniziale-manca', $avvisi );
		$this->assertStringContainsString( '[' . PaginaIniziale::CODICE_BREVE . ']', $avvisi );
		$this->assertStringContainsString( 'piè di pagina', $avvisi );
		$this->assertStringContainsString( 'trasparenza-pagina-iniziale-manca', PaginaIniziale::riquadro() );

		$this->casa = self::casa( '<a href="' . $sezione . '">Trasparenza <b>&lt;i&gt;</b></a>' );
		$this->assertTrue( PaginaIniziale::conserva( PaginaIniziale::controlla() ) );
		$avvisi = $this->avvisi();
		$this->assertStringContainsString( 'trasparenza-pagina-iniziale-altro-testo', $avvisi );
		$this->assertStringContainsString( 'Trasparenza &lt;i&gt;', $avvisi, 'Il testo trovato esce con escaping.' );
	}

	/**
	 * T-232: la richiesta, e i casi in cui il collegamento non si puo dire mancante.
	 */
	public function test_t232_non_verificabile(): void {
		$this->sezione();
		$sezione = home_url( '/amministrazione-trasparente/' );

		$this->casa = self::casa( '' );
		PaginaIniziale::controlla();
		$this->assertCount( 1, $this->richieste );
		$this->assertSame( home_url( '/' ), $this->richieste[0]['indirizzo'] );
		$parametri = $this->richieste[0]['parametri'];
		$this->assertSame( 0, $parametri['redirection'] );
		$this->assertTrue( $parametri['reject_unsafe_urls'] );
		$this->assertSame( PaginaIniziale::BYTE_LETTI, $parametri['limit_response_size'] );
		$this->assertSame( 1048576, PaginaIniziale::BYTE_LETTI );
		$this->assertGreaterThan( ControlloAccesso::BYTE_LETTI, PaginaIniziale::BYTE_LETTI );
		$this->assertSame( array(), $parametri['cookies'] );
		$this->assertLessThanOrEqual( ControlloAccesso::TEMPO_RICHIESTA, $parametri['timeout'] );

		foreach ( array(
			'richiesta' => new WP_Error( 'http_request_failed', 'cURL error 6' ),
			'rinvio'    => self::risposta( 301, '', array( 'location' => 'https://' . WP_TESTS_DOMAIN . '/' ) ),
			'codice'    => self::risposta( 401, '' ),
		) as $motivo => $risposta ) {
			$this->casa = $risposta;
			$esito      = PaginaIniziale::controlla();
			$this->assertSame( 'non_verificabile', $esito['stato'], $motivo );
			$this->assertSame( $motivo, $esito['motivo'] );
		}

		foreach ( array( 403, 404, 429, 500, 503 ) as $codice ) {
			$this->casa = self::risposta( $codice, '<a href="' . $sezione . '">Trasparenza</a>' );
			$esito      = PaginaIniziale::controlla();
			$this->assertSame( 'non_verificabile', $esito['stato'], (string) $codice );
			$this->assertSame( (string) $codice, $esito['dettaglio'] );
		}

		// Risposta 200 vuota, o lettore dell'HTML che manca: un guasto, non un'assenza.
		foreach ( array( '', "  \n " ) as $vuoto ) {
			$this->casa = self::risposta( 200, $vuoto );
			$esito      = PaginaIniziale::controlla();
			$this->assertSame( 'non_verificabile', $esito['stato'] );
			$this->assertSame( 'vuota', $esito['motivo'] );
		}
		$this->casa = self::casa( '<p>niente</p>' );
		PaginaIniziale::fissa_senza_lettore( true );
		$esito = PaginaIniziale::controlla();
		PaginaIniziale::fissa_senza_lettore( false );
		$this->assertSame( 'non_verificabile', $esito['stato'] );
		$this->assertSame( 'lettore', $esito['motivo'] );
		$this->assertTrue( PaginaIniziale::conserva( $esito ) );
		$this->assertStringContainsString( 'estensione dom', $this->avvisi() );
		$this->assertSame( 'manca', PaginaIniziale::controlla()['stato'], 'Con il lettore, la stessa pagina dice manca.' );

		// Pagina della sezione illeggibile: nessuna richiesta, e l'esito buono non diventa "senza sezione".
		$pagina     = VecchiIndirizzi::sezione();
		$this->casa = self::casa( '<a href="' . $sezione . '">Amministrazione trasparente</a>' );
		$this->assertTrue( PaginaIniziale::conserva( PaginaIniziale::controlla() ) );
		foreach ( array( VecchiIndirizzi::OPZIONE_SEZIONE, "{$GLOBALS['wpdb']->posts} WHERE ID = {$pagina}" ) as $pezzo ) {
			clean_post_cache( $pagina );
			$this->richieste = array();
			$this->guasto( $pezzo );
			$esito = PaginaIniziale::controlla();
			$this->ripara();
			$this->assertSame( 'non_verificabile', $esito['stato'], $pezzo );
			$this->assertSame( 'sezione_illeggibile', $esito['motivo'] );
			$this->assertSame( array(), $this->richieste, 'Niente chiesto in rete.' );
		}
		clean_post_cache( $pagina );

		// Pagina tagliata al limite: senza il collegamento giusto non si dice niente.
		$riempitivo = str_repeat( 'x', PaginaIniziale::BYTE_LETTI );
		$this->casa = self::risposta( 200, substr( '<html><body><p>' . $riempitivo, 0, PaginaIniziale::BYTE_LETTI ) );
		$esito      = PaginaIniziale::controlla();
		$this->assertSame( 'non_verificabile', $esito['stato'] );
		$this->assertSame( 'troncata', $esito['motivo'] );

		$this->casa = self::risposta( 200, substr( '<html><body><a href="' . $sezione . '">Trasparenza</a><p>' . $riempitivo, 0, PaginaIniziale::BYTE_LETTI ) );
		$this->assertSame( 'non_verificabile', PaginaIniziale::controlla()['stato'], 'Quello giusto potrebbe stare dopo il taglio.' );

		$this->casa = self::risposta( 200, substr( '<html><body><a href="' . $sezione . '">Amministrazione trasparente</a><p>' . $riempitivo, 0, PaginaIniziale::BYTE_LETTI ) );
		$this->assertSame( 'presente', PaginaIniziale::controlla()['stato'], 'Trovato prima del taglio.' );

		// Una pagina lunga ma intera si legge fino in fondo.
		$this->casa = self::casa( str_repeat( '<p>notizia</p>', 20000 ) . '<a href="' . $sezione . '">Amministrazione trasparente</a>' );
		$this->assertGreaterThan( ControlloAccesso::BYTE_LETTI, strlen( (string) $this->casa['body'] ) );
		$this->assertSame( 'presente', PaginaIniziale::controlla()['stato'] );

		// In bacheca, con il motivo.
		$this->casa = self::risposta( 403, '' );
		$this->assertTrue( PaginaIniziale::conserva( PaginaIniziale::controlla() ) );
		$avvisi = $this->avvisi();
		$this->assertStringContainsString( 'trasparenza-pagina-iniziale-non-verificabile', $avvisi );
		$this->assertStringContainsString( '403', $avvisi );
		$this->assertStringNotContainsString( 'trasparenza-pagina-iniziale-manca', $avvisi );
	}

	/**
	 * T-233: il controllo parte con il compito e il pulsante dell'accesso, a se e con un esito suo.
	 */
	public function test_t233_compito_pulsante_e_casi(): void {
		// Senza pagina della sezione: nessuna richiesta.
		$esito = PaginaIniziale::controlla();
		$this->assertSame( 'senza_sezione', $esito['stato'] );
		$this->assertSame( array(), $this->richieste );

		// La sezione e la pagina iniziale: il collegamento non serve, il nome si controlla.
		$pagina = $this->sezione();
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $pagina );
		$esito = PaginaIniziale::controlla();
		$this->assertSame( 'sezione_in_home', $esito['stato'] );
		$this->assertSame( array(), $this->richieste );
		$this->assertTrue( PaginaIniziale::conserva( $esito ) );
		$this->assertSame( '', $this->avvisi() );
		$this->assertStringContainsString( 'è la pagina iniziale del sito', PaginaIniziale::riquadro() );
		wp_update_post(
			array(
				'ID'         => $pagina,
				'post_title' => 'Trasparenza',
			)
		);
		$this->assertStringContainsString( 'trasparenza-pagina-iniziale-titolo', $this->avvisi() );
		wp_update_post(
			array(
				'ID'         => $pagina,
				'post_title' => 'Amministrazione trasparente',
			)
		);
		update_option( 'show_on_front', 'posts' );

		// La mappa dei link non esce (file della corrispondenza guasto): il controllo della pagina iniziale gira lo stesso.
		AtMap::fissa( $this->cartella . 'manca.json', $this->cartella );
		$this->assertWPError( AtMap::mappa_json() );
		delete_option( PaginaIniziale::OPZIONE );
		$this->casa = self::casa( '<p>niente</p>' );
		do_action( ControlloAccesso::EVENTO ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- il compito del componente, con il suo prefisso.
		$this->assertSame( 'manca', PaginaIniziale::esito()['stato'] );
		$this->assertSame( 'non_verificabile', ControlloAccesso::esito()['stato'], 'Esiti separati.' );
		AtMap::fissa( null, $this->cartella );

		// Il tempo del controllo degli indirizzi finito: non tocca la pagina iniziale.
		ControlloAccesso::fissa_limite( 1 );
		$this->casa = self::casa( '<a href="' . get_permalink( $pagina ) . '">Amministrazione trasparente</a>' );
		do_action( ControlloAccesso::EVENTO ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- il compito del componente, con il suo prefisso.
		$this->assertSame( 'presente', PaginaIniziale::esito()['stato'] );
		ControlloAccesso::fissa_limite( null );

		// Il pulsante: conserva tutti e due; senza nonce o permesso niente.
		delete_option( PaginaIniziale::OPZIONE );
		$this->richieste = array();
		$this->assertSame( 'nonce', ControlloAccesso::premi( array() )['codice'] );
		$this->assertNull( PaginaIniziale::esito() );
		$amministra = get_current_user_id();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 'permesso', ControlloAccesso::premi( array( '_wpnonce' => wp_create_nonce( ControlloAccesso::AZIONE ) ) )['codice'] );
		$this->assertSame( array(), $this->richieste );
		wp_set_current_user( $amministra );
		$this->assertSame( 'salvato', ControlloAccesso::premi( array( '_wpnonce' => wp_create_nonce( ControlloAccesso::AZIONE ) ) )['codice'] );
		$this->assertSame( 'presente', PaginaIniziale::esito()['stato'] );
		$this->assertIsArray( ControlloAccesso::esito() );

		// L'esito della pagina iniziale che non si scrive: il pulsante lo dice.
		$filtro = static function ( $nuovo, $vecchio ) {
			return $vecchio;
		};
		add_filter( 'pre_update_option_' . PaginaIniziale::OPZIONE, $filtro, 10, 2 );
		$this->casa = self::casa( '<p>niente</p>' );
		$this->assertSame( 'scrittura', ControlloAccesso::premi( array( '_wpnonce' => wp_create_nonce( ControlloAccesso::AZIONE ) ) )['codice'] );
		$this->assertSame( 'presente', PaginaIniziale::esito()['stato'], 'Resta l\'esito di prima.' );
		remove_filter( 'pre_update_option_' . PaginaIniziale::OPZIONE, $filtro, 10 );

		// La schermata "Mappa dei link" mostra la parte sua prima del pulsante.
		$schermata = SchermataMappaLink::schermata();
		$this->assertStringContainsString( 'Nome della sezione e collegamento dalla pagina iniziale', $schermata );
		$this->assertLessThan( strpos( $schermata, 'value="' . ControlloAccesso::AZIONE . '"' ), strpos( $schermata, 'Nome della sezione e collegamento' ) );
	}

	/**
	 * T-234: esito che non vale piu, esito che non si legge o scritto male.
	 */
	public function test_t234_esito_vecchio_o_illeggibile(): void {
		$pagina = $this->sezione();
		$this->assertStringContainsString( 'Nessun controllo del collegamento', PaginaIniziale::riquadro() );

		$this->casa = self::casa( '<p>niente</p>' );
		$this->assertTrue( PaginaIniziale::conserva( PaginaIniziale::controlla() ) );
		$this->assertStringContainsString( 'trasparenza-pagina-iniziale-manca', $this->avvisi() );

		// Cambia l'indirizzo della pagina della sezione.
		wp_update_post(
			array(
				'ID'        => $pagina,
				'post_name' => 'trasparenza-nuova',
			)
		);
		$avvisi = $this->avvisi();
		$this->assertStringContainsString( 'trasparenza-pagina-iniziale-da-ricontrollare', $avvisi );
		$this->assertStringNotContainsString( 'trasparenza-pagina-iniziale-manca', $avvisi, 'L\'esito vecchio non si mostra.' );
		$this->assertStringNotContainsString( 'trasparenza-pagina-iniziale-manca', PaginaIniziale::riquadro() );
		$this->assertTrue( PaginaIniziale::conserva( PaginaIniziale::controlla() ) );
		$this->assertStringContainsString( 'trasparenza-pagina-iniziale-manca', $this->avvisi() );

		// Cambia la pagina scelta.
		$altra = $this->sezione( array( 'post_name' => 'sezione-due' ) );
		$this->assertNotSame( $pagina, $altra );
		$this->assertStringContainsString( 'trasparenza-pagina-iniziale-da-ricontrollare', $this->avvisi() );
		$this->assertTrue( PaginaIniziale::conserva( PaginaIniziale::controlla() ) );

		// Cambia l'indirizzo del sito.
		update_option( 'home', 'https://' . WP_TESTS_DOMAIN );
		$this->assertStringContainsString( 'trasparenza-pagina-iniziale-da-ricontrollare', $this->avvisi() );
		update_option( 'home', 'http://' . WP_TESTS_DOMAIN );
		$this->assertStringContainsString( 'trasparenza-pagina-iniziale-manca', $this->avvisi() );

		// Bacheca in HTTPS con il sito in http: il compito e la bacheca vedono gli stessi indirizzi.
		$this->assertTrue( PaginaIniziale::conserva( PaginaIniziale::controlla() ) );
		$_SERVER['HTTPS'] = 'on';
		$this->assertStringStartsWith( 'https://', home_url( '/' ), 'La richiesta in HTTPS cambia home_url().' );
		$this->assertStringNotContainsString( 'da-ricontrollare', $this->avvisi(), 'Il controllo del compito vale anche nella bacheca in HTTPS.' );
		$this->richieste = array();
		$this->assertTrue( PaginaIniziale::conserva( PaginaIniziale::controlla() ) );
		$this->assertSame( 'http://' . WP_TESTS_DOMAIN . '/', $this->richieste[0]['indirizzo'], 'Si chiede la pagina iniziale pubblica, in http.' );
		$this->assertSame( 'http://' . WP_TESTS_DOMAIN . '/', PaginaIniziale::esito()['casa'] );
		unset( $_SERVER['HTTPS'] );
		$this->assertStringNotContainsString( 'da-ricontrollare', $this->avvisi(), 'E viceversa.' );

		// Ogni riferimento conta da solo, anche l'indirizzo della pagina iniziale.
		$esito = PaginaIniziale::esito();
		foreach ( array(
			'pagina'  => 0,
			'sezione' => 'http://altro.example/',
			'casa'    => 'http://altro.example/',
		) as $campo => $valore ) {
			$diverso           = $esito;
			$diverso[ $campo ] = $valore;
			$this->assertFalse( PaginaIniziale::attuale( $diverso, $altra ), $campo );
		}
		$this->assertTrue( PaginaIniziale::attuale( $esito, $altra ) );

		// Un esito presente diventa vecchio allo stesso modo.
		$this->casa = self::casa( '<a href="' . get_permalink( $altra ) . '">Amministrazione trasparente</a>' );
		$this->assertTrue( PaginaIniziale::conserva( PaginaIniziale::controlla() ) );
		$this->assertSame( '', $this->avvisi() );
		update_option( VecchiIndirizzi::OPZIONE_SEZIONE, (string) $pagina );
		$this->assertStringContainsString( 'trasparenza-pagina-iniziale-da-ricontrollare', $this->avvisi() );
		$this->assertStringNotContainsString( 'testo giusto', PaginaIniziale::riquadro() );
		update_option( VecchiIndirizzi::OPZIONE_SEZIONE, (string) $altra );

		// Esito che non si legge.
		global $wpdb;
		$wpdb->suppress_errors( true );
		add_filter(
			'query',
			static function ( $sql ) {
				return str_contains( (string) $sql, PaginaIniziale::OPZIONE ) && 0 === strpos( ltrim( (string) $sql ), 'SELECT' ) ? 'SELECT 1 FROM tabella_inesistente_per_prova' : $sql;
			}
		);
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( PaginaIniziale::OPZIONE, 'options' );
		$this->assertWPError( PaginaIniziale::esito() );
		$this->assertStringContainsString( 'trasparenza-pagina-iniziale-illeggibile', $this->avvisi() );
		$this->assertStringNotContainsString( 'Nessun controllo del collegamento', PaginaIniziale::riquadro() );
		remove_all_filters( 'query' );
		$wpdb->suppress_errors( false );

		// Esito scritto male, anche in un solo campo che poi si legge.
		update_option( PaginaIniziale::OPZIONE, array( 'stato' => 'presente' ), false );
		$this->assertWPError( PaginaIniziale::esito() );
		$buono = PaginaIniziale::controlla();
		foreach ( array( 'quando', 'stato', 'motivo', 'dettaglio', 'trovato', 'pagina', 'sezione', 'casa' ) as $campo ) {
			$guasto           = $buono;
			$guasto[ $campo ] = array();
			update_option( PaginaIniziale::OPZIONE, $guasto, false );
			$this->assertWPError( PaginaIniziale::esito(), $campo );
		}
		$this->assertStringContainsString( 'trasparenza-pagina-iniziale-illeggibile', $this->avvisi() );
		delete_option( PaginaIniziale::OPZIONE );
		$this->assertNull( PaginaIniziale::esito() );
		$this->assertSame( '', $this->avvisi() );
	}

	/**
	 * T-235: il codice breve del collegamento pronto.
	 */
	public function test_t235_codice_breve(): void {
		$this->assertTrue( shortcode_exists( PaginaIniziale::CODICE_BREVE ) );
		$this->assertSame( '', do_shortcode( '[' . PaginaIniziale::CODICE_BREVE . ']' ), 'Senza pagina della sezione niente.' );

		$pagina = $this->sezione();
		$html   = do_shortcode( '[' . PaginaIniziale::CODICE_BREVE . ']' );
		$this->assertSame( '<a class="trasparenza-collegamento-sezione" href="' . esc_url( (string) get_permalink( $pagina ) ) . '">Amministrazione trasparente</a>', $html );

		// Il testo e il nome della radice dell'albero distribuito, quello della norma.
		$albero = json_decode( (string) file_get_contents( FILE_ALBERATURA ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- file del pacchetto.
		$radice = array_values( array_filter( $albero['nodi'], static fn( $nodo ) => null === ( $nodo['padre'] ?? null ) ) );
		$this->assertCount( 1, $radice );
		$this->assertSame( 'Amministrazione trasparente', $radice[0]['nome'] );
		$this->assertSame( $radice[0]['nome'], Alberatura::NOME_SEZIONE );
		$this->assertStringContainsString( '>' . esc_html( $radice[0]['nome'] ) . '</a>', $html );

		// Il testo e fisso: gli attributi non lo cambiano.
		$this->assertSame( $html, do_shortcode( '[' . PaginaIniziale::CODICE_BREVE . ' testo="Trasparenza"]' ) );

		// Con un titolo sbagliato il testo resta quello della norma.
		wp_update_post(
			array(
				'ID'         => $pagina,
				'post_title' => 'Trasparenza',
			)
		);
		$this->assertStringContainsString( '>Amministrazione trasparente</a>', do_shortcode( '[' . PaginaIniziale::CODICE_BREVE . ']' ) );

		// Pagina che non si apre: niente, mai un collegamento rotto.
		foreach ( array( array( 'post_status' => 'draft' ), array( 'post_status' => 'private' ), array( 'post_password' => 'segreta' ) ) as $campi ) {
			wp_update_post( array_merge( array( 'ID' => $pagina ), $campi ) );
			$this->assertSame( '', do_shortcode( '[' . PaginaIniziale::CODICE_BREVE . ']' ), (string) wp_json_encode( $campi ) );
			wp_update_post(
				array(
					'ID'            => $pagina,
					'post_status'   => 'publish',
					'post_password' => '',
				)
			);
		}

		wp_trash_post( $pagina );
		$this->assertSame( '', do_shortcode( '[' . PaginaIniziale::CODICE_BREVE . ']' ) );

		// Sezione non avviata: niente.
		wp_untrash_post( $pagina );
		wp_update_post(
			array(
				'ID'          => $pagina,
				'post_status' => 'publish',
			)
		);
		$this->assertNotSame( '', do_shortcode( '[' . PaginaIniziale::CODICE_BREVE . ']' ) );
		Avvio::azzera();
		$this->assertSame( '', do_shortcode( '[' . PaginaIniziale::CODICE_BREVE . ']' ) );
		$this->assertSame( '', $this->avvisi() );
	}
}
