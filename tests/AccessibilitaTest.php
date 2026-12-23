<?php
/**
 * La sottosezione Accessibilità: albero, schermata, pagina pubblica, casella degli obiettivi, promemoria.
 *
 * Righe di collaudo T-223..T-228.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa\Tests;

use DateTimeImmutable;
use TrasparenzaPa\Accessibilita;
use TrasparenzaPa\Alberatura;
use TrasparenzaPa\Avvio;
use TrasparenzaPa\Blocco;
use TrasparenzaPa\Installazione;
use TrasparenzaPa\PaginaPubblica;
use TrasparenzaPa\RiquadroObiettivi;
use TrasparenzaPa\SchedaContenuto;
use TrasparenzaPa\SchermataAccessibilita;
use TrasparenzaPa\TipoContenuto;
use TrasparenzaPa\TipoVoce;
use WP_UnitTestCase;

use const TrasparenzaPa\FILE_ALBERATURA;
use const TrasparenzaPa\OPZIONE_VERSIONE;
use const TrasparenzaPa\SEZIONE;
use const TrasparenzaPa\TIPO_CONTENUTO;

/**
 * Prove della sottosezione Accessibilità.
 */
final class AccessibilitaTest extends WP_UnitTestCase {

	use AmbienteTrasparenza;

	/**
	 * Voce della sottosezione nell'albero vero.
	 */
	const VOCE = 'accessibilita_e_catalogo_dati';

	/**
	 * Un'altra voce, per i controlli di confine.
	 */
	const ALTRA = 'accesso_civico';

	/**
	 * Indirizzo della pagina della sezione nelle prove.
	 */
	const BASE = 'https://example.org/trasparenza/';

	/**
	 * Chi amministra la sezione.
	 *
	 * @var int
	 */
	private $amministratore;

	/**
	 * Sezione e tipi registrati, albero vero, amministratore corrente.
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
		delete_option( Accessibilita::OPZIONE );
		delete_transient( Accessibilita::CONSERVATI );

		$this->amministratore = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->amministratore );
	}

	/**
	 * Niente lasciato in giro.
	 */
	public function tear_down(): void {
		global $wpdb;

		remove_all_filters( 'query' );
		$wpdb->suppress_errors( false );
		Blocco::rilascia();
		delete_option( Accessibilita::OPZIONE );
		PaginaPubblica::fissa_file( __DIR__ . '/dati/albero-finto.json' );
		PaginaPubblica::da_init();

		parent::tear_down();
	}

	/**
	 * Campi validi del modulo, con le modifiche date.
	 *
	 * @param array<string, string> $cambi Campi cambiati.
	 * @return array<string, string>
	 */
	private static function campi( array $cambi = array() ): array {
		return array_merge(
			array(
				'_wpnonce'                              => wp_create_nonce( SchermataAccessibilita::AZIONE ),
				SchermataAccessibilita::CAMPO_PUBBLICA  => Accessibilita::SI,
				SchermataAccessibilita::CAMPO_DICHIARAZIONE => 'https://form.agid.gov.it/view/esempio',
				SchermataAccessibilita::CAMPO_RIESAME   => '2025-10-01',
				SchermataAccessibilita::CAMPO_SCADENZA  => '2025',
				SchermataAccessibilita::CAMPO_OBIETTIVI => '',
				SchermataAccessibilita::CAMPO_MILLESIMO => '',
				SchermataAccessibilita::CAMPO_PARTENZA  => '',
			),
			$cambi
		);
	}

	/**
	 * Il dato che la schermata scrive con i campi validi.
	 *
	 * @param array<string, mixed> $cambi Valori cambiati.
	 * @return array<string, mixed>
	 */
	private static function dato( array $cambi = array() ): array {
		return array_merge(
			array(
				'pubblica'      => Accessibilita::SI,
				'dichiarazione' => 'https://form.agid.gov.it/view/esempio',
				'riesame'       => '2025-10-01',
				'scadenza'      => 2025,
				'obiettivi'     => '',
				'millesimo'     => null,
			),
			$cambi
		);
	}

	/**
	 * La schermata disegnata.
	 *
	 * @return string
	 */
	private static function schermata(): string {
		ob_start();
		SchermataAccessibilita::mostra();

		return (string) ob_get_clean();
	}

	/**
	 * Una voce dell'albero vero, disegnata sulla pagina pubblica.
	 *
	 * @param string $voce Voce.
	 * @return string
	 */
	private static function pagina( string $voce ): string {
		return PaginaPubblica::disegna( PaginaPubblica::albero(), $voce, self::BASE );
	}

	/**
	 * Le classi degli avvisi a una data.
	 *
	 * @param string $giorno AAAA-MM-GG HH:MM nel fuso del sito.
	 * @return array<int, string>
	 */
	private static function avvisi( string $giorno ): array {
		return array_keys( Accessibilita::avvisi( PaginaPubblica::albero(), new DateTimeImmutable( $giorno, wp_timezone() ) ) );
	}

	/**
	 * Gli avvisi stampati in bacheca.
	 *
	 * @return string
	 */
	private function avvisi_in_bacheca(): string {
		ob_start();
		Accessibilita::mostra_avvisi();

		return (string) ob_get_clean();
	}

	/**
	 * Un contenuto pubblicato e visibile in una voce, con la data di pubblicazione scelta.
	 *
	 * @param string $pubblicato Pubblicazione in UTC, AAAA-MM-GG HH:MM:SS.
	 * @param string $voce       Voce.
	 * @param bool   $obiettivi  Con la casella degli obiettivi.
	 * @return int
	 */
	private function contenuto( string $pubblicato, string $voce = self::VOCE, bool $obiettivi = true ): int {
		$id = (int) self::factory()->post->create(
			array(
				'post_type'     => TIPO_CONTENUTO,
				'post_status'   => 'publish',
				'post_title'    => 'Contenuto ' . $pubblicato,
				'post_date_gmt' => $pubblicato,
				'post_date'     => get_date_from_gmt( $pubblicato ),
			)
		);
		add_post_meta( $id, SchedaContenuto::META_COLLOCAZIONE, $voce );
		$this->assertTrue( conformita_core_imposta_fine_pubblicazione( $id, '2099-12-31' ) );

		if ( $obiettivi ) {
			add_post_meta( $id, Accessibilita::META_OBIETTIVI, '1' );
		}

		return $id;
	}

	/**
	 * Un salvataggio della casella degli obiettivi.
	 *
	 * @param int    $id       Contenuto.
	 * @param string $nuova    Valore inviato.
	 * @param string $partenza Valore mostrato.
	 * @return string Codice dell'esito.
	 */
	private static function casella( int $id, string $nuova, string $partenza ): string {
		$richiesta = array(
			RiquadroObiettivi::CAMPO_NONCE    => wp_create_nonce( RiquadroObiettivi::azione_nonce( $id ) ),
			RiquadroObiettivi::CAMPO_PARTENZA => $partenza,
		);

		if ( '' !== $nuova ) {
			$richiesta[ RiquadroObiettivi::CAMPO ] = $nuova;
		}

		return RiquadroObiettivi::applica( $id, $richiesta )['codice'];
	}

	/**
	 * Il registro rifiuta le scritture.
	 */
	private function guasta_registro(): void {
		global $wpdb;

		$tabella = $wpdb->prefix . 'conformita_core_registro';

		$wpdb->suppress_errors( true );
		add_filter(
			'query',
			static function ( $sql ) use ( $tabella ) {
				$sql = (string) $sql;

				return 0 === strpos( ltrim( $sql ), 'INSERT' ) && str_contains( $sql, $tabella ) ? str_replace( $tabella, $tabella . '_inesistente', $sql ) : $sql;
			}
		);
	}

	/**
	 * Le letture dell'opzione falliscono.
	 */
	private function guasta_opzione(): void {
		global $wpdb;

		$wpdb->suppress_errors( true );
		add_filter(
			'query',
			static function ( $sql ) use ( $wpdb ) {
				$sql = (string) $sql;

				return str_contains( $sql, Accessibilita::OPZIONE ) && 0 === strpos( ltrim( $sql ), 'SELECT' ) ? str_replace( $wpdb->options, $wpdb->options . '_inesistente', $sql ) : $sql;
			}
		);
	}

	/**
	 * T-223: la versione dell'albero in vigore aggiunge la voce della sottosezione e due fonti.
	 */
	public function test_t223_albero_in_vigore(): void {
		$cartella = dirname( FILE_ALBERATURA );
		$vecchio  = $cartella . '/2026-12-23.json';

		$this->assertSame( '2026-12-24.json', basename( FILE_ALBERATURA ) );
		$this->assertSame( 'b76527dde82e25bd02d69b23fb4b1e29772bdf66cb672a6803c801fefba3d097', hash_file( 'sha256', $vecchio ), 'La versione 2026-12-23 non si modifica.' );

		$prima = json_decode( (string) file_get_contents( $vecchio ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- file locale del componente.
		$ora   = json_decode( (string) file_get_contents( FILE_ALBERATURA ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- file locale del componente.

		$this->assertSame( '2026-12-24', $ora['versione'] );
		$this->assertSame( self::VOCE, $ora['collocazioni'][ Accessibilita::DATO ] );
		$this->assertSame( 'l_4_2004_art_3_quater', $ora['fonte_collocazioni'][ Accessibilita::DATO ] );

		$nuove = array_values( array_diff( array_column( $ora['fonti'], 'chiave' ), array_column( $prima['fonti'], 'chiave' ) ) );
		$this->assertSame( array( 'l_4_2004_art_3_quater', 'dl_179_2012_art_9' ), $nuove );

		$albero = Alberatura::carica( FILE_ALBERATURA );
		$this->assertInstanceOf( Alberatura::class, $albero );
		$this->assertSame( self::VOCE, Accessibilita::voce( $albero ) );
		$this->assertNull( Accessibilita::voce( Alberatura::carica( $vecchio ) ), 'La versione di prima resta leggibile, senza la sottosezione.' );

		$ora['fonti'] = array_values(
			array_filter(
				$ora['fonti'],
				static function ( array $fonte ) use ( $nuove ): bool {
					return ! in_array( $fonte['chiave'], $nuove, true );
				}
			)
		);
		unset( $ora['versione'], $ora['collocazioni'][ Accessibilita::DATO ], $ora['fonte_collocazioni'][ Accessibilita::DATO ], $prima['versione'] );
		$this->assertSame( $prima, $ora, 'La versione nuova aggiunge la collocazione e due fonti e non cambia altro.' );
	}

	/**
	 * T-224: la schermata, senza predefinito, con ogni controllo, conflitto e registro.
	 */
	public function test_t224_schermata(): void {
		$schermata = self::schermata();
		$this->assertStringNotContainsString( 'checked', $schermata, 'Nessuna risposta preselezionata.' );
		$this->assertStringContainsString( 'name="' . SchermataAccessibilita::CAMPO_PARTENZA . '" value=""', $schermata );
		$this->assertNull( Accessibilita::dati() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 'permesso', SchermataAccessibilita::salva( self::campi() )['codice'] );
		wp_set_current_user( $this->amministratore );

		$this->assertSame( 'nonce', SchermataAccessibilita::salva( self::campi( array( '_wpnonce' => 'sbagliato' ) ) )['codice'] );

		$domani = ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( '+1 day' );
		$guasti = array(
			'risposta fuori elenco'     => array( SchermataAccessibilita::CAMPO_PUBBLICA => 'forse' ),
			'risposta mancante'         => array( SchermataAccessibilita::CAMPO_PUBBLICA => '' ),
			'indirizzo non HTTPS'       => array( SchermataAccessibilita::CAMPO_DICHIARAZIONE => 'http://form.agid.gov.it/view/esempio' ),
			'indirizzo vuoto'           => array( SchermataAccessibilita::CAMPO_DICHIARAZIONE => '' ),
			'indirizzo senza host'      => array( SchermataAccessibilita::CAMPO_DICHIARAZIONE => 'https://' ),
			'data malformata'           => array( SchermataAccessibilita::CAMPO_RIESAME => '01/10/2025' ),
			'data inesistente'          => array( SchermataAccessibilita::CAMPO_RIESAME => '2025-02-30' ),
			'data futura'               => array(
				SchermataAccessibilita::CAMPO_RIESAME  => $domani->format( 'Y-m-d' ),
				SchermataAccessibilita::CAMPO_SCADENZA => $domani->format( 'Y' ),
			),
			'scadenza prima'            => array( SchermataAccessibilita::CAMPO_SCADENZA => '2024' ),
			'scadenza due anni dopo'    => array( SchermataAccessibilita::CAMPO_SCADENZA => '2027' ),
			'scadenza mancante'         => array( SchermataAccessibilita::CAMPO_SCADENZA => '' ),
			'obiettivi senza millesimo' => array( SchermataAccessibilita::CAMPO_OBIETTIVI => 'https://form.agid.gov.it/view/obiettivi' ),
			'millesimo senza obiettivi' => array( SchermataAccessibilita::CAMPO_MILLESIMO => '2026' ),
			'millesimo troppo vecchio'  => array(
				SchermataAccessibilita::CAMPO_OBIETTIVI => 'https://form.agid.gov.it/view/obiettivi',
				SchermataAccessibilita::CAMPO_MILLESIMO => '2012',
			),
			'millesimo troppo avanti'   => array(
				SchermataAccessibilita::CAMPO_OBIETTIVI => 'https://form.agid.gov.it/view/obiettivi',
				SchermataAccessibilita::CAMPO_MILLESIMO => (string) ( (int) $domani->format( 'Y' ) + 2 ),
			),
			'obiettivi non HTTPS'       => array(
				SchermataAccessibilita::CAMPO_OBIETTIVI => 'ftp://form.agid.gov.it/obiettivi',
				SchermataAccessibilita::CAMPO_MILLESIMO => '2026',
			),
			'partenza non valida'       => array( SchermataAccessibilita::CAMPO_PARTENZA => 'altro' ),
		);

		foreach ( $guasti as $caso => $cambi ) {
			$this->assertSame( 'dati', SchermataAccessibilita::salva( self::campi( $cambi ) )['codice'], $caso );
		}

		$this->assertNull( Accessibilita::dati() );

		// Un altro salvataggio in corso.
		$this->assertTrue( Blocco::prendi() );
		$altra = new \wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$altra->set_prefix( $GLOBALS['wpdb']->prefix );
		$principale      = $GLOBALS['wpdb'];
		$GLOBALS['wpdb'] = $altra; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- la connessione di un'altra richiesta.

		try {
			$this->assertSame( 'occupato', SchermataAccessibilita::salva( self::campi() )['codice'] );
		} finally {
			$GLOBALS['wpdb'] = $principale; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- si rimette quella del sito.
			Blocco::rilascia();
		}

		$esito = SchermataAccessibilita::salva( self::campi() );
		$this->assertSame( 'salvato', $esito['codice'], $esito['messaggio'] );
		$this->assertStringNotContainsString( 'Attenzione', $esito['messaggio'] );
		$this->assertSame( self::dato(), Accessibilita::dati() );
		$this->assertStringContainsString( 'value="' . Accessibilita::SI . '" checked', self::schermata() );

		$impronta = SchermataAccessibilita::impronta( self::dato() );

		// Un modulo aperto prima del cambio non lo riporta indietro.
		$this->assertSame( 'conflitto', SchermataAccessibilita::salva( self::campi( array( SchermataAccessibilita::CAMPO_PUBBLICA => Accessibilita::NO ) ) )['codice'] );

		// La scadenza dell'anno dopo, gli obiettivi su Form AGID e un indirizzo fuori dall'AgID, con l'avviso.
		$esito = SchermataAccessibilita::salva(
			self::campi(
				array(
					SchermataAccessibilita::CAMPO_DICHIARAZIONE => 'https://esempio.it/dichiarazione',
					SchermataAccessibilita::CAMPO_SCADENZA => '2026',
					SchermataAccessibilita::CAMPO_OBIETTIVI => 'https://form.agid.gov.it/view/obiettivi',
					SchermataAccessibilita::CAMPO_MILLESIMO => '2026',
					SchermataAccessibilita::CAMPO_PARTENZA => $impronta,
				)
			)
		);
		$this->assertSame( 'salvato', $esito['codice'] );
		$this->assertStringContainsString( 'form.agid.gov.it', $esito['messaggio'], 'Salvato, con l\'avviso.' );

		$dopo = self::dato(
			array(
				'dichiarazione' => 'https://esempio.it/dichiarazione',
				'scadenza'      => 2026,
				'obiettivi'     => 'https://form.agid.gov.it/view/obiettivi',
				'millesimo'     => 2026,
			)
		);
		$this->assertSame( $dopo, Accessibilita::dati() );

		$nessuno = SchermataAccessibilita::salva(
			self::campi(
				array(
					SchermataAccessibilita::CAMPO_DICHIARAZIONE => 'https://esempio.it/dichiarazione',
					SchermataAccessibilita::CAMPO_SCADENZA => '2026',
					SchermataAccessibilita::CAMPO_OBIETTIVI => 'https://form.agid.gov.it/view/obiettivi',
					SchermataAccessibilita::CAMPO_MILLESIMO => '2026',
					SchermataAccessibilita::CAMPO_PARTENZA => '',
				)
			)
		);
		$this->assertSame( 'salvato', $nessuno['codice'] );
		$this->assertStringContainsString( 'Nessun cambio', $nessuno['messaggio'] );

		$righe = conformita_core_voci_registro(
			array(
				'sezione' => SEZIONE,
				'azione'  => SchermataAccessibilita::AZIONE_REGISTRO,
			)
		);

		$this->assertSame(
			array(
				array(
					'prima' => '',
					'dopo'  => wp_json_encode( self::dato() ),
				),
				array(
					'prima' => wp_json_encode( self::dato() ),
					'dopo'  => wp_json_encode( $dopo ),
				),
			),
			array_column( $righe, 'dettagli' )
		);

		$this->assertSame( 10, has_action( 'admin_post_' . SchermataAccessibilita::AZIONE, array( SchermataAccessibilita::class, 'da_admin_post' ) ) );
	}

	/**
	 * T-224: senza la traccia nel registro niente cambia.
	 */
	public function test_t224_registro_che_rifiuta(): void {
		$this->guasta_registro();
		$this->assertSame( 'registro', SchermataAccessibilita::salva( self::campi() )['codice'] );
		remove_all_filters( 'query' );
		$this->assertNull( Accessibilita::dati() );
	}

	/**
	 * T-225: la pagina pubblica mostra solo quello che l'ente ha dichiarato, solo nella sua voce.
	 */
	public function test_t225_pagina_pubblica(): void {
		$this->assertStringNotContainsString( 'trasparenza-pa-accessibilita', self::pagina( self::VOCE ), 'Senza dichiarazione niente.' );

		update_option( Accessibilita::OPZIONE, array_merge( self::dato(), array( 'scadenza' => 2023 ) ) );
		$this->assertStringNotContainsString( 'trasparenza-pa-accessibilita', self::pagina( self::VOCE ), 'Un dato non valido vale come nessuno.' );

		update_option( Accessibilita::OPZIONE, self::dato() );
		$pagina = self::pagina( self::VOCE );
		$this->assertStringContainsString( 'href="https://form.agid.gov.it/view/esempio"', $pagina );
		$this->assertStringContainsString( 'Dichiarazione di accessibilità', $pagina );
		$this->assertStringContainsString( '01/10/2025', $pagina );
		$this->assertStringContainsString( 'scadenza del 23 settembre 2025', $pagina );
		$this->assertStringNotContainsString( 'Obiettivi di accessibilità per il', $pagina );

		update_option(
			Accessibilita::OPZIONE,
			self::dato(
				array(
					'obiettivi' => 'https://form.agid.gov.it/view/obiettivi?x=1&y=2',
					'millesimo' => 2026,
				)
			)
		);
		$pagina = self::pagina( self::VOCE );
		$this->assertStringContainsString( 'href="https://form.agid.gov.it/view/obiettivi?x=1&#038;y=2"', $pagina );
		$this->assertStringContainsString( 'Obiettivi di accessibilità per il 2026', $pagina );

		$this->assertStringNotContainsString( 'trasparenza-pa-accessibilita', self::pagina( self::ALTRA ), 'Nelle altre voci mai.' );

		$this->guasta_opzione();
		$this->assertSame( '', Accessibilita::html( PaginaPubblica::albero(), self::VOCE ) );
	}

	/**
	 * T-226: la casella degli obiettivi, solo nella voce, con nonce, permesso, conflitto e registro; l'ordine sulla pagina.
	 */
	public function test_t226_casella_degli_obiettivi(): void {
		$altro    = $this->contenuto( '2026-01-10 10:00:00', self::ALTRA, false );
		$catalogo = $this->contenuto( '2026-01-20 10:00:00', self::VOCE, false );
		$id       = $this->contenuto( '2025-12-31 23:30:00', self::VOCE, false );

		$this->assertStringNotContainsString( 'type="checkbox"', RiquadroObiettivi::riquadro( get_post( $altro ) ), 'Fuori dalla voce niente casella.' );
		$this->assertStringContainsString( 'type="checkbox"', RiquadroObiettivi::riquadro( get_post( $id ) ) );

		$this->assertSame( 'dati', self::casella( $altro, '1', '' ), 'Fuori dalla voce non si spunta.' );

		$nonce = RiquadroObiettivi::applica(
			$id,
			array(
				RiquadroObiettivi::CAMPO_NONCE    => 'sbagliato',
				RiquadroObiettivi::CAMPO          => '1',
				RiquadroObiettivi::CAMPO_PARTENZA => '',
			)
		);
		$this->assertSame( 'nonce', $nonce['codice'] );
		$this->assertSame( 'dati', self::casella( $id, 'si', '' ), 'Valore non ammesso.' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 'permesso', self::casella( $id, '1', '' ) );
		wp_set_current_user( $this->amministratore );

		$this->guasta_registro();
		$this->assertSame( 'registro', self::casella( $id, '1', '' ) );
		remove_all_filters( 'query' );
		$this->assertFalse( Accessibilita::obiettivo( $id ) );

		$this->assertSame( 'salvato', self::casella( $id, '1', '' ) );
		$this->assertTrue( Accessibilita::obiettivo( $id ) );
		$this->assertStringContainsString( ' checked', RiquadroObiettivi::riquadro( get_post( $id ) ) );
		$this->assertSame( 'invariato', self::casella( $id, '', '' ), 'Un modulo aperto prima del cambio e lasciato com\'era non tocca la casella.' );
		$this->assertSame( 'invariato', self::casella( $id, '1', '1' ) );

		$righe = conformita_core_voci_registro(
			array(
				'sezione' => SEZIONE,
				'azione'  => RiquadroObiettivi::AZIONE_REGISTRO,
			)
		);
		$this->assertSame(
			array(
				array(
					'prima' => '',
					'dopo'  => '1',
				),
			),
			array_column( $righe, 'dettagli' )
		);

		// Sulla pagina gli obiettivi vengono prima, con il millesimo della pubblicazione nel fuso del sito.
		$pagina = self::pagina( self::VOCE );
		$this->assertStringContainsString( 'Obiettivi di accessibilità per il 2026', $pagina, 'Il 31/12 alle 23:30 UTC a Roma è già il 2026.' );
		$this->assertLessThan( strpos( $pagina, 'Contenuto 2026-01-20 10:00:00' ), strpos( $pagina, 'Contenuto 2025-12-31 23:30:00' ) );
		$this->assertSame( 1, substr_count( $pagina, 'trasparenza-pa-obiettivi' ), 'Il catalogo dei dati resta senza etichetta.' );
		unset( $catalogo );

		// Una casella rimasta su un contenuto spostato in un'altra voce non dà l'etichetta lì.
		add_post_meta( $altro, Accessibilita::META_OBIETTIVI, '1' );
		$this->assertStringContainsString( 'Contenuto 2026-01-10 10:00:00', self::pagina( self::ALTRA ) );
		$this->assertStringNotContainsString( 'trasparenza-pa-obiettivi', self::pagina( self::ALTRA ) );
		$this->assertStringContainsString( 'type="checkbox"', RiquadroObiettivi::riquadro( get_post( $altro ) ), 'Il riquadro la mostra per poterla togliere.' );

		$this->assertSame( 'salvato', self::casella( $id, '', '1' ) );
		$this->assertFalse( Accessibilita::obiettivo( $id ) );
		$this->assertStringNotContainsString( 'trasparenza-pa-obiettivi', self::pagina( self::VOCE ) );
	}

	/**
	 * T-227: i promemoria in bacheca, nei casi della scheda e solo in quelli.
	 */
	public function test_t227_promemoria(): void {
		$this->assertSame( array( 'trasparenza-accessibilita-da-dichiarare' ), self::avvisi( '2027-03-10 10:00' ) );
		$this->assertStringContainsString( 'page=' . SchermataAccessibilita::PAGINA, $this->avvisi_in_bacheca() );

		// Il riesame: i casi di prova della scheda, con la risposta no sugli obiettivi.
		update_option( Accessibilita::OPZIONE, self::dato( array( 'pubblica' => Accessibilita::NO ) ) );
		$this->assertSame( array(), self::avvisi( '2026-09-23 23:59' ) );
		$this->assertSame( array( 'trasparenza-accessibilita-riesame' ), self::avvisi( '2026-09-24 00:00' ), 'Manca il riesame per il 2026.' );
		$this->assertSame( array( 'trasparenza-accessibilita-riesame' ), self::avvisi( '2027-03-10 10:00' ) );

		update_option(
			Accessibilita::OPZIONE,
			self::dato(
				array(
					'pubblica' => Accessibilita::NO,
					'scadenza' => 2026,
				)
			)
		);
		$this->assertSame( array(), self::avvisi( '2026-09-24 00:00' ) );
		$this->assertSame( array(), self::avvisi( '2027-09-23 12:00' ) );
		$this->assertSame( array( 'trasparenza-accessibilita-riesame' ), self::avvisi( '2027-09-24 08:00' ) );

		$testo = Accessibilita::avvisi( PaginaPubblica::albero(), new DateTimeImmutable( '2027-09-24 08:00', wp_timezone() ) )['trasparenza-accessibilita-riesame'];
		$this->assertStringContainsString( '23 settembre 2027', $testo );

		// Gli obiettivi: con la risposta sì, dal 1° aprile.
		update_option( Accessibilita::OPZIONE, self::dato( array( 'scadenza' => 2026 ) ) );
		$this->assertSame( array(), self::avvisi( '2027-03-31 23:59' ) );
		$this->assertSame( array( 'trasparenza-accessibilita-obiettivi' ), self::avvisi( '2027-04-01 00:00' ) );

		$testo = Accessibilita::avvisi( PaginaPubblica::albero(), new DateTimeImmutable( '2027-04-01 00:00', wp_timezone() ) )['trasparenza-accessibilita-obiettivi'];
		$this->assertStringContainsString( 'art. 9, c. 7, del d.l. 179/2012', $testo );
		$this->assertStringContainsString( 'telelavoro', $testo );

		update_option(
			Accessibilita::OPZIONE,
			self::dato(
				array(
					'scadenza'  => 2026,
					'obiettivi' => 'https://form.agid.gov.it/view/obiettivi',
					'millesimo' => 2026,
				)
			)
		);
		$this->assertSame( array( 'trasparenza-accessibilita-obiettivi' ), self::avvisi( '2027-04-01 00:00' ), 'Il collegamento dell\'anno prima non basta.' );

		update_option(
			Accessibilita::OPZIONE,
			self::dato(
				array(
					'scadenza'  => 2026,
					'obiettivi' => 'https://form.agid.gov.it/view/obiettivi',
					'millesimo' => 2027,
				)
			)
		);
		$this->assertSame( array(), self::avvisi( '2027-04-01 00:00' ), 'Il collegamento dell\'anno basta.' );

		// Un contenuto con la casella: il millesimo della pubblicazione nel fuso del sito.
		update_option( Accessibilita::OPZIONE, self::dato( array( 'scadenza' => 2026 ) ) );
		$this->contenuto( '2025-12-31 22:30:00' );
		$this->assertSame( array( 'trasparenza-accessibilita-obiettivi' ), self::avvisi( '2026-04-01 00:00' ), 'Alle 22:30 UTC a Roma è ancora il 2025.' );
		$this->assertIsArray( get_transient( Accessibilita::CONSERVATI ), 'Il conteggio si conserva.' );

		$id = $this->contenuto( '2025-12-31 23:30:00' );
		$this->assertSame( array(), self::avvisi( '2026-04-01 00:00' ), 'Alle 23:30 UTC a Roma è già il 2026.' );

		// Tolta la casella alle spalle di WordPress vale il conteggio conservato; tolta da WordPress si rifà.
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- la prova cambia la banca dati alle spalle di WordPress.
		$wpdb->delete(
			$wpdb->postmeta,
			array(
				'post_id'  => $id,
				'meta_key' => Accessibilita::META_OBIETTIVI, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- prova.
			)
		);
		wp_cache_delete( $id, 'post_meta' );
		$this->assertSame( array(), self::avvisi( '2026-04-01 00:00' ), 'La seconda volta non rilegge.' );
		add_post_meta( $id, Accessibilita::META_OBIETTIVI, '1' );
		delete_post_meta( $id, Accessibilita::META_OBIETTIVI );
		$this->assertSame( array( 'trasparenza-accessibilita-obiettivi' ), self::avvisi( '2026-04-01 00:00' ) );

		// Un contenuto con la casella in un'altra voce non conta.
		$this->contenuto( '2026-02-01 10:00:00', self::ALTRA );
		$this->assertSame( array( 'trasparenza-accessibilita-obiettivi' ), self::avvisi( '2026-04-01 00:00' ) );

		// Chi non amministra non vede niente, e sul sito niente promemoria.
		$this->assertStringContainsString( 'trasparenza-accessibilita-obiettivi', $this->avvisi_in_bacheca() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertStringNotContainsString( 'trasparenza-accessibilita', $this->avvisi_in_bacheca() );
		$this->assertStringNotContainsString( 'Promemoria', self::pagina( self::VOCE ) );

		// La lettura fallita ha il suo avviso.
		$this->guasta_opzione();
		$this->assertSame( array( 'trasparenza-accessibilita-illeggibile' ), self::avvisi( '2027-04-01 00:00' ) );
	}

	/**
	 * T-228: la lettura della casella che fallisce non vale come casella non spuntata.
	 */
	public function test_t228_casella_illeggibile(): void {
		global $wpdb;

		update_option( Accessibilita::OPZIONE, self::dato( array( 'scadenza' => 2026 ) ) );
		$catalogo = $this->contenuto( '2026-01-20 10:00:00', self::VOCE, false );
		$id       = $this->contenuto( '2026-01-10 10:00:00' );
		$this->assertSame( array(), self::avvisi( '2026-04-01 00:00' ) );
		delete_transient( Accessibilita::CONSERVATI );

		$wpdb->suppress_errors( true );
		$guasto = static function ( $sql ) use ( $wpdb ) {
			$sql = (string) $sql;

			return str_contains( $sql, Accessibilita::META_OBIETTIVI ) && 0 === strpos( ltrim( $sql ), 'SELECT' ) ? str_replace( $wpdb->postmeta, $wpdb->postmeta . '_inesistente', $sql ) : $sql;
		};
		add_filter( 'query', $guasto );

		$this->assertWPError( Accessibilita::obiettivo( $id ) );

		// Sulla pagina il contenuto resta, senza etichetta e al suo posto.
		$pagina = self::pagina( self::VOCE );
		$this->assertStringNotContainsString( 'trasparenza-pa-obiettivi', $pagina );
		$this->assertLessThan( strpos( $pagina, 'Contenuto 2026-01-10 10:00:00' ), strpos( $pagina, 'Contenuto 2026-01-20 10:00:00' ), 'L\'ordine resta quello normale, dal più recente.' );

		// Il promemoria dice che non si sa, e non conserva niente.
		$this->assertSame( array( 'trasparenza-accessibilita-illeggibile' ), self::avvisi( '2026-04-01 00:00' ) );
		$this->assertFalse( get_transient( Accessibilita::CONSERVATI ) );

		// Il riquadro non mostra una casella vuota per sbaglio, e il salvataggio non scrive.
		$riquadro = RiquadroObiettivi::riquadro( get_post( $id ) );
		$this->assertStringNotContainsString( 'type="checkbox"', $riquadro );
		$this->assertStringContainsString( 'non si è potuta leggere', $riquadro );
		$this->assertSame( 'lettura', self::casella( $id, '', '1' ) );

		remove_filter( 'query', $guasto );
		$this->assertTrue( Accessibilita::obiettivo( $id ) );
		$this->assertSame(
			array(),
			conformita_core_voci_registro(
				array(
					'sezione' => SEZIONE,
					'azione'  => RiquadroObiettivi::AZIONE_REGISTRO,
				)
			),
			'Niente nel registro.'
		);
		unset( $catalogo );
	}
}
