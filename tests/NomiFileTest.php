<?php
/**
 * Prove dei nomi dei file con le date, degli indirizzi e delle versioni precedenti.
 *
 * Righe di collaudo T-199..T-201.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa\Tests;

use DateTimeImmutable;
use TrasparenzaPa\Avvio;
use TrasparenzaPa\Blocco;
use TrasparenzaPa\Copie;
use TrasparenzaPa\DatiPubblici;
use TrasparenzaPa\FilePubblici;
use TrasparenzaPa\IndirizziFile;
use TrasparenzaPa\Installazione;
use TrasparenzaPa\ModelliCsv;
use TrasparenzaPa\NomiFile;
use TrasparenzaPa\PaginaPubblica;
use TrasparenzaPa\RuoliRedazione;
use TrasparenzaPa\SchedaVoce;
use TrasparenzaPa\SchermataRitiro;
use TrasparenzaPa\StatoDato;
use TrasparenzaPa\TipoContenuto;
use TrasparenzaPa\TipoVoce;
use TrasparenzaPa\VecchiIndirizzi;
use WP_UnitTestCase;

use const TrasparenzaPa\FILE_ALBERATURA;
use const TrasparenzaPa\OPZIONE_VERSIONE;
use const TrasparenzaPa\SEZIONE;
use const TrasparenzaPa\TIPO_VOCE;

/**
 * Il nome porta le date del dato, l'ultima versione ha un nome fisso, le versioni validate restano.
 */
class NomiFileTest extends WP_UnitTestCase {

	use AmbienteTrasparenza;

	/**
	 * Responsabile della validazione.
	 *
	 * @var int
	 */
	private $validatore;

	/**
	 * Sezione e tipi registrati, albero vero, validatore corrente, indirizzi semplici.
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
		NomiFile::azzera();
		PaginaPubblica::fissa_file( FILE_ALBERATURA );
		PaginaPubblica::da_init();
		$this->set_permalink_structure( '' );
		IndirizziFile::calcola();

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
		NomiFile::azzera();
		\Conformita_Core_Scadenza::azzera_orologio();
		$this->set_permalink_structure( '' );
		delete_option( VecchiIndirizzi::OPZIONE_SEZIONE );
		delete_option( IndirizziFile::OPZIONE );
		PaginaPubblica::fissa_file( __DIR__ . '/dati/albero-finto.json' );
		PaginaPubblica::da_init();
		IndirizziFile::calcola();

		parent::tear_down();
	}

	/**
	 * Un esempio ufficiale nei valori che il modulo invia, con le due date scelte.
	 *
	 * @param string $nome   Prefisso del file dell'esempio.
	 * @param string $prima  Data di prima pubblicazione, GG/MM/AAAA.
	 * @param string $ultima Data di ultima modifica, GG/MM/AAAA.
	 * @return array<string, mixed>
	 */
	private static function inviato( string $nome, string $prima, string $ultima ): array {
		$testo = (string) file_get_contents( __DIR__ . '/dati/esempi-anac/' . $nome . '-YYYYMMDD-YYYYMMDD.v1.0.json' );
		$dato  = json_decode( str_starts_with( $testo, "\xEF\xBB\xBF" ) ? substr( $testo, 3 ) : $testo, true );

		unset( $dato['$schema'] );

		$testuale = static function ( $valore ) use ( &$testuale ) {
			return is_array( $valore ) ? array_map( $testuale, $valore ) : (string) $valore;
		};

		$dato = $testuale( $dato );

		$dato['intestazione']['dataPrimaPubblicazione'] = $prima;
		$dato['intestazione']['dataUltimaModifica']     = $ultima;

		return $dato;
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
	 * Salva un dato dal modulo e controlla che sia conforme.
	 *
	 * @param int                  $voce Voce.
	 * @param array<string, mixed> $dato Valori.
	 */
	private function salva( int $voce, array $dato ): void {
		$this->invia(
			$voce,
			array(
				SchedaVoce::CAMPO_DATO   => $dato,
				SchedaVoce::CAMPO_INTERO => '1',
			)
		);
		$this->assertTrue( SchedaVoce::esito( $voce )['conforme'] );
	}

	/**
	 * Scrive un dato a mano, con un controllo conforme: per date che lo schema rifiuterebbe.
	 *
	 * @param int                  $voce Voce.
	 * @param array<string, mixed> $dato Dato.
	 */
	private function scrivi_a_mano( int $voce, array $dato ): void {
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
	}

	/**
	 * Un passaggio di stato come lo manda il riquadro.
	 *
	 * @param int    $voce   Voce.
	 * @param string $stato  Stato.
	 * @param string $motivo Motivo.
	 * @return array{codice: string, messaggio: string}
	 */
	private function passa( int $voce, string $stato, string $motivo = '' ): array {
		$attuale = StatoDato::stato( $voce );

		return StatoDato::applica(
			$voce,
			array(
				StatoDato::CAMPO_NONCE           => wp_create_nonce( StatoDato::azione_nonce( $voce ) ),
				StatoDato::CAMPO                 => $stato,
				StatoDato::CAMPO_MOTIVO          => $motivo,
				StatoDato::CAMPO_PARTENZA        => $attuale['firma'],
				StatoDato::CAMPO_MOSTRATO        => $attuale['stato'],
				StatoDato::CAMPO_MOTIVO_MOSTRATO => $attuale['motivo'],
			)
		);
	}

	/**
	 * Valida e controlla che sia andata.
	 *
	 * @param int $voce Voce.
	 * @return string Messaggio.
	 */
	private function valida( int $voce ): string {
		$esito = $this->passa( $voce, StatoDato::VALIDATO );

		$this->assertSame( 'salvato', $esito['codice'], $esito['messaggio'] );

		return $esito['messaggio'];
	}

	/**
	 * Una voce con un esempio ufficiale e le date scelte, validata e pubblicata.
	 *
	 * @param string $obbligo Obbligo.
	 * @param string $esempio Esempio ufficiale.
	 * @param string $prima   Data di prima pubblicazione.
	 * @param string $ultima  Data di ultima modifica.
	 * @param bool   $valida  Se validarla e pubblicarla.
	 * @return int
	 */
	private function voce( string $obbligo, string $esempio, string $prima, string $ultima, bool $valida = true ): int {
		$voce = (int) self::factory()->post->create(
			array(
				'post_type'   => TIPO_VOCE,
				'post_status' => 'draft',
				'post_title'  => 'Voce ' . $esempio . ' ' . $ultima,
			)
		);

		$this->invia( $voce, array( SchedaVoce::CAMPO_OBBLIGO => $obbligo ) );
		$this->salva( $voce, self::inviato( $esempio, $prima, $ultima ) );

		if ( $valida ) {
			$this->valida( $voce );
			$this->assertTrue( conformita_core_imposta_fine_pubblicazione( $voce, '2099-12-31' ) );
			wp_publish_post( $voce );
		}

		return $voce;
	}

	/**
	 * Le righe delle copie di una voce, lette dalla tabella.
	 *
	 * @param int $voce Voce.
	 * @return array<int, array<string, mixed>>
	 */
	private static function copie( int $voce ): array {
		$copie = Copie::della_voce( $voce );

		return is_array( $copie ) ? $copie : array();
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
	 * Una data GG/MM/AAAA di qualche giorno fa.
	 *
	 * @param int $giorni Giorni indietro.
	 * @return string
	 */
	private static function fa( int $giorni ): string {
		return (string) wp_date( 'd/m/Y', time() - DAY_IN_SECONDS * $giorni );
	}

	/**
	 * La pagina della sezione, con gli indirizzi belli e le regole scritte.
	 *
	 * @param string $slug Nome della pagina nell'indirizzo.
	 * @return int
	 */
	private function sezione_con_indirizzi_belli( string $slug = 'amministrazione-trasparente' ): int {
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
		self::riscrivi();

		return $pagina;
	}

	/**
	 * Ricalcola le regole come una richiesta nuova e le scrive se sono cambiate.
	 */
	private static function riscrivi(): void {
		IndirizziFile::da_init();
		IndirizziFile::da_wp_loaded();
	}

	/**
	 * T-199: il nome di ogni file porta l'obbligo, per l'art. 13 in CSV il modello, e le due date del dato.
	 */
	public function test_t199_nomi_con_le_date(): void {
		$art31 = $this->voce( 'art_31', 'art.31-cc', '15/03/2026', '20/04/2026' );
		$art13 = $this->voce( 'art_13', 'art.13-pa', '01/02/2026', '03/02/2026' );
		$art4  = $this->voce( 'art_4_bis', 'art.4-bis', '10/01/2026', '11/01/2026' );

		$this->assertSame( 'art.31-20260315-20260420.json', DatiPubblici::consegna( $art31 )['nome'] );
		$this->assertSame( 'art.31-20260315-20260420.csv', DatiPubblici::consegna_csv( $art31, 'art.31-cc' )['nome'], 'Per l\'art. 31 il CSV ha solo l\'articolo.' );
		$this->assertSame( 'art.13-20260201-20260203.json', DatiPubblici::consegna( $art13 )['nome'] );
		$this->assertSame( 'art.13-org-20260201-20260203.csv', DatiPubblici::consegna_csv( $art13, 'art.13-org' )['nome'], 'Per l\'art. 13 il CSV ha il codice del modello.' );
		$this->assertSame( 'art.4-bis-20260110-20260111.json', DatiPubblici::consegna( $art4 )['nome'] );
		$this->assertSame( 'art.4-bis-20260110-20260111.csv', DatiPubblici::consegna_csv( $art4, 'art.4-bis' )['nome'] );

		// Lo stesso file, dal suo nome, sotto la voce dell'albero della Guida.
		$this->assertSame( DatiPubblici::consegna( $art31 )['corpo'], FilePubblici::consegna( 'corte_dei_conti', 'art.31-20260315-20260420.json' )['corpo'] );
		$this->assertSame( DatiPubblici::consegna_csv( $art31, 'art.31-cc' ), FilePubblici::consegna( 'corte_dei_conti', 'art.31-20260315-20260420.csv' ) );
		$this->assertSame( DatiPubblici::consegna_csv( $art13, 'art.13-org' ), FilePubblici::consegna( 'articolazione_uffici', 'art.13-org-20260201-20260203.csv' ) );
		$this->assertSame( DatiPubblici::consegna_csv( $art4, 'art.4-bis' ), FilePubblici::consegna( 'dati_sui_pagamenti', 'art.4-bis-20260110-20260111.csv' ) );
		$this->assertSame( 'application/json', FilePubblici::consegna( 'articolazione_uffici', 'art.13-20260201-20260203.json' )['tipo'] );

		// La colonna dell'elenco dice il nome.
		ob_start();
		DatiPubblici::cella( DatiPubblici::COLONNA, $art31 );
		$this->assertStringContainsString( 'File: art.31-20260315-20260420.json', (string) ob_get_clean() );
	}

	/**
	 * T-199: date fuori forma, ultima prima della prima o nel futuro: si valida, il nome prende la data di oggi e lo si dice.
	 */
	public function test_t199_date_fuori_regola(): void {
		$oggi  = wp_date( 'Ymd' );
		$casi  = array(
			'fuori forma'      => array( '2026-03-15', '20/04/2026' ),
			'giorno inventato' => array( '31/02/2026', '20/04/2026' ),
			'ultima prima'     => array( '20/04/2026', '15/03/2026' ),
			'nel futuro'       => array( '15/03/2026', wp_date( 'd/m/Y', time() + 3 * DAY_IN_SECONDS ) ),
		);
		$fatti = 0;

		foreach ( $casi as $caso => list( $prima, $ultima ) ) {
			$voce = $this->voce( 'art_31', 'art.31-cc', '15/03/2026', '20/04/2026', false );

			// Ogni caso in un obbligo pulito: due nomi di oggi sarebbero uguali.
			foreach ( Copie::dell_obbligo( 'art_31' ) as $copia ) {
				Copie::togli( $copia['id'] );
			}

			$dato = json_decode( (string) get_post_meta( $voce, SchedaVoce::META_DATO, true ), true );

			$dato['intestazione']['dataPrimaPubblicazione'] = $prima;
			$dato['intestazione']['dataUltimaModifica']     = $ultima;
			$this->scrivi_a_mano( $voce, $dato );

			$messaggio = $this->valida( $voce );
			$this->assertStringContainsString( 'Il file prende il nome con la data di oggi', $messaggio, $caso );
			$this->assertTrue( conformita_core_imposta_fine_pubblicazione( $voce, '2099-12-31' ) );
			wp_publish_post( $voce );

			$this->assertSame( 'art.31-' . $oggi . '-' . $oggi . '.json', DatiPubblici::consegna( $voce )['nome'], $caso );

			ob_start();
			DatiPubblici::cella( DatiPubblici::COLONNA, $voce );
			$this->assertStringContainsString( 'Nome del file con la data della validazione', (string) ob_get_clean(), $caso );

			wp_update_post(
				array(
					'ID'          => $voce,
					'post_status' => 'draft',
				)
			);
			++$fatti;
		}

		$this->assertSame( 4, $fatti );
	}

	/**
	 * T-199: due file con lo stesso nome non si ammettono; lo stesso dato validato di nuovo si.
	 */
	public function test_t199_nomi_uguali(): void {
		$prima = $this->voce( 'art_31', 'art.31-cc', '15/03/2026', '20/04/2026' );
		$altra = $this->voce( 'art_31', 'art.31-or', '15/03/2026', '20/04/2026', false );
		$esito = $this->passa( $altra, StatoDato::VALIDATO );

		$this->assertSame( 'nome', $esito['codice'], 'Un\'altra voce dello stesso obbligo con le stesse date.' );
		$this->assertStringContainsString( 'art.31-20260315-20260420.json', $esito['messaggio'] );
		$this->assertStringContainsString( 'data di ultima modifica', $esito['messaggio'] );
		$this->assertSame( StatoDato::BOZZA, StatoDato::stato( $altra )['stato'] );
		$this->assertSame( array(), self::copie( $altra ) );

		// Un altro obbligo con le stesse date ha un altro nome.
		$this->voce( 'art_4_bis', 'art.4-bis', '15/03/2026', '20/04/2026' );

		// La stessa voce, dato cambiato, stessa data di ultima modifica, validata un altro giorno.
		self::invecchia( $prima );
		$dato = self::inviato( 'art.31-cc', '15/03/2026', '20/04/2026' );

		$dato['attiOrganiDiControllo']['rilieviCorteDeiConti'][0]['documento'] = 'http://www.example.org/trasparenza/cdc/RilieviOrg-2.pdf';
		$this->salva( $prima, $dato );
		$this->assertSame( 'nome', $this->passa( $prima, StatoDato::VALIDATO )['codice'] );

		// Lo stesso dato di prima, validato di nuovo o reso provvisorio, riusa la sua copia.
		$this->salva( $prima, self::inviato( 'art.31-cc', '15/03/2026', '20/04/2026' ) );
		$this->assertSame( StatoDato::VALIDATO, StatoDato::stato( $prima )['stato'], 'Lo stato era di questo dato.' );
		$this->assertSame( 'salvato', $this->passa( $prima, StatoDato::BOZZA )['codice'] );
		$this->valida( $prima );
		$this->assertSame( 'salvato', $this->passa( $prima, StatoDato::PROVVISORIO, 'Difformità lieve.' )['codice'] );
		$this->assertCount( 1, self::copie( $prima ) );

		// Un dato validato prima che le copie esistessero non si scontra con se stesso.
		Copie::togli( self::copie( $prima )[0]['id'] );
		$this->assertSame( 'salvato', $this->passa( $prima, StatoDato::VALIDATO )['codice'] );
		$this->assertCount( 1, self::copie( $prima ), 'E ora ha la sua copia.' );
	}

	/**
	 * T-202: la correzione della stessa voce nello stesso giorno prende il posto della versione di oggi.
	 */
	public function test_t202_correzione_nello_stesso_giorno(): void {
		$voce    = $this->voce( 'art_31', 'art.31-cc', '15/03/2026', '20/04/2026' );
		$mattino = self::copie( $voce )[0];
		$nome    = 'art.31-20260315-20260420.json';

		$dato = self::inviato( 'art.31-cc', '15/03/2026', '20/04/2026' );

		$dato['attiOrganiDiControllo']['rilieviCorteDeiConti'][0]['documento'] = 'http://www.example.org/trasparenza/cdc/RilieviOrg-corretto.pdf';
		$this->salva( $voce, $dato );
		$esito = $this->passa( $voce, StatoDato::VALIDATO );

		$this->assertSame( 'salvato', $esito['codice'], $esito['messaggio'] );
		$this->assertStringContainsString( 'è stata sostituita da questa', $esito['messaggio'] );

		$copie = self::copie( $voce );

		$this->assertCount( 1, $copie, 'La versione del mattino non resta accanto.' );
		$this->assertNotSame( $mattino['id'], $copie[0]['id'] );
		$this->assertNull( Copie::una( $mattino['id'] ) );
		$this->assertStringContainsString( 'RilieviOrg-corretto.pdf', FilePubblici::consegna( 'corte_dei_conti', $nome )['corpo'] );
		$this->assertStringContainsString( 'RilieviOrg-corretto.pdf', FilePubblici::consegna( 'corte_dei_conti', 'art.31-latest.json' )['corpo'] );
		$this->assertStringNotContainsString( 'Versioni precedenti', self::pagina( 'corte_dei_conti' ) );

		// Nel registro, con il passaggio, le date e l'impronta della versione sostituita, mai il contenuto.
		$tracce = conformita_core_voci_registro(
			array(
				'sezione'   => SEZIONE,
				'contenuto' => $voce,
				'azione'    => StatoDato::AZIONE_REGISTRO,
			)
		);
		$tracce = array_values(
			array_filter(
				$tracce,
				static function ( array $traccia ): bool {
					return isset( $traccia['dettagli']['sostituita'] );
				}
			)
		);

		$this->assertCount( 1, $tracce );
		$this->assertSame( $mattino['id'], (int) $tracce[0]['dettagli']['sostituita'] );
		$this->assertSame( array( '20260315', '20260420' ), array( $tracce[0]['dettagli']['sostituita_prima'], $tracce[0]['dettagli']['sostituita_ultima'] ) );
		$this->assertSame( $mattino['impronta'], $tracce[0]['dettagli']['sostituita_impronta'] );
		$this->assertStringNotContainsString( 'RilieviOrg', (string) wp_json_encode( $tracce[0] ), 'Mai il contenuto.' );

		// La versione di un altro giorno con lo stesso nome non si sostituisce: si chiede un'altra data.
		self::invecchia( $voce );
		$dato['attiOrganiDiControllo']['rilieviCorteDeiConti'][0]['documento'] = 'http://www.example.org/trasparenza/cdc/RilieviOrg-terzo.pdf';
		$this->salva( $voce, $dato );
		$this->assertSame( 'nome', $this->passa( $voce, StatoDato::VALIDATO )['codice'] );
		$this->assertCount( 1, self::copie( $voce ) );

		// La copia di un'altra voce validata oggi con lo stesso nome non si tocca, anche se
		// quella voce adesso non e pubblicata e resta solo la sua copia.
		$oggi = $this->voce( 'art_31', 'art.31-cc', '15/03/2026', '21/04/2026' );
		wp_update_post(
			array(
				'ID'          => $oggi,
				'post_status' => 'draft',
			)
		);
		$altra = $this->voce( 'art_31', 'art.31-or', '15/03/2026', '21/04/2026', false );
		$this->assertSame( 'nome', $this->passa( $altra, StatoDato::VALIDATO )['codice'] );
		$this->assertCount( 1, self::copie( $oggi ) );
	}

	/**
	 * T-202: se la versione di oggi non si toglie, la correzione si salva e lo dice.
	 */
	public function test_t202_sostituita_non_tolta(): void {
		global $wpdb;

		$voce    = $this->voce( 'art_31', 'art.31-cc', '15/03/2026', '20/04/2026' );
		$mattino = self::copie( $voce )[0];
		$dato    = self::inviato( 'art.31-cc', '15/03/2026', '20/04/2026' );

		$dato['attiOrganiDiControllo']['rilieviCorteDeiConti'][0]['documento'] = 'http://www.example.org/trasparenza/cdc/RilieviOrg-corretto.pdf';
		$this->salva( $voce, $dato );

		$wpdb->suppress_errors( true );
		add_filter(
			'query',
			static function ( $sql ) {
				return 0 === strpos( ltrim( (string) $sql ), 'DELETE FROM `' . Copie::tabella() . '`' ) ? 'DELETE FROM tabella_inesistente_per_prova' : $sql;
			}
		);

		$esito = $this->passa( $voce, StatoDato::VALIDATO );

		remove_all_filters( 'query' );

		$this->assertSame( 'salvato', $esito['codice'] );
		$this->assertStringContainsString( 'non si è potuta togliere', $esito['messaggio'] );
		$this->assertNotNull( Copie::una( $mattino['id'] ) );
		$this->assertNull( FilePubblici::consegna( 'corte_dei_conti', 'art.31-20260315-20260420.json' ), 'Due file con lo stesso nome: nessuno dei due.' );
		$this->assertStringContainsString( 'RilieviOrg-corretto.pdf', FilePubblici::consegna( 'corte_dei_conti', 'art.31-latest.json' )['corpo'] );
	}

	/**
	 * Porta a ieri l'istante delle copie di una voce, come se fossero state validate un altro giorno.
	 *
	 * @param int $voce Voce.
	 */
	private static function invecchia( int $voce ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update( Copie::tabella(), array( 'istante' => gmdate( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS ) ), array( 'voce' => $voce ) );
	}

	/**
	 * T-199: due dati di prima delle copie con lo stesso nome datato non si scambiano.
	 */
	public function test_t199_nomi_uguali_di_prima(): void {
		$prima = $this->voce( 'art_31', 'art.31-cc', '15/03/2026', '20/04/2026' );

		// L'altra voce si valida mentre la prima non e pubblicata, poi le copie si tolgono:
		// come due dati validati prima che le copie esistessero.
		wp_update_post(
			array(
				'ID'          => $prima,
				'post_status' => 'draft',
			)
		);
		Copie::togli( self::copie( $prima )[0]['id'] );
		$altra = $this->voce( 'art_31', 'art.31-or', '15/03/2026', '20/04/2026' );
		Copie::togli( self::copie( $altra )[0]['id'] );
		wp_publish_post( $prima );
		$this->assertSame( array(), Copie::dell_obbligo( 'art_31' ) );

		$nome   = 'art.31-20260315-20260420.json';
		$elenco = FilePubblici::elenco( 'art_31' );

		$this->assertCount( 2, $elenco );
		$this->assertTrue( $elenco[0]['condiviso'] && $elenco[1]['condiviso'] );

		// Ogni voce porta al suo dato con il suo numero, e il nome datato non porta a nessuno.
		$this->assertStringContainsString( esc_url( DatiPubblici::indirizzo( $prima ) ), self::pagina( 'corte_dei_conti' ) );
		$this->assertStringContainsString( esc_url( DatiPubblici::indirizzo( $altra ) ), self::pagina( 'organi_revisione_amministrativa_e_contabile' ) );
		$this->assertStringNotContainsString( $nome, self::pagina( 'corte_dei_conti' ) );
		$this->assertNull( FilePubblici::consegna( 'corte_dei_conti', $nome ) );
		$this->assertNull( FilePubblici::consegna( 'organi_revisione_amministrativa_e_contabile', $nome ) );
		$this->assertNotSame( DatiPubblici::consegna( $prima )['corpo'], DatiPubblici::consegna( $altra )['corpo'] );
		$this->assertStringEndsWith( '-' . $prima . '.json', DatiPubblici::consegna( $prima )['nome'], 'Lo scarico per numero non usa il nome condiviso.' );

		// L'ultima versione resta: e il file piu recente.
		$this->assertNotNull( FilePubblici::consegna( 'corte_dei_conti', 'art.31-latest.json' ) );

		ob_start();
		DatiPubblici::cella( DatiPubblici::COLONNA, $altra );
		$this->assertStringContainsString( 'uguale a quello del file di un&#039;altra voce', (string) ob_get_clean() );
	}

	/**
	 * T-199: l'esempio di nome nei requisiti segue le pagine della Guida.
	 */
	public function test_t199_esempio_dei_requisiti(): void {
		$requisiti = (string) file_get_contents( dirname( __DIR__ ) . '/docs/requisiti.md' );

		$this->assertStringNotContainsString( 'art.31-cc-20260101-20260817.v1.0.csv', $requisiti );
		$this->assertStringContainsString( '`art.31-20260101-20260817.csv`', $requisiti );
		$this->assertStringContainsString( '`art.31-latest.csv`', $requisiti );
	}

	/**
	 * T-199: [guasto] un file delle regole dei nomi che non va spegne i nomi nuovi e lo dice; il parametro di prima resta.
	 */
	public function test_t199_regole_guaste(): void {
		$voce = $this->voce( 'art_31', 'art.31-cc', '15/03/2026', '20/04/2026' );

		NomiFile::fissa_file( __DIR__ . '/dati/nomi-che-non-esistono.json' );

		$this->assertSame( 'art_31-' . $voce . '.json', DatiPubblici::consegna( $voce )['nome'], 'Il nome neutro di prima.' );
		$this->assertNull( FilePubblici::consegna( 'corte_dei_conti', 'art.31-20260315-20260420.json' ) );
		$this->assertStringContainsString( esc_url( DatiPubblici::indirizzo( $voce ) ), self::pagina( 'corte_dei_conti' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		ob_start();
		NomiFile::mostra_avvisi();
		$this->assertStringContainsString( 'trasparenza-nomi-guasto', (string) ob_get_clean() );

		// Un file scritto male: un percorso di data vuoto.
		$cartella = get_temp_dir() . 'trasparenza-nomi-' . wp_generate_password( 8, false );
		$regole   = json_decode( (string) file_get_contents( \TrasparenzaPa\FILE_NOMI ), true );

		$regole['date']['prima'] = array();
		mkdir( $cartella );
		file_put_contents( $cartella . '/nomi.json', (string) wp_json_encode( $regole ) );
		NomiFile::fissa_file( $cartella . '/nomi.json' );

		$this->assertInstanceOf( \WP_Error::class, NomiFile::caricate() );

		unlink( $cartella . '/nomi.json' );
		rmdir( $cartella );
	}

	/**
	 * T-200: con gli indirizzi belli, il file sta sotto la pagina della sezione e la voce dell'albero.
	 */
	public function test_t200_indirizzo_sotto_la_voce(): void {
		$this->sezione_con_indirizzi_belli();

		$voce      = $this->voce( 'art_31', 'art.31-cc', '15/03/2026', '20/04/2026' );
		$indirizzo = home_url( '/amministrazione-trasparente/controlli_e_rilievi/corte_dei_conti/art.31-20260315-20260420.json' );
		$pagina    = self::pagina( 'corte_dei_conti' );

		$this->assertStringContainsString( '<a href="' . esc_url( $indirizzo ) . '">', $pagina );
		$this->assertStringContainsString( esc_url( home_url( '/amministrazione-trasparente/controlli_e_rilievi/corte_dei_conti/art.31-latest.json' ) ), $pagina, 'L\'ultima versione, con il nome fisso.' );
		$this->assertStringContainsString( esc_url( home_url( '/amministrazione-trasparente/controlli_e_rilievi/corte_dei_conti/art.31-20260315-20260420.csv' ) ), $pagina );

		$this->go_to( $indirizzo );

		$this->assertSame( 'corte_dei_conti', get_query_var( IndirizziFile::PARAMETRO_VOCE ) );
		$this->assertSame( 'art.31-20260315-20260420.json', get_query_var( IndirizziFile::PARAMETRO_NOME ) );
		$this->assertSame( DatiPubblici::consegna( $voce )['corpo'], IndirizziFile::chiesto()['corpo'] );

		$this->go_to( home_url( '/amministrazione-trasparente/controlli_e_rilievi/corte_dei_conti/art.31-latest.csv' ) );
		$this->assertSame( DatiPubblici::consegna_csv( $voce, 'art.31-cc' ), IndirizziFile::chiesto() );

		// Una pagina normale del sito non cambia.
		$this->go_to( home_url( '/amministrazione-trasparente/' ) );
		$this->assertFalse( IndirizziFile::chiesto() );
		$this->assertTrue( is_page() );
	}

	/**
	 * T-200: senza indirizzi belli, o senza pagina della sezione, il parametro porta allo stesso file.
	 */
	public function test_t200_ripiego_al_parametro(): void {
		$voce = $this->voce( 'art_31', 'art.31-cc', '15/03/2026', '20/04/2026' );

		$this->assertSame( array(), IndirizziFile::regole() );

		$indirizzo = add_query_arg(
			array(
				IndirizziFile::PARAMETRO_VOCE => 'corte_dei_conti',
				IndirizziFile::PARAMETRO_NOME => 'art.31-20260315-20260420.json',
			),
			home_url( '/' )
		);

		$this->assertStringContainsString( esc_url( $indirizzo ), self::pagina( 'corte_dei_conti' ) );
		$this->go_to( $indirizzo );
		$this->assertSame( DatiPubblici::consegna( $voce )['corpo'], IndirizziFile::chiesto()['corpo'] );

		// Pagina della sezione scelta ma indirizzi semplici.
		$pagina = (int) self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => '[amministrazione_trasparente]',
			)
		);

		update_option( VecchiIndirizzi::OPZIONE_SEZIONE, (string) $pagina );
		self::riscrivi();
		$this->assertSame( array(), IndirizziFile::regole() );
		delete_option( VecchiIndirizzi::OPZIONE_SEZIONE );

		// Indirizzi belli ma nessuna pagina della sezione scelta.
		$this->set_permalink_structure( '/%postname%/' );
		self::riscrivi();
		$this->assertSame( array(), IndirizziFile::regole() );
		$this->assertStringContainsString( esc_url( $indirizzo ), self::pagina( 'corte_dei_conti' ) );
		delete_option( VecchiIndirizzi::OPZIONE_SEZIONE );

		// Indirizzi che passano da index.php: la regola non si scrive, resta il parametro.
		$this->sezione_con_indirizzi_belli();
		$this->assertNotSame( array(), IndirizziFile::regole() );
		$this->set_permalink_structure( '/index.php/%postname%/' );
		self::riscrivi();
		$this->assertSame( array(), IndirizziFile::regole() );
		$this->assertStringStartsWith( home_url( '/?' ), IndirizziFile::indirizzo( 'corte_dei_conti', 'art.31-20260315-20260420.json' ) );
	}

	/**
	 * T-200: gli indirizzi di prima con il numero della voce restano e danno lo stesso file.
	 */
	public function test_t200_indirizzi_di_prima(): void {
		$voce = $this->voce( 'art_31', 'art.31-cc', '15/03/2026', '20/04/2026' );

		$this->go_to( DatiPubblici::indirizzo( $voce ) );
		$this->assertSame( (string) $voce, get_query_var( DatiPubblici::PARAMETRO ) );
		$this->assertSame( FilePubblici::consegna( 'corte_dei_conti', 'art.31-latest.json' ), DatiPubblici::risposta( (string) $voce ) );
		$this->assertSame( FilePubblici::consegna( 'corte_dei_conti', 'art.31-latest.csv' ), DatiPubblici::risposta( (string) $voce, 'art.31-cc' ) );
	}

	/**
	 * T-200: una pagina che occupa l'indirizzo resta sua; la voce va al parametro e chi amministra lo sa.
	 */
	public function test_t200_indirizzo_occupato(): void {
		$sezione = $this->sezione_con_indirizzi_belli();
		$padre   = $sezione;

		foreach ( array( 'controlli_e_rilievi', 'corte_dei_conti', sanitize_title_for_query( 'art.31-latest.json' ) ) as $nome ) {
			$padre = (int) self::factory()->post->create(
				array(
					'post_type'   => 'page',
					'post_status' => 'publish',
					'post_name'   => $nome,
					'post_parent' => $padre,
				)
			);
		}

		$this->assertSame( $padre, get_page_by_path( 'amministrazione-trasparente/controlli_e_rilievi/corte_dei_conti/art.31-latest.json' )->ID, 'La pagina risponde all\'indirizzo fisso.' );

		self::riscrivi();

		$this->assertArrayNotHasKey( 'corte_dei_conti', IndirizziFile::regole() );
		$this->assertArrayHasKey( 'nuclei_di_valutazione', IndirizziFile::regole(), 'Le altre voci restano.' );
		$this->assertStringStartsWith( home_url( '/?' ), IndirizziFile::indirizzo( 'corte_dei_conti', 'art.31-latest.json' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		ob_start();
		IndirizziFile::mostra_avvisi();
		$avviso = (string) ob_get_clean();

		$this->assertStringContainsString( 'trasparenza-indirizzi-occupati', $avviso );
		$this->assertStringContainsString( 'corte_dei_conti', $avviso );
	}

	/**
	 * T-200: le regole si riscrivono quando cambiano la pagina della sezione o l'albero, e solo allora.
	 */
	public function test_t200_regole_rigenerate(): void {
		global $wp_rewrite;

		$this->sezione_con_indirizzi_belli();

		$firma = get_option( IndirizziFile::OPZIONE );

		$this->assertSame( IndirizziFile::firma(), $firma );
		$this->assertArrayHasKey( IndirizziFile::regole()['corte_dei_conti']['regola'], (array) $wp_rewrite->wp_rewrite_rules() );

		// Nessun cambio, nessuna riscrittura.
		$scritture = did_action( 'generate_rewrite_rules' );
		self::riscrivi();
		$this->assertSame( $scritture, did_action( 'generate_rewrite_rules' ) );

		// Regole cambiate ma non ancora scritte: l'indirizzo resta a parametri.
		update_option( VecchiIndirizzi::OPZIONE_SEZIONE, '0' );
		IndirizziFile::da_init();
		update_option(
			VecchiIndirizzi::OPZIONE_SEZIONE,
			(string) self::factory()->post->create(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_name'    => 'altra',
					'post_content' => '[amministrazione_trasparente]',
				)
			)
		);
		IndirizziFile::da_init();
		$this->assertArrayHasKey( 'corte_dei_conti', IndirizziFile::regole() );
		$this->assertStringStartsWith( home_url( '/?' ), IndirizziFile::indirizzo( 'corte_dei_conti', 'art.31-latest.json' ) );

		// Un'altra pagina della sezione: regole nuove, scritte.
		$this->sezione_con_indirizzi_belli( 'trasparenza' );
		$this->assertNotSame( $firma, get_option( IndirizziFile::OPZIONE ) );
		$this->assertSame( 'trasparenza/controlli_e_rilievi/corte_dei_conti', IndirizziFile::regole()['corte_dei_conti']['percorso'] );
		$this->assertGreaterThan( $scritture, did_action( 'generate_rewrite_rules' ) );

		// Un albero senza moduli: niente regole.
		PaginaPubblica::fissa_file( __DIR__ . '/dati/albero-finto.json' );
		PaginaPubblica::da_init();
		self::riscrivi();
		$this->assertArrayNotHasKey( 'corte_dei_conti', IndirizziFile::regole() );
		$this->assertSame( IndirizziFile::firma(), get_option( IndirizziFile::OPZIONE ) );
	}

	/**
	 * T-200: l'ultima versione e il file piu recente che ha un contenuto in quel formato.
	 */
	public function test_t200_ultima_versione(): void {
		$vecchia = $this->voce( 'art_31', 'art.31-oiv', '15/03/2026', '20/04/2026' );
		$nuova   = $this->voce( 'art_31', 'art.31-cc', '15/03/2026', '21/04/2026' );

		$this->assertSame( 'art.31-20260315-20260421.json', FilePubblici::consegna( 'corte_dei_conti', 'art.31-latest.json' )['nome'] );
		$this->assertSame( DatiPubblici::consegna( $nuova )['corpo'], FilePubblici::consegna( 'nuclei_di_valutazione', 'art.31-latest.json' )['corpo'] );

		// Il CSV dell'OIV: l'ultima voce non ne ha righe, vale quella di prima.
		$this->assertSame( DatiPubblici::consegna_csv( $vecchia, 'art.31-oiv' ), FilePubblici::consegna( 'nuclei_di_valutazione', 'art.31-latest.csv' ) );
		$this->assertSame( 'art.31-20260315-20260420.csv', FilePubblici::consegna( 'nuclei_di_valutazione', 'art.31-latest.csv' )['nome'] );
	}

	/**
	 * T-200: fuori dalle condizioni e per i nomi strani, "non trovato", con il parametro e con l'indirizzo bello.
	 */
	public function test_t200_non_trovato(): void {
		$voce = $this->voce( 'art_31', 'art.31-cc', '15/03/2026', '20/04/2026' );
		$this->voce( 'art_13', 'art.13-pa', '15/03/2026', '20/04/2026' );
		$this->assertNotNull( FilePubblici::consegna( 'articolazione_uffici', 'art.13-latest.json' ) );

		$casi = array(
			array( 'corte_dei_conti', 'art.31-latest.xml' ),
			array( 'corte_dei_conti', 'art.13-latest.json' ),
			array( 'corte_dei_conti', 'art.31-20260315-20260419.json' ),
			array( 'corte_dei_conti', 'art.31-20260316-20260420.json' ),
			array( 'telefono_e_posta_elettronica', 'art.13-latest.json' ),
			array( 'telefono_e_posta_elettronica', 'art.13-org-latest.csv' ),
			array( 'corte_dei_conti', 'art.31-20261399-20260420.json' ),
			array( 'corte_dei_conti', 'art.31-cc-latest.csv' ),
			array( 'corte_dei_conti', '../art.31-latest.json' ),
			array( 'corte_dei_conti', 'ART.31-LATEST.JSON' ),
			array( 'dati_sui_pagamenti', 'art.31-latest.json' ),
			array( 'organi_di_indirizzo_politico_amministativo', 'art.13-latest.json' ),
			array( 'bandi_di_concorso', 'art.31-latest.json' ),
			array( 'voce_inventata', 'art.31-latest.json' ),
			array( array( 'corte_dei_conti' ), 'art.31-latest.json' ),
			array( 'corte_dei_conti', array( 'art.31-latest.json' ) ),
			array( 'corte_dei_conti', '' ),
		);

		foreach ( $casi as list( $nodo, $nome ) ) {
			$this->assertNull( FilePubblici::consegna( $nodo, $nome ), (string) wp_json_encode( array( $nodo, $nome ) ) );
		}

		$this->assertNotNull( FilePubblici::consegna( 'corte_dei_conti', 'art.31-latest.json' ) );
		$this->assertNull( NomiFile::leggi_nome( 'art.31-20261399-20260420.json' ), 'Un giorno che non esiste.' );
		$this->assertSame(
			array(
				'nome'       => 'art.4-bis',
				'prima'      => '20260101',
				'ultima'     => '20260228',
				'estensione' => 'csv',
			),
			NomiFile::leggi_nome( 'art.4-bis-20260101-20260228.csv' ),
			'Forma giusta.'
		);

		// Voce scaduta: anche l'ultima versione non si trova, con il parametro e con l'indirizzo bello.
		\Conformita_Core_Scadenza::fissa_orologio( new DateTimeImmutable( '2100-01-01 00:00:00', wp_timezone() ) );
		$this->assertNull( FilePubblici::consegna( 'corte_dei_conti', 'art.31-latest.json' ) );

		$this->go_to(
			add_query_arg(
				array(
					IndirizziFile::PARAMETRO_VOCE => 'corte_dei_conti',
					IndirizziFile::PARAMETRO_NOME => 'art.31-latest.json',
				),
				home_url( '/' )
			)
		);
		IndirizziFile::da_template_redirect();
		$this->assertTrue( is_404() );

		$this->sezione_con_indirizzi_belli();
		$this->go_to( home_url( '/amministrazione-trasparente/controlli_e_rilievi/corte_dei_conti/art.31-latest.json' ) );
		IndirizziFile::da_template_redirect();
		$this->assertTrue( is_404() );

		\Conformita_Core_Scadenza::azzera_orologio();

		$this->go_to( home_url( '/amministrazione-trasparente/controlli_e_rilievi/corte_dei_conti/art.31-latest.xml' ) );
		IndirizziFile::da_template_redirect();
		$this->assertTrue( is_404() );
		unset( $voce );
	}

	/**
	 * T-201: ogni validazione conserva una copia; quelle di prima si scaricano dal loro nome e si elencano.
	 */
	public function test_t201_versioni_precedenti(): void {
		$voce    = $this->voce( 'art_31', 'art.31-cc', '15/03/2026', '20/04/2026' );
		$vecchio = (string) get_post_meta( $voce, SchedaVoce::META_DATO, true );
		$csv     = DatiPubblici::consegna_csv( $voce, 'art.31-cc' );
		$copie   = self::copie( $voce );

		$this->assertCount( 1, $copie );
		$this->assertSame( $vecchio, $copie[0]['testo'] );
		$this->assertSame( array( '20260315', '20260420', true ), array( $copie[0]['prima'], $copie[0]['ultima'], $copie[0]['date_ente'] ) );
		$this->assertSame( StatoDato::stato( $voce )['firma'], $copie[0]['firma'] );
		$this->assertStringNotContainsString( 'Versioni precedenti', self::pagina( 'corte_dei_conti' ), 'La copia del dato di adesso non si ripete.' );

		$dato = self::inviato( 'art.31-cc', '15/03/2026', '25/04/2026' );

		$dato['attiOrganiDiControllo']['rilieviCorteDeiConti'][0]['documento'] = 'http://www.example.org/trasparenza/cdc/RilieviOrg-2.pdf';
		$this->salva( $voce, $dato );
		$this->valida( $voce );

		$this->assertCount( 2, self::copie( $voce ) );
		$this->assertSame( $vecchio, FilePubblici::consegna( 'corte_dei_conti', 'art.31-20260315-20260420.json' )['corpo'] );
		$this->assertSame( $csv, FilePubblici::consegna( 'corte_dei_conti', 'art.31-20260315-20260420.csv' ), 'Il CSV della versione di prima.' );
		$this->assertSame( 'art.31-20260315-20260425.json', FilePubblici::consegna( 'corte_dei_conti', 'art.31-latest.json' )['nome'] );

		$pagina = self::pagina( 'corte_dei_conti' );

		$this->assertStringContainsString( '<h4>Versioni precedenti</h4>', $pagina );
		$this->assertStringContainsString( 'Versione del 20/04/2026 (prima pubblicazione 15/03/2026)', $pagina );
		$this->assertStringContainsString( 'trasparenza_nome=art.31-20260315-20260420.json', $pagina );
		$this->assertStringContainsString( 'trasparenza_nome=art.31-20260315-20260420.csv', $pagina );
		$this->assertStringNotContainsString( 'Versione del 25/04/2026', $pagina, 'Il dato di adesso non e fra le precedenti.' );
	}

	/**
	 * T-201: con il dato di adesso tornato in bozza, le versioni validate restano e l'ultima porta alla piu recente.
	 */
	public function test_t201_dato_in_bozza(): void {
		$voce = $this->voce( 'art_31', 'art.31-cc', '15/03/2026', '20/04/2026' );

		$this->salva( $voce, self::inviato( 'art.31-cc', '15/03/2026', '22/04/2026' ) );
		$this->valida( $voce );
		$this->salva( $voce, self::inviato( 'art.31-cc', '15/03/2026', '23/04/2026' ) );

		$this->assertSame( 'da_rivalidare', DatiPubblici::esame( $voce )['codice'] );
		$this->assertNull( DatiPubblici::consegna( $voce ), 'Il dato di adesso non esce.' );
		$this->assertSame( 'art.31-20260315-20260422.json', FilePubblici::consegna( 'corte_dei_conti', 'art.31-latest.json' )['nome'] );
		$this->assertNull( FilePubblici::consegna( 'corte_dei_conti', 'art.31-20260315-20260423.json' ), 'La bozza non ha file.' );

		$pagina = self::pagina( 'corte_dei_conti' );

		$this->assertStringContainsString( 'trasparenza-pa-in-aggiornamento', $pagina );
		$this->assertStringContainsString( '<h4>Versioni pubblicate</h4>', $pagina );
		$this->assertStringContainsString( 'Versione del 22/04/2026', $pagina );
		$this->assertStringContainsString( 'Versione del 20/04/2026', $pagina );
		$this->assertStringNotContainsString( '23/04/2026', $pagina );
	}

	/**
	 * T-201: le copie escono alle condizioni della voce.
	 */
	public function test_t201_condizioni_della_voce(): void {
		$voce = $this->voce( 'art_31', 'art.31-cc', '15/03/2026', '20/04/2026' );

		$this->salva( $voce, self::inviato( 'art.31-cc', '15/03/2026', '22/04/2026' ) );

		$this->assertNotNull( FilePubblici::consegna( 'corte_dei_conti', 'art.31-20260315-20260420.json' ) );

		\Conformita_Core_Scadenza::fissa_orologio( new DateTimeImmutable( '2100-01-01 00:00:00', wp_timezone() ) );
		$this->assertNull( FilePubblici::consegna( 'corte_dei_conti', 'art.31-20260315-20260420.json' ), 'Scaduta.' );
		\Conformita_Core_Scadenza::azzera_orologio();

		wp_update_post(
			array(
				'ID'            => $voce,
				'post_password' => 'segreta',
			)
		);
		$this->assertNull( FilePubblici::consegna( 'corte_dei_conti', 'art.31-20260315-20260420.json' ), 'Con password.' );

		wp_update_post(
			array(
				'ID'            => $voce,
				'post_password' => '',
				'post_status'   => 'draft',
			)
		);
		$this->assertNull( FilePubblici::consegna( 'corte_dei_conti', 'art.31-20260315-20260420.json' ), 'Non pubblicata.' );
		$this->assertStringNotContainsString( 'trasparenza-pa-in-aggiornamento', self::pagina( 'corte_dei_conti' ) );
	}

	/**
	 * T-201: [guasto] le versioni che non si leggono si dicono nella pagina, non sembrano assenti.
	 */
	public function test_t201_versioni_illeggibili(): void {
		global $wpdb;

		$this->voce( 'art_31', 'art.31-cc', '15/03/2026', '20/04/2026' );

		$wpdb->suppress_errors( true );
		add_filter(
			'query',
			static function ( $sql ) {
				return 0 === strpos( ltrim( (string) $sql ), 'SELECT id, voce' ) ? 'SELECT 1 FROM tabella_inesistente_per_prova' : $sql;
			}
		);

		$pagina = self::pagina( 'corte_dei_conti' );

		remove_all_filters( 'query' );

		$this->assertStringContainsString( 'class="trasparenza-pa-indisponibile" role="alert"', $pagina );
	}

	/**
	 * T-201: se l'elenco delle voci con copie non si legge, la schermata del ritiro lo dice e non mostra un elenco vuoto.
	 */
	public function test_t201_schermata_ritiro_illeggibile(): void {
		global $wpdb;

		$voce = $this->voce( 'art_31', 'art.31-cc', '15/03/2026', '20/04/2026' );

		$this->salva( $voce, self::inviato( 'art.31-cc', '15/03/2026', '22/04/2026' ) );
		$this->valida( $voce );
		$this->assertStringContainsString( '<form', SchermataRitiro::schermata() );

		$wpdb->suppress_errors( true );
		add_filter(
			'query',
			static function ( $sql ) {
				return 0 === strpos( ltrim( (string) $sql ), 'SELECT DISTINCT voce' ) ? 'SELECT 1 FROM tabella_inesistente_per_prova' : $sql;
			}
		);

		$schermata = SchermataRitiro::schermata();
		$voci      = Copie::voci();

		remove_all_filters( 'query' );

		$this->assertWPError( $voci );
		$this->assertStringContainsString( 'class="notice notice-error trasparenza-pa-versioni-guasto" role="alert"', $schermata );
		$this->assertStringNotContainsString( '<form', $schermata );
		$this->assertStringNotContainsString( 'Versione del', $schermata );
	}

	/**
	 * T-201: un obbligo sospeso per un difetto del catalogo non da nessuna versione.
	 */
	public function test_t201_obbligo_sospeso(): void {
		$voce = $this->voce( 'art_31', 'art.31-cc', '15/03/2026', '20/04/2026' );

		$this->salva( $voce, self::inviato( 'art.31-cc', '15/03/2026', '22/04/2026' ) );
		$this->assertNotNull( FilePubblici::consegna( 'corte_dei_conti', 'art.31-latest.json' ) );

		$cartella = get_temp_dir() . 'catalogo-' . wp_generate_password( 12, false );

		mkdir( $cartella );

		foreach ( (array) glob( dirname( \TrasparenzaPa\FILE_CATALOGO_SCHEMI ) . '/*.json' ) as $file ) {
			copy( (string) $file, $cartella . '/' . basename( (string) $file ) );
		}

		$catalogo = json_decode( (string) file_get_contents( $cartella . '/catalogo.json' ), true );

		foreach ( $catalogo['schemi'] as $indice => $schema ) {
			if ( 'art_31' === $schema['obbligo'] ) {
				$catalogo['schemi'][ $indice ]['impronta'] = str_repeat( 'b', 64 );
			}
		}

		file_put_contents( $cartella . '/catalogo.json', (string) wp_json_encode( $catalogo ) );
		SchedaVoce::fissa_file( $cartella . '/catalogo.json' );
		ModelliCsv::azzera();

		$this->assertNotNull( SchedaVoce::motore()->catalogo()->sospeso( 'art_31' ) );
		$this->assertSame( array(), FilePubblici::elenco( 'art_31' ) );
		$this->assertNull( FilePubblici::consegna( 'corte_dei_conti', 'art.31-20260315-20260420.json' ) );

		array_map( 'unlink', (array) glob( $cartella . '/*' ) );
		rmdir( $cartella );
	}

	/**
	 * T-201: una copia non si modifica e non ha interfacce REST.
	 */
	public function test_t201_copie_fuori_dalle_interfacce(): void {
		$metodi = array_map(
			static function ( \ReflectionMethod $metodo ): string {
				return $metodo->getName();
			},
			( new \ReflectionClass( Copie::class ) )->getMethods( \ReflectionMethod::IS_PUBLIC )
		);

		sort( $metodi );
		$this->assertSame( array( 'aggiungi', 'crea', 'dell_obbligo', 'della_voce', 'presente', 'tabella', 'togli', 'una', 'voci' ), $metodi, 'Nessuna funzione cambia una riga.' );
		$this->assertTrue( Copie::presente(), 'La tabella nasce con l\'installazione.' );

		$this->voce( 'art_31', 'art.31-cc', '15/03/2026', '20/04/2026' );

		foreach ( array_keys( rest_get_server()->get_routes() ) as $percorso ) {
			$this->assertStringNotContainsString( 'copie', $percorso );
			$this->assertStringNotContainsString( 'versioni', $percorso );
		}
	}

	/**
	 * T-201: [guasto] una copia che non si scrive ferma la validazione.
	 */
	public function test_t201_copia_non_scritta(): void {
		global $wpdb;

		$voce = $this->voce( 'art_31', 'art.31-cc', '15/03/2026', '20/04/2026', false );

		$wpdb->suppress_errors( true );
		add_filter(
			'query',
			static function ( $sql ) {
				return 0 === strpos( ltrim( (string) $sql ), 'INSERT INTO `' . Copie::tabella() . '`' ) ? 'INSERT INTO tabella_inesistente_per_prova VALUES (1)' : $sql;
			}
		);

		$esito = $this->passa( $voce, StatoDato::VALIDATO );

		remove_all_filters( 'query' );

		$this->assertSame( 'copia', $esito['codice'], $esito['messaggio'] );
		$this->assertSame( StatoDato::BOZZA, StatoDato::stato( $voce )['stato'] );
		$this->assertSame( array(), self::copie( $voce ) );
	}

	/**
	 * T-201: avviso se la data di prima pubblicazione cambia rispetto alla versione validata prima.
	 */
	public function test_t201_prima_pubblicazione_cambiata(): void {
		$voce = $this->voce( 'art_31', 'art.31-cc', '15/03/2026', '20/04/2026' );

		$this->salva( $voce, self::inviato( 'art.31-cc', '16/03/2026', '22/04/2026' ) );
		$this->assertStringContainsString( 'la data di prima pubblicazione è diversa da quella della versione validata prima', $this->valida( $voce ) );

		$this->salva( $voce, self::inviato( 'art.31-cc', '16/03/2026', '23/04/2026' ) );
		$this->assertStringNotContainsString( 'Attenzione', $this->valida( $voce ) );
	}

	/**
	 * T-201: chi valida ritira una versione con un motivo; la copia si cancella, il registro tiene la traccia senza il contenuto.
	 */
	public function test_t201_ritiro(): void {
		$voce = $this->voce( 'art_31', 'art.31-cc', '15/03/2026', '20/04/2026' );

		$this->salva( $voce, self::inviato( 'art.31-cc', '15/03/2026', '22/04/2026' ) );
		$this->valida( $voce );

		$vecchia = self::copie( $voce )[1];
		$ritiro  = static function ( int $copia, string $motivo, string $nonce = '' ): array {
			return SchermataRitiro::ritira(
				array(
					SchermataRitiro::CAMPO_COPIA  => (string) $copia,
					SchermataRitiro::CAMPO_MOTIVO => $motivo,
					'_wpnonce'                    => '' === $nonce ? wp_create_nonce( SchermataRitiro::azione_nonce( $copia ) ) : $nonce,
				)
			);
		};

		$schermata = SchermataRitiro::schermata();

		$this->assertStringContainsString( 'Versione del 20/04/2026', $schermata );
		$this->assertStringContainsString( 'non scriverci dati personali', $schermata );

		$this->assertSame( 'motivo', $ritiro( $vecchia['id'], '   ' )['codice'] );
		$this->assertSame( 'nonce', $ritiro( $vecchia['id'], 'Errore.', 'sbagliato' )['codice'] );
		$this->assertSame( 'nonce', $ritiro( $vecchia['id'], 'Errore.', wp_create_nonce( SchermataRitiro::azione_nonce( $vecchia['id'] + 1 ) ) )['codice'], 'Il nonce e legato alla copia.' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => RuoliRedazione::REDATTORE ) ) );
		$this->assertSame( 'permesso', $ritiro( $vecchia['id'], 'Errore.' )['codice'], 'Chi compila non ritira.' );
		$this->assertStringNotContainsString( '<form', SchermataRitiro::schermata() );
		wp_set_current_user( $this->validatore );

		$this->assertCount( 2, self::copie( $voce ) );

		// [guasto] La cancellazione non riesce: si dice, e la versione resta.
		global $wpdb;

		$wpdb->suppress_errors( true );
		add_filter(
			'query',
			static function ( $sql ) {
				return 0 === strpos( ltrim( (string) $sql ), 'DELETE FROM `' . Copie::tabella() . '`' ) ? 'DELETE FROM tabella_inesistente_per_prova' : $sql;
			}
		);
		$this->assertSame( 'scrittura', $ritiro( $vecchia['id'], 'Errore.' )['codice'] );
		remove_all_filters( 'query' );

		// [guasto] Il registro non accetta il ritiro: niente si cancella.
		add_filter(
			'query',
			static function ( $sql ) use ( $wpdb ) {
				return 0 === strpos( ltrim( (string) $sql ), 'INSERT INTO `' . $wpdb->prefix . 'conformita_core_registro`' ) ? 'INSERT INTO tabella_inesistente_per_prova VALUES (1)' : $sql;
			}
		);
		$this->assertSame( 'registro', $ritiro( $vecchia['id'], 'Errore.' )['codice'] );
		remove_all_filters( 'query' );
		$wpdb->suppress_errors( false );
		$this->assertNotNull( Copie::una( $vecchia['id'] ) );

		$esito = $ritiro( $vecchia['id'], 'Conteneva per errore un recapito personale.' );

		$this->assertSame( 'salvato', $esito['codice'], $esito['messaggio'] );
		$this->assertNull( Copie::una( $vecchia['id'] ), 'La copia e cancellata davvero.' );
		$this->assertNull( FilePubblici::consegna( 'corte_dei_conti', 'art.31-20260315-20260420.json' ) );
		$this->assertNotNull( FilePubblici::consegna( 'corte_dei_conti', 'art.31-20260315-20260422.json' ), 'Le altre restano.' );
		$this->assertStringNotContainsString( 'Versione del 20/04/2026', self::pagina( 'corte_dei_conti' ) );
		$this->assertSame( 'mancante', $ritiro( $vecchia['id'], 'Di nuovo.' )['codice'] );

		// La versione pubblicata adesso non si ritira finché il dato la serve.
		$attuale = self::copie( $voce )[0];
		$tracce  = count(
			conformita_core_voci_registro(
				array(
					'sezione'   => SEZIONE,
					'contenuto' => $voce,
					'azione'    => SchermataRitiro::AZIONE_REGISTRO,
				)
			)
		);

		$this->assertStringContainsString( 'è quella pubblicata adesso', SchermataRitiro::schermata() );
		$this->assertSame( 'adesso', $ritiro( $attuale['id'], 'Errore.' )['codice'] );
		$this->assertNotNull( Copie::una( $attuale['id'] ) );
		$this->assertCount(
			$tracce,
			conformita_core_voci_registro(
				array(
					'sezione'   => SEZIONE,
					'contenuto' => $voce,
					'azione'    => SchermataRitiro::AZIONE_REGISTRO,
				)
			),
			'Niente nel registro.'
		);
		$this->assertNotNull( DatiPubblici::consegna( $voce ) );

		// Dopo il ritorno in bozza si ritira, e non si serve più da nessun indirizzo.
		$this->assertSame( 'salvato', $this->passa( $voce, StatoDato::BOZZA )['codice'] );
		$this->assertSame( 'salvato', $ritiro( $attuale['id'], 'Errore anche qui.' )['codice'] );
		$this->assertNull( DatiPubblici::consegna( $voce ) );
		$this->assertNull( FilePubblici::consegna( 'corte_dei_conti', 'art.31-20260315-20260422.json' ) );
		$this->assertNull( FilePubblici::consegna( 'corte_dei_conti', 'art.31-latest.json' ) );
		$this->assertStringNotContainsString( 'Versione del 22/04/2026', self::pagina( 'corte_dei_conti' ) );

		$tracce = conformita_core_voci_registro(
			array(
				'sezione'   => SEZIONE,
				'contenuto' => $voce,
				'azione'    => SchermataRitiro::AZIONE_REGISTRO,
			)
		);

		// Tre tracce: il ritiro non riuscito, che il messaggio dichiarava, e i due veri.
		$this->assertCount( 3, $tracce );
		$tracce = array_values(
			array_filter(
				$tracce,
				static function ( array $traccia ): bool {
					return 'Conteneva per errore un recapito personale.' === ( $traccia['dettagli']['motivo'] ?? null );
				}
			)
		);
		$this->assertCount( 1, $tracce );
		$this->assertSame( $this->validatore, (int) $tracce[0]['utente'] );
		$this->assertSame( 'Conteneva per errore un recapito personale.', $tracce[0]['dettagli']['motivo'] );
		$this->assertSame( array( '20260315', '20260420' ), array( $tracce[0]['dettagli']['prima'], $tracce[0]['dettagli']['ultima'] ) );
		$this->assertStringNotContainsString( 'RilieviOrg', (string) wp_json_encode( $tracce[0] ), 'Mai il contenuto.' );
	}
}
