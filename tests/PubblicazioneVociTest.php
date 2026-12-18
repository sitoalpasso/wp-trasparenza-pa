<?php
/**
 * Prove della pubblicazione dei dati su modulo: righe T-187..T-192.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa\Tests;

use DateTimeImmutable;
use TrasparenzaPa\Avvio;
use TrasparenzaPa\Blocco;
use TrasparenzaPa\ChiusuraPubblicazione;
use TrasparenzaPa\ContenutiPubblici;
use TrasparenzaPa\DatiPubblici;
use TrasparenzaPa\Installazione;
use TrasparenzaPa\PaginaPubblica;
use TrasparenzaPa\RuoliRedazione;
use TrasparenzaPa\SchedaContenuto;
use TrasparenzaPa\SchedaPubblicazione;
use TrasparenzaPa\SchedaVoce;
use TrasparenzaPa\StatoDato;
use TrasparenzaPa\TipoContenuto;
use TrasparenzaPa\TipoVoce;
use WP_UnitTestCase;

use const TrasparenzaPa\FILE_ALBERATURA;
use const TrasparenzaPa\OPZIONE_VERSIONE;
use const TrasparenzaPa\SEZIONE;
use const TrasparenzaPa\TIPO_CONTENUTO;
use const TrasparenzaPa\TIPO_VOCE;

/**
 * Un dato validato o provvisorio arriva al pubblico, e solo finche vale.
 */
class PubblicazioneVociTest extends WP_UnitTestCase {

	use AmbienteTrasparenza;

	/**
	 * Responsabile della validazione.
	 *
	 * @var int
	 */
	private $validatore;

	/**
	 * Frase che accompagna un dato pubblicato provvisoriamente.
	 */
	const FRASE_PROVVISORIO = 'Dato pubblicato provvisoriamente: presenta difformità lievi e sarà sostituito non appena disponibili dati conformi.';

	/**
	 * Sezione e tipi registrati, albero vero, fuso e formato della data fissati, validatore corrente.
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
		PaginaPubblica::fissa_file( FILE_ALBERATURA );
		PaginaPubblica::da_init();

		update_option( 'timezone_string', 'Europe/Rome' );
		update_option( 'date_format', 'Y-m-d' );

		$this->validatore = self::factory()->user->create( array( 'role' => RuoliRedazione::VALIDATORE ) );

		wp_set_current_user( $this->validatore );
	}

	/**
	 * Niente filtri lasciati, orologio vero, albero finto delle altre prove.
	 */
	public function tear_down(): void {
		global $wpdb;

		remove_all_filters( 'query' );
		$wpdb->suppress_errors( false );
		$_POST = array();
		Blocco::rilascia();
		SchedaVoce::azzera();
		\Conformita_Core_Scadenza::azzera_orologio();
		set_current_screen( 'front' );
		PaginaPubblica::fissa_file( __DIR__ . '/dati/albero-finto.json' );
		PaginaPubblica::da_init();

		parent::tear_down();
	}

	/**
	 * Una voce in bozza legata all'art. 13, con l'esempio ufficiale salvato dal modulo.
	 *
	 * @param string $titolo Titolo della voce.
	 * @return int
	 */
	private function voce( string $titolo = 'Uffici e dirigenti' ): int {
		$voce = (int) self::factory()->post->create(
			array(
				'post_type'   => TIPO_VOCE,
				'post_status' => 'draft',
				'post_title'  => $titolo,
			)
		);

		$this->invia( $voce, array( SchedaVoce::CAMPO_OBBLIGO => 'art_13' ) );
		$this->salva_dato( $voce, self::dato_inviato() );
		$this->assertTrue( SchedaVoce::esito( $voce )['conforme'] );

		return $voce;
	}

	/**
	 * Porta la voce in uno stato, come il riquadro.
	 *
	 * @param int    $voce   Voce.
	 * @param string $stato  Stato.
	 * @param string $motivo Motivo.
	 */
	private function porta( int $voce, string $stato, string $motivo = '' ): void {
		$attuale = StatoDato::stato( $voce );
		$esito   = StatoDato::applica(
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

		$this->assertSame( 'salvato', $esito['codice'], $esito['messaggio'] );
	}

	/**
	 * Una voce validata, con la fine della pubblicazione, pubblicata.
	 *
	 * @param string $titolo Titolo.
	 * @param string $stato  Stato conforme.
	 * @param string $motivo Motivo.
	 * @return int
	 */
	private function pubblicata( string $titolo = 'Uffici e dirigenti', string $stato = StatoDato::VALIDATO, string $motivo = '' ): int {
		$voce = $this->voce( $titolo );

		$this->porta( $voce, $stato, $motivo );
		$this->assertTrue( conformita_core_imposta_fine_pubblicazione( $voce, '2099-12-31' ) );

		wp_publish_post( $voce );

		$this->assertSame( 'publish', get_post_status( $voce ) );

		return $voce;
	}

	/**
	 * L'esempio ufficiale dell'art. 13 nei valori che il modulo invia.
	 *
	 * @return array<string, mixed>
	 */
	private static function dato_inviato(): array {
		$testo = (string) file_get_contents( __DIR__ . '/dati/esempi-anac/art.13-pa-YYYYMMDD-YYYYMMDD.v1.0.json' );
		$dato  = json_decode( str_starts_with( $testo, "\xEF\xBB\xBF" ) ? substr( $testo, 3 ) : $testo, true );

		unset( $dato['$schema'] );

		$testuale = static function ( $valore ) use ( &$testuale ) {
			if ( is_array( $valore ) ) {
				return array_map( $testuale, $valore );
			}

			return is_bool( $valore ) ? ( $valore ? '1' : '' ) : (string) $valore;
		};

		return $testuale( $dato );
	}

	/**
	 * Salva il dato del modulo come la schermata.
	 *
	 * @param int                  $voce Voce.
	 * @param array<string, mixed> $dato Valori inviati.
	 */
	private function salva_dato( int $voce, array $dato ): void {
		$this->invia(
			$voce,
			array(
				SchedaVoce::CAMPO_DATO   => $dato,
				SchedaVoce::CAMPO_INTERO => '1',
			)
		);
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
	 * I passaggi di stato del dato nel registro, per una voce, dal primo.
	 *
	 * @param int $voce Voce.
	 * @return array<int, array<string, mixed>>
	 */
	private static function passaggi( int $voce ): array {
		return conformita_core_voci_registro(
			array(
				'sezione'   => SEZIONE,
				'contenuto' => $voce,
				'azione'    => StatoDato::AZIONE_REGISTRO,
			)
		);
	}

	/**
	 * Sposta nella banca dati l'istante di una voce del registro.
	 *
	 * @param int    $riga    Voce del registro.
	 * @param string $istante Istante in UTC, AAAA-MM-GG HH:MM:SS.
	 */
	private static function sposta_nel_registro( int $riga, string $istante ): void {
		global $wpdb;

		$wpdb->update( $wpdb->prefix . 'conformita_core_registro', array( 'istante' => $istante ), array( 'id' => $riga ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- la prova fissa l'istante.
	}

	/**
	 * Fa fallire le letture del registro del componente comune.
	 */
	private function registro_illeggibile(): void {
		global $wpdb;

		$tabella = $wpdb->prefix . 'conformita_core_registro';

		$wpdb->suppress_errors( true );
		add_filter(
			'query',
			static function ( $sql ) use ( $tabella ) {
				$sql = (string) $sql;

				return 0 === strpos( ltrim( $sql ), 'SELECT' ) && str_contains( $sql, $tabella ) ? str_replace( $tabella, $tabella . '_inesistente', $sql ) : $sql;
			}
		);
	}

	/**
	 * Gli stati nuovi dei cambi di stato che il registro del componente comune ha scritto per una voce.
	 *
	 * @param int $voce Voce.
	 * @return array<int, string>
	 */
	private static function cambi_di_stato( int $voce ): array {
		$stati = array();

		foreach ( conformita_core_voci_registro( array( 'contenuto' => $voce ) ) as $riga ) {
			if ( isset( $riga['dettagli']['stato_nuovo'] ) ) {
				$stati[] = (string) $riga['dettagli']['stato_nuovo'];
			}
		}

		return $stati;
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
	 * Lo stato riletto dalla banca dati, non dalla memoria.
	 *
	 * @param int $voce Voce.
	 * @return string
	 */
	private static function stato_scritto( int $voce ): string {
		global $wpdb;

		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT post_status FROM {$wpdb->posts} WHERE ID = %d", $voce ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- la prova legge apposta la banca dati.
	}

	/**
	 * T-187: si pubblica solo una voce con il dato validato o pubblicabile provvisoriamente.
	 */
	public function test_t187_si_pubblica_solo_un_dato_conforme(): void {
		$bozza = $this->voce();

		wp_publish_post( $bozza );
		$this->assertSame( 'draft', self::stato_scritto( $bozza ), 'Dato in bozza.' );
		$this->assertStringContainsString( esc_html( ChiusuraPubblicazione::motivo() ), $this->avvisi_in_bacheca() );

		$scartata = $this->voce();
		$this->porta( $scartata, StatoDato::NON_PUBBLICABILE, 'Dati di un altro ufficio.' );
		wp_publish_post( $scartata );
		$this->assertSame( 'draft', self::stato_scritto( $scartata ), 'Dato non pubblicabile.' );

		// Dalla scrittura del contenuto il primo sbarramento la ferma prima che sia scritta pubblicata.
		$scritta = $this->voce();
		$this->porta( $scritta, StatoDato::NON_PUBBLICABILE, 'Dati di un altro ufficio.' );
		wp_update_post(
			array(
				'ID'          => $scritta,
				'post_status' => 'publish',
			)
		);
		$this->assertSame( 'draft', self::stato_scritto( $scritta ), 'Dato non pubblicabile, dalla scrittura.' );

		foreach ( self::cambi_di_stato( $scritta ) as $nuovo ) {
			$this->assertNotSame( 'publish', $nuovo, 'Nel registro non risulta mai pubblicata.' );
		}

		$validata = $this->voce();
		$this->porta( $validata, StatoDato::VALIDATO );
		wp_publish_post( $validata );
		$this->assertSame( 'publish', self::stato_scritto( $validata ), 'Dato validato, da codice.' );

		$provvisoria = $this->voce();
		$this->porta( $provvisoria, StatoDato::PROVVISORIO, 'Manca un ufficio.' );
		wp_update_post(
			array(
				'ID'          => $provvisoria,
				'post_status' => 'publish',
			)
		);
		$this->assertSame( 'publish', self::stato_scritto( $provvisoria ), 'Dato provvisorio, dalla scrittura del contenuto.' );

		// Programmata con un dato validato: alla data, se il dato nel frattempo e cambiato, resta in bozza.
		$programmata = $this->voce();
		$this->porta( $programmata, StatoDato::VALIDATO );
		wp_update_post(
			array(
				'ID'            => $programmata,
				'post_status'   => 'future',
				'edit_date'     => true,
				'post_date'     => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
				'post_date_gmt' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
			)
		);
		$this->assertSame( 'future', self::stato_scritto( $programmata ), 'Programmazione con un dato validato.' );

		$dato                                       = self::dato_inviato();
		$dato['intestazione']['dataUltimaModifica'] = '23/05/2026';
		$this->salva_dato( $programmata, $dato );
		$this->assertSame( StatoDato::BOZZA, StatoDato::stato( $programmata )['stato'] );

		wp_publish_post( $programmata );
		$this->assertSame( 'draft', self::stato_scritto( $programmata ), 'Alla data della programmazione il dato era tornato bozza.' );

		// La creazione gia pubblicata non ha un dato.
		$nuova = (int) wp_insert_post(
			array(
				'post_type'   => TIPO_VOCE,
				'post_status' => 'publish',
				'post_title'  => 'Nuova',
			)
		);
		$this->assertSame( 'draft', self::stato_scritto( $nuova ), 'Creazione gia pubblicata.' );
	}

	/**
	 * T-187: la modifica in blocco dell'elenco passa dallo stesso sbarramento.
	 */
	public function test_t187_modifica_in_blocco(): void {
		require_once ABSPATH . 'wp-admin/includes/post.php';

		$validata = $this->voce();
		$bozza    = $this->voce();

		$this->porta( $validata, StatoDato::VALIDATO );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		bulk_edit_posts(
			array(
				'post_type' => TIPO_VOCE,
				'post'      => array( $validata, $bozza ),
				'_status'   => 'publish',
			)
		);

		$this->assertSame( 'publish', self::stato_scritto( $validata ) );
		$this->assertSame( 'draft', self::stato_scritto( $bozza ) );
	}

	/**
	 * T-187: se lo stato del dato non si legge, la voce resta in bozza.
	 */
	public function test_t187_lettura_fallita_tiene_in_bozza(): void {
		global $wpdb;

		$voce = $this->voce();
		$this->porta( $voce, StatoDato::VALIDATO );

		$wpdb->suppress_errors( true );
		add_filter(
			'query',
			static function ( $sql ) use ( $wpdb ) {
				$sql = (string) $sql;

				return 0 === strpos( $sql, "SELECT meta_value FROM {$wpdb->postmeta}" ) && str_contains( $sql, "'" . StatoDato::META . "'" )
					? 'SELECT meta_value FROM ' . $wpdb->postmeta . '_inesistente'
					: $sql;
			}
		);

		wp_publish_post( $voce );
		remove_all_filters( 'query' );

		$this->assertSame( 'draft', self::stato_scritto( $voce ) );
	}

	/**
	 * T-187: una voce gia pubblicata, se il dato cambia, resta pubblicata ma esce dal sito.
	 */
	public function test_t187_voce_pubblicata_non_torna_in_bozza(): void {
		$voce = $this->pubblicata();
		$dato = self::dato_inviato();

		$dato['intestazione']['dataUltimaModifica'] = '23/05/2026';
		$this->salva_dato( $voce, $dato );

		$this->assertSame( 'publish', self::stato_scritto( $voce ) );
		$this->assertSame( 'da_rivalidare', DatiPubblici::esame( $voce )['codice'] );

		// Salvata di nuovo con il dato da rivalidare: resta pubblicata.
		wp_update_post(
			array(
				'ID'         => $voce,
				'post_title' => 'Titolo nuovo',
			)
		);
		$this->assertSame( 'publish', self::stato_scritto( $voce ) );

		// Validato di nuovo, torna sul sito senza ripubblicare.
		$this->porta( $voce, StatoDato::VALIDATO );
		$this->assertSame( 'visibile', DatiPubblici::esame( $voce )['codice'] );
	}

	/**
	 * T-188: il dato si mostra solo se vale adesso.
	 */
	public function test_t188_visibile_solo_se_vale_adesso(): void {
		$voce = $this->pubblicata();

		$this->assertSame( 'visibile', DatiPubblici::esame( $voce )['codice'] );

		$bozza = $this->voce();
		$this->assertSame( 'non_pubblicata', DatiPubblici::esame( $bozza )['codice'] );

		$senza_fine = $this->voce();
		$this->porta( $senza_fine, StatoDato::VALIDATO );
		wp_publish_post( $senza_fine );
		$this->assertSame( 'senza_fine', DatiPubblici::esame( $senza_fine )['codice'] );

		$con_password = $this->pubblicata();
		wp_update_post(
			array(
				'ID'            => $con_password,
				'post_password' => 'segreta',
			)
		);
		$this->assertSame( 'non_pubblicata', DatiPubblici::esame( $con_password )['codice'] );

		\Conformita_Core_Scadenza::fissa_orologio( new DateTimeImmutable( '2100-01-01 00:00:00', wp_timezone() ) );
		$this->assertSame( 'scaduta', DatiPubblici::esame( $voce )['codice'] );
		\Conformita_Core_Scadenza::azzera_orologio();

		// Il dato cambiato esce subito, senza nessun compito pianificato.
		$dato                                       = self::dato_inviato();
		$dato['intestazione']['dataUltimaModifica'] = '23/05/2026';
		$this->salva_dato( $voce, $dato );
		$this->assertSame( 'da_rivalidare', DatiPubblici::esame( $voce )['codice'] );

		// Lo schema non piu nel catalogo.
		$altra = $this->pubblicata();
		update_post_meta( $altra, SchedaVoce::META_VERSIONE, '9.9@2099-01-01' );
		update_post_meta(
			$altra,
			StatoDato::META,
			wp_slash(
				(string) wp_json_encode(
					array(
						'stato'    => StatoDato::VALIDATO,
						'motivo'   => '',
						'impronta' => SchedaVoce::impronta( (string) get_post_meta( $altra, SchedaVoce::META_DATO, true ) ),
						'versione' => '9.9@2099-01-01',
					)
				)
			)
		);
		$this->assertSame( 'senza_schema', DatiPubblici::esame( $altra )['codice'] );
	}

	/**
	 * T-188: la data di aggiornamento e il passaggio che ha reso pubblicabile proprio questo dato.
	 */
	public function test_t188_data_dal_passaggio_con_la_firma(): void {
		$voce = $this->pubblicata();

		$this->porta( $voce, StatoDato::PROVVISORIO, 'Manca un ufficio.' );
		$this->porta( $voce, StatoDato::VALIDATO );

		$passaggi = self::passaggi( $voce );
		$this->assertCount( 3, $passaggi );

		foreach ( $passaggi as $passaggio ) {
			$this->assertArrayHasKey( 'firma', $passaggio['dettagli'], 'Ogni passaggio porta la firma dello stato che nasce.' );
		}

		$this->assertSame( StatoDato::stato( $voce )['firma'], $passaggi[2]['dettagli']['firma'] );

		self::sposta_nel_registro( $passaggi[0]['id'], '2026-03-01 10:00:00' );
		self::sposta_nel_registro( $passaggi[1]['id'], '2026-04-01 10:00:00' );
		self::sposta_nel_registro( $passaggi[2]['id'], '2026-05-01 10:00:00' );

		$this->assertSame( strtotime( '2026-05-01 10:00:00 UTC' ), DatiPubblici::esame( $voce )['aggiornato'] );

		// Il primo passaggio a validato ha la stessa firma: conta l'ultimo, non il primo.
		$this->assertSame( $passaggi[0]['dettagli']['firma'], $passaggi[2]['dettagli']['firma'] );

		// Senza un passaggio con la firma di adesso, il dato non si mostra.
		global $wpdb;

		$tabella = $wpdb->prefix . 'conformita_core_registro';

		foreach ( array( $passaggi[0]['id'], $passaggi[2]['id'] ) as $riga ) {
			$dettagli = $passaggi[0]['dettagli'];
			unset( $dettagli['firma'] );
			$wpdb->update( $tabella, array( 'dettagli' => wp_json_encode( $dettagli ) ), array( 'id' => $riga ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- la prova toglie la firma, come in un passaggio di prima.
		}

		$this->assertSame( 'senza_passaggio', DatiPubblici::esame( $voce )['codice'] );
		$this->assertNull( DatiPubblici::consegna( $voce ) );
		$this->assertStringNotContainsString( 'trasparenza-pa-dato', self::pagina( 'articolazione_uffici' ) );
	}

	/**
	 * T-188: si leggono solo i passaggi piu recenti; uno piu vecchio chiede di validare di nuovo.
	 */
	public function test_t188_solo_i_passaggi_recenti(): void {
		$voce = $this->pubblicata();

		for ( $i = 1; $i < DatiPubblici::PASSAGGI_LETTI; $i++ ) {
			$this->assertIsInt(
				conformita_core_registra_voce(
					array(
						'sezione'   => SEZIONE,
						'contenuto' => $voce,
						'azione'    => StatoDato::AZIONE_REGISTRO,
						'dettagli'  => array( 'dopo' => StatoDato::BOZZA ),
					)
				)
			);
		}

		$this->assertSame( 'visibile', DatiPubblici::esame( $voce )['codice'], 'Il passaggio giusto e il ventesimo.' );

		conformita_core_registra_voce(
			array(
				'sezione'   => SEZIONE,
				'contenuto' => $voce,
				'azione'    => StatoDato::AZIONE_REGISTRO,
				'dettagli'  => array( 'dopo' => StatoDato::BOZZA ),
			)
		);

		$this->assertSame( 'senza_passaggio', DatiPubblici::esame( $voce )['codice'], 'Il passaggio giusto e il ventunesimo.' );
	}

	/**
	 * T-188: un registro che non si legge non fa vedere il dato, e la pagina lo dice.
	 */
	public function test_t188_registro_illeggibile(): void {
		$voce = $this->pubblicata();

		$this->registro_illeggibile();

		$this->assertWPError( DatiPubblici::esame( $voce ) );
		$this->assertNull( DatiPubblici::consegna( $voce ) );

		$pagina = self::pagina( 'articolazione_uffici' );

		$this->assertStringContainsString( 'trasparenza-pa-indisponibile', $pagina );
		$this->assertStringNotContainsString( 'trasparenza-pa-dato', $pagina );
	}

	/**
	 * T-188: un dato salvato fra la lettura dello stato e quella del dato non passa per validato.
	 */
	public function test_t188_dato_cambiato_fra_le_due_letture(): void {
		global $wpdb;

		$voce  = $this->pubblicata();
		$letto = 0;

		add_filter(
			'query',
			static function ( $sql ) use ( $wpdb, &$letto ) {
				$sql = (string) $sql;

				if ( 0 !== strpos( $sql, "SELECT meta_value FROM {$wpdb->postmeta}" ) || ! str_contains( $sql, "'" . SchedaVoce::META_DATO . "'" ) ) {
					return $sql;
				}

				++$letto;

				// La prima lettura e quella dello stato; dalla seconda il dato e un altro.
				return 1 === $letto ? $sql : "SELECT '{\"nuovo\":1}' AS meta_value";
			}
		);

		$this->assertSame( 'da_rivalidare', DatiPubblici::esame( $voce )['codice'] );
		$this->assertGreaterThanOrEqual( 2, $letto );

		$letto = 0;
		$this->assertNull( DatiPubblici::consegna( $voce ) );

		remove_all_filters( 'query' );
		$this->assertSame( 'visibile', DatiPubblici::esame( $voce )['codice'] );
	}

	/**
	 * T-188: un catalogo degli schemi che non si legge e un guasto, non una voce vuota.
	 */
	public function test_t188_catalogo_illeggibile(): void {
		$voce = $this->pubblicata();

		SchedaVoce::fissa_file( __DIR__ . '/dati/catalogo-che-non-esiste.json' );

		$this->assertWPError( DatiPubblici::esame( $voce ) );
		$this->assertNull( DatiPubblici::consegna( $voce ) );

		$pagina = self::pagina( 'articolazione_uffici' );

		$this->assertStringContainsString( 'trasparenza-pa-indisponibile', $pagina );
		$this->assertStringNotContainsString( 'trasparenza-pa-dato', $pagina );

		// Il motore cade dopo la lettura dei dati visibili: la voce lo dice.
		SchedaVoce::azzera();
		$dati = DatiPubblici::visibili( PaginaPubblica::albero(), array( 'articolazione_uffici' ) );
		$this->assertCount( 1, $dati );
		SchedaVoce::fissa_file( __DIR__ . '/dati/catalogo-che-non-esiste.json' );

		$html = DatiPubblici::html( PaginaPubblica::albero(), 'articolazione_uffici', $dati );

		$this->assertStringContainsString( 'trasparenza-pa-indisponibile', $html );
		$this->assertSame( '', DatiPubblici::html( PaginaPubblica::albero(), 'corte_dei_conti', $dati ), 'Nelle voci di un altro modulo non c\'e niente da dire.' );
	}

	/**
	 * T-189: il dato compare in ogni voce coperta dal suo modulo, come tabella dallo schema.
	 */
	public function test_t189_dato_in_ogni_voce_del_modulo(): void {
		$voce = $this->pubblicata( 'Uffici e dirigenti 2026' );

		foreach ( array( 'organi_di_indirizzo_politico_amministativo', 'articolazione_uffici', 'telefono_e_posta_elettronica' ) as $nodo ) {
			$pagina = self::pagina( $nodo );

			$this->assertStringContainsString( '<article class="trasparenza-pa-dato">', $pagina, $nodo );
			$this->assertStringContainsString( '<h3>Uffici e dirigenti 2026</h3>', $pagina, $nodo );
			$this->assertStringContainsString( esc_html( 'Dato raccolto con lo schema "Obblighi di pubblicazione concernenti l\'organizzazione delle pubbliche amministrazioni (art. 13 d.lgs. 33/2013)", versione 1.0 del 2026-06-10.' ), $pagina, $nodo );
			$this->assertStringContainsString( '<th scope="row">' . esc_html( 'Nome e cognome del dirigente responsabile dell\'ufficio/altro' ) . '</th><td>nome e cognome</td>', $pagina, $nodo );
			$this->assertStringContainsString( '<th scope="row">Denominazione ufficio</th><td>' . esc_html( 'denominazione del primo ufficio appartenente all\'Organo n.1' ) . '</td>', $pagina, $nodo );
			$this->assertStringContainsString( '<a href="' . esc_url( DatiPubblici::indirizzo( $voce ) ) . '">', $pagina, $nodo );
			$this->assertStringContainsString( 'Aggiornato il ' . wp_date( 'Y-m-d', DatiPubblici::esame( $voce )['aggiornato'] ), $pagina, $nodo );
			$this->assertStringNotContainsString( self::FRASE_PROVVISORIO, $pagina, $nodo );
		}

		$this->assertStringNotContainsString( 'trasparenza-pa-dato', self::pagina( 'corte_dei_conti' ), 'Una voce dell\'art. 31 non mostra il dato dell\'art. 13.' );
		$this->assertStringNotContainsString( 'trasparenza-pa-dato', self::pagina( 'bandi_di_concorso' ), 'Una voce senza modulo non mostra dati.' );
	}

	/**
	 * T-189: i valori passano dall'escaping, i campi che lo schema non conosce non si perdono.
	 */
	public function test_t189_valori_con_escaping(): void {
		$voce  = $this->pubblicata();
		$testo = (string) get_post_meta( $voce, SchedaVoce::META_DATO, true );
		$dato  = json_decode( $testo, true );

		$dato['orgPubblicheAmministrazioni']['organi'][0]['denominazione'] = '<script>alert(1)</script> & co.';
		$dato['notaAggiunta'] = 'campo che lo schema non descrive';
		$testo                = (string) wp_json_encode( $dato, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		// Scritto direttamente, con un controllo conforme e lo stato rivalidato su quel dato.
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

		$pagina = self::pagina( 'articolazione_uffici' );

		$this->assertStringNotContainsString( '<script>alert(1)</script>', $pagina );
		$this->assertStringContainsString( esc_html( '<script>alert(1)</script> & co.' ), $pagina );
		$this->assertStringContainsString( '<th scope="row">notaAggiunta</th><td>campo che lo schema non descrive</td>', $pagina, 'Il dato pubblicato e intero.' );
	}

	/**
	 * T-189: piu voci dello stesso modulo, la piu recente prima.
	 */
	public function test_t189_piu_voci_dalla_piu_recente(): void {
		$vecchia = $this->pubblicata( 'Voce di marzo' );
		$recente = $this->pubblicata( 'Voce di maggio' );

		self::sposta_nel_registro( self::passaggi( $vecchia )[0]['id'], '2026-03-01 10:00:00' );
		self::sposta_nel_registro( self::passaggi( $recente )[0]['id'], '2026-05-01 10:00:00' );

		$pagina = self::pagina( 'articolazione_uffici' );

		$this->assertLessThan( strpos( $pagina, 'Voce di marzo' ), strpos( $pagina, 'Voce di maggio' ) );

		self::sposta_nel_registro( self::passaggi( $vecchia )[0]['id'], '2026-06-01 10:00:00' );

		$pagina = self::pagina( 'articolazione_uffici' );

		$this->assertLessThan( strpos( $pagina, 'Voce di maggio' ), strpos( $pagina, 'Voce di marzo' ) );
		$this->assertStringContainsString( 'Ultimo aggiornamento: 2026-06-01', $pagina, 'La data della voce conta anche i dati.' );
		$this->assertStringContainsString( 'Ultimo aggiornamento: 2026-06-01', self::pagina( 'organizzazione' ), 'E quella della voce sopra.' );
	}

	/**
	 * T-189: il testo libero della stessa voce resta, e l'avviso non dice piu che il modulo resta in bozza.
	 */
	public function test_t189_testo_libero_e_avviso(): void {
		$this->pubblicata();

		$contenuto = (int) self::factory()->post->create(
			array(
				'post_type'    => TIPO_CONTENUTO,
				'post_status'  => 'publish',
				'post_title'   => 'Organigramma',
				'post_content' => 'Testo libero dell\'organigramma.',
			)
		);
		add_post_meta( $contenuto, SchedaContenuto::META_COLLOCAZIONE, 'articolazione_uffici' );
		$this->assertTrue( conformita_core_imposta_fine_pubblicazione( $contenuto, '2099-12-31' ) );

		$pagina = self::pagina( 'articolazione_uffici' );

		$this->assertStringContainsString( 'Testo libero dell', $pagina );
		$this->assertStringContainsString( 'trasparenza-pa-dato', $pagina );

		$avviso = SchedaContenuto::avviso_modulo(
			array(
				'obbligo' => 'art_13',
				'nome'    => 'art. 13 del d.lgs. 33/2013',
			)
		);

		$this->assertStringNotContainsString( 'restano in bozza', $avviso );
		$this->assertStringNotContainsString( 'non è ancora aperta', $avviso );
		$this->assertStringContainsString( 'validati o pubblicabili provvisoriamente', $avviso );
	}

	/**
	 * T-189: un dato provvisorio porta la frase fissa, il motivo resta interno.
	 */
	public function test_t189_provvisorio_senza_motivo(): void {
		$this->pubblicata( 'Uffici e dirigenti', StatoDato::PROVVISORIO, 'Nota interna per il responsabile.' );

		$pagina = self::pagina( 'articolazione_uffici' );

		$this->assertStringContainsString( esc_html( self::FRASE_PROVVISORIO ), $pagina );
		$this->assertStringNotContainsString( 'Nota interna', $pagina );
	}

	/**
	 * T-190: il file e il dato salvato, con le intestazioni giuste.
	 */
	public function test_t190_scarico(): void {
		$voce     = $this->pubblicata();
		$consegna = DatiPubblici::consegna( $voce );

		$this->assertNotNull( $consegna );
		$this->assertSame( get_post_meta( $voce, SchedaVoce::META_DATO, true ), $consegna['corpo'] );
		$this->assertSame( 'art_13-' . $voce . '.json', $consegna['nome'] );

		$intestazioni = DatiPubblici::intestazioni( $consegna['nome'] );

		$this->assertSame( 'application/json; charset=UTF-8', $intestazioni['Content-Type'] );
		$this->assertSame( 'nosniff', $intestazioni['X-Content-Type-Options'] );
		$this->assertSame( 'no-store', $intestazioni['Cache-Control'] );
		$this->assertSame( 'attachment; filename="art_13-' . $voce . '.json"', $intestazioni['Content-Disposition'] );
		$this->assertArrayNotHasKey( 'X-Robots-Tag', $intestazioni, 'Il file si indicizza come il resto della sezione.' );
		$this->assertSame( add_query_arg( DatiPubblici::PARAMETRO, $voce, home_url( '/' ) ), DatiPubblici::indirizzo( $voce ) );
		$this->assertFalse( get_post_type_object( TIPO_VOCE )->show_in_rest, 'Il formato aperto passa solo dall\'indirizzo del plugin.' );
	}

	/**
	 * T-190: fuori dalle condizioni la risposta e "non trovato", uguale a una voce che non esiste.
	 */
	public function test_t190_fuori_condizioni_non_trovato(): void {
		$bozza = $this->voce();
		$voce  = $this->pubblicata();

		$this->assertNull( DatiPubblici::consegna( $bozza ) );
		$this->assertNull( DatiPubblici::consegna( 999999 ) );

		// Il parametro vale solo come numero in cifre.
		$this->assertSame( DatiPubblici::consegna( $voce ), DatiPubblici::risposta( (string) $voce ) );
		$this->assertNotNull( DatiPubblici::risposta( (string) $voce ) );

		foreach ( array( '0', ' ' . $voce, $voce . 'a', '0' . $voce, '-' . $voce, '1e3', '', null, array( (string) $voce ), $voce ) as $strano ) {
			$this->assertNull( DatiPubblici::risposta( $strano ), wp_json_encode( $strano ) );
		}

		foreach ( array( $bozza, 999999, 'abc' ) as $chiesto ) {
			$this->go_to( add_query_arg( DatiPubblici::PARAMETRO, $chiesto, home_url( '/' ) ) );
			DatiPubblici::da_template_redirect();

			$this->assertTrue( is_404(), (string) $chiesto );
		}

		\Conformita_Core_Scadenza::fissa_orologio( new DateTimeImmutable( '2100-01-01 00:00:00', wp_timezone() ) );
		$this->assertNull( DatiPubblici::consegna( $voce ), 'Scaduta.' );
		\Conformita_Core_Scadenza::azzera_orologio();

		// Senza il parametro non succede niente.
		$this->go_to( home_url( '/' ) );
		DatiPubblici::da_template_redirect();
		$this->assertFalse( is_404() );
	}

	/**
	 * T-191: la voce ha il riquadro della pubblicazione, e la fine si calcola come per gli altri contenuti.
	 */
	public function test_t191_durata_della_pubblicazione(): void {
		global $wp_meta_boxes;

		$voce = $this->voce();

		set_current_screen( TIPO_VOCE );
		do_action( 'add_meta_boxes_' . TIPO_VOCE, get_post( $voce ) );
		$this->assertArrayHasKey( SchedaPubblicazione::ID_RIQUADRO, $wp_meta_boxes[ TIPO_VOCE ]['side']['high'] ?? array() );

		$esito = SchedaPubblicazione::applica(
			$voce,
			array(
				SchedaPubblicazione::CAMPO_NONCE      => wp_create_nonce( SchedaPubblicazione::azione_nonce( $voce ) ),
				SchedaPubblicazione::CAMPO            => '2026-06-15',
				SchedaPubblicazione::CAMPO_PARTENZA   => '',
				SchedaPubblicazione::CAMPO_EFFETTI    => '',
				SchedaPubblicazione::CAMPO_EFFETTI_PARTENZA => '',
				SchedaPubblicazione::CAMPO_CESSAZIONE => '',
				SchedaPubblicazione::CAMPO_CESSAZIONE_PARTENZA => '',
				SchedaPubblicazione::CAMPO_PATRIMONIALE_PARTENZA => '',
			)
		);

		$this->assertSame( 'salvato', $esito['codice'], $esito['messaggio'] );
		$this->assertSame( '2031-12-31', conformita_core_fine_pubblicazione( $voce ) );

		// La cessazione non vale per le voci su modulo.
		$esito = SchedaPubblicazione::applica(
			$voce,
			array(
				SchedaPubblicazione::CAMPO_NONCE      => wp_create_nonce( SchedaPubblicazione::azione_nonce( $voce ) ),
				SchedaPubblicazione::CAMPO            => '2026-06-15',
				SchedaPubblicazione::CAMPO_PARTENZA   => '2026-06-15',
				SchedaPubblicazione::CAMPO_EFFETTI    => '',
				SchedaPubblicazione::CAMPO_EFFETTI_PARTENZA => '',
				SchedaPubblicazione::CAMPO_CESSAZIONE => '2027-01-01',
				SchedaPubblicazione::CAMPO_CESSAZIONE_PARTENZA => '',
				SchedaPubblicazione::CAMPO_PATRIMONIALE_PARTENZA => '',
			)
		);

		$this->assertSame( 'voce', $esito['codice'] );
	}

	/**
	 * T-191: una voce scaduta esce dalla sezione e si conserva.
	 */
	public function test_t191_scaduta_conservata(): void {
		$voce = $this->pubblicata();

		\Conformita_Core_Scadenza::fissa_orologio( new DateTimeImmutable( '2100-01-01 00:00:00', wp_timezone() ) );

		$this->assertStringNotContainsString( 'trasparenza-pa-dato', self::pagina( 'articolazione_uffici' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->assertFalse( current_user_can( 'delete_post', $voce ) );
		$this->assertFalse( (bool) wp_trash_post( $voce ) );

		wp_update_post(
			array(
				'ID'          => $voce,
				'post_status' => 'draft',
			)
		);

		$this->assertSame( 'publish', self::stato_scritto( $voce ) );
		$this->assertSame( TIPO_VOCE, get_post_type( $voce ), 'Resta una voce.' );
	}

	/**
	 * T-192: l'elenco delle voci dice se una voce pubblicata si vede davvero, e perche no.
	 */
	public function test_t192_colonna_sul_sito(): void {
		$colonne = DatiPubblici::colonne( array() );

		$this->assertArrayHasKey( DatiPubblici::COLONNA, $colonne );

		$visibile = $this->pubblicata();
		$cambiata = $this->pubblicata();
		$bozza    = $this->voce();
		$dato     = self::dato_inviato();

		$dato['intestazione']['dataUltimaModifica'] = '23/05/2026';
		$this->salva_dato( $cambiata, $dato );

		$cella = static function ( int $voce ): string {
			ob_start();
			DatiPubblici::cella( DatiPubblici::COLONNA, $voce );

			return (string) ob_get_clean();
		};

		$this->assertSame( esc_html( DatiPubblici::descrivi( 'visibile' ) ), $cella( $visibile ) );
		$this->assertSame( esc_html( DatiPubblici::descrivi( 'da_rivalidare' ) ), $cella( $cambiata ) );
		$this->assertSame( esc_html( DatiPubblici::descrivi( 'non_pubblicata' ) ), $cella( $bozza ) );
		$this->assertStringContainsString( 'validato di nuovo', DatiPubblici::descrivi( 'da_rivalidare' ) );

		ob_start();
		DatiPubblici::cella( 'altra', $visibile );
		$this->assertSame( '', ob_get_clean() );

		\Conformita_Core_Scadenza::fissa_orologio( new DateTimeImmutable( '2100-01-01 00:00:00', wp_timezone() ) );
		$this->assertStringContainsString( 'scaduta', $cella( $visibile ) );
	}

	/**
	 * T-192: il riquadro dello stato ricorda a chi valida i dati personali.
	 */
	public function test_t192_promemoria_dati_personali(): void {
		$voce = $this->voce();

		$this->assertStringContainsString( 'Prima di validare, controllare i dati personali', StatoDato::riquadro( get_post( $voce ) ) );
	}
}
