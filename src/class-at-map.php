<?php
/**
 * La mappa dei link della sezione (at_map) e la riga ATmap del robots.
 *
 * Righe di collaudo T-203..T-208.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa;

use TrasparenzaPa\Vendor\Opis\JsonSchema\Validator;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Il file che associa a ogni voce del modello dell'Autorita l'indirizzo della
 * sua pagina nella sezione.
 *
 * Si scrive a ogni richiesta dall'albero, dalla pagina della sezione e dalla
 * corrispondenza dei nomi, che e un file di dati con lo schema ufficiale
 * accanto: i nomi del modello non stanno qui. Esce solo se lo schema lo
 * accetta; altrimenti "non trovato", e la bacheca dice perche. La data di
 * ultima modifica e il giorno in cui il contenuto e cambiato l'ultima volta.
 * La riga ATmap nel robots c'e solo se chi amministra la accende.
 */
final class AtMap {

	/**
	 * Parametro della richiesta del file.
	 */
	const PARAMETRO = 'trasparenza_at_map';

	/**
	 * Nome del file, come lo vuole la Guida.
	 */
	const NOME = 'at_map.json';

	/**
	 * Regola di riscrittura dell'indirizzo nella cartella principale del sito.
	 */
	const REGOLA = '^at_map\.json$';

	/**
	 * Opzione con la regola scritta nell'elenco delle regole.
	 */
	const OPZIONE_REGOLA = 'trasparenza_pa_regola_at_map';

	/**
	 * Opzione con l'impronta del contenuto e il giorno in cui e cambiato.
	 */
	const OPZIONE_DATA = 'trasparenza_pa_data_at_map';

	/**
	 * Opzione della riga ATmap nel robots: '1' accesa, altrimenti spenta.
	 */
	const OPZIONE_ROBOTS = 'trasparenza_pa_riga_atmap';

	/**
	 * File della corrispondenza, se le prove ne fissano un altro.
	 *
	 * @var string|null
	 */
	private static $file = null;

	/**
	 * Cartella del sito in cui cercare un file vero, se le prove ne fissano un'altra.
	 *
	 * @var string|null
	 */
	private static $cartella = null;

	/**
	 * Corrispondenza letta, o errore.
	 *
	 * @var array<string, mixed>|WP_Error|null
	 */
	private static $regole = null;

	/**
	 * Aggancia regola, parametro, consegna, robots e avvisi.
	 */
	public static function aggancia(): void {
		add_action( 'init', array( self::class, 'da_init' ), 20 );
		add_action( 'wp_loaded', array( self::class, 'da_wp_loaded' ) );
		add_filter( 'query_vars', array( self::class, 'da_query_vars' ) );
		add_action( 'template_redirect', array( self::class, 'da_template_redirect' ), 1 );
		add_filter( 'robots_txt', array( self::class, 'da_robots_txt' ), 20 );
		add_action( 'admin_notices', array( self::class, 'mostra_avvisi' ) );
	}

	/**
	 * Le prove fissano un altro file della corrispondenza o un'altra cartella del sito.
	 *
	 * @internal
	 * @param string|null $file     File della corrispondenza.
	 * @param string|null $cartella Cartella del sito.
	 */
	public static function fissa( ?string $file, ?string $cartella = null ): void {
		self::$file     = $file;
		self::$cartella = $cartella;
		self::$regole   = null;
	}

	/**
	 * Aggancio a `init`: la regola dell'indirizzo nella cartella principale.
	 */
	public static function da_init(): void {
		add_rewrite_rule( self::REGOLA, 'index.php?' . self::PARAMETRO . '=1', 'top' );
	}

	/**
	 * Aggancio a `wp_loaded`: scrive l'elenco delle regole la prima volta.
	 */
	public static function da_wp_loaded(): void {
		if ( get_option( self::OPZIONE_REGOLA ) === self::REGOLA ) {
			return;
		}

		flush_rewrite_rules( false );
		update_option( self::OPZIONE_REGOLA, self::REGOLA, true );
	}

	/**
	 * Aggancio a `query_vars`.
	 *
	 * @param mixed $variabili Parametri pubblici.
	 * @return array<int, string>
	 */
	public static function da_query_vars( $variabili ): array {
		$variabili   = is_array( $variabili ) ? $variabili : array();
		$variabili[] = self::PARAMETRO;

		return $variabili;
	}

	/**
	 * La corrispondenza fra voci del modello e voci dell'albero, con lo schema, o l'errore.
	 *
	 * @return array{voci: array<string, string>, campo_data: string, schema: object, id: string}|WP_Error
	 */
	public static function regole() {
		if ( null !== self::$regole ) {
			return self::$regole;
		}

		$file  = self::$file ?? FILE_AT_MAP;
		$guaio = new WP_Error( 'trasparenza_at_map_guasta', __( 'il file della corrispondenza fra voci del modello dell\'Autorità e voci dell\'albero manca o è scritto male: il pacchetto del componente è incompleto.', 'trasparenza-pa' ) );
		$dati  = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- file del pacchetto.

		if ( ! is_array( $dati ) || 1 !== ( $dati['formato'] ?? null ) || ! is_array( $dati['voci'] ?? null ) || array() === $dati['voci'] || ! is_string( $dati['campo_data'] ?? null ) || ! is_string( $dati['schema'] ?? null ) || ! is_string( $dati['impronta'] ?? null ) ) {
			self::$regole = $guaio;

			return $guaio;
		}

		foreach ( $dati['voci'] as $chiave => $voce ) {
			if ( ! is_string( $chiave ) || ! is_string( $voce ) || '' === $voce ) {
				self::$regole = $guaio;

				return $guaio;
			}
		}

		$percorso = dirname( $file ) . '/' . basename( $dati['schema'] );
		$testo    = is_readable( $percorso ) ? (string) file_get_contents( $percorso ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- file del pacchetto.

		// Lo schema e quello dichiarato, byte per byte, come gli schemi dei dati.
		if ( '' === $testo || ! hash_equals( $dati['impronta'], hash( 'sha256', $testo ) ) ) {
			self::$regole = $guaio;

			return $guaio;
		}

		$schema = json_decode( str_starts_with( $testo, "\xEF\xBB\xBF" ) ? substr( $testo, 3 ) : $testo, false );

		if ( ! is_object( $schema ) || ! isset( $schema->{'$id'} ) || ! is_string( $schema->{'$id'} ) ) {
			self::$regole = $guaio;

			return $guaio;
		}

		self::$regole = array(
			'voci'       => $dati['voci'],
			'campo_data' => $dati['campo_data'],
			'schema'     => $schema,
			'id'         => $schema->{'$id'},
		);

		return self::$regole;
	}

	/**
	 * Gli indirizzi delle voci del modello, o il motivo per cui non ci sono.
	 *
	 * @return array<string, string>|WP_Error
	 */
	public static function indirizzi() {
		$regole = self::regole();

		if ( is_wp_error( $regole ) ) {
			return $regole;
		}

		$albero = PaginaPubblica::albero();

		if ( null === $albero ) {
			return new WP_Error( 'trasparenza_at_map_albero', __( 'l\'albero della sezione non si è potuto leggere.', 'trasparenza-pa' ) );
		}

		$pagina = VecchiIndirizzi::sezione();

		if ( null === $pagina ) {
			return new WP_Error( 'trasparenza_at_map_sezione', __( 'non è scelta la pagina della sezione, e senza di lei le voci non hanno un indirizzo. Sceglierla in "Importazione dalle pagine", parte "Vecchi indirizzi".', 'trasparenza-pa' ) );
		}

		$base      = (string) get_permalink( $pagina );
		$radice    = $albero->radice();
		$indirizzi = array();

		foreach ( $regole['voci'] as $chiave => $voce ) {
			if ( ! $albero->esiste( $voce ) ) {
				/* translators: %s: identificativo della voce dell'albero. */
				return new WP_Error( 'trasparenza_at_map_voce', sprintf( __( 'la voce %s dell\'albero in uso non c\'è, e il modello dell\'Autorità chiede tutte le sue voci.', 'trasparenza-pa' ), $voce ) );
			}

			$indirizzi[ $chiave ] = PaginaPubblica::indirizzo( $base, $voce, $radice );
		}

		return $indirizzi;
	}

	/**
	 * Il file da consegnare, gia controllato contro lo schema, o il motivo per cui non esce.
	 *
	 * @return string|WP_Error
	 */
	public static function mappa_json() {
		$indirizzi = self::indirizzi();

		if ( is_wp_error( $indirizzi ) ) {
			return $indirizzi;
		}

		$regole = self::regole();

		if ( is_wp_error( $regole ) ) {
			return $regole;
		}

		$data = self::data( $indirizzi );

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$json      = array_merge(
			array(
				'$schema'             => $regole['id'],
				$regole['campo_data'] => $data,
			),
			$indirizzi
		);
		$testo     = (string) wp_json_encode( $json, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );
		$controllo = self::valida( $testo );

		return is_wp_error( $controllo ) ? $controllo : $testo;
	}

	/**
	 * Controlla un testo contro lo schema dell'Autorita.
	 *
	 * @param string $testo Testo JSON.
	 * @return true|WP_Error
	 */
	public static function valida( string $testo ) {
		$regole = self::regole();

		if ( is_wp_error( $regole ) ) {
			return $regole;
		}

		$comune = self::comune();
		$dato   = json_decode( $testo, false );

		if ( null === $comune || ! class_exists( Validator::class ) || ! is_object( $dato ) ) {
			return new WP_Error( 'trasparenza_at_map_controllo', __( 'il controllo della mappa contro lo schema dell\'Autorità non si è potuto fare.', 'trasparenza-pa' ) );
		}

		$validatore = new Validator( null, 1, false );
		$validatore->resolver()->registerRaw( $comune, (string) $comune->{'$id'} );
		$validatore->resolver()->registerRaw( $regole['schema'], $regole['id'] );

		try {
			$errore = $validatore->validate( $dato, $regole['id'] )->error();
		} catch ( \Throwable $guasto ) {
			return new WP_Error( 'trasparenza_at_map_controllo', __( 'il controllo della mappa contro lo schema dell\'Autorità non si è potuto fare.', 'trasparenza-pa' ), $guasto->getMessage() );
		}

		if ( null !== $errore ) {
			/* translators: %s: punto del file in cui sta il difetto. */
			return new WP_Error( 'trasparenza_at_map_difforme', sprintf( __( 'la mappa non rispetta lo schema dell\'Autorità (difetto in %s).', 'trasparenza-pa' ), '/' . implode( '/', $errore->data()->fullPath() ) ) );
		}

		return true;
	}

	/**
	 * Lo schema dei campi comuni, quello degli schemi dei dati.
	 *
	 * @return object|null
	 */
	private static function comune(): ?object {
		$testo = (string) file_get_contents( dirname( FILE_CATALOGO_SCHEMI ) . '/commons-v1.0.schema.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- file del pacchetto.
		$dato  = json_decode( str_starts_with( $testo, "\xEF\xBB\xBF" ) ? substr( $testo, 3 ) : $testo, false );

		return is_object( $dato ) && isset( $dato->{'$id'} ) ? $dato : null;
	}

	/**
	 * Il giorno in cui il contenuto della mappa e cambiato l'ultima volta, GG/MM/AAAA.
	 *
	 * @param array<string, string> $indirizzi Indirizzi delle voci.
	 * @return string|WP_Error
	 */
	private static function data( array $indirizzi ) {
		$impronta = hash( 'sha256', (string) wp_json_encode( $indirizzi ) );
		$salvata  = Opzione::leggi( self::OPZIONE_DATA );

		if ( is_wp_error( $salvata ) ) {
			return $salvata;
		}

		if ( is_array( $salvata ) && ( $salvata['impronta'] ?? null ) === $impronta && is_string( $salvata['data'] ?? null ) ) {
			return $salvata['data'];
		}

		$oggi = (string) wp_date( 'd/m/Y' );

		$nuova = array(
			'impronta' => $impronta,
			'data'     => $oggi,
		);

		update_option( self::OPZIONE_DATA, $nuova, false );

		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( self::OPZIONE_DATA, 'options' );

		// Una data non conservata tornerebbe nuova domani, per lo stesso contenuto: meglio nessuna mappa.
		if ( Opzione::leggi( self::OPZIONE_DATA ) !== $nuova ) {
			return new WP_Error( 'trasparenza_at_map_data', __( 'la data di ultima modifica della mappa non si è potuta conservare nella banca dati.', 'trasparenza-pa' ) );
		}

		return $oggi;
	}

	/**
	 * Se l'indirizzo nella cartella principale funziona: indirizzi belli, senza index.php, regola scritta.
	 *
	 * @return bool
	 */
	public static function indirizzo_bello(): bool {
		return '' !== (string) get_option( 'permalink_structure' )
			&& ! $GLOBALS['wp_rewrite']->using_index_permalinks()
			&& get_option( self::OPZIONE_REGOLA ) === self::REGOLA;
	}

	/**
	 * L'indirizzo pubblico della mappa.
	 *
	 * @return string
	 */
	public static function indirizzo(): string {
		return self::indirizzo_bello() ? home_url( '/' . self::NOME ) : add_query_arg( self::PARAMETRO, '1', home_url( '/' ) );
	}

	/**
	 * Se nella cartella del sito c'e un file vero con lo stesso nome, che il server manda al posto di questo.
	 *
	 * @return bool
	 */
	public static function file_vero(): bool {
		return file_exists( ( self::$cartella ?? CartellaSito::percorso() ) . self::NOME );
	}

	/**
	 * Se la riga ATmap e accesa.
	 *
	 * @return bool
	 */
	public static function riga_accesa(): bool {
		return '1' === get_option( self::OPZIONE_ROBOTS );
	}

	/**
	 * La riga ATmap, con l'indirizzo assoluto.
	 *
	 * @return string
	 */
	public static function riga(): string {
		return 'ATmap: ' . self::indirizzo();
	}

	/**
	 * La risposta alla richiesta: il file, o nullo per "non trovato"; falso se la richiesta non lo chiede.
	 *
	 * @return array{nome: string, corpo: string, tipo: string}|null|false
	 */
	public static function chiesto() {
		$chiesto = get_query_var( self::PARAMETRO );

		if ( '' === $chiesto || null === $chiesto ) {
			return false;
		}

		$json = '1' === $chiesto ? self::mappa_json() : null;

		return is_string( $json )
			? array(
				'nome'  => self::NOME,
				'corpo' => $json,
				'tipo'  => 'application/json',
			)
			: null;
	}

	/**
	 * Le intestazioni della mappa.
	 *
	 * Lettura permessa da ogni altro sito (TRASP-24, T-213), come per i file
	 * dei dati: la mappa e pubblica e in sola lettura.
	 *
	 * @return array<string, string>
	 */
	public static function intestazioni(): array {
		return array(
			'Content-Type'                => 'application/json; charset=UTF-8',
			'X-Content-Type-Options'      => 'nosniff',
			'Cache-Control'               => 'no-cache',
			'Access-Control-Allow-Origin' => '*',
		);
	}

	/**
	 * Aggancio a `template_redirect`: consegna la mappa, o "non trovato".
	 */
	public static function da_template_redirect(): void {
		$consegna = self::chiesto();

		if ( false === $consegna ) {
			return;
		}

		if ( null === $consegna ) {
			DatiPubblici::servi( null );

			return;
		}

		DatiPubblici::manda( self::intestazioni(), $consegna['corpo'] );
	}

	/**
	 * Aggancio a `robots_txt`: la riga ATmap, solo se accesa e se la mappa esce.
	 *
	 * @param mixed $testo Testo del file.
	 * @return string
	 */
	public static function da_robots_txt( $testo ): string {
		$testo = (string) $testo;

		if ( ! self::riga_accesa() || ! is_string( self::mappa_json() ) ) {
			return $testo;
		}

		return rtrim( $testo, "\n" ) . "\n\n" . self::riga() . "\n";
	}

	/**
	 * I problemi da dire a chi amministra.
	 *
	 * La pagina della sezione non ancora scelta non e un guasto: la schermata
	 * della mappa lo dice, ma non ogni pagina della bacheca.
	 *
	 * @param bool $tutti Anche la pagina della sezione non ancora scelta.
	 * @return array<int, string>
	 */
	public static function problemi( bool $tutti = true ): array {
		$problemi = array();
		$json     = self::mappa_json();

		if ( is_wp_error( $json ) && ( $tutti || 'trasparenza_at_map_sezione' !== $json->get_error_code() ) ) {
			/* translators: %s: motivo. */
			$problemi[] = sprintf( __( 'La mappa dei link della sezione (at_map) non esce: %s', 'trasparenza-pa' ), $json->get_error_message() );
		}

		if ( self::file_vero() ) {
			$problemi[] = __( 'Nella cartella del sito c\'è già un file at_map.json, che il server manda al posto della mappa scritta dal componente. Toglierlo, o tenerlo aggiornato a mano.', 'trasparenza-pa' );
		}

		if ( ! is_wp_error( $json ) && ! self::indirizzo_bello() ) {
			/* translators: %s: indirizzo della mappa. */
			$problemi[] = sprintf( __( 'La mappa dei link si raggiunge da %s: con gli indirizzi semplici, o con quelli che passano da index.php, il nome at_map.json nella cartella principale non arriva al sito. Per l\'indirizzo consigliato dalla Guida, scegliere in Impostazioni, Permalink, una struttura senza index.php.', 'trasparenza-pa' ), self::indirizzo() );
		}

		if ( self::riga_accesa() && ! is_wp_error( $json ) ) {
			$robots = ControlloRobots::testo();

			if ( is_string( $robots ) && ! str_contains( $robots, self::riga() ) ) {
				/* translators: %s: riga da copiare. */
				$problemi[] = sprintf( __( 'La riga ATmap è accesa, ma il file robots.txt del sito è scritto a mano sul server e il componente non lo può cambiare. Aggiungerci questa riga: %s', 'trasparenza-pa' ), self::riga() );
			}
		}

		return $problemi;
	}

	/**
	 * Avvisi a chi amministra.
	 */
	public static function mostra_avvisi(): void {
		if ( ! current_user_can( 'activate_plugins' ) || ! Avvio::registrata() ) {
			return;
		}

		foreach ( self::problemi( false ) as $problema ) {
			printf( '<div class="notice notice-warning trasparenza-at-map"><p>%s</p></div>', esc_html( $problema ) );
		}
	}
}
