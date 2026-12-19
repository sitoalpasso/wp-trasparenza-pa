<?php
/**
 * I modelli CSV dell'Autorita e come si riempiono dai dati dei moduli.
 *
 * Righe di collaudo T-196 e T-197.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Le corrispondenze fra le colonne dei modelli CSV e i campi dei moduli.
 *
 * I modelli dell'Autorita stanno nel repository cosi come scaricati; un file
 * di dati dice, per ogni modello, quale elenco del dato da le righe e da quale
 * campo viene ogni colonna. Il codice non conosce nessun nome di campo. Al
 * caricamento ogni modello si controlla: impronta del testo normalizzato,
 * colonne identiche alla prima riga del modello, tipi conosciuti, percorsi
 * scritti bene. Un modello difettoso si spegne da solo, gli altri restano.
 * Scheda: `docs/implementazione/esportazione-formati-aperti.md`.
 */
final class ModelliCsv {

	/**
	 * Formato del file delle corrispondenze che questa versione sa leggere.
	 */
	const FORMATO = 1;

	/**
	 * I tipi di colonna.
	 *
	 * Testo, numero intero, data GG/MM/AAAA, somma in euro scritta all'italiana, e
	 * l'etichetta fissa che una sorgente di righe da alla sua riga.
	 */
	const TIPI = array( 'testo', 'intero', 'data', 'euro', 'etichetta' );

	/**
	 * Separatore delle celle, quello dei modelli.
	 */
	const SEPARATORE = ';';

	/**
	 * Segno iniziale UTF-8, che fa aprire a Excel il file con gli accenti giusti.
	 */
	const BOM = "\xEF\xBB\xBF";

	/**
	 * File delle corrispondenze scelto dalle prove; vuoto per quello distribuito.
	 *
	 * @var string
	 */
	private static $file = '';

	/**
	 * Corrispondenze gia caricate nella richiesta.
	 *
	 * @var self|null
	 */
	private static $caricati = null;

	/**
	 * Modelli validi, per identificativo.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private $modelli;

	/**
	 * Difetti dei modelli spenti, per identificativo o posizione.
	 *
	 * @var array<string, WP_Error>
	 */
	private $difetti;

	/**
	 * Guasto dell'intero file, che spegne tutti i CSV.
	 *
	 * @var WP_Error|null
	 */
	private $guasto;

	/**
	 * Costruttore.
	 *
	 * @param array<string, array<string, mixed>> $modelli Modelli validi.
	 * @param array<string, WP_Error>             $difetti Modelli spenti.
	 * @param WP_Error|null                       $guasto  Guasto del file.
	 */
	private function __construct( array $modelli, array $difetti, ?WP_Error $guasto ) {
		$this->modelli = $modelli;
		$this->difetti = $difetti;
		$this->guasto  = $guasto;
	}

	/**
	 * Sceglie il file delle corrispondenze.
	 *
	 * @internal Le prove lo puntano su copie modificate.
	 *
	 * @param string $file Percorso.
	 */
	public static function fissa_file( string $file ): void {
		self::$file     = $file;
		self::$caricati = null;
	}

	/**
	 * Riporta la classe allo stato iniziale, con il file distribuito.
	 */
	public static function azzera(): void {
		self::fissa_file( '' );
	}

	/**
	 * Le corrispondenze in uso, caricate una volta per richiesta.
	 *
	 * @return self
	 */
	public static function caricati(): self {
		if ( null === self::$caricati ) {
			self::$caricati = self::carica( '' === self::$file ? FILE_CORRISPONDENZE_CSV : self::$file );
			$motore         = SchedaVoce::motore();

			// Senza catalogo nessun dato e visibile, e nessun CSV si offre comunque.
			if ( ! is_wp_error( $motore ) ) {
				self::$caricati->confronta( $motore->catalogo() );
			}
		}

		return self::$caricati;
	}

	/**
	 * Legge e controlla il file delle corrispondenze e i modelli che nomina.
	 *
	 * Non fallisce mai per intero: un file che non si legge diventa un guasto
	 * che spegne tutti i CSV, e lo dice; il JSON non ne dipende.
	 *
	 * @param string $file Percorso del file delle corrispondenze.
	 * @return self
	 */
	public static function carica( string $file ): self {
		$testo = is_readable( $file ) ? file_get_contents( $file ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- file locale del plugin.

		if ( ! is_string( $testo ) ) {
			return new self( array(), array(), new WP_Error( 'trasparenza_csv_assente', __( 'Il file delle corrispondenze dei modelli CSV non esiste o non è leggibile: nessuno scarico in CSV.', 'trasparenza-pa' ) ) );
		}

		$dati = json_decode( str_starts_with( $testo, self::BOM ) ? substr( $testo, 3 ) : $testo, true );

		if ( ! is_array( $dati ) || ( $dati['formato'] ?? null ) !== self::FORMATO || ! is_array( $dati['modelli'] ?? null ) || ! array_is_list( $dati['modelli'] ) ) {
			return new self( array(), array(), new WP_Error( 'trasparenza_csv_illeggibile', __( 'Il file delle corrispondenze dei modelli CSV non è nel formato che questa versione sa leggere: nessuno scarico in CSV.', 'trasparenza-pa' ) ) );
		}

		$cartella = dirname( $file );
		$modelli  = array();
		$difetti  = array();

		foreach ( $dati['modelli'] as $posizione => $voce ) {
			$id     = is_array( $voce ) && is_string( $voce['modello'] ?? null ) ? $voce['modello'] : '#' . $posizione;
			$esito  = self::controlla( $voce, $cartella );
			$doppio = isset( $modelli[ $id ] ) || isset( $difetti[ $id ] );

			if ( $doppio ) {
				/* translators: %s: identificativo del modello. */
				$esito = new WP_Error( 'trasparenza_csv_doppio', sprintf( __( 'Il modello CSV %s compare due volte nel file delle corrispondenze.', 'trasparenza-pa' ), $id ) );

				unset( $modelli[ $id ] );
				$id .= '#' . $posizione;
			}

			if ( is_wp_error( $esito ) ) {
				$difetti[ $id ] = $esito;
				continue;
			}

			$modelli[ $id ] = $esito;
		}

		return new self( $modelli, $difetti, null );
	}

	/**
	 * Controlla i percorsi di ogni modello contro gli schemi delle versioni del suo obbligo.
	 *
	 * Un nome che lo schema non conosce spegnerebbe in silenzio una colonna,
	 * che uscirebbe vuota su ogni riga: e un difetto e spegne il modello. Un
	 * campo facoltativo che manca da un dato resta invece una cella vuota.
	 * Un modello per un numero di versione che il catalogo non ha e spento.
	 *
	 * @param CatalogoSchemi $catalogo Catalogo degli schemi.
	 * @return self
	 */
	public function confronta( CatalogoSchemi $catalogo ): self {
		foreach ( $this->modelli as $id => $modello ) {
			$versioni = array_filter(
				$catalogo->versioni( $modello['obbligo'] ),
				static function ( array $versione ) use ( $modello ): bool {
					return $versione['versione'] === $modello['versione'];
				}
			);
			$motivo   = array() === $versioni ? __( 'il catalogo degli schemi non ha una versione di questo obbligo con questo numero.', 'trasparenza-pa' ) : null;

			foreach ( $versioni as $versione ) {
				if ( null === $motivo ) {
					$motivo = self::nomi_sconosciuti( $modello, new ModuloSchema( $catalogo->contenuti( $modello['obbligo'], $versione['codice'] ), $versione['id'] ) );
				}
			}

			if ( null !== $motivo ) {
				$this->difetti[ $id ] = self::difetto( $id, $motivo );
				unset( $this->modelli[ $id ] );
			}
		}

		return $this;
	}

	/**
	 * Il primo nome della corrispondenza che lo schema non conosce, detto a parole, o nullo.
	 *
	 * @param array<string, mixed> $modello Modello controllato.
	 * @param ModuloSchema         $schema  Schema di una versione.
	 * @return string|null
	 */
	private static function nomi_sconosciuti( array $modello, ModuloSchema $schema ): ?string {
		$basi = array();

		if ( isset( $modello['righe']['elenco'] ) ) {
			$elenco = $schema->percorso( $modello['righe']['elenco'] );
			$base   = null === $elenco ? null : $schema->elemento( $elenco );

			if ( null === $base ) {
				return __( 'l\'elenco che dà le righe non esiste nello schema, o non è un elenco.', 'trasparenza-pa' );
			}

			$basi[] = $base;
		} else {
			foreach ( $modello['righe']['oggetti'] as $sorgente ) {
				$base = $schema->percorso( $sorgente['percorso'] );

				if ( null === $base ) {
					/* translators: %s: percorso scritto con i punti. */
					return sprintf( __( 'la parte %s, che dà una riga, non esiste nello schema.', 'trasparenza-pa' ), implode( '.', $sorgente['percorso'] ) );
				}

				$basi[] = $base;
			}
		}

		foreach ( $modello['colonne'] as $colonna ) {
			if ( 'etichetta' === $colonna['tipo'] ) {
				continue;
			}

			foreach ( $basi as $base ) {
				if ( null === $schema->percorso( $colonna['campo'], $base ) ) {
					/* translators: %s: nome della colonna. */
					return sprintf( __( 'il campo della colonna %s non esiste nello schema.', 'trasparenza-pa' ), $colonna['nome'] );
				}
			}
		}

		return null;
	}

	/**
	 * Avviso in bacheca per ogni CSV spento, a chi puo attivare i plugin.
	 *
	 * Come per gli obblighi sospesi: un modello spento sparisce dalle pagine, e
	 * chi puo correggere il file deve saperlo. Il JSON e gli altri CSV restano.
	 */
	public static function mostra_avvisi(): void {
		if ( ! current_user_can( 'activate_plugins' ) || ! Avvio::registrata() ) {
			return;
		}

		$modelli = self::caricati();
		$motivi  = null === $modelli->guasto() ? $modelli->difetti() : array( $modelli->guasto() );

		foreach ( $motivi as $motivo ) {
			printf(
				'<div class="notice notice-error trasparenza-csv-spento"><p>%s</p></div>',
				/* translators: 1: nome del componente, 2: motivo. */
				esc_html( sprintf( __( '%1$s: %2$s I dati restano scaricabili in JSON e negli altri modelli CSV.', 'trasparenza-pa' ), NOME, $motivo->get_error_message() ) )
			);
		}
	}

	/**
	 * Il guasto dell'intero file, o nullo.
	 *
	 * @return WP_Error|null
	 */
	public function guasto(): ?WP_Error {
		return $this->guasto;
	}

	/**
	 * I modelli spenti, con il motivo.
	 *
	 * @return array<string, WP_Error>
	 */
	public function difetti(): array {
		return $this->difetti;
	}

	/**
	 * Gli identificativi dei modelli in uso.
	 *
	 * @return array<int, string>
	 */
	public function identificativi(): array {
		return array_keys( $this->modelli );
	}

	/**
	 * Un modello in uso, o nullo.
	 *
	 * @param string $id Identificativo.
	 * @return array<string, mixed>|null
	 */
	public function modello( string $id ): ?array {
		return $this->modelli[ $id ] ?? null;
	}

	/**
	 * I modelli che valgono per un obbligo e per il numero di versione del suo schema.
	 *
	 * @param string $obbligo  Obbligo.
	 * @param string $versione Numero di versione dello schema, per esempio `1.0`.
	 * @return array<int, string>
	 */
	public function modelli( string $obbligo, string $versione ): array {
		$trovati = array();

		foreach ( $this->modelli as $id => $modello ) {
			if ( $modello['obbligo'] === $obbligo && $modello['versione'] === $versione ) {
				$trovati[] = $id;
			}
		}

		return $trovati;
	}

	/**
	 * Le righe di un modello ricavate da un dato, senza la riga dei nomi delle colonne.
	 *
	 * Un valore che non si converte non diventa una cella vuota: e un errore
	 * che spegne questo CSV per questo dato. Un campo che manca, ammesso dallo
	 * schema perche il dato e conforme, da una cella vuota.
	 *
	 * @param string $id   Modello.
	 * @param mixed  $dato Dato decodificato in oggetti.
	 * @return array<int, array<int, string>>|WP_Error
	 */
	public function righe( string $id, $dato ) {
		$modello = $this->modello( $id );

		if ( null === $modello ) {
			return self::non_convertibile( $id, __( 'il modello non è in uso.', 'trasparenza-pa' ) );
		}

		$basi = array();

		if ( isset( $modello['righe']['elenco'] ) ) {
			$elenco = self::percorri( $dato, $modello['righe']['elenco'] );

			if ( is_wp_error( $elenco ) ) {
				return self::non_convertibile( $id, $elenco->get_error_message() );
			}

			if ( null !== $elenco && ! is_array( $elenco ) ) {
				return self::non_convertibile( $id, __( 'il campo che dà le righe non è un elenco.', 'trasparenza-pa' ) );
			}

			foreach ( (array) $elenco as $elemento ) {
				$basi[] = array( $elemento, null );
			}
		} else {
			foreach ( $modello['righe']['oggetti'] as $sorgente ) {
				$base = self::percorri( $dato, $sorgente['percorso'] );

				if ( is_wp_error( $base ) ) {
					return self::non_convertibile( $id, $base->get_error_message() );
				}

				if ( null === $base ) {
					continue;
				}

				if ( array_key_exists( 'etichetta', $sorgente ) && null === $sorgente['etichetta'] ) {
					return self::non_convertibile( $id, __( 'il dato contiene una parte per cui il modello dell\'Autorità non dice che cosa scrivere nella colonna del tipo.', 'trasparenza-pa' ) );
				}

				$basi[] = array( $base, $sorgente['etichetta'] ?? null );
			}
		}

		$righe = array();

		foreach ( $basi as list( $base, $etichetta ) ) {
			$riga = array();

			foreach ( $modello['colonne'] as $colonna ) {
				if ( 'etichetta' === $colonna['tipo'] ) {
					$riga[] = (string) $etichetta;
					continue;
				}

				$valore = self::percorri( $base, $colonna['campo'] );

				if ( is_wp_error( $valore ) ) {
					return self::non_convertibile( $id, $valore->get_error_message() );
				}

				$cella = self::converti( $valore, $colonna['tipo'] );

				if ( null === $cella ) {
					/* translators: %s: nome della colonna. */
					return self::non_convertibile( $id, sprintf( __( 'un valore della colonna %s non è nella forma che il modello chiede.', 'trasparenza-pa' ), $colonna['nome'] ) );
				}

				$riga[] = $cella;
			}

			$righe[] = $riga;
		}

		return $righe;
	}

	/**
	 * Il testo del CSV di un modello per un dato: segno iniziale, nomi delle colonne, righe.
	 *
	 * Nullo quando il dato non ha righe per quel modello: un file con la sola
	 * riga dei nomi non si offre.
	 *
	 * @param string $id   Modello.
	 * @param mixed  $dato Dato decodificato in oggetti.
	 * @return string|null|WP_Error
	 */
	public function testo( string $id, $dato ) {
		$righe = $this->righe( $id, $dato );

		if ( is_wp_error( $righe ) ) {
			return $righe;
		}

		if ( array() === $righe ) {
			return null;
		}

		$modello = (array) $this->modello( $id );
		$nomi    = array();

		foreach ( $modello['colonne'] as $colonna ) {
			$nomi[] = self::cella( $colonna['nome'], 'nomi' );
		}

		$testo = self::BOM . implode( self::SEPARATORE, $nomi ) . "\r\n";

		foreach ( $righe as $riga ) {
			$celle = array();

			foreach ( $riga as $posizione => $valore ) {
				$celle[] = self::cella( $valore, $modello['colonne'][ $posizione ]['tipo'] );
			}

			$testo .= implode( self::SEPARATORE, $celle ) . "\r\n";
		}

		return $testo;
	}

	/**
	 * Una cella scritta nel CSV.
	 *
	 * Fra virgolette se contiene il separatore, virgolette o a capo, con le
	 * virgolette raddoppiate. Una cella di testo che comincia con `=`, `+`,
	 * `-`, `@`, tabulazione o ritorno a capo prende un apostrofo davanti:
	 * Excel la mostra come testo invece di eseguirla come formula. Numeri,
	 * date e importi hanno gia una forma controllata e non si toccano.
	 *
	 * @param string $valore Valore.
	 * @param string $tipo   Tipo della colonna.
	 * @return string
	 */
	public static function cella( string $valore, string $tipo ): string {
		if ( in_array( $tipo, array( 'testo', 'etichetta' ), true ) && '' !== $valore && false !== strpos( "=+-@\t\r", $valore[0] ) ) {
			$valore = "'" . $valore;
		}

		if ( strpbrk( $valore, self::SEPARATORE . "\"\r\n" ) !== false ) {
			$valore = '"' . str_replace( '"', '""', $valore ) . '"';
		}

		return $valore;
	}

	/**
	 * Il testo di un modello in forma normalizzata: UTF-8, senza segno iniziale, a capo LF.
	 *
	 * I modelli dell'Autorita sono in una codifica vecchia (Latin-1): un testo
	 * che non e UTF-8 valido si legge come Latin-1. Cosi la stessa tabella
	 * salvata in un'altra codifica o con altri a capo ha la stessa impronta.
	 *
	 * @param string $grezzo Testo come sta nel file.
	 * @return string
	 */
	public static function normalizza( string $grezzo ): string {
		// Senza estensioni facoltative del PHP: in Latin-1 ogni byte e un carattere.
		if ( 1 !== preg_match( '//u', $grezzo ) ) {
			$grezzo = (string) preg_replace_callback(
				'/[\x80-\xFF]/',
				static function ( array $byte ): string {
					$codice = ord( $byte[0] );

					return chr( 0xC0 | ( $codice >> 6 ) ) . chr( 0x80 | ( $codice & 0x3F ) );
				},
				$grezzo
			);
		}

		if ( str_starts_with( $grezzo, self::BOM ) ) {
			$grezzo = substr( $grezzo, 3 );
		}

		return str_replace( array( "\r\n", "\r" ), "\n", $grezzo );
	}

	/**
	 * L'impronta di un modello, calcolata sul testo normalizzato.
	 *
	 * @param string $grezzo Testo come sta nel file.
	 * @return string
	 */
	public static function impronta( string $grezzo ): string {
		return hash( 'sha256', self::normalizza( $grezzo ) );
	}

	/**
	 * Controlla una voce del file delle corrispondenze e il suo modello.
	 *
	 * @param mixed  $voce     Voce del file.
	 * @param string $cartella Cartella del file.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function controlla( $voce, string $cartella ) {
		if ( ! is_array( $voce ) ) {
			return self::difetto( '?', __( 'la voce non è un insieme di chiavi e valori.', 'trasparenza-pa' ) );
		}

		$id = $voce['modello'] ?? null;

		if ( ! is_string( $id ) || 1 !== preg_match( '/\A[a-z0-9][a-z0-9.\-]{0,63}\z/', $id ) ) {
			return self::difetto( '?', __( 'manca l\'identificativo del modello, o non è scritto in lettere minuscole, cifre, punti e trattini.', 'trasparenza-pa' ) );
		}

		foreach ( array( 'obbligo', 'versione', 'nome', 'file', 'impronta' ) as $chiave ) {
			if ( ! is_string( $voce[ $chiave ] ?? null ) || '' === $voce[ $chiave ] ) {
				/* translators: %s: nome della chiave. */
				return self::difetto( $id, sprintf( __( 'manca la chiave %s.', 'trasparenza-pa' ), $chiave ) );
			}
		}

		if ( basename( $voce['file'] ) !== $voce['file'] || ! str_ends_with( $voce['file'], '.csv' ) ) {
			return self::difetto( $id, __( 'il file del modello deve essere un CSV nella stessa cartella.', 'trasparenza-pa' ) );
		}

		$grezzo = is_readable( $cartella . '/' . $voce['file'] ) ? file_get_contents( $cartella . '/' . $voce['file'] ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- file locale del plugin.

		if ( ! is_string( $grezzo ) ) {
			return self::difetto( $id, __( 'il file del modello non esiste o non è leggibile.', 'trasparenza-pa' ) );
		}

		if ( ! hash_equals( strtolower( $voce['impronta'] ), self::impronta( $grezzo ) ) ) {
			return self::difetto( $id, __( 'il file del modello non ha il contenuto dichiarato, quindi non passa per quello dell\'Autorità.', 'trasparenza-pa' ) );
		}

		$righe = self::sorgente_righe( $voce['righe'] ?? null );

		if ( is_wp_error( $righe ) ) {
			return self::difetto( $id, $righe->get_error_message() );
		}

		$colonne = self::colonne( $voce['colonne'] ?? null, isset( $righe['oggetti'] ) );

		if ( is_wp_error( $colonne ) ) {
			return self::difetto( $id, $colonne->get_error_message() );
		}

		$prima_riga = explode( "\n", self::normalizza( $grezzo ), 2 )[0];

		if ( explode( self::SEPARATORE, $prima_riga ) !== array_column( $colonne, 'nome' ) ) {
			return self::difetto( $id, __( 'le colonne della corrispondenza non sono identiche alla prima riga del modello.', 'trasparenza-pa' ) );
		}

		return array(
			'modello'  => $id,
			'obbligo'  => $voce['obbligo'],
			'versione' => $voce['versione'],
			'nome'     => $voce['nome'],
			'file'     => $voce['file'],
			'righe'    => $righe,
			'colonne'  => $colonne,
		);
	}

	/**
	 * Controlla da dove vengono le righe: un solo elenco, oppure oggetti nominati.
	 *
	 * @param mixed $righe Valore dichiarato.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function sorgente_righe( $righe ) {
		if ( ! is_array( $righe ) || 1 !== count( $righe ) ) {
			return new WP_Error( 'trasparenza_csv_righe', __( 'le righe devono venire da un solo elenco oppure da oggetti nominati, non da tutti e due né da nessuno.', 'trasparenza-pa' ) );
		}

		if ( array_key_exists( 'elenco', $righe ) ) {
			if ( ! self::percorso_valido( $righe['elenco'] ) || array() === $righe['elenco'] ) {
				return new WP_Error( 'trasparenza_csv_righe', __( 'il percorso dell\'elenco che dà le righe non è scritto bene.', 'trasparenza-pa' ) );
			}

			return array( 'elenco' => $righe['elenco'] );
		}

		$oggetti = $righe['oggetti'] ?? null;

		if ( ! is_array( $oggetti ) || ! array_is_list( $oggetti ) || array() === $oggetti ) {
			return new WP_Error( 'trasparenza_csv_righe', __( 'le righe devono venire da un solo elenco oppure da oggetti nominati.', 'trasparenza-pa' ) );
		}

		$puliti = array();

		foreach ( $oggetti as $sorgente ) {
			if ( ! is_array( $sorgente ) || ! self::percorso_valido( $sorgente['percorso'] ?? null ) || array() === $sorgente['percorso'] || array() !== array_diff( array_keys( $sorgente ), array( 'percorso', 'etichetta' ) ) ) {
				return new WP_Error( 'trasparenza_csv_righe', __( 'una sorgente di righe non ha il percorso scritto bene.', 'trasparenza-pa' ) );
			}

			if ( array_key_exists( 'etichetta', $sorgente ) && null !== $sorgente['etichetta'] && ( ! is_string( $sorgente['etichetta'] ) || '' === $sorgente['etichetta'] ) ) {
				return new WP_Error( 'trasparenza_csv_righe', __( 'l\'etichetta di una sorgente di righe deve essere un testo, oppure nulla quando l\'Autorità non la indica.', 'trasparenza-pa' ) );
			}

			$puliti[] = $sorgente;
		}

		return array( 'oggetti' => $puliti );
	}

	/**
	 * Controlla le colonne.
	 *
	 * @param mixed $colonne  Valore dichiarato.
	 * @param bool  $oggetti  Se le righe vengono da oggetti nominati, che sole danno un'etichetta.
	 * @return array<int, array{nome: string, tipo: string, campo: array<int, string>}>|WP_Error
	 */
	private static function colonne( $colonne, bool $oggetti ) {
		if ( ! is_array( $colonne ) || ! array_is_list( $colonne ) || array() === $colonne ) {
			return new WP_Error( 'trasparenza_csv_colonne', __( 'mancano le colonne.', 'trasparenza-pa' ) );
		}

		$pulite = array();

		foreach ( $colonne as $colonna ) {
			$nome = is_array( $colonna ) ? ( $colonna['nome'] ?? null ) : null;
			$tipo = is_array( $colonna ) ? ( $colonna['tipo'] ?? null ) : null;

			if ( ! is_string( $nome ) || '' === $nome || ! in_array( $tipo, self::TIPI, true ) ) {
				return new WP_Error( 'trasparenza_csv_colonne', __( 'una colonna non ha il nome, o ha un tipo sconosciuto.', 'trasparenza-pa' ) );
			}

			if ( 'etichetta' === $tipo ) {
				if ( ! $oggetti ) {
					return new WP_Error( 'trasparenza_csv_colonne', __( 'una colonna di etichetta vale solo per le righe che vengono da oggetti nominati.', 'trasparenza-pa' ) );
				}

				$pulite[] = array(
					'nome'  => $nome,
					'tipo'  => $tipo,
					'campo' => array(),
				);
				continue;
			}

			if ( ! self::percorso_valido( $colonna['campo'] ?? null ) ) {
				/* translators: %s: nome della colonna. */
				return new WP_Error( 'trasparenza_csv_colonne', sprintf( __( 'il campo della colonna %s non è scritto bene.', 'trasparenza-pa' ), $nome ) );
			}

			$pulite[] = array(
				'nome'  => $nome,
				'tipo'  => $tipo,
				'campo' => $colonna['campo'],
			);
		}

		return $pulite;
	}

	/**
	 * Un percorso e un elenco di nomi, anche vuoto.
	 *
	 * @param mixed $percorso Valore dichiarato.
	 * @return bool
	 */
	private static function percorso_valido( $percorso ): bool {
		if ( ! is_array( $percorso ) || ! array_is_list( $percorso ) ) {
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
	 * Segue un percorso dentro il dato, solo attraverso oggetti.
	 *
	 * Nullo se un passo manca; errore se un passo attraversa un elenco o un
	 * valore semplice: un campo preso dentro un elenco diverso da quello che
	 * da le righe non saprebbe a quale riga appartiene.
	 *
	 * @param mixed              $valore   Punto di partenza.
	 * @param array<int, string> $percorso Nomi da seguire.
	 * @return mixed|WP_Error
	 */
	private static function percorri( $valore, array $percorso ) {
		foreach ( $percorso as $passo ) {
			if ( ! is_object( $valore ) ) {
				return new WP_Error( 'trasparenza_csv_percorso', __( 'un campo della corrispondenza passa attraverso un elenco o un valore semplice.', 'trasparenza-pa' ) );
			}

			if ( ! property_exists( $valore, $passo ) ) {
				return null;
			}

			$valore = $valore->$passo;
		}

		return $valore;
	}

	/**
	 * Un valore nella forma del modello, o nullo se non ci sta.
	 *
	 * @param mixed  $valore Valore letto, nullo se il campo manca.
	 * @param string $tipo   Tipo della colonna.
	 * @return string|null
	 */
	private static function converti( $valore, string $tipo ): ?string {
		if ( null === $valore ) {
			return '';
		}

		switch ( $tipo ) {
			case 'intero':
				return is_int( $valore ) ? (string) $valore : null;
			case 'data':
				return is_string( $valore ) && 1 === preg_match( '#\A[0-9]{2}/[0-9]{2}/[0-9]{4}\z#', $valore ) ? $valore : null;
			case 'euro':
				return is_string( $valore ) && 1 === preg_match( '/\A-?[0-9]{1,3}(\.[0-9]{3})*,[0-9]{2}\z/', $valore ) ? $valore : null;
			default:
				return is_string( $valore ) ? $valore : null;
		}
	}

	/**
	 * Un modello spento al caricamento.
	 *
	 * @param string $id     Modello.
	 * @param string $motivo Motivo.
	 * @return WP_Error
	 */
	private static function difetto( string $id, string $motivo ): WP_Error {
		/* translators: 1: identificativo del modello, 2: motivo. */
		return new WP_Error( 'trasparenza_csv_difetto', sprintf( __( 'Il CSV del modello %1$s è spento: %2$s', 'trasparenza-pa' ), $id, $motivo ) );
	}

	/**
	 * Un dato che non si converte nel modello.
	 *
	 * @param string $id     Modello.
	 * @param string $motivo Motivo.
	 * @return WP_Error
	 */
	private static function non_convertibile( string $id, string $motivo ): WP_Error {
		/* translators: 1: identificativo del modello, 2: motivo. */
		return new WP_Error( 'trasparenza_csv_non_convertibile', sprintf( __( 'Il CSV %1$s non si offre per questo dato: %2$s', 'trasparenza-pa' ), $id, $motivo ) );
	}
}
