<?php
/**
 * I collegamenti da una voce a un'altra parte del sito dell'ente.
 *
 * Righe di collaudo T-236..T-241. Scheda: `docs/implementazione/voce-per-collegamento.md`.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa;

use DateTimeImmutable;
use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Per voce, il collegamento alla parte del sito in cui il dato si trova gia.
 *
 * L'art. 9, c. 1, secondo periodo, del d.lgs. 33/2013 permette di sostituire
 * la pubblicazione nella sezione con un collegamento alla parte del sito in
 * cui i dati sono presenti. Il collegamento porta a un indirizzo del sito
 * dell'ente o a un'altra voce della sezione, ha un'etichetta e il giorno da
 * cui vale. Nessun valore predefinito: una voce senza collegamento dichiarato
 * resta senza collegamento.
 *
 * Ogni condizione che vale al salvataggio si ricontrolla a ogni lettura: la
 * pagina di arrivo puo cambiare dopo, e un collegamento non piu valido non si
 * mostra.
 */
final class Collegamenti {

	/**
	 * Opzione in cui si conservano i collegamenti, per voce.
	 */
	const OPZIONE = 'trasparenza_pa_collegamenti';

	/**
	 * Opzione in cui si conservano gli altri domini che l'ente dichiara come suoi.
	 */
	const OPZIONE_DOMINI = 'trasparenza_pa_domini_ente';

	/**
	 * I campi di un collegamento, nell'ordine in cui si mostrano.
	 *
	 * Uno solo fra indirizzo e arrivo (la voce di arrivo) e pieno.
	 */
	const CAMPI = array( 'indirizzo', 'arrivo', 'etichetta', 'data' );

	/**
	 * Numero massimo di altri domini dichiarati.
	 */
	const DOMINI_MASSIMI = 5;

	/**
	 * Codice dell'errore di lettura.
	 */
	const GUASTO = 'trasparenza_collegamento_lettura';

	/**
	 * Un collegamento vuoto: nessun collegamento.
	 *
	 * @return array{indirizzo: string, arrivo: string, etichetta: string, data: string}
	 */
	public static function vuoto(): array {
		return array_fill_keys( self::CAMPI, '' );
	}

	/**
	 * Controlla la forma del collegamento inviato per una voce e lo restituisce com'e.
	 *
	 * Solo le regole che non dipendono da cosa c'e dall'altra parte: quelle
	 * le guarda verifica(). Un campo che la pulizia cambierebbe si rifiuta.
	 *
	 * @param Alberatura           $albero  Albero in vigore.
	 * @param string               $voce    Voce di partenza.
	 * @param array<string, mixed> $inviati Campi inviati.
	 * @param array<int, string>   $domini  Altri domini dichiarati.
	 * @return array{indirizzo: string, arrivo: string, etichetta: string, data: string}|WP_Error
	 */
	public static function controlla( Alberatura $albero, string $voce, array $inviati, array $domini ) {
		if ( null === $albero->voce( $voce ) || $voce === $albero->radice() ) {
			return self::errore( __( 'La voce di partenza non è fra quelle dell\'albero in vigore.', 'trasparenza-pa' ) );
		}

		$valori = array();

		foreach ( self::CAMPI as $campo ) {
			if ( ! isset( $inviati[ $campo ] ) || ! is_string( $inviati[ $campo ] ) ) {
				return self::errore( __( 'I campi del collegamento devono esserci tutti, ed essere testi.', 'trasparenza-pa' ) );
			}

			$valori[ $campo ] = $inviati[ $campo ];
		}

		if ( self::vuoto() === $valori ) {
			return $valori;
		}

		if ( ( '' === $valori['indirizzo'] ) === ( '' === $valori['arrivo'] ) ) {
			return self::errore( __( 'Il collegamento porta a un indirizzo oppure a un\'altra voce della sezione: uno dei due, non tutti e due.', 'trasparenza-pa' ) );
		}

		if ( '' !== $valori['arrivo'] ) {
			if ( null === $albero->voce( $valori['arrivo'] ) || $valori['arrivo'] === $albero->radice() ) {
				return self::errore( __( 'La voce di arrivo non è fra quelle dell\'albero in vigore.', 'trasparenza-pa' ) );
			}

			if ( $valori['arrivo'] === $voce ) {
				return self::errore( __( 'Una voce non si collega a sé stessa.', 'trasparenza-pa' ) );
			}
		} else {
			$errore = self::indirizzo_ammesso( $valori['indirizzo'], $domini );

			if ( null !== $errore ) {
				return self::errore( $errore );
			}
		}

		if ( '' === $valori['etichetta'] || sanitize_text_field( $valori['etichetta'] ) !== $valori['etichetta'] || mb_strlen( $valori['etichetta'] ) > Rinvii::ETICHETTA_MASSIMA ) {
			return self::errore( __( 'L\'etichetta del collegamento è obbligatoria: su una riga, senza codice e al massimo di 200 caratteri. Dice cosa si trova dall\'altra parte.', 'trasparenza-pa' ) );
		}

		$giorno = 1 === preg_match( '/\A(\d{4})-(\d{2})-(\d{2})\z/', $valori['data'], $parti ) && checkdate( (int) $parti[2], (int) $parti[3], (int) $parti[1] );

		if ( ! $giorno ) {
			return self::errore( __( 'La data del collegamento è obbligatoria, nella forma AAAA-MM-GG, ed esistente nel calendario.', 'trasparenza-pa' ) );
		}

		if ( strcmp( $valori['data'], Rinvii::oggi() ) > 0 ) {
			return self::errore( __( 'La data del collegamento non può essere dopo oggi: è il giorno da cui il collegamento è nella voce.', 'trasparenza-pa' ) );
		}

		return $valori;
	}

	/**
	 * Perche un indirizzo non si accetta, o nullo se si accetta.
	 *
	 * @param string             $indirizzo Indirizzo.
	 * @param array<int, string> $domini    Altri domini dichiarati.
	 * @return string|null
	 */
	private static function indirizzo_ammesso( string $indirizzo, array $domini ): ?string {
		$schema_web = 1 === preg_match( '#^https?://#i', $indirizzo );

		if ( ! $schema_web || strlen( $indirizzo ) > Rinvii::INDIRIZZO_MASSIMO || esc_url_raw( $indirizzo, array( 'http', 'https' ) ) !== $indirizzo ) {
			return __( 'L\'indirizzo del collegamento deve essere un indirizzo web completo, che inizia con https:// o http://, al massimo di 2000 caratteri.', 'trasparenza-pa' );
		}

		$host = strtolower( (string) wp_parse_url( $indirizzo, PHP_URL_HOST ) );

		if ( ! in_array( self::senza_www( $host ), self::domini_ammessi( $domini ), true ) ) {
			return __( 'L\'indirizzo non è del sito dell\'ente: il collegamento porta a un\'altra parte di questo sito o di un dominio che l\'ente ha dichiarato come suo. Per le banche dati nazionali c\'è il rinvio.', 'trasparenza-pa' );
		}

		$percorso  = untrailingslashit( (string) wp_parse_url( $indirizzo, PHP_URL_PATH ) );
		$query     = (string) wp_parse_url( $indirizzo, PHP_URL_QUERY );
		$del_sito  = self::senza_www( $host ) === self::senza_www( self::host_sito() );
		$pagina    = $del_sito ? url_to_postid( $indirizzo ) : 0;
		$frontale  = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		$casa      = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
		$alla_casa = $del_sito ? $percorso === $casa : '' === $percorso && '' === $query;

		// Sul sito la pagina iniziale con una query qualunque resta la pagina iniziale, salvo che la query porti a un'altra pagina.
		if ( ( $alla_casa && ( 0 === $pagina || $pagina === $frontale ) ) || ( $frontale > 0 && $pagina === $frontale ) ) {
			return __( 'Il collegamento non può portare alla pagina iniziale del sito: deve portare alla pagina in cui il dato si trova.', 'trasparenza-pa' );
		}

		// Una pagina della sezione si riconosce dal codice breve, anche se non e quella scelta.
		if ( $pagina > 0 && VecchiIndirizzi::sezione_valida( $pagina ) ) {
			parse_str( $query, $parametri );

			return isset( $parametri[ PaginaPubblica::PARAMETRO_VOCE ] )
				? __( 'L\'indirizzo è quello di una voce della sezione: sceglierla dall\'elenco delle voci invece di scriverne l\'indirizzo.', 'trasparenza-pa' )
				: __( 'Il collegamento non può portare alla pagina della sezione: deve portare alla pagina in cui il dato si trova.', 'trasparenza-pa' );
		}

		return null;
	}

	/**
	 * Cosa c'e dall'altra parte del collegamento, al salvataggio e a ogni lettura.
	 *
	 * Esito "valido", "non_valido" con il motivo, o "guasto" se una lettura
	 * non e riuscita. Un valido puo portare un avviso (pagina senza testo).
	 * La pagina di questo WordPress si riconosce al salvataggio, quando chi
	 * salva puo vederla, e se ne conserva il numero: in lettura si guarda
	 * quello, perche per un visitatore una pagina non pubblica non si
	 * riconosce dall'indirizzo, e sembrerebbe valida.
	 *
	 * @param Alberatura            $albero       Albero in vigore.
	 * @param string                $voce         Voce di partenza.
	 * @param array<string, string> $collegamento Collegamento controllato, non vuoto.
	 * @param int|null              $pagina       Numero della pagina conservato; nullo al salvataggio, per riconoscerla.
	 * @return array{esito: string, motivo: string, avviso: string, pagina: int}
	 */
	public static function verifica( Alberatura $albero, string $voce, array $collegamento, ?int $pagina = null ): array {
		$stati = StatiObbligo::conservati();

		if ( is_wp_error( $stati ) ) {
			return self::verificato( 'guasto', __( 'gli stati delle voci non si sono potuti leggere dalla banca dati', 'trasparenza-pa' ) );
		}

		$partenza = StatiObbligo::valido( $stati[ $voce ] ?? null );

		if ( StatiObbligo::NON_APPLICABILE === $partenza || StatiObbligo::SOSPESO === $partenza ) {
			return self::verificato( 'non_valido', __( 'la voce di partenza è dichiarata non applicabile o sospesa, e lì la pagina dice già perché il dato manca', 'trasparenza-pa' ) );
		}

		if ( '' !== $collegamento['arrivo'] ) {
			$arrivo = StatiObbligo::valido( $stati[ $collegamento['arrivo'] ] ?? null );

			if ( StatiObbligo::NON_APPLICABILE === $arrivo || StatiObbligo::SOSPESO === $arrivo ) {
				return self::verificato( 'non_valido', __( 'la voce di arrivo è dichiarata non applicabile o sospesa', 'trasparenza-pa' ) );
			}

			$propri = self::propri( $albero, $collegamento['arrivo'] );

			if ( is_wp_error( $propri ) ) {
				return self::verificato( 'guasto', $propri->get_error_message() );
			}

			if ( ! $propri ) {
				return self::verificato( 'non_valido', __( 'la voce di arrivo non ha niente di suo: un collegamento verso una voce vuota, o che a sua volta rimanda altrove, è una catena di rimandi', 'trasparenza-pa' ) );
			}

			return self::verificato( 'valido' );
		}

		if ( null === $pagina ) {
			$pagina = max( 0, url_to_postid( $collegamento['indirizzo'] ) );
		}

		if ( $pagina <= 0 ) {
			return self::verificato( 'valido' );
		}

		return self::pagina( $pagina );
	}

	/**
	 * L'esito di una pagina di questo WordPress, letta dalla banca dati.
	 *
	 * @param int $pagina Numero della pagina.
	 * @return array{esito: string, motivo: string, avviso: string, pagina: int}
	 */
	private static function pagina( int $pagina ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- serve distinguere la pagina cancellata dalla lettura fallita, cosa che get_post() non dice.
		$riga = $wpdb->get_row( $wpdb->prepare( "SELECT post_type, post_status, post_password, post_content FROM {$wpdb->posts} WHERE ID = %d", $pagina ), ARRAY_A );

		if ( '' !== $wpdb->last_error ) {
			return self::verificato( 'guasto', __( 'la pagina di arrivo non si è potuta leggere dalla banca dati', 'trasparenza-pa' ), '', $pagina );
		}

		if ( ! is_array( $riga ) ) {
			return self::verificato( 'non_valido', __( 'la pagina di arrivo non c\'è più', 'trasparenza-pa' ), '', $pagina );
		}

		if ( 'publish' !== $riga['post_status'] || '' !== (string) $riga['post_password'] ) {
			return self::verificato( 'non_valido', __( 'la pagina di arrivo non è pubblicata, o è protetta da password', 'trasparenza-pa' ), '', $pagina );
		}

		// Solo i tipi che il componente comune governa hanno una scadenza: una pagina comune non ne ha.
		if ( conformita_core_tipo_registrato( (string) $riga['post_type'] ) && conformita_core_scaduto( $pagina ) ) {
			return self::verificato( 'non_valido', __( 'la pagina di arrivo è scaduta e non si mostra più', 'trasparenza-pa' ), '', $pagina );
		}

		if ( '' === trim( wp_strip_all_tags( (string) $riga['post_content'] ) ) ) {
			return self::verificato( 'valido', '', __( 'La pagina di arrivo non ha testo: il contenuto può venire dal tema o da un blocco, ma conviene aprirla e controllare che il dato ci sia.', 'trasparenza-pa' ), $pagina );
		}

		return self::verificato( 'valido', '', '', $pagina );
	}

	/**
	 * La voce ha qualcosa di suo da mostrare: contenuti o un dato del plugin.
	 *
	 * Contano i contenuti pubblicati e non scaduti collocati nella voce, i dati
	 * su modulo, e i dati che il plugin mostra nella voce: responsabile,
	 * accesso civico con il registro (letto bene, anche senza richieste, e
	 * un'informazione), accessibilita. Il PIAO no: sulle voci che assorbe e
	 * un rimando, sulla sua voce una frase; se il piano e pubblicato contano i
	 * suoi contenuti. Il rinvio e il collegamento non contano: sono rimandi.
	 * Ogni lettura fallita rende l'errore, mai "niente".
	 *
	 * @param Alberatura $albero Albero in vigore.
	 * @param string     $voce   Voce.
	 * @return bool|WP_Error Errore se una lettura non e riuscita.
	 */
	public static function propri( Alberatura $albero, string $voce ) {
		$guasto    = new WP_Error( self::GUASTO, __( 'i contenuti della voce di arrivo non si sono potuti leggere dalla banca dati', 'trasparenza-pa' ) );
		$contenuti = ContenutiPubblici::visibili( $albero, array( $voce ) );
		$moduli    = DatiPubblici::visibili( $albero, array( $voce ) );

		if ( is_wp_error( $contenuti ) || is_wp_error( $moduli ) ) {
			return $guasto;
		}

		if ( array() !== $contenuti || array() !== $moduli ) {
			return true;
		}

		if ( $albero->collocazione( Responsabile::DATO ) === $voce ) {
			$responsabile = Responsabile::conservati();

			if ( is_wp_error( $responsabile ) ) {
				return $guasto;
			}

			if ( null !== $responsabile ) {
				return true;
			}
		}

		if ( $albero->collocazione( AccessoCivico::DATO ) === $voce ) {
			if ( is_wp_error( AccessoCivico::conservati() ) || is_wp_error( RegistroAccessi::conservato() ) ) {
				return $guasto;
			}

			return true;
		}

		if ( Accessibilita::voce( $albero ) === $voce ) {
			$accessibilita = Accessibilita::dati();

			if ( is_wp_error( $accessibilita ) ) {
				return $guasto;
			}

			if ( is_array( $accessibilita ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * I collegamenti conservati, letti dalla banca dati.
	 *
	 * @return array<string, array{indirizzo: string, arrivo: string, etichetta: string, data: string, cambiato: int, pagina: int}>|WP_Error
	 */
	public static function conservati() {
		$valore = Opzione::leggi( self::OPZIONE );

		if ( is_wp_error( $valore ) ) {
			return $valore;
		}

		return self::in_forma( $valore );
	}

	/**
	 * Gli altri domini dichiarati, letti dalla banca dati.
	 *
	 * @return array<int, string>|WP_Error
	 */
	public static function domini() {
		$valore = Opzione::leggi( self::OPZIONE_DOMINI );

		if ( is_wp_error( $valore ) ) {
			return $valore;
		}

		if ( ! is_array( $valore ) ) {
			return array();
		}

		return array_values( array_filter( $valore, array( self::class, 'dominio_valido' ) ) );
	}

	/**
	 * Controlla l'elenco dei domini inviato e lo restituisce com'e.
	 *
	 * @param mixed $inviati Domini inviati, uno per riga.
	 * @return array<int, string>|WP_Error
	 */
	public static function controlla_domini( $inviati ) {
		if ( ! is_string( $inviati ) ) {
			return self::errore( __( 'L\'elenco dei domini deve essere un testo, un dominio per riga.', 'trasparenza-pa' ) );
		}

		$righe = array_values( array_filter( array_map( 'trim', preg_split( '/\R/', $inviati ) ) ) );

		if ( count( $righe ) > self::DOMINI_MASSIMI ) {
			/* translators: %d: numero massimo. */
			return self::errore( sprintf( __( 'Al più %d domini.', 'trasparenza-pa' ), self::DOMINI_MASSIMI ) );
		}

		foreach ( $righe as $riga ) {
			if ( ! self::dominio_valido( $riga ) ) {
				/* translators: %s: riga inviata. */
				return self::errore( sprintf( __( '"%s" non è un dominio: si scrive solo il nome, in minuscolo, senza https:// e senza www., per esempio servizi.example.it.', 'trasparenza-pa' ), $riga ) );
			}

			if ( self::senza_www( self::host_sito() ) === $riga ) {
				return self::errore( __( 'Il dominio di questo sito vale già: non va scritto fra gli altri.', 'trasparenza-pa' ) );
			}
		}

		if ( count( array_unique( $righe ) ) !== count( $righe ) ) {
			return self::errore( __( 'Ogni dominio si scrive una volta sola.', 'trasparenza-pa' ) );
		}

		return $righe;
	}

	/**
	 * Un nome di dominio in minuscolo, con almeno un punto, senza www. davanti.
	 *
	 * @param mixed $dominio Valore.
	 * @return bool
	 */
	public static function dominio_valido( $dominio ): bool {
		return is_string( $dominio )
			&& strlen( $dominio ) <= 253
			&& ! str_starts_with( $dominio, 'www.' )
			&& 1 === preg_match( '/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}\z/', $dominio );
	}

	/**
	 * I domini che contano come il sito dell'ente, senza www.
	 *
	 * @param array<int, string> $domini Altri domini dichiarati.
	 * @return array<int, string>
	 */
	public static function domini_ammessi( array $domini ): array {
		return array_values( array_unique( array_merge( array( self::senza_www( self::host_sito() ) ), $domini ) ) );
	}

	/**
	 * Il collegamento da mostrare per una voce, con il suo esito.
	 *
	 * Nullo se la voce non ha un collegamento; esito "guasto" se una lettura
	 * non e riuscita.
	 *
	 * @param Alberatura $albero Albero in vigore.
	 * @param string     $voce   Voce.
	 * @return array{esito: string, motivo: string, avviso: string, collegamento: array<string, mixed>}|null
	 */
	public static function stato( Alberatura $albero, string $voce ): ?array {
		$conservati = self::conservati();
		$domini     = self::domini();

		if ( is_wp_error( $conservati ) || is_wp_error( $domini ) ) {
			return self::verificato( 'guasto', __( 'i collegamenti non si sono potuti leggere dalla banca dati', 'trasparenza-pa' ) ) + array( 'collegamento' => array() );
		}

		if ( ! isset( $conservati[ $voce ] ) ) {
			return null;
		}

		return self::stato_di( $albero, $voce, $conservati[ $voce ], $domini );
	}

	/**
	 * Lo stato di un collegamento conservato, con i domini gia letti.
	 *
	 * @param Alberatura           $albero     Albero in vigore.
	 * @param string               $voce       Voce.
	 * @param array<string, mixed> $conservato Collegamento conservato.
	 * @param array<int, string>   $domini     Altri domini dichiarati.
	 * @return array{esito: string, motivo: string, avviso: string, pagina: int, collegamento: array<string, mixed>}
	 */
	private static function stato_di( Alberatura $albero, string $voce, array $conservato, array $domini ): array {
		$controllo = self::controlla( $albero, $voce, $conservato, $domini );

		if ( is_wp_error( $controllo ) ) {
			return self::verificato( 'non_valido', $controllo->get_error_message() ) + array( 'collegamento' => $conservato );
		}

		return self::verifica( $albero, $voce, $controllo, $conservato['pagina'] ) + array( 'collegamento' => $conservato );
	}

	/**
	 * L'istante dell'ultimo cambio fra i collegamenti che si vedono in alcune voci, o nullo.
	 *
	 * Serve alla data di ultimo aggiornamento, che per una voce guarda tutte
	 * quelle sotto (T-72). Le opzioni si leggono una volta; si verificano solo
	 * le voci con un collegamento. Un collegamento non piu valido non conta;
	 * uno che non si e potuto controllare rende l'errore, perche la data non
	 * si sa.
	 *
	 * @param Alberatura         $albero Albero in vigore.
	 * @param array<int, string> $voci   Voci.
	 * @return int|null|WP_Error
	 */
	public static function aggiornato_in( Alberatura $albero, array $voci ) {
		$conservati = self::conservati();
		$domini     = self::domini();

		if ( is_wp_error( $conservati ) || is_wp_error( $domini ) ) {
			return new WP_Error( self::GUASTO, __( 'I collegamenti non si sono potuti leggere dalla banca dati.', 'trasparenza-pa' ) );
		}

		$ultimo = null;

		foreach ( $voci as $voce ) {
			if ( ! isset( $conservati[ $voce ] ) ) {
				continue;
			}

			$stato = self::stato_di( $albero, $voce, $conservati[ $voce ], $domini );

			if ( 'guasto' === $stato['esito'] ) {
				return new WP_Error( self::GUASTO, $stato['motivo'] );
			}

			$istante = self::aggiornato( $stato );

			if ( null !== $istante ) {
				$ultimo = null === $ultimo ? $istante : max( $ultimo, $istante );
			}
		}

		return $ultimo;
	}

	/**
	 * Le voci, fra quelle indicate, in cui un collegamento si vede sulla pagina.
	 *
	 * @param Alberatura         $albero Albero in vigore.
	 * @param array<int, string> $voci   Voci.
	 * @return array<int, string>|WP_Error Errore se anche un solo collegamento non si e potuto controllare.
	 */
	public static function visibili( Alberatura $albero, array $voci ) {
		$conservati = self::conservati();
		$domini     = self::domini();

		if ( is_wp_error( $conservati ) || is_wp_error( $domini ) ) {
			return new WP_Error( self::GUASTO, __( 'I collegamenti non si sono potuti leggere dalla banca dati.', 'trasparenza-pa' ) );
		}

		$visibili = array();

		foreach ( $voci as $voce ) {
			if ( ! isset( $conservati[ $voce ] ) ) {
				continue;
			}

			$stato = self::stato_di( $albero, $voce, $conservati[ $voce ], $domini );

			if ( 'guasto' === $stato['esito'] ) {
				return new WP_Error( self::GUASTO, $stato['motivo'] );
			}

			if ( 'valido' === $stato['esito'] ) {
				$visibili[] = $voce;
			}
		}

		return $visibili;
	}

	/**
	 * L'istante dell'ultimo cambio del collegamento valido di una voce, o nullo.
	 *
	 * @param array<string, mixed>|null $stato Esito di stato().
	 * @return int|null
	 */
	public static function aggiornato( ?array $stato ): ?int {
		if ( null === $stato || 'valido' !== $stato['esito'] ) {
			return null;
		}

		$cambiato = (int) ( $stato['collegamento']['cambiato'] ?? 0 );

		return $cambiato > 0 ? $cambiato : null;
	}

	/**
	 * Il riquadro pubblico del collegamento di una voce.
	 *
	 * Niente se la voce non ha un collegamento o se non vale piu; l'avviso dei
	 * contenuti non disponibili se una lettura non e riuscita, perche la voce
	 * non sembri vuota per colpa di un guasto.
	 *
	 * @param Alberatura                $albero Albero in vigore.
	 * @param string                    $voce   Voce.
	 * @param string                    $base   Indirizzo della pagina della sezione.
	 * @param array<string, mixed>|null $stato  Esito di stato().
	 * @param bool                      $altri  Vero se la voce ha anche contenuti propri o un rinvio.
	 * @return string
	 */
	public static function html( Alberatura $albero, string $voce, string $base, ?array $stato, bool $altri ): string {
		if ( null === $stato || 'non_valido' === $stato['esito'] ) {
			return '';
		}

		if ( 'guasto' === $stato['esito'] ) {
			return ContenutiPubblici::indisponibile();
		}

		$collegamento = $stato['collegamento'];
		$giorno       = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $collegamento['data'], wp_timezone() );

		if ( false === $giorno ) {
			return '';
		}

		$indirizzo = '' !== $collegamento['arrivo']
			? PaginaPubblica::indirizzo( $base, (string) $collegamento['arrivo'], $albero->radice() )
			: (string) $collegamento['indirizzo'];

		$frase = $altri
			? __( 'Altri dati di questa voce sono pubblicati in un\'altra parte del sito:', 'trasparenza-pa' )
			: __( 'I dati di questa voce sono pubblicati in un\'altra parte del sito:', 'trasparenza-pa' );

		$html  = '<div class="trasparenza-pa-collegamento">';
		$html .= '<p>' . esc_html( $frase ) . ' <a href="' . esc_url( $indirizzo ) . '">' . esc_html( (string) $collegamento['etichetta'] ) . '</a></p>';
		$html .= '<p>' . sprintf(
			/* translators: %s: giorno da cui il collegamento vale. */
			esc_html__( 'Collegamento presente in questa voce dal %s (art. 9, c. 1, del d.lgs. 33/2013).', 'trasparenza-pa' ),
			'<time datetime="' . esc_attr( (string) $collegamento['data'] ) . '">' . esc_html( (string) wp_date( (string) get_option( 'date_format' ), $giorno->getTimestamp() ) ) . '</time>'
		) . '</p>';

		return $html . '</div>';
	}

	/**
	 * Le sole righe che hanno la forma di un collegamento.
	 *
	 * @param mixed $valore Valore conservato.
	 * @return array<string, array{indirizzo: string, arrivo: string, etichetta: string, data: string, cambiato: int, pagina: int}>
	 */
	private static function in_forma( $valore ): array {
		if ( ! is_array( $valore ) ) {
			return array();
		}

		$collegamenti = array();

		foreach ( $valore as $voce => $collegamento ) {
			if ( ! is_string( $voce ) || ! is_array( $collegamento ) ) {
				continue;
			}

			$campi = array();

			foreach ( self::CAMPI as $campo ) {
				if ( ! isset( $collegamento[ $campo ] ) || ! is_string( $collegamento[ $campo ] ) ) {
					continue 2;
				}

				$campi[ $campo ] = $collegamento[ $campo ];
			}

			$campi['cambiato']     = is_int( $collegamento['cambiato'] ?? null ) ? $collegamento['cambiato'] : 0;
			$campi['pagina']       = is_int( $collegamento['pagina'] ?? null ) ? $collegamento['pagina'] : 0;
			$collegamenti[ $voce ] = $campi;
		}

		return $collegamenti;
	}

	/**
	 * Il dominio dell'indirizzo del sito, in minuscolo.
	 *
	 * @return string
	 */
	private static function host_sito(): string {
		return strtolower( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_HOST ) );
	}

	/**
	 * Un dominio senza www. davanti.
	 *
	 * @param string $host Dominio.
	 * @return string
	 */
	private static function senza_www( string $host ): string {
		return str_starts_with( $host, 'www.' ) ? substr( $host, 4 ) : $host;
	}

	/**
	 * Un esito di verifica.
	 *
	 * @param string $esito  Esito.
	 * @param string $motivo Motivo.
	 * @param string $avviso Avviso.
	 * @param int    $pagina Numero della pagina di questo WordPress riconosciuta, 0 se nessuna.
	 * @return array{esito: string, motivo: string, avviso: string, pagina: int}
	 */
	private static function verificato( string $esito, string $motivo = '', string $avviso = '', int $pagina = 0 ): array {
		return array(
			'esito'  => $esito,
			'motivo' => $motivo,
			'avviso' => $avviso,
			'pagina' => $pagina,
		);
	}

	/**
	 * Errore del controllo.
	 *
	 * @param string $messaggio Messaggio.
	 * @return WP_Error
	 */
	private static function errore( string $messaggio ): WP_Error {
		return new WP_Error( 'trasparenza_collegamento_dati', $messaggio );
	}
}
