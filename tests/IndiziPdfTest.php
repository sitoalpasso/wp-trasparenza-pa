<?php
/**
 * Avvisi sui PDF allegati: scansioni e struttura per l'accessibilita.
 *
 * Righe di collaudo T-214..T-217.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa\Tests;

use TrasparenzaPa\Avvio;
use TrasparenzaPa\IndiziPdf;
use TrasparenzaPa\Installazione;
use TrasparenzaPa\SchedaDocumenti;
use TrasparenzaPa\TipoContenuto;
use TrasparenzaPa\TipoVoce;
use WP_UnitTestCase;

use const TrasparenzaPa\OPZIONE_VERSIONE;
use const TrasparenzaPa\TIPO_CONTENUTO;

/**
 * Il PDF si legge una volta al caricamento, e chi carica vede gli indizi.
 */
class IndiziPdfTest extends WP_UnitTestCase {

	use AmbienteTrasparenza;
	use DepositoDiProva;

	/**
	 * Sezione e tipi registrati, permessi assegnati, amministratore corrente, server finto.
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
		$this->assertTrue( Installazione::aggiorna_se_serve() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->aggancia_server_finto();
	}

	/**
	 * Toglie il server finto e i file.
	 */
	public function tear_down(): void {
		$this->sgancia_server_finto();

		parent::tear_down();
	}

	/**
	 * Un PDF piccolo con le parti indicate.
	 *
	 * @param array<string, bool> $parti `struttura`, `lingua`, `titolo`, `testo` (carattere), `immagine`, `cifrato`.
	 * @return string
	 */
	private static function pdf( array $parti = array() ): string {
		$parti += array(
			'struttura' => true,
			'lingua'    => true,
			'titolo'    => true,
			'testo'     => true,
			'immagine'  => false,
			'cifrato'   => false,
		);

		$risorse = ( $parti['testo'] ? '/Font << /F1 4 0 R >> ' : '' ) . ( $parti['immagine'] ? '/XObject << /Im1 8 0 R >>' : '' );

		$corpo  = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n";
		$corpo .= '1 0 obj << /Type /Catalog /Pages 2 0 R'
			. ( $parti['struttura'] ? ' /StructTreeRoot 5 0 R /MarkInfo << /Marked true >>' : '' )
			. ( $parti['lingua'] ? ' /Lang (it-IT)' : '' )
			. " >> endobj\n";
		$corpo .= "2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj\n";
		$corpo .= '3 0 obj << /Type /Page /Parent 2 0 R /Resources << ' . $risorse . " >> /Contents 6 0 R >> endobj\n";
		$corpo .= $parti['testo'] ? "4 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> endobj\n" : '';
		$corpo .= $parti['struttura'] ? "5 0 obj << /Type /StructTreeRoot /K [] >> endobj\n" : '';
		$corpo .= "6 0 obj << /Length 0 >> stream\n\nendstream endobj\n";
		$corpo .= $parti['titolo'] ? "7 0 obj << /Title (Relazione annuale) >> endobj\n" : "7 0 obj << /Producer (Prova) >> endobj\n";
		$corpo .= $parti['immagine'] ? "8 0 obj << /Type /XObject /Subtype /Image /Width 1 /Height 1 /BitsPerComponent 8 /ColorSpace /DeviceGray /Length 1 >> stream\n\x00\nendstream endobj\n" : '';
		$corpo .= 'trailer << /Root 1 0 R /Info 7 0 R' . ( $parti['cifrato'] ? ' /Encrypt 9 0 R' : '' ) . " >>\n%%EOF\n% " . wp_generate_password( 12, false ) . "\n";

		return $corpo;
	}

	/**
	 * Un contenuto.
	 *
	 * @param string $stato Stato.
	 * @return int
	 */
	private function contenuto( string $stato = 'draft' ): int {
		return (int) self::factory()->post->create(
			array(
				'post_type'   => TIPO_CONTENUTO,
				'post_status' => $stato,
				'post_title'  => 'Contenuto di prova',
			)
		);
	}

	/**
	 * Deposita un PDF e restituisce esito e allegato.
	 *
	 * @param int                 $contenuto Contenuto.
	 * @param array<string, bool> $parti     Parti del PDF.
	 * @param string              $nome      Nome del file.
	 * @return array{0: array<string, mixed>, 1: int}
	 */
	private function deposita( int $contenuto, array $parti = array(), string $nome = 'relazione.pdf' ): array {
		$esito = SchedaDocumenti::deposita( $contenuto, $this->file_temporaneo( $nome, self::pdf( $parti ) ), 'percorso_locale' );

		$this->assertSame( 'salvato', $esito['codice'], $esito['messaggio'] );

		return array( $esito, (int) $esito['allegato'] );
	}

	/**
	 * T-214: un indizio per difetto, nel messaggio del caricamento e conservato con l'allegato.
	 */
	public function test_t214_indizi_al_caricamento(): void {
		$contenuto = $this->contenuto();

		// Senza difetti: nessun avviso.
		list( $esito, $allegato ) = $this->deposita( $contenuto, array(), 'buono.pdf' );
		$this->assertSame( 'Allegato aggiunto: buono.pdf.', $esito['messaggio'] );
		$this->assertSame(
			array(
				'controllato' => true,
				'motivo'      => null,
				'indizi'      => array(),
			),
			get_post_meta( $allegato, IndiziPdf::META, true )
		);

		$casi = array(
			'scansione'    => array(
				'testo'    => false,
				'immagine' => true,
			),
			'non_taggato'  => array( 'struttura' => false ),
			'senza_titolo' => array( 'titolo' => false ),
			'senza_lingua' => array( 'lingua' => false ),
		);

		foreach ( $casi as $indizio => $parti ) {
			list( $esito, $allegato ) = $this->deposita( $contenuto, $parti, $indizio . '.pdf' );

			$this->assertSame( array( $indizio ), get_post_meta( $allegato, IndiziPdf::META, true )['indizi'], $indizio );
			$this->assertStringContainsString( 'Attenzione', $esito['messaggio'], $indizio );
			$this->assertStringContainsString( conformita_core_testo_indizio_pdf( $indizio ), $esito['messaggio'], $indizio );
			$this->assertStringContainsString( 'la pubblicazione resta possibile', $esito['messaggio'], $indizio );
		}

		// Cifrato: non controllato, e lo si dice con il motivo.
		list( $esito, $allegato ) = $this->deposita( $contenuto, array( 'cifrato' => true ), 'cifrato.pdf' );
		$this->assertFalse( get_post_meta( $allegato, IndiziPdf::META, true )['controllato'] );
		$this->assertStringContainsString( conformita_core_testo_motivo_pdf( 'cifrato' ), $esito['messaggio'] );

		// Dall'importazione, che tiene il blocco della sezione: niente lettura dentro il blocco; il riquadro legge alla prima apertura.
		$esito = SchedaDocumenti::deposita_nel_blocco( $contenuto, $this->file_temporaneo( 'importato.pdf', self::pdf( array( 'struttura' => false ) ) ), 'percorso_locale', array( 'importazione' => 'prova' ) );
		$this->assertSame( 'salvato', $esito['codice'] );
		$this->assertSame( 'Allegato aggiunto: importato.pdf.', $esito['messaggio'] );
		$this->assertSame( '', get_post_meta( (int) $esito['allegato'], IndiziPdf::META, true ) );
		$this->assertStringContainsString( esc_html( conformita_core_testo_indizio_pdf( 'non_taggato' ) ), SchedaDocumenti::riquadro( get_post( $contenuto ) ) );
		$this->assertSame( array( 'non_taggato' ), get_post_meta( (int) $esito['allegato'], IndiziPdf::META, true )['indizi'] );

		// Dal riquadro la lettura avviene a blocco gia lasciato.
		$durante = null;
		$altra   = new \wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$altra->set_prefix( $GLOBALS['wpdb']->prefix );
		$spia = static function ( $valore, $oggetto, $chiave ) use ( &$durante, $altra ) {
			if ( IndiziPdf::META !== $chiave ) {
				return $valore;
			}

			// Un'altra richiesta, con la sua connessione, prova a prendere il blocco.
			$principale      = $GLOBALS['wpdb'];
			$GLOBALS['wpdb'] = $altra; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- la connessione di un'altra richiesta.

			try {
				$durante = conformita_core_prendi_lucchetto( \TrasparenzaPa\Blocco::nome(), 0 );

				if ( $durante ) {
					conformita_core_lascia_lucchetto( \TrasparenzaPa\Blocco::nome() );
				}
			} finally {
				$GLOBALS['wpdb'] = $principale; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- si rimette quella del sito.
			}

			return $valore;
		};
		add_filter( 'update_post_metadata', $spia, 10, 3 );
		$this->deposita( $contenuto, array( 'lingua' => false ), 'spia.pdf' );
		remove_filter( 'update_post_metadata', $spia, 10 );
		$this->assertTrue( $durante, 'Quando l\'esito si scrive, il blocco della sezione è libero.' );
	}

	/**
	 * T-215: il PDF si legge una volta; quelli caricati prima si leggono alla prima apertura del riquadro.
	 */
	public function test_t215_una_lettura(): void {
		$contenuto          = $this->contenuto();
		list( , $allegato ) = $this->deposita( $contenuto, array( 'struttura' => false ) );
		$file               = (string) get_attached_file( $allegato );
		$scansione          = self::pdf(
			array(
				'testo'    => false,
				'immagine' => true,
			)
		);
		$riquadro_prima     = SchedaDocumenti::riquadro( get_post( $contenuto ) );
		$frase_non_taggato  = esc_html( conformita_core_testo_indizio_pdf( 'non_taggato' ) );
		$frase_scansione    = esc_html( conformita_core_testo_indizio_pdf( 'scansione' ) );

		$this->assertStringContainsString( $frase_non_taggato, $riquadro_prima );

		// Il file cambia sul disco: il riquadro mostra l'esito conservato, senza rileggerlo.
		file_put_contents( $file, $scansione ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- prova: il file cambia dopo il deposito.
		$riquadro = SchedaDocumenti::riquadro( get_post( $contenuto ) );
		$this->assertStringContainsString( $frase_non_taggato, $riquadro );
		$this->assertStringNotContainsString( $frase_scansione, $riquadro );

		// Un allegato senza esito, come quelli caricati prima: si legge alla prima apertura, e l'esito resta.
		delete_post_meta( $allegato, IndiziPdf::META );
		$riquadro = SchedaDocumenti::riquadro( get_post( $contenuto ) );
		$this->assertStringContainsString( $frase_scansione, $riquadro );
		$this->assertSame( array( 'scansione' ), get_post_meta( $allegato, IndiziPdf::META, true )['indizi'] );

		// Un esito scritto male si rilegge.
		update_post_meta( $allegato, IndiziPdf::META, array( 'indizi' => 'scansione' ) );
		$this->assertSame( array( 'scansione' ), IndiziPdf::esito( $allegato )['indizi'] );
		update_post_meta(
			$allegato,
			IndiziPdf::META,
			array(
				'motivo' => null,
				'indizi' => array(),
			)
		);
		$this->assertSame( array( 'scansione' ), IndiziPdf::esito( $allegato )['indizi'], 'Senza la chiave controllato.' );
		$this->assertTrue( get_post_meta( $allegato, IndiziPdf::META, true )['controllato'] );
	}

	/**
	 * T-216: il riquadro mostra gli indizi e dice che la pubblicazione resta possibile; pubblicare riesce; la pagina pubblica non li ha.
	 */
	public function test_t216_riquadro_e_pubblicazione(): void {
		$contenuto           = $this->contenuto();
		list( , $scansione ) = $this->deposita(
			$contenuto,
			array(
				'testo'    => false,
				'immagine' => true,
			),
			'scansione.pdf'
		);
		list( , $buono )     = $this->deposita( $contenuto, array(), 'buono.pdf' );

		$riquadro = SchedaDocumenti::riquadro( get_post( $contenuto ) );
		$this->assertSame( 1, substr_count( $riquadro, 'trasparenza-indizi-pdf' ), 'Solo il PDF con indizi.' );
		$this->assertStringContainsString( esc_html( IndiziPdf::chiusura() ), $riquadro );
		$this->assertSame( '', IndiziPdf::html( $buono ) );
		$this->assertStringContainsString( 'trasparenza-indizi-pdf', IndiziPdf::html( $scansione ) );

		// La pubblicazione non e bloccata.
		$this->assertSame(
			$contenuto,
			wp_update_post(
				array(
					'ID'          => $contenuto,
					'post_status' => 'publish',
				)
			)
		);
		$this->assertSame( 'publish', get_post_status( $contenuto ) );
		$this->assertStringContainsString( 'trasparenza-indizi-pdf', SchedaDocumenti::riquadro( get_post( $contenuto ) ) );

		// Gli indizi stanno solo nel riquadro dei documenti, che si mostra a chi modifica: non sulla pagina pubblica.
		$dove = array();

		foreach ( (array) glob( dirname( __DIR__ ) . '/src/*.php' ) as $file ) {
			if ( 'class-indizi-pdf.php' !== basename( $file ) && str_contains( (string) file_get_contents( $file ), 'IndiziPdf::' ) ) {
				$dove[] = basename( $file );
			}
		}

		sort( $dove );
		$this->assertSame( array( 'class-importazione-pagine.php', 'class-scheda-documenti.php' ), $dove );
	}

	/**
	 * T-217: un allegato che non e un PDF non ha indizi; la lettura viene dal componente comune richiesto.
	 */
	public function test_t217_non_pdf_e_interfaccia(): void {
		$contenuto = $this->contenuto();
		$esito     = SchedaDocumenti::deposita( $contenuto, $this->file_temporaneo( 'tabella.csv', "a;b\n1;2\n" ), 'percorso_locale' );

		$this->assertSame( 'salvato', $esito['codice'], $esito['messaggio'] );
		$this->assertSame( 'Allegato aggiunto: tabella.csv.', $esito['messaggio'] );
		$this->assertNull( IndiziPdf::esito( (int) $esito['allegato'] ) );
		$this->assertSame( '', get_post_meta( (int) $esito['allegato'], IndiziPdf::META, true ) );
		$this->assertSame( '', IndiziPdf::html( (int) $esito['allegato'] ) );

		$this->assertTrue( version_compare( \TrasparenzaPa\CORE_API_RICHIESTA, '1.20.0', '>=' ), 'La lettura dei PDF c\'è dalla 1.20.0 del componente comune.' );
		$this->assertTrue( function_exists( 'conformita_core_indizi_pdf' ) );
	}
}
