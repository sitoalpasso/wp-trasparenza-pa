<?php
/**
 * La schermata del rapporto di importazione dalle pagine del sito.
 *
 * Righe di collaudo T-121, T-124 e T-126.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa;

defined( 'ABSPATH' ) || exit;

/**
 * Chiede la pagina d'ingresso della sezione vecchia e mostra il rapporto.
 *
 * Il rapporto non scrive niente, quindi il modulo va per GET; il nonce serve
 * comunque, perche il rapporto legge testi e file che chi apre un indirizzo
 * preparato da altri non ha chiesto di leggere.
 */
final class SchermataImportazione {

	/**
	 * Identificativo della schermata.
	 */
	const PAGINA = 'trasparenza-pa-importazione';

	/**
	 * Azione del nonce.
	 */
	const AZIONE = 'trasparenza_pa_importazione';

	/**
	 * Nome del campo con la pagina d'ingresso.
	 */
	const CAMPO_RADICE = 'radice';

	/**
	 * Nome del campo con gli altri indirizzi dello stesso sito.
	 */
	const CAMPO_DOMINI = 'altri_domini';

	/**
	 * Azione del modulo che porta le pagine in bozza, e del suo nonce.
	 */
	const AZIONE_BOZZE = 'trasparenza_pa_importazione_bozze';

	/**
	 * Nome del campo con la voce scelta per ogni pagina.
	 */
	const CAMPO_VOCI = 'voce';

	/**
	 * Azione del modulo che copia i file nelle bozze, e del suo nonce.
	 */
	const AZIONE_FILE = 'trasparenza_pa_importazione_file';

	/**
	 * Nome del campo con i file scelti per ogni pagina.
	 */
	const CAMPO_COPIA = 'copia';

	/**
	 * Nome del campo con i file oltre il termine ordinario, o senza data, confermati.
	 */
	const CAMPO_VERIFICATA = 'copia_verificata';

	/**
	 * Azione del modulo dei vecchi indirizzi, e del suo nonce.
	 */
	const AZIONE_INDIRIZZI = 'trasparenza_pa_importazione_indirizzi';

	/**
	 * Nome del campo con la pagina della sezione.
	 */
	const CAMPO_SEZIONE = 'sezione';

	/**
	 * Nome del campo con le pagine di cui registrare l'indirizzo.
	 */
	const CAMPO_REGISTRA = 'registra';

	/**
	 * Nome del campo con i contenuti da cui togliere l'indirizzo.
	 */
	const CAMPO_TOGLI_INDIRIZZO = 'togli_indirizzo';

	/**
	 * Prefisso del dato temporaneo che porta l'esito alla schermata.
	 */
	const ESITO = 'trasparenza_pa_esito_importazione_';

	/**
	 * Aggancia la schermata a WordPress.
	 */
	public static function aggancia(): void {
		// Dopo il registro degli accessi.
		add_action( 'admin_menu', array( self::class, 'da_admin_menu' ), 15 );
		add_action( 'admin_post_' . self::AZIONE_BOZZE, array( self::class, 'da_admin_post' ) );
		add_action( 'admin_post_' . self::AZIONE_FILE, array( self::class, 'da_admin_post' ) );
		add_action( 'admin_post_' . self::AZIONE_INDIRIZZI, array( self::class, 'da_admin_post' ) );
	}

	/**
	 * Chi puo portare le pagine in bozza: il permesso della sezione e quello di creare contenuti.
	 *
	 * @return bool
	 */
	public static function puo_portare(): bool {
		$tipo = get_post_type_object( TIPO_CONTENUTO );

		return current_user_can( Permessi::AMMINISTRAZIONE ) && null !== $tipo && current_user_can( $tipo->cap->create_posts );
	}

	/**
	 * Risposta al modulo che porta le pagine in bozza.
	 */
	public static function da_admin_post(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- il nonce lo verifica salva(), prima di leggere qualunque altro campo.
		$richiesta = wp_unslash( $_POST );
		$richiesta = is_array( $richiesta ) ? $richiesta : array();
		$azione    = $richiesta['action'] ?? '';
		$esito     = self::AZIONE_FILE === $azione ? self::salva_file( $richiesta ) : ( self::AZIONE_INDIRIZZI === $azione ? self::salva_indirizzi( $richiesta ) : self::salva( $richiesta ) );

		if ( in_array( $esito['codice'], array( 'permesso', 'nonce' ), true ) ) {
			wp_die( esc_html( $esito['messaggio'] ), '', array( 'response' => 403 ) );
		}

		self::conserva_esito( $esito );

		wp_safe_redirect( self::ritorno( $richiesta ) );
		exit;
	}

	/**
	 * Dove si torna dopo un modulo: il rapporto della stessa pagina d'ingresso, con gli stessi altri indirizzi.
	 *
	 * @param array<string, mixed> $richiesta Campi del modulo, gia senza barre inverse.
	 * @return string
	 */
	public static function ritorno( array $richiesta ): string {
		$radice = $richiesta[ self::CAMPO_RADICE ] ?? '';
		$indice = admin_url( 'admin.php?page=' . self::PAGINA );

		if ( ! is_string( $radice ) || 1 !== preg_match( '/\A[1-9][0-9]{0,18}\z/', $radice ) ) {
			return $indice;
		}

		$domini = self::domini( $richiesta );

		return add_query_arg(
			array_filter(
				array(
					self::CAMPO_RADICE => $radice,
					self::CAMPO_DOMINI => is_wp_error( $domini ) ? '' : implode( ' ', $domini ),
					'_wpnonce'         => wp_create_nonce( self::AZIONE ),
				)
			),
			$indice
		);
	}

	/**
	 * Porta in bozza le pagine scelte.
	 *
	 * @param array<string, mixed> $richiesta Campi del modulo, gia senza barre inverse.
	 * @return array{codice: string, messaggio: string, righe: array<int, array<string, mixed>>}
	 */
	public static function salva( array $richiesta ): array {
		if ( ! self::puo_portare() ) {
			return self::esito( 'permesso', __( 'Non avete il permesso di portare pagine nella sezione: servono il permesso della sezione e quello di creare contenuti.', 'trasparenza-pa' ) );
		}

		$nonce = $richiesta['_wpnonce'] ?? '';

		if ( ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, self::AZIONE_BOZZE ) ) {
			return self::esito( 'nonce', __( 'La richiesta è scaduta o non viene da questa schermata: niente portato. Ricaricare la schermata e riprovare.', 'trasparenza-pa' ) );
		}

		$radice = $richiesta[ self::CAMPO_RADICE ] ?? null;

		if ( ! is_string( $radice ) || 1 !== preg_match( '/\A[1-9][0-9]{0,18}\z/', $radice ) ) {
			return self::esito( 'radice', __( 'Niente portato: la pagina d\'ingresso indicata non è una pagina pubblicata senza password.', 'trasparenza-pa' ) );
		}

		$domini = self::domini( $richiesta );

		if ( is_wp_error( $domini ) ) {
			return self::esito( 'domini', __( 'Niente portato.', 'trasparenza-pa' ) . ' ' . $domini->get_error_message() );
		}

		$scelte = $richiesta[ self::CAMPO_VOCI ] ?? null;

		if ( ! is_array( $scelte ) ) {
			return self::esito( 'dati', __( 'Niente portato: la richiesta non conteneva le voci scelte.', 'trasparenza-pa' ) );
		}

		$albero = PaginaPubblica::albero();

		if ( null === $albero ) {
			return self::esito( 'albero', __( 'Niente portato: l\'albero della sezione non è caricato.', 'trasparenza-pa' ) );
		}

		$righe = ImportazionePagine::porta( (int) $radice, $scelte, $albero, RegistroAccessi::oggi(), $domini );

		if ( is_wp_error( $righe ) ) {
			$codici = array(
				'trasparenza_importazione_radice'   => 'radice',
				'trasparenza_importazione_occupato' => 'occupato',
			);

			return self::esito( $codici[ $righe->get_error_code() ] ?? 'lettura', __( 'Niente portato.', 'trasparenza-pa' ) . ' ' . $righe->get_error_message() );
		}

		$portate = count( array_filter( $righe, static fn( $riga ) => 'portata' === $riga['esito'] ) );

		/* translators: %d: numero di pagine. */
		return self::esito( 'portato', sprintf( __( 'Pagine portate in bozza: %d.', 'trasparenza-pa' ), $portate ), $righe );
	}

	/**
	 * Copia nelle bozze i file scelti.
	 *
	 * @param array<string, mixed> $richiesta Campi del modulo, gia senza barre inverse.
	 * @return array{codice: string, messaggio: string, righe: array<int, array<string, mixed>>}
	 */
	public static function salva_file( array $richiesta ): array {
		if ( ! self::puo_portare() ) {
			return self::esito( 'permesso', __( 'Non avete il permesso di portare file nella sezione: servono il permesso della sezione e quello di creare contenuti.', 'trasparenza-pa' ) );
		}

		$nonce = $richiesta['_wpnonce'] ?? '';

		if ( ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, self::AZIONE_FILE ) ) {
			return self::esito( 'nonce', __( 'La richiesta è scaduta o non viene da questa schermata: niente copiato. Ricaricare la schermata e riprovare.', 'trasparenza-pa' ) );
		}

		$radice = $richiesta[ self::CAMPO_RADICE ] ?? null;

		if ( ! is_string( $radice ) || 1 !== preg_match( '/\A[1-9][0-9]{0,18}\z/', $radice ) ) {
			return self::esito( 'radice', __( 'Niente copiato: la pagina d\'ingresso indicata non è una pagina pubblicata senza password.', 'trasparenza-pa' ) );
		}

		$domini = self::domini( $richiesta );

		if ( is_wp_error( $domini ) ) {
			return self::esito( 'domini', __( 'Niente copiato.', 'trasparenza-pa' ) . ' ' . $domini->get_error_message() );
		}

		$normali    = $richiesta[ self::CAMPO_COPIA ] ?? array();
		$confermati = $richiesta[ self::CAMPO_VERIFICATA ] ?? array();

		if ( ! is_array( $normali ) || ! is_array( $confermati ) ) {
			return self::esito( 'dati', __( 'Niente copiato: la richiesta non conteneva i file scelti.', 'trasparenza-pa' ) );
		}

		$albero = PaginaPubblica::albero();

		if ( null === $albero ) {
			return self::esito( 'albero', __( 'Niente copiato: l\'albero della sezione non è caricato.', 'trasparenza-pa' ) );
		}

		$righe = ImportazionePagine::copia( (int) $radice, $normali, $confermati, $albero, RegistroAccessi::oggi(), $domini );

		if ( is_wp_error( $righe ) ) {
			$codici = array(
				'trasparenza_importazione_radice'   => 'radice',
				'trasparenza_importazione_occupato' => 'occupato',
				'trasparenza_importazione_protetta' => 'protetta',
			);

			return self::esito( $codici[ $righe->get_error_code() ] ?? 'lettura', __( 'Niente copiato.', 'trasparenza-pa' ) . ' ' . $righe->get_error_message() );
		}

		$copiati = count( array_filter( $righe, static fn( $riga ) => 'copiato' === $riga['esito'] ) );

		/* translators: %d: numero di file. */
		return self::esito( 'copiato', sprintf( __( 'File copiati: %d.', 'trasparenza-pa' ), $copiati ), $righe );
	}

	/**
	 * Registra i vecchi indirizzi scelti e toglie quelli chiesti.
	 *
	 * @param array<string, mixed> $richiesta Campi del modulo, gia senza barre inverse.
	 * @return array{codice: string, messaggio: string, righe: array<int, array<string, mixed>>}
	 */
	public static function salva_indirizzi( array $richiesta ): array {
		if ( ! self::puo_portare() ) {
			return self::esito( 'permesso', __( 'Non avete il permesso di registrare indirizzi della sezione: servono il permesso della sezione e quello di creare contenuti.', 'trasparenza-pa' ) );
		}

		$nonce = $richiesta['_wpnonce'] ?? '';

		if ( ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, self::AZIONE_INDIRIZZI ) ) {
			return self::esito( 'nonce', __( 'La richiesta è scaduta o non viene da questa schermata: niente registrato. Ricaricare la schermata e riprovare.', 'trasparenza-pa' ) );
		}

		/* La pagina d'ingresso serve solo per registrare: dalla schermata iniziale non c'e. */
		$radice = $richiesta[ self::CAMPO_RADICE ] ?? '0';

		if ( ! is_string( $radice ) || 1 !== preg_match( '/\A(0|[1-9][0-9]{0,18})\z/', $radice ) ) {
			return self::esito( 'radice', __( 'Niente registrato: la pagina d\'ingresso indicata non è una pagina pubblicata senza password.', 'trasparenza-pa' ) );
		}

		$domini = self::domini( $richiesta );

		if ( is_wp_error( $domini ) ) {
			return self::esito( 'domini', __( 'Niente registrato.', 'trasparenza-pa' ) . ' ' . $domini->get_error_message() );
		}

		$registra = $richiesta[ self::CAMPO_REGISTRA ] ?? array();
		$togli    = $richiesta[ self::CAMPO_TOGLI_INDIRIZZO ] ?? array();

		if ( ! is_array( $registra ) || ! is_array( $togli ) ) {
			return self::esito( 'dati', __( 'Niente registrato: la richiesta non conteneva le pagine scelte.', 'trasparenza-pa' ) );
		}

		$sezione = $richiesta[ self::CAMPO_SEZIONE ] ?? null;

		if ( ! is_string( $sezione ) || 1 !== preg_match( '/\A[1-9][0-9]{0,18}\z/', $sezione ) || ! VecchiIndirizzi::sezione_valida( (int) $sezione ) ) {
			return self::esito( 'sezione', __( 'Niente registrato: la pagina della sezione scelta non è una pagina pubblicata che contiene il codice breve della sezione.', 'trasparenza-pa' ) );
		}

		$albero = PaginaPubblica::albero();

		if ( null === $albero ) {
			return self::esito( 'albero', __( 'Niente registrato: l\'albero della sezione non è caricato.', 'trasparenza-pa' ) );
		}

		$righe = VecchiIndirizzi::registra( (int) $radice, (int) $sezione, $registra, $togli, $albero, RegistroAccessi::oggi(), $domini );

		if ( is_wp_error( $righe ) ) {
			$codici = array(
				'trasparenza_importazione_radice'   => 'radice',
				'trasparenza_importazione_occupato' => 'occupato',
			);

			return self::esito( $codici[ $righe->get_error_code() ] ?? 'lettura', __( 'Niente registrato.', 'trasparenza-pa' ) . ' ' . $righe->get_error_message() );
		}

		$registrati = count( array_filter( $righe, static fn( $riga ) => 'registrato' === $riga['esito'] ) );
		$tolti      = count( array_filter( $righe, static fn( $riga ) => 'tolto' === $riga['esito'] ) );

		/* translators: 1: indirizzi registrati, 2: indirizzi tolti. */
		return self::esito( 'registrato', sprintf( __( 'Indirizzi registrati: %1$d; tolti: %2$d.', 'trasparenza-pa' ), $registrati, $tolti ), $righe );
	}

	/**
	 * Gli altri indirizzi dello stesso sito chiesti; assenti valgono nessuno.
	 *
	 * @param array<string, mixed> $richiesta Campi, gia senza barre inverse.
	 * @return array<int, string>|WP_Error
	 */
	private static function domini( array $richiesta ) {
		$valore = $richiesta[ self::CAMPO_DOMINI ] ?? '';

		return is_string( $valore ) ? ImportazionePagine::domini( $valore ) : ImportazionePagine::domini( '-' );
	}

	/**
	 * Il campo nascosto che porta gli altri indirizzi dello stesso sito da un modulo all'altro.
	 *
	 * @param array<string, mixed> $rapporto Rapporto.
	 * @return string
	 */
	private static function campo_domini( array $rapporto ): string {
		return '<input type="hidden" name="' . esc_attr( self::CAMPO_DOMINI ) . '" value="' . esc_attr( implode( ' ', $rapporto['domini'] ?? array() ) ) . '">';
	}

	/**
	 * Un esito.
	 *
	 * @param string                           $codice    Codice.
	 * @param string                           $messaggio Messaggio.
	 * @param array<int, array<string, mixed>> $righe     Righe.
	 * @return array{codice: string, messaggio: string, righe: array<int, array<string, mixed>>}
	 */
	private static function esito( string $codice, string $messaggio, array $righe = array() ): array {
		return array(
			'codice'    => $codice,
			'messaggio' => $messaggio,
			'righe'     => $righe,
		);
	}

	/**
	 * Conserva l'esito per la schermata, un minuto, per chi ha mandato il modulo.
	 *
	 * @param array<string, mixed> $esito Esito.
	 */
	public static function conserva_esito( array $esito ): void {
		set_transient( self::ESITO . get_current_user_id(), $esito, MINUTE_IN_SECONDS );
	}

	/**
	 * L'esito conservato, una volta.
	 *
	 * @return string
	 */
	private static function esito_mostrato(): string {
		$chiave = self::ESITO . get_current_user_id();
		$esito  = get_transient( $chiave );

		if ( ! is_array( $esito ) || ! isset( $esito['codice'], $esito['messaggio'] ) ) {
			return '';
		}

		delete_transient( $chiave );

		$html = '<div class="notice ' . ( in_array( $esito['codice'], array( 'portato', 'copiato', 'registrato' ), true ) ? 'notice-success' : 'notice-error' ) . '"><p>' . esc_html( (string) $esito['messaggio'] ) . '</p>';

		if ( isset( $esito['righe'] ) && is_array( $esito['righe'] ) && array() !== $esito['righe'] ) {
			$nomi  = array(
				'portata'        => __( 'portata in bozza', 'trasparenza-pa' ),
				'gia_portata'    => __( 'già portata', 'trasparenza-pa' ),
				'scartata'       => __( 'scartata', 'trasparenza-pa' ),
				'errore'         => array(
					'copiato'    => __( 'non copiato', 'trasparenza-pa' ),
					'registrato' => __( 'non registrato o non tolto', 'trasparenza-pa' ),
				)[ $esito['codice'] ] ?? __( 'non portata', 'trasparenza-pa' ),
				'registrato'     => __( 'indirizzo registrato', 'trasparenza-pa' ),
				'gia_registrato' => __( 'indirizzo già registrato', 'trasparenza-pa' ),
				'tolto'          => __( 'indirizzo tolto', 'trasparenza-pa' ),
				'copiato'        => __( 'copiato', 'trasparenza-pa' ),
				'gia_copiato'    => __( 'già copiato', 'trasparenza-pa' ),
				'scartato'       => __( 'scartato', 'trasparenza-pa' ),
			);
			$html .= '<ul>';

			foreach ( $esito['righe'] as $riga ) {
				$titolo = '' === (string) $riga['titolo'] ? sprintf( '#%d', (int) $riga['pagina'] ) : (string) $riga['titolo'];
				$titolo = isset( $riga['percorso'] ) ? $titolo . ', ' . (string) $riga['percorso'] : $titolo;
				$titolo = isset( $riga['indirizzo'] ) && '' !== $riga['indirizzo'] ? $titolo . ', /' . (string) $riga['indirizzo'] : $titolo;
				$html  .= '<li>' . esc_html( $titolo . ': ' . ( $nomi[ $riga['esito'] ] ?? '' ) . ( '' === (string) $riga['motivo'] ? '' : '. ' . $riga['motivo'] ) ) . '</li>';
			}

			$html .= '</ul>';
		}

		return $html . '</div>';
	}

	/**
	 * Sottovoce di menu, solo se la sezione e nostra.
	 */
	public static function da_admin_menu(): void {
		if ( ! Avvio::registrata() ) {
			return;
		}

		add_submenu_page(
			SchermataStati::PAGINA,
			__( 'Importazione dalle pagine', 'trasparenza-pa' ),
			__( 'Importazione dalle pagine', 'trasparenza-pa' ),
			Permessi::AMMINISTRAZIONE,
			self::PAGINA,
			array( self::class, 'mostra' )
		);
	}

	/**
	 * Stampa la schermata.
	 */
	public static function mostra(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- il nonce lo verifica html(), prima di leggere qualunque pagina.
		$richiesta = wp_unslash( $_GET );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- html() fa escaping di ogni valore.
		echo self::html( is_array( $richiesta ) ? $richiesta : array() );
	}

	/**
	 * La schermata, per la richiesta data.
	 *
	 * @param array<string, mixed> $richiesta Parametri della richiesta, gia senza barre inverse.
	 * @return string
	 */
	public static function html( array $richiesta ): string {
		$html = '<div class="wrap"><h1>' . esc_html__( 'Importazione dalle pagine', 'trasparenza-pa' ) . '</h1>';

		if ( ! current_user_can( Permessi::AMMINISTRAZIONE ) ) {
			return $html . self::avviso( __( 'Non avete il permesso di amministrare la sezione.', 'trasparenza-pa' ) ) . '</div>';
		}

		$html .= self::esito_mostrato();

		if ( ! array_key_exists( self::CAMPO_RADICE, $richiesta ) ) {
			return $html . self::spiegazione() . self::modulo( 0 ) . self::senza_rapporto( 0 ) . '</div>';
		}

		$nonce = $richiesta['_wpnonce'] ?? '';

		if ( ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, self::AZIONE ) ) {
			return $html . self::avviso( __( 'La richiesta è scaduta o non viene da questa schermata: nessuna pagina letta.', 'trasparenza-pa' ) )
				. '<p><a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGINA ) ) . '">' . esc_html__( 'Ricominciare', 'trasparenza-pa' ) . '</a></p></div>';
		}

		$valore = $richiesta[ self::CAMPO_RADICE ];

		if ( ! is_string( $valore ) || 1 !== preg_match( '/\A[1-9][0-9]{0,18}\z/', $valore ) ) {
			return $html . self::avviso( __( 'La pagina d\'ingresso indicata non è una pagina pubblicata.', 'trasparenza-pa' ) ) . self::modulo( 0 ) . '</div>';
		}

		$domini = self::domini( $richiesta );

		if ( is_wp_error( $domini ) ) {
			return $html . self::avviso( $domini->get_error_message() ) . self::modulo( (int) $valore ) . '</div>';
		}

		$albero = PaginaPubblica::albero();

		if ( null === $albero ) {
			return $html . self::avviso( __( 'Il rapporto non si può fare: l\'albero della sezione non è caricato.', 'trasparenza-pa' ) ) . '</div>';
		}

		$radice   = (int) $valore;
		$oggi     = RegistroAccessi::oggi();
		$rapporto = ImportazionePagine::rapporto( $radice, $albero, $oggi, $domini );

		if ( is_wp_error( $rapporto ) ) {
			$modulo = 'trasparenza_importazione_radice' === $rapporto->get_error_code() ? self::modulo( 0, $domini ) . self::senza_rapporto( $radice ) : '';

			return $html . self::avviso( $rapporto->get_error_message() ) . $modulo . '</div>';
		}

		$bozze = self::puo_portare() ? self::modulo_bozze( $rapporto, $albero ) . self::modulo_file( $rapporto ) . self::modulo_indirizzi( $rapporto, $albero ) : '';

		return $html . self::modulo( $radice, $domini ) . self::rapporto( $rapporto, $albero, $oggi ) . $bozze . '</div>';
	}

	/**
	 * Il modulo "pagina vecchia, voce nuova".
	 *
	 * @param array<string, mixed> $rapporto Rapporto.
	 * @param Alberatura           $albero   Albero.
	 * @return string
	 */
	private static function modulo_bozze( array $rapporto, Alberatura $albero ): string {
		$voci = array();

		foreach ( SchedaContenuto::voci_ammesse( $albero ) as $voce ) {
			$voci[ $voce ] = implode( ' / ', self::percorso( $voce, $albero ) );
		}

		$html  = '<h2>' . esc_html__( 'Pagina vecchia, voce nuova', 'trasparenza-pa' ) . '</h2>';
		$html .= '<p>' . esc_html__( 'Per ogni pagina scelta nasce un contenuto in bozza nella voce indicata, con il titolo della pagina e senza testo. Nessun contenuto viene pubblicato: la data da cui decorre l\'obbligo la scrive un addetto. Una pagina si porta una volta sola.', 'trasparenza-pa' ) . '</p>';
		$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. '<input type="hidden" name="action" value="' . esc_attr( self::AZIONE_BOZZE ) . '">'
			. '<input type="hidden" name="' . esc_attr( self::CAMPO_RADICE ) . '" value="' . esc_attr( (string) $rapporto['radice'] ) . '">'
			. self::campo_domini( $rapporto )
			. wp_nonce_field( self::AZIONE_BOZZE, '_wpnonce', false, false );
		$html .= '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Pagina', 'trasparenza-pa' ) . '</th><th scope="col">' . esc_html__( 'Voce nuova', 'trasparenza-pa' ) . '</th></tr></thead><tbody>';

		foreach ( $rapporto['pagine'] as $pagina ) {
			$html .= '<tr><td>' . self::rientro( (int) $pagina['profondita'] ) . esc_html( $pagina['titolo'] ) . '</td><td>';

			if ( null !== $pagina['portata'] ) {
				$collegamento = get_edit_post_link( (int) $pagina['portata'], 'raw' );
				$html        .= esc_html__( 'Già portata:', 'trasparenza-pa' ) . ' '
					. ( null === $collegamento ? esc_html( sprintf( '#%d', (int) $pagina['portata'] ) ) : '<a href="' . esc_url( $collegamento ) . '">' . esc_html( get_the_title( (int) $pagina['portata'] ) ) . '</a>' );
			} else {
				$scelta = 'proposta' === $pagina['esito_voce'] ? (string) $pagina['voce'] : '';
				$html  .= '<select name="' . esc_attr( self::CAMPO_VOCI . '[' . (int) $pagina['id'] . ']' ) . '" aria-label="' . esc_attr( $pagina['titolo'] ) . '">'
					. '<option value=""' . selected( $scelta, '', false ) . '>' . esc_html__( 'Non portare', 'trasparenza-pa' ) . '</option>';

				foreach ( $voci as $voce => $nome ) {
					$html .= '<option value="' . esc_attr( $voce ) . '"' . selected( $scelta, $voce, false ) . '>' . esc_html( $nome ) . '</option>';
				}

				$html .= '</select>';
			}

			$html .= '</td></tr>';
		}

		return $html . '</tbody></table><p><button type="submit" class="button button-primary">' . esc_html__( 'Porta in bozza le pagine scelte', 'trasparenza-pa' ) . '</button></p></form>';
	}

	/**
	 * Il modulo "file da copiare nelle bozze".
	 *
	 * Solo le pagine portate il cui contenuto e in bozza o in attesa. Casella
	 * spuntata per i file entro il termine ordinario; per gli altri presenti,
	 * casella non spuntata nel campo di conferma; per i rimanenti il motivo.
	 *
	 * @param array<string, mixed> $rapporto Rapporto.
	 * @return string
	 */
	private static function modulo_file( array $rapporto ): string {
		$righe = '';

		foreach ( $rapporto['pagine'] as $pagina ) {
			if ( null === $pagina['portata'] || array() === $pagina['file'] || ! in_array( get_post_status( (int) $pagina['portata'] ), array( 'draft', 'pending' ), true ) ) {
				continue;
			}

			$impronte  = array();
			$documenti = SchedaDocumenti::documenti( (int) $pagina['portata'] );

			foreach ( is_array( $documenti ) ? $documenti : array() as $allegato ) {
				$impronta = conformita_core_impronta_allegato( $allegato );

				if ( is_array( $impronta ) ) {
					$impronte[] = (string) $impronta['valore'];
				}
			}

			$righe .= '<tr><td>' . self::rientro( (int) $pagina['profondita'] ) . esc_html( $pagina['titolo'] ) . '</td><td><ul>';

			foreach ( $pagina['file'] as $file ) {
				$righe .= '<li>' . self::casella( (int) $pagina['id'], $file, $impronte ) . '</li>';
			}

			$righe .= '</ul></td></tr>';
		}

		if ( '' === $righe ) {
			return '';
		}

		$html  = '<h2>' . esc_html__( 'File da copiare nelle bozze', 'trasparenza-pa' ) . '</h2>';
		$html .= '<p>' . esc_html__( 'I file scelti si copiano fra i documenti del contenuto in bozza che ha portato la pagina, nella cartella protetta. Il file originale resta dov\'è. Un file oltre il termine ordinario di pubblicazione, o senza data, si copia solo spuntandolo dopo aver verificato che l\'atto produce ancora effetti, o che vale una durata degli artt. 14 e 15 del d.lgs. 33/2013.', 'trasparenza-pa' ) . '</p>';
		$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. '<input type="hidden" name="action" value="' . esc_attr( self::AZIONE_FILE ) . '">'
			. '<input type="hidden" name="' . esc_attr( self::CAMPO_RADICE ) . '" value="' . esc_attr( (string) $rapporto['radice'] ) . '">'
			. self::campo_domini( $rapporto )
			. wp_nonce_field( self::AZIONE_FILE, '_wpnonce', false, false );
		$html .= '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Pagina', 'trasparenza-pa' ) . '</th><th scope="col">' . esc_html__( 'File', 'trasparenza-pa' ) . '</th></tr></thead><tbody>' . $righe . '</tbody></table>';

		return $html . '<p><button type="submit" class="button button-primary">' . esc_html__( 'Copia i file scelti', 'trasparenza-pa' ) . '</button></p></form>';
	}

	/**
	 * La casella di un file nel modulo dei file, o il motivo per cui non c'e.
	 *
	 * @param int                  $pagina   Pagina.
	 * @param array<string, mixed> $file     File del rapporto.
	 * @param array<int, string>   $impronte Impronte dei documenti del contenuto.
	 * @return string
	 */
	private static function casella( int $pagina, array $file, array $impronte ): string {
		$nome = '<code>' . Testo::esatto( $file['percorso'] ) . '</code>';

		if ( 'presente' !== $file['stato'] ) {
			return $nome . ' ' . esc_html__( '(file mancante o fuori dalla cartella dei caricamenti: non si copia)', 'trasparenza-pa' );
		}

		if ( $file['protetto'] ) {
			return $nome . ' ' . esc_html__( '(già protetto dal componente comune per un altro contenuto: non si copia)', 'trasparenza-pa' );
		}

		if ( in_array( $file['impronta'], $impronte, true ) ) {
			return $nome . ' ' . esc_html__( '(già copiato)', 'trasparenza-pa' );
		}

		if ( false === $file['finita'] ) {
			return '<label><input type="checkbox" name="' . esc_attr( self::CAMPO_COPIA . '[' . $pagina . '][]' ) . '" value="' . Testo::esatto( $file['percorso'] ) . '" checked> ' . $nome . '</label>';
		}

		return '<label><input type="checkbox" name="' . esc_attr( self::CAMPO_VERIFICATA . '[' . $pagina . '][]' ) . '" value="' . Testo::esatto( $file['percorso'] ) . '"> ' . $nome . ' '
			. esc_html( true === $file['finita'] ? self::etichetta_oltre() : __( 'data non nota: da verificare come un file oltre il termine ordinario', 'trasparenza-pa' ) ) . '</label>';
	}

	/**
	 * Il modulo "vecchi indirizzi" senza rapporto: togliere e cambiare sezione.
	 *
	 * Resta anche quando la pagina d'ingresso vecchia e stata ritirata, perche
	 * proprio allora i rinvii lavorano.
	 *
	 * @param int $radice Pagina d'ingresso chiesta, o zero.
	 * @return string
	 */
	private static function senza_rapporto( int $radice ): string {
		$albero = PaginaPubblica::albero();

		if ( null === $albero || ! self::puo_portare() ) {
			return '';
		}

		return self::modulo_indirizzi(
			array(
				'radice' => $radice,
				'pagine' => array(),
			),
			$albero
		);
	}

	/**
	 * Il modulo "vecchi indirizzi".
	 *
	 * @param array<string, mixed> $rapporto Rapporto.
	 * @param Alberatura           $albero   Albero.
	 * @return string
	 */
	private static function modulo_indirizzi( array $rapporto, Alberatura $albero ): string {
		$html       = '<h2>' . esc_html__( 'Vecchi indirizzi', 'trasparenza-pa' ) . '</h2>';
		$html      .= '<p>' . esc_html__( 'L\'indirizzo registrato di una pagina portata, quando la pagina vecchia non risponde più, porta con un rinvio permanente alla voce del contenuto nella pagina della sezione. Finché la pagina vecchia è pubblicata non cambia niente.', 'trasparenza-pa' ) . '</p>';
		$scelta     = get_option( VecchiIndirizzi::OPZIONE_SEZIONE );
		$valida     = VecchiIndirizzi::sezione();
		$possibili  = VecchiIndirizzi::sezioni_possibili();
		$registrati = VecchiIndirizzi::registrati();

		if ( false !== $scelta && null === $valida ) {
			$html .= self::avviso( __( 'La pagina della sezione scelta non è più una pagina pubblicata con il codice breve: nessun vecchio indirizzo porta alla sezione finché non se ne sceglie un\'altra.', 'trasparenza-pa' ) );
		}

		if ( is_wp_error( $possibili ) ) {
			return $html . self::avviso( $possibili->get_error_message() );
		}

		if ( array() === $possibili ) {
			/* translators: %s: codice breve della sezione. */
			return $html . '<p>' . esc_html( sprintf( __( 'Nessuna pagina pubblicata contiene il codice breve [%s]: crearla prima di registrare i vecchi indirizzi.', 'trasparenza-pa' ), PaginaPubblica::CODICE_BREVE ) ) . '</p>';
		}

		if ( is_wp_error( $registrati ) ) {
			return $html . self::avviso( $registrati->get_error_message() );
		}

		$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. '<input type="hidden" name="action" value="' . esc_attr( self::AZIONE_INDIRIZZI ) . '">'
			. '<input type="hidden" name="' . esc_attr( self::CAMPO_RADICE ) . '" value="' . esc_attr( (string) $rapporto['radice'] ) . '">'
			. self::campo_domini( $rapporto )
			. wp_nonce_field( self::AZIONE_INDIRIZZI, '_wpnonce', false, false );
		$html .= '<p><label for="trasparenza-pa-sezione">' . esc_html__( 'Pagina della sezione', 'trasparenza-pa' ) . '</label> <select name="' . esc_attr( self::CAMPO_SEZIONE ) . '" id="trasparenza-pa-sezione">';

		foreach ( $possibili as $pagina ) {
			$html .= '<option value="' . esc_attr( (string) $pagina ) . '"' . selected( $valida, $pagina, false ) . '>' . esc_html( get_the_title( $pagina ) . ' (/' . VecchiIndirizzi::percorso( (string) get_permalink( $pagina ) ) . ')' ) . '</option>';
		}

		$html .= '</select></p>';
		$righe = '';

		foreach ( $rapporto['pagine'] as $pagina ) {
			$contenuto = $pagina['portata'];

			if ( null === $contenuto || isset( $registrati[ $contenuto ] ) || $pagina['id'] === $valida || in_array( get_post_status( (int) $contenuto ), array( false, 'trash' ), true ) ) {
				continue;
			}

			$voce   = get_post_meta( (int) $contenuto, SchedaContenuto::META_COLLOCAZIONE, true );
			$nome   = is_string( $voce ) && null !== $albero->voce( $voce ) ? (string) $albero->voce( $voce )['nome'] : '';
			$righe .= '<tr><td><label><input type="checkbox" name="' . esc_attr( self::CAMPO_REGISTRA . '[]' ) . '" value="' . esc_attr( (string) $pagina['id'] ) . '" checked> ' . esc_html( $pagina['titolo'] ) . '</label></td>'
				. '<td><code>' . esc_html( '/' . VecchiIndirizzi::percorso( (string) $pagina['indirizzo'] ) ) . '</code></td>'
				. '<td>' . esc_html( $nome ) . '</td></tr>';
		}

		$testata = '<thead><tr><th scope="col">' . esc_html__( 'Pagina', 'trasparenza-pa' ) . '</th><th scope="col">' . esc_html__( 'Indirizzo vecchio', 'trasparenza-pa' ) . '</th><th scope="col">' . esc_html__( 'Voce di destinazione', 'trasparenza-pa' ) . '</th></tr></thead>';

		if ( '' !== $righe ) {
			$html .= '<h3>' . esc_html__( 'Da registrare', 'trasparenza-pa' ) . '</h3><table class="widefat striped">' . $testata . '<tbody>' . $righe . '</tbody></table>';
		}

		if ( array() !== $registrati ) {
			$html .= '<h3>' . esc_html__( 'Già registrati', 'trasparenza-pa' ) . '</h3><table class="widefat striped">' . $testata . '<tbody>';

			foreach ( $registrati as $contenuto => $dati ) {
				$voce  = get_post_meta( $contenuto, SchedaContenuto::META_COLLOCAZIONE, true );
				$nome  = is_string( $voce ) && null !== $albero->voce( $voce ) ? (string) $albero->voce( $voce )['nome'] : '';
				$html .= '<tr><td><label><input type="checkbox" name="' . esc_attr( self::CAMPO_TOGLI_INDIRIZZO . '[]' ) . '" value="' . esc_attr( (string) $contenuto ) . '"> ' . esc_html__( 'Togli:', 'trasparenza-pa' ) . ' ' . esc_html( get_the_title( $contenuto ) ) . ( 'trash' === $dati['stato'] ? ' ' . esc_html__( '(contenuto nel cestino: nessun rinvio)', 'trasparenza-pa' ) : '' ) . '</label></td>'
					. '<td><code>' . esc_html( '/' . $dati['indirizzo'] ) . '</code></td>'
					. '<td>' . esc_html( $nome ) . '</td></tr>';
			}

			$html .= '</tbody></table>';
		}

		return $html . '<p><button type="submit" class="button button-primary">' . esc_html__( 'Registra i vecchi indirizzi', 'trasparenza-pa' ) . '</button></p></form>';
	}

	/**
	 * Un avviso d'errore.
	 *
	 * @param string $testo Testo.
	 * @return string
	 */
	private static function avviso( string $testo ): string {
		return '<div class="notice notice-error"><p>' . esc_html( $testo ) . '</p></div>';
	}

	/**
	 * Cosa fa la schermata.
	 *
	 * @return string
	 */
	private static function spiegazione(): string {
		return '<p>' . esc_html__( 'Per un sito che oggi tiene la sezione come pagine: scegliere la pagina che fa da ingresso alla sezione. Il rapporto dice, per la pagina scelta e per ogni pagina pubblicata che sta sotto o che il testo collega, dello stesso sito, a quale voce corrisponde, quanto testo ha, quali file collega e quali collegamenti portano fuori dal sito. Non scrive e non cambia niente.', 'trasparenza-pa' ) . '</p>';
	}

	/**
	 * Il modulo che chiede la pagina d'ingresso.
	 *
	 * @param int                $scelta Pagina gia scelta.
	 * @param array<int, string> $domini Altri indirizzi dello stesso sito gia indicati.
	 * @return string
	 */
	private static function modulo( int $scelta, array $domini = array() ): string {
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- con echo a zero restituisce l'elenco gia con escaping, non stampa.
		$elenco = wp_dropdown_pages(
			array(
				'echo'              => 0,
				'name'              => self::CAMPO_RADICE,
				'id'                => 'trasparenza-pa-radice',
				'selected'          => $scelta,
				'post_status'       => 'publish',
				'sort_column'       => 'menu_order,post_title',
				'show_option_none'  => __( 'Scegliere una pagina', 'trasparenza-pa' ),
				'option_none_value' => '',
			)
		);
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped

		if ( '' === $elenco ) {
			return '<p>' . esc_html__( 'Il sito non ha pagine pubblicate.', 'trasparenza-pa' ) . '</p>';
		}

		return '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '">'
			. '<input type="hidden" name="page" value="' . esc_attr( self::PAGINA ) . '">'
			. wp_nonce_field( self::AZIONE, '_wpnonce', false, false )
			. '<p><label for="trasparenza-pa-radice">' . esc_html__( 'Pagina d\'ingresso della sezione', 'trasparenza-pa' ) . '</label> '
			. $elenco . '</p>'
			. '<p><label for="trasparenza-pa-domini">' . esc_html__( 'Altri indirizzi dello stesso sito (facoltativo)', 'trasparenza-pa' ) . '</label> '
			. '<input type="text" class="regular-text" name="' . esc_attr( self::CAMPO_DOMINI ) . '" id="trasparenza-pa-domini" value="' . esc_attr( implode( ' ', $domini ) ) . '" aria-describedby="trasparenza-pa-domini-spiegazione"></p>'
			. '<p class="description" id="trasparenza-pa-domini-spiegazione">' . esc_html__( 'Se il testo delle pagine collega il sito con un altro nome di dominio, per esempio quello di prima di un trasloco o quello del sito da cui è stata fatta una copia, scriverlo qui, senza https://. I collegamenti e i file con quel dominio si leggono come del sito. Fino a cinque, separati da spazi.', 'trasparenza-pa' ) . '</p>'
			. '<p><button type="submit" class="button button-primary">' . esc_html__( 'Prepara il rapporto', 'trasparenza-pa' ) . '</button></p>'
			. '</form>';
	}

	/**
	 * Il rapporto.
	 *
	 * @param array<string, mixed> $rapporto Rapporto.
	 * @param Alberatura           $albero   Albero.
	 * @param string               $oggi     Il giorno da cui si e contato, AAAA-MM-GG.
	 * @return string
	 */
	private static function rapporto( array $rapporto, Alberatura $albero, string $oggi ): string {
		$giorno = \DateTimeImmutable::createFromFormat( '!Y-m-d', $oggi, wp_timezone() );

		$conti = array(
			'presente' => 0,
			'mancante' => 0,
			'fuori'    => 0,
			'finita'   => 0,
			'vuote'    => 0,
		);

		foreach ( $rapporto['pagine'] as $pagina ) {
			$conti['vuote'] += $pagina['vuota'] ? 1 : 0;

			foreach ( $pagina['file'] as $file ) {
				++$conti[ $file['stato'] ];
				$conti['finita'] += true === $file['finita'] ? 1 : 0;
			}
		}

		$html  = '<div id="trasparenza-pa-rapporto">';
		$html .= '<h2>' . esc_html__( 'Rapporto', 'trasparenza-pa' ) . '</h2>';
		/* translators: %s: data di oggi. */
		$html .= '<p>' . esc_html( sprintf( __( 'Calcolato al %s. Non è stato scritto niente.', 'trasparenza-pa' ), false === $giorno ? $oggi : ContenutiPubblici::giorno( $giorno->getTimestamp() ) ) ) . '</p>';
		$html .= '<ul>';
		/* translators: %d: numero di pagine. */
		$html .= '<li>' . esc_html( sprintf( _n( '%d pagina', '%d pagine', count( $rapporto['pagine'] ), 'trasparenza-pa' ), count( $rapporto['pagine'] ) ) ) . '</li>';
		/* translators: 1: file presenti, 2: file mancanti, 3: file fuori dalla cartella. */
		$html .= '<li>' . esc_html( sprintf( __( 'File presenti: %1$d; mancanti: %2$d; fuori dalla cartella dei caricamenti, non aperti: %3$d', 'trasparenza-pa' ), $conti['presente'], $conti['mancante'], $conti['fuori'] ) ) . '</li>';
		/* translators: %d: numero di file. */
		$html .= '<li>' . esc_html( self::oltre( $rapporto['durata'], $conti['finita'] ) ) . '</li>';
		/* translators: %d: numero di pagine. */
		$html .= '<li>' . esc_html( sprintf( _n( '%d pagina non pubblicata o protetta da password, o sotto di loro, non letta', '%d pagine non pubblicate o protette da password, o sotto di loro, non lette', (int) $rapporto['non_lette'], 'trasparenza-pa' ), (int) $rapporto['non_lette'] ) ) . '</li>';
		/* translators: %d: numero di pagine. */
		$html .= '<li>' . esc_html( sprintf( __( 'Pagine vuote: %d', 'trasparenza-pa' ), $conti['vuote'] ) ) . '</li>';
		/* translators: %d: numero di voci. */
		$html .= '<li>' . esc_html( sprintf( __( 'Voci senza pagina: %d', 'trasparenza-pa' ), count( $rapporto['voci_senza_pagina'] ) ) ) . '</li>';
		$html .= '</ul>';

		if ( null === $rapporto['durata'] ) {
			$html .= '<p>' . esc_html__( 'L\'albero in vigore non dichiara la durata della pubblicazione: per nessun file si sa se la pubblicazione è finita.', 'trasparenza-pa' ) . '</p>';
		}

		$html .= '<table class="widefat striped"><thead><tr>'
			. '<th scope="col">' . esc_html__( 'Pagina', 'trasparenza-pa' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Voce', 'trasparenza-pa' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Testo', 'trasparenza-pa' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'File', 'trasparenza-pa' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Collegamenti esterni', 'trasparenza-pa' ) . '</th>'
			. '</tr></thead><tbody>';

		foreach ( $rapporto['pagine'] as $pagina ) {
			$html .= '<tr>'
				. '<td>' . self::rientro( (int) $pagina['profondita'] ) . '<a href="' . esc_url( $pagina['indirizzo'] ) . '">' . esc_html( $pagina['titolo'] ) . '</a>'
				. ( 'collegamento' === ( $pagina['via'] ?? '' ) ? ' ' . esc_html__( '(collegata)', 'trasparenza-pa' ) : '' )
				. ( $pagina['vuota'] ? ' <strong>' . esc_html__( '(vuota)', 'trasparenza-pa' ) . '</strong>' : '' ) . '</td>'
				. '<td>' . esc_html( self::voce( $pagina, $albero ) ) . '</td>'
				/* translators: %d: numero di caratteri. */
				. '<td>' . esc_html( sprintf( _n( '%d carattere', '%d caratteri', (int) $pagina['caratteri'], 'trasparenza-pa' ), (int) $pagina['caratteri'] ) ) . '</td>'
				. '<td>' . self::file( $pagina['file'] ) . '</td>'
				. '<td>' . self::esterni( $pagina['esterni'] ) . '</td>'
				. '</tr>';
		}

		$html .= '</tbody></table>';

		$html .= '<h3>' . esc_html__( 'Voci senza pagina', 'trasparenza-pa' ) . '</h3>';

		if ( array() === $rapporto['voci_senza_pagina'] ) {
			$html .= '<p>' . esc_html__( 'Ogni voce ha una pagina proposta.', 'trasparenza-pa' ) . '</p>';
		} else {
			$html .= '<ul>';

			foreach ( $rapporto['voci_senza_pagina'] as $voce ) {
				$html .= '<li>' . esc_html( implode( ' / ', self::percorso( $voce, $albero ) ) ) . '</li>';
			}

			$html .= '</ul>';
		}

		return $html . '</div>';
	}

	/**
	 * La voce proposta, o perche non c'e.
	 *
	 * @param array<string, mixed> $pagina Pagina del rapporto.
	 * @param Alberatura           $albero Albero.
	 * @return string
	 */
	private static function voce( array $pagina, Alberatura $albero ): string {
		switch ( $pagina['esito_voce'] ) {
			case 'proposta':
				return implode( ' / ', self::percorso( (string) $pagina['voce'], $albero ) );
			case 'con_sottovoci':
				/* translators: %s: nome della voce. */
				return sprintf( __( '%s: ha sottovoci, sceglierne una', 'trasparenza-pa' ), implode( ' / ', self::percorso( (string) $pagina['voce'], $albero ) ) );
			case 'piu_voci':
				return __( 'Più voci hanno questo nome: sceglierne una', 'trasparenza-pa' );
			default:
				return __( 'Nessuna voce con questo nome', 'trasparenza-pa' );
		}
	}

	/**
	 * I nomi delle voci dalla prima sotto la radice fino a quella data.
	 *
	 * @param string     $voce   Voce.
	 * @param Alberatura $albero Albero.
	 * @return array<int, string>
	 */
	private static function percorso( string $voce, Alberatura $albero ): array {
		$nomi = array();

		foreach ( $albero->percorso( $voce ) as $id ) {
			$dati = $albero->voce( $id );

			if ( $id !== $albero->radice() && null !== $dati ) {
				$nomi[] = (string) $dati['nome'];
			}
		}

		return $nomi;
	}

	/**
	 * L'elenco dei file di una pagina.
	 *
	 * @param array<int, array<string, mixed>> $file File.
	 * @return string
	 */
	private static function file( array $file ): string {
		if ( array() === $file ) {
			return '';
		}

		$html = '<ul>';

		foreach ( $file as $uno ) {
			$html .= '<li><code>' . esc_html( $uno['percorso'] ) . '</code> ';

			if ( 'presente' === $uno['stato'] ) {
				/* translators: 1: dimensione in byte, 2: impronta SHA-256. */
				$html .= esc_html( sprintf( __( '%1$d byte, impronta %2$s', 'trasparenza-pa' ), $uno['byte'], $uno['impronta'] ) );
			} elseif ( 'mancante' === $uno['stato'] ) {
				$html .= '<strong>' . esc_html__( 'file mancante', 'trasparenza-pa' ) . '</strong>';
			} else {
				$html .= '<strong>' . esc_html__( 'fuori dalla cartella dei caricamenti: non aperto', 'trasparenza-pa' ) . '</strong>';
			}

			if ( true === $uno['finita'] ) {
				$html .= '; ' . esc_html( self::etichetta_oltre() );
			} elseif ( null === $uno['finita'] ) {
				$html .= '; ' . esc_html__( 'non si sa se la pubblicazione è finita', 'trasparenza-pa' );
			}

			$html .= '</li>';
		}

		return $html . '</ul>';
	}

	/**
	 * L'etichetta di un file oltre il termine ordinario.
	 *
	 * Non dice "finita": l'art. 8, c. 3, tiene pubblicati gli atti finche
	 * producono effetti e fa salvi i termini degli artt. 14 e 15.
	 *
	 * @return string
	 */
	private static function etichetta_oltre(): string {
		return __( 'oltre il termine ordinario di pubblicazione (da verificare: atti che producono ancora effetti, durate degli artt. 14 e 15)', 'trasparenza-pa' );
	}


	/**
	 * La riga del riepilogo sui file oltre il termine ordinario.
	 *
	 * @param int|null $durata Durata dall'albero.
	 * @param int      $quanti File oltre il termine.
	 * @return string
	 */
	private static function oltre( ?int $durata, int $quanti ): string {
		if ( null === $durata ) {
			return __( 'File oltre il termine ordinario: non si sa, l\'albero non dichiara la durata.', 'trasparenza-pa' );
		}

		return sprintf(
			/* translators: 1: anni del termine ordinario, 2: numero di file. */
			__( 'File oltre il termine ordinario di %1$d anni: %2$d. Da verificare uno per uno prima di decidere: gli atti che producono ancora effetti restano pubblicati, e per titolari di incarichi e consulenti valgono le durate degli artt. 14 e 15 del d.lgs. 33/2013.', 'trasparenza-pa' ),
			$durata,
			$quanti
		);
	}

	/**
	 * L'elenco dei collegamenti esterni di una pagina.
	 *
	 * @param array<int, string> $esterni Collegamenti.
	 * @return string
	 */
	private static function esterni( array $esterni ): string {
		if ( array() === $esterni ) {
			return '';
		}

		$html = '<ul>';

		foreach ( $esterni as $indirizzo ) {
			$html .= '<li><code>' . esc_html( $indirizzo ) . '</code></li>';
		}

		return $html . '</ul>';
	}

	/**
	 * Rientro di una pagina figlia: spazi non separabili e un trattino corto.
	 *
	 * @param int $profondita Profondita sotto la pagina d'ingresso.
	 * @return string HTML.
	 */
	private static function rientro( int $profondita ): string {
		return $profondita > 0 ? str_repeat( '&nbsp;&nbsp;', $profondita ) . '- ' : '';
	}
}
