<?php
/**
 * Prove delle voci dove non c'e niente da pubblicare: righe T-252, T-253 e T-255.
 *
 * La parte di T-255 sui moduli sta in PubblicazioneVociTest, che sa
 * pubblicare un dato; T-254 in ModuloTest.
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
use TrasparenzaPa\SchedaVoce;
use TrasparenzaPa\SchermataStati;
use TrasparenzaPa\StatiObbligo;
use TrasparenzaPa\VociVuote;
use WP_UnitTestCase;

use const TrasparenzaPa\FILE_ALBERATURA;
use const TrasparenzaPa\TIPO_CONTENUTO;

/**
 * Una voce applicabile e muta si segnala; una che dice perche non ha dati no.
 */
class VociVuoteTest extends WP_UnitTestCase {

	/**
	 * Voce della Corte dei conti nell'albero vero.
	 */
	const CONTI = 'corte_dei_conti';

	/**
	 * Voce degli organismi di valutazione nell'albero vero.
	 */
	const VALUTAZIONE = 'nuclei_di_valutazione';

	/**
	 * Albero vero.
	 *
	 * @var Alberatura
	 */
	private $albero;

	/**
	 * Sezione registrata, albero vero, niente dichiarato, permesso a un utente.
	 */
	public function set_up(): void {
		parent::set_up();

		\Conformita_Core_Sezioni::azzera();
		Avvio::azzera();
		Avvio::esegui();

		foreach ( array( StatiObbligo::OPZIONE, Rinvii::OPZIONE, Collegamenti::OPZIONE, Collegamenti::OPZIONE_DOMINI, Piao::OPZIONE, Responsabile::OPZIONE, AccessoCivico::OPZIONE, RegistroAccessi::OPZIONE, Accessibilita::OPZIONE ) as $opzione ) {
			delete_option( $opzione );
		}

		$this->usa_albero( FILE_ALBERATURA );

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
	 * Mette in uso un albero.
	 *
	 * @param string $file File.
	 */
	private function usa_albero( string $file ): void {
		PaginaPubblica::fissa_file( $file );
		PaginaPubblica::da_init();
		$albero = PaginaPubblica::albero();
		$this->assertInstanceOf( Alberatura::class, $albero );
		$this->albero = $albero;
	}

	/**
	 * Dichiara applicabili delle voci.
	 *
	 * @param array<int, string> $voci Voci.
	 */
	private function applicabili( array $voci ): void {
		update_option( StatiObbligo::OPZIONE, array_fill_keys( $voci, StatiObbligo::APPLICABILE ) );
	}

	/**
	 * Le voci vuote, senza i motivi.
	 *
	 * @return array<int, string>
	 */
	private function vuote(): array {
		$elenco = VociVuote::elenco( $this->albero );
		$this->assertIsArray( $elenco );

		return array_keys( $elenco );
	}

	/**
	 * Un contenuto in una voce.
	 *
	 * @param string $voce  Voce.
	 * @param string $stato Stato.
	 * @param string $fine  Fine della pubblicazione.
	 * @param string $testo Testo.
	 * @return int
	 */
	private function contenuto( string $voce, string $stato = 'publish', string $fine = '2099-12-31', string $testo = '' ): int {
		$id = (int) self::factory()->post->create(
			array(
				'post_type'    => TIPO_CONTENUTO,
				'post_status'  => $stato,
				'post_content' => $testo,
			)
		);
		add_post_meta( $id, SchedaContenuto::META_COLLOCAZIONE, $voce );
		$this->assertTrue( conformita_core_imposta_fine_pubblicazione( $id, $fine ) );

		return $id;
	}

	/**
	 * Fa fallire la lettura di un'opzione dalla banca dati.
	 *
	 * @param string $parte Parte dell'interrogazione che la riconosce.
	 */
	private function guasta( string $parte ): void {
		global $wpdb;

		$wpdb->suppress_errors( true );
		add_filter(
			'query',
			static function ( $sql ) use ( $parte ) {
				$sql = (string) $sql;

				return 0 === strpos( $sql, 'SELECT' ) && str_contains( $sql, $parte ) ? 'SELECT 1 FROM tabella_inesistente' : $sql;
			}
		);
	}

	/**
	 * La schermata degli stati.
	 *
	 * @return string
	 */
	private function schermata(): string {
		ob_start();
		SchermataStati::mostra();

		return (string) ob_get_clean();
	}

	/**
	 * T-252: per lo schema ufficiale non esiste un modulo dell'art. 31 senza niente dentro.
	 */
	public function test_t252_schema_senza_rilievi(): void {
		$testo = (string) file_get_contents( __DIR__ . '/dati/esempi-anac/art.31-cc-YYYYMMDD-YYYYMMDD.v1.0.json' );
		$dato  = json_decode( str_starts_with( $testo, "\xEF\xBB\xBF" ) ? substr( $testo, 3 ) : $testo );

		SchedaVoce::azzera();
		$motore = SchedaVoce::motore();
		$codice = (string) $motore->versione_in_vigore( 'art_31' );

		$this->assertNotEmpty( $dato->attiOrganiDiControllo->rilieviCorteDeiConti, 'Precondizione.' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- nome dello schema.
		$this->assertTrue( $motore->valida( 'art_31', $codice, $dato ), 'Con i rilievi.' );

		$vuoto = json_decode( (string) wp_json_encode( $dato ) );
		$vuoto->attiOrganiDiControllo->rilieviCorteDeiConti = array(); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- nome dello schema.
		$this->assertWPError( $motore->valida( 'art_31', $codice, $vuoto ), 'Elenco dei rilievi vuoto.' );

		unset( $vuoto->attiOrganiDiControllo ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- nome dello schema.
		$this->assertWPError( $motore->valida( 'art_31', $codice, $vuoto ), 'Nessuno dei tre gruppi.' );
	}

	/**
	 * T-253: niente rilievi lo dice un contenuto dell'ente, niente organismo di valutazione lo dice lo stato.
	 */
	public function test_t253_le_due_strade(): void {
		update_option(
			StatiObbligo::OPZIONE,
			array(
				self::CONTI       => StatiObbligo::APPLICABILE,
				self::VALUTAZIONE => StatiObbligo::NON_APPLICABILE,
			)
		);
		$this->contenuto( self::CONTI, 'publish', '2099-12-31', 'Nel corso dell\'anno 2026 non sono pervenuti rilievi.' );

		$conti       = PaginaPubblica::disegna( $this->albero, self::CONTI, 'https://example.org/at/' );
		$valutazione = PaginaPubblica::disegna( $this->albero, self::VALUTAZIONE, 'https://example.org/at/' );

		$this->assertStringContainsString( 'non sono pervenuti rilievi', $conti );
		$this->assertStringContainsString( 'trasparenza-pa-aggiornamento', $conti );
		$this->assertStringNotContainsString( 'trasparenza-pa-dicitura', $conti );
		$this->assertStringContainsString( esc_html( 'L\'obbligo di pubblicazione non è applicabile all\'amministrazione' ), $valutazione );

		foreach ( array( $conti, $valutazione ) as $pagina ) {
			$this->assertStringNotContainsString( 'trasparenza-pa-dato', $pagina );
			$this->assertStringNotContainsString( '.json', $pagina );
		}

		$this->assertSame( array(), $this->vuote() );
	}

	/**
	 * T-255: stati e contenuti.
	 */
	public function test_t255_stati_e_contenuti(): void {
		$this->assertSame( array(), $this->vuote(), 'Senza stato non e questo l\'elenco che la segnala.' );

		update_option(
			StatiObbligo::OPZIONE,
			array(
				self::CONTI              => StatiObbligo::APPLICABILE,
				self::VALUTAZIONE        => StatiObbligo::NON_APPLICABILE,
				'class_action'           => StatiObbligo::SOSPESO,
				'controlli_e_rilievi'    => StatiObbligo::APPLICABILE,
				'voce_che_non_c_e_piu'   => StatiObbligo::APPLICABILE,
				'patrimonio_immobiliare' => 'altro',
			)
		);
		$this->assertNotSame( array(), $this->albero->figli( 'controlli_e_rilievi' ), 'Precondizione.' );
		$this->assertSame( array( self::CONTI ), $this->vuote() );

		$this->contenuto( self::CONTI, 'draft' );
		$this->contenuto( self::CONTI, 'publish', '2020-12-31' );
		$this->assertSame( array( self::CONTI ), $this->vuote(), 'Bozze e scaduti non si vedono.' );

		$this->contenuto( self::CONTI );
		$this->assertSame( array(), $this->vuote() );
	}

	/**
	 * T-255: i dati che il plugin mostra da se, e il PIAO.
	 */
	public function test_t255_dati_del_plugin(): void {
		$responsabile  = (string) $this->albero->collocazione( Responsabile::DATO );
		$accesso       = (string) $this->albero->collocazione( AccessoCivico::DATO );
		$accessibilita = (string) $this->albero->collocazione( Accessibilita::DATO );
		$piano         = (string) $this->albero->voce_piao();
		$assorbita     = $this->albero->assorbite_dal_piao( Piao::COMPLETO )[0];

		foreach ( array( $responsabile, $accesso, $accessibilita, $piano, $assorbita ) as $voce ) {
			$this->applicabili( array( $voce ) );
			$this->assertSame( array( $voce ), $this->vuote(), $voce . ': niente compilato.' );
		}

		// Il registro degli accessi stampa qualcosa, ma da solo non basta.
		$this->applicabili( array( $accesso ) );
		$this->assertStringContainsString( 'trasparenza-pa-registro-accessi', PaginaPubblica::disegna( $this->albero, $accesso, 'https://example.org/at/' ), 'Precondizione.' );
		$this->assertSame( array( $accesso ), $this->vuote() );

		update_option(
			AccessoCivico::OPZIONE,
			array(
				'ufficio'            => 'Ufficio protocollo',
				'ufficio_email'      => 'protocollo@example.org',
				'ufficio_telefono'   => '06 1111111',
				'modulo'             => '',
				'sostituto'          => 'Mario Bianchi',
				'sostituto_email'    => 'sostituto@example.org',
				'sostituto_telefono' => '06 2222222',
			)
		);
		$this->assertNotNull( AccessoCivico::dati(), 'Precondizione: dati validi.' );
		$this->assertSame( array(), $this->vuote() );

		update_option(
			Responsabile::OPZIONE,
			array(
				'nome'     => 'Maria Rossi',
				'email'    => 'responsabile@example.org',
				'telefono' => '',
				'nomina'   => '',
			)
		);
		$this->applicabili( array( $responsabile ) );
		$this->assertSame( array(), $this->vuote() );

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
		$this->applicabili( array( $accessibilita ) );
		$this->assertSame( array(), $this->vuote() );

		// Sulla voce del PIAO la frase c'e ma il piano no; le assorbite rimandano a lei.
		$this->applicabili( array( $piano, $assorbita ) );
		update_option( Piao::OPZIONE, Piao::COMPLETO );
		$this->assertStringContainsString( 'trasparenza-pa-piao', PaginaPubblica::disegna( $this->albero, $piano, 'https://example.org/at/' ), 'Precondizione.' );
		$this->assertSame( array( $piano ), $this->vuote() );
		$this->contenuto( $piano );
		$this->assertSame( array(), $this->vuote() );
	}

	/**
	 * T-255: rinvii e collegamenti contano solo se si vedono.
	 */
	public function test_t255_rimandi(): void {
		$this->usa_albero( __DIR__ . '/dati/albero-rinvii.json' );
		$this->applicabili( array( 'alfa', 'zeta_uno', 'zeta_due' ) );

		$rinvio = array(
			'banca'     => 'banca_uno',
			'indirizzo' => 'https://banca.example.org/dati',
			'etichetta' => 'Dati nella banca uno',
			'data'      => '2026-01-15',
		);
		update_option(
			Rinvii::OPZIONE,
			array(
				'zeta_uno' => $rinvio,
				'zeta_due' => $rinvio,
			)
		);
		$this->assertSame( '', Rinvii::html( $this->albero, 'zeta_due' ), 'Precondizione: questa banca non vale per la voce.' );
		$this->assertSame( array( 'alfa', 'zeta_due' ), $this->vuote() );

		$collegamento = array(
			'indirizzo' => '',
			'arrivo'    => 'zeta_due',
			'etichetta' => 'Dati nella voce Zeta Due',
			'data'      => '2026-01-15',
		);
		update_option( Collegamenti::OPZIONE, array( 'alfa' => $collegamento ) );
		$this->assertSame( array( 'alfa', 'zeta_due' ), $this->vuote(), 'La voce di arrivo e vuota: il collegamento non si vede.' );

		$this->contenuto( 'zeta_due' );
		$this->assertSame( array(), $this->vuote() );
	}

	/**
	 * T-255: una lettura fallita non diventa mai un elenco.
	 */
	public function test_t255_guasti(): void {
		$this->applicabili( array( self::CONTI ) );

		foreach ( array(
			"option_name = '" . StatiObbligo::OPZIONE . "'",
			"option_name = '" . Rinvii::OPZIONE . "'",
			"option_name = '" . Collegamenti::OPZIONE . "'",
			"option_name = '" . Collegamenti::OPZIONE_DOMINI . "'",
			"option_name = '" . Piao::OPZIONE . "'",
			"option_name = '" . Responsabile::OPZIONE . "'",
			"option_name = '" . AccessoCivico::OPZIONE . "'",
			"option_name = '" . Accessibilita::OPZIONE . "'",
			SchedaContenuto::META_COLLOCAZIONE,
		) as $parte ) {
			$this->guasta( $parte );
			$this->assertWPError( VociVuote::elenco( $this->albero ), $parte );

			$schermata = $this->schermata();
			$this->assertStringContainsString( esc_html( 'Non si è potuto controllare quali voci applicabili sono vuote' ), $schermata, $parte );
			$this->assertStringNotContainsString( 'applicabile ma vuota', $schermata, $parte );
			remove_all_filters( 'query' );
		}
	}

	/**
	 * T-255: la schermata conta le voci, le nomina e dice come rimediare.
	 */
	public function test_t255_schermata(): void {
		$this->applicabili( array( self::CONTI ) );

		$schermata = $this->schermata();
		$this->assertStringContainsString( '1 voce applicabile ma vuota:', $schermata );
		$this->assertStringContainsString( '<li>Corte dei conti</li>', $schermata );
		$this->assertStringContainsString( 'la voce deve dirlo', $schermata );

		$this->contenuto( self::CONTI );
		$this->assertStringContainsString( 'Nessuna voce dichiarata applicabile risulta vuota.', $this->schermata() );
	}
}
