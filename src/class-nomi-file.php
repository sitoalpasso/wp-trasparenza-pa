<?php
/**
 * I nomi dei file dei dati: obbligo, date di prima pubblicazione e di ultima modifica.
 *
 * Righe di collaudo T-199 e T-200.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Le regole dei nomi vengono da un file di dati.
 *
 * Il file dice dove stanno le due date nel dato, il nome di ogni obbligo,
 * sotto quali voci dell'albero stanno i suoi file e, per ogni modello CSV, il
 * nome e la voce. Il codice non conosce nessun nome di campo. Un file
 * difettoso spegne gli indirizzi nuovi, e lo dice; lo scarico con il
 * parametro di prima resta, con il nome neutro. Scheda:
 * `docs/implementazione/nomi-file-date.md`.
 */
final class NomiFile {

	/**
	 * Formato del file che questa versione sa leggere.
	 */
	const FORMATO = 1;

	/**
	 * Parola del nome dell'ultima versione, al posto delle date.
	 */
	const ULTIMA = 'latest';

	/**
	 * Estensioni ammesse.
	 */
	const ESTENSIONI = array( 'json', 'csv' );

	/**
	 * Forma di un nome scritto nel file di dati: lettere minuscole, cifre, punto e trattino.
	 */
	const FORMA_NOME = '/\A[a-z0-9]+(?:[.-][a-z0-9]+)*\z/';

	/**
	 * File scelto dalle prove; vuoto per quello distribuito.
	 *
	 * @var string
	 */
	private static $file = '';

	/**
	 * Regole gia caricate nella richiesta.
	 *
	 * @var self|WP_Error|null
	 */
	private static $caricate = null;

	/**
	 * Percorsi delle due date nel dato.
	 *
	 * @var array{prima: array<int, string>, ultima: array<int, string>}
	 */
	private $date;

	/**
	 * Per obbligo: nome e voci dell'albero.
	 *
	 * @var array<string, array{nome: string, voci: array<int, string>}>
	 */
	private $obblighi;

	/**
	 * Per modello CSV: nome e voce dell'albero.
	 *
	 * @var array<string, array{nome: string, voce: string}>
	 */
	private $csv;

	/**
	 * Costruttore.
	 *
	 * @param array{prima: array<int, string>, ultima: array<int, string>} $date     Percorsi delle date.
	 * @param array<string, array{nome: string, voci: array<int, string>}> $obblighi Obblighi.
	 * @param array<string, array{nome: string, voce: string}>             $csv      Modelli CSV.
	 */
	private function __construct( array $date, array $obblighi, array $csv ) {
		$this->date     = $date;
		$this->obblighi = $obblighi;
		$this->csv      = $csv;
	}

	/**
	 * Sceglie il file.
	 *
	 * @internal Le prove lo puntano su copie modificate.
	 *
	 * @param string $file Percorso.
	 */
	public static function fissa_file( string $file ): void {
		self::$file     = $file;
		self::$caricate = null;
	}

	/**
	 * Riporta la classe allo stato iniziale, con il file distribuito.
	 */
	public static function azzera(): void {
		self::fissa_file( '' );
	}

	/**
	 * Le regole in uso, caricate una volta per richiesta, o il guasto.
	 *
	 * @return self|WP_Error
	 */
	public static function caricate() {
		if ( null === self::$caricate ) {
			self::$caricate = self::carica( '' === self::$file ? FILE_NOMI : self::$file );
		}

		return self::$caricate;
	}

	/**
	 * Legge e controlla il file.
	 *
	 * @param string $file Percorso.
	 * @return self|WP_Error
	 */
	public static function carica( string $file ) {
		$testo = is_readable( $file ) ? file_get_contents( $file ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- file locale del plugin.
		$dati  = is_string( $testo ) ? json_decode( $testo, true ) : null;

		if ( ! is_array( $dati ) || ( $dati['formato'] ?? null ) !== self::FORMATO ) {
			return self::guasto_file( __( 'il file non esiste, non si legge o non è nel formato che questa versione sa leggere.', 'trasparenza-pa' ) );
		}

		$date = $dati['date'] ?? null;

		if ( ! is_array( $date ) || ! self::percorso_valido( $date['prima'] ?? null ) || ! self::percorso_valido( $date['ultima'] ?? null ) ) {
			return self::guasto_file( __( 'mancano i percorsi delle due date.', 'trasparenza-pa' ) );
		}

		$obblighi = array();

		foreach ( is_array( $dati['obblighi'] ?? null ) ? $dati['obblighi'] : array() as $obbligo => $voce ) {
			if ( ! is_string( $obbligo ) || ! is_array( $voce ) || ! is_string( $voce['nome'] ?? null ) || 1 !== preg_match( self::FORMA_NOME, $voce['nome'] ) || ! self::voci_valide( $voce['voci'] ?? null ) ) {
				/* translators: %s: obbligo. */
				return self::guasto_file( sprintf( __( 'l\'obbligo %s non ha un nome e delle voci scritti bene.', 'trasparenza-pa' ), (string) $obbligo ) );
			}

			$obblighi[ $obbligo ] = array(
				'nome' => $voce['nome'],
				'voci' => $voce['voci'],
			);
		}

		if ( array() === $obblighi ) {
			return self::guasto_file( __( 'non c\'è nessun obbligo.', 'trasparenza-pa' ) );
		}

		$csv = array();

		foreach ( is_array( $dati['csv'] ?? null ) ? $dati['csv'] : array() as $modello => $voce ) {
			if ( ! is_string( $modello ) || ! is_array( $voce ) || ! is_string( $voce['nome'] ?? null ) || 1 !== preg_match( self::FORMA_NOME, $voce['nome'] ) || ! is_string( $voce['voce'] ?? null ) || '' === $voce['voce'] ) {
				/* translators: %s: modello CSV. */
				return self::guasto_file( sprintf( __( 'il modello CSV %s non ha un nome e una voce scritti bene.', 'trasparenza-pa' ), (string) $modello ) );
			}

			$csv[ $modello ] = array(
				'nome' => $voce['nome'],
				'voce' => $voce['voce'],
			);
		}

		return new self(
			array(
				'prima'  => $date['prima'],
				'ultima' => $date['ultima'],
			),
			$obblighi,
			$csv
		);
	}

	/**
	 * Avviso in bacheca se il file non va, a chi puo attivare i plugin.
	 */
	public static function mostra_avvisi(): void {
		if ( ! current_user_can( 'activate_plugins' ) || ! Avvio::registrata() ) {
			return;
		}

		$regole = self::caricate();

		if ( is_wp_error( $regole ) ) {
			printf(
				'<div class="notice notice-error trasparenza-nomi-guasto"><p>%s</p></div>',
				/* translators: 1: nome del componente, 2: motivo. */
				esc_html( sprintf( __( '%1$s: %2$s I dati restano scaricabili dagli indirizzi con il numero della voce, con un nome senza date.', 'trasparenza-pa' ), NOME, $regole->get_error_message() ) )
			);
		}
	}

	/**
	 * Il nome di un obbligo nei file, o nullo.
	 *
	 * @param string $obbligo Obbligo.
	 * @return string|null
	 */
	public function nome_obbligo( string $obbligo ): ?string {
		return $this->obblighi[ $obbligo ]['nome'] ?? null;
	}

	/**
	 * Le voci dell'albero sotto cui stanno i file di un obbligo.
	 *
	 * @param string $obbligo Obbligo.
	 * @return array<int, string>
	 */
	public function voci_obbligo( string $obbligo ): array {
		return $this->obblighi[ $obbligo ]['voci'] ?? array();
	}

	/**
	 * Gli obblighi con un nome.
	 *
	 * @return array<int, string>
	 */
	public function obblighi(): array {
		return array_keys( $this->obblighi );
	}

	/**
	 * Il nome di un modello CSV nei file, o nullo.
	 *
	 * @param string $modello Modello.
	 * @return string|null
	 */
	public function nome_csv( string $modello ): ?string {
		return $this->csv[ $modello ]['nome'] ?? null;
	}

	/**
	 * La voce dell'albero sotto cui sta un modello CSV, o nulla.
	 *
	 * @param string $modello Modello.
	 * @return string|null
	 */
	public function voce_csv( string $modello ): ?string {
		return $this->csv[ $modello ]['voce'] ?? null;
	}

	/**
	 * Le due date del nome per un dato.
	 *
	 * Le date sono quelle scritte dall'ente nel dato, nella forma GG/MM/AAAA.
	 * Se una manca, non e una data vera, l'ultima modifica viene prima della
	 * prima pubblicazione o cade dopo il giorno di riserva, il nome prende due
	 * volte il giorno di riserva (quello della validazione) e il difetto si
	 * dice.
	 *
	 * @param mixed $dato    Dato decodificato come oggetti.
	 * @param int   $riserva Istante di riserva, in secondi dall'epoca.
	 * @return array{prima: string, ultima: string, ente: bool, difetto: string} Date AAAAMMGG.
	 */
	public function date( $dato, int $riserva ): array {
		$giorno = wp_date( 'Ymd', $riserva );
		$prima  = self::giorno( self::percorri( $dato, $this->date['prima'] ) );
		$ultima = self::giorno( self::percorri( $dato, $this->date['ultima'] ) );
		$difett = '';

		if ( null === $prima || null === $ultima ) {
			$difett = __( 'le date di prima pubblicazione e di ultima modifica del dato mancano o non sono date vere nella forma GG/MM/AAAA', 'trasparenza-pa' );
		} elseif ( $ultima < $prima ) {
			$difett = __( 'la data di ultima modifica del dato viene prima della data di prima pubblicazione', 'trasparenza-pa' );
		} elseif ( $ultima > $giorno ) {
			$difett = __( 'la data di ultima modifica del dato è nel futuro', 'trasparenza-pa' );
		}

		if ( '' !== $difett ) {
			return array(
				'prima'   => $giorno,
				'ultima'  => $giorno,
				'ente'    => false,
				'difetto' => $difett,
			);
		}

		return array(
			'prima'   => (string) $prima,
			'ultima'  => (string) $ultima,
			'ente'    => true,
			'difetto' => '',
		);
	}

	/**
	 * Un nome di file.
	 *
	 * @param string      $nome       Nome dell'obbligo o del modello.
	 * @param string|null $prima      Data AAAAMMGG; nulla per l'ultima versione.
	 * @param string|null $ultima     Data AAAAMMGG; nulla per l'ultima versione.
	 * @param string      $estensione Estensione.
	 * @return string
	 */
	public static function nome( string $nome, ?string $prima, ?string $ultima, string $estensione ): string {
		return $nome . '-' . ( null === $prima || null === $ultima ? self::ULTIMA : $prima . '-' . $ultima ) . '.' . $estensione;
	}

	/**
	 * Le parti di un nome chiesto, o nullo se non ha la forma giusta.
	 *
	 * @param mixed $nome Nome chiesto.
	 * @return array{nome: string, prima: string|null, ultima: string|null, estensione: string}|null
	 */
	public static function leggi_nome( $nome ): ?array {
		if ( ! is_string( $nome ) || 1 !== preg_match( '/\A([a-z0-9]+(?:[.-][a-z0-9]+)*?)-(?:(' . self::ULTIMA . ')|([0-9]{8})-([0-9]{8}))\.(json|csv)\z/', $nome, $parti ) ) {
			return null;
		}

		$datato = '' === $parti[2];

		if ( $datato && ( null === self::giorno_compatto( $parti[3] ) || null === self::giorno_compatto( $parti[4] ) ) ) {
			return null;
		}

		return array(
			'nome'       => $parti[1],
			'prima'      => $datato ? $parti[3] : null,
			'ultima'     => $datato ? $parti[4] : null,
			'estensione' => $parti[5],
		);
	}

	/**
	 * Una data GG/MM/AAAA vera, come AAAAMMGG, o nulla.
	 *
	 * @param mixed $valore Valore letto.
	 * @return string|null
	 */
	private static function giorno( $valore ): ?string {
		if ( ! is_string( $valore ) || 1 !== preg_match( '#\A([0-9]{2})/([0-9]{2})/([0-9]{4})\z#', $valore, $parti ) || ! checkdate( (int) $parti[2], (int) $parti[1], (int) $parti[3] ) ) {
			return null;
		}

		return $parti[3] . $parti[2] . $parti[1];
	}

	/**
	 * Una data AAAAMMGG vera, o nulla.
	 *
	 * @param string $valore Valore.
	 * @return string|null
	 */
	private static function giorno_compatto( string $valore ): ?string {
		return checkdate( (int) substr( $valore, 4, 2 ), (int) substr( $valore, 6, 2 ), (int) substr( $valore, 0, 4 ) ) ? $valore : null;
	}

	/**
	 * Segue un percorso dentro il dato, solo attraverso oggetti; nullo se un passo manca.
	 *
	 * @param mixed              $valore   Punto di partenza.
	 * @param array<int, string> $percorso Nomi da seguire.
	 * @return mixed
	 */
	private static function percorri( $valore, array $percorso ) {
		foreach ( $percorso as $passo ) {
			if ( ! is_object( $valore ) || ! property_exists( $valore, $passo ) ) {
				return null;
			}

			$valore = $valore->$passo;
		}

		return $valore;
	}

	/**
	 * Un percorso: un elenco non vuoto di nomi.
	 *
	 * @param mixed $percorso Valore dichiarato.
	 * @return bool
	 */
	private static function percorso_valido( $percorso ): bool {
		if ( ! is_array( $percorso ) || array() === $percorso || ! array_is_list( $percorso ) ) {
			return false;
		}

		foreach ( $percorso as $passo ) {
			if ( ! is_string( $passo ) || '' === $passo ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Un elenco non vuoto di voci dell'albero.
	 *
	 * @param mixed $voci Valore dichiarato.
	 * @return bool
	 */
	private static function voci_valide( $voci ): bool {
		return self::percorso_valido( $voci );
	}

	/**
	 * Il guasto del file.
	 *
	 * @param string $motivo Motivo.
	 * @return WP_Error
	 */
	private static function guasto_file( string $motivo ): WP_Error {
		/* translators: %s: motivo. */
		return new WP_Error( 'trasparenza_nomi_guasto', sprintf( __( 'Il file delle regole dei nomi dei file non va: %s Gli indirizzi con le date e quelli dell\'ultima versione sono spenti.', 'trasparenza-pa' ), $motivo ) );
	}
}
