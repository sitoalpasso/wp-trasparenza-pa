<?php
/**
 * Prove della pubblicazione dei dati su modulo, righe T-187..T-192, e della
 * versione dello schema riconosciuta dal contenuto, righe T-193..T-195. Le voci
 * vuote con un modulo, riga T-255.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa\Tests;

use DateTimeImmutable;
use TrasparenzaPa\Avvio;
use TrasparenzaPa\Blocco;
use TrasparenzaPa\CatalogoSchemi;
use TrasparenzaPa\ChiusuraPubblicazione;
use TrasparenzaPa\ContenutiPubblici;
use TrasparenzaPa\DatiPubblici;
use TrasparenzaPa\FilePubblici;
use TrasparenzaPa\Installazione;
use TrasparenzaPa\ModelliCsv;
use TrasparenzaPa\NomiFile;
use TrasparenzaPa\PaginaPubblica;
use TrasparenzaPa\RuoliRedazione;
use TrasparenzaPa\SchedaContenuto;
use TrasparenzaPa\SchedaPubblicazione;
use TrasparenzaPa\SchedaVoce;
use TrasparenzaPa\StatiObbligo;
use TrasparenzaPa\StatoDato;
use TrasparenzaPa\TipoContenuto;
use TrasparenzaPa\TipoVoce;
use TrasparenzaPa\VociVuote;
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
	 * Cartelle dei cataloghi modificati, da togliere a fine prova.
	 *
	 * @var array<int, string>
	 */
	private $cataloghi = array();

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
		NomiFile::azzera();
		ModelliCsv::azzera();
		\Conformita_Core_Scadenza::azzera_orologio();
		set_current_screen( 'front' );
		PaginaPubblica::fissa_file( __DIR__ . '/dati/albero-finto.json' );
		PaginaPubblica::da_init();

		foreach ( $this->cataloghi as $cartella ) {
			array_map( 'unlink', (array) glob( $cartella . '/*' ) );
			rmdir( $cartella );
		}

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
	 * L'esempio ufficiale prende date proprie della voce, perche piu voci
	 * dello stesso esempio non abbiano lo stesso nome di file; un dato con le
	 * date cambiate dalla prova resta com'e.
	 *
	 * @param int                  $voce Voce.
	 * @param array<string, mixed> $dato Valori inviati.
	 */
	private function salva_dato( int $voce, array $dato ): void {
		$this->invia(
			$voce,
			array(
				SchedaVoce::CAMPO_DATO   => '22/05/2026' === ( $dato['intestazione']['dataUltimaModifica'] ?? null ) ? self::con_date_nuove( $dato, $voce ) : $dato,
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
		$this->assertStringNotContainsString( '<article class="trasparenza-pa-dato">', self::pagina( 'articolazione_uffici' ) );

		// La versione validata resta fra quelle pubblicate (scelta di TRASP-21, T-201).
		$this->assertStringContainsString( 'trasparenza-pa-in-aggiornamento', self::pagina( 'articolazione_uffici' ) );
	}

	/**
	 * T-246: prima pubblicazione del dato: il primo passaggio conforme, o la pubblicazione della voce se viene dopo; aggiornamento solo se successivo.
	 */
	public function test_t246_prima_pubblicazione_del_dato(): void {
		global $wpdb;

		$voce = $this->voce();

		$this->porta( $voce, StatoDato::VALIDATO );
		$this->assertTrue( conformita_core_imposta_fine_pubblicazione( $voce, '2099-12-31' ) );

		$passaggi = self::passaggi( $voce );

		// Validato il 1 marzo, pubblicato il 10 marzo.
		self::sposta_nel_registro( $passaggi[0]['id'], '2026-03-01 10:00:00' );
		wp_publish_post( $voce );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- la prova fissa il giorno della pubblicazione.
		$wpdb->update(
			$wpdb->posts,
			array(
				'post_date'     => '2026-03-10 11:00:00',
				'post_date_gmt' => '2026-03-10 10:00:00',
			),
			array( 'ID' => $voce )
		);
		clean_post_cache( $voce );

		$pagina = self::pagina( 'articolazione_uffici' );

		$this->assertStringContainsString( 'Pubblicato in questa sezione il ' . wp_date( 'Y-m-d', strtotime( '2026-03-10 10:00:00 UTC' ) ) . '</p>', $pagina, 'La voce e uscita dopo la validazione: vale il giorno in cui e uscita, senza un aggiornamento prima.' );
		$this->assertStringContainsString( 'Ultimo aggiornamento: ' . wp_date( 'Y-m-d', strtotime( '2026-03-10 10:00:00 UTC' ) ), $pagina );

		// Validato di nuovo il 1 maggio: aggiornato dopo la pubblicazione.
		$this->porta( $voce, StatoDato::PROVVISORIO, 'Manca un ufficio.' );
		$this->porta( $voce, StatoDato::VALIDATO );

		$passaggi = self::passaggi( $voce );

		self::sposta_nel_registro( $passaggi[1]['id'], '2026-04-01 10:00:00' );
		self::sposta_nel_registro( $passaggi[2]['id'], '2026-05-01 10:00:00' );

		$this->assertStringContainsString( 'Pubblicato in questa sezione il ' . wp_date( 'Y-m-d', strtotime( '2026-03-10 10:00:00 UTC' ) ) . ', aggiornato il ' . wp_date( 'Y-m-d', strtotime( '2026-05-01 10:00:00 UTC' ) ), self::pagina( 'articolazione_uffici' ) );
	}

	/**
	 * T-246: un passaggio scritto nel registro e non avvenuto non e la prima pubblicazione; un ritorno in bozza non la sposta.
	 */
	public function test_t246_passaggio_non_riuscito(): void {
		global $wpdb;

		$voce = $this->voce();

		// Primo tentativo: la riga nel registro si scrive, lo stato no.
		$rifiuta = static function ( $esito, $oggetto, $chiave ) {
			return StatoDato::META === $chiave ? false : $esito;
		};

		add_filter( 'update_post_metadata', $rifiuta, 10, 3 );
		add_filter( 'add_post_metadata', $rifiuta, 10, 3 );

		$attuale = StatoDato::stato( $voce );
		$esito   = StatoDato::applica(
			$voce,
			array(
				StatoDato::CAMPO_NONCE           => wp_create_nonce( StatoDato::azione_nonce( $voce ) ),
				StatoDato::CAMPO                 => StatoDato::VALIDATO,
				StatoDato::CAMPO_MOTIVO          => '',
				StatoDato::CAMPO_PARTENZA        => $attuale['firma'],
				StatoDato::CAMPO_MOSTRATO        => $attuale['stato'],
				StatoDato::CAMPO_MOTIVO_MOSTRATO => $attuale['motivo'],
			)
		);

		remove_filter( 'update_post_metadata', $rifiuta, 10 );
		remove_filter( 'add_post_metadata', $rifiuta, 10 );

		$this->assertNotSame( 'salvato', $esito['codice'] );
		$this->assertSame( StatoDato::BOZZA, StatoDato::stato( $voce )['stato'] );
		$this->assertCount( 1, self::passaggi( $voce ), 'La riga del tentativo resta.' );

		// Secondo tentativo, uguale, un altro giorno: riesce.
		$this->porta( $voce, StatoDato::VALIDATO );
		$this->assertTrue( conformita_core_imposta_fine_pubblicazione( $voce, '2099-12-31' ) );
		wp_publish_post( $voce );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- la prova fissa il giorno della pubblicazione prima dei passaggi.
		$wpdb->update(
			$wpdb->posts,
			array(
				'post_date'     => '2026-01-01 11:00:00',
				'post_date_gmt' => '2026-01-01 10:00:00',
			),
			array( 'ID' => $voce )
		);
		clean_post_cache( $voce );

		$passaggi = self::passaggi( $voce );

		self::sposta_nel_registro( $passaggi[0]['id'], '2026-03-01 10:00:00' );
		self::sposta_nel_registro( $passaggi[1]['id'], '2026-04-01 10:00:00' );

		$aprile = 'Pubblicato in questa sezione il ' . wp_date( 'Y-m-d', strtotime( '2026-04-01 10:00:00 UTC' ) );

		$this->assertStringContainsString( $aprile . '</p>', self::pagina( 'articolazione_uffici' ), 'Il tentativo fallito di marzo non conta.' );

		// Il dato cambia (ritorno in bozza) e si valida di nuovo: la prima pubblicazione resta aprile.
		$dato = self::dato_inviato();

		$dato['intestazione']['dataUltimaModifica'] = '23/05/2026';

		$this->salva_dato( $voce, $dato );
		$this->assertSame( StatoDato::BOZZA, StatoDato::stato( $voce )['stato'] );
		$this->porta( $voce, StatoDato::VALIDATO );

		$passaggi = self::passaggi( $voce );

		$this->assertCount( 4, $passaggi );
		self::sposta_nel_registro( $passaggi[2]['id'], '2026-05-01 10:00:00' );
		self::sposta_nel_registro( $passaggi[3]['id'], '2026-05-02 10:00:00' );

		$this->assertStringContainsString( $aprile . ', aggiornato il ' . wp_date( 'Y-m-d', strtotime( '2026-05-02 10:00:00 UTC' ) ), self::pagina( 'articolazione_uffici' ) );

		// Senza un passaggio che si possa provare, nessuna data di prima pubblicazione.
		$wpdb->delete( $wpdb->prefix . 'conformita_core_registro', array( 'id' => $passaggi[2]['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- la prova toglie il ritorno in bozza: il passaggio di aprile non si prova piu.
		$wpdb->delete( $wpdb->prefix . 'conformita_core_registro', array( 'id' => $passaggi[1]['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- e quello riuscito di aprile.

		$this->assertStringNotContainsString( 'Pubblicato in questa sezione il ' . wp_date( 'Y-m-d', strtotime( '2026-03-01 10:00:00 UTC' ) ), self::pagina( 'articolazione_uffici' ), 'Il tentativo di marzo non diventa la prima pubblicazione.' );
	}

	/**
	 * T-246: il passaggio che rende pubblico il dato e l'ultimo dei passaggi letti: si prova con quello che segue.
	 */
	public function test_t246_ultimo_dei_passaggi_letti(): void {
		global $wpdb;

		$voce = $this->voce();

		// Tentativi scritti nel registro e mai avvenuti, fino a riempire i passaggi letti meno uno.
		for ( $i = 1; $i < DatiPubblici::PASSAGGI_LETTI; $i++ ) {
			$this->assertIsInt(
				conformita_core_registra_voce(
					array(
						'sezione'   => \TrasparenzaPa\SEZIONE,
						'contenuto' => $voce,
						'azione'    => StatoDato::AZIONE_REGISTRO,
						'dettagli'  => array(
							'prima' => StatoDato::BOZZA,
							'dopo'  => StatoDato::PROVVISORIO,
							'firma' => 'tentativo-' . $i,
						),
					)
				)
			);
		}

		$this->porta( $voce, StatoDato::VALIDATO );
		$this->assertTrue( conformita_core_imposta_fine_pubblicazione( $voce, '2099-12-31' ) );
		wp_publish_post( $voce );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- la prova fissa il giorno della pubblicazione prima dei passaggi.
		$wpdb->update(
			$wpdb->posts,
			array(
				'post_date'     => '2026-01-01 11:00:00',
				'post_date_gmt' => '2026-01-01 10:00:00',
			),
			array( 'ID' => $voce )
		);
		clean_post_cache( $voce );

		// Il dato cambia e si valida di nuovo: la firma di adesso non e piu quella del passaggio di marzo.
		$dato = self::dato_inviato();

		$dato['intestazione']['dataUltimaModifica'] = '23/05/2026';

		$this->salva_dato( $voce, $dato );
		$this->porta( $voce, StatoDato::VALIDATO );

		$passaggi = self::passaggi( $voce );

		$this->assertCount( DatiPubblici::PASSAGGI_LETTI + 2, $passaggi );
		foreach ( $passaggi as $n => $passaggio ) {
			$istante = $n < DatiPubblici::PASSAGGI_LETTI - 1 ? sprintf( '2026-02-01 10:%02d:00', $n ) : array( '2026-03-01 10:00:00', '2026-04-01 10:00:00', '2026-05-01 10:00:00' )[ $n - DatiPubblici::PASSAGGI_LETTI + 1 ];

			self::sposta_nel_registro( $passaggio['id'], $istante );
		}

		$this->assertStringContainsString( 'Pubblicato in questa sezione il ' . wp_date( 'Y-m-d', strtotime( '2026-03-01 10:00:00 UTC' ) ) . ', aggiornato il ', self::pagina( 'articolazione_uffici' ) );
	}

	/**
	 * T-248: una voce con un dato valido, scaduta: esce dalla sezione perche scaduta, e si conserva.
	 */
	public function test_t248_dato_valido_scaduto(): void {
		$voce = $this->pubblicata();

		$this->assertSame( 'visibile', DatiPubblici::esame( $voce )['codice'] );
		$this->assertTrue( conformita_core_imposta_fine_pubblicazione( $voce, '2000-01-01' ) );
		$this->assertSame( 'scaduta', DatiPubblici::esame( $voce )['codice'] );
		$this->assertStringNotContainsString( '<article class="trasparenza-pa-dato">', self::pagina( 'articolazione_uffici' ) );
		$this->assertNull( DatiPubblici::consegna( $voce ) );

		$this->assertFalse( current_user_can( 'delete_post', $voce ) );
		$this->assertFalse( wp_trash_post( $voce ) );
		$this->assertFalse( wp_delete_post( $voce, true ) );

		clean_post_cache( $voce );
		$this->assertSame( 'publish', get_post_status( $voce ), 'Conservata, non cancellata.' );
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
		remove_all_filters( 'query' );

		// Si guasta la sola lettura dai primi passaggi, quella della prima pubblicazione.
		add_filter(
			'query',
			static function ( $sql ) {
				return 1 === preg_match( '/conformita_core_registro.* ORDER BY id ASC/is', (string) $sql ) ? 'SELECT 1 FROM tabella_inesistente' : $sql;
			}
		);

		$this->assertNotWPError( DatiPubblici::esame( $voce ), 'Precondizione: le altre letture riescono.' );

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
			$this->assertStringContainsString( '<a href="' . esc_url( (string) FilePubblici::indirizzo( (array) FilePubblici::di_adesso( DatiPubblici::esame( $voce ) ), '', $nodo ) ) . '">', $pagina, $nodo );
			$this->assertStringContainsString( 'Pubblicato in questa sezione il ' . wp_date( 'Y-m-d', DatiPubblici::esame( $voce )['aggiornato'] ), $pagina, $nodo );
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
		$dato                 = self::con_date_nuove( $dato, $voce, 1 );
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
		$this->assertSame( 'art.13-20200101-' . wp_date( 'Ymd', time() - DAY_IN_SECONDS * ( 1000 + ( $voce % 400 ) * 3 ) ) . '.json', $consegna['nome'], 'Il nome con le date del dato (TRASP-21).' );

		$intestazioni = DatiPubblici::intestazioni( $consegna['nome'] );

		$this->assertSame( 'application/json; charset=UTF-8', $intestazioni['Content-Type'] );
		$this->assertSame( 'nosniff', $intestazioni['X-Content-Type-Options'] );
		$this->assertSame( 'no-store', $intestazioni['Cache-Control'] );
		$this->assertSame( 'attachment; filename="' . $consegna['nome'] . '"', $intestazioni['Content-Disposition'] );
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

		$this->assertStringStartsWith( esc_html( DatiPubblici::descrivi( 'visibile' ) ) . '<br>File: art.13-', $cella( $visibile ) );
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

	/**
	 * Una copia del catalogo vero modificata, con i file che servono, e il motore puntato su di lei.
	 *
	 * @param callable              $modifica Modifica del catalogo.
	 * @param array<string, string> $altri    File da aggiungere.
	 */
	private function usa_catalogo( callable $modifica, array $altri = array() ): void {
		$origine  = dirname( \TrasparenzaPa\FILE_CATALOGO_SCHEMI );
		$cartella = get_temp_dir() . 'catalogo-' . wp_generate_password( 12, false );

		mkdir( $cartella );

		$this->cataloghi[] = $cartella;

		foreach ( (array) glob( $origine . '/*.json' ) as $file ) {
			copy( $file, $cartella . '/' . basename( $file ) );
		}

		foreach ( $altri as $nome => $contenuto ) {
			file_put_contents( $cartella . '/' . $nome, $contenuto ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- file temporaneo della prova.
		}

		$catalogo = $modifica( json_decode( (string) file_get_contents( $cartella . '/catalogo.json' ), true ) );

		file_put_contents( $cartella . '/catalogo.json', (string) wp_json_encode( $catalogo ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- file temporaneo della prova.

		SchedaVoce::fissa_file( $cartella . '/catalogo.json' );
	}

	/**
	 * Il catalogo vero con una seconda "1.0" dell'art. 13 approvata lo stesso giorno, in vigore dopo, con un altro contenuto.
	 */
	private function usa_catalogo_con_gemella(): void {
		$testo         = (string) file_get_contents( dirname( \TrasparenzaPa\FILE_CATALOGO_SCHEMI ) . '/art.13-v1.0.schema.json' );
		$schema        = json_decode( str_starts_with( $testo, "\xEF\xBB\xBF" ) ? substr( $testo, 3 ) : $testo, false );
		$schema->title = $schema->title . ' (ripubblicato)';
		$gemella       = (string) wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		$impronta      = CatalogoSchemi::impronta_contenuto( $gemella );

		$this->usa_catalogo(
			static function ( array $c ) use ( $impronta ): array {
				$c['schemi'][] = array(
					'obbligo'       => 'art_13',
					'versione'      => '1.0',
					'approvato_il'  => '2026-06-10',
					'in_vigore_dal' => '2026-06-11',
					'file'          => 'art.13-v1.0-bis.schema.json',
					'impronta'      => $impronta,
					'fonte'         => array(
						'titolo'        => 'Schema art. 13 ripubblicato con lo stesso numero',
						'indirizzo'     => 'https://schemi.esempio.invalid/',
						'consultato_il' => '2026-12-01',
					),
				);

				return $c;
			},
			array( 'art.13-v1.0-bis.schema.json' => $gemella )
		);
	}

	/**
	 * Una voce compilata prima dell'impronta: codice di prima, numero e data.
	 *
	 * @return int
	 */
	private function voce_col_codice_di_prima(): int {
		$voce = (int) self::factory()->post->create(
			array(
				'post_type'   => TIPO_VOCE,
				'post_status' => 'draft',
				'post_title'  => 'Compilata prima',
			)
		);

		add_post_meta( $voce, SchedaVoce::META_OBBLIGO, 'art_13', true );
		add_post_meta( $voce, SchedaVoce::META_VERSIONE, '1.0@2026-06-10', true );

		$this->salva_dato( $voce, self::dato_inviato() );
		$this->assertTrue( SchedaVoce::esito( $voce )['conforme'], 'Il codice di prima si legge finche la versione e una.' );

		return $voce;
	}

	/**
	 * T-193: una voce con il codice di prima resta com'e e si pubblica, finche il codice indica una sola versione.
	 */
	public function test_t193_codice_di_prima(): void {
		$voce = $this->voce_col_codice_di_prima();

		$this->porta( $voce, StatoDato::VALIDATO );
		$this->assertTrue( conformita_core_imposta_fine_pubblicazione( $voce, '2099-12-31' ) );
		wp_publish_post( $voce );

		$this->assertSame( 'visibile', DatiPubblici::esame( $voce )['codice'] );
		$this->assertSame( array( '1.0@2026-06-10' ), get_post_meta( $voce, SchedaVoce::META_VERSIONE, false ), 'Il codice salvato non si riscrive.' );
		$pagina = self::pagina( 'articolazione_uffici' );

		$this->assertStringContainsString( esc_html( 'versione 1.0 del 2026-06-10.' ), $pagina );
		$this->assertStringContainsString( '<th scope="row">Denominazione ufficio</th>', $pagina, 'Il dato si legge con le etichette del suo schema.' );
		$this->assertStringContainsString( 'name="' . SchedaVoce::CAMPO_DATO . '[orgPubblicheAmministrazioni][organi][0][denominazione]"', SchedaVoce::riquadro( get_post( $voce ) ), 'Il modulo si mostra con i campi del suo schema.' );

		// Lo stesso dato salvato di nuovo non cambia ne il codice ne lo stato.
		$this->salva_dato( $voce, self::dato_inviato() );
		$this->assertSame( array( '1.0@2026-06-10' ), get_post_meta( $voce, SchedaVoce::META_VERSIONE, false ) );
		$this->assertSame( StatoDato::VALIDATO, StatoDato::stato( $voce )['stato'] );

		// Una voce nuova prende il codice di adesso.
		$nuova = $this->voce();

		$this->assertSame( SchedaVoce::motore()->versione_in_vigore( 'art_13' ), get_post_meta( $nuova, SchedaVoce::META_VERSIONE, true ) );
		$this->assertMatchesRegularExpression( '/^2026-06-10#[0-9a-f]{16}$/', get_post_meta( $nuova, SchedaVoce::META_VERSIONE, true ) );
	}

	/**
	 * T-193: se il codice di prima indica due versioni, lo schema e da chiarire: non si modifica e non si pubblica.
	 */
	public function test_t193_schema_da_chiarire(): void {
		$voce    = $this->voce_col_codice_di_prima();
		$attuale = $this->voce();

		foreach ( array( $voce, $attuale ) as $id ) {
			$this->porta( $id, StatoDato::VALIDATO );
			$this->assertTrue( conformita_core_imposta_fine_pubblicazione( $id, '2099-12-31' ) );
			wp_publish_post( $id );
		}

		$dato_prima = get_post_meta( $voce, SchedaVoce::META_DATO, true );

		$this->usa_catalogo_con_gemella();

		$this->assertSame( 'da_chiarire', DatiPubblici::esame( $voce )['codice'] );
		$this->assertSame( 'visibile', DatiPubblici::esame( $attuale )['codice'], 'Con il codice di adesso la voce sa qual e la sua versione.' );
		$this->assertNull( DatiPubblici::consegna( $voce ) );

		$pagina = self::pagina( 'articolazione_uffici' );

		$this->assertStringNotContainsString( '<h3>Compilata prima</h3>', $pagina );
		$this->assertStringContainsString( '<h3>Uffici e dirigenti</h3>', $pagina );

		$riquadro = SchedaVoce::riquadro( get_post( $voce ) );

		$this->assertStringContainsString( 'trasparenza-schema-mancante', $riquadro );
		$this->assertStringContainsString( esc_html( 'Schema da chiarire' ), $riquadro );
		$this->assertSame( 0, substr_count( $riquadro, 'name="' . SchedaVoce::CAMPO_DATO ) );

		$dato                                       = self::dato_inviato();
		$dato['intestazione']['dataUltimaModifica'] = '23/05/2026';
		$this->salva_dato( $voce, $dato );

		$this->assertSame( $dato_prima, get_post_meta( $voce, SchedaVoce::META_DATO, true ), 'Il dato resta com\'e.' );
		$this->assertSame( array( '1.0@2026-06-10' ), get_post_meta( $voce, SchedaVoce::META_VERSIONE, false ) );

		ob_start();
		DatiPubblici::cella( DatiPubblici::COLONNA, $voce );
		$this->assertSame( esc_html( DatiPubblici::descrivi( 'da_chiarire' ) ), ob_get_clean() );
		$this->assertStringContainsString( 'schema da chiarire', DatiPubblici::descrivi( 'da_chiarire' ) );
	}

	/**
	 * T-194: un difetto dei file dell'art. 13 sospende solo quell'obbligo, e lo dice dove serve.
	 */
	public function test_t194_obbligo_sospeso(): void {
		$voce = $this->pubblicata();

		$this->usa_catalogo(
			static function ( array $c ): array {
				foreach ( $c['schemi'] as $indice => $schema ) {
					if ( 'art_13' === $schema['obbligo'] ) {
						$c['schemi'][ $indice ]['impronta'] = str_repeat( 'b', 64 );
					}
				}

				return $c;
			}
		);

		$motore = SchedaVoce::motore();

		$this->assertNotWPError( $motore, 'Il catalogo si carica.' );
		$this->assertSame( 'trasparenza_catalogo_impronta_diversa', $motore->catalogo()->sospeso( 'art_13' )->get_error_code() );
		$this->assertNotNull( $motore->versione_in_vigore( 'art_31' ), 'Gli altri obblighi restano in funzione.' );

		// Il pubblico vede che il modulo non e disponibile, e non il dato.
		$this->assertSame( 'sospeso', DatiPubblici::esame( $voce )['codice'] );
		$this->assertNull( DatiPubblici::consegna( $voce ) );

		$pagina = self::pagina( 'articolazione_uffici' );

		$this->assertStringContainsString( 'trasparenza-pa-indisponibile', $pagina );
		$this->assertStringNotContainsString( 'trasparenza-pa-dato', $pagina );
		$this->assertStringNotContainsString( 'trasparenza-pa-indisponibile', self::pagina( 'corte_dei_conti' ), 'L\'art. 31 non e sospeso.' );

		// La voce: niente modulo, il motivo, il dato non si tocca.
		$riquadro = SchedaVoce::riquadro( get_post( $voce ) );

		$this->assertStringContainsString( 'trasparenza-schema-mancante', $riquadro );
		$this->assertStringContainsString( esc_html( 'non è disponibile' ), $riquadro );
		$this->assertStringContainsString( esc_html( $motore->catalogo()->sospeso( 'art_13' )->get_error_message() ), $riquadro );
		$this->assertSame( 0, substr_count( $riquadro, 'name="' . SchedaVoce::CAMPO_DATO ) );

		// Una voce nuova non puo scegliere l'obbligo sospeso, ma gli altri si.
		$nuova  = (int) self::factory()->post->create( array( 'post_type' => TIPO_VOCE ) );
		$scelta = SchedaVoce::riquadro( get_post( $nuova ) );

		$this->assertStringNotContainsString( 'value="art_13"', $scelta );
		$this->assertStringContainsString( 'value="art_31"', $scelta );

		$this->invia( $nuova, array( SchedaVoce::CAMPO_OBBLIGO => 'art_13' ) );
		$this->assertSame( '', get_post_meta( $nuova, SchedaVoce::META_OBBLIGO, true ) );

		// Il contenuto che rimanda al modulo dice che il modulo e sospeso.
		$this->assertStringContainsString(
			esc_html( 'sospeso per un difetto nel catalogo' ),
			SchedaContenuto::avviso_modulo(
				array(
					'obbligo' => 'art_13',
					'nome'    => 'art. 13',
				)
			)
		);

		ob_start();
		DatiPubblici::cella( DatiPubblici::COLONNA, $voce );
		$this->assertSame( esc_html( DatiPubblici::descrivi( 'sospeso' ) ), ob_get_clean() );

		// L'avviso in bacheca, per chi amministra, con il motivo.
		ob_start();
		SchedaVoce::mostra_sospesi();
		$this->assertSame( '', ob_get_clean(), 'Chi valida non amministra il componente.' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		ob_start();
		SchedaVoce::mostra_sospesi();
		$avviso = (string) ob_get_clean();

		$this->assertStringContainsString( 'trasparenza-obbligo-sospeso', $avviso );
		$this->assertStringContainsString( esc_html( $motore->catalogo()->sospeso( 'art_13' )->get_error_message() ), $avviso );
		$this->assertSame( 1, substr_count( $avviso, 'trasparenza-obbligo-sospeso' ) );

		// Con il catalogo distribuito nessun avviso.
		SchedaVoce::azzera();

		ob_start();
		SchedaVoce::mostra_sospesi();
		$this->assertSame( '', ob_get_clean() );
	}

	/**
	 * T-195: l'inizio dell'impronta nel riquadro, e la data del testo quando due versioni hanno numero e data uguali.
	 */
	public function test_t195_impronta_e_testo_a_parole(): void {
		$voce   = $this->pubblicata();
		$codice = (string) get_post_meta( $voce, SchedaVoce::META_VERSIONE, true );

		$this->assertStringContainsString( 'trasparenza-impronta', SchedaVoce::riquadro( get_post( $voce ) ) );
		$this->assertStringContainsString( esc_html( 'Impronta dei file dello schema: ' . substr( $codice, 11 ) ), SchedaVoce::riquadro( get_post( $voce ) ) );
		$this->assertSame( substr( $codice, 11 ), substr( SchedaVoce::motore()->catalogo()->versione( 'art_13', $codice )['impronta'], 0, 16 ) );

		$this->usa_catalogo_con_gemella();

		$nuova = $this->pubblicata( 'Compilata con la gemella' );

		$this->assertNotSame( $codice, get_post_meta( $nuova, SchedaVoce::META_VERSIONE, true ), 'La voce nuova prende la versione in vigore, la gemella.' );

		$pagina = self::pagina( 'articolazione_uffici' );

		$this->assertStringContainsString( esc_html( 'versione 1.0 del 2026-06-10, testo del 2026-09-17.' ), $pagina, 'La versione di prima, con la data della Guida.' );
		$this->assertStringContainsString( esc_html( 'versione 1.0 del 2026-06-10, testo preso il 2026-12-01.' ), $pagina, 'La gemella, con il giorno in cui il file e stato preso.' );
		$this->assertStringContainsString( esc_html( 'versione 1.0 del 2026-06-10, testo del 2026-09-17.' ), SchedaVoce::riquadro( get_post( $voce ) ) );
	}

	/**
	 * Una voce su modulo con un esempio ufficiale, validata e pubblicata.
	 *
	 * @param string $file File dell'esempio.
	 * @return int
	 */
	private function pubblicata_da( string $file ): int {
		$testo = (string) file_get_contents( __DIR__ . '/dati/esempi-anac/' . $file );
		$dato  = json_decode( str_starts_with( $testo, "\xEF\xBB\xBF" ) ? substr( $testo, 3 ) : $testo, true );
		$voce  = (int) self::factory()->post->create(
			array(
				'post_type'   => TIPO_VOCE,
				'post_status' => 'draft',
				'post_title'  => $file,
			)
		);

		unset( $dato['$schema'] );

		$this->invia( $voce, array( SchedaVoce::CAMPO_OBBLIGO => str_starts_with( $file, 'art.31' ) ? 'art_31' : 'art_13' ) );
		$this->salva_dato( $voce, $dato );
		$this->assertTrue( SchedaVoce::esito( $voce )['conforme'], (string) wp_json_encode( SchedaVoce::esito( $voce ) ) );
		$this->porta( $voce, StatoDato::VALIDATO );
		$this->assertTrue( conformita_core_imposta_fine_pubblicazione( $voce, '2099-12-31' ) );
		wp_publish_post( $voce );
		$this->assertSame( 'publish', get_post_status( $voce ) );

		return $voce;
	}

	/**
	 * T-255: il dato su modulo riempie la sua voce, non quelle degli altri organi; una versione gia pubblicata conta.
	 */
	public function test_t255_voci_con_modulo(): void {
		$albero = PaginaPubblica::albero();
		$oiv    = 'nuclei_di_valutazione';
		$conti  = 'corte_dei_conti';

		update_option( StatiObbligo::OPZIONE, array_fill_keys( array( $oiv, $conti ), StatiObbligo::APPLICABILE ) );
		$this->assertSame(
			array(
				$oiv   => '',
				$conti => '',
			),
			VociVuote::elenco( $albero )
		);

		$atti = $this->pubblicata_da( 'art.31-oiv-YYYYMMDD-YYYYMMDD.v1.0.json' );

		$this->assertStringContainsString( 'trasparenza-pa-dato', self::pagina( $conti ), 'Precondizione: la pagina mostra il dato intero in ogni voce del modulo.' );
		$this->assertSame( array( $conti => VociVuote::DATO_DI_ALTRA_VOCE ), VociVuote::elenco( $albero ) );

		// Senza le regole che dicono di quale voce e il dato non si puo controllare.
		NomiFile::fissa_file( '/percorso/che/non/esiste.json' );
		$this->assertWPError( VociVuote::elenco( $albero ), 'Regole dei nomi illeggibili.' );
		NomiFile::azzera();
		ModelliCsv::fissa_file( '/percorso/che/non/esiste.json' );
		$this->assertWPError( VociVuote::elenco( $albero ), 'Corrispondenze dei modelli CSV illeggibili.' );
		ModelliCsv::azzera();
		$this->assertSame( array( $conti => VociVuote::DATO_DI_ALTRA_VOCE ), VociVuote::elenco( $albero ) );

		$this->pubblicata_da( 'art.31-cc-YYYYMMDD-YYYYMMDD.v1.0.json' );
		$this->assertSame( array(), VociVuote::elenco( $albero ) );

		// Il dato torna in bozza: resta la versione gia pubblicata, che il cittadino vede.
		$this->porta( $atti, StatoDato::BOZZA );
		$this->assertNotSame( 'visibile', DatiPubblici::esame( $atti )['codice'], 'Precondizione.' );
		$this->assertSame( array(), VociVuote::elenco( $albero ) );

		wp_update_post(
			array(
				'ID'            => $atti,
				'post_password' => 'segreta',
			)
		);
		$this->assertSame( array( $oiv => VociVuote::DATO_DI_ALTRA_VOCE ), VociVuote::elenco( $albero ) );
	}

	/**
	 * T-255: le voci di un modulo che ne copre piu di una, senza un modello proprio, valgono piene con il dato.
	 */
	public function test_t255_voce_senza_modello_proprio(): void {
		$albero = PaginaPubblica::albero();
		$voci   = array();

		foreach ( $albero->identificativi() as $voce ) {
			if ( 'art_13' === ( $albero->modulo( $voce )['obbligo'] ?? null ) && array() === $albero->figli( $voce ) ) {
				$voci[] = $voce;
			}
		}

		$this->assertGreaterThan( 1, count( $voci ), 'Precondizione.' );
		update_option( StatiObbligo::OPZIONE, array_fill_keys( $voci, StatiObbligo::APPLICABILE ) );
		$this->assertSame( $voci, array_keys( VociVuote::elenco( $albero ) ) );

		// Il dato di una società non ha righe in nessuna tabella: non si sa di quale voce sia, e nel dubbio vale.
		$this->pubblicata_da( 'art.13-se-YYYYMMDD-YYYYMMDD.v1.0.json' );
		$this->assertSame( array(), VociVuote::elenco( $albero ) );
	}

	/**
	 * T-255: modulo sospeso, la voce e vuota con il motivo; con un contenuto no. Modulo o versioni illeggibili: errore.
	 */
	public function test_t255_modulo_sospeso_e_guasti(): void {
		global $wpdb;

		$albero = PaginaPubblica::albero();
		$voce   = 'articolazione_uffici';

		update_option( StatiObbligo::OPZIONE, array( $voce => StatiObbligo::APPLICABILE ) );
		$this->pubblicata();
		$this->assertSame( array(), VociVuote::elenco( $albero ) );

		foreach ( array( TIPO_VOCE, $wpdb->prefix . 'trasparenza_pa_copie' ) as $parte ) {
			$wpdb->suppress_errors( true );
			add_filter(
				'query',
				static function ( $sql ) use ( $parte ) {
					$sql = (string) $sql;

					return 0 === strpos( $sql, 'SELECT' ) && str_contains( $sql, $parte ) ? 'SELECT 1 FROM tabella_inesistente' : $sql;
				}
			);
			$this->assertWPError( VociVuote::elenco( $albero ), $parte );
			remove_all_filters( 'query' );
			$wpdb->suppress_errors( false );
		}

		$this->usa_catalogo(
			static function ( array $c ): array {
				foreach ( $c['schemi'] as $indice => $schema ) {
					if ( 'art_13' === $schema['obbligo'] ) {
						$c['schemi'][ $indice ]['impronta'] = str_repeat( 'b', 64 );
					}
				}

				return $c;
			}
		);
		$this->assertSame( array( $voce => VociVuote::MODULO_SOSPESO ), VociVuote::elenco( $albero ) );

		$contenuto = (int) self::factory()->post->create(
			array(
				'post_type'   => TIPO_CONTENUTO,
				'post_status' => 'publish',
			)
		);
		add_post_meta( $contenuto, SchedaContenuto::META_COLLOCAZIONE, $voce );
		$this->assertTrue( conformita_core_imposta_fine_pubblicazione( $contenuto, '2099-12-31' ) );
		$this->assertSame( array(), VociVuote::elenco( $albero ) );

		wp_delete_post( $contenuto, true );
		SchedaVoce::fissa_file( '/percorso/che/non/esiste.json' );
		$this->assertWPError( VociVuote::elenco( $albero ), 'Catalogo illeggibile.' );
	}
}
