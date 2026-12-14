<?php
/**
 * Prove dei ruoli della redazione: righe T-173..T-176.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa\Tests;

use TrasparenzaPa\Avvio;
use TrasparenzaPa\Installazione;
use TrasparenzaPa\Permessi;
use TrasparenzaPa\RuoliRedazione;
use WP_UnitTestCase;

use const TrasparenzaPa\OPZIONE_VERSIONE;
use const TrasparenzaPa\TIPO_CONTENUTO;
use const TrasparenzaPa\TIPO_VOCE;
use const TrasparenzaPa\VERSIONE;

/**
 * Chi prepara i dati e chi li valida.
 */
class RuoliRedazioneTest extends WP_UnitTestCase {

	use AmbienteTrasparenza;

	/**
	 * Le chiavi generiche attese, scritte a mano e non lette da `Permessi::CHIAVI`:
	 * una chiave persa per sbaglio la perderebbero insieme l'assegnazione e
	 * l'elenco atteso, e la prova resterebbe verde.
	 */
	const CHIAVI_ATTESE = array(
		'edit_posts',
		'edit_others_posts',
		'edit_private_posts',
		'edit_published_posts',
		'publish_posts',
		'read_private_posts',
		'delete_posts',
		'delete_private_posts',
		'delete_published_posts',
		'delete_others_posts',
		'create_posts',
	);

	/**
	 * Sezione registrata, ruoli della redazione mai nati.
	 */
	public function set_up(): void {
		parent::set_up();

		\Conformita_Core_Sezioni::azzera();
		Avvio::azzera();
		Avvio::esegui();

		$this->ruoli_mai_nati();
	}

	/**
	 * Lascia i ruoli come li lascia l'avvio della suite: i ruoli vivono anche in
	 * memoria, e la banca dati riportata indietro non li rimette a posto.
	 */
	public function tear_down(): void {
		remove_all_filters( 'query' );
		remove_all_filters( 'pre_update_option_' . wp_roles()->role_key );
		$this->ruoli_mai_nati();
		RuoliRedazione::nasci();
		Permessi::applica();

		parent::tear_down();
	}

	/**
	 * Ruoli tolti, ricordo della nascita cancellato, permesso di validare tolto a tutti.
	 */
	private function ruoli_mai_nati(): void {
		remove_role( RuoliRedazione::REDATTORE );
		remove_role( RuoliRedazione::VALIDATORE );
		delete_option( RuoliRedazione::OPZIONE );

		foreach ( wp_roles()->role_objects as $ruolo ) {
			$ruolo->remove_cap( RuoliRedazione::VALIDAZIONE );
		}
	}

	/**
	 * I permessi di redazione attesi: quelli dell'amministratore sulle voci e sui contenuti, piu la consultazione degli scaduti.
	 *
	 * @return array<int, string>
	 */
	private function permessi_di_redazione(): array {
		$attesi = array();

		foreach ( array( TIPO_VOCE, TIPO_CONTENUTO ) as $tipo ) {
			$mappa = Permessi::mappa( $tipo );

			foreach ( self::CHIAVI_ATTESE as $chiave ) {
				$attesi[] = $mappa[ $chiave ];
			}
		}

		$attesi[] = conformita_core_capacita_consultazione_scaduti( TIPO_CONTENUTO );

		return array_values( array_unique( $attesi ) );
	}

	/**
	 * Fa fallire la lettura diretta di un'opzione, e solo quella.
	 *
	 * @param string $nome Nome dell'opzione.
	 */
	private function guasta_lettura( string $nome ): void {
		global $wpdb;

		$wpdb->suppress_errors( true );
		add_filter(
			'query',
			static function ( $sql ) use ( $wpdb, $nome ) {
				$sql = (string) $sql;

				return 0 === strpos( $sql, "SELECT option_value FROM {$wpdb->options} WHERE option_name = '" . $nome . "'" )
					? 'SELECT option_value FROM ' . $wpdb->options . '_inesistente'
					: $sql;
			}
		);
	}

	/**
	 * T-173: alla prima installazione nascono i due ruoli, ciascuno con i suoi permessi.
	 */
	public function test_t173_nascita_alla_prima_installazione(): void {
		delete_option( OPZIONE_VERSIONE );

		$this->assertTrue( Installazione::aggiorna_se_serve() );
		$this->verifica_ruoli_nati();
	}

	/**
	 * T-173: un sito gia installato con la versione di prima riceve i ruoli al cambio di versione.
	 */
	public function test_t173_nascita_all_aggiornamento(): void {
		update_option( OPZIONE_VERSIONE, '0.2.0-alpha', true );

		$this->assertTrue( Installazione::aggiorna_se_serve() );
		$this->verifica_ruoli_nati();
	}

	/**
	 * I due ruoli nati, riletti dalla banca dati.
	 */
	private function verifica_ruoli_nati(): void {
		$riletti    = new \WP_Roles();
		$redattore  = $riletti->get_role( RuoliRedazione::REDATTORE );
		$validatore = $riletti->get_role( RuoliRedazione::VALIDATORE );

		$this->assertNotNull( $redattore );
		$this->assertNotNull( $validatore );
		$this->assertSame( 'Redattore della trasparenza', $riletti->role_names[ RuoliRedazione::REDATTORE ] );
		$this->assertSame( 'Responsabile della validazione', $riletti->role_names[ RuoliRedazione::VALIDATORE ] );

		foreach ( array( $redattore, $validatore ) as $ruolo ) {
			$this->assertTrue( $ruolo->has_cap( RuoliRedazione::MARCATORE ), $ruolo->name );
			$this->assertTrue( $ruolo->has_cap( 'read' ), $ruolo->name );
			$this->assertFalse( $ruolo->has_cap( Permessi::AMMINISTRAZIONE ), 'Amministrare la sezione resta fuori: ' . $ruolo->name );
			$this->assertFalse( $ruolo->has_cap( 'manage_options' ), $ruolo->name );

			foreach ( $this->permessi_di_redazione() as $permesso ) {
				$this->assertTrue( $ruolo->has_cap( $permesso ), $ruolo->name . ': ' . $permesso );
			}
		}

		$this->assertTrue( $validatore->has_cap( RuoliRedazione::VALIDAZIONE ) );
		$this->assertFalse( $redattore->has_cap( RuoliRedazione::VALIDAZIONE ), 'Il redattore non valida.' );
		$this->assertTrue( $riletti->get_role( 'administrator' )->has_cap( RuoliRedazione::VALIDAZIONE ) );
		$this->assertFalse( $riletti->get_role( 'editor' )->has_cap( RuoliRedazione::VALIDAZIONE ) );
		$this->assertSame( VERSIONE, get_option( RuoliRedazione::OPZIONE ) );

		$utente = self::factory()->user->create( array( 'role' => RuoliRedazione::REDATTORE ) );
		wp_set_current_user( $utente );
		$this->assertTrue( current_user_can( get_post_type_object( TIPO_CONTENUTO )->cap->create_posts ) );
		$this->assertFalse( current_user_can( Permessi::AMMINISTRAZIONE ) );
	}

	/**
	 * T-174: ruolo e permesso tolti dall'ente non tornano; sul ruolo rimasto i permessi si completano.
	 */
	public function test_t174_scelte_dell_ente_rispettate(): void {
		delete_option( OPZIONE_VERSIONE );
		Installazione::aggiorna_se_serve();

		$mancante = Permessi::mappa( TIPO_CONTENUTO )['edit_others_posts'];

		remove_role( RuoliRedazione::REDATTORE );
		get_role( 'administrator' )->remove_cap( RuoliRedazione::VALIDAZIONE );
		get_role( RuoliRedazione::VALIDATORE )->remove_cap( $mancante );
		update_option( OPZIONE_VERSIONE, '0.2.0-alpha', true );

		$this->assertTrue( Installazione::aggiorna_se_serve() );

		$riletti = new \WP_Roles();

		$this->assertNull( $riletti->get_role( RuoliRedazione::REDATTORE ), 'Il ruolo tolto non torna.' );
		$this->assertFalse( $riletti->get_role( 'administrator' )->has_cap( RuoliRedazione::VALIDAZIONE ), 'Il permesso tolto non torna.' );
		$this->assertTrue( $riletti->get_role( RuoliRedazione::VALIDATORE )->has_cap( $mancante ), 'Sul ruolo rimasto i permessi si completano.' );
		$this->assertTrue( $riletti->get_role( RuoliRedazione::VALIDATORE )->has_cap( RuoliRedazione::VALIDAZIONE ) );
	}

	/**
	 * T-175: un ruolo con lo stesso identificativo creato da altri non si tocca, e non blocca il cambio di versione.
	 */
	public function test_t175_ruolo_di_altri_non_si_tocca(): void {
		add_role( RuoliRedazione::REDATTORE, 'Ruolo di un altro componente', array( 'read' => true ) );
		update_option( OPZIONE_VERSIONE, '0.2.0-alpha', true );

		$this->assertTrue( Installazione::aggiorna_se_serve(), 'Il conflitto aspetta una persona: la versione si ricorda lo stesso.' );
		$this->assertSame( VERSIONE, get_option( OPZIONE_VERSIONE ) );

		$riletti = new \WP_Roles();

		$this->assertSame( array( 'read' => true ), $riletti->get_role( RuoliRedazione::REDATTORE )->capabilities, 'Nessun permesso al ruolo di altri.' );
		$this->assertNull( $riletti->get_role( RuoliRedazione::VALIDATORE ), 'Nessun ruolo creato.' );
		$this->assertFalse( $riletti->get_role( 'administrator' )->has_cap( RuoliRedazione::VALIDAZIONE ) );
		$this->assertTrue( $riletti->get_role( 'administrator' )->has_cap( Permessi::mappa( TIPO_CONTENUTO )['edit_posts'] ), 'I permessi vanno ai ruoli che ci sono.' );
		$this->assertFalse( get_option( RuoliRedazione::OPZIONE ) );

		// La richiesta dopo, fuori dalla bacheca, non rifa il giro.
		$this->assertFalse( Installazione::aggiorna_se_serve() );
		$this->assertFalse( has_action( 'init', array( RuoliRedazione::class, 'da_admin_init' ) ) );
		$this->assertNotFalse( has_action( 'admin_init', array( RuoliRedazione::class, 'da_admin_init' ) ) );

		// Nella bacheca si ritenta, e l'avviso resta finche il conflitto c'e.
		RuoliRedazione::da_admin_init();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertStringContainsString( RuoliRedazione::REDATTORE, $this->avvisi_in_bacheca() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertStringNotContainsString( RuoliRedazione::REDATTORE, $this->avvisi_in_bacheca(), 'Riservato a chi gestisce i componenti.' );

		$this->assertSame( array( 'read' => true ), ( new \WP_Roles() )->get_role( RuoliRedazione::REDATTORE )->capabilities );

		// Tolto il ruolo di altri, la bacheca fa nascere i ruoli con i loro permessi.
		remove_role( RuoliRedazione::REDATTORE );
		RuoliRedazione::da_admin_init();

		$riletti = new \WP_Roles();

		$this->assertTrue( $riletti->get_role( RuoliRedazione::REDATTORE )->has_cap( RuoliRedazione::MARCATORE ) );
		$this->assertTrue( $riletti->get_role( RuoliRedazione::REDATTORE )->has_cap( Permessi::mappa( TIPO_CONTENUTO )['edit_posts'] ) );
		$this->assertTrue( $riletti->get_role( RuoliRedazione::VALIDATORE )->has_cap( RuoliRedazione::VALIDAZIONE ) );
		$this->assertSame( VERSIONE, get_option( RuoliRedazione::OPZIONE ) );
		$this->assertStringNotContainsString( RuoliRedazione::REDATTORE, $this->avvisi_in_bacheca() );
	}

	/**
	 * T-176: nascita riuscita in bacheca ma permessi non scritti: la richiesta dopo li completa.
	 */
	public function test_t176_permessi_non_scritti_dopo_la_nascita_in_bacheca(): void {
		add_role( RuoliRedazione::REDATTORE, 'Ruolo di un altro componente', array( 'read' => true ) );
		update_option( OPZIONE_VERSIONE, '0.2.0-alpha', true );
		Installazione::aggiorna_se_serve();
		remove_role( RuoliRedazione::REDATTORE );

		$permesso = Permessi::mappa( TIPO_CONTENUTO )['edit_others_posts'];
		$filtro   = static function ( $valore ) use ( $permesso ) {
			unset( $valore[ RuoliRedazione::REDATTORE ]['capabilities'][ $permesso ] );

			return $valore;
		};
		add_filter( 'pre_update_option_' . wp_roles()->role_key, $filtro );

		RuoliRedazione::da_admin_init();

		$this->assertSame( VERSIONE, get_option( RuoliRedazione::OPZIONE ), 'I ruoli sono nati.' );
		$this->assertFalse( ( new \WP_Roles() )->get_role( RuoliRedazione::REDATTORE )->has_cap( $permesso ) );
		$this->assertFalse( get_option( OPZIONE_VERSIONE ), 'La versione si cancella, cosi la richiesta dopo ritenta.' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertStringContainsString( RuoliRedazione::REDATTORE, $this->avvisi_in_bacheca(), 'L\'avviso dice quale ruolo e rimasto senza permessi.' );

		remove_filter( 'pre_update_option_' . wp_roles()->role_key, $filtro );

		$this->assertTrue( Installazione::aggiorna_se_serve() );
		$this->assertTrue( ( new \WP_Roles() )->get_role( RuoliRedazione::REDATTORE )->has_cap( $permesso ), 'La richiesta dopo completa i permessi.' );
		$this->assertSame( VERSIONE, get_option( OPZIONE_VERSIONE ) );
	}

	/**
	 * T-176: con la lettura fallita i ruoli non si toccano, e chi gestisce i componenti lo sa.
	 */
	public function test_t176_lettura_fallita(): void {
		$this->guasta_lettura( RuoliRedazione::OPZIONE );

		$esito = RuoliRedazione::nasci();

		$this->assertWPError( $esito );
		$this->assertSame( 'trasparenza_ruoli_lettura_fallita', $esito->get_error_code() );
		$this->assertNull( ( new \WP_Roles() )->get_role( RuoliRedazione::REDATTORE ) );
		$this->assertFalse( ( new \WP_Roles() )->get_role( 'administrator' )->has_cap( RuoliRedazione::VALIDAZIONE ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertStringContainsString( $esito->get_error_message(), $this->avvisi_in_bacheca() );
	}

	/**
	 * T-176: la nascita riuscita ma non ricordata si ritenta nella bacheca, senza rifare quello che l'ente ha tolto nel frattempo.
	 */
	public function test_t176_ricordo_non_scritto(): void {
		$filtro = static function ( $nuovo, $vecchio ) {
			return $vecchio;
		};
		add_filter( 'pre_update_option_' . RuoliRedazione::OPZIONE, $filtro, 10, 2 );
		update_option( OPZIONE_VERSIONE, '0.2.0-alpha', true );

		$this->assertTrue( Installazione::aggiorna_se_serve() );
		$this->assertFalse( get_option( RuoliRedazione::OPZIONE ) );

		$esito = RuoliRedazione::nasci();
		$this->assertWPError( $esito );
		$this->assertSame( 'trasparenza_ruoli_non_ricordati', $esito->get_error_code() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertStringContainsString( $esito->get_error_message(), $this->avvisi_in_bacheca() );

		remove_filter( 'pre_update_option_' . RuoliRedazione::OPZIONE, $filtro, 10 );
		RuoliRedazione::da_admin_init();

		$this->assertSame( VERSIONE, get_option( RuoliRedazione::OPZIONE ), 'La bacheca ritenta e il ricordo si scrive.' );
		$this->assertStringNotContainsString( $esito->get_error_message(), $this->avvisi_in_bacheca() );
	}

	/**
	 * T-176: un ruolo creato senza il marcatore nella banca dati si toglie, e si ritenta.
	 */
	public function test_t176_marcatore_perso(): void {
		add_filter(
			'pre_update_option_' . wp_roles()->role_key,
			static function ( $valore ) {
				foreach ( array( RuoliRedazione::REDATTORE, RuoliRedazione::VALIDATORE ) as $id ) {
					unset( $valore[ $id ]['capabilities'][ RuoliRedazione::MARCATORE ] );
				}

				return $valore;
			}
		);

		$esito = RuoliRedazione::nasci();

		$this->assertWPError( $esito );
		$this->assertSame( 'trasparenza_ruoli_non_scritti', $esito->get_error_code() );
		$this->assertFalse( get_option( RuoliRedazione::OPZIONE ) );

		remove_all_filters( 'pre_update_option_' . wp_roles()->role_key );

		$riletti = new \WP_Roles();
		$this->assertNull( $riletti->get_role( RuoliRedazione::REDATTORE ), 'Il ruolo creato a meta si toglie.' );
		$this->assertNull( $riletti->get_role( RuoliRedazione::VALIDATORE ) );

		$this->assertTrue( RuoliRedazione::nasci(), 'Alla richiesta dopo si ritenta e riesce.' );
		$this->assertTrue( ( new \WP_Roles() )->get_role( RuoliRedazione::VALIDATORE )->has_cap( RuoliRedazione::MARCATORE ) );
	}
}
