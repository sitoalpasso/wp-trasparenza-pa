<?php
/**
 * Prove della segnalazione al responsabile della trasparenza: righe T-182..T-186.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa\Tests;

use TrasparenzaPa\Avvio;
use TrasparenzaPa\Blocco;
use TrasparenzaPa\Installazione;
use TrasparenzaPa\Permessi;
use TrasparenzaPa\Responsabile;
use TrasparenzaPa\RuoliRedazione;
use TrasparenzaPa\SchedaVoce;
use TrasparenzaPa\SchermataResponsabile;
use TrasparenzaPa\SegnalazioneResponsabile;
use TrasparenzaPa\StatoDato;
use TrasparenzaPa\TipoVoce;
use WP_UnitTestCase;

use const TrasparenzaPa\OPZIONE_VERSIONE;
use const TrasparenzaPa\SEZIONE;
use const TrasparenzaPa\TIPO_VOCE;

/**
 * Traccia, posta e bacheca della segnalazione nei due stati di difformità.
 */
class SegnalazioneResponsabileTest extends WP_UnitTestCase {

	use AmbienteTrasparenza;

	/**
	 * Responsabile della validazione.
	 *
	 * @var int
	 */
	private $validatore;

	/**
	 * Amministratore del sito.
	 *
	 * @var int
	 */
	private $amministratore;

	/**
	 * Tipo registrato, ruoli nati, responsabile indicato, validatore corrente.
	 */
	public function set_up(): void {
		parent::set_up();

		if ( ! TipoVoce::registrato() ) {
			\Conformita_Core_Tipi::azzera();
			TipoVoce::azzera();

			if ( ! Avvio::registrata() ) {
				\Conformita_Core_Sezioni::azzera();
				Avvio::azzera();
				update_option( 'active_plugins', array( plugin_basename( \TrasparenzaPa\FILE_PRINCIPALE ) ) );
				Avvio::esegui();
			}

			$this->assertTrue( TipoVoce::registra() );
		}

		delete_option( OPZIONE_VERSIONE );
		Installazione::aggiorna_se_serve();

		$this->validatore     = self::factory()->user->create(
			array(
				'role'         => RuoliRedazione::VALIDATORE,
				'display_name' => 'Chi Valida',
			)
		);
		$this->amministratore = self::factory()->user->create( array( 'role' => 'administrator' ) );

		update_option(
			Responsabile::OPZIONE,
			array(
				'nome'     => 'Responsabile di prova',
				'email'    => 'responsabile@example.org',
				'telefono' => '',
				'nomina'   => '',
			)
		);

		reset_phpmailer_instance();
		wp_set_current_user( $this->validatore );
	}

	/**
	 * Niente filtri lasciati, blocco libero.
	 */
	public function tear_down(): void {
		remove_all_filters( 'query' );
		remove_all_filters( 'pre_wp_mail' );
		Blocco::rilascia();
		reset_phpmailer_instance();

		parent::tear_down();
	}

	/**
	 * Una voce con un dato conforme, con un valore riconoscibile.
	 *
	 * @param string $titolo Titolo della voce.
	 * @return int
	 */
	private function voce( string $titolo = 'Voce di prova' ): int {
		$voce  = (int) self::factory()->post->create(
			array(
				'post_type'   => TIPO_VOCE,
				'post_status' => 'draft',
				'post_title'  => $titolo,
			)
		);
		$testo = (string) wp_json_encode( self::con_date_nuove( array( 'a' => 'VALORE-DEL-DATO' ), $voce ), JSON_UNESCAPED_SLASHES );

		update_post_meta( $voce, SchedaVoce::META_OBBLIGO, 'art_13' );
		update_post_meta( $voce, SchedaVoce::META_VERSIONE, '1.0@2026-06-10' );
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

		return $voce;
	}

	/**
	 * Un passaggio come lo manda il riquadro.
	 *
	 * @param int    $voce   Voce.
	 * @param string $stato  Stato scelto.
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
	 * Le voci del registro di una voce per un'operazione, in ordine di scrittura.
	 *
	 * @param int    $voce   Voce.
	 * @param string $azione Operazione.
	 * @return array<int, array<string, mixed>>
	 */
	private function tracce( int $voce, string $azione ): array {
		$tracce = conformita_core_voci_registro(
			array(
				'sezione'   => SEZIONE,
				'contenuto' => $voce,
				'azione'    => $azione,
			)
		);

		$this->assertIsArray( $tracce );

		return $tracce;
	}

	/**
	 * La posta mandata finora.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function posta(): array {
		return tests_retrieve_phpmailer_instance()->mock_sent;
	}

	/**
	 * Fa fallire le scritture nel registro che contengono un testo.
	 *
	 * @param string $testo Testo che riconosce la scrittura.
	 */
	private function registro_che_rifiuta( string $testo ): void {
		global $wpdb;

		$tabella = $wpdb->prefix . 'conformita_core_registro';

		$wpdb->suppress_errors( true );
		add_filter(
			'query',
			static function ( $sql ) use ( $tabella, $testo ) {
				$sql = (string) $sql;

				return 0 === strpos( ltrim( $sql ), 'INSERT INTO `' . $tabella . '`' ) && str_contains( $sql, $testo ) ? 'INSERT INTO `' . $tabella . '_inesistente` VALUES (1)' : $sql;
			}
		);
	}

	/**
	 * Fa fallire le letture che contengono un testo.
	 *
	 * @param string $inizio Inizio della lettura.
	 * @param string $testo  Testo che la riconosce.
	 */
	private function guasta_lettura( string $inizio, string $testo ): void {
		global $wpdb;

		$wpdb->suppress_errors( true );
		add_filter(
			'query',
			static function ( $sql ) use ( $inizio, $testo ) {
				$sql = (string) $sql;

				return 0 === strpos( ltrim( $sql ), $inizio ) && str_contains( $sql, $testo ) ? 'SELECT 1 FROM tabella_inesistente_per_prova' : $sql;
			}
		);
	}

	/**
	 * T-182: la segnalazione nasce con i due stati di difformità, legata al passaggio.
	 */
	public function test_t182_quando_nasce(): void {
		$voce = $this->voce();

		$this->assertSame( 'salvato', $this->passa( $voce, StatoDato::VALIDATO )['codice'] );
		$this->assertCount( 0, $this->tracce( $voce, SegnalazioneResponsabile::AZIONE_REGISTRO ), 'Validato: nessuna segnalazione.' );

		$this->assertSame( 'salvato', $this->passa( $voce, StatoDato::PROVVISORIO, 'Manca marzo.' )['codice'] );
		$segnalazioni = $this->tracce( $voce, SegnalazioneResponsabile::AZIONE_REGISTRO );
		$passaggi     = $this->tracce( $voce, StatoDato::AZIONE_REGISTRO );
		$this->assertCount( 1, $segnalazioni );
		$this->assertSame( (int) end( $passaggi )['id'], (int) $segnalazioni[0]['riferimento'] );
		$this->assertSame( StatoDato::PROVVISORIO, $segnalazioni[0]['dettagli']['stato'] );
		$this->assertSame( 'Manca marzo.', $segnalazioni[0]['dettagli']['motivo'] );
		$this->assertSame( '1.0@2026-06-10', $segnalazioni[0]['dettagli']['versione'] );
		$this->assertSame( StatoDato::stato( $voce )['firma'], $segnalazioni[0]['dettagli']['firma'] );
		$this->assertSame( $this->validatore, (int) $segnalazioni[0]['utente'] );

		// Lo stesso stato con un altro motivo: una segnalazione nuova.
		$this->passa( $voce, StatoDato::PROVVISORIO, 'Mancano marzo e aprile.' );
		$this->assertCount( 2, $this->tracce( $voce, SegnalazioneResponsabile::AZIONE_REGISTRO ) );

		$this->passa( $voce, StatoDato::NON_PUBBLICABILE, 'Dati di un altro ufficio.' );
		$this->assertCount( 3, $this->tracce( $voce, SegnalazioneResponsabile::AZIONE_REGISTRO ) );

		$this->passa( $voce, StatoDato::BOZZA );
		$this->assertCount( 3, $this->tracce( $voce, SegnalazioneResponsabile::AZIONE_REGISTRO ), 'Ritorno in bozza: nessuna segnalazione.' );
		$this->assertCount( 3, $this->posta(), 'Una posta per segnalazione.' );
	}

	/**
	 * T-183: [guasto] senza la segnalazione registrata lo stato non cambia e la posta non parte.
	 */
	public function test_t183_senza_traccia_niente_stato(): void {
		$voce = $this->voce();

		$this->registro_che_rifiuta( SegnalazioneResponsabile::AZIONE_REGISTRO );
		$esito = $this->passa( $voce, StatoDato::NON_PUBBLICABILE, 'Dati sbagliati.' );
		remove_all_filters( 'query' );

		$this->assertSame( 'registro', $esito['codice'] );
		$this->assertStringContainsString( 'segnalazione', $esito['messaggio'] );
		$this->assertSame( StatoDato::BOZZA, StatoDato::stato( $voce )['stato'] );
		$this->assertCount( 0, $this->posta() );
		$this->assertSame( array(), get_post_meta( $voce, StatoDato::META, false ) );
	}

	/**
	 * T-184: la posta al responsabile: destinatario, oggetto fisso, corpo senza il dato, esito registrato.
	 */
	public function test_t184_posta(): void {
		$voce = $this->voce( "Bandi <b>di</b>\r\nBcc: altri@example.org" );

		// La posta parte con il blocco libero, visto da un'altra connessione.
		global $wpdb;

		list( $host, $porta, $socket ) = $wpdb->parse_db_host( DB_HOST );

		$altra = mysqli_init(); // phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_init -- serve una seconda connessione, che $wpdb non offre.
		$this->assertTrue( $altra->real_connect( (string) $host, DB_USER, DB_PASSWORD, DB_NAME, $porta ? (int) $porta : null, $socket ? (string) $socket : null ) );

		$libero = null;
		add_filter(
			'pre_wp_mail',
			static function ( $risposta ) use ( &$libero, $altra ) {
				$libero = '1' === (string) $altra->query( "SELECT IS_FREE_LOCK('" . $altra->real_escape_string( Blocco::nome() ) . "')" )->fetch_row()[0];

				return $risposta;
			}
		);

		// Un altro plugin che fa uscire tutta la posta come HTML.
		$html = static function () {
			return 'text/html';
		};
		add_filter( 'wp_mail_content_type', $html );

		$esito = $this->passa( $voce, StatoDato::NON_PUBBLICABILE, "Righe <i>sbagliate</i>\nseconda riga" );
		$this->assertSame( 'text/plain', tests_retrieve_phpmailer_instance()->ContentType, 'La posta esce in testo semplice anche con il filtro degli altri.' );
		$this->assertSame( 'text/html', apply_filters( 'wp_mail_content_type', 'text/plain' ), 'Il filtro proprio si toglie subito dopo.' );
		remove_filter( 'wp_mail_content_type', $html );
		$this->assertSame( 'salvato', $esito['codice'] );
		$this->assertStringContainsString( 'consegnata al server di posta', $esito['messaggio'] );
		$altra->close();
		$this->assertTrue( $libero, 'La posta parte dopo aver lasciato il blocco.' );

		$posta = $this->posta();
		$this->assertCount( 1, $posta );
		$this->assertSame( 'responsabile@example.org', $posta[0]['to'][0][0] );
		$this->assertStringNotContainsString( "\n", $posta[0]['subject'] );
		$this->assertStringNotContainsString( "\r", $posta[0]['subject'] );
		$this->assertStringNotContainsString( '<', $posta[0]['subject'] );
		$this->assertStringNotContainsString( 'sbagliate', $posta[0]['subject'], 'Il motivo non va nell\'oggetto.' );
		$this->assertStringContainsString( 'Bandi di Bcc: altri@example.org', $posta[0]['subject'] );
		$this->assertStringNotContainsString( 'altri@example.org', implode( ' ', array_column( $posta[0]['to'], 0 ) ) );
		$this->assertStringContainsString( "Righe sbagliate\nseconda riga", str_replace( "\r\n", "\n", $posta[0]['body'] ) );
		$this->assertStringContainsString( 'Non pubblicabile', $posta[0]['body'] );
		$this->assertStringContainsString( 'Chi Valida', $posta[0]['body'] );
		$this->assertStringContainsString( '1.0@2026-06-10', $posta[0]['body'] );
		$this->assertStringContainsString( 'post.php?post=' . $voce . '&action=edit', $posta[0]['body'] );
		$this->assertStringNotContainsString( 'VALORE-DEL-DATO', $posta[0]['body'], 'Nessun valore del dato.' );

		$segnalazione = $this->tracce( $voce, SegnalazioneResponsabile::AZIONE_REGISTRO )[0];
		$invii        = $this->tracce( $voce, SegnalazioneResponsabile::AZIONE_INVIO );
		$this->assertCount( 1, $invii );
		$this->assertSame( (int) $segnalazione['id'], (int) $invii[0]['riferimento'] );
		$this->assertSame( SegnalazioneResponsabile::CONSEGNATA, $invii[0]['dettagli']['esito'] );
	}

	/**
	 * T-184: [guasto] posta rifiutata, responsabile senza indirizzo, dati del responsabile illeggibili.
	 */
	public function test_t184_posta_che_non_parte(): void {
		$casi = array(
			SegnalazioneResponsabile::NON_CONSEGNATA  => function () {
				add_filter( 'pre_wp_mail', '__return_false' );
			},
			SegnalazioneResponsabile::SENZA_INDIRIZZO => function () {
				delete_option( Responsabile::OPZIONE );
			},
			SegnalazioneResponsabile::INDIRIZZO_ILLEGGIBILE => function () {
				$this->guasta_lettura( 'SELECT option_value', Responsabile::OPZIONE );
			},
		);

		// Le frasi attese scritte qui, non ricavate dal codice che si prova.
		$frasi = array(
			SegnalazioneResponsabile::NON_CONSEGNATA  => 'il server di posta del sito non ha accettato il messaggio',
			SegnalazioneResponsabile::SENZA_INDIRIZZO => 'il responsabile non è indicato nella sezione',
			SegnalazioneResponsabile::INDIRIZZO_ILLEGGIBILE => 'i dati del responsabile non si sono potuti leggere',
		);

		foreach ( $casi as $atteso => $guasto ) {
			$voce = $this->voce();
			$guasto();
			$esito = $this->passa( $voce, StatoDato::PROVVISORIO, 'Lieve.' );
			remove_all_filters( 'query' );
			remove_all_filters( 'pre_wp_mail' );

			$this->assertSame( 'salvato', $esito['codice'], $atteso . ': la posta che non parte non annulla lo stato.' );
			$this->assertSame( StatoDato::PROVVISORIO, StatoDato::stato( $voce )['stato'] );
			$this->assertStringContainsString( $frasi[ $atteso ], $esito['messaggio'], $atteso );
			$this->assertSame( $atteso, $this->tracce( $voce, SegnalazioneResponsabile::AZIONE_INVIO )[0]['dettagli']['esito'] );
		}

		$this->assertCount( 0, $this->posta() );
	}

	/**
	 * T-185: la bacheca elenca le voci difformi di adesso, con l'esito della posta dello stato di adesso.
	 */
	public function test_t185_bacheca(): void {
		$prima   = $this->voce( 'Prima voce' );
		$seconda = $this->voce( 'Seconda voce' );
		$terza   = $this->voce( 'Terza voce' );

		$this->passa( $prima, StatoDato::NON_PUBBLICABILE, 'Uno.' );
		$this->passa( $seconda, StatoDato::PROVVISORIO, 'Due.' );
		$this->passa( $terza, StatoDato::VALIDATO );

		wp_set_current_user( $this->amministratore );
		$this->assertTrue( current_user_can( Permessi::AMMINISTRAZIONE ) );

		$elenco = SegnalazioneResponsabile::elenco();
		$this->assertSame( array( $prima, $seconda ), array_column( $elenco, 'voce' ) );
		$this->assertSame( array( SegnalazioneResponsabile::CONSEGNATA, SegnalazioneResponsabile::CONSEGNATA ), array_column( $elenco, 'posta' ) );

		$avviso = SegnalazioneResponsabile::avviso();
		$this->assertStringContainsString( '2 voci', $avviso );
		$this->assertStringContainsString( 'Prima voce', $avviso );
		$this->assertStringNotContainsString( 'Terza voce', $avviso );
		$this->assertStringContainsString( 'consegnata al server di posta', $avviso );

		// Un nuovo motivo con la posta rifiutata: conta l'esito dello stato di adesso, non quello vecchio.
		wp_set_current_user( $this->validatore );
		add_filter( 'pre_wp_mail', '__return_false' );
		$this->passa( $prima, StatoDato::NON_PUBBLICABILE, 'Uno, corretto.' );
		remove_all_filters( 'pre_wp_mail' );
		$this->assertSame( SegnalazioneResponsabile::NON_CONSEGNATA, SegnalazioneResponsabile::elenco()[0]['posta'] );

		// Una segnalazione piu nuova di uno stato mai scritto non copre quella di adesso.
		conformita_core_registra_voce(
			array(
				'sezione'   => SEZIONE,
				'contenuto' => $prima,
				'azione'    => SegnalazioneResponsabile::AZIONE_REGISTRO,
				'dettagli'  => array( 'firma' => 'di-uno-stato-mai-scritto' ),
			)
		);
		$this->assertSame( SegnalazioneResponsabile::NON_CONSEGNATA, SegnalazioneResponsabile::elenco()[0]['posta'] );

		// Lo stesso stato di prima, tornato dopo una bozza: conta la segnalazione piu recente.
		wp_set_current_user( $this->validatore );
		$this->passa( $seconda, StatoDato::BOZZA );
		$this->passa( $seconda, StatoDato::PROVVISORIO, 'Due.' );
		$this->passa( $seconda, StatoDato::BOZZA );
		add_filter( 'pre_wp_mail', '__return_false' );
		$this->passa( $seconda, StatoDato::PROVVISORIO, 'Due.' );
		remove_all_filters( 'pre_wp_mail' );
		$this->assertSame( SegnalazioneResponsabile::NON_CONSEGNATA, SegnalazioneResponsabile::elenco()[1]['posta'] );

		// Il dato torna validato: la voce esce da sola.
		$this->passa( $seconda, StatoDato::VALIDATO );
		$this->assertSame( array( $prima ), array_column( SegnalazioneResponsabile::elenco(), 'voce' ) );

		// Uno stato scritto a mano, senza segnalazione: si dice.
		update_post_meta(
			$terza,
			StatoDato::META,
			wp_slash(
				(string) wp_json_encode(
					array(
						'stato'    => StatoDato::NON_PUBBLICABILE,
						'motivo'   => 'x',
						'impronta' => SchedaVoce::impronta( (string) get_post_meta( $terza, SchedaVoce::META_DATO, true ) ),
						'versione' => '1.0@2026-06-10',
					)
				)
			)
		);
		$this->assertSame( 'nessuna', SegnalazioneResponsabile::elenco()[1]['posta'] );

		// Chi non amministra la sezione non vede l'avviso.
		$this->assertSame( '', SegnalazioneResponsabile::avviso() );
	}

	/**
	 * T-185: [guasto] letture fallite: si dicono, non valgono come "nessuna segnalazione".
	 */
	public function test_t185_letture_fallite(): void {
		global $wpdb;

		$voce = $this->voce();
		$this->passa( $voce, StatoDato::NON_PUBBLICABILE, 'Uno.' );
		wp_set_current_user( $this->amministratore );

		$this->guasta_lettura( 'SELECT DISTINCT p.ID', StatoDato::META );
		$this->assertWPError( SegnalazioneResponsabile::elenco() );
		$this->assertStringContainsString( 'trasparenza-segnalazioni-illeggibili', SegnalazioneResponsabile::avviso() );
		remove_all_filters( 'query' );

		$this->guasta_lettura( 'SELECT meta_value', StatoDato::META );
		$this->assertSame( 'illeggibile', SegnalazioneResponsabile::elenco()[0]['posta'] );
		remove_all_filters( 'query' );

		$this->guasta_lettura( 'SELECT', $wpdb->prefix . 'conformita_core_registro' );
		$this->assertSame( 'illeggibile', SegnalazioneResponsabile::elenco()[0]['posta'] );
		remove_all_filters( 'query' );

		// Si legge la segnalazione ma non il suo invio.
		$this->guasta_lettura( 'SELECT', "'" . SegnalazioneResponsabile::AZIONE_INVIO . "'" );
		$this->assertSame( 'illeggibile', SegnalazioneResponsabile::elenco()[0]['posta'] );
		remove_all_filters( 'query' );

		$this->assertSame( SegnalazioneResponsabile::CONSEGNATA, SegnalazioneResponsabile::elenco()[0]['posta'] );
	}

	/**
	 * T-186: responsabile non indicato: il passaggio si fa e la bacheca invita a indicarlo; l'avviso solo su bacheca ed elenco.
	 */
	public function test_t186_responsabile_non_indicato_e_schermate(): void {
		delete_option( Responsabile::OPZIONE );

		$voce = $this->voce();
		$this->assertSame( 'salvato', $this->passa( $voce, StatoDato::NON_PUBBLICABILE, 'Uno.' )['codice'] );

		wp_set_current_user( $this->amministratore );
		$avviso = SegnalazioneResponsabile::avviso();
		$this->assertStringContainsString( 'trasparenza-posta-' . SegnalazioneResponsabile::SENZA_INDIRIZZO, $avviso );
		$this->assertStringContainsString( 'page=' . SchermataResponsabile::PAGINA, $avviso );

		foreach ( array(
			'dashboard'         => true,
			'edit-' . TIPO_VOCE => true,
			'edit-post'         => false,
		) as $schermata => $atteso ) {
			set_current_screen( $schermata );
			$testo = $this->avvisi_in_bacheca();

			if ( $atteso ) {
				$this->assertStringContainsString( 'trasparenza-segnalazioni', $testo, $schermata );
			} else {
				$this->assertStringNotContainsString( 'trasparenza-segnalazioni', $testo, $schermata );
			}
		}
	}
}
