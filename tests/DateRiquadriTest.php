<?php
/**
 * Prove delle date dei riquadri composti dalle impostazioni e della prima pubblicazione: righe T-242..T-246.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa\Tests;

use TrasparenzaPa\Accessibilita;
use TrasparenzaPa\AccessoCivico;
use TrasparenzaPa\Avvio;
use TrasparenzaPa\Blocco;
use TrasparenzaPa\ContenutiPubblici;
use TrasparenzaPa\Installazione;
use TrasparenzaPa\Istanti;
use TrasparenzaPa\PaginaPubblica;
use TrasparenzaPa\Permessi;
use TrasparenzaPa\Piao;
use TrasparenzaPa\RegistroAccessi;
use TrasparenzaPa\Responsabile;
use TrasparenzaPa\Rinvii;
use TrasparenzaPa\SchedaContenuto;
use TrasparenzaPa\SchermataAccessibilita;
use TrasparenzaPa\SchermataAccessoCivico;
use TrasparenzaPa\SchermataPiao;
use TrasparenzaPa\SchermataResponsabile;
use TrasparenzaPa\SchermataRinvii;
use TrasparenzaPa\StatiObbligo;
use TrasparenzaPa\TipoContenuto;
use TrasparenzaPa\TipoVoce;
use WP_UnitTestCase;

use const TrasparenzaPa\FILE_ALBERATURA;
use const TrasparenzaPa\OPZIONE_VERSIONE;
use const TrasparenzaPa\TIPO_CONTENUTO;

/**
 * Ogni riquadro della voce ha la sua data, e la data della voce le conta tutte.
 */
class DateRiquadriTest extends WP_UnitTestCase {

	use AmbienteTrasparenza;

	/**
	 * Indirizzo della pagina della sezione.
	 */
	const BASE = 'https://example.org/sezione/';

	/**
	 * Due istanti fissi, in UTC a mezzogiorno.
	 */
	const FEBBRAIO = 1769947200; // 2026-02-01.
	const MARZO    = 1772366400; // 2026-03-01.

	/**
	 * Sezione e tipi registrati, albero vero, amministratore corrente, nessuna impostazione.
	 */
	public function set_up(): void {
		parent::set_up();

		if ( ! TipoVoce::registrato() || ! TipoContenuto::registrato() ) {
			\Conformita_Core_Tipi::azzera();
			TipoVoce::azzera();
			TipoContenuto::azzera();

			if ( ! Avvio::registrata() ) {
				\Conformita_Core_Sezioni::azzera();
				Avvio::azzera();
				update_option( 'active_plugins', array( plugin_basename( \TrasparenzaPa\FILE_PRINCIPALE ) ) );
				Avvio::esegui();
			}

			$this->assertTrue( TipoVoce::registra() );
			$this->assertTrue( TipoContenuto::registra() );
		}

		delete_option( OPZIONE_VERSIONE );
		Installazione::aggiorna_se_serve();
		PaginaPubblica::fissa_file( FILE_ALBERATURA );
		PaginaPubblica::da_init();
		update_option( 'timezone_string', 'Europe/Rome' );

		foreach ( array( Responsabile::OPZIONE, AccessoCivico::OPZIONE, Accessibilita::OPZIONE, Piao::OPZIONE, Rinvii::OPZIONE, RegistroAccessi::OPZIONE, Istanti::OPZIONE, StatiObbligo::OPZIONE ) as $opzione ) {
			delete_option( $opzione );
		}

		delete_transient( Accessibilita::CONSERVATI );
		Istanti::azzera();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Niente lasciato in giro.
	 */
	public function tear_down(): void {
		global $wpdb;

		remove_all_filters( 'query' );
		remove_all_filters( 'pre_update_option_' . Istanti::OPZIONE );
		$wpdb->suppress_errors( false );
		Blocco::rilascia();
		Istanti::azzera();
		PaginaPubblica::fissa_file( __DIR__ . '/dati/albero-finto.json' );
		PaginaPubblica::da_init();

		parent::tear_down();
	}

	/**
	 * Una voce disegnata, con gli istanti letti da capo.
	 *
	 * @param string $voce Voce.
	 * @return string
	 */
	private function pagina( string $voce ): string {
		Istanti::azzera();

		return PaginaPubblica::disegna( PaginaPubblica::albero(), $voce, self::BASE );
	}

	/**
	 * Le righe di data di una pagina, in ordine.
	 *
	 * @param string $html Pagina.
	 * @return array<int, string>
	 */
	private function date( string $html ): array {
		preg_match_all( '#<p class="trasparenza-pa-aggiornamento">([^<]*)</p>#', $html, $trovate );

		return $trovate[1];
	}

	/**
	 * Il giorno di un istante come lo scrive la pagina.
	 *
	 * @param int $istante Istante.
	 * @return string
	 */
	private function giorno( int $istante ): string {
		return ContenutiPubblici::giorno( $istante );
	}

	/**
	 * Salva il responsabile dalla schermata.
	 *
	 * @param string $nome Nome.
	 * @return array<string, mixed>
	 */
	private function salva_responsabile( string $nome = 'Maria Rossi' ): array {
		return SchermataResponsabile::salva(
			array(
				'_wpnonce'                            => wp_create_nonce( SchermataResponsabile::AZIONE ),
				SchermataResponsabile::CAMPO          => array(
					'nome'     => $nome,
					'email'    => 'responsabile@example.org',
					'telefono' => '',
					'nomina'   => '',
				),
				SchermataResponsabile::CAMPO_PARTENZA => Responsabile::dati() ?? array_fill_keys( Responsabile::CAMPI, '' ),
			)
		);
	}

	/**
	 * Salva le istruzioni dell'accesso civico dalla schermata.
	 *
	 * @param string $ufficio Ufficio.
	 * @return array<string, mixed>
	 */
	private function salva_accesso( string $ufficio = 'Ufficio relazioni con il pubblico' ): array {
		return SchermataAccessoCivico::salva(
			array(
				'_wpnonce'                             => wp_create_nonce( SchermataAccessoCivico::AZIONE ),
				SchermataAccessoCivico::CAMPO          => array(
					'ufficio'            => $ufficio,
					'ufficio_email'      => 'urp@example.org',
					'ufficio_telefono'   => '+39 06 1234567',
					'sostituto'          => 'Paolo Verdi, segretario generale',
					'sostituto_email'    => 'sostituto@example.org',
					'sostituto_telefono' => '06 7654321',
					'modulo'             => 'https://example.org/moduli/accesso-civico.pdf',
				),
				SchermataAccessoCivico::CAMPO_PARTENZA => AccessoCivico::dati() ?? array_fill_keys( AccessoCivico::CAMPI, '' ),
			)
		);
	}

	/**
	 * Riporta l'istante del valore attuale a un altro giorno, come se il cambio fosse avvenuto allora.
	 *
	 * @param array<string, int> $istanti Istanti per chiave.
	 */
	private function istanti( array $istanti ): void {
		foreach ( $istanti as $chiave => $istante ) {
			$valore = Istanti::valore( $chiave );

			$this->assertNotNull( $valore, $chiave );
			$this->assertTrue( Istanti::prepara( $chiave, $valore, $valore ) );

			$conservati                       = get_option( Istanti::OPZIONE );
			$conservati[ $chiave ]['istante'] = $istante;

			update_option( Istanti::OPZIONE, $conservati, false );
		}

		Istanti::azzera();
	}

	/**
	 * L'istante conservato per una chiave, come lo legge la pagina.
	 *
	 * @param string $chiave Chiave.
	 * @return int|null
	 */
	private function istante( string $chiave ): ?int {
		Istanti::azzera();

		$istante = Istanti::istante( $chiave );

		$this->assertFalse( is_wp_error( $istante ) );

		return $istante;
	}

	/**
	 * T-242: il responsabile ha la sua data, che sale alla voce e a quelle sopra; un salvataggio senza cambi non la sposta.
	 */
	public function test_t242_data_del_responsabile(): void {
		$voce = 'prevenzione_della_corruzione';

		$this->assertSame( array(), $this->date( $this->pagina( $voce ) ), 'Niente impostato: nessuna data.' );

		$esito = $this->salva_responsabile();

		$this->assertSame( 'salvato', $esito['codice'] );
		$this->assertIsInt( $this->istante( 'responsabile' ) );

		$oggi = $this->giorno( time() );

		$this->assertSame( array( 'Aggiornato il ' . $oggi, 'Ultimo aggiornamento: ' . $oggi ), $this->date( $this->pagina( $voce ) ) );

		$this->istanti( array( 'responsabile' => self::FEBBRAIO ) );

		$pagina = $this->pagina( $voce );

		$this->assertSame( array( 'Aggiornato il ' . $this->giorno( self::FEBBRAIO ), 'Ultimo aggiornamento: ' . $this->giorno( self::FEBBRAIO ) ), $this->date( $pagina ) );
		$this->assertLessThan( strpos( $pagina, 'Aggiornato il' ), strpos( $pagina, 'responsabile@example.org' ), 'La data viene dopo il riquadro.' );

		foreach ( array( 'altri_contenuti', PaginaPubblica::albero()->radice() ) as $sopra ) {
			$this->assertSame( array( 'Ultimo aggiornamento: ' . $this->giorno( self::FEBBRAIO ) ), $this->date( $this->pagina( $sopra ) ), $sopra );
		}

		$this->assertSame( array(), $this->date( $this->pagina( 'disposizioni_generali' ) ), 'Una voce accanto non prende la data.' );

		$esito = $this->salva_responsabile();

		$this->assertSame( 'salvato', $esito['codice'] );
		$this->assertSame( self::FEBBRAIO, $this->istante( 'responsabile' ), 'Un salvataggio senza cambi non sposta la data.' );

		$this->assertSame( 'salvato', $this->salva_responsabile( 'Anna Bianchi' )['codice'] );
		$this->assertGreaterThan( self::FEBBRAIO, $this->istante( 'responsabile' ), 'Un cambio la sposta.' );

		// Tornare al valore di prima e un cambio: la data e quella del ritorno.
		$this->assertSame( 'salvato', $this->salva_responsabile()['codice'] );
		$this->assertGreaterThan( self::FEBBRAIO, $this->istante( 'responsabile' ) );
	}

	/**
	 * T-242: accesso civico con i recapiti del responsabile, registro degli accessi, accessibilita, piano e rinvio.
	 */
	public function test_t242_data_degli_altri_riquadri(): void {
		$this->assertSame( 'salvato', $this->salva_responsabile()['codice'] );
		$this->assertSame( 'salvato', $this->salva_accesso()['codice'] );
		$this->assertIsInt( $this->istante( 'accesso_civico' ) );

		// L'accesso civico prende la piu recente fra la sua e quella del responsabile, di cui riporta i recapiti.
		$this->istanti(
			array(
				'responsabile'   => self::MARZO,
				'accesso_civico' => self::FEBBRAIO,
			)
		);

		$date = $this->date( $this->pagina( 'accesso_civico' ) );

		$this->assertSame( 'Aggiornato il ' . $this->giorno( self::MARZO ), $date[0] );
		$this->assertSame( 'Ultimo aggiornamento: ' . $this->giorno( self::MARZO ), end( $date ) );

		// Il registro degli accessi passa la sua data alla voce e a quelle sopra.
		$registro = self::MARZO + 10 * DAY_IN_SECONDS;

		update_option(
			RegistroAccessi::OPZIONE,
			array(
				'ultimo'     => 0,
				'aggiornato' => $registro,
				'righe'      => array(),
			),
			false
		);

		$this->assertContains( 'Ultimo aggiornamento: ' . $this->giorno( $registro ), $this->date( $this->pagina( 'accesso_civico' ) ) );
		$this->assertSame( array( 'Ultimo aggiornamento: ' . $this->giorno( $registro ) ), $this->date( $this->pagina( 'altri_contenuti' ) ) );

		// Accessibilita.
		delete_option( RegistroAccessi::OPZIONE );

		$campi = array(
			'_wpnonce'                                  => wp_create_nonce( SchermataAccessibilita::AZIONE ),
			SchermataAccessibilita::CAMPO_PUBBLICA      => Accessibilita::SI,
			SchermataAccessibilita::CAMPO_DICHIARAZIONE => 'https://form.agid.gov.it/view/esempio',
			SchermataAccessibilita::CAMPO_RIESAME       => '2025-10-01',
			SchermataAccessibilita::CAMPO_SCADENZA      => '2025',
			SchermataAccessibilita::CAMPO_OBIETTIVI     => '',
			SchermataAccessibilita::CAMPO_MILLESIMO     => '',
			SchermataAccessibilita::CAMPO_PARTENZA      => SchermataAccessibilita::impronta( null ),
		);

		$e = SchermataAccessibilita::salva( $campi );
		$this->assertSame( 'salvato', $e['codice'], $e['messaggio'] );
		$this->assertIsInt( $this->istante( 'accessibilita' ) );

		$voce_accessibilita = Accessibilita::voce( PaginaPubblica::albero() );
		$oggi               = $this->giorno( time() );

		$this->assertSame( array( 'Aggiornato il ' . $oggi, 'Ultimo aggiornamento: ' . $oggi ), $this->date( $this->pagina( (string) $voce_accessibilita ) ) );

		// Piano adottato: la frase nella voce del piano e il collegamento dalle voci che assorbe.
		$this->assertSame(
			'salvato',
			SchermataPiao::salva(
				array(
					'_wpnonce'                    => wp_create_nonce( SchermataPiao::AZIONE ),
					SchermataPiao::CAMPO          => Piao::COMPLETO,
					SchermataPiao::CAMPO_PARTENZA => '',
				)
			)['codice']
		);
		$this->assertIsInt( $this->istante( 'piano' ) );

		$albero = PaginaPubblica::albero();

		foreach ( array_merge( array( (string) $albero->voce_piao() ), $albero->assorbite_dal_piao( Piao::COMPLETO ) ) as $voce ) {
			$date = $this->date( $this->pagina( $voce ) );

			$this->assertContains( 'Aggiornato il ' . $oggi, $date, $voce );
			$this->assertContains( 'Ultimo aggiornamento: ' . $oggi, $date, $voce );
		}
	}

	/**
	 * T-242: il rinvio a una banca dati ha la sua data; la sola dicitura di obbligo non applicabile non ne ha.
	 */
	public function test_t242_data_del_rinvio_e_dicitura(): void {
		PaginaPubblica::fissa_file( __DIR__ . '/dati/albero-rinvii.json' );
		PaginaPubblica::da_init();

		$esito = SchermataRinvii::salva(
			array(
				'_wpnonce'                      => wp_create_nonce( SchermataRinvii::AZIONE ),
				SchermataRinvii::CAMPO_VOCE     => 'zeta_uno',
				SchermataRinvii::CAMPO          => array(
					'banca'     => 'banca_uno',
					'indirizzo' => 'https://example.org/banca/ente?dato=1',
					'etichetta' => 'Dati dell\'ente nella Banca Uno',
					'data'      => '2026-01-15',
				),
				SchermataRinvii::CAMPO_PARTENZA => Rinvii::vuoto(),
			)
		);

		$this->assertContains( $esito['codice'], array( 'salvato', 'verifica' ) );
		$this->assertIsInt( $this->istante( Istanti::rinvio( 'zeta_uno' ) ) );

		$this->istanti( array( Istanti::rinvio( 'zeta_uno' ) => self::FEBBRAIO ) );

		$pagina = $this->pagina( 'zeta_uno' );

		$this->assertSame( array( 'Aggiornato il ' . $this->giorno( self::FEBBRAIO ), 'Ultimo aggiornamento: ' . $this->giorno( self::FEBBRAIO ) ), $this->date( $pagina ) );
		$this->assertSame( array( 'Ultimo aggiornamento: ' . $this->giorno( self::FEBBRAIO ) ), $this->date( $this->pagina( 'zeta' ) ) );
		$this->assertSame( array(), $this->date( $this->pagina( 'alfa' ) ) );

		// La dicitura non e un'informazione pubblicata: nessuna data.
		update_option( StatiObbligo::OPZIONE, array( 'alfa' => StatiObbligo::NON_APPLICABILE ) );

		$alfa = $this->pagina( 'alfa' );

		$this->assertStringContainsString( 'trasparenza-pa-dicitura', $alfa );
		$this->assertSame( array(), $this->date( $alfa ) );

		// Un altro rinvio cambiato non sposta la data di questo.
		$this->assertContains(
			SchermataRinvii::salva(
				array(
					'_wpnonce'                      => wp_create_nonce( SchermataRinvii::AZIONE ),
					SchermataRinvii::CAMPO_VOCE     => 'alfa',
					SchermataRinvii::CAMPO          => array(
						'banca'     => 'banca_uno',
						'indirizzo' => 'https://example.org/banca/ente?dato=2',
						'etichetta' => 'Altri dati dell\'ente nella Banca Uno',
						'data'      => '2026-01-15',
					),
					SchermataRinvii::CAMPO_PARTENZA => Rinvii::vuoto(),
				)
			)['codice'],
			array( 'salvato', 'verifica' )
		);
		$this->assertSame( array( 'Aggiornato il ' . $this->giorno( self::FEBBRAIO ), 'Ultimo aggiornamento: ' . $this->giorno( self::FEBBRAIO ) ), $this->date( $this->pagina( 'zeta_uno' ) ) );
	}

	/**
	 * T-243: impostazioni salvate prima che si conservasse il giorno: nessuna data e avviso finche non si salva; impostazione illeggibile, avviso e nessuna data.
	 */
	public function test_t243_impostazioni_di_prima(): void {
		global $wpdb;

		$voce = 'prevenzione_della_corruzione';

		// Come le scriveva la versione di prima: il dato, nessun istante. La riga del registro non vale come data.
		$this->assertSame( 'salvato', $this->salva_responsabile()['codice'] );
		delete_option( Istanti::OPZIONE );
		Istanti::azzera();

		$pagina = $this->pagina( $voce );

		$this->assertStringContainsString( 'responsabile@example.org', $pagina );
		$this->assertSame( array(), $this->date( $pagina ) );
		$this->assertSame( array( 'responsabile' ), array_keys( Istanti::senza_data() ) );
		$this->assertStringContainsString( 'responsabile della trasparenza', $this->avvisi_in_bacheca() );

		// Salvare di nuovo senza cambiare niente da la data di oggi e toglie l'avviso.
		$oggi  = $this->giorno( time() );
		$esito = $this->salva_responsabile();

		$this->assertSame( 'salvato', $esito['codice'] );
		$this->assertStringContainsString( 'data di oggi', $esito['messaggio'] );
		$this->assertSame( array( 'Aggiornato il ' . $oggi, 'Ultimo aggiornamento: ' . $oggi ), $this->date( $this->pagina( $voce ) ) );
		$this->assertSame( array(), Istanti::senza_data() );
		$this->assertStringNotContainsString( 'responsabile della trasparenza', $this->avvisi_in_bacheca() );

		// Senza impostazione, salvare senza cambi non promette nessuna data.
		$this->assertStringNotContainsString( 'data di oggi', Istanti::se_manca( 'accesso_civico' ) );
		$this->assertStringNotContainsString( 'data di oggi', Istanti::se_manca( 'piano' ) );

		// Impostazione illeggibile: la voce mostra l'avviso e nessuna data, e la bacheca dice che il controllo non si e potuto fare.
		$wpdb->suppress_errors( true );
		add_filter(
			'query',
			static function ( string $sql ): string {
				return false !== strpos( $sql, "'" . Responsabile::OPZIONE . "'" ) ? 'SELECT * FROM tabella_che_non_esiste' : $sql;
			}
		);
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( Responsabile::OPZIONE, 'options' );
		Istanti::azzera();

		$pagina = $this->pagina( $voce );

		$this->assertStringContainsString( 'trasparenza-pa-indisponibile', $pagina );
		$this->assertSame( array(), $this->date( $pagina ) );
		$this->assertStringContainsString( 'trasparenza-pa-indisponibile', $this->pagina( 'altri_contenuti' ) );
		$this->assertTrue( is_wp_error( Istanti::senza_data() ) );
		$this->assertStringContainsString( 'non si è potuto controllare', $this->avvisi_in_bacheca() );
	}

	/**
	 * T-243: l'avviso in bacheca lo vede chi gestisce la sezione, anche senza poter installare plugin, e solo lui.
	 */
	public function test_t243_avviso_a_chi_gestisce_la_sezione(): void {
		$this->assertSame( 'salvato', $this->salva_responsabile()['codice'] );
		delete_option( Istanti::OPZIONE );

		$gestore = self::factory()->user->create( array( 'role' => 'editor' ) );
		get_user_by( 'id', $gestore )->add_cap( Permessi::AMMINISTRAZIONE );
		wp_set_current_user( $gestore );

		$this->assertFalse( current_user_can( 'activate_plugins' ) );
		$this->assertStringContainsString( 'responsabile della trasparenza', $this->avvisi_in_bacheca() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->assertStringNotContainsString( 'responsabile della trasparenza', $this->avvisi_in_bacheca() );
	}

	/**
	 * T-244: [guasto] l'istante non si scrive: niente salvato, chi salva lo sa, la data resta quella del valore che c'e.
	 */
	public function test_t244_istante_non_scritto(): void {
		$voce = 'prevenzione_della_corruzione';

		$this->assertSame( 'salvato', $this->salva_responsabile()['codice'] );
		$this->istanti( array( 'responsabile' => self::FEBBRAIO ) );

		add_filter(
			'pre_update_option_' . Istanti::OPZIONE,
			static function ( $nuovo, $vecchio ) {
				return $vecchio;
			},
			10,
			2
		);

		// Secondo salvataggio, con un cambio: l'istante non si scrive.
		$esito = $this->salva_responsabile( 'Anna Bianchi' );

		$this->assertSame( 'scrittura', $esito['codice'] );
		$this->assertStringContainsString( 'Niente salvato', $esito['messaggio'] );
		$this->assertSame( 'Maria Rossi', Responsabile::dati()['nome'] ?? null, 'Il valore nuovo senza il suo istante non si scrive.' );

		Istanti::azzera();

		$this->assertSame( array( 'Aggiornato il ' . $this->giorno( self::FEBBRAIO ), 'Ultimo aggiornamento: ' . $this->giorno( self::FEBBRAIO ) ), $this->date( $this->pagina( $voce ) ), 'La data del valore che c\'e.' );
	}

	/**
	 * T-244: [guasto] l'istante e scritto e l'impostazione no: la data resta quella del valore di prima.
	 */
	public function test_t244_impostazione_non_scritta(): void {
		$voce = 'prevenzione_della_corruzione';

		$this->assertSame( 'salvato', $this->salva_responsabile()['codice'] );
		$this->istanti( array( 'responsabile' => self::FEBBRAIO ) );

		add_filter(
			'pre_update_option_' . Responsabile::OPZIONE,
			static function ( $nuovo, $vecchio ) {
				return $vecchio;
			},
			10,
			2
		);

		$esito = $this->salva_responsabile( 'Anna Bianchi' );

		$this->assertNotSame( 'salvato', $esito['codice'] );
		$this->assertSame( 'Maria Rossi', Responsabile::dati()['nome'] ?? null );
		$this->assertSame( self::FEBBRAIO, $this->istante( 'responsabile' ), 'Il valore rimasto tiene la sua data, non quella del cambio mancato.' );
		$this->assertSame( array( 'Aggiornato il ' . $this->giorno( self::FEBBRAIO ), 'Ultimo aggiornamento: ' . $this->giorno( self::FEBBRAIO ) ), $this->date( $this->pagina( $voce ) ) );
	}

	/**
	 * T-245: la pagina iniziale della sezione legge ogni impostazione una volta sola; un salvataggio nella stessa richiesta si vede subito.
	 */
	public function test_t245_letture_contate(): void {
		global $wpdb;

		$this->assertSame( 'salvato', $this->salva_responsabile()['codice'] );
		$this->assertSame(
			'salvato',
			SchermataPiao::salva(
				array(
					'_wpnonce'                    => wp_create_nonce( SchermataPiao::AZIONE ),
					SchermataPiao::CAMPO          => Piao::COMPLETO,
					SchermataPiao::CAMPO_PARTENZA => '',
				)
			)['codice']
		);

		$conte = array();

		add_filter(
			'query',
			static function ( string $sql ) use ( &$conte, $wpdb ): string {
				foreach ( array( Piao::OPZIONE, Rinvii::OPZIONE, Istanti::OPZIONE, Responsabile::OPZIONE ) as $opzione ) {
					if ( 0 === stripos( ltrim( $sql ), 'SELECT' ) && false !== strpos( $sql, $wpdb->options ) && false !== strpos( $sql, "'" . $opzione . "'" ) ) {
						$conte[ $opzione ] = ( $conte[ $opzione ] ?? 0 ) + 1;
					}
				}

				return $sql;
			}
		);

		$this->pagina( PaginaPubblica::albero()->radice() );

		// Una lettura per le date e una per il riquadro che si mostra, non una per voce.
		$this->assertSame( 1, $conte[ Istanti::OPZIONE ] ?? 0 );
		$this->assertLessThanOrEqual( 2, $conte[ Rinvii::OPZIONE ] ?? 0 );
		$this->assertLessThanOrEqual( 2, $conte[ Responsabile::OPZIONE ] ?? 0 );

		// Il piano lo legge anche la frase di ogni voce che tocca, e solo quelle.
		$albero = PaginaPubblica::albero();
		$tocca  = count( array_unique( array_merge( array( (string) $albero->voce_piao() ), $albero->assorbite_dal_piao( Piao::COMPLETO ), $albero->assorbite_dal_piao( Piao::SEMPLIFICATO ) ) ) );

		$this->assertLessThanOrEqual( 2 + $tocca, $conte[ Piao::OPZIONE ] ?? 0 );

		remove_all_filters( 'query' );

		// Cambio nella stessa richiesta: la data letta prima non resta.
		$this->istanti( array( 'responsabile' => self::FEBBRAIO ) );
		$this->assertSame( self::FEBBRAIO, Istanti::istante( 'responsabile' ) );
		$this->assertSame( 'salvato', $this->salva_responsabile( 'Anna Bianchi' )['codice'] );
		$this->assertGreaterThan( self::FEBBRAIO, Istanti::istante( 'responsabile' ) );

		// Un'impostazione scritta da un'altra parte del sito: la memoria non tiene il valore letto prima.
		$letto = Istanti::valore( 'responsabile' );
		$altro = array_merge( (array) $letto, array( 'nome' => 'Carla Verdi' ) );

		update_option( Responsabile::OPZIONE, $altro, false );

		$this->assertSame( 'Carla Verdi', Istanti::valore( 'responsabile' )['nome'] ?? null );
	}

	/**
	 * T-245: [guasto] lettura degli istanti fallita: avviso dei contenuti, nessuna data, sulla voce e sopra.
	 */
	public function test_t245_istanti_illeggibili(): void {
		global $wpdb;

		$this->assertSame( 'salvato', $this->salva_responsabile()['codice'] );

		$wpdb->suppress_errors( true );
		add_filter(
			'query',
			static function ( string $sql ): string {
				return false !== strpos( $sql, "'" . Istanti::OPZIONE . "'" ) ? 'SELECT * FROM tabella_che_non_esiste' : $sql;
			}
		);

		foreach ( array( 'prevenzione_della_corruzione', 'altri_contenuti' ) as $voce ) {
			$pagina = $this->pagina( $voce );

			$this->assertStringContainsString( 'trasparenza-pa-indisponibile', $pagina, $voce );
			$this->assertSame( array(), $this->date( $pagina ), $voce );
		}

		$this->assertStringNotContainsString( 'trasparenza-pa-indisponibile', $this->pagina( 'disposizioni_generali' ), 'Una voce senza riquadri non legge gli istanti.' );
	}

	/**
	 * T-246: prima pubblicazione nella sezione accanto all'aggiornamento, anche dopo una ripubblicazione.
	 */
	public function test_t246_prima_pubblicazione_dei_contenuti(): void {
		$contenuto = self::factory()->post->create(
			array(
				'post_type'     => TIPO_CONTENUTO,
				'post_status'   => 'publish',
				'post_title'    => 'Bando di prova',
				'post_date'     => '2026-01-10 10:00:00',
				'post_date_gmt' => '2026-01-10 09:00:00',
			)
		);

		update_post_meta( $contenuto, SchedaContenuto::META_COLLOCAZIONE, 'atti_generali' );
		conformita_core_imposta_fine_pubblicazione( $contenuto, '2099-12-31' );

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WordPress riscrive la data di modifica a ogni salvataggio: la prova la fissa nella banca dati.
		$wpdb->update(
			$wpdb->posts,
			array(
				'post_modified'     => '2026-01-10 11:00:00',
				'post_modified_gmt' => '2026-01-10 10:00:00',
			),
			array( 'ID' => $contenuto )
		);
		clean_post_cache( $contenuto );

		$this->assertContains( 'Pubblicato in questa sezione il ' . $this->giorno( strtotime( '2026-01-10 09:00:00 UTC' ) ), $this->date( $this->pagina( 'atti_generali' ) ), 'Stesso giorno: una data sola.' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WordPress riscrive la data di modifica a ogni salvataggio: la prova la fissa nella banca dati.
		$wpdb->update(
			$wpdb->posts,
			array(
				'post_modified'     => '2026-03-05 11:00:00',
				'post_modified_gmt' => '2026-03-05 10:00:00',
			),
			array( 'ID' => $contenuto )
		);
		clean_post_cache( $contenuto );

		$attesa = 'Pubblicato in questa sezione il ' . $this->giorno( strtotime( '2026-01-10 09:00:00 UTC' ) ) . ', aggiornato il ' . $this->giorno( strtotime( '2026-03-05 10:00:00 UTC' ) );

		$this->assertContains( $attesa, $this->date( $this->pagina( 'atti_generali' ) ) );

		// Tolto e ripubblicato: la prima pubblicazione resta quella della prima volta.
		wp_update_post(
			array(
				'ID'          => $contenuto,
				'post_status' => 'draft',
			)
		);
		wp_update_post(
			array(
				'ID'          => $contenuto,
				'post_status' => 'publish',
			)
		);

		$date = $this->date( $this->pagina( 'atti_generali' ) );

		$this->assertStringStartsWith( 'Pubblicato in questa sezione il ' . $this->giorno( strtotime( '2026-01-10 09:00:00 UTC' ) ), (string) end( $date ) );
	}

	/**
	 * T-246: contenuto programmato: modificato prima di uscire, ha la data di uscita sola, e la voce ha quella.
	 */
	public function test_t246_contenuto_programmato(): void {
		global $wpdb;

		$contenuto = self::factory()->post->create(
			array(
				'post_type'   => TIPO_CONTENUTO,
				'post_status' => 'publish',
				'post_title'  => 'Avviso programmato',
			)
		);

		update_post_meta( $contenuto, SchedaContenuto::META_COLLOCAZIONE, 'atti_generali' );
		conformita_core_imposta_fine_pubblicazione( $contenuto, '2099-12-31' );

		// Scritto il 1 marzo, uscito il 10 marzo.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WordPress riscrive le date a ogni salvataggio: la prova le fissa nella banca dati.
		$wpdb->update(
			$wpdb->posts,
			array(
				'post_date'         => '2026-03-10 09:00:00',
				'post_date_gmt'     => '2026-03-10 08:00:00',
				'post_modified'     => '2026-03-01 11:00:00',
				'post_modified_gmt' => '2026-03-01 10:00:00',
			),
			array( 'ID' => $contenuto )
		);
		clean_post_cache( $contenuto );

		$uscita = $this->giorno( strtotime( '2026-03-10 08:00:00 UTC' ) );
		$date   = $this->date( $this->pagina( 'atti_generali' ) );

		$this->assertContains( 'Pubblicato in questa sezione il ' . $uscita, $date, 'Nessun aggiornamento prima della pubblicazione.' );
		$this->assertContains( 'Ultimo aggiornamento: ' . $uscita, $date, 'La voce e cambiata il giorno in cui il contenuto e uscito.' );
	}
}
