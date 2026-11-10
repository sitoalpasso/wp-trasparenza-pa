<?php
/**
 * Lo stesso documento all'albo e in trasparenza, una copia per sezione: righe T-168..T-169.
 *
 * Sono le due righe di ALBO-15 del collaudo dell'albo, provate qui d'accordo
 * con il suo repository. Girano nella suite della convivenza, nello stesso
 * avvio di T-148..T-151 e dopo di loro: l'atto si costruisce con le funzioni
 * pubbliche dell'albo, senza i suoi aiuti di prova, che azzerano anche la
 * sezione della trasparenza.
 *
 * Le impronte attese si calcolano qui, sui contenuti dei file, prima di
 * consegnarli ai componenti. Ogni "non si scarica" ha accanto il suo "prima
 * si scaricava", e ogni controllo sulla copia dell'albo ha accanto quello
 * sulla copia della trasparenza nello stesso istante.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa\Tests;

use TrasparenzaPa\Installazione;
use TrasparenzaPa\PaginaPubblica;
use TrasparenzaPa\SchedaContenuto;
use TrasparenzaPa\SchedaDocumenti;
use WP;
use WP_UnitTestCase;

use const TrasparenzaPa\OPZIONE_VERSIONE;
use const TrasparenzaPa\TIPO_CONTENUTO;

/**
 * Due copie, due vite: l'albo chiude o oscura la sua, la trasparenza tiene la sua.
 */
class ConAlboDocumentiTest extends WP_UnitTestCase {

	use AmbienteTrasparenza;
	use DepositoDiProva;

	/**
	 * La pubblicazione degli atti di prova, nell'ora del sito.
	 */
	private const ISTANTE_PUBBLICAZIONE = '2041-10-01 09:30:00';

	/**
	 * La defissione e l'oscuramento, a pubblicazione in corso.
	 */
	private const ISTANTE_DOPO = '2041-10-05 10:00:00';

	/**
	 * Dopo la fine dei 15 giorni, che cade il 16 ottobre.
	 */
	private const ISTANTE_SCADUTO = '2041-10-20 10:00:00';

	/**
	 * Amministratore.
	 *
	 * @var int
	 */
	private $amministratore = 0;

	/**
	 * Chi redige e pubblica all'albo, con il ruolo proprio dell'albo.
	 *
	 * @var int
	 */
	private $pubblicatore = 0;

	/**
	 * Tipo dell'atto, con durata di 15 giorni.
	 *
	 * @var int
	 */
	private $tipo = 0;

	/**
	 * Organo.
	 *
	 * @var int
	 */
	private $organo = 0;

	/**
	 * Pagina dell'albo.
	 *
	 * @var int
	 */
	private $pagina_albo = 0;

	/**
	 * Risposte del punto pubblico raccolte al posto dell'emissione.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private $risposte = array();

	/**
	 * Permessi dei due componenti, utenti, tipo con durata, anno aperto, festivi, orologi e consegna osservata.
	 */
	public function set_up(): void {
		parent::set_up();

		$this->assertTrue( \AlboPretorioPa\Avvio::registrata(), 'Precondizione: l\'albo e\' registrato in questo avvio.' );
		$this->assertTrue( \TrasparenzaPa\Avvio::registrata(), 'Precondizione: la trasparenza e\' registrata in questo avvio.' );

		$this->set_permalink_structure( '' );
		update_option( 'timezone_string', 'Europe/Rome' );

		delete_option( OPZIONE_VERSIONE );
		$this->assertTrue( Installazione::aggiorna_se_serve(), 'Precondizione: permessi della trasparenza.' );
		$this->assertTrue( \AlboPretorioPa\Permessi::applica(), 'Precondizione: permessi dell\'albo.' );

		PaginaPubblica::fissa_file( __DIR__ . '/dati/albero-finto.json' );
		PaginaPubblica::da_init();

		$this->amministratore = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->pubblicatore   = (int) self::factory()->user->create( array( 'role' => \AlboPretorioPa\RUOLO ) );

		wp_set_current_user( $this->amministratore );

		$this->tipo   = $this->voce( \AlboPretorioPa\TASSONOMIA_TIPO_ATTO, 'Deliberazione' );
		$this->organo = $this->voce( \AlboPretorioPa\TASSONOMIA_ORGANO, 'Giunta' );

		$this->assertTrue( \AlboPretorioPa\Durate::configura( $this->tipo, 15, 'norma', 'Estremi di prova' ) );

		$this->fissa_orologi( self::ISTANTE_PUBBLICAZIONE );

		$this->assertTrue( \AlboPretorioPa\Repertorio::dichiara( 0, $this->amministratore, \AlboPretorioPa\Passaggi::ora() ), 'Precondizione: l\'anno delle prove numera.' );
		$this->assertTrue( \AlboPretorioPa\Festivi::salva( \AlboPretorioPa\Festivi::SPENTO, '', $this->amministratore, \AlboPretorioPa\Passaggi::ora() ), 'Precondizione: la scelta sui festivi e\' fatta.' );

		$this->pagina_albo = (int) self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Albo pretorio',
				'post_content' => '[' . \AlboPretorioPa\PaginaPubblica::CODICE_BREVE . ']',
			)
		);

		\AlboPretorioPa\PaginaPubblica::azzera();

		$this->aggancia_server_finto();

		\Conformita_Core_Consegna::fissa_emettitore(
			function ( array $risposta ) {
				$this->risposte[] = $risposta;
			}
		);
	}

	/**
	 * Orologi, consegna, server finto e richiesta dell'albo.
	 */
	public function tear_down(): void {
		\AlboPretorioPa\Passaggi::azzera_orologio();
		\Conformita_Core_Scadenza::azzera_orologio();
		\Conformita_Core_Consegna::azzera_emettitore();
		$this->sgancia_server_finto();
		\AlboPretorioPa\PaginaPubblica::azzera();
		\AlboPretorioPa\PaginaPubblica::azzera_richiesta();
		PaginaPubblica::fissa_file( __DIR__ . '/dati/albero-finto.json' );
		PaginaPubblica::da_init();

		parent::tear_down();
	}

	/**
	 * Lo stesso istante sull'orologio dell'albo e su quello del componente comune.
	 *
	 * @param string $locale Data e ora nel fuso del sito.
	 */
	private function fissa_orologi( string $locale ): void {
		$istante = new \DateTimeImmutable( $locale, wp_timezone() );

		\AlboPretorioPa\Passaggi::fissa_orologio( $istante );
		\Conformita_Core_Scadenza::fissa_orologio( $istante );
	}

	/**
	 * Una voce di un elenco dell'albo.
	 *
	 * @param string $elenco Elenco.
	 * @param string $nome   Nome.
	 * @return int
	 */
	private function voce( string $elenco, string $nome ): int {
		$esito = wp_insert_term( $nome, $elenco );

		$this->assertIsArray( $esito );

		return (int) $esito['term_id'];
	}

	/**
	 * Esegue una funzione come l'utente indicato, e rimette quello di prima.
	 *
	 * @param int      $utente   Utente.
	 * @param callable $funzione Funzione.
	 * @return mixed
	 */
	private function come( int $utente, callable $funzione ) {
		$prima = get_current_user_id();

		wp_set_current_user( $utente );

		try {
			return $funzione();
		} finally {
			wp_set_current_user( $prima );
		}
	}

	/**
	 * Un PDF minimo, diverso a ogni chiamata.
	 *
	 * @param string $segno Testo che lo distingue.
	 * @return string
	 */
	private function pdf( string $segno ): string {
		return "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n% " . $segno . ' ' . wp_generate_password( 12, false ) . "\n";
	}

	/**
	 * Un atto dell'albo pubblicato con il passaggio vero, con il contenuto indicato come documento principale.
	 *
	 * @param string $contenuto Contenuto del documento principale.
	 * @return array{0: int, 1: int} Atto e documento principale.
	 */
	private function atto_pubblicato( string $contenuto ): array {
		$this->fissa_orologi( self::ISTANTE_PUBBLICAZIONE );

		$atto = wp_insert_post(
			array(
				'post_type'    => \AlboPretorioPa\TIPO,
				'post_status'  => 'draft',
				'post_title'   => 'Atto di prova',
				'post_content' => 'Testo di prova.',
				'post_author'  => $this->pubblicatore,
			)
		);

		$this->assertIsInt( $atto );

		wp_set_object_terms( $atto, array( $this->tipo ), \AlboPretorioPa\TASSONOMIA_TIPO_ATTO );
		wp_set_object_terms( $atto, array( $this->organo ), \AlboPretorioPa\TASSONOMIA_ORGANO );
		update_post_meta( $atto, \AlboPretorioPa\META_DATA_ADOZIONE, '2041-09-10' );

		$documento = \AlboPretorioPa\DocumentiAtto::deposita( $atto, $this->file_temporaneo( 'delibera.pdf', $contenuto ), \AlboPretorioPa\DocumentiAtto::PRINCIPALE, 'percorso_locale' );

		$this->assertIsInt( $documento, is_wp_error( $documento ) ? $documento->get_error_message() : '' );

		$this->come(
			$this->pubblicatore,
			static function () use ( $atto ) {
				return wp_update_post(
					array(
						'ID'          => $atto,
						'post_status' => 'pending',
					)
				);
			}
		);
		clean_post_cache( $atto );

		$esito = $this->come(
			$this->pubblicatore,
			static function () use ( $atto ) {
				return albo_pretorio_pubblica( $atto, array( 'conferma' => true ) );
			}
		);

		$this->assertIsArray( $esito, is_wp_error( $esito ) ? implode( ' ', $esito->get_error_messages() ) : '' );
		$this->assertSame( 'publish', get_post_status( $atto ), 'Precondizione: l\'atto e\' pubblicato.' );

		return array( $atto, $documento );
	}

	/**
	 * Un contenuto della trasparenza mostrato in una voce, con il contenuto indicato come documento.
	 *
	 * @param string $contenuto Contenuto del file.
	 * @return array{0: int, 1: int} Contenuto e documento.
	 */
	private function contenuto_pubblicato( string $contenuto ): array {
		$id = (int) self::factory()->post->create(
			array(
				'post_type'   => TIPO_CONTENUTO,
				'post_status' => 'publish',
				'post_title'  => 'Contenuto con lo stesso documento',
			)
		);

		add_post_meta( $id, SchedaContenuto::META_COLLOCAZIONE, 'zeta_uno' );
		$this->assertTrue( conformita_core_imposta_fine_pubblicazione( $id, '2099-12-31' ) );

		$esito = SchedaDocumenti::deposita( $id, $this->file_temporaneo( 'delibera.pdf', $contenuto ), 'percorso_locale' );

		$this->assertSame( 'salvato', $esito['codice'], 'Precondizione: il deposito deve riuscire. ' . $esito['messaggio'] );

		$documenti = SchedaDocumenti::documenti( $id );

		return array( $id, (int) end( $documenti ) );
	}

	/**
	 * Lo stesso file caricato una volta per sezione.
	 *
	 * @param string $contenuto Contenuto del file.
	 * @return array{atto: int, albo: int, contenuto: int, trasparenza: int}
	 */
	private function due_copie( string $contenuto ): array {
		list( $atto, $albo )                = $this->atto_pubblicato( $contenuto );
		list( $contenuto_id, $trasparenza ) = $this->contenuto_pubblicato( $contenuto );

		$this->assertNotSame( $albo, $trasparenza, 'Due documenti distinti.' );
		$this->assertNotSame( get_attached_file( $albo ), get_attached_file( $trasparenza ), 'Con due file distinti.' );

		return array(
			'atto'        => $atto,
			'albo'        => $albo,
			'contenuto'   => $contenuto_id,
			'trasparenza' => $trasparenza,
		);
	}

	/**
	 * La risposta del punto pubblico per un documento, da visitatore anonimo, con l'indirizzo pubblico.
	 *
	 * @param int $documento Documento.
	 * @return array<string, mixed>
	 */
	private function scarica( int $documento ): array {
		$indirizzo = conformita_core_indirizzo_consegna( $documento );

		$this->assertIsString( $indirizzo );

		parse_str( (string) wp_parse_url( $indirizzo, PHP_URL_QUERY ), $variabili );

		$utente = get_current_user_id();
		wp_set_current_user( 0 );

		$richiesta             = new WP();
		$richiesta->query_vars = $variabili;
		$this->risposte        = array();

		try {
			\Conformita_Core_Consegna::serve_pubblica( $richiesta );
		} finally {
			wp_set_current_user( $utente );
		}

		$this->assertCount( 1, $this->risposte, 'Precondizione: una risposta del punto pubblico.' );

		return $this->risposte[0];
	}

	/**
	 * Pretende che il documento si scarichi e sia il file con l'impronta attesa.
	 *
	 * @param int    $documento Documento.
	 * @param string $impronta  Impronta attesa, calcolata dalla prova.
	 * @param string $come      Messaggio.
	 */
	private function si_scarica( int $documento, string $impronta, string $come ): void {
		$risposta = $this->scarica( $documento );

		$this->assertSame( 200, $risposta['stato'], $come . ': si scarica.' );
		$this->assertSame( $impronta, hash_file( 'sha256', (string) $risposta['percorso'] ), $come . ': ed e\' il file atteso.' );
	}

	/**
	 * La scheda dell'atto sulla pagina dell'albo, da visitatore anonimo.
	 *
	 * @param int $atto Atto.
	 * @return string
	 */
	private function scheda_albo( int $atto ): string {
		wp_set_current_user( 0 );
		\AlboPretorioPa\PaginaPubblica::azzera_richiesta();

		$this->go_to( add_query_arg( \AlboPretorioPa\PaginaPubblica::PARAMETRO_ATTO, $atto, (string) get_permalink( $this->pagina_albo ) ) );

		$pagina = get_post( $this->pagina_albo );

		$GLOBALS['post'] = $pagina; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- la pagina in corso, come la mette il tema.
		setup_postdata( $pagina );

		$html = (string) apply_filters( 'the_content', $pagina->post_content );

		wp_set_current_user( $this->amministratore );

		return $html;
	}

	/**
	 * Il collegamento a un documento come lo stampa una pagina.
	 *
	 * @param int $documento Documento.
	 * @return string
	 */
	private function collegamento( int $documento ): string {
		return esc_url( (string) conformita_core_indirizzo_consegna( $documento ) );
	}

	/**
	 * T-168: atto tolto dall'albo; la copia dell'albo non esce piu', quella della trasparenza si', nello stesso istante.
	 */
	public function test_t168_defissione(): void {
		$file     = $this->pdf( 'delibera' );
		$impronta = hash( 'sha256', $file );
		$copie    = $this->due_copie( $file );

		$this->fissa_orologi( self::ISTANTE_DOPO );

		$this->si_scarica( $copie['albo'], $impronta, 'Prima, la copia dell\'albo' );
		$this->si_scarica( $copie['trasparenza'], $impronta, 'Prima, la copia della trasparenza' );
		$this->assertStringContainsString( $this->collegamento( $copie['albo'] ), $this->scheda_albo( $copie['atto'] ), 'Prima, la scheda dell\'atto elenca la copia dell\'albo.' );

		$esito = $this->come(
			$this->pubblicatore,
			static function () use ( $copie ) {
				return albo_pretorio_defiggi( $copie['atto'], 'dati_inesatti', 'Il nome del destinatario e\' sbagliato: si ripubblica corretto.' );
			}
		);

		$this->assertNotWPError( $esito, is_wp_error( $esito ) ? implode( ' ', $esito->get_error_messages() ) : '' );
		clean_post_cache( $copie['atto'] );
		$this->assertNotSame( 'publish', get_post_status( $copie['atto'] ), 'Precondizione: l\'atto non e\' piu\' pubblicato.' );

		$this->assertSame( 404, $this->scarica( $copie['albo'] )['stato'], 'Dopo, la copia dell\'albo non esce dal punto pubblico.' );
		$this->assertStringNotContainsString( $this->collegamento( $copie['albo'] ), $this->scheda_albo( $copie['atto'] ), 'E la pagina dell\'albo non la elenca.' );
		$this->si_scarica( $copie['trasparenza'], $impronta, 'Nello stesso istante, la copia della trasparenza' );
		$this->assertSame( array( $copie['trasparenza'] ), SchedaDocumenti::documenti( $copie['contenuto'] ), 'Il contenuto della trasparenza ha ancora il suo documento.' );
	}

	/**
	 * T-168: atto scaduto con il compito pianificato mai eseguito; la copia dell'albo non esce, quella della trasparenza si'.
	 */
	public function test_t168_scadenza(): void {
		$file     = $this->pdf( 'delibera' );
		$impronta = hash( 'sha256', $file );
		$copie    = $this->due_copie( $file );

		$this->fissa_orologi( self::ISTANTE_DOPO );

		$this->si_scarica( $copie['albo'], $impronta, 'Prima, la copia dell\'albo' );
		$this->si_scarica( $copie['trasparenza'], $impronta, 'Prima, la copia della trasparenza' );

		$this->fissa_orologi( self::ISTANTE_SCADUTO );

		$this->assertSame( 'publish', get_post_status( $copie['atto'] ), 'Precondizione: il compito pianificato non e\' passato, lo stato e\' ancora pubblicato.' );
		$this->assertTrue( conformita_core_scaduto( $copie['atto'] ), 'Precondizione: per il componente comune l\'atto e\' scaduto.' );

		$this->assertSame( 404, $this->scarica( $copie['albo'] )['stato'], 'Dopo la fine, la copia dell\'albo non esce dal punto pubblico.' );
		$this->assertStringNotContainsString( $this->collegamento( $copie['albo'] ), $this->scheda_albo( $copie['atto'] ), 'E la pagina dell\'albo non la elenca.' );
		$this->si_scarica( $copie['trasparenza'], $impronta, 'Nello stesso istante, la copia della trasparenza' );
	}

	/**
	 * T-169: la copia dell'albo sostituita per oscuramento; quella della trasparenza resta identica, nello stesso istante.
	 */
	public function test_t169_oscuramento(): void {
		$file         = $this->pdf( 'delibera' );
		$impronta     = hash( 'sha256', $file );
		$copie        = $this->due_copie( $file );
		$sul_disco    = (string) get_attached_file( $copie['trasparenza'] );
		$oscurato     = $this->pdf( 'delibera oscurata' );
		$impronta_osc = hash( 'sha256', $oscurato );

		$this->fissa_orologi( self::ISTANTE_DOPO );

		$this->si_scarica( $copie['albo'], $impronta, 'Prima, la copia dell\'albo' );
		$this->si_scarica( $copie['trasparenza'], $impronta, 'Prima, la copia della trasparenza' );
		$this->assertSame( $impronta, hash_file( 'sha256', $sul_disco ), 'Precondizione: il file della trasparenza sul disco.' );

		$entrante = $this->file_temporaneo( 'delibera-oscurata.pdf', $oscurato );
		$esito    = $this->come(
			$this->pubblicatore,
			static function () use ( $copie, $entrante ) {
				return albo_pretorio_oscura(
					$copie['atto'],
					$copie['albo'],
					$entrante,
					'percorso_locale',
					array(
						'conferma' => true,
						'causa'    => \AlboPretorioPa\Passaggi::CAUSA_DATI_ECCEDENTI,
						'motivo'   => 'Il documento riporta l\'indirizzo di casa del destinatario.',
					)
				);
			}
		);

		$this->assertIsArray( $esito, is_wp_error( $esito ) ? implode( ' ', $esito->get_error_messages() ) : '' );

		$this->si_scarica( (int) $esito['documento'], $impronta_osc, 'Dopo, l\'albo consegna la versione oscurata' );
		$this->assertSame( 404, $this->scarica( $copie['albo'] )['stato'], 'E non piu\' quella uscente.' );
		$this->si_scarica( $copie['trasparenza'], $impronta, 'Nello stesso istante, la copia della trasparenza, identica a prima' );
		$this->assertSame( $sul_disco, (string) get_attached_file( $copie['trasparenza'] ), 'Il file della trasparenza e\' lo stesso.' );
		$this->assertSame( $impronta, hash_file( 'sha256', $sul_disco ), 'E sul disco non e\' cambiato.' );
		$this->assertSame( array( $copie['trasparenza'] ), SchedaDocumenti::documenti( $copie['contenuto'] ), 'Il contenuto della trasparenza ha lo stesso documento.' );
	}
}
