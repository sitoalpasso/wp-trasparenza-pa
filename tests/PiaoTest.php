<?php
/**
 * Il PIAO nella sezione: albero, dichiarazione dell'ente, pagina pubblica, promemoria.
 *
 * Righe di collaudo T-218..T-222.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa\Tests;

use DateTimeImmutable;
use TrasparenzaPa\Alberatura;
use TrasparenzaPa\Avvio;
use TrasparenzaPa\Blocco;
use TrasparenzaPa\Installazione;
use TrasparenzaPa\PaginaPubblica;
use TrasparenzaPa\Piao;
use TrasparenzaPa\SchedaContenuto;
use TrasparenzaPa\SchermataPiao;
use TrasparenzaPa\TipoContenuto;
use TrasparenzaPa\TipoVoce;
use WP_UnitTestCase;

use const TrasparenzaPa\FILE_ALBERATURA;
use const TrasparenzaPa\OPZIONE_VERSIONE;
use const TrasparenzaPa\SEZIONE;
use const TrasparenzaPa\TIPO_CONTENUTO;

/**
 * Il PIAO compare solo se l'ente dichiara di adottarlo.
 */
class PiaoTest extends WP_UnitTestCase {

	use AmbienteTrasparenza;

	/**
	 * Voce del PIAO nell'albero vero.
	 */
	const PIANO = 'piano_triennale_prevenzione_corruzione_e_trasparenza';

	/**
	 * Voce del piano della performance.
	 */
	const PERFORMANCE = 'piano_della_performance';

	/**
	 * Voce della prevenzione della corruzione.
	 */
	const PREVENZIONE = 'prevenzione_della_corruzione';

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
		delete_option( Piao::OPZIONE );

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
		delete_option( Piao::OPZIONE );
		PaginaPubblica::fissa_file( __DIR__ . '/dati/albero-finto.json' );
		PaginaPubblica::da_init();

		parent::tear_down();
	}

	/**
	 * Un salvataggio della schermata.
	 *
	 * @param string $scelta   Dichiarazione inviata.
	 * @param string $partenza Dichiarazione mostrata all'apertura.
	 * @return array{codice: string, messaggio: string}
	 */
	private static function salva( string $scelta, string $partenza ): array {
		return SchermataPiao::salva(
			array(
				'_wpnonce'                    => wp_create_nonce( SchermataPiao::AZIONE ),
				SchermataPiao::CAMPO          => $scelta,
				SchermataPiao::CAMPO_PARTENZA => $partenza,
			)
		);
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
	 * La schermata disegnata.
	 *
	 * @return string
	 */
	private static function schermata(): string {
		ob_start();
		SchermataPiao::mostra();

		return (string) ob_get_clean();
	}

	/**
	 * Un contenuto pubblicato e visibile nella voce del PIAO, con la data di ultima modifica scelta.
	 *
	 * @param string $modificato Ultima modifica in UTC, AAAA-MM-GG HH:MM:SS.
	 * @return int
	 */
	private function piao_pubblicato( string $modificato ): int {
		global $wpdb;

		$id = (int) self::factory()->post->create(
			array(
				'post_type'   => TIPO_CONTENUTO,
				'post_status' => 'publish',
				'post_title'  => 'PIAO',
			)
		);
		add_post_meta( $id, SchedaContenuto::META_COLLOCAZIONE, self::PIANO );
		$this->assertTrue( conformita_core_imposta_fine_pubblicazione( $id, '2099-12-31' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WordPress riscrive la data di modifica a ogni salvataggio: la prova la fissa nella banca dati.
		$wpdb->update(
			$wpdb->posts,
			array(
				'post_modified_gmt' => $modificato,
				'post_modified'     => get_date_from_gmt( $modificato ),
			),
			array( 'ID' => $id )
		);
		clean_post_cache( $id );

		return $id;
	}

	/**
	 * Le classi degli avvisi a una data.
	 *
	 * @param string $giorno AAAA-MM-GG HH:MM nel fuso del sito.
	 * @return array<int, string>
	 */
	private static function avvisi( string $giorno ): array {
		return array_keys( Piao::avvisi( PaginaPubblica::albero(), new DateTimeImmutable( $giorno, wp_timezone() ) ) );
	}

	/**
	 * Un albero letto da dati, con il blocco del PIAO cambiato.
	 *
	 * @param mixed $piao Blocco del PIAO.
	 * @return Alberatura|\WP_Error
	 */
	private static function con_piao( $piao ) {
		$dati         = json_decode( (string) file_get_contents( FILE_ALBERATURA ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- file locale del componente.
		$dati['piao'] = $piao;

		return Alberatura::da_dati( $dati );
	}

	/**
	 * T-218: la versione 2026-12-23 dell'albero e in vigore e dice la voce del PIAO e i piani che assorbe.
	 */
	public function test_t218_albero_con_il_piao(): void {
		$cartella = dirname( FILE_ALBERATURA );
		$vecchio  = $cartella . '/2026-10-30-2.json';
		$file     = $cartella . '/2026-12-23.json';

		$this->assertSame( 'b76527dde82e25bd02d69b23fb4b1e29772bdf66cb672a6803c801fefba3d097', hash_file( 'sha256', $file ), 'La versione 2026-12-23 non si modifica.' );
		$this->assertSame( '72bd9379d518d712c9e435bf133958240c9c8e420c5afd6ac62097b4cec862e5', hash_file( 'sha256', $vecchio ), 'La versione 2026-10-30-2 non si modifica.' );

		$prima = json_decode( (string) file_get_contents( $vecchio ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- file locale del componente.
		$ora   = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- file locale del componente.

		$this->assertSame( '2026-12-23', $ora['versione'] );
		$nuove = array_values( array_diff( array_column( $ora['fonti'], 'chiave' ), array_column( $prima['fonti'], 'chiave' ) ) );
		$this->assertSame( array( 'dl_80_2021_art_6', 'dpr_81_2022_art_1', 'dm_132_2022' ), $nuove );

		$albero = Alberatura::carica( $file );
		$this->assertSame( self::PIANO, Alberatura::carica( FILE_ALBERATURA )->voce_piao(), 'La versione in vigore conserva il PIAO.' );

		$this->assertInstanceOf( Alberatura::class, $albero );
		$this->assertSame( self::PIANO, $albero->voce_piao() );
		$this->assertSame( array( self::PERFORMANCE, self::PREVENZIONE ), $albero->assorbite_dal_piao( Piao::COMPLETO ) );
		$this->assertSame( array( self::PREVENZIONE ), $albero->assorbite_dal_piao( Piao::SEMPLIFICATO ), 'Il PIAO semplificato non ha la parte sulla performance.' );
		$this->assertSame( array(), $albero->assorbite_dal_piao( Piao::SENZA ) );
		$this->assertNull( Alberatura::carica( $vecchio )->voce_piao(), 'La versione vecchia resta leggibile, senza il PIAO.' );

		// Le chiavi che il codice conosce sono quelle del file.
		$this->assertSame( array( Piao::COMPLETO, Piao::SEMPLIFICATO ), array_keys( $ora['piao']['assorbite'] ) );

		$fonti_nuove  = array_filter(
			$ora['fonti'],
			static function ( array $fonte ) use ( $nuove ): bool {
				return in_array( $fonte['chiave'], $nuove, true );
			}
		);
		$ora['fonti'] = array_values( array_udiff( $ora['fonti'], $fonti_nuove, static fn( $a, $b ) => strcmp( $a['chiave'], $b['chiave'] ) ) );

		unset( $ora['versione'], $ora['piao'], $prima['versione'] );
		$this->assertSame( $prima, $ora, 'La versione nuova aggiunge il PIAO e tre fonti e non cambia altro.' );

		$piao = json_decode( (string) file_get_contents( FILE_ALBERATURA ), true )['piao']; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- file locale del componente.
		$this->assertInstanceOf( Alberatura::class, self::con_piao( $piao ) );

		$guasti                               = array(
			'voce inesistente'     => array_merge( $piao, array( 'voce' => 'non_esiste' ) ),
			'voce con sottovoci'   => array_merge( $piao, array( 'voce' => 'disposizioni_generali' ) ),
			'voce radice'          => array_merge( $piao, array( 'voce' => 'amministrazione_trasparente' ) ),
			'fonte assente'        => array_merge( $piao, array( 'fonte' => 'non_esiste' ) ),
			'chiave in piu'        => array_merge( $piao, array( 'altro' => 1 ) ),
			'assorbite non elenco' => array_merge( $piao, array( 'assorbite' => 'piao' ) ),
			'non un elenco'        => 'piao',
		);
		$guasti['assorbita uguale alla voce'] = $piao;
		$guasti['assorbita uguale alla voce']['assorbite']['piao']['voci'][] = self::PIANO;
		$guasti['assorbita doppia']                                      = $piao;
		$guasti['assorbita doppia']['assorbite']['piao']['voci'][]       = self::PERFORMANCE;
		$guasti['assorbita con sottovoci']                               = $piao;
		$guasti['assorbita con sottovoci']['assorbite']['piao']['voci']  = array( 'performance' );
		$guasti['assorbite vuote']                                       = $piao;
		$guasti['assorbite vuote']['assorbite']['piao']['voci']          = array();
		$guasti['fonte del piano assente']                               = $piao;
		$guasti['fonte del piano assente']['assorbite']['piao']['fonte'] = 'non_esiste';
		$guasti['nome del piano non valido']                             = $piao;
		$guasti['nome del piano non valido']['assorbite']['PIAO intero'] = $piao['assorbite']['piao'];

		foreach ( $guasti as $caso => $guasto ) {
			$letto = self::con_piao( $guasto );

			$this->assertWPError( $letto, $caso );
			$this->assertSame( 'trasparenza_albero_piao', $letto->get_error_code(), $caso );
		}
	}

	/**
	 * T-219: la dichiarazione dell'ente, senza predefinito, con permesso, nonce, conflitto e registro.
	 */
	public function test_t219_dichiarazione(): void {
		// Nessuna dichiarazione preselezionata.
		$schermata = self::schermata();
		$this->assertStringNotContainsString( 'checked', $schermata );
		$this->assertStringContainsString( 'name="' . SchermataPiao::CAMPO_PARTENZA . '" value=""', $schermata );

		foreach ( Piao::SCELTE as $scelta ) {
			$this->assertStringContainsString( 'value="' . $scelta . '"', $schermata );
		}

		$this->assertNull( Piao::scelta() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 'permesso', self::salva( Piao::COMPLETO, '' )['codice'] );

		wp_set_current_user( $this->amministratore );

		$nonce = SchermataPiao::salva(
			array(
				'_wpnonce'                    => 'sbagliato',
				SchermataPiao::CAMPO          => Piao::COMPLETO,
				SchermataPiao::CAMPO_PARTENZA => '',
			)
		);
		$this->assertSame( 'nonce', $nonce['codice'] );
		$this->assertSame( 'dati', self::salva( 'piao_intero', '' )['codice'], 'Fuori elenco.' );
		$this->assertSame( 'dati', self::salva( '', '' )['codice'], 'Niente scelto.' );
		$this->assertSame( 'dati', self::salva( Piao::COMPLETO, 'altro' )['codice'], 'Partenza fuori elenco.' );
		$this->assertNull( Piao::scelta() );

		// Un altro salvataggio in corso.
		$this->assertTrue( Blocco::prendi() );
		$altra = new \wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$altra->set_prefix( $GLOBALS['wpdb']->prefix );
		$principale      = $GLOBALS['wpdb'];
		$GLOBALS['wpdb'] = $altra; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- la connessione di un'altra richiesta.

		try {
			$this->assertSame( 'occupato', self::salva( Piao::COMPLETO, '' )['codice'] );
		} finally {
			$GLOBALS['wpdb'] = $principale; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- si rimette quella del sito.
			Blocco::rilascia();
		}

		$this->assertSame( 'salvato', self::salva( Piao::COMPLETO, '' )['codice'] );
		$this->assertSame( Piao::COMPLETO, Piao::scelta() );
		$this->assertStringContainsString( 'value="' . Piao::COMPLETO . '" checked', self::schermata() );

		// Un modulo aperto prima del cambio non lo riporta indietro.
		$this->assertSame( 'conflitto', self::salva( Piao::SENZA, '' )['codice'] );
		$this->assertSame( 'salvato', self::salva( Piao::SEMPLIFICATO, Piao::COMPLETO )['codice'] );
		$this->assertSame( 'salvato', self::salva( Piao::SEMPLIFICATO, Piao::SEMPLIFICATO )['codice'], 'Nessun cambio.' );

		$righe = conformita_core_voci_registro(
			array(
				'sezione' => SEZIONE,
				'azione'  => SchermataPiao::AZIONE_REGISTRO,
			)
		);

		$this->assertSame(
			array(
				array(
					'prima' => '',
					'dopo'  => Piao::COMPLETO,
				),
				array(
					'prima' => Piao::COMPLETO,
					'dopo'  => Piao::SEMPLIFICATO,
				),
			),
			array_column( $righe, 'dettagli' )
		);
		$this->assertSame( array( $this->amministratore, $this->amministratore ), array_map( 'intval', array_column( $righe, 'utente' ) ) );

		// Il modulo arriva alla risposta registrata.
		$this->assertSame( 10, has_action( 'admin_post_' . SchermataPiao::AZIONE, array( SchermataPiao::class, 'da_admin_post' ) ) );
	}

	/**
	 * T-219: senza la traccia nel registro la dichiarazione non cambia.
	 */
	public function test_t219_registro_che_rifiuta(): void {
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

		$this->assertSame( 'registro', self::salva( Piao::COMPLETO, '' )['codice'] );
		remove_all_filters( 'query' );
		$this->assertNull( Piao::scelta() );
	}

	/**
	 * T-220: la pagina pubblica dice del PIAO solo quello che la dichiarazione permette.
	 */
	public function test_t220_pagina_pubblica(): void {
		$frase        = 'sottosezione «Rischi corruttivi e trasparenza» del Piano integrato di attività e organizzazione';
		$collegato    = 'Contenuto nel PIAO';
		$collegamento = 'href="' . esc_url( PaginaPubblica::indirizzo( self::BASE, self::PIANO, PaginaPubblica::albero()->radice() ) ) . '"';

		// Senza dichiarazione, niente.
		foreach ( array( self::PIANO, self::PERFORMANCE, self::PREVENZIONE ) as $voce ) {
			$this->assertStringNotContainsString( 'trasparenza-pa-piao', self::pagina( $voce ), $voce );
		}

		// Una dichiarazione non ammessa conservata vale come nessuna.
		update_option( Piao::OPZIONE, 'piao_intero' );
		$this->assertStringNotContainsString( 'trasparenza-pa-piao', self::pagina( self::PIANO ) );

		update_option( Piao::OPZIONE, Piao::COMPLETO );
		$this->assertStringContainsString( esc_html( $frase ), self::pagina( self::PIANO ) );
		$this->assertStringContainsString( 'd.P.R. 81/2022', self::pagina( self::PIANO ) );
		$this->assertStringNotContainsString( $collegato, self::pagina( self::PIANO ) );

		foreach ( array( self::PERFORMANCE, self::PREVENZIONE ) as $voce ) {
			$pagina = self::pagina( $voce );

			$this->assertStringContainsString( $collegato, $pagina, $voce );
			$this->assertStringContainsString( $collegamento, $pagina, $voce );
			$this->assertStringNotContainsString( esc_html( $frase ), $pagina, $voce );
		}

		$this->assertStringNotContainsString( 'trasparenza-pa-piao', self::pagina( 'relazione_sulla_performance' ), 'La relazione sulla performance non è assorbita.' );

		update_option( Piao::OPZIONE, Piao::SEMPLIFICATO );
		$this->assertStringContainsString( 'in forma semplificata', self::pagina( self::PIANO ) );
		$this->assertStringContainsString( 'd.m. 132/2022', self::pagina( self::PIANO ) );
		$this->assertStringContainsString( $collegato, self::pagina( self::PREVENZIONE ) );
		$this->assertStringNotContainsString( 'trasparenza-pa-piao', self::pagina( self::PERFORMANCE ), 'Il PIAO semplificato non assorbe il piano della performance.' );

		update_option( Piao::OPZIONE, Piao::SENZA );

		foreach ( array( self::PIANO, self::PERFORMANCE, self::PREVENZIONE ) as $voce ) {
			$this->assertStringNotContainsString( 'trasparenza-pa-piao', self::pagina( $voce ), $voce );
		}

		// Una lettura fallita non scrive niente sul PIAO.
		update_option( Piao::OPZIONE, Piao::COMPLETO );
		$this->guasta_opzione();
		$this->assertSame( '', Piao::html( PaginaPubblica::albero(), self::PIANO, self::BASE ) );
	}

	/**
	 * T-221: gli avvisi in bacheca, mai sul sito.
	 */
	public function test_t221_avvisi_in_bacheca(): void {
		$this->assertSame( array( 'trasparenza-piao-da-dichiarare' ), self::avvisi( '2027-03-01 10:00' ) );
		$this->assertStringContainsString( 'trasparenza-piao-da-dichiarare', $this->avvisi_in_bacheca() );
		$this->assertStringContainsString( 'page=' . SchermataPiao::PAGINA, $this->avvisi_in_bacheca() );

		update_option( Piao::OPZIONE, Piao::SENZA );
		$this->assertSame( array(), self::avvisi( '2027-03-01 10:00' ), 'Senza PIAO nessun promemoria.' );

		update_option( Piao::OPZIONE, Piao::COMPLETO );
		$this->assertSame( array(), self::avvisi( '2027-01-31 23:59' ), 'Fino al 31 gennaio niente.' );
		$this->assertSame( array( 'trasparenza-piao-promemoria' ), self::avvisi( '2027-02-01 00:00' ), 'Dal 1 febbraio, senza un PIAO dell\'anno.' );

		$testo = Piao::avvisi( PaginaPubblica::albero(), new DateTimeImmutable( '2027-02-01 00:00', wp_timezone() ) )['trasparenza-piao-promemoria'];
		$this->assertStringContainsString( '2027', $testo );
		$this->assertStringContainsString( 'art. 8, c. 2, del d.m. 132/2022', $testo, 'Dice che il termine può slittare.' );

		// Un PIAO aggiornato l'anno prima non basta; uno di quest'anno, nel fuso del sito, si.
		$id = $this->piao_pubblicato( '2026-12-31 23:30:00' );
		$this->assertSame( array(), self::avvisi( '2027-02-01 00:00' ), 'Il 31/12 alle 23:30 UTC a Roma è già il 2027.' );
		wp_delete_post( $id, true );
		$this->piao_pubblicato( '2026-12-31 22:30:00' );
		$this->assertSame( array( 'trasparenza-piao-promemoria' ), self::avvisi( '2027-02-01 00:00' ) );
		$this->piao_pubblicato( '2027-01-20 09:00:00' );
		$this->assertSame( array(), self::avvisi( '2027-02-01 00:00' ) );

		update_option( Piao::OPZIONE, Piao::SEMPLIFICATO );
		$this->assertSame( array(), self::avvisi( '2027-02-01 00:00' ) );
		$this->assertSame( array( 'trasparenza-piao-promemoria' ), self::avvisi( '2028-02-01 00:00' ), 'Anche per il PIAO semplificato.' );

		// Chi non amministra la sezione non vede gli avvisi, nemmeno quello che chiede la dichiarazione.
		delete_option( Piao::OPZIONE );
		$this->assertStringContainsString( 'trasparenza-piao-da-dichiarare', $this->avvisi_in_bacheca() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertStringNotContainsString( 'trasparenza-piao', $this->avvisi_in_bacheca() );

		// Sul sito pubblico niente promemoria.
		$this->assertStringNotContainsString( 'Promemoria', self::pagina( self::PIANO ) );

		// La dichiarazione illeggibile ha il suo avviso.
		$this->guasta_opzione();
		$this->assertSame( array( 'trasparenza-piao-illeggibile' ), self::avvisi( '2027-03-01 10:00' ) );
	}

	/**
	 * T-222: il risultato del promemoria conservato per qualche ora, svuotato da ogni cambio.
	 */
	public function test_t222_promemoria_conservato(): void {
		global $wpdb;

		update_option( Piao::OPZIONE, Piao::COMPLETO );
		$giorno = '2027-03-01 10:00';

		$this->assertSame( array( 'trasparenza-piao-promemoria' ), self::avvisi( $giorno ) );
		$this->assertIsArray( get_transient( Piao::CONSERVATI ), 'Il risultato si conserva.' );

		// Un salvataggio rifà subito il conto.
		$id = $this->piao_pubblicato( '2027-01-20 09:00:00' );
		$this->assertSame( array(), self::avvisi( $giorno ) );

		// Tolto senza passare da WordPress: vale il risultato conservato.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- la prova cambia la banca dati alle spalle di WordPress.
		$wpdb->update( $wpdb->posts, array( 'post_status' => 'draft' ), array( 'ID' => $id ) );
		$this->assertSame( array(), self::avvisi( $giorno ), 'La seconda volta non rilegge.' );
		clean_post_cache( $id );
		$this->assertSame( array( 'trasparenza-piao-promemoria' ), self::avvisi( $giorno ) );

		// Il cestino rifà il conto.
		$id = $this->piao_pubblicato( '2027-01-20 09:00:00' );
		$this->assertSame( array(), self::avvisi( $giorno ) );
		wp_trash_post( $id );
		$this->assertSame( array( 'trasparenza-piao-promemoria' ), self::avvisi( $giorno ) );

		// Anche il cambio di voce, che non passa dal salvataggio del contenuto.
		$id = $this->piao_pubblicato( '2027-01-20 09:00:00' );
		$this->assertSame( array(), self::avvisi( $giorno ) );
		update_post_meta( $id, SchedaContenuto::META_COLLOCAZIONE, 'prevenzione_della_corruzione' );
		$this->assertSame( array( 'trasparenza-piao-promemoria' ), self::avvisi( $giorno ) );
		update_post_meta( $id, SchedaContenuto::META_COLLOCAZIONE, self::PIANO );
		$this->assertSame( array(), self::avvisi( $giorno ) );

		// Un risultato conservato con un'altra firma non vale.
		set_transient(
			Piao::CONSERVATI,
			array(
				'firma'     => 'altro albero',
				'millesimi' => array(),
			),
			HOUR_IN_SECONDS
		);
		$this->assertSame( array(), self::avvisi( $giorno ) );

		// Una lettura fallita ha il suo avviso e non si conserva.
		delete_transient( Piao::CONSERVATI );
		$wpdb->suppress_errors( true );
		$guasto = static function ( $sql ) use ( $wpdb ) {
			$sql = (string) $sql;

			return str_contains( $sql, SchedaContenuto::META_COLLOCAZIONE ) && 0 === strpos( ltrim( $sql ), 'SELECT' ) ? str_replace( $wpdb->postmeta, $wpdb->postmeta . '_inesistente', $sql ) : $sql;
		};
		add_filter( 'query', $guasto );
		$this->assertSame( array( 'trasparenza-piao-illeggibile' ), self::avvisi( $giorno ) );
		remove_filter( 'query', $guasto );
		$this->assertFalse( get_transient( Piao::CONSERVATI ) );
		$this->assertSame( array(), self::avvisi( $giorno ) );
	}

	/**
	 * Le letture dell'opzione della dichiarazione falliscono.
	 */
	private function guasta_opzione(): void {
		global $wpdb;

		$wpdb->suppress_errors( true );
		add_filter(
			'query',
			static function ( $sql ) use ( $wpdb ) {
				$sql = (string) $sql;

				return str_contains( $sql, Piao::OPZIONE ) && 0 === strpos( ltrim( $sql ), 'SELECT' ) ? str_replace( $wpdb->options, $wpdb->options . '_inesistente', $sql ) : $sql;
			}
		);
	}
}
