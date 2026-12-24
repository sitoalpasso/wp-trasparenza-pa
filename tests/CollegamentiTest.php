<?php
/**
 * Prove dei collegamenti da una voce a un'altra parte del sito: righe T-236..T-241.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa\Tests;

use TrasparenzaPa\Accessibilita;
use TrasparenzaPa\AccessoCivico;
use TrasparenzaPa\Alberatura;
use TrasparenzaPa\Avvio;
use TrasparenzaPa\Collegamenti;
use TrasparenzaPa\PaginaPubblica;
use TrasparenzaPa\Permessi;
use TrasparenzaPa\Piao;
use TrasparenzaPa\RegistroAccessi;
use TrasparenzaPa\Responsabile;
use TrasparenzaPa\Rinvii;
use TrasparenzaPa\SchedaContenuto;
use TrasparenzaPa\SchermataCollegamenti;
use TrasparenzaPa\SchermataRinvii;
use TrasparenzaPa\StatiObbligo;
use TrasparenzaPa\VecchiIndirizzi;
use WP_UnitTestCase;
use const TrasparenzaPa\TIPO_CONTENUTO;
use const TrasparenzaPa\FILE_ALBERATURA;

/**
 * Forma, verifica, salvataggio, pagina pubblica e schermata dei collegamenti.
 */
class CollegamentiTest extends WP_UnitTestCase {

	/**
	 * Albero finto.
	 *
	 * @var Alberatura
	 */
	private $albero;

	/**
	 * Pagina della sezione.
	 *
	 * @var int
	 */
	private $sezione;

	/**
	 * Sezione registrata, albero finto, pagina della sezione, nessun collegamento, permesso a un utente.
	 */
	public function set_up(): void {
		parent::set_up();

		\Conformita_Core_Sezioni::azzera();
		Avvio::azzera();
		Avvio::esegui();

		PaginaPubblica::fissa_file( __DIR__ . '/dati/albero-rinvii.json' );
		PaginaPubblica::da_init();
		$albero = PaginaPubblica::albero();
		$this->assertInstanceOf( Alberatura::class, $albero );
		$this->albero = $albero;

		$this->set_permalink_structure( '/%postname%/' );

		$this->sezione = (int) self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Amministrazione trasparente',
				'post_name'    => 'amministrazione-trasparente',
				'post_content' => '[' . PaginaPubblica::CODICE_BREVE . ']',
			)
		);
		update_option( VecchiIndirizzi::OPZIONE_SEZIONE, (string) $this->sezione );

		foreach ( array( Collegamenti::OPZIONE, Collegamenti::OPZIONE_DOMINI, Rinvii::OPZIONE, StatiObbligo::OPZIONE, Piao::OPZIONE ) as $opzione ) {
			delete_option( $opzione );
		}

		update_option( 'date_format', 'd/m/Y' );

		$utente = self::factory()->user->create( array( 'role' => 'editor' ) );
		get_user_by( 'id', $utente )->add_cap( Permessi::AMMINISTRAZIONE );
		wp_set_current_user( $utente );
	}

	/**
	 * Rimette l'albero finto e toglie i guasti.
	 */
	public function tear_down(): void {
		global $wpdb;

		remove_all_filters( 'query' );
		$wpdb->suppress_errors( false );
		PaginaPubblica::fissa_file( __DIR__ . '/dati/albero-finto.json' );
		PaginaPubblica::da_init();

		parent::tear_down();
	}

	/**
	 * Un collegamento a un indirizzo.
	 *
	 * @param string $indirizzo Indirizzo.
	 * @return array<string, string>
	 */
	private function a_indirizzo( string $indirizzo ): array {
		return array(
			'indirizzo' => $indirizzo,
			'arrivo'    => '',
			'etichetta' => 'Atti delle procedure, nella pagina Bandi',
			'data'      => '2026-01-15',
		);
	}

	/**
	 * Un collegamento a un'altra voce.
	 *
	 * @param string $arrivo Voce di arrivo.
	 * @return array<string, string>
	 */
	private function a_voce( string $arrivo ): array {
		return array(
			'indirizzo' => '',
			'arrivo'    => $arrivo,
			'etichetta' => 'Dati nella voce Alfa',
			'data'      => '2026-01-15',
		);
	}

	/**
	 * Un contenuto pubblicato e non scaduto in una voce.
	 *
	 * @param string $voce Voce.
	 * @return int
	 */
	private function contenuto( string $voce ): int {
		$id = (int) self::factory()->post->create(
			array(
				'post_type'   => TIPO_CONTENUTO,
				'post_status' => 'publish',
				'post_title'  => 'Contenuto di ' . $voce,
			)
		);
		add_post_meta( $id, SchedaContenuto::META_COLLOCAZIONE, $voce );
		$this->assertTrue( conformita_core_imposta_fine_pubblicazione( $id, '2099-12-31' ) );

		return $id;
	}

	/**
	 * Una pagina del sito.
	 *
	 * @param array<string, mixed> $campi Campi.
	 * @return string Indirizzo.
	 */
	private function pagina_sito( array $campi = array() ): string {
		$id = (int) self::factory()->post->create(
			array_merge(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => 'Bandi di gara',
					'post_content' => 'Gli atti delle procedure.',
				),
				$campi
			)
		);

		return (string) get_permalink( $id );
	}

	/**
	 * Una richiesta come la manderebbe il modulo.
	 *
	 * @param string                     $voce         Voce.
	 * @param mixed                      $collegamento Campi.
	 * @param array<string, string>|null $partenza     Valori all'apertura.
	 * @return array<string, mixed>
	 */
	private function richiesta( string $voce, $collegamento, ?array $partenza = null ): array {
		return array(
			'_wpnonce'                            => wp_create_nonce( SchermataCollegamenti::AZIONE ),
			SchermataCollegamenti::CAMPO_VOCE     => $voce,
			SchermataCollegamenti::CAMPO          => $collegamento,
			SchermataCollegamenti::CAMPO_PARTENZA => $partenza ?? Collegamenti::vuoto(),
		);
	}

	/**
	 * La pagina pubblica di una voce.
	 *
	 * @param string $voce Voce.
	 * @return string
	 */
	private function pubblica( string $voce ): string {
		return PaginaPubblica::disegna( $this->albero, $voce, (string) get_permalink( $this->sezione ) );
	}

	/**
	 * La schermata dei rinvii.
	 *
	 * @return string
	 */
	private function schermata(): string {
		ob_start();

		try {
			SchermataRinvii::mostra();
		} finally {
			$html = (string) ob_get_clean();
		}

		return $html;
	}

	/**
	 * Fa fallire le letture che cominciano con un testo.
	 *
	 * @param string $inizio Inizio dell'interrogazione.
	 */
	private function guasta( string $inizio ): void {
		global $wpdb;

		$wpdb->suppress_errors( true );
		add_filter(
			'query',
			static function ( $sql ) use ( $inizio, $wpdb ) {
				return 0 === strpos( (string) $sql, $inizio ) ? 'SELECT 1 FROM ' . $wpdb->options . '_inesistente' : $sql;
			}
		);
	}

	/**
	 * T-236: la forma del collegamento e i domini.
	 */
	public function test_t236_forma(): void {
		$casa = (string) wp_parse_url( home_url(), PHP_URL_HOST );

		$this->assertSame( Collegamenti::vuoto(), Collegamenti::controlla( $this->albero, 'zeta_uno', Collegamenti::vuoto(), array() ) );
		$this->assertSame( $this->a_voce( 'alfa' ), Collegamenti::controlla( $this->albero, 'zeta_uno', $this->a_voce( 'alfa' ), array() ) );

		foreach ( array(
			'stesso sito'        => 'http://' . $casa . '/bandi/',
			'con www'            => 'http://www.' . $casa . '/bandi/',
			'dominio dichiarato' => 'https://ente.example.it/bandi/',
			'dichiarato con www' => 'https://www.ente.example.it/bandi/',
		) as $caso => $indirizzo ) {
			$this->assertSame( $this->a_indirizzo( $indirizzo ), Collegamenti::controlla( $this->albero, 'zeta_uno', $this->a_indirizzo( $indirizzo ), array( 'ente.example.it' ) ), $caso );
		}

		$sezione = (string) get_permalink( $this->sezione );

		foreach ( array(
			'altro sito'          => array( $this->a_indirizzo( 'https://altro.example.org/bandi/' ), 'non è del sito dell\'ente' ),
			'sottodominio'        => array( $this->a_indirizzo( 'http://at.' . $casa . '/bandi/' ), 'non è del sito dell\'ente' ),
			'dominio non scritto' => array( $this->a_indirizzo( 'https://ente.example.it/bandi/' ), 'non è del sito dell\'ente' ),
			'pagina iniziale'     => array( $this->a_indirizzo( home_url( '/' ) ), 'pagina iniziale' ),
			'pagina iniziale 2'   => array( $this->a_indirizzo( untrailingslashit( home_url( '/' ) ) ), 'pagina iniziale' ),
			'iniziale con query'  => array( $this->a_indirizzo( home_url( '/?utm=1' ) ), 'pagina iniziale' ),
			'iniziale dichiarata' => array( $this->a_indirizzo( 'https://ente.example.it/' ), 'pagina iniziale' ),
			'iniziale dich. 2'    => array( $this->a_indirizzo( 'https://www.ente.example.it' ), 'pagina iniziale' ),
			'pagina sezione'      => array( $this->a_indirizzo( $sezione ), 'pagina della sezione' ),
			'voce a mano'         => array( $this->a_indirizzo( add_query_arg( PaginaPubblica::PARAMETRO_VOCE, 'alfa', $sezione ) ), 'sceglierla dall\'elenco' ),
			'non web'             => array( $this->a_indirizzo( 'ftp://' . $casa . '/bandi/' ), 'indirizzo web completo' ),
			'tutti e due'         => array( array_merge( $this->a_voce( 'alfa' ), array( 'indirizzo' => 'http://' . $casa . '/bandi/' ) ), 'uno dei due' ),
			'nessuno dei due'     => array( array_merge( $this->a_voce( 'alfa' ), array( 'arrivo' => '' ) ), 'uno dei due' ),
			'arrivo inesistente'  => array( $this->a_voce( 'nessuna' ), 'voce di arrivo' ),
			'arrivo radice'       => array( $this->a_voce( 'radice' ), 'voce di arrivo' ),
			'a se stessa'         => array( $this->a_voce( 'zeta_uno' ), 'sé stessa' ),
			'etichetta vuota'     => array( array_merge( $this->a_voce( 'alfa' ), array( 'etichetta' => '' ) ), 'etichetta' ),
			'etichetta codice'    => array( array_merge( $this->a_voce( 'alfa' ), array( 'etichetta' => '<b>x</b>' ) ), 'etichetta' ),
			'data strana'         => array( array_merge( $this->a_voce( 'alfa' ), array( 'data' => '2026-02-30' ) ), 'data' ),
			'data futura'         => array( array_merge( $this->a_voce( 'alfa' ), array( 'data' => '2999-01-01' ) ), 'dopo oggi' ),
			'campo mancante'      => array( array( 'arrivo' => 'alfa' ), 'tutti' ),
			'campo non testo'     => array( array_merge( $this->a_voce( 'alfa' ), array( 'arrivo' => array( 'alfa' ) ) ), 'tutti' ),
		) as $caso => list( $inviati, $parola ) ) {
			$errore = Collegamenti::controlla( $this->albero, 'zeta_uno', $inviati, str_contains( $caso, 'dich' ) ? array( 'ente.example.it' ) : array() );
			$this->assertWPError( $errore, $caso );
			$this->assertStringContainsString( $parola, $errore->get_error_message(), $caso );
		}

		// Una pagina della sezione senza la scelta nell'opzione, e una seconda pagina con il codice breve.
		delete_option( VecchiIndirizzi::OPZIONE_SEZIONE );
		$this->assertWPError( Collegamenti::controlla( $this->albero, 'zeta_uno', $this->a_indirizzo( $sezione ), array() ), 'Senza la scelta.' );
		$this->assertWPError( Collegamenti::controlla( $this->albero, 'zeta_uno', $this->a_indirizzo( add_query_arg( PaginaPubblica::PARAMETRO_VOCE, 'zeta_uno', $sezione ) ), array() ), 'La voce stessa senza la scelta.' );
		$seconda = (string) get_permalink(
			(int) self::factory()->post->create(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => 'Seconda sezione',
					'post_content' => 'Testo [' . PaginaPubblica::CODICE_BREVE . ']',
				)
			)
		);
		update_option( VecchiIndirizzi::OPZIONE_SEZIONE, (string) $this->sezione );
		$errore = Collegamenti::controlla( $this->albero, 'zeta_uno', $this->a_indirizzo( add_query_arg( PaginaPubblica::PARAMETRO_VOCE, 'alfa', $seconda ) ), array() );
		$this->assertWPError( $errore, 'Seconda pagina della sezione.' );
		$this->assertStringContainsString( 'sceglierla dall\'elenco', $errore->get_error_message() );

		// La pagina scelta come iniziale, anche con il suo numero; un'altra pagina con il numero passa.
		$iniziale = (int) self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Casa',
				'post_content' => 'x',
			)
		);
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $iniziale );
		$this->assertWPError( Collegamenti::controlla( $this->albero, 'zeta_uno', $this->a_indirizzo( home_url( '/?page_id=' . $iniziale ) ), array() ) );
		$this->assertWPError( Collegamenti::controlla( $this->albero, 'zeta_uno', $this->a_indirizzo( (string) get_permalink( $iniziale ) ), array() ) );
		$this->assertWPError( Collegamenti::controlla( $this->albero, 'zeta_uno', $this->a_indirizzo( home_url( '/' . get_post_field( 'post_name', $iniziale ) . '/' ) ), array() ), 'Con il suo indirizzo parlante.' );
		$altra = (int) url_to_postid( $this->pagina_sito( array( 'post_title' => 'Non casa' ) ) );
		$this->assertIsArray( Collegamenti::controlla( $this->albero, 'zeta_uno', $this->a_indirizzo( home_url( '/?page_id=' . $altra ) ), array() ) );
		update_option( 'show_on_front', 'posts' );

		$this->assertWPError( Collegamenti::controlla( $this->albero, 'radice', $this->a_voce( 'alfa' ), array() ), 'Partenza radice.' );
		$this->assertWPError( Collegamenti::controlla( $this->albero, 'nessuna', $this->a_voce( 'alfa' ), array() ), 'Partenza inesistente.' );

		// I domini.
		$this->assertSame( array( 'ente.example.it', 'servizi.ente.example.it' ), Collegamenti::controlla_domini( "ente.example.it\r\n\nservizi.ente.example.it\n" ) );
		$this->assertSame( array(), Collegamenti::controlla_domini( '' ) );

		foreach ( array(
			'troppi'      => "a.example.it\nb.example.it\nc.example.it\nd.example.it\ne.example.it\nf.example.it",
			'con schema'  => 'https://ente.example.it',
			'con www'     => 'www.ente.example.it',
			'maiuscole'   => 'Ente.example.it',
			'senza punto' => 'localhost',
			'doppio'      => "ente.example.it\nente.example.it",
			'questo sito' => preg_replace( '/^www\./', '', $casa ),
		) as $caso => $inviati ) {
			$this->assertWPError( Collegamenti::controlla_domini( $inviati ), $caso );
		}

		$this->assertWPError( Collegamenti::controlla_domini( array( 'ente.example.it' ) ) );
	}

	/**
	 * T-237: cosa c'e dall'altra parte, al salvataggio e in lettura.
	 */
	public function test_t237_verifica(): void {
		// Arrivo vuoto: catena o pagina intermedia vuota.
		$this->assertSame( 'non_valido', Collegamenti::verifica( $this->albero, 'zeta_uno', $this->a_voce( 'alfa' ) )['esito'] );

		$this->contenuto( 'alfa' );
		$this->assertSame( 'valido', Collegamenti::verifica( $this->albero, 'zeta_uno', $this->a_voce( 'alfa' ) )['esito'] );

		// Arrivo con contenuti propri e anche un collegamento: non e una catena.
		update_option( Collegamenti::OPZIONE, array( 'alfa' => $this->a_voce( 'zeta_due' ) + array( 'cambiato' => 1 ) ) );
		$this->assertSame( 'valido', Collegamenti::verifica( $this->albero, 'zeta_uno', $this->a_voce( 'alfa' ) )['esito'] );

		// Arrivo con il solo collegamento, o il solo rinvio: catena.
		update_option( Collegamenti::OPZIONE, array( 'zeta_due' => $this->a_voce( 'alfa' ) + array( 'cambiato' => 1 ) ) );
		update_option(
			Rinvii::OPZIONE,
			array(
				'zeta_due' => array(
					'banca'     => 'banca_uno',
					'indirizzo' => 'https://example.org/b',
					'etichetta' => 'B',
					'data'      => '2026-01-01',
				),
			)
		);
		$catena = Collegamenti::verifica( $this->albero, 'zeta_uno', $this->a_voce( 'zeta_due' ) );
		$this->assertSame( 'non_valido', $catena['esito'] );
		$this->assertStringContainsString( 'catena', $catena['motivo'] );

		// Stati della partenza e dell'arrivo.
		foreach ( array( StatiObbligo::NON_APPLICABILE, StatiObbligo::SOSPESO ) as $stato ) {
			update_option( StatiObbligo::OPZIONE, array( 'alfa' => $stato ) );
			$this->assertSame( 'non_valido', Collegamenti::verifica( $this->albero, 'zeta_uno', $this->a_voce( 'alfa' ) )['esito'], 'Arrivo ' . $stato );

			update_option( StatiObbligo::OPZIONE, array( 'zeta_uno' => $stato ) );
			$partenza = Collegamenti::verifica( $this->albero, 'zeta_uno', $this->a_voce( 'alfa' ) );
			$this->assertSame( 'non_valido', $partenza['esito'], 'Partenza ' . $stato );
			$this->assertStringContainsString( 'partenza', $partenza['motivo'] );
		}

		update_option( StatiObbligo::OPZIONE, array( 'alfa' => StatiObbligo::APPLICABILE ) );
		$this->assertSame( 'valido', Collegamenti::verifica( $this->albero, 'zeta_uno', $this->a_voce( 'alfa' ) )['esito'] );

		// Lettura fallita dei contenuti dell'arrivo: guasto, mai vuota.
		global $wpdb;
		$this->guasta( "SELECT p.ID FROM {$wpdb->posts} p WHERE p.post_type" );
		$this->assertSame( 'guasto', Collegamenti::verifica( $this->albero, 'zeta_uno', $this->a_voce( 'alfa' ) )['esito'] );
		remove_all_filters( 'query' );

		// Pagine di questo WordPress.
		$this->assertSame( 'valido', Collegamenti::verifica( $this->albero, 'zeta_uno', $this->a_indirizzo( $this->pagina_sito() ) )['esito'] );

		$vuota = Collegamenti::verifica( $this->albero, 'zeta_uno', $this->a_indirizzo( $this->pagina_sito( array( 'post_content' => '<!-- wp:paragraph --><p></p><!-- /wp:paragraph -->' ) ) ) );
		$this->assertSame( 'valido', $vuota['esito'] );
		$this->assertStringContainsString( 'non ha testo', $vuota['avviso'] );

		// Bozza, privata, con password, cestinata: l'indirizzo con il numero della pagina, che WordPress riconosce sempre.
		$cestinata = (int) self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => 'x',
			)
		);
		wp_trash_post( $cestinata );

		foreach ( array(
			'bozza'     => (int) self::factory()->post->create(
				array(
					'post_type'    => 'page',
					'post_status'  => 'draft',
					'post_content' => 'x',
				)
			),
			'privata'   => (int) self::factory()->post->create(
				array(
					'post_type'    => 'page',
					'post_status'  => 'private',
					'post_content' => 'x',
				)
			),
			'password'  => (int) self::factory()->post->create(
				array(
					'post_type'     => 'page',
					'post_status'   => 'publish',
					'post_password' => 'segreta',
					'post_content'  => 'x',
				)
			),
			'cestinata' => $cestinata,
		) as $caso => $id ) {
			$this->assertSame( 'non_valido', Collegamenti::verifica( $this->albero, 'zeta_uno', $this->a_indirizzo( home_url( '/?page_id=' . $id ) ) )['esito'], $caso );
		}

		$this->assertSame( 'valido', Collegamenti::verifica( $this->albero, 'zeta_uno', $this->a_indirizzo( home_url( '/?page_id=' . url_to_postid( $this->pagina_sito( array( 'post_title' => 'Altra' ) ) ) ) ) )['esito'], 'Pubblicata, con il numero.' );

		// Il numero conservato: cancellata e un numero che non esiste non sono guasti.
		$cancellata = (int) self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => 'x',
			)
		);
		wp_delete_post( $cancellata, true );
		$this->assertSame( 'non_valido', Collegamenti::verifica( $this->albero, 'zeta_uno', $this->a_indirizzo( home_url( '/x/' ) ), $cancellata )['esito'] );
		$this->assertSame( 'non_valido', Collegamenti::verifica( $this->albero, 'zeta_uno', $this->a_indirizzo( home_url( '/x/' ) ), 999999 )['esito'] );

		// Pubblicata ma scaduta: il componente comune la nasconde.
		$scaduto = $this->contenuto( 'zeta_due' );
		$this->assertTrue( conformita_core_imposta_fine_pubblicazione( $scaduto, '2020-01-01' ) );
		$this->assertTrue( conformita_core_scaduto( $scaduto ) );
		$esito = Collegamenti::verifica( $this->albero, 'zeta_uno', $this->a_indirizzo( home_url( '/x/' ) ), $scaduto );
		$this->assertSame( 'non_valido', $esito['esito'] );
		$this->assertStringContainsString( 'scaduta', $esito['motivo'] );

		// Lettura della pagina fallita: guasto.
		global $wpdb;
		$this->guasta( 'SELECT post_type, post_status, post_password, post_content FROM' );
		$this->assertSame( 'guasto', Collegamenti::verifica( $this->albero, 'zeta_uno', $this->a_indirizzo( home_url( '/x/' ) ), $cancellata )['esito'] );
		remove_all_filters( 'query' );

		// Lettura degli stati fallita: guasto, non "non dichiarato".
		$this->guasta( "SELECT option_value FROM {$wpdb->options} WHERE option_name = '" . StatiObbligo::OPZIONE . "'" );
		$this->assertSame( 'guasto', Collegamenti::verifica( $this->albero, 'zeta_uno', $this->a_voce( 'alfa' ) )['esito'] );
		remove_all_filters( 'query' );
		$wpdb->suppress_errors( false );
	}

	/**
	 * T-238: salvataggio, registro, verificatore, rifiuti, conflitto, domini.
	 */
	public function test_t238_salvataggi(): void {
		$indirizzo = $this->pagina_sito();

		$esito = SchermataCollegamenti::salva( $this->richiesta( 'zeta_uno', $this->a_indirizzo( $indirizzo ) ) );
		$this->assertSame( 'salvato', $esito['codice'], $esito['messaggio'] );

		$conservati = Collegamenti::conservati();
		$this->assertIsArray( $conservati );
		$this->assertSame( $indirizzo, $conservati['zeta_uno']['indirizzo'] );
		$this->assertGreaterThan( 0, $conservati['zeta_uno']['cambiato'] );

		$affidato = conformita_core_collegamento( \TrasparenzaPa\SEZIONE, SchermataCollegamenti::chiave( 'zeta_uno' ) );
		$this->assertIsArray( $affidato );
		$this->assertSame( $indirizzo, $affidato['indirizzo'] );
		$this->assertNotSame( SchermataCollegamenti::chiave( 'zeta_uno' ), \TrasparenzaPa\VerificaRinvii::chiave( 'zeta_uno' ), 'Chiave diversa da quella del rinvio.' );

		$tracce = conformita_core_voci_registro(
			array(
				'sezione' => \TrasparenzaPa\SEZIONE,
				'azione'  => SchermataCollegamenti::AZIONE_REGISTRO,
			)
		);
		$this->assertCount( 1, $tracce );
		$this->assertSame( 'zeta_uno', $tracce[0]['dettagli']['voce'] );
		$this->assertNull( $tracce[0]['dettagli']['indirizzo_prima'] );
		$this->assertSame( $indirizzo, $tracce[0]['dettagli']['indirizzo_dopo'] );

		// Conflitto: la partenza non e quella conservata.
		$esito = SchermataCollegamenti::salva( $this->richiesta( 'zeta_uno', Collegamenti::vuoto() ) );
		$this->assertSame( 'conflitto', $esito['codice'] );

		// Togliere: il verificatore lo lascia.
		$esito = SchermataCollegamenti::salva( $this->richiesta( 'zeta_uno', Collegamenti::vuoto(), $this->a_indirizzo( $indirizzo ) ) );
		$this->assertSame( 'salvato', $esito['codice'], $esito['messaggio'] );
		$this->assertArrayNotHasKey( 'zeta_uno', Collegamenti::conservati() );
		$this->assertNull( conformita_core_collegamento( \TrasparenzaPa\SEZIONE, SchermataCollegamenti::chiave( 'zeta_uno' ) ) );

		// Verso una voce: niente verificatore.
		$this->contenuto( 'alfa' );
		$this->assertSame( 'salvato', SchermataCollegamenti::salva( $this->richiesta( 'zeta_uno', $this->a_voce( 'alfa' ) ) )['codice'] );
		$this->assertNull( conformita_core_collegamento( \TrasparenzaPa\SEZIONE, SchermataCollegamenti::chiave( 'zeta_uno' ) ) );

		// Catena e voce vuota rifiutate, niente scritto.
		$prima = Collegamenti::conservati();
		$esito = SchermataCollegamenti::salva( $this->richiesta( 'alfa', $this->a_voce( 'zeta_due' ) ) );
		$this->assertSame( 'dati', $esito['codice'] );
		$this->assertSame( $prima, Collegamenti::conservati() );

		// Pagina vuota: salvato con avviso.
		$vuota = $this->pagina_sito(
			array(
				'post_title'   => 'Vuota',
				'post_content' => '',
			)
		);
		$esito = SchermataCollegamenti::salva( $this->richiesta( 'zeta_due', $this->a_indirizzo( $vuota ) ) );
		$this->assertSame( 'verifica', $esito['codice'] );
		$this->assertStringContainsString( 'non ha testo', $esito['messaggio'] );

		// Permesso e nonce.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 'permesso', SchermataCollegamenti::salva( $this->richiesta( 'alfa', Collegamenti::vuoto() ) )['codice'] );
		$con_permesso = self::factory()->user->create( array( 'role' => 'editor' ) );
		get_user_by( 'id', $con_permesso )->add_cap( Permessi::AMMINISTRAZIONE );
		wp_set_current_user( $con_permesso );
		$richiesta             = $this->richiesta( 'alfa', Collegamenti::vuoto() );
		$richiesta['_wpnonce'] = wp_create_nonce( SchermataRinvii::AZIONE );
		$this->assertSame( 'nonce', SchermataCollegamenti::salva( $richiesta )['codice'] );

		// Lettura fallita dei collegamenti: niente scritto.
		global $wpdb;
		$this->guasta( "SELECT option_value FROM {$wpdb->options} WHERE option_name = '" . Collegamenti::OPZIONE . "'" );
		$this->assertSame( 'lettura', SchermataCollegamenti::salva( $this->richiesta( 'alfa', $this->a_indirizzo( $indirizzo ) ) )['codice'] );
		remove_all_filters( 'query' );
		$wpdb->suppress_errors( false );

		// Domini: salvataggio con registro, conflitto.
		$domini = array(
			'_wpnonce'                            => wp_create_nonce( SchermataCollegamenti::AZIONE_DOMINI ),
			SchermataCollegamenti::CAMPO_DOMINI   => "ente.example.it\n",
			SchermataCollegamenti::CAMPO_PARTENZA => '',
		);
		$this->assertSame( 'salvato', SchermataCollegamenti::salva_domini( $domini )['codice'] );
		$this->assertSame( array( 'ente.example.it' ), Collegamenti::domini() );
		$this->assertCount(
			1,
			conformita_core_voci_registro(
				array(
					'sezione' => \TrasparenzaPa\SEZIONE,
					'azione'  => SchermataCollegamenti::AZIONE_REGISTRO_DOMINI,
				)
			)
		);
		$domini[ SchermataCollegamenti::CAMPO_DOMINI ] = '';
		$this->assertSame( 'conflitto', SchermataCollegamenti::salva_domini( $domini )['codice'] );
		$this->assertSame( array( 'ente.example.it' ), Collegamenti::domini() );
		// Il numero della pagina riletto diverso da quello scritto: non scritto.
		$this->assertSame( 'salvato', SchermataCollegamenti::salva( $this->richiesta( 'alfa', Collegamenti::vuoto() ) )['codice'] );
		add_filter(
			'pre_update_option_' . Collegamenti::OPZIONE,
			static function ( $valore ) {
				if ( isset( $valore['alfa'] ) ) {
					$valore['alfa']['pagina'] = 0;
				}

				return $valore;
			}
		);
		$this->assertSame( 'scrittura', SchermataCollegamenti::salva( $this->richiesta( 'alfa', $this->a_indirizzo( $indirizzo ) ) )['codice'] );
		remove_all_filters( 'pre_update_option_' . Collegamenti::OPZIONE );

		// Solo la rilettura dopo la scrittura fallisce: non confermato, senza dire che resta quello di prima.
		$wpdb->suppress_errors( true );
		$letture = 0;
		$armata  = false;
		add_action(
			'update_option_' . Collegamenti::OPZIONE,
			static function () use ( &$armata ) {
				$armata = true;
			}
		);
		add_filter(
			'query',
			static function ( $sql ) use ( $wpdb, &$letture, &$armata ) {
				if ( $armata && 0 === strpos( (string) $sql, "SELECT option_value FROM {$wpdb->options} WHERE option_name = '" . Collegamenti::OPZIONE . "'" ) ) {
					++$letture;

					return 'SELECT 1 FROM ' . $wpdb->options . '_inesistente';
				}

				return $sql;
			}
		);
		// Il numero conservato e 0 per il filtro di prima: risalvare uguale e un cambio.
		$esito = SchermataCollegamenti::salva( $this->richiesta( 'alfa', $this->a_indirizzo( $indirizzo ), $this->a_indirizzo( $indirizzo ) ) );
		remove_all_filters( 'query' );
		remove_all_actions( 'update_option_' . Collegamenti::OPZIONE );
		$wpdb->suppress_errors( false );
		$this->assertSame( 1, $letture, 'Una sola lettura fallita, la rilettura.' );
		$this->assertSame( 'scrittura', $esito['codice'] );
		$this->assertStringContainsString( 'non si è potuto confermare', $esito['messaggio'] );
		$this->assertStringNotContainsString( 'resta quello di prima', $esito['messaggio'] );
		$this->assertSame( $indirizzo, Collegamenti::conservati()['alfa']['indirizzo'], 'Il cambio era stato scritto.' );

		$domini[ SchermataCollegamenti::CAMPO_DOMINI ] = 'https://x';
		$this->assertSame( 'dati', SchermataCollegamenti::salva_domini( $domini )['codice'] );

		// Due domini: la partenza torna dal browser con CRLF, e non e un conflitto.
		$domini[ SchermataCollegamenti::CAMPO_DOMINI ]   = "ente.example.it\nservizi.example.it";
		$domini[ SchermataCollegamenti::CAMPO_PARTENZA ] = 'ente.example.it';
		$this->assertSame( 'salvato', SchermataCollegamenti::salva_domini( $domini )['codice'] );
		$domini[ SchermataCollegamenti::CAMPO_DOMINI ]   = 'ente.example.it';
		$domini[ SchermataCollegamenti::CAMPO_PARTENZA ] = "ente.example.it\r\nservizi.example.it\r\n";
		$this->assertSame( 'salvato', SchermataCollegamenti::salva_domini( $domini )['codice'] );
		$this->assertSame( array( 'ente.example.it' ), Collegamenti::domini() );

		// Rilettura dei domini fallita dopo la scrittura: non confermato.
		$wpdb->suppress_errors( true );
		$armata = false;
		add_action(
			'update_option_' . Collegamenti::OPZIONE_DOMINI,
			static function () use ( &$armata ) {
				$armata = true;
			}
		);
		add_filter(
			'query',
			static function ( $sql ) use ( $wpdb, &$armata ) {
				return $armata && 0 === strpos( (string) $sql, "SELECT option_value FROM {$wpdb->options} WHERE option_name = '" . Collegamenti::OPZIONE_DOMINI . "'" ) ? 'SELECT 1 FROM ' . $wpdb->options . '_inesistente' : $sql;
			}
		);
		$domini[ SchermataCollegamenti::CAMPO_DOMINI ]   = 'altro.example.it';
		$domini[ SchermataCollegamenti::CAMPO_PARTENZA ] = 'ente.example.it';
		$esito = SchermataCollegamenti::salva_domini( $domini );
		remove_all_filters( 'query' );
		remove_all_actions( 'update_option_' . Collegamenti::OPZIONE_DOMINI );
		$wpdb->suppress_errors( false );
		$this->assertSame( 'scrittura', $esito['codice'] );
		$this->assertStringContainsString( 'non si è potuto confermare', $esito['messaggio'] );
	}

	/**
	 * T-239: la pagina pubblica, le due frasi, la data, e quando il collegamento non si mostra.
	 */
	public function test_t239_pubblico(): void {
		$this->contenuto( 'alfa' );
		update_option( Collegamenti::OPZIONE, array( 'zeta_uno' => $this->a_voce( 'alfa' ) + array( 'cambiato' => 1767225600 ) ) );

		$html = $this->pubblica( 'zeta_uno' );
		$this->assertSame( 1, substr_count( $html, 'class="trasparenza-pa-collegamento"' ) );
		$this->assertStringContainsString( 'I dati di questa voce sono pubblicati in un&#039;altra parte del sito:', $html );
		$this->assertStringContainsString( '<a href="' . esc_url( add_query_arg( PaginaPubblica::PARAMETRO_VOCE, 'alfa', (string) get_permalink( $this->sezione ) ) ) . '">Dati nella voce Alfa</a>', $html );
		$this->assertStringContainsString( '<time datetime="2026-01-15">15/01/2026</time>', $html );
		$this->assertStringContainsString( 'Ultimo aggiornamento: 01/01/2026', $html, 'La data della voce conta il cambio del collegamento.' );

		// Con un rinvio e senza contenuti propri: la seconda frase.
		$this->assertFalse( Collegamenti::propri( $this->albero, 'zeta_uno' ), 'Precondizione: niente di suo.' );
		update_option(
			Rinvii::OPZIONE,
			array(
				'zeta_uno' => array(
					'banca'     => 'banca_uno',
					'indirizzo' => 'https://example.org/b',
					'etichetta' => 'B',
					'data'      => '2026-01-01',
				),
			)
		);
		$html = $this->pubblica( 'zeta_uno' );
		$this->assertStringContainsString( 'class="trasparenza-pa-rinvio"', $html );
		$this->assertStringContainsString( 'Altri dati di questa voce sono pubblicati', $html );
		delete_option( Rinvii::OPZIONE );

		// Con un contenuto proprio: la seconda frase.
		$this->contenuto( 'zeta_uno' );
		$html = $this->pubblica( 'zeta_uno' );
		$this->assertStringContainsString( 'Altri dati di questa voce sono pubblicati', $html );

		// L'arrivo diventa non applicabile dopo il salvataggio: non si mostra.
		update_option( Collegamenti::OPZIONE, array( 'zeta_uno' => $this->a_voce( 'alfa' ) + array( 'cambiato' => 1 ) ) );
		update_option( StatiObbligo::OPZIONE, array( 'alfa' => StatiObbligo::NON_APPLICABILE ) );
		$this->assertStringNotContainsString( 'trasparenza-pa-collegamento', $this->pubblica( 'zeta_uno' ) );

		// La partenza diventa sospesa: non si mostra, resta salvato.
		update_option( StatiObbligo::OPZIONE, array( 'zeta_uno' => StatiObbligo::SOSPESO ) );
		$this->assertStringNotContainsString( 'trasparenza-pa-collegamento', $this->pubblica( 'zeta_uno' ) );
		$this->assertArrayHasKey( 'zeta_uno', Collegamenti::conservati() );
		delete_option( StatiObbligo::OPZIONE );

		// Un dominio tolto dopo: il collegamento non vale piu.
		update_option( Collegamenti::OPZIONE, array( 'zeta_uno' => $this->a_indirizzo( 'https://ente.example.it/bandi/' ) + array( 'cambiato' => 1 ) ) );
		update_option( Collegamenti::OPZIONE_DOMINI, array( 'ente.example.it' ) );
		$this->assertStringContainsString( 'href="https://ente.example.it/bandi/"', $this->pubblica( 'zeta_uno' ) );
		delete_option( Collegamenti::OPZIONE_DOMINI );
		$this->assertStringNotContainsString( 'trasparenza-pa-collegamento', $this->pubblica( 'zeta_uno' ) );

		// Salvato con l'indirizzo parlante; poi bozza, privata, cestino, cancellata, letta da un visitatore.
		delete_option( Collegamenti::OPZIONE );
		$indirizzo = $this->pagina_sito(
			array(
				'post_title' => 'Bandi parlante',
				'post_name'  => 'bandi-parlante',
			)
		);
		$pagina    = url_to_postid( $indirizzo );
		$esito     = SchermataCollegamenti::salva( $this->richiesta( 'zeta_uno', $this->a_indirizzo( $indirizzo ) ) );
		$this->assertSame( 'salvato', $esito['codice'], $esito['messaggio'] );
		$this->assertSame( $pagina, Collegamenti::conservati()['zeta_uno']['pagina'] );
		$amministra = get_current_user_id();
		wp_set_current_user( 0 );
		$this->assertStringContainsString( 'trasparenza-pa-collegamento', $this->pubblica( 'zeta_uno' ) );

		foreach ( array( 'draft', 'private' ) as $stato ) {
			wp_update_post(
				array(
					'ID'          => $pagina,
					'post_status' => $stato,
				)
			);
			$this->assertSame( 0, url_to_postid( $indirizzo ), 'Precondizione: il visitatore non la riconosce, ' . $stato );
			$this->assertStringNotContainsString( 'trasparenza-pa-collegamento', $this->pubblica( 'zeta_uno' ), $stato );
		}

		wp_update_post(
			array(
				'ID'          => $pagina,
				'post_status' => 'publish',
			)
		);
		wp_trash_post( $pagina );
		$this->assertStringNotContainsString( 'trasparenza-pa-collegamento', $this->pubblica( 'zeta_uno' ), 'cestino' );
		wp_delete_post( $pagina, true );
		$cancellata = $this->pubblica( 'zeta_uno' );
		$this->assertStringNotContainsString( 'trasparenza-pa-collegamento', $cancellata, 'cancellata' );
		$this->assertStringNotContainsString( 'trasparenza-pa-indisponibile', $cancellata, 'Cancellata non e un guasto.' );
		wp_set_current_user( $amministra );

		// Pagina rifatta allo stesso indirizzo: risalvare uguale porta il numero nuovo, con la traccia.
		$di_nuovo = (int) self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Bandi parlante',
				'post_name'    => 'bandi-parlante',
				'post_content' => 'Gli atti.',
			)
		);
		$this->assertSame( $indirizzo, (string) get_permalink( $di_nuovo ), 'Precondizione: stesso indirizzo.' );
		$this->assertStringNotContainsString( 'trasparenza-pa-collegamento', $this->pubblica( 'zeta_uno' ), 'Il numero vecchio non vale.' );
		$esito = SchermataCollegamenti::salva( $this->richiesta( 'zeta_uno', $this->a_indirizzo( $indirizzo ), $this->a_indirizzo( $indirizzo ) ) );
		$this->assertSame( 'salvato', $esito['codice'], $esito['messaggio'] );
		$this->assertSame( $di_nuovo, Collegamenti::conservati()['zeta_uno']['pagina'] );
		$tracce = conformita_core_voci_registro(
			array(
				'sezione' => \TrasparenzaPa\SEZIONE,
				'azione'  => SchermataCollegamenti::AZIONE_REGISTRO,
			)
		);
		$ultima = end( $tracce );
		$this->assertSame( $pagina, $ultima['dettagli']['pagina_prima'] );
		$this->assertSame( $di_nuovo, $ultima['dettagli']['pagina_dopo'] );
		$this->assertSame( 'Nessun cambio nel collegamento.', SchermataCollegamenti::salva( $this->richiesta( 'zeta_uno', $this->a_indirizzo( $indirizzo ), $this->a_indirizzo( $indirizzo ) ) )['messaggio'] );
		wp_set_current_user( 0 );
		$this->assertStringContainsString( 'trasparenza-pa-collegamento', $this->pubblica( 'zeta_uno' ) );
		wp_set_current_user( $amministra );

		global $wpdb;

		// La data delle voci sopra: figlia, madre e radice contano il collegamento che si vede sotto.
		update_option( Collegamenti::OPZIONE, array( 'zeta_due' => $this->a_voce( 'alfa' ) + array( 'cambiato' => 1798761600 ) ) );
		delete_option( StatiObbligo::OPZIONE );
		$radice = PaginaPubblica::disegna( $this->albero, 'radice', (string) get_permalink( $this->sezione ) );

		foreach ( array(
			'figlia' => $this->pubblica( 'zeta_due' ),
			'madre'  => $this->pubblica( 'zeta' ),
			'radice' => $radice,
		) as $caso => $html ) {
			$this->assertStringContainsString( 'Ultimo aggiornamento: 01/01/2027', $html, $caso );
		}

		// Non piu valido: nessun effetto sulla data.
		update_option( StatiObbligo::OPZIONE, array( 'alfa' => StatiObbligo::NON_APPLICABILE ) );
		$this->assertStringNotContainsString( '01/01/2027', $this->pubblica( 'zeta' ) );

		// Guasto sotto: la voce sopra mostra l'avviso, non una data sbagliata.
		update_option( StatiObbligo::OPZIONE, array( 'zeta' => StatiObbligo::APPLICABILE ) );
		$this->assertStringContainsString( 'Ultimo aggiornamento: 01/01/2027', $this->pubblica( 'zeta' ), 'Precondizione.' );
		$this->guasta( "SELECT option_value FROM {$wpdb->options} WHERE option_name = '" . StatiObbligo::OPZIONE . "'" );
		$madre = $this->pubblica( 'zeta' );
		remove_all_filters( 'query' );
		$wpdb->suppress_errors( false );
		$this->assertStringContainsString( 'trasparenza-pa-indisponibile', $madre );
		$this->assertStringNotContainsString( 'Ultimo aggiornamento', $madre );

		// Guasto della voce aperta: un avviso solo.
		$this->guasta( "SELECT option_value FROM {$wpdb->options} WHERE option_name = '" . StatiObbligo::OPZIONE . "'" );
		$figlia = $this->pubblica( 'zeta_due' );
		remove_all_filters( 'query' );
		$wpdb->suppress_errors( false );
		$this->assertSame( 1, substr_count( $figlia, 'trasparenza-pa-indisponibile' ) );

		// Lettura fallita: l'avviso dei contenuti non disponibili.
		update_option( Collegamenti::OPZIONE, array( 'zeta_due' => $this->a_voce( 'alfa' ) + array( 'cambiato' => 1 ) ) );
		global $wpdb;
		$this->guasta( "SELECT option_value FROM {$wpdb->options} WHERE option_name = '" . Collegamenti::OPZIONE . "'" );
		$this->assertStringContainsString( 'trasparenza-pa-indisponibile', $this->pubblica( 'zeta_due' ) );
	}

	/**
	 * T-240: la schermata con i collegamenti, i domini e quelli da guardare.
	 */
	public function test_t240_schermata(): void {
		$this->contenuto( 'alfa' );
		update_option(
			Collegamenti::OPZIONE,
			array(
				'zeta_uno' => $this->a_voce( 'alfa' ) + array( 'cambiato' => 1 ),
				'zeta_due' => $this->a_voce( 'zeta_uno' ) + array( 'cambiato' => 1 ),
			)
		);

		$html = $this->schermata();
		$this->assertStringContainsString( '<h1>Rinvii</h1>', $html );
		$this->assertStringContainsString( 'id="collegamenti"', $html );
		$this->assertStringContainsString( 'name="' . SchermataCollegamenti::CAMPO_DOMINI . '"', $html );
		$this->assertStringContainsString( 'trasparenza-pa-collegamenti-da-guardare', $html );
		$this->assertStringContainsString( 'Voce Zeta &gt; Voce Zeta Due</strong>: Non vale più', $html );
		$this->assertStringNotContainsString( 'Voce Zeta &gt; Voce Zeta Uno</strong>: ', $html );
		$this->assertStringContainsString( 'Nuovo collegamento', $html );
		$this->assertStringContainsString( wp_create_nonce( SchermataCollegamenti::AZIONE ), $html );

		// Un collegamento a un indirizzo e affidato al verificatore all'apertura.
		update_option( Collegamenti::OPZIONE, array( 'alfa' => $this->a_indirizzo( $this->pagina_sito() ) + array( 'cambiato' => 1 ) ) );
		$html = $this->schermata();
		$this->assertIsArray( conformita_core_collegamento( \TrasparenzaPa\SEZIONE, SchermataCollegamenti::chiave( 'alfa' ) ) );
		$this->assertStringContainsString( 'Mai controllato', $html );

		// Una rimozione che non era arrivata al verificatore si ritenta all'apertura.
		$this->assertTrue( SchermataCollegamenti::affida( 'zeta_due', $this->a_indirizzo( 'https://example.org/vecchia/' ) ) );
		$this->assertIsArray( conformita_core_collegamento( \TrasparenzaPa\SEZIONE, SchermataCollegamenti::chiave( 'zeta_due' ) ) );
		$this->schermata();
		$this->assertNull( conformita_core_collegamento( \TrasparenzaPa\SEZIONE, SchermataCollegamenti::chiave( 'zeta_due' ) ) );
		$this->assertIsArray( conformita_core_collegamento( \TrasparenzaPa\SEZIONE, SchermataCollegamenti::chiave( 'alfa' ) ), 'Quello conservato resta.' );
	}

	/**
	 * T-241: cosa conta come "qualcosa di suo" con l'albero vero: dati del plugin, PIAO, guasti.
	 */
	public function test_t241_propri(): void {
		PaginaPubblica::fissa_file( FILE_ALBERATURA );
		PaginaPubblica::da_init();
		$albero = PaginaPubblica::albero();
		$this->assertInstanceOf( Alberatura::class, $albero );

		$responsabile  = (string) $albero->collocazione( Responsabile::DATO );
		$accesso       = (string) $albero->collocazione( AccessoCivico::DATO );
		$accessibilita = (string) Accessibilita::voce( $albero );
		$piano         = (string) $albero->voce_piao();
		$assorbite     = $albero->assorbite_dal_piao( Piao::COMPLETO );

		foreach ( array( $responsabile, $accesso, $accessibilita, $piano ) as $voce ) {
			$this->assertNotSame( '', $voce, 'Precondizione: l\'albero vero colloca i dati del plugin.' );
		}

		$this->assertNotSame( array(), $assorbite );

		foreach ( array( Responsabile::OPZIONE, AccessoCivico::OPZIONE, RegistroAccessi::OPZIONE, Accessibilita::OPZIONE ) as $opzione ) {
			delete_option( $opzione );
		}

		// Senza dati: niente di suo, salvo l'accesso civico, il cui registro letto bene e un'informazione.
		$this->assertFalse( Collegamenti::propri( $albero, $responsabile ) );
		$this->assertFalse( Collegamenti::propri( $albero, $accessibilita ) );
		$this->assertTrue( Collegamenti::propri( $albero, $accesso ) );

		update_option(
			Responsabile::OPZIONE,
			array(
				'nome'     => 'Maria Rossi',
				'email'    => 'responsabile@example.org',
				'telefono' => '06 1111111',
				'nomina'   => '',
			)
		);
		update_option(
			Accessibilita::OPZIONE,
			array(
				'pubblica'      => Accessibilita::SI,
				'dichiarazione' => 'https://form.agid.gov.it/view/esempio',
				'riesame'       => '2025-10-01',
				'scadenza'      => 2025,
				'obiettivi'     => '',
				'millesimo'     => null,
			)
		);
		$this->assertTrue( Collegamenti::propri( $albero, $responsabile ) );
		$this->assertTrue( Collegamenti::propri( $albero, $accessibilita ) );

		// Il PIAO non conta: sulla sua voce e una frase, sulle assorbite un rimando.
		update_option( Piao::OPZIONE, Piao::COMPLETO );
		$this->assertNotSame( '', Piao::html( $albero, $piano, 'https://example.org/at/' ), 'Precondizione: la frase del PIAO c\'e.' );
		$this->assertFalse( Collegamenti::propri( $albero, $piano ) );
		$this->assertFalse( Collegamenti::propri( $albero, $assorbite[0] ) );
		$this->contenuto( $piano );
		$this->assertTrue( Collegamenti::propri( $albero, $piano ), 'Con il piano pubblicato contano i suoi contenuti.' );

		// Ogni lettura fallita e un guasto, mai "niente".
		global $wpdb;

		foreach ( array(
			Responsabile::OPZIONE    => $responsabile,
			AccessoCivico::OPZIONE   => $accesso,
			RegistroAccessi::OPZIONE => $accesso,
			Accessibilita::OPZIONE   => $accessibilita,
		) as $opzione => $voce ) {
			$this->guasta( "SELECT option_value FROM {$wpdb->options} WHERE option_name = '" . $opzione . "'" );
			$this->assertWPError( Collegamenti::propri( $albero, $voce ), $opzione );
			remove_all_filters( 'query' );
		}

		$wpdb->suppress_errors( false );
	}
}
