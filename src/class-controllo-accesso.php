<?php
/**
 * Il controllo dell'accesso libero in HTTPS agli indirizzi della sezione.
 *
 * Righe di collaudo T-209..T-213. Scheda: `docs/implementazione/accesso-https.md`.
 * Fa partire anche il controllo del collegamento dalla pagina iniziale (T-233).
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa;

defined( 'ABSPATH' ) || exit;

/**
 * Il sito chiede a se stesso, come un visitatore anonimo, la mappa dei link e
 * ogni indirizzo che contiene, e dice in bacheca se qualcosa ferma chi legge.
 *
 * Password, controlli anti robot, rifiuti e collegamenti senza HTTPS si
 * decidono sul server, fuori da WordPress: il componente non li puo togliere,
 * li puo solo vedere e dire. Il controllo e un indizio e non una prova, perche
 * una richiesta del sito a se stesso non vede i blocchi messi solo verso
 * l'esterno. Pagine e file restano gli stessi che il controllo giri o no: se
 * si ferma, manca solo l'avviso.
 */
final class ControlloAccesso {

	/**
	 * Compito pianificato del controllo giornaliero.
	 */
	const EVENTO = 'trasparenza_pa_controllo_accesso';

	/**
	 * Opzione con l'esito dell'ultimo controllo.
	 */
	const OPZIONE = 'trasparenza_pa_esito_accesso';

	/**
	 * Azione del pulsante e del suo nonce.
	 */
	const AZIONE = 'trasparenza_pa_controlla_accesso';

	/**
	 * Tempo massimo di una richiesta, in secondi.
	 */
	const TEMPO_RICHIESTA = 5;

	/**
	 * Tempo massimo dell'intero controllo, in secondi: oltre, gli indirizzi restanti non si chiedono.
	 */
	const TEMPO_TOTALE = 60;

	/**
	 * Secondi tenuti da parte rispetto al tempo massimo di PHP, per salvare l'esito.
	 */
	const MARGINE = 10;

	/**
	 * Byte letti al massimo di ogni risposta: bastano codice e intestazioni.
	 */
	const BYTE_LETTI = 65536;

	/**
	 * Problemi conservati al massimo nell'esito.
	 */
	const PROBLEMI_CONSERVATI = 200;

	/**
	 * Motivi che non dicono un blocco ma un controllo non riuscito.
	 */
	const NON_CONTROLLATI = array( 'non_verificabile', 'tempo', 'fuori' );

	/**
	 * Orologio fissato dalle prove, in secondi.
	 *
	 * @var callable|null
	 */
	private static $orologio = null;

	/**
	 * Tempo massimo di PHP fissato dalle prove, in secondi; 0 senza limite.
	 *
	 * @var int|null
	 */
	private static $limite = null;

	/**
	 * Aggancia compito, pulsante e avvisi.
	 */
	public static function aggancia(): void {
		add_action( 'init', array( self::class, 'pianifica' ), 30 );
		add_action( self::EVENTO, array( self::class, 'da_evento' ) );
		add_action( 'admin_post_' . self::AZIONE, array( self::class, 'da_admin_post' ) );
		add_action( 'admin_notices', array( self::class, 'mostra_avvisi' ) );
	}

	/**
	 * Le prove fissano un orologio, o tornano a quello vero.
	 *
	 * @internal
	 * @param callable|null $orologio Restituisce i secondi.
	 */
	public static function fissa_orologio( ?callable $orologio ): void {
		self::$orologio = $orologio;
	}

	/**
	 * Le prove fissano il tempo massimo di PHP, o tornano a quello vero.
	 *
	 * @internal
	 * @param int|null $limite Secondi, 0 senza limite.
	 */
	public static function fissa_limite( ?int $limite ): void {
		self::$limite = $limite;
	}

	/**
	 * Il tempo che il controllo si puo prendere, in secondi.
	 *
	 * Prima prova ad allungare il tempo massimo di PHP, che molti server
	 * tengono a 30 secondi; poi legge quello in vigore, perche molti server
	 * non lo lasciano cambiare. Ne tiene da parte l'ultima richiesta e un
	 * margine, cosi gli indirizzi rimasti diventano "non controllati" e
	 * l'esito si salva invece di fermarsi a meta.
	 *
	 * @return float
	 */
	public static function tempo_disponibile(): float {
		$voluto = self::TEMPO_TOTALE + self::TEMPO_RICHIESTA + self::MARGINE;

		if ( null === self::$limite ) {
			$attuale = (int) ini_get( 'max_execution_time' );

			// Un limite gia assente o piu largo non si stringe.
			if ( $attuale > 0 && $attuale < $voluto && function_exists( 'set_time_limit' ) ) {
				set_time_limit( $voluto ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- il controllo deve poter finire e salvare l'esito.
			}
		}

		$limite = self::$limite ?? (int) ini_get( 'max_execution_time' );

		if ( $limite <= 0 ) {
			return (float) self::TEMPO_TOTALE;
		}

		return (float) max( 0, min( self::TEMPO_TOTALE, $limite - self::MARGINE - self::TEMPO_RICHIESTA ) );
	}

	/**
	 * Aggancio a `init`: il controllo giornaliero, se la sezione e nostra e non e gia pianificato.
	 */
	public static function pianifica(): void {
		if ( ! Avvio::registrata() || false !== wp_next_scheduled( self::EVENTO ) ) {
			return;
		}

		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::EVENTO );
	}

	/**
	 * Alla disattivazione del componente: il controllo giornaliero si toglie.
	 */
	public static function da_disattivazione(): void {
		wp_clear_scheduled_hook( self::EVENTO );
	}

	/**
	 * Il compito giornaliero: controlla e conserva l'esito.
	 */
	public static function da_evento(): void {
		if ( ! Avvio::registrata() ) {
			return;
		}

		// Il collegamento dalla pagina iniziale prima, e a se: non dipende dalla mappa ne dal tempo del controllo degli indirizzi.
		PaginaIniziale::conserva( PaginaIniziale::controlla() );
		self::conserva( self::controlla() );
	}

	/**
	 * Il pulsante "Controlla adesso".
	 */
	public static function da_admin_post(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- il nonce lo verifica premi(), prima di fare qualunque cosa.
		$esito = self::premi( wp_unslash( $_POST ) );

		if ( in_array( $esito['codice'], array( 'permesso', 'nonce' ), true ) ) {
			wp_die( esc_html( $esito['messaggio'] ), '', array( 'response' => 403 ) );
		}

		set_transient( SchermataMappaLink::ESITO . get_current_user_id(), $esito, MINUTE_IN_SECONDS );

		wp_safe_redirect( admin_url( 'admin.php?page=' . SchermataMappaLink::PAGINA ) );
		exit;
	}

	/**
	 * Il controllo chiesto dal pulsante: permesso e nonce prima di tutto.
	 *
	 * @param array<string, mixed> $richiesta Campi del modulo, gia senza barre inverse.
	 * @return array{codice: string, messaggio: string}
	 */
	public static function premi( array $richiesta ): array {
		if ( ! current_user_can( Permessi::AMMINISTRAZIONE ) ) {
			return array(
				'codice'    => 'permesso',
				'messaggio' => __( 'Non avete il permesso di controllare gli indirizzi della sezione.', 'trasparenza-pa' ),
			);
		}

		$nonce = $richiesta['_wpnonce'] ?? '';

		if ( ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, self::AZIONE ) ) {
			return array(
				'codice'    => 'nonce',
				'messaggio' => __( 'La richiesta è scaduta o non viene da questa schermata: niente controllato. Ricaricare la schermata e riprovare.', 'trasparenza-pa' ),
			);
		}

		if ( ! Avvio::registrata() ) {
			return array(
				'codice'    => 'sezione',
				'messaggio' => __( 'La sezione non è avviata: niente da controllare.', 'trasparenza-pa' ),
			);
		}

		$iniziale = PaginaIniziale::conserva( PaginaIniziale::controlla() );
		$esito    = self::controlla();

		if ( ! self::conserva( $esito ) || ! $iniziale ) {
			return array(
				'codice'    => 'scrittura',
				'messaggio' => __( 'Il controllo è stato fatto, ma il suo esito non si è potuto conservare nella banca dati: la schermata mostra ancora quello di prima.', 'trasparenza-pa' ),
			);
		}

		return array(
			'codice'    => 'salvato',
			'messaggio' => __( 'Controllo fatto: l\'esito è qui sotto.', 'trasparenza-pa' ),
		);
	}

	/**
	 * Avviso se l'indirizzo del sito non e in HTTPS, o nullo.
	 *
	 * @return string|null
	 */
	public static function avviso_http(): ?string {
		if ( self::sito_in_https() ) {
			return null;
		}

		return __( 'L\'indirizzo del sito comincia con http:// e non con https://: pagine, file e mappa dei link della sezione escono con quell\'indirizzo, senza collegamento sicuro, mentre la Guida dell\'Autorità chiede indirizzi HTTPS. Attivare il certificato sul server e poi scrivere l\'indirizzo con https:// in Impostazioni, Generali.', 'trasparenza-pa' );
	}

	/**
	 * Se l'indirizzo del sito impostato in WordPress e in HTTPS.
	 *
	 * Si legge l'opzione e non `home_url()`, che in una richiesta in HTTPS (per
	 * esempio la bacheca con il certificato solo per la bacheca) mette
	 * https anche se il sito pubblico esce in http.
	 *
	 * @return bool
	 */
	public static function sito_in_https(): bool {
		return 'https' === strtolower( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_SCHEME ) );
	}

	/**
	 * Controlla la mappa dei link e ogni indirizzo che contiene.
	 *
	 * @return array{quando: int, stato: string, controllati: int, motivo: string, problemi: array<int, array{indirizzo: string, motivo: string, dettaglio: string}>}
	 */
	public static function controlla(): array {
		$quando = time();
		$json   = AtMap::mappa_json();

		if ( is_wp_error( $json ) ) {
			return array(
				'quando'      => $quando,
				'stato'       => 'non_verificabile',
				'controllati' => 0,
				/* translators: %s: motivo per cui la mappa non esce. */
				'motivo'      => sprintf( __( 'la mappa dei link non esce: %s', 'trasparenza-pa' ), $json->get_error_message() ),
				'problemi'    => array(),
			);
		}

		$indirizzi = array( AtMap::indirizzo() );

		foreach ( (array) AtMap::indirizzi() as $indirizzo ) {
			$indirizzi[] = (string) $indirizzo;
		}

		return self::controlla_indirizzi( array_values( array_unique( $indirizzi ) ), $quando );
	}

	/**
	 * Controlla un elenco di indirizzi.
	 *
	 * @param array<int, string> $indirizzi Indirizzi da chiedere.
	 * @param int|null           $quando    Momento del controllo.
	 * @return array{quando: int, stato: string, controllati: int, motivo: string, problemi: array<int, array{indirizzo: string, motivo: string, dettaglio: string}>}
	 */
	public static function controlla_indirizzi( array $indirizzi, ?int $quando = null ): array {
		$inizio   = self::adesso();
		$tempo    = self::tempo_disponibile();
		$problemi = array();
		$risposte = 0;
		$chiesti  = 0;
		$casa     = strtolower( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_HOST ) );
		$https    = self::sito_in_https();

		foreach ( $indirizzi as $indirizzo ) {
			$parti = wp_parse_url( $indirizzo );

			if ( ! is_array( $parti ) || strtolower( (string) ( $parti['host'] ?? '' ) ) !== $casa || '' === $casa ) {
				$problemi[] = self::problema( $indirizzo, 'fuori' );
				continue;
			}

			// Con il sito in http gli indirizzi pubblici sono in http, anche se questa richiesta li scrive in https.
			if ( ! $https || 'https' !== strtolower( (string) ( $parti['scheme'] ?? '' ) ) ) {
				$problemi[] = self::problema( $indirizzo, 'http' );
				continue;
			}

			if ( self::adesso() - $inizio >= $tempo ) {
				$problemi[] = self::problema( $indirizzo, 'tempo' );
				continue;
			}

			++$chiesti;

			$risposta = wp_safe_remote_get(
				$indirizzo,
				array(
					'timeout'             => self::TEMPO_RICHIESTA,
					'redirection'         => 0,
					'reject_unsafe_urls'  => true,
					'limit_response_size' => self::BYTE_LETTI,
					'cookies'             => array(),
					'headers'             => array( 'Accept' => '*/*' ),
				)
			);

			if ( is_wp_error( $risposta ) ) {
				$problemi[] = self::problema( $indirizzo, 'non_verificabile', $risposta->get_error_message() );
				continue;
			}

			++$risposte;

			$problema = self::esamina( $indirizzo, $risposta );

			if ( null !== $problema ) {
				$problemi[] = $problema;
			}
		}

		$bloccanti = array_filter(
			$problemi,
			static function ( array $problema ): bool {
				return ! in_array( $problema['motivo'], self::NON_CONTROLLATI, true );
			}
		);

		if ( array() !== $bloccanti ) {
			$stato = 'problemi';
		} elseif ( $chiesti > 0 && 0 === $risposte ) {
			$stato = 'non_verificabile';
		} elseif ( array() !== $problemi ) {
			$stato = 'incompleto';
		} else {
			$stato = 'buono';
		}

		return array(
			'quando'      => $quando ?? time(),
			'stato'       => $stato,
			'controllati' => count( $indirizzi ),
			'motivo'      => 'non_verificabile' === $stato ? __( 'il sito non è riuscito a chiedere nessun indirizzo a se stesso. Succede quando il server non raggiunge il proprio nome: il controllo va fatto da un browser collegato a un\'altra rete.', 'trasparenza-pa' ) : '',
			'problemi'    => array_slice( $problemi, 0, self::PROBLEMI_CONSERVATI ),
		);
	}

	/**
	 * Il problema di una risposta, o nullo se la risposta va bene.
	 *
	 * @param string               $indirizzo Indirizzo chiesto.
	 * @param array<string, mixed> $risposta  Risposta.
	 * @return array{indirizzo: string, motivo: string, dettaglio: string}|null
	 */
	private static function esamina( string $indirizzo, array $risposta ): ?array {
		$codice = (int) wp_remote_retrieve_response_code( $risposta );

		if ( $codice >= 300 && $codice < 400 ) {
			return self::problema( $indirizzo, 'rinvio', $codice . ' ' . (string) self::campo_risposta( $risposta, 'location' ) );
		}

		if ( 401 === $codice ) {
			return self::problema( $indirizzo, 'password', '401' );
		}

		if ( in_array( $codice, array( 403, 429, 503 ), true ) ) {
			return self::problema( $indirizzo, 'rifiuto', (string) $codice );
		}

		if ( 200 !== $codice ) {
			return self::problema( $indirizzo, 'codice', (string) $codice );
		}

		$robots = (string) self::campo_risposta( $risposta, 'x-robots-tag' );

		if ( 1 === preg_match( '/(^|[\s,:;])(noindex|none)($|[\s,;])/i', $robots ) ) {
			return self::problema( $indirizzo, 'noindex', $robots );
		}

		return null;
	}

	/**
	 * Il valore di un campo della risposta, con le ripetizioni unite.
	 *
	 * @param array<string, mixed> $risposta Risposta.
	 * @param string               $nome     Nome del campo.
	 * @return string
	 */
	private static function campo_risposta( array $risposta, string $nome ): string {
		$valore = wp_remote_retrieve_header( $risposta, $nome );

		return is_array( $valore ) ? implode( ', ', array_map( 'strval', $valore ) ) : (string) $valore;
	}

	/**
	 * Un problema, nella forma conservata.
	 *
	 * @param string $indirizzo Indirizzo.
	 * @param string $motivo    Codice del motivo.
	 * @param string $dettaglio Dettaglio, senza testo della risposta.
	 * @return array{indirizzo: string, motivo: string, dettaglio: string}
	 */
	private static function problema( string $indirizzo, string $motivo, string $dettaglio = '' ): array {
		return array(
			'indirizzo' => $indirizzo,
			'motivo'    => $motivo,
			'dettaglio' => substr( trim( $dettaglio ), 0, 300 ),
		);
	}

	/**
	 * Conserva l'esito e dice se e stato scritto davvero.
	 *
	 * @param array<string, mixed> $esito Esito.
	 * @return bool
	 */
	public static function conserva( array $esito ): bool {
		update_option( self::OPZIONE, $esito, false );

		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( self::OPZIONE, 'options' );

		return Opzione::leggi( self::OPZIONE ) === $esito;
	}

	/**
	 * L'esito conservato; nullo solo se non c'e, errore se non si legge.
	 *
	 * Un guasto della banca dati non deve sembrare "nessun controllo": i
	 * problemi gia trovati sparirebbero dalla bacheca senza motivo.
	 *
	 * @return array<string, mixed>|null|\WP_Error
	 */
	public static function esito() {
		$esito = Opzione::leggi( self::OPZIONE );

		if ( null === $esito || is_wp_error( $esito ) ) {
			return $esito;
		}

		if ( is_array( $esito ) && is_int( $esito['quando'] ?? null ) && is_string( $esito['stato'] ?? null ) && is_array( $esito['problemi'] ?? null ) ) {
			return $esito;
		}

		return new \WP_Error( 'trasparenza_accesso_esito_guasto', __( 'L\'esito conservato è scritto male.', 'trasparenza-pa' ) );
	}

	/**
	 * La frase per un esito che non si legge.
	 *
	 * @return string
	 */
	public static function esito_illeggibile(): string {
		return __( 'L\'esito dell\'ultimo controllo degli indirizzi della sezione non si è potuto leggere dalla banca dati: eventuali blocchi già trovati non si vedono. Riprovare fra qualche minuto, o premere "Controlla adesso" nella schermata "Mappa dei link".', 'trasparenza-pa' );
	}

	/**
	 * Il motivo, in parole.
	 *
	 * @param array{indirizzo: string, motivo: string, dettaglio: string} $problema Problema.
	 * @return string
	 */
	public static function spiega( array $problema ): string {
		$dettaglio = (string) ( $problema['dettaglio'] ?? '' );

		switch ( $problema['motivo'] ?? '' ) {
			case 'http':
				return __( 'non è in HTTPS', 'trasparenza-pa' );
			case 'password':
				return __( 'chiede una password (codice 401): chi legge non può entrare', 'trasparenza-pa' );
			case 'rifiuto':
				/* translators: %s: codice della risposta. */
				return sprintf( __( 'rifiuta la richiesta (codice %s): spesso è un firewall o un controllo anti robot', 'trasparenza-pa' ), $dettaglio );
			case 'codice':
				/* translators: %s: codice della risposta. */
				return sprintf( __( 'risponde con il codice %s invece di 200', 'trasparenza-pa' ), $dettaglio );
			case 'rinvio':
				/* translators: %s: codice e destinazione del rinvio. */
				return sprintf( __( 'rinvia a un altro indirizzo invece di rispondere subito (%s)', 'trasparenza-pa' ), $dettaglio );
			case 'noindex':
				/* translators: %s: valore del campo. */
				return sprintf( __( 'porta il campo X-Robots-Tag che vieta l\'indicizzazione (%s), messo dal server', 'trasparenza-pa' ), $dettaglio );
			case 'tempo':
				return __( 'non controllato: il tempo del controllo è finito', 'trasparenza-pa' );
			case 'fuori':
				return __( 'non è un indirizzo di questo sito: non controllato', 'trasparenza-pa' );
			default:
				/* translators: %s: motivo riportato da WordPress. */
				return sprintf( __( 'il sito non è riuscito a chiederlo a se stesso (%s)', 'trasparenza-pa' ), $dettaglio );
		}
	}

	/**
	 * I problemi che fermano chi legge, nell'esito conservato.
	 *
	 * @param array<string, mixed> $esito Esito.
	 * @return array<int, array{indirizzo: string, motivo: string, dettaglio: string}>
	 */
	public static function bloccanti( array $esito ): array {
		return array_values(
			array_filter(
				(array) ( $esito['problemi'] ?? array() ),
				static function ( $problema ): bool {
					return is_array( $problema ) && ! in_array( $problema['motivo'] ?? '', self::NON_CONTROLLATI, true );
				}
			)
		);
	}

	/**
	 * La data e l'ora dell'esito, nel fuso del sito.
	 *
	 * @param array<string, mixed> $esito Esito.
	 * @return string
	 */
	public static function quando( array $esito ): string {
		return (string) wp_date( 'd/m/Y H:i', (int) $esito['quando'] );
	}

	/**
	 * Avvisi a chi amministra: sito senza HTTPS e problemi dell'ultimo controllo.
	 *
	 * Solo con la pagina della sezione scelta: prima non esce niente da leggere.
	 */
	public static function mostra_avvisi(): void {
		if ( ! current_user_can( 'activate_plugins' ) || ! Avvio::registrata() || null === VecchiIndirizzi::sezione() ) {
			return;
		}

		$http = self::avviso_http();

		if ( null !== $http ) {
			printf( '<div class="notice notice-warning trasparenza-accesso-http"><p>%s</p></div>', esc_html( $http ) );
		}

		$esito = self::esito();

		if ( null === $esito ) {
			return;
		}

		if ( is_wp_error( $esito ) ) {
			printf( '<div class="notice notice-warning trasparenza-accesso-illeggibile"><p>%s</p></div>', esc_html( self::esito_illeggibile() ) );

			return;
		}

		$bloccanti = self::bloccanti( $esito );

		if ( array() === $bloccanti ) {
			return;
		}

		printf(
			'<div class="notice notice-warning trasparenza-accesso-problemi"><p>%s <a href="%s">%s</a></p></div>',
			esc_html(
				sprintf(
					/* translators: 1: data e ora del controllo, 2: numero di indirizzi, 3: primo indirizzo, 4: motivo. */
					_n( 'Il controllo degli indirizzi della sezione del %1$s ha trovato %2$d indirizzo che chi legge non raggiunge liberamente: %3$s %4$s.', 'Il controllo degli indirizzi della sezione del %1$s ha trovato %2$d indirizzi che chi legge non raggiunge liberamente, per esempio %3$s: %4$s.', count( $bloccanti ), 'trasparenza-pa' ),
					self::quando( $esito ),
					count( $bloccanti ),
					$bloccanti[0]['indirizzo'],
					self::spiega( $bloccanti[0] )
				)
			),
			esc_url( admin_url( 'admin.php?page=' . SchermataMappaLink::PAGINA ) ),
			esc_html__( 'Vedere tutti gli indirizzi.', 'trasparenza-pa' )
		);
	}

	/**
	 * La parte della schermata "Mappa dei link": esito e pulsante.
	 *
	 * @return string
	 */
	public static function riquadro(): string {
		$html  = '<h2>' . esc_html__( 'Accesso libero agli indirizzi', 'trasparenza-pa' ) . '</h2>';
		$html .= '<p>' . esc_html__( 'Una volta al giorno, e quando si preme il pulsante, il sito chiede a se stesso, come un visitatore anonimo, la mappa dei link e ogni indirizzo che contiene. Guarda che sia in HTTPS, che risponda subito, senza password, rifiuti o divieti di indicizzazione. È un indizio e non una prova: i blocchi che il fornitore mette solo verso l\'esterno da qui non si vedono, quindi conviene aprire ogni tanto la mappa da un browser collegato a un\'altra rete.', 'trasparenza-pa' ) . '</p>';

		$http = self::avviso_http();

		if ( null !== $http ) {
			$html .= '<p class="trasparenza-accesso-http">' . esc_html( $http ) . '</p>';
		}

		$esito = self::esito();

		if ( null === $esito ) {
			$html .= '<p class="trasparenza-accesso-esito">' . esc_html__( 'Nessun controllo fatto finora.', 'trasparenza-pa' ) . '</p>';
		} elseif ( is_wp_error( $esito ) ) {
			$html .= '<p class="trasparenza-accesso-esito trasparenza-accesso-illeggibile">' . esc_html( self::esito_illeggibile() ) . '</p>';
		} else {
			$html .= '<p class="trasparenza-accesso-esito">' . esc_html( self::frase( $esito ) ) . '</p>';

			if ( array() !== $esito['problemi'] ) {
				$html .= '<ul class="trasparenza-accesso-problemi">';

				foreach ( $esito['problemi'] as $problema ) {
					$html .= '<li><code>' . esc_html( (string) $problema['indirizzo'] ) . '</code>: ' . esc_html( self::spiega( $problema ) ) . '</li>';
				}

				$html .= '</ul>';
			}

			if ( time() - (int) $esito['quando'] > 2 * DAY_IN_SECONDS ) {
				$html .= '<p class="trasparenza-accesso-fermo">' . esc_html__( 'L\'ultimo controllo ha più di due giorni: il controllo giornaliero potrebbe essere fermo. Pagine e file non cambiano, manca solo l\'avviso.', 'trasparenza-pa' ) . '</p>';
			}
		}

		$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		$html .= '<input type="hidden" name="action" value="' . esc_attr( self::AZIONE ) . '">';
		$html .= wp_nonce_field( self::AZIONE, '_wpnonce', true, false );
		$html .= get_submit_button( __( 'Controlla adesso', 'trasparenza-pa' ), 'secondary' );
		$html .= '</form>';

		return $html;
	}

	/**
	 * La frase dell'esito.
	 *
	 * @param array<string, mixed> $esito Esito.
	 * @return string
	 */
	private static function frase( array $esito ): string {
		$quando = self::quando( $esito );

		switch ( $esito['stato'] ) {
			case 'buono':
				/* translators: 1: data e ora, 2: numero di indirizzi. */
				return sprintf( __( 'Ultimo controllo il %1$s: tutti i %2$d indirizzi rispondono liberamente in HTTPS.', 'trasparenza-pa' ), $quando, (int) $esito['controllati'] );
			case 'problemi':
				/* translators: 1: data e ora, 2: numero di indirizzi controllati. */
				return sprintf( __( 'Ultimo controllo il %1$s, su %2$d indirizzi: questi non si raggiungono liberamente.', 'trasparenza-pa' ), $quando, (int) $esito['controllati'] );
			case 'incompleto':
				/* translators: 1: data e ora, 2: numero di indirizzi. */
				return sprintf( __( 'Ultimo controllo il %1$s, su %2$d indirizzi: nessun blocco trovato, ma alcuni non si sono potuti controllare.', 'trasparenza-pa' ), $quando, (int) $esito['controllati'] );
			default:
				/* translators: 1: data e ora, 2: motivo. */
				return sprintf( __( 'Ultimo controllo il %1$s: non verificabile, %2$s', 'trasparenza-pa' ), $quando, (string) ( $esito['motivo'] ?? '' ) );
		}
	}

	/**
	 * I secondi, dall'orologio vero o da quello delle prove.
	 *
	 * @return float
	 */
	private static function adesso(): float {
		return null === self::$orologio ? microtime( true ) : (float) call_user_func( self::$orologio );
	}
}
