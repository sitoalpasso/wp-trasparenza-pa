<?php
/**
 * Prove degli stati del dato su modulo: righe T-177..T-181.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa\Tests;

use DOMDocument;
use DOMXPath;
use TrasparenzaPa\Avvio;
use TrasparenzaPa\Blocco;
use TrasparenzaPa\Installazione;
use TrasparenzaPa\RuoliRedazione;
use TrasparenzaPa\SchedaVoce;
use TrasparenzaPa\StatoDato;
use TrasparenzaPa\TipoVoce;
use WP_UnitTestCase;

use const TrasparenzaPa\OPZIONE_VERSIONE;
use const TrasparenzaPa\SEZIONE;
use const TrasparenzaPa\TIPO_CONTENUTO;
use const TrasparenzaPa\TIPO_VOCE;

/**
 * Quattro stati, chi li cambia, la traccia di ogni passaggio.
 */
class StatoDatoTest extends WP_UnitTestCase {

	use AmbienteTrasparenza;

	/**
	 * Responsabile della validazione.
	 *
	 * @var int
	 */
	private $validatore;

	/**
	 * Redattore della trasparenza.
	 *
	 * @var int
	 */
	private $redattore;

	/**
	 * Tipo registrato, ruoli nati, validatore corrente.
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
		SchedaVoce::azzera();

		$this->validatore = self::factory()->user->create( array( 'role' => RuoliRedazione::VALIDATORE ) );
		$this->redattore  = self::factory()->user->create( array( 'role' => RuoliRedazione::REDATTORE ) );

		wp_set_current_user( $this->validatore );
	}

	/**
	 * Niente filtri lasciati, invio vuoto, blocco libero.
	 */
	public function tear_down(): void {
		remove_all_filters( 'query' );
		$_POST = array();
		Blocco::rilascia();
		SchedaVoce::azzera();

		parent::tear_down();
	}

	/**
	 * Una voce con un dato gia controllato, scritto direttamente.
	 *
	 * @param string $testo    Dato in JSON.
	 * @param bool   $conforme Esito del controllo.
	 * @param string $versione Codice della versione dello schema.
	 * @return int
	 */
	private function voce( string $testo = '{"a":1}', bool $conforme = true, string $versione = '1.0@2026-06-10' ): int {
		$voce = (int) self::factory()->post->create(
			array(
				'post_type'   => TIPO_VOCE,
				'post_status' => 'draft',
				'post_title'  => 'Voce di prova',
			)
		);

		update_post_meta( $voce, SchedaVoce::META_OBBLIGO, 'art_13' );
		update_post_meta( $voce, SchedaVoce::META_VERSIONE, $versione );
		update_post_meta( $voce, SchedaVoce::META_DATO, wp_slash( $testo ) );
		update_post_meta(
			$voce,
			SchedaVoce::META_ESITO,
			array(
				'impronta'  => SchedaVoce::impronta( $testo ),
				'conforme'  => $conforme,
				'messaggio' => '',
				'difetti'   => array(),
			)
		);

		return $voce;
	}

	/**
	 * Una richiesta come la manda il riquadro, con la partenza mostrata adesso.
	 *
	 * @param int         $voce     Voce.
	 * @param string      $stato    Stato scelto.
	 * @param string      $motivo   Motivo.
	 * @param string|null $partenza Partenza; nulla per quella di adesso.
	 * @param string|null $nonce    Nonce; nullo per uno valido.
	 * @return array<string, string>
	 */
	private function richiesta( int $voce, string $stato, string $motivo = '', ?string $partenza = null, ?string $nonce = null ): array {
		$attuale = StatoDato::stato( $voce );

		return array(
			StatoDato::CAMPO_NONCE           => $nonce ?? wp_create_nonce( StatoDato::azione_nonce( $voce ) ),
			StatoDato::CAMPO                 => $stato,
			StatoDato::CAMPO_MOTIVO          => $motivo,
			StatoDato::CAMPO_PARTENZA        => $partenza ?? ( is_array( $attuale ) ? $attuale['firma'] : '' ),
			StatoDato::CAMPO_MOSTRATO        => is_array( $attuale ) ? $attuale['stato'] : '',
			StatoDato::CAMPO_MOTIVO_MOSTRATO => is_array( $attuale ) ? $attuale['motivo'] : '',
		);
	}

	/**
	 * I passaggi di stato nel registro del componente comune, per una voce.
	 *
	 * @param int $voce Voce.
	 * @return array<int, array<string, mixed>>
	 */
	private function tracce( int $voce ): array {
		$tracce = array();

		foreach ( conformita_core_voci_registro(
			array(
				'sezione' => SEZIONE,
				'azione'  => StatoDato::AZIONE_REGISTRO,
			)
		) as $traccia ) {
			if ( (int) ( $traccia['contenuto'] ?? 0 ) === $voce ) {
				$tracce[] = $traccia;
			}
		}

		return $tracce;
	}

	/**
	 * Fa fallire la lettura diretta di un metadato, e solo quella.
	 *
	 * @param string $chiave Chiave del metadato.
	 */
	private function guasta_lettura( string $chiave ): void {
		global $wpdb;

		$wpdb->suppress_errors( true );
		add_filter(
			'query',
			static function ( $sql ) use ( $wpdb, $chiave ) {
				$sql = (string) $sql;

				return 0 === strpos( $sql, "SELECT meta_value FROM {$wpdb->postmeta}" ) && str_contains( $sql, "'" . $chiave . "'" )
					? 'SELECT meta_value FROM ' . $wpdb->postmeta . '_inesistente'
					: $sql;
			}
		);
	}

	/**
	 * Fa fallire le scritture nel registro del componente comune.
	 */
	private function registro_che_rifiuta(): void {
		global $wpdb;

		$tabella = $wpdb->prefix . 'conformita_core_registro';

		$wpdb->suppress_errors( true );
		add_filter(
			'query',
			static function ( $sql ) use ( $tabella ) {
				return 0 === strpos( ltrim( (string) $sql ), 'INSERT INTO `' . $tabella . '`' ) ? 'INSERT INTO `' . $tabella . '_inesistente` VALUES (1)' : $sql;
			}
		);
	}

	/**
	 * T-177: una voce mai validata e in bozza.
	 */
	public function test_t177_voce_mai_validata_in_bozza(): void {
		$stato = StatoDato::stato( $this->voce() );

		$this->assertSame( StatoDato::BOZZA, $stato['stato'] );
		$this->assertSame( '', $stato['motivo'] );
		$this->assertSame( array( 'bozza', 'validato', 'provvisorio', 'non_pubblicabile' ), StatoDato::STATI );
	}

	/**
	 * T-177: lo stato vale solo per il dato e la versione da cui e nato.
	 */
	public function test_t177_stato_legato_al_dato_e_alla_versione(): void {
		$voce = $this->voce();

		$this->assertSame( 'salvato', StatoDato::applica( $voce, $this->richiesta( $voce, StatoDato::VALIDATO ) )['codice'] );
		$this->assertSame( StatoDato::VALIDATO, StatoDato::stato( $voce )['stato'] );

		// Il dato cambia per un'altra strada: lo stato letto torna bozza da solo.
		update_post_meta( $voce, SchedaVoce::META_DATO, '{"a":2}' );
		$this->assertSame( StatoDato::BOZZA, StatoDato::stato( $voce )['stato'] );

		update_post_meta( $voce, SchedaVoce::META_DATO, '{"a":1}' );
		$this->assertSame( StatoDato::VALIDATO, StatoDato::stato( $voce )['stato'], 'Lo stesso dato di prima ritrova la sua validazione.' );

		// La voce passa a un'altra versione dello schema.
		update_post_meta( $voce, SchedaVoce::META_VERSIONE, '1.1@2027-01-01' );
		$this->assertSame( StatoDato::BOZZA, StatoDato::stato( $voce )['stato'] );
	}

	/**
	 * T-177: [attacco] uno stato conservato strano vale come bozza.
	 */
	public function test_t177_stato_conservato_strano(): void {
		$voce     = $this->voce();
		$impronta = SchedaVoce::impronta( '{"a":1}' );

		foreach ( array( 'pubblicato', '', 'VALIDATO' ) as $strano ) {
			update_post_meta(
				$voce,
				StatoDato::META,
				wp_slash(
					(string) wp_json_encode(
						array(
							'stato'    => $strano,
							'motivo'   => '',
							'impronta' => $impronta,
							'versione' => '1.0@2026-06-10',
						)
					)
				)
			);
			$this->assertSame( StatoDato::BOZZA, StatoDato::stato( $voce )['stato'], $strano );
		}

		foreach ( array( 'non json', '"validato"', '[]', '{"stato":["validato"]}' ) as $strano ) {
			update_post_meta( $voce, StatoDato::META, $strano );
			$this->assertSame( StatoDato::BOZZA, StatoDato::stato( $voce )['stato'], $strano );
		}
	}

	/**
	 * T-177: [guasto] lettura fallita o stato registrato due volte: un errore, non la bozza.
	 */
	public function test_t177_lettura_fallita_non_vale_come_bozza(): void {
		$voce = $this->voce();

		add_post_meta( $voce, StatoDato::META, '{}' );
		add_post_meta( $voce, StatoDato::META, '{}' );
		$this->assertWPError( StatoDato::stato( $voce ), 'Due righe.' );

		delete_post_meta( $voce, StatoDato::META );

		foreach ( array( StatoDato::META, SchedaVoce::META_DATO, SchedaVoce::META_VERSIONE ) as $chiave ) {
			$this->guasta_lettura( $chiave );
			$this->assertWPError( StatoDato::stato( $voce ), $chiave );
			remove_all_filters( 'query' );
		}
	}

	/**
	 * T-178: tutti i passaggi ammessi, ciascuno nel registro.
	 */
	public function test_t178_passaggi_e_registro(): void {
		$voce = $this->voce();

		$passi = array(
			array( StatoDato::VALIDATO, '' ),
			array( StatoDato::PROVVISORIO, 'Manca l\'aggiornamento di marzo.' ),
			array( StatoDato::NON_PUBBLICABILE, 'Dati di un altro ufficio.' ),
			array( StatoDato::VALIDATO, '' ),
			array( StatoDato::BOZZA, '' ),
		);
		$prima = StatoDato::BOZZA;

		foreach ( $passi as list( $stato, $motivo ) ) {
			$esito = StatoDato::applica( $voce, $this->richiesta( $voce, $stato, $motivo ) );

			$this->assertSame( 'salvato', $esito['codice'], $stato . ': ' . $esito['messaggio'] );
			$this->assertSame( $stato, StatoDato::stato( $voce )['stato'] );
			$this->assertSame( $motivo, StatoDato::stato( $voce )['motivo'] );

			$ultima = array_slice( $this->tracce( $voce ), -1 )[0];

			$this->assertSame( $prima, $ultima['dettagli']['prima'] );
			$this->assertSame( $stato, $ultima['dettagli']['dopo'] );
			$this->assertSame( $motivo, $ultima['dettagli']['motivo'] );
			$this->assertSame( '1.0@2026-06-10', $ultima['dettagli']['versione'] );
			$this->assertSame( $this->validatore, (int) $ultima['utente'] );

			$prima = $stato;
		}

		$this->assertCount( 5, $this->tracce( $voce ) );

		// Lo stesso stato con lo stesso motivo: niente cambia, niente traccia.
		$this->assertSame( 'invariato', StatoDato::applica( $voce, $this->richiesta( $voce, StatoDato::BOZZA ) )['codice'] );
		$this->assertCount( 5, $this->tracce( $voce ) );

		// Il motivo perde i marcatori e gli spazi in eccesso.
		StatoDato::applica( $voce, $this->richiesta( $voce, StatoDato::NON_PUBBLICABILE, '  <b>Dati</b> <script>x()</script>sbagliati  ' ) );
		$this->assertSame( 'Dati sbagliati', StatoDato::stato( $voce )['motivo'] );
	}

	/**
	 * T-178: l'amministratore valida, il redattore no.
	 */
	public function test_t178_chi_puo_validare(): void {
		$voce = $this->voce();

		wp_set_current_user( $this->redattore );
		$this->assertTrue( current_user_can( 'edit_post', $voce ), 'Il redattore modifica la voce.' );
		$this->assertSame( 'permesso', StatoDato::applica( $voce, $this->richiesta( $voce, StatoDato::VALIDATO ) )['codice'] );
		$this->assertSame( StatoDato::BOZZA, StatoDato::stato( $voce )['stato'] );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 'permesso', StatoDato::applica( $voce, $this->richiesta( $voce, StatoDato::VALIDATO ) )['codice'] );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( 'salvato', StatoDato::applica( $voce, $this->richiesta( $voce, StatoDato::VALIDATO ) )['codice'] );
		$this->assertCount( 1, $this->tracce( $voce ) );
	}

	/**
	 * T-178: [attacco] richieste non valide, nessuna scrittura e nessuna traccia.
	 */
	public function test_t178_richieste_rifiutate(): void {
		$voce   = $this->voce();
		$altra  = $this->voce();
		$testo  = (int) self::factory()->post->create( array( 'post_type' => TIPO_CONTENUTO ) );
		$valida = $this->richiesta( $voce, StatoDato::VALIDATO );

		$casi = array(
			'nonce mancante'          => array( $voce, array_diff_key( $valida, array( StatoDato::CAMPO_NONCE => 1 ) ), 'nonce' ),
			'nonce di un\'altra voce' => array( $voce, array( StatoDato::CAMPO_NONCE => wp_create_nonce( StatoDato::azione_nonce( $altra ) ) ) + $valida, 'nonce' ),
			'nonce non testuale'      => array( $voce, array( StatoDato::CAMPO_NONCE => array( 'x' ) ) + $valida, 'nonce' ),
			'altro tipo'              => array( $testo, array( StatoDato::CAMPO_NONCE => wp_create_nonce( StatoDato::azione_nonce( $testo ) ) ) + $valida, 'permesso' ),
			'stato sconosciuto'       => array( $voce, array( StatoDato::CAMPO => 'pubblicato' ) + $valida, 'dati' ),
			'stato non testuale'      => array( $voce, array( StatoDato::CAMPO => array( 'validato' ) ) + $valida, 'dati' ),
			'stato mancante'          => array( $voce, array_diff_key( $valida, array( StatoDato::CAMPO => 1 ) ), 'dati' ),
			'partenza mancante'       => array( $voce, array_diff_key( $valida, array( StatoDato::CAMPO_PARTENZA => 1 ) ), 'dati' ),
			'partenza di altri'       => array( $voce, array( StatoDato::CAMPO_PARTENZA => 'validato|x|y' ) + $valida, 'conflitto' ),
			'mostrato mancante'       => array( $voce, array_diff_key( $valida, array( StatoDato::CAMPO_MOSTRATO => 1 ) ), 'dati' ),
			'mostrato non testuale'   => array( $voce, array( StatoDato::CAMPO_MOTIVO_MOSTRATO => array( 'x' ) ) + $valida, 'dati' ),
			'motivo non testuale'     => array( $voce, array( StatoDato::CAMPO_MOTIVO => array( 'x' ) ) + $valida, 'dati' ),
			'provvisorio senza'       => array( $voce, array( StatoDato::CAMPO => StatoDato::PROVVISORIO ) + $valida, 'motivo' ),
			'non pubblicabile senza'  => array(
				$voce,
				array(
					StatoDato::CAMPO        => StatoDato::NON_PUBBLICABILE,
					StatoDato::CAMPO_MOTIVO => '  <b></b> ',
				) + $valida,
				'motivo',
			),
			'motivo troppo lungo'     => array(
				$voce,
				array(
					StatoDato::CAMPO        => StatoDato::NON_PUBBLICABILE,
					StatoDato::CAMPO_MOTIVO => str_repeat( 'è', StatoDato::MOTIVO_MASSIMO + 1 ),
				) + $valida,
				'motivo',
			),
		);

		foreach ( $casi as $nome => list( $id, $richiesta, $codice ) ) {
			$this->assertSame( $codice, StatoDato::applica( $id, $richiesta )['codice'], $nome );
		}

		$this->assertSame( StatoDato::BOZZA, StatoDato::stato( $voce )['stato'] );
		$this->assertSame( array(), get_post_meta( $voce, StatoDato::META, false ) );
		$this->assertCount( 0, $this->tracce( $voce ) );

		// Un motivo lungo esattamente quanto il massimo passa.
		$this->assertSame(
			'salvato',
			StatoDato::applica(
				$voce,
				array(
					StatoDato::CAMPO        => StatoDato::NON_PUBBLICABILE,
					StatoDato::CAMPO_MOTIVO => str_repeat( 'è', StatoDato::MOTIVO_MASSIMO ),
				) + $valida
			)['codice']
		);
	}

	/**
	 * T-178: [attacco] la schermata aperta prima di un cambio del dato o del motivo non vale piu.
	 */
	public function test_t178_partenza_superata(): void {
		$voce    = $this->voce();
		$vecchia = $this->richiesta( $voce, StatoDato::VALIDATO );

		// Un altro dato, conforme anche lui, arriva dopo l'apertura: lo stato resta bozza, ma chi valida non lo ha visto.
		update_post_meta( $voce, SchedaVoce::META_DATO, '{"a":2}' );
		update_post_meta(
			$voce,
			SchedaVoce::META_ESITO,
			array(
				'impronta'  => SchedaVoce::impronta( '{"a":2}' ),
				'conforme'  => true,
				'messaggio' => '',
				'difetti'   => array(),
			)
		);
		$this->assertSame( 'conflitto', StatoDato::applica( $voce, $vecchia )['codice'] );

		// Il motivo cambiato da un altro dopo l'apertura.
		$this->assertSame( 'salvato', StatoDato::applica( $voce, $this->richiesta( $voce, StatoDato::NON_PUBBLICABILE, 'Primo motivo.' ) )['codice'] );
		$vecchia = $this->richiesta( $voce, StatoDato::VALIDATO );
		$this->assertSame( 'salvato', StatoDato::applica( $voce, $this->richiesta( $voce, StatoDato::NON_PUBBLICABILE, 'Altro motivo.' ) )['codice'] );
		$this->assertSame( 'conflitto', StatoDato::applica( $voce, $vecchia )['codice'] );
		$this->assertSame( 'Altro motivo.', StatoDato::stato( $voce )['motivo'] );
	}

	/**
	 * T-178: validato e provvisorio solo con un dato conforme allo schema; non pubblicabile sempre.
	 */
	public function test_t178_conformita_richiesta(): void {
		$difforme = $this->voce( '{"a":"x"}', false );

		$this->assertSame( 'difforme', StatoDato::applica( $difforme, $this->richiesta( $difforme, StatoDato::VALIDATO ) )['codice'] );
		$this->assertSame( 'difforme', StatoDato::applica( $difforme, $this->richiesta( $difforme, StatoDato::PROVVISORIO, 'lieve' ) )['codice'] );
		$this->assertSame( 'salvato', StatoDato::applica( $difforme, $this->richiesta( $difforme, StatoDato::NON_PUBBLICABILE, 'Non rispetta lo schema.' ) )['codice'] );

		// Esito di un altro dato: il dato attuale non e controllato.
		$non_controllato = $this->voce();
		update_post_meta( $non_controllato, SchedaVoce::META_DATO, '{"a":3}' );
		$this->assertSame( 'difforme', StatoDato::applica( $non_controllato, $this->richiesta( $non_controllato, StatoDato::VALIDATO ) )['codice'] );

		// Voce senza dato.
		$vuota = (int) self::factory()->post->create( array( 'post_type' => TIPO_VOCE ) );
		$this->assertSame( 'difforme', StatoDato::applica( $vuota, $this->richiesta( $vuota, StatoDato::VALIDATO ) )['codice'] );
	}

	/**
	 * T-178: [guasto] registro che rifiuta, blocco occupato, lettura fallita, scrittura persa.
	 */
	public function test_t178_guasti(): void {
		$voce = $this->voce();

		global $wpdb;

		list( $host, $porta, $socket ) = $wpdb->parse_db_host( DB_HOST );

		$altra = mysqli_init(); // phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_init -- serve una seconda connessione, che $wpdb non offre.
		$this->assertTrue( $altra->real_connect( (string) $host, DB_USER, DB_PASSWORD, DB_NAME, $porta ? (int) $porta : null, $socket ? (string) $socket : null ) );

		try {
			$this->assertSame( '1', (string) $altra->query( "SELECT GET_LOCK('" . $altra->real_escape_string( Blocco::nome() ) . "', 0)" )->fetch_row()[0] );
			$this->assertSame( 'occupato', StatoDato::applica( $voce, $this->richiesta( $voce, StatoDato::VALIDATO ) )['codice'] );
		} finally {
			$altra->close();
		}

		$richiesta = $this->richiesta( $voce, StatoDato::VALIDATO );
		$this->guasta_lettura( StatoDato::META );
		$this->assertSame( 'lettura', StatoDato::applica( $voce, $richiesta )['codice'] );
		remove_all_filters( 'query' );

		$this->guasta_lettura( SchedaVoce::META_ESITO );
		$this->assertSame( 'lettura', StatoDato::applica( $voce, $richiesta )['codice'] );
		remove_all_filters( 'query' );

		$this->registro_che_rifiuta();
		$this->assertSame( 'registro', StatoDato::applica( $voce, $richiesta )['codice'] );
		remove_all_filters( 'query' );
		$this->assertSame( array(), get_post_meta( $voce, StatoDato::META, false ), 'Senza traccia niente cambia.' );

		$filtro = static function ( $controllo, $oggetto, $chiave ) {
			return StatoDato::META === $chiave ? true : $controllo;
		};
		add_filter( 'update_post_metadata', $filtro, 10, 3 );
		$this->assertSame( 'scrittura', StatoDato::applica( $voce, $richiesta )['codice'] );
		remove_filter( 'update_post_metadata', $filtro, 10 );
		$this->assertSame( StatoDato::BOZZA, StatoDato::stato( $voce )['stato'] );
	}

	/**
	 * T-179: il dato cambiato da un salvataggio torna in bozza, con la traccia.
	 */
	public function test_t179_ritorno_in_bozza_al_salvataggio(): void {
		$voce = $this->voce_dal_modulo();

		$this->assertSame( 'salvato', StatoDato::applica( $voce, $this->richiesta( $voce, StatoDato::VALIDATO ) )['codice'] );

		// Lo stesso dato salvato di nuovo: lo stato resta.
		$this->salva_dato( $voce, self::dato_inviato() );
		$this->assertSame( StatoDato::VALIDATO, StatoDato::stato( $voce )['stato'] );
		$this->assertCount( 1, $this->tracce( $voce ) );

		// Un campo cambiato: bozza, e il registro lo dice.
		$cambiato                                       = self::dato_inviato();
		$cambiato['intestazione']['dataUltimaModifica'] = '02/02/2026';
		wp_set_current_user( $this->redattore );
		$this->salva_dato( $voce, $cambiato );

		$this->assertSame( StatoDato::BOZZA, StatoDato::stato( $voce )['stato'] );
		$tracce = $this->tracce( $voce );
		$this->assertCount( 2, $tracce );
		$this->assertSame( StatoDato::VALIDATO, $tracce[1]['dettagli']['prima'] );
		$this->assertSame( StatoDato::BOZZA, $tracce[1]['dettagli']['dopo'] );
		$this->assertSame( $this->redattore, (int) $tracce[1]['utente'] );

		// Un dato gia in bozza che cambia non lascia tracce.
		$cambiato['intestazione']['dataUltimaModifica'] = '03/02/2026';
		$this->salva_dato( $voce, $cambiato );
		$this->assertCount( 2, $this->tracce( $voce ) );
	}

	/**
	 * T-179: [guasto] registro che rifiuta, stato illeggibile o blocco occupato: il dato cambiato non si salva.
	 */
	public function test_t179_ritorno_senza_traccia_non_si_fa(): void {
		$voce = $this->voce_dal_modulo();
		StatoDato::applica( $voce, $this->richiesta( $voce, StatoDato::VALIDATO ) );
		$prima = get_post_meta( $voce, SchedaVoce::META_DATO, true );

		$cambiato                                       = self::dato_inviato();
		$cambiato['intestazione']['dataUltimaModifica'] = '02/02/2026';

		$this->registro_che_rifiuta();
		$this->salva_dato( $voce, $cambiato );
		remove_all_filters( 'query' );

		$this->assertSame( $prima, get_post_meta( $voce, SchedaVoce::META_DATO, true ) );
		$this->assertSame( StatoDato::VALIDATO, StatoDato::stato( $voce )['stato'] );
		$this->assertStringContainsString( 'registro', $this->avvisi_in_bacheca() );

		$this->guasta_lettura( StatoDato::META );
		$this->salva_dato( $voce, $cambiato );
		remove_all_filters( 'query' );

		$this->assertSame( $prima, get_post_meta( $voce, SchedaVoce::META_DATO, true ) );

		// Un passaggio di stato in corso da un'altra connessione: il dato aspetta e non si salva.
		global $wpdb;

		list( $host, $porta, $socket ) = $wpdb->parse_db_host( DB_HOST );

		$altra = mysqli_init(); // phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_init -- serve una seconda connessione, che $wpdb non offre.
		$this->assertTrue( $altra->real_connect( (string) $host, DB_USER, DB_PASSWORD, DB_NAME, $porta ? (int) $porta : null, $socket ? (string) $socket : null ) );

		try {
			$this->assertSame( '1', (string) $altra->query( "SELECT GET_LOCK('" . $altra->real_escape_string( Blocco::nome() ) . "', 0)" )->fetch_row()[0] );
			$this->salva_dato( $voce, $cambiato );
		} finally {
			$altra->close();
		}

		$this->assertSame( $prima, get_post_meta( $voce, SchedaVoce::META_DATO, true ) );
		$this->assertStringContainsString( 'altro salvataggio', $this->avvisi_in_bacheca() );

		$this->salva_dato( $voce, $cambiato );
		$this->assertNotSame( $prima, get_post_meta( $voce, SchedaVoce::META_DATO, true ), 'Con il registro, la lettura e il blocco tornati il dato si salva.' );
		$this->assertSame( StatoDato::BOZZA, StatoDato::stato( $voce )['stato'] );
	}

	/**
	 * T-181: chi valida corregge il dato senza toccare lo stato: bozza, e nessun conflitto.
	 */
	public function test_t181_correzione_di_chi_valida(): void {
		$voce = $this->voce_dal_modulo();
		StatoDato::applica( $voce, $this->richiesta( $voce, StatoDato::VALIDATO ) );

		$cambiato                                       = self::dato_inviato();
		$cambiato['intestazione']['dataUltimaModifica'] = '02/02/2026';

		// Il modulo intero: i campi del dato e quelli del riquadro dello stato, lasciato com'era.
		$_POST = wp_slash(
			$this->richiesta( $voce, StatoDato::VALIDATO ) + array(
				SchedaVoce::CAMPO_DATO   => $cambiato,
				SchedaVoce::CAMPO_INTERO => '1',
				SchedaVoce::CAMPO_NONCE  => wp_create_nonce( SchedaVoce::azione_nonce( $voce ) ),
			)
		);
		wp_update_post(
			array(
				'ID'         => $voce,
				'post_title' => 'Voce di prova',
			)
		);
		$_POST = array();

		$this->assertSame( StatoDato::BOZZA, StatoDato::stato( $voce )['stato'] );
		$this->assertCount( 2, $this->tracce( $voce ), 'Il passaggio a validato e il ritorno in bozza.' );
		$this->assertFalse( get_transient( StatoDato::chiave_esito( $voce ) ), 'Nessun esito, quindi nessun conflitto.' );

		// Chi invece sceglie davvero un altro stato da una schermata superata trova il conflitto.
		$vecchia                                        = $this->richiesta( $voce, StatoDato::NON_PUBBLICABILE, 'Motivo.' );
		$cambiato['intestazione']['dataUltimaModifica'] = '03/02/2026';
		$this->salva_dato( $voce, $cambiato );
		$this->assertSame( 'conflitto', StatoDato::applica( $voce, $vecchia )['codice'] );
	}

	/**
	 * T-180: il riquadro mostra lo stato a tutti, i passaggi solo a chi valida.
	 */
	public function test_t180_riquadro(): void {
		$voce = $this->voce();
		StatoDato::applica( $voce, $this->richiesta( $voce, StatoDato::NON_PUBBLICABILE, 'Dati "di" prova & l\'altro' ) );

		$xpath = self::leggi( StatoDato::riquadro( get_post( $voce ) ) );
		$this->assertStringContainsString( 'Non pubblicabile', $xpath->query( '//*[@class="trasparenza-stato-dato"]' )->item( 0 )->textContent );
		$this->assertStringContainsString( 'Dati "di" prova & l\'altro', $xpath->query( '//*[@class="trasparenza-stato-motivo"]' )->item( 0 )->textContent );
		$this->assertSame( 1, $xpath->query( '//select[@name="' . StatoDato::CAMPO . '"]' )->length );
		$this->assertSame( 4, $xpath->query( '//select[@name="' . StatoDato::CAMPO . '"]/option' )->length );
		$this->assertSame( StatoDato::stato( $voce )['firma'], $xpath->query( '//input[@name="' . StatoDato::CAMPO_PARTENZA . '"]' )->item( 0 )->getAttribute( 'value' ) );
		$this->assertSame( 1, $xpath->query( '//textarea[@name="' . StatoDato::CAMPO_MOTIVO . '"]' )->length );

		wp_set_current_user( $this->redattore );
		$xpath = self::leggi( StatoDato::riquadro( get_post( $voce ) ) );
		$this->assertStringContainsString( 'Non pubblicabile', $xpath->query( '//*[@class="trasparenza-stato-dato"]' )->item( 0 )->textContent );
		$this->assertSame( 0, $xpath->query( '//select' )->length, 'Chi redige vede lo stato ma non lo cambia.' );
		$this->assertSame( 0, $xpath->query( '//input[@name="' . StatoDato::CAMPO_NONCE . '"]' )->length );

		wp_set_current_user( $this->validatore );
		$this->guasta_lettura( StatoDato::META );
		$xpath = self::leggi( StatoDato::riquadro( get_post( $voce ) ) );
		remove_all_filters( 'query' );
		$this->assertSame( 0, $xpath->query( '//select' )->length, 'Con la lettura fallita nessun passaggio.' );
		$this->assertSame( 1, $xpath->query( '//*[contains(@class, "trasparenza-stato-illeggibile")]' )->length );
	}

	/**
	 * T-180: lo stato nell'elenco delle voci.
	 */
	public function test_t180_colonna_dell_elenco(): void {
		$voce = $this->voce();
		StatoDato::applica( $voce, $this->richiesta( $voce, StatoDato::PROVVISORIO, 'Lieve' ) );

		$colonne = apply_filters( 'manage_' . TIPO_VOCE . '_posts_columns', array( 'title' => 'Titolo' ) );
		$this->assertArrayHasKey( StatoDato::COLONNA, $colonne );

		ob_start();
		do_action( 'manage_' . TIPO_VOCE . '_posts_custom_column', StatoDato::COLONNA, $voce );
		$this->assertStringContainsString( 'Pubblicabile provvisoriamente', (string) ob_get_clean() );
	}

	/**
	 * T-181: il passaggio arriva dal salvataggio della voce, e l'esito si mostra a chi ha salvato.
	 */
	public function test_t181_dal_salvataggio_della_voce(): void {
		$voce = $this->voce();

		$_POST = wp_slash( $this->richiesta( $voce, StatoDato::VALIDATO ) );
		wp_update_post(
			array(
				'ID'         => $voce,
				'post_title' => 'Voce di prova',
			)
		);
		$_POST = array();

		$this->assertSame( StatoDato::VALIDATO, StatoDato::stato( $voce )['stato'] );

		set_current_screen( 'post' );
		get_current_screen()->post_type = TIPO_VOCE;
		$GLOBALS['post']                = get_post( $voce ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- la schermata della voce aperta.

		$this->assertStringContainsString( 'Stato del dato salvato', $this->avvisi_in_bacheca() );
		$this->assertStringNotContainsString( 'Stato del dato salvato', $this->avvisi_in_bacheca(), 'Una volta sola.' );

		// Un salvataggio senza i campi del riquadro non tocca lo stato.
		wp_update_post(
			array(
				'ID'         => $voce,
				'post_title' => 'Altro titolo',
			)
		);
		$this->assertSame( StatoDato::VALIDATO, StatoDato::stato( $voce )['stato'] );
		$this->assertCount( 1, $this->tracce( $voce ) );
	}

	/**
	 * Una voce legata all'art. 13 con l'esempio ufficiale salvato dal modulo, conforme.
	 *
	 * @return int
	 */
	private function voce_dal_modulo(): int {
		$voce = (int) self::factory()->post->create(
			array(
				'post_type'   => TIPO_VOCE,
				'post_status' => 'draft',
				'post_title'  => 'Voce di prova',
			)
		);

		$this->invia( $voce, array( SchedaVoce::CAMPO_OBBLIGO => 'art_13' ) );
		$this->salva_dato( $voce, self::dato_inviato() );
		$this->assertTrue( SchedaVoce::esito( $voce )['conforme'] );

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
				'post_title' => 'Voce di prova',
			)
		);

		$_POST = array();
	}

	/**
	 * Un pezzo di HTML pronto da interrogare.
	 *
	 * @param string $html HTML.
	 * @return DOMXPath
	 */
	private static function leggi( string $html ): DOMXPath {
		$documento = new DOMDocument();
		libxml_use_internal_errors( true );
		$documento->loadHTML( '<?xml encoding="utf-8"?><div>' . $html . '</div>' );
		libxml_clear_errors();

		return new DOMXPath( $documento );
	}
}
