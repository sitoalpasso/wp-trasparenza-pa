<?php
/**
 * Prove dello scarico in CSV e delle condizioni di riutilizzo.
 *
 * Righe di collaudo T-197 e T-198.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa\Tests;

use DateTimeImmutable;
use TrasparenzaPa\Avvio;
use TrasparenzaPa\Blocco;
use TrasparenzaPa\DatiPubblici;
use TrasparenzaPa\FilePubblici;
use TrasparenzaPa\Installazione;
use TrasparenzaPa\ModelliCsv;
use TrasparenzaPa\PaginaPubblica;
use TrasparenzaPa\Riutilizzo;
use TrasparenzaPa\RuoliRedazione;
use TrasparenzaPa\SchedaVoce;
use TrasparenzaPa\SchermataRiutilizzo;
use TrasparenzaPa\StatoDato;
use TrasparenzaPa\TipoContenuto;
use TrasparenzaPa\TipoVoce;
use WP_UnitTestCase;

use const TrasparenzaPa\FILE_ALBERATURA;
use const TrasparenzaPa\OPZIONE_VERSIONE;
use const TrasparenzaPa\SEZIONE;
use const TrasparenzaPa\TIPO_VOCE;

/**
 * Il CSV esce alle condizioni del JSON; la condizione di riutilizzo la sceglie l'ente.
 */
class ScaricoCsvTest extends WP_UnitTestCase {

	use AmbienteTrasparenza;

	/**
	 * Cambi fatti ai dati nella prova.
	 *
	 * @var int
	 */
	private $giri = 0;

	/**
	 * Responsabile della validazione.
	 *
	 * @var int
	 */
	private $validatore;

	/**
	 * Sezione e tipi registrati, albero vero, validatore corrente.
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
		SchedaVoce::azzera();
		ModelliCsv::azzera();
		PaginaPubblica::fissa_file( FILE_ALBERATURA );
		PaginaPubblica::da_init();

		update_option( 'timezone_string', 'Europe/Rome' );
		update_option( 'date_format', 'Y-m-d' );

		$this->validatore = self::factory()->user->create( array( 'role' => RuoliRedazione::VALIDATORE ) );

		wp_set_current_user( $this->validatore );
	}

	/**
	 * Niente lasciato in giro.
	 */
	public function tear_down(): void {
		global $wpdb;

		remove_all_filters( 'query' );
		$wpdb->suppress_errors( false );
		$_POST = array();
		Blocco::rilascia();
		SchedaVoce::azzera();
		ModelliCsv::azzera();
		\Conformita_Core_Scadenza::azzera_orologio();
		PaginaPubblica::fissa_file( __DIR__ . '/dati/albero-finto.json' );
		PaginaPubblica::da_init();
		delete_option( Riutilizzo::OPZIONE );

		parent::tear_down();
	}

	/**
	 * Un esempio ufficiale nei valori che il modulo invia.
	 *
	 * @param string $nome Prefisso del file.
	 * @return array<string, mixed>
	 */
	private static function inviato( string $nome ): array {
		$testo = (string) file_get_contents( __DIR__ . '/dati/esempi-anac/' . $nome . '-YYYYMMDD-YYYYMMDD.v1.0.json' );
		$dato  = json_decode( str_starts_with( $testo, "\xEF\xBB\xBF" ) ? substr( $testo, 3 ) : $testo, true );

		unset( $dato['$schema'] );

		$testuale = static function ( $valore ) use ( &$testuale ) {
			return is_array( $valore ) ? array_map( $testuale, $valore ) : (string) $valore;
		};

		return $testuale( $dato );
	}

	/**
	 * Un invio del riquadro dei dati.
	 *
	 * @param int                  $voce  Voce.
	 * @param array<string, mixed> $campi Campi.
	 */
	private function invia( int $voce, array $campi ): void {
		$campi[ SchedaVoce::CAMPO_NONCE ] = wp_create_nonce( SchedaVoce::azione_nonce( $voce ) );
		$_POST                            = wp_slash( $campi );

		wp_update_post(
			array(
				'ID'         => $voce,
				'post_title' => get_the_title( $voce ),
			)
		);

		$_POST = array();
	}

	/**
	 * Porta la voce in uno stato, come il riquadro.
	 *
	 * @param int    $voce  Voce.
	 * @param string $stato Stato.
	 */
	private function porta( int $voce, string $stato ): void {
		$attuale = StatoDato::stato( $voce );
		$esito   = StatoDato::applica(
			$voce,
			array(
				StatoDato::CAMPO_NONCE           => wp_create_nonce( StatoDato::azione_nonce( $voce ) ),
				StatoDato::CAMPO                 => $stato,
				StatoDato::CAMPO_MOTIVO          => '',
				StatoDato::CAMPO_PARTENZA        => $attuale['firma'],
				StatoDato::CAMPO_MOSTRATO        => $attuale['stato'],
				StatoDato::CAMPO_MOTIVO_MOSTRATO => $attuale['motivo'],
			)
		);

		$this->assertSame( 'salvato', $esito['codice'], $esito['messaggio'] );
	}

	/**
	 * Una voce con l'esempio ufficiale di un obbligo, salvata dal modulo.
	 *
	 * @param string $obbligo  Obbligo.
	 * @param string $esempio  Esempio ufficiale.
	 * @param bool   $pubblica Se validarla e pubblicarla.
	 * @return int
	 */
	private function voce( string $obbligo, string $esempio, bool $pubblica = true ): int {
		$voce = (int) self::factory()->post->create(
			array(
				'post_type'   => TIPO_VOCE,
				'post_status' => 'draft',
				'post_title'  => 'Voce ' . $esempio,
			)
		);

		$this->invia( $voce, array( SchedaVoce::CAMPO_OBBLIGO => $obbligo ) );
		$this->invia(
			$voce,
			array(
				SchedaVoce::CAMPO_DATO   => self::con_date_nuove( self::inviato( $esempio ), $voce ),
				SchedaVoce::CAMPO_INTERO => '1',
			)
		);
		$this->assertTrue( SchedaVoce::esito( $voce )['conforme'], $esempio );

		if ( $pubblica ) {
			$this->porta( $voce, StatoDato::VALIDATO );
			$this->assertTrue( conformita_core_imposta_fine_pubblicazione( $voce, '2099-12-31' ) );
			wp_publish_post( $voce );
		}

		return $voce;
	}

	/**
	 * Sostituisce il dato salvato con uno scritto a mano, conforme per il controllo, e lo rivalida.
	 *
	 * @param int      $voce   Voce.
	 * @param callable $cambia Riceve il dato in array e lo restituisce.
	 */
	private function cambia_dato( int $voce, callable $cambia ): void {
		$dato  = self::con_date_nuove( $cambia( json_decode( (string) get_post_meta( $voce, SchedaVoce::META_DATO, true ), true ) ), $voce, ++$this->giri );
		$testo = (string) wp_json_encode( $dato, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		update_post_meta( $voce, SchedaVoce::META_DATO, wp_slash( $testo ) );
		update_post_meta(
			$voce,
			SchedaVoce::META_ESITO,
			array(
				'impronta'  => SchedaVoce::impronta( $testo ),
				'conforme'  => true,
				'messaggio' => '',
				'difetti'   => array(),
			)
		);
		$this->porta( $voce, StatoDato::VALIDATO );
	}

	/**
	 * La pagina pubblica di una voce dell'albero vero.
	 *
	 * @param string $nodo Voce dell'albero.
	 * @return string
	 */
	private static function pagina( string $nodo ): string {
		return PaginaPubblica::disegna( PaginaPubblica::albero(), $nodo, 'https://example.org/trasparenza/' );
	}

	/**
	 * Un salvataggio della schermata del riutilizzo.
	 *
	 * @param string $scelta   Scelta inviata.
	 * @param string $partenza Scelta mostrata all'apertura.
	 * @return array{codice: string, messaggio: string}
	 */
	private static function salva( string $scelta, string $partenza ): array {
		return SchermataRiutilizzo::salva(
			array(
				'_wpnonce'                          => wp_create_nonce( SchermataRiutilizzo::AZIONE ),
				SchermataRiutilizzo::CAMPO          => $scelta,
				SchermataRiutilizzo::CAMPO_PARTENZA => $partenza,
			)
		);
	}

	/**
	 * T-197: il CSV di una voce visibile, con le intestazioni del JSON e il nome con modello e numero.
	 */
	public function test_t197_scarico(): void {
		$voce     = $this->voce( 'art_31', 'art.31-cc' );
		$consegna = DatiPubblici::consegna_csv( $voce, 'art.31-cc' );

		$this->assertNotNull( $consegna );
		$this->assertMatchesRegularExpression( '/\Aart\.31-20200101-[0-9]{8}\.csv\z/', $consegna['nome'], 'Il nome della Guida: per l\'art. 31 senza il codice del modello.' );
		$this->assertSame(
			"\xEF\xBB\xBFDATA_PUBBLICAZIONE;OGGETTO;DOCUMENTO\r\n10/04/2026;Organizzazione;http://www.example.org/trasparenza/cdc/RilieviOrg.pdf\r\n10/05/2026;Entrambe;http://www.example.org/trasparenza/cdc/RilieviGen.pdf\r\n",
			$consegna['corpo']
		);
		$this->assertSame( $consegna, DatiPubblici::risposta( (string) $voce, 'art.31-cc' ) );
		$this->assertNotNull( DatiPubblici::risposta( (string) $voce ), 'Senza modello resta il JSON.' );
		$this->assertStringEndsWith( '.json', DatiPubblici::risposta( (string) $voce, '' )['nome'] );

		$intestazioni = DatiPubblici::intestazioni( $consegna['nome'], $consegna['tipo'] );

		$this->assertSame( 'text/csv; charset=UTF-8', $intestazioni['Content-Type'] );
		$this->assertSame( 'nosniff', $intestazioni['X-Content-Type-Options'] );
		$this->assertSame( 'no-store', $intestazioni['Cache-Control'] );
		$this->assertSame( 'attachment; filename="' . $consegna['nome'] . '"', $intestazioni['Content-Disposition'] );
		$this->assertArrayNotHasKey( 'X-Robots-Tag', $intestazioni );

		// Nella pagina, accanto al JSON, il CSV del solo modello che ha righe.
		$pagina = self::pagina( 'corte_dei_conti' );

		$file = (array) FilePubblici::di_adesso( DatiPubblici::esame( $voce ) );

		$this->assertStringContainsString( '<a href="' . esc_url( (string) FilePubblici::indirizzo( $file, 'art.31-cc', 'corte_dei_conti' ) ) . '">' . esc_html( 'Scarica in tabella (CSV, modello ANAC): Rilievi della Corte dei conti' ) . '</a>', $pagina );
		$this->assertStringContainsString( 'trasparenza_file=corte_dei_conti&#038;trasparenza_nome=art.31-20200101-', $pagina, 'Sotto la voce della Corte dei conti.' );
		$this->assertStringNotContainsString( 'trasparenza_file=nuclei_di_valutazione', $pagina, 'Nessun CSV del modello senza righe.' );
		$this->assertSame( array( 'art.31-cc' => 'Rilievi della Corte dei conti' ), DatiPubblici::tabelle( DatiPubblici::esame( $voce ) ) );
	}

	/**
	 * T-197: i pagamenti dell'art. 4-bis, con anno e trimestre numeri e importi all'italiana.
	 */
	public function test_t197_pagamenti(): void {
		$voce     = $this->voce( 'art_4_bis', 'art.4-bis' );
		$consegna = DatiPubblici::consegna_csv( $voce, 'art.4-bis' );

		$this->assertNotNull( $consegna );
		$this->assertStringContainsString( "\r\n2026;4;uscite correnti;Contributi in conto esercizio;1.255,75;Persona fisica\r\n", $consegna['corpo'] );
		$this->assertStringContainsString( 'Pagamenti', self::pagina( 'dati_sui_pagamenti' ) );
	}

	/**
	 * T-197: fuori dalle condizioni del JSON, o per un modello che non si offre, "non trovato".
	 */
	public function test_t197_fuori_condizioni_non_trovato(): void {
		$bozza = $this->voce( 'art_31', 'art.31-cc', false );
		$voce  = $this->voce( 'art_31', 'art.31-cc' );

		$this->assertNull( DatiPubblici::consegna_csv( $bozza, 'art.31-cc' ), 'In bozza.' );
		$this->assertNull( DatiPubblici::consegna_csv( 999999, 'art.31-cc' ), 'Inesistente.' );
		$this->assertNull( DatiPubblici::consegna_csv( $voce, 'art.31-oiv' ), 'Modello senza righe.' );
		$this->assertNull( DatiPubblici::consegna_csv( $voce, 'art.4-bis' ), 'Modello di un altro obbligo.' );
		$this->assertNull( DatiPubblici::consegna_csv( $voce, 'inventato' ) );

		foreach ( array( array( 'art.31-cc' ), 5, '../art.31-cc' ) as $strano ) {
			$this->assertNull( DatiPubblici::risposta( (string) $voce, $strano ), wp_json_encode( $strano ) );
		}

		\Conformita_Core_Scadenza::fissa_orologio( new DateTimeImmutable( '2100-01-01 00:00:00', wp_timezone() ) );
		$this->assertNull( DatiPubblici::consegna_csv( $voce, 'art.31-cc' ), 'Scaduta.' );
		\Conformita_Core_Scadenza::azzera_orologio();

		// Il dato cambiato torna in bozza: il CSV esce subito, nessuna copia resta.
		$this->invia(
			$voce,
			array(
				SchedaVoce::CAMPO_DATO   => self::inviato( 'art.31-or' ),
				SchedaVoce::CAMPO_INTERO => '1',
			)
		);
		$this->assertNull( DatiPubblici::consegna_csv( $voce, 'art.31-cc' ) );

		foreach ( array( array( $bozza, 'art.31-cc' ), array( $voce, 'art.31-oiv' ) ) as list( $chiesta, $modello ) ) {
			$this->go_to( DatiPubblici::indirizzo( $chiesta, $modello ) );
			DatiPubblici::da_template_redirect();

			$this->assertTrue( is_404(), $modello );
		}
	}

	/**
	 * T-197: separatori, virgolette, a capo, accenti e celle che sembrano formule.
	 */
	public function test_t197_valori_scomodi(): void {
		$voce = $this->voce( 'art_31', 'art.31-cc' );

		$this->cambia_dato(
			$voce,
			static function ( array $dato ): array {
				$dato['attiOrganiDiControllo']['rilieviCorteDeiConti'][0]['documento'] = "http://example.org/a;b \"c\"\nperché";
				$dato['attiOrganiDiControllo']['rilieviCorteDeiConti'][1]['oggetto']   = '=1+1';
				$dato['attiOrganiDiControllo']['rilieviCorteDeiConti'][]               = array(
					'dataPubblicazione' => '01/06/2026',
					'oggetto'           => '@A1',
					'documento'         => '+1',
				);

				return $dato;
			}
		);

		$corpo = (string) DatiPubblici::consegna_csv( $voce, 'art.31-cc' )['corpo'];

		$this->assertStringContainsString( "10/04/2026;Organizzazione;\"http://example.org/a;b \"\"c\"\"\nperché\"\r\n", $corpo );
		$this->assertStringContainsString( "10/05/2026;'=1+1;", $corpo );
		$this->assertStringContainsString( "01/06/2026;'@A1;'+1\r\n", $corpo );
	}

	/**
	 * T-197: un valore fuori forma spegne quel CSV per quella voce, e chi amministra vede il motivo.
	 */
	public function test_t197_valore_fuori_forma(): void {
		$voce = $this->voce( 'art_4_bis', 'art.4-bis' );

		$this->cambia_dato(
			$voce,
			static function ( array $dato ): array {
				$dato['datiSuiPagamenti'][1]['importo'] = '355.55';

				return $dato;
			}
		);

		$this->assertSame( 'visibile', DatiPubblici::esame( $voce )['codice'], 'Il dato resta visibile.' );
		$this->assertNull( DatiPubblici::consegna_csv( $voce, 'art.4-bis' ) );
		$this->assertNotNull( DatiPubblici::consegna( $voce ), 'Il JSON resta.' );
		$this->assertStringNotContainsString( 'Scarica in tabella', self::pagina( 'dati_sui_pagamenti' ) );

		ob_start();
		DatiPubblici::cella( DatiPubblici::COLONNA, $voce );
		$cella = (string) ob_get_clean();

		$this->assertStringContainsString( 'Visibile', $cella );
		$this->assertStringContainsString( 'IMPORTO', $cella );
	}

	/**
	 * T-197: una corrispondenza difettosa spegne solo il suo CSV.
	 */
	public function test_t197_corrispondenza_difettosa(): void {
		$cartella = get_temp_dir() . 'trasparenza-csv-' . wp_generate_password( 8, false );

		mkdir( $cartella );

		foreach ( (array) glob( dirname( \TrasparenzaPa\FILE_CORRISPONDENZE_CSV ) . '/*' ) as $file ) {
			copy( (string) $file, $cartella . '/' . basename( (string) $file ) );
		}

		file_put_contents( $cartella . '/art.31-cc-YYYYMMDD-YYYYMMDD.v1.0.csv', "ALTRO\n" );
		ModelliCsv::fissa_file( $cartella . '/corrispondenze.json' );

		$cc = $this->voce( 'art_31', 'art.31-cc' );
		$or = $this->voce( 'art_31', 'art.31-or' );

		$this->assertNull( DatiPubblici::consegna_csv( $cc, 'art.31-cc' ) );
		$this->assertNotNull( DatiPubblici::consegna_csv( $or, 'art.31-or' ) );
		$this->assertNotNull( DatiPubblici::consegna( $cc ), 'Il JSON resta.' );

		array_map( 'unlink', (array) glob( $cartella . '/*' ) );
		rmdir( $cartella );
	}

	/**
	 * T-197: un modello spento o un file illeggibile si dicono in bacheca a chi puo attivare i plugin.
	 */
	public function test_t197_avviso_in_bacheca(): void {
		$avvisi = static function (): string {
			ob_start();
			ModelliCsv::mostra_avvisi();
			return (string) ob_get_clean();
		};

		$amministratore = self::factory()->user->create( array( 'role' => 'administrator' ) );

		wp_set_current_user( $amministratore );
		$this->assertSame( '', $avvisi(), 'Con il file distribuito nessun avviso.' );

		$cartella = get_temp_dir() . 'trasparenza-csv-' . wp_generate_password( 8, false );

		mkdir( $cartella );

		foreach ( (array) glob( dirname( \TrasparenzaPa\FILE_CORRISPONDENZE_CSV ) . '/*' ) as $file ) {
			copy( (string) $file, $cartella . '/' . basename( (string) $file ) );
		}

		file_put_contents( $cartella . '/art.31-cc-YYYYMMDD-YYYYMMDD.v1.0.csv', "ALTRO\n" );
		ModelliCsv::fissa_file( $cartella . '/corrispondenze.json' );

		$testo = $avvisi();

		$this->assertSame( 1, substr_count( $testo, 'trasparenza-csv-spento' ) );
		$this->assertStringContainsString( 'art.31-cc', $testo );
		$this->assertStringContainsString( 'non ha il contenuto dichiarato', $testo );

		wp_set_current_user( $this->validatore );
		$this->assertSame( '', $avvisi(), 'Chi valida non lo vede.' );

		wp_set_current_user( $amministratore );
		ModelliCsv::fissa_file( $cartella . '/manca.json' );
		$this->assertStringContainsString( 'non esiste o non è leggibile', $avvisi() );

		array_map( 'unlink', (array) glob( $cartella . '/*' ) );
		rmdir( $cartella );
	}

	/**
	 * T-198: la riga delle condizioni vicino agli scarichi e nella pagina iniziale, con la formula dell'art. 7 senza scelta.
	 */
	public function test_t198_riga_delle_condizioni(): void {
		$this->voce( 'art_31', 'art.31-cc' );

		$formula = esc_html( 'I dati di questa sezione sono riutilizzabili ai sensi dell\'art. 7 del d.lgs. 33/2013, senza ulteriori restrizioni diverse dall\'obbligo di citare la fonte e di rispettarne l\'integrità.' );
		$voce    = self::pagina( 'corte_dei_conti' );
		$radice  = self::pagina( PaginaPubblica::albero()->radice() );

		$this->assertSame( Riutilizzo::ART_7, Riutilizzo::scelta() );
		$this->assertStringContainsString( $formula, $voce );
		$this->assertStringContainsString( $formula, $radice );
		$this->assertSame( 1, substr_count( $radice, 'trasparenza-pa-riutilizzo' ) );
		$this->assertStringContainsString( 'apostrofo davanti', $voce, 'L\'apostrofo nei CSV e dichiarato.' );
		$this->assertLessThan( strpos( $voce, 'trasparenza-pa-riutilizzo' ), strpos( $voce, 'Scarica in tabella' ), 'Vicino agli scarichi, dopo.' );
		$this->assertStringNotContainsString( 'trasparenza-pa-riutilizzo', self::pagina( 'bandi_di_concorso' ), 'Non nelle voci senza scarichi.' );

		// Un valore conservato fuori elenco non vale.
		update_option( Riutilizzo::OPZIONE, 'licenza inventata' );
		$this->assertSame( Riutilizzo::ART_7, Riutilizzo::scelta() );
	}

	/**
	 * T-198: la scelta dell'ente, con il registro, il permesso e il nonce.
	 */
	public function test_t198_scelta_dell_ente(): void {
		$amministratore = self::factory()->user->create( array( 'role' => 'administrator' ) );

		// Il validatore non sceglie.
		$this->assertSame( 'permesso', self::salva( Riutilizzo::CC_BY, Riutilizzo::ART_7 )['codice'] );

		wp_set_current_user( $amministratore );

		$nonce = SchermataRiutilizzo::salva(
			array(
				'_wpnonce'                          => 'sbagliato',
				SchermataRiutilizzo::CAMPO          => Riutilizzo::CC_BY,
				SchermataRiutilizzo::CAMPO_PARTENZA => Riutilizzo::ART_7,
			)
		);

		$this->assertSame( 'nonce', $nonce['codice'] );
		$this->assertSame( 'dati', self::salva( 'cc_by_sa', Riutilizzo::ART_7 )['codice'], 'Fuori elenco.' );
		$this->assertSame( Riutilizzo::ART_7, Riutilizzo::scelta() );

		$this->assertSame( 'salvato', self::salva( Riutilizzo::CC_BY, Riutilizzo::ART_7 )['codice'] );
		$this->assertSame( Riutilizzo::CC_BY, Riutilizzo::scelta() );

		$pagina = self::pagina( PaginaPubblica::albero()->radice() );

		$this->assertStringContainsString( 'Creative Commons Attribuzione 4.0 Internazionale (CC BY 4.0)', $pagina );
		$this->assertStringContainsString( 'href="https://creativecommons.org/licenses/by/4.0/deed.it" rel="license"', $pagina );

		// Un modulo aperto prima del cambio non lo riporta indietro.
		$this->assertSame( 'conflitto', self::salva( Riutilizzo::CC0, Riutilizzo::ART_7 )['codice'] );
		$this->assertSame( 'salvato', self::salva( Riutilizzo::CC0, Riutilizzo::CC_BY )['codice'] );
		$this->assertStringContainsString( 'CC0 1.0 Universale', self::pagina( PaginaPubblica::albero()->radice() ) );
		$this->assertStringContainsString( 'publicdomain/zero/1.0/deed.it', self::pagina( PaginaPubblica::albero()->radice() ) );

		$righe = conformita_core_voci_registro(
			array(
				'sezione' => SEZIONE,
				'azione'  => SchermataRiutilizzo::AZIONE_REGISTRO,
			)
		);

		$this->assertSame(
			array(
				array(
					'prima' => Riutilizzo::ART_7,
					'dopo'  => Riutilizzo::CC_BY,
				),
				array(
					'prima' => Riutilizzo::CC_BY,
					'dopo'  => Riutilizzo::CC0,
				),
			),
			array_column( $righe, 'dettagli' )
		);
		$this->assertSame( array( $amministratore, $amministratore ), array_map( 'intval', array_column( $righe, 'utente' ) ) );
	}

	/**
	 * T-198: senza la traccia nel registro la scelta non cambia.
	 */
	public function test_t198_registro_che_rifiuta(): void {
		global $wpdb;

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$tabella = $wpdb->prefix . 'conformita_core_registro';

		$wpdb->suppress_errors( true );
		add_filter(
			'query',
			static function ( $sql ) use ( $tabella ) {
				$sql = (string) $sql;

				return 0 === strpos( ltrim( $sql ), 'INSERT' ) && str_contains( $sql, $tabella ) ? str_replace( $tabella, $tabella . '_inesistente', $sql ) : $sql;
			}
		);

		$this->assertSame( 'registro', self::salva( Riutilizzo::CC0, Riutilizzo::ART_7 )['codice'] );
		$this->assertSame( Riutilizzo::ART_7, Riutilizzo::scelta() );
	}
}
