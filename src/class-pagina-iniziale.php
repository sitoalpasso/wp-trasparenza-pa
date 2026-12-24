<?php
/**
 * Il nome della sezione e il suo collegamento dalla pagina iniziale.
 *
 * Righe di collaudo T-229..T-235. Scheda: `docs/implementazione/pagina-iniziale.md`.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa;

defined( 'ABSPATH' ) || exit;

/**
 * L'art. 9, c. 1, del d.lgs. 33/2013 vuole nella pagina iniziale una sezione
 * denominata «Amministrazione trasparente». Pagina iniziale, menu e piè di
 * pagina sono del tema: il componente controlla il titolo della pagina della
 * sezione e chiede a se stesso la pagina iniziale per cercarvi il
 * collegamento, poi lo dice in bacheca. Offre un codice breve con il
 * collegamento pronto. Il sito non cambia, che il controllo giri o no.
 */
final class PaginaIniziale {

	/**
	 * Opzione con l'esito dell'ultimo controllo del collegamento.
	 */
	const OPZIONE = 'trasparenza_pa_esito_pagina_iniziale';

	/**
	 * Il codice breve del collegamento pronto.
	 *
	 * Il nome voluto dalla norma e Alberatura::NOME_SEZIONE: un albero la cui
	 * radice si chiama diversamente non si carica.
	 */
	const CODICE_BREVE = 'amministrazione_trasparente_collegamento';

	/**
	 * Byte letti al massimo della pagina iniziale: il piè di pagina sta in fondo.
	 */
	const BYTE_LETTI = 1048576;

	/**
	 * Tempo massimo della richiesta, in secondi.
	 */
	const TEMPO_RICHIESTA = 5;

	/**
	 * Lunghezza massima del testo trovato conservato nell'esito.
	 */
	const TESTO_CONSERVATO = 200;

	/**
	 * Le prove fingono che il lettore dell'HTML manchi.
	 *
	 * @var bool
	 */
	private static $senza_lettore = false;

	/**
	 * Le prove tolgono il lettore dell'HTML, o lo rimettono.
	 *
	 * @internal
	 * @param bool $senza Senza lettore.
	 */
	public static function fissa_senza_lettore( bool $senza ): void {
		self::$senza_lettore = $senza;
	}

	/**
	 * Aggancia codice breve e avvisi.
	 */
	public static function aggancia(): void {
		add_action( 'init', array( self::class, 'registra_codice_breve' ) );
		add_action( 'admin_notices', array( self::class, 'mostra_avvisi' ) );
	}

	/**
	 * Aggancio a `init`: il codice breve del collegamento.
	 */
	public static function registra_codice_breve(): void {
		add_shortcode( self::CODICE_BREVE, array( self::class, 'da_codice_breve' ) );
	}

	/**
	 * Il collegamento pronto, o niente se la pagina della sezione non si apre.
	 *
	 * @return string
	 */
	public static function da_codice_breve(): string {
		if ( ! Avvio::registrata() ) {
			return '';
		}

		$pagina = VecchiIndirizzi::sezione();

		if ( null === $pagina ) {
			return '';
		}

		$indirizzo = get_permalink( $pagina );

		if ( ! is_string( $indirizzo ) || '' === $indirizzo ) {
			return '';
		}

		return '<a class="trasparenza-collegamento-sezione" href="' . esc_url( $indirizzo ) . '">' . esc_html( Alberatura::NOME_SEZIONE ) . '</a>';
	}

	/**
	 * Lo stato della pagina scelta come pagina della sezione.
	 *
	 * @return array{stato: string, pagina: int, titolo: string}
	 */
	public static function sezione(): array {
		$valore = Opzione::leggi( VecchiIndirizzi::OPZIONE_SEZIONE );

		// Una lettura fallita non e "mai scelta": la bacheca tacerebbe su una sezione forse sparita.
		if ( is_wp_error( $valore ) ) {
			return self::illeggibile();
		}

		// Mai scelta: l'opzione non c'e o e vuota.
		if ( null === $valore || '' === $valore ) {
			return array(
				'stato'  => 'non_scelta',
				'pagina' => 0,
				'titolo' => '',
			);
		}

		$numero = is_string( $valore ) && 1 === preg_match( '/\A[1-9][0-9]{0,18}\z/', $valore ) ? (int) $valore : 0;
		$pagina = $numero > 0 ? get_post( $numero ) : null;

		// get_post() e nullo anche se la lettura fallisce: prima di dire "eliminata" si guarda la banca dati.
		if ( null === $pagina && $numero > 0 && ! self::assente( $numero ) ) {
			return self::illeggibile();
		}

		// Scelta, ma la pagina non c'e piu: la sezione e sparita dal sito.
		if ( ! $pagina instanceof \WP_Post || 'page' !== $pagina->post_type ) {
			return array(
				'stato'  => 'scomparsa',
				'pagina' => 0,
				'titolo' => '',
			);
		}

		$titolo = (string) $pagina->post_title;

		if ( 'publish' !== $pagina->post_status || '' !== $pagina->post_password ) {
			$stato = 'non_aperta';
		} elseif ( ! has_shortcode( $pagina->post_content, PaginaPubblica::CODICE_BREVE ) ) {
			$stato = 'senza_codice';
		} elseif ( ! Alberatura::nome_ammesso( $titolo ) ) {
			$stato = 'altro_titolo';
		} else {
			$stato = 'buona';
		}

		return array(
			'stato'  => $stato,
			'pagina' => $pagina->ID,
			'titolo' => $titolo,
		);
	}

	/**
	 * Lo stato di una lettura fallita.
	 *
	 * @return array{stato: string, pagina: int, titolo: string}
	 */
	private static function illeggibile(): array {
		return array(
			'stato'  => 'illeggibile',
			'pagina' => 0,
			'titolo' => '',
		);
	}

	/**
	 * Se la banca dati dice, con una lettura riuscita, che il contenuto non c'e.
	 *
	 * @param int $numero Numero del contenuto.
	 * @return bool
	 */
	private static function assente( int $numero ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- serve sapere se la lettura e fallita, cosa che get_post() non dice.
		$trovato = $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID = %d LIMIT 1", $numero ) );

		return '' === $wpdb->last_error && null === $trovato;
	}

	/**
	 * Se la pagina della sezione e la pagina iniziale del sito.
	 *
	 * @param int $pagina Pagina della sezione.
	 * @return bool
	 */
	public static function sezione_in_home( int $pagina ): bool {
		return 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $pagina;
	}

	/**
	 * Gli indirizzi a cui l'esito si riferisce, come sono adesso.
	 *
	 * @param int $pagina Pagina della sezione, 0 se manca.
	 * @return array{pagina: int, sezione: string, casa: string}
	 */
	public static function riferimenti( int $pagina ): array {
		$sezione = $pagina > 0 ? get_permalink( $pagina ) : '';

		return array(
			'pagina'  => $pagina,
			'sezione' => is_string( $sezione ) && '' !== $sezione ? self::schema_pubblico( $sezione ) : '',
			'casa'    => self::schema_pubblico( home_url( '/' ) ),
		);
	}

	/**
	 * Un indirizzo del sito con lo schema dell'opzione home.
	 *
	 * `home_url()` e `get_permalink()` prendono lo schema della richiesta: in
	 * una bacheca in HTTPS con il sito in http darebbero https, nel compito
	 * pianificato http, e l'esito non sarebbe mai attuale.
	 *
	 * @param string $indirizzo Indirizzo.
	 * @return string
	 */
	private static function schema_pubblico( string $indirizzo ): string {
		$schema = strtolower( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_SCHEME ) );

		return in_array( $schema, array( 'http', 'https' ), true ) ? set_url_scheme( $indirizzo, $schema ) : $indirizzo;
	}

	/**
	 * Controlla il collegamento alla sezione nella pagina iniziale.
	 *
	 * Solo una pagina letta per intero con risposta 200 puo dire "manca" o
	 * "altro testo": ogni altro caso e "non verificabile", con il motivo.
	 *
	 * @return array{quando: int, stato: string, motivo: string, dettaglio: string, trovato: string, pagina: int, sezione: string, casa: string}
	 */
	public static function controlla(): array {
		$stato   = self::sezione();
		$sezione = in_array( $stato['stato'], array( 'buona', 'altro_titolo' ), true ) ? $stato['pagina'] : null;
		$esito   = array_merge(
			array(
				'quando'    => time(),
				'stato'     => '',
				'motivo'    => '',
				'dettaglio' => '',
				'trovato'   => '',
			),
			self::riferimenti( (int) $sezione )
		);

		// Con la pagina della sezione illeggibile non si sa cosa cercare: non si chiede niente.
		if ( 'illeggibile' === $stato['stato'] ) {
			return self::non_verificabile( $esito, 'sezione_illeggibile', '' );
		}

		if ( null === $sezione ) {
			$esito['stato'] = 'senza_sezione';

			return $esito;
		}

		if ( self::sezione_in_home( $sezione ) ) {
			$esito['stato'] = 'sezione_in_home';

			return $esito;
		}

		$risposta = wp_safe_remote_get(
			$esito['casa'],
			array(
				'timeout'             => self::TEMPO_RICHIESTA,
				'redirection'         => 0,
				'reject_unsafe_urls'  => true,
				'limit_response_size' => self::BYTE_LETTI,
				'cookies'             => array(),
				'headers'             => array( 'Accept' => 'text/html' ),
			)
		);

		if ( is_wp_error( $risposta ) ) {
			return self::non_verificabile( $esito, 'richiesta', $risposta->get_error_message() );
		}

		$codice = (int) wp_remote_retrieve_response_code( $risposta );

		if ( $codice >= 300 && $codice < 400 ) {
			$dove = wp_remote_retrieve_header( $risposta, 'location' );

			return self::non_verificabile( $esito, 'rinvio', $codice . ' ' . ( is_array( $dove ) ? implode( ', ', $dove ) : (string) $dove ) );
		}

		if ( 200 !== $codice ) {
			return self::non_verificabile( $esito, 'codice', (string) $codice );
		}

		$corpo    = (string) wp_remote_retrieve_body( $risposta );
		$troncata = strlen( $corpo ) >= self::BYTE_LETTI;
		$altro    = null;

		if ( '' === trim( $corpo ) ) {
			return self::non_verificabile( $esito, 'vuota', '' );
		}

		$collegamenti = self::collegamenti( $corpo, $esito['casa'] );

		if ( null === $collegamenti ) {
			return self::non_verificabile( $esito, 'lettore', '' );
		}

		foreach ( $collegamenti as $collegamento ) {
			if ( ! self::stesso_indirizzo( $collegamento['indirizzo'], $esito['sezione'] ) ) {
				continue;
			}

			if ( array_filter( $collegamento['testi'], array( Alberatura::class, 'nome_ammesso' ) ) ) {
				$esito['stato'] = 'presente';

				return $esito;
			}

			$altro = $altro ?? (string) ( $collegamento['testi'][0] ?? '' );
		}

		if ( $troncata ) {
			/* translators: %d: kilobyte letti. */
			return self::non_verificabile( $esito, 'troncata', sprintf( __( 'letti i primi %d KB', 'trasparenza-pa' ), (int) ( self::BYTE_LETTI / 1024 ) ) );
		}

		if ( null !== $altro ) {
			$esito['stato']   = 'altro_testo';
			$esito['trovato'] = function_exists( 'mb_substr' ) ? mb_substr( $altro, 0, self::TESTO_CONSERVATO ) : substr( $altro, 0, self::TESTO_CONSERVATO );

			return $esito;
		}

		$esito['stato'] = 'manca';

		return $esito;
	}

	/**
	 * Un esito "non verificabile".
	 *
	 * @param array<string, mixed> $esito     Esito in costruzione.
	 * @param string               $motivo    Codice del motivo.
	 * @param string               $dettaglio Dettaglio.
	 * @return array{quando: int, stato: string, motivo: string, dettaglio: string, trovato: string, pagina: int, sezione: string, casa: string}
	 */
	private static function non_verificabile( array $esito, string $motivo, string $dettaglio ): array {
		$esito['stato']     = 'non_verificabile';
		$esito['motivo']    = $motivo;
		$esito['dettaglio'] = substr( trim( $dettaglio ), 0, 300 );

		return $esito;
	}

	/**
	 * I collegamenti di una pagina HTML, con l'indirizzo risolto e i testi possibili.
	 *
	 * Si legge con un lettore dell'HTML: commenti, script e stili non sono
	 * collegamenti. I testi possibili sono il testo del collegamento, la sua
	 * etichetta per i lettori di schermo e il testo alternativo delle immagini
	 * che contiene, ciascuno con gli spazi ridotti.
	 *
	 * @param string $html Pagina.
	 * @param string $base Indirizzo della pagina.
	 * @return array<int, array{indirizzo: string, testi: array<int, string>}>|null Nullo se la pagina non si e potuta leggere.
	 */
	public static function collegamenti( string $html, string $base ): ?array {
		if ( self::$senza_lettore || ! class_exists( '\DOMDocument' ) ) {
			return null;
		}

		$albero_html = new \DOMDocument();
		$prima       = libxml_use_internal_errors( true );
		$letto       = $albero_html->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR );

		libxml_clear_errors();
		libxml_use_internal_errors( $prima );

		if ( ! $letto ) {
			return null;
		}

		foreach ( $albero_html->getElementsByTagName( 'base' ) as $elemento ) {
			$href = trim( (string) $elemento->getAttribute( 'href' ) );

			if ( '' !== $href ) {
				$base = \WP_Http::make_absolute_url( $href, $base );
				break;
			}
		}

		$collegamenti = array();

		foreach ( $albero_html->getElementsByTagName( 'a' ) as $elemento ) {
			$href = trim( (string) $elemento->getAttribute( 'href' ) );

			if ( '' === $href ) {
				continue;
			}

			$testi = array( self::spazi( (string) $elemento->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- proprieta di DOMNode.

			if ( $elemento->hasAttribute( 'aria-label' ) ) {
				$testi[] = self::spazi( (string) $elemento->getAttribute( 'aria-label' ) );
			}

			$alternativi = array();

			foreach ( $elemento->getElementsByTagName( 'img' ) as $immagine ) {
				$alternativi[] = (string) $immagine->getAttribute( 'alt' );
			}

			if ( array() !== $alternativi ) {
				$testi[] = self::spazi( implode( ' ', $alternativi ) );
			}

			$collegamenti[] = array(
				'indirizzo' => \WP_Http::make_absolute_url( $href, $base ),
				'testi'     => array_values( array_filter( array_unique( $testi ), 'strlen' ) ),
			);
		}

		return $collegamenti;
	}

	/**
	 * Un testo con gli spazi ridotti a uno, anche quelli non divisibili.
	 *
	 * @param string $testo Testo.
	 * @return string
	 */
	private static function spazi( string $testo ): string {
		return trim( (string) preg_replace( '/[\s\x{00A0}\x{2000}-\x{200B}\x{202F}\x{3000}]+/u', ' ', $testo ) );
	}

	/**
	 * Se un collegamento porta alla pagina della sezione.
	 *
	 * Non contano lo schema, le maiuscole del dominio, `www.` davanti, la
	 * barra finale, l'ancora e i parametri in piu; i parametri
	 * dell'indirizzo della sezione, quando ne ha, devono esserci uguali.
	 *
	 * @param string $collegamento Indirizzo del collegamento, gia risolto.
	 * @param string $sezione      Indirizzo della pagina della sezione.
	 * @return bool
	 */
	public static function stesso_indirizzo( string $collegamento, string $sezione ): bool {
		$a = wp_parse_url( $collegamento );
		$b = wp_parse_url( $sezione );

		if ( ! is_array( $a ) || ! is_array( $b ) || ! in_array( strtolower( (string) ( $a['scheme'] ?? '' ) ), array( 'http', 'https' ), true ) ) {
			return false;
		}

		$dominio = static function ( array $parti ): string {
			return (string) preg_replace( '/\Awww\./', '', strtolower( (string) ( $parti['host'] ?? '' ) ) );
		};

		if ( '' === $dominio( $b ) || $dominio( $a ) !== $dominio( $b ) || ( $a['port'] ?? null ) !== ( $b['port'] ?? null ) ) {
			return false;
		}

		if ( rtrim( (string) ( $a['path'] ?? '' ), '/' ) !== rtrim( (string) ( $b['path'] ?? '' ), '/' ) ) {
			return false;
		}

		$voluti  = array();
		$trovati = array();

		wp_parse_str( (string) ( $b['query'] ?? '' ), $voluti );
		wp_parse_str( (string) ( $a['query'] ?? '' ), $trovati );

		foreach ( $voluti as $nome => $valore ) {
			if ( ! array_key_exists( $nome, $trovati ) || $trovati[ $nome ] !== $valore ) {
				return false;
			}
		}

		return true;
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
	 * @return array<string, mixed>|null|\WP_Error
	 */
	public static function esito() {
		$esito = Opzione::leggi( self::OPZIONE );

		if ( null === $esito || is_wp_error( $esito ) ) {
			return $esito;
		}

		if ( is_array( $esito ) && is_int( $esito['quando'] ?? null ) && is_string( $esito['stato'] ?? null ) && is_int( $esito['pagina'] ?? null ) && is_string( $esito['sezione'] ?? null ) && is_string( $esito['casa'] ?? null ) && is_string( $esito['motivo'] ?? null ) && is_string( $esito['dettaglio'] ?? null ) && is_string( $esito['trovato'] ?? null ) ) {
			return $esito;
		}

		return new \WP_Error( 'trasparenza_pagina_iniziale_esito_guasto', __( 'L\'esito conservato è scritto male.', 'trasparenza-pa' ) );
	}

	/**
	 * Se l'esito vale ancora: pagina della sezione e indirizzi sono quelli controllati.
	 *
	 * @param array<string, mixed> $esito  Esito.
	 * @param int                  $pagina Pagina della sezione di adesso.
	 * @return bool
	 */
	public static function attuale( array $esito, int $pagina ): bool {
		$adesso = self::riferimenti( $pagina );

		return $esito['pagina'] === $adesso['pagina'] && $esito['sezione'] === $adesso['sezione'] && $esito['casa'] === $adesso['casa'];
	}

	/**
	 * Le frasi per chi amministra: il nome della sezione e il collegamento.
	 *
	 * @param bool $bacheca Per la bacheca: senza la frase sulla pagina non ancora scelta.
	 * @return array<int, array{classe: string, testo: string}>
	 */
	public static function avvisi( bool $bacheca = false ): array {
		$sezione = self::sezione();
		$avvisi  = array();

		switch ( $sezione['stato'] ) {
			case 'non_scelta':
				// Nella bacheca no, come per il controllo dell'accesso: prima della scelta non esce niente da leggere.
				return $bacheca ? array() : array(
					array(
						'classe' => 'trasparenza-pagina-iniziale-sezione',
						'testo'  => __( 'Non è scelta la pagina della sezione: senza, il suo nome e il collegamento dalla pagina iniziale non si possono controllare. Sceglierla in "Importazione dalle pagine", parte "Vecchi indirizzi".', 'trasparenza-pa' ),
					),
				);
			case 'illeggibile':
				return array(
					array(
						'classe' => 'trasparenza-pagina-iniziale-sezione-illeggibile',
						'testo'  => __( 'La pagina della sezione non si è potuta leggere dalla banca dati: il suo nome e il collegamento dalla pagina iniziale non si possono controllare. Riprovare fra qualche minuto.', 'trasparenza-pa' ),
					),
				);
			case 'scomparsa':
				return array(
					array(
						'classe' => 'trasparenza-pagina-iniziale-sezione',
						'testo'  => __( 'La pagina scelta per la sezione non c\'è più: è stata eliminata, e chi legge non trova la sezione. Sceglierne un\'altra in "Importazione dalle pagine", parte "Vecchi indirizzi".', 'trasparenza-pa' ),
					),
				);
			case 'non_aperta':
				return array(
					array(
						'classe' => 'trasparenza-pagina-iniziale-sezione',
						/* translators: %s: titolo della pagina. */
						'testo'  => sprintf( __( 'La pagina scelta per la sezione, "%s", non si apre a chi legge: è in bozza, privata, protetta da password o nel cestino. Pubblicarla senza password, o sceglierne un\'altra in "Importazione dalle pagine", parte "Vecchi indirizzi".', 'trasparenza-pa' ), $sezione['titolo'] ),
					),
				);
			case 'senza_codice':
				return array(
					array(
						'classe' => 'trasparenza-pagina-iniziale-sezione',
						/* translators: 1: titolo della pagina, 2: codice breve. */
						'testo'  => sprintf( __( 'La pagina scelta per la sezione, "%1$s", non contiene più il codice breve %2$s: non mostra la sezione. Rimetterlo, o scegliere un\'altra pagina.', 'trasparenza-pa' ), $sezione['titolo'], '[' . PaginaPubblica::CODICE_BREVE . ']' ),
					),
				);
			case 'altro_titolo':
				$avvisi[] = array(
					'classe' => 'trasparenza-pagina-iniziale-titolo',
					/* translators: 1: titolo trovato, 2: nome voluto dalla legge, 3: grafia dell'ANAC. */
					'testo'  => sprintf( __( 'La pagina della sezione si chiama "%1$s": la legge vuole esattamente "%2$s" (art. 9, c. 1, del d.lgs. 33/2013), e l\'ANAC scrive anche "%3$s" (PNA 2025). Altre grafie no. Cambiare il titolo della pagina.', 'trasparenza-pa' ), $sezione['titolo'], Alberatura::NOME_SEZIONE, Alberatura::NOME_SEZIONE_ANAC ),
				);
				break;
		}

		$collegamento = self::avviso_collegamento( $sezione['pagina'] );

		if ( null !== $collegamento ) {
			$avvisi[] = $collegamento;
		}

		return $avvisi;
	}

	/**
	 * La frase sul collegamento dalla pagina iniziale, o nulla se va bene o non e controllato.
	 *
	 * @param int $pagina Pagina della sezione.
	 * @return array{classe: string, testo: string}|null
	 */
	private static function avviso_collegamento( int $pagina ): ?array {
		$esito = self::esito();

		if ( null === $esito ) {
			return null;
		}

		if ( is_wp_error( $esito ) ) {
			return array(
				'classe' => 'trasparenza-pagina-iniziale-illeggibile',
				'testo'  => __( 'L\'esito dell\'ultimo controllo del collegamento alla sezione dalla pagina iniziale non si è potuto leggere dalla banca dati. Riprovare fra qualche minuto, o premere "Controlla adesso" nella schermata "Mappa dei link".', 'trasparenza-pa' ),
			);
		}

		if ( ! self::attuale( $esito, $pagina ) ) {
			return array(
				'classe' => 'trasparenza-pagina-iniziale-da-ricontrollare',
				'testo'  => __( 'Dopo l\'ultimo controllo del collegamento dalla pagina iniziale sono cambiati la pagina della sezione o un indirizzo: il collegamento è da ricontrollare. Si ricontrolla da solo entro un giorno, o subito con "Controlla adesso" nella schermata "Mappa dei link".', 'trasparenza-pa' ),
			);
		}

		$rimedio = sprintf(
			/* translators: %s: codice breve. */
			__( 'Per rimediare senza toccare il tema basta mettere il codice breve %s, con il blocco "Codice breve", nel piè di pagina, dove lo consiglia il modello dei siti dei Comuni, o nella pagina iniziale.', 'trasparenza-pa' ),
			'[' . self::CODICE_BREVE . ']'
		);
		$quando = (string) wp_date( 'd/m/Y H:i', $esito['quando'] );

		switch ( $esito['stato'] ) {
			case 'manca':
				return array(
					'classe' => 'trasparenza-pagina-iniziale-manca',
					/* translators: 1: data e ora, 2: nome della sezione, 3: rimedio. */
					'testo'  => sprintf( __( 'Il controllo del %1$s non ha trovato nella pagina iniziale un collegamento alla sezione con il testo "%2$s", che la legge vuole (art. 9, c. 1, del d.lgs. 33/2013). %3$s', 'trasparenza-pa' ), $quando, Alberatura::NOME_SEZIONE, $rimedio ),
				);
			case 'altro_testo':
				return array(
					'classe' => 'trasparenza-pagina-iniziale-altro-testo',
					/* translators: 1: data e ora, 2: testo trovato, 3: nome della sezione, 4: grafia dell'ANAC, 5: rimedio. */
					'testo'  => sprintf( __( 'Il controllo del %1$s ha trovato nella pagina iniziale un collegamento alla sezione con il testo "%2$s": la legge vuole esattamente "%3$s", e l\'ANAC scrive anche "%4$s". Cambiare il testo del collegamento. %5$s', 'trasparenza-pa' ), $quando, (string) $esito['trovato'], Alberatura::NOME_SEZIONE, Alberatura::NOME_SEZIONE_ANAC, $rimedio ),
				);
			case 'non_verificabile':
				return array(
					'classe' => 'trasparenza-pagina-iniziale-non-verificabile',
					/* translators: 1: data e ora, 2: motivo, 3: nome della sezione. */
					'testo'  => sprintf( __( 'Il controllo del %1$s non ha potuto verificare il collegamento alla sezione dalla pagina iniziale: %2$s. Aprire la pagina iniziale da un browser e cercare il collegamento "%3$s".', 'trasparenza-pa' ), $quando, self::spiega( $esito ), Alberatura::NOME_SEZIONE ),
				);
			default:
				return null;
		}
	}

	/**
	 * Il motivo di un esito non verificabile, in parole.
	 *
	 * @param array<string, mixed> $esito Esito.
	 * @return string
	 */
	public static function spiega( array $esito ): string {
		$dettaglio = (string) ( $esito['dettaglio'] ?? '' );

		switch ( $esito['motivo'] ?? '' ) {
			case 'rinvio':
				/* translators: %s: codice e destinazione. */
				return sprintf( __( 'la pagina iniziale rinvia a un altro indirizzo (%s)', 'trasparenza-pa' ), $dettaglio );
			case 'codice':
				/* translators: %s: codice della risposta. */
				return sprintf( __( 'la pagina iniziale risponde con il codice %s invece di 200', 'trasparenza-pa' ), $dettaglio );
			case 'sezione_illeggibile':
				return __( 'la pagina della sezione non si è potuta leggere dalla banca dati', 'trasparenza-pa' );
			case 'vuota':
				return __( 'la pagina iniziale risponde senza contenuto', 'trasparenza-pa' );
			case 'lettore':
				return __( 'la pagina iniziale non si è potuta leggere: al server manca il lettore dell\'HTML di PHP (estensione dom) o la pagina è illeggibile', 'trasparenza-pa' );
			case 'troncata':
				/* translators: %s: quanto e stato letto. */
				return sprintf( __( 'la pagina iniziale è troppo lunga e il collegamento non è nella parte letta (%s)', 'trasparenza-pa' ), $dettaglio );
			default:
				/* translators: %s: motivo riportato da WordPress. */
				return sprintf( __( 'il sito non è riuscito a chiedere la pagina iniziale a se stesso (%s)', 'trasparenza-pa' ), $dettaglio );
		}
	}

	/**
	 * Avvisi in bacheca, solo a chi amministra la sezione.
	 */
	public static function mostra_avvisi(): void {
		if ( ! current_user_can( Permessi::AMMINISTRAZIONE ) || ! Avvio::registrata() ) {
			return;
		}

		foreach ( self::avvisi( true ) as $avviso ) {
			printf( '<div class="notice notice-warning %s"><p>%s</p></div>', esc_attr( $avviso['classe'] ), esc_html( $avviso['testo'] ) );
		}
	}

	/**
	 * La parte della schermata "Mappa dei link": esito del collegamento.
	 *
	 * @return string
	 */
	public static function riquadro(): string {
		$html  = '<h2>' . esc_html__( 'Nome della sezione e collegamento dalla pagina iniziale', 'trasparenza-pa' ) . '</h2>';
		$html .= '<p>' . esc_html(
			sprintf(
				/* translators: 1: nome della sezione, 2: codice breve. */
				__( 'La legge vuole nella pagina iniziale una sezione denominata "%1$s". Il pulsante "Controlla adesso" qui sotto, e il controllo di ogni giorno, chiedono anche la pagina iniziale e cercano un collegamento alla pagina della sezione con quel testo, dovunque sia. È un indizio: una pagina iniziale costruita dal browser con uno script può sfuggire. Il codice breve %2$s stampa il collegamento giusto, da mettere nel piè di pagina.', 'trasparenza-pa' ),
				Alberatura::NOME_SEZIONE,
				'[' . self::CODICE_BREVE . ']'
			)
		) . '</p>';

		$sezione = self::sezione();
		$esito   = self::esito();

		if ( 'buona' === $sezione['stato'] && null !== $esito && ! is_wp_error( $esito ) && self::attuale( $esito, $sezione['pagina'] ) ) {
			$frase = self::frase( $esito );
		} elseif ( 'buona' === $sezione['stato'] && null === $esito ) {
			$frase = __( 'Nessun controllo del collegamento fatto finora.', 'trasparenza-pa' );
		} else {
			$frase = '';
		}

		if ( '' !== $frase ) {
			$html .= '<p class="trasparenza-pagina-iniziale-esito">' . esc_html( $frase ) . '</p>';
		}

		foreach ( self::avvisi() as $avviso ) {
			$html .= '<p class="' . esc_attr( $avviso['classe'] ) . '">' . esc_html( $avviso['testo'] ) . '</p>';
		}

		return $html;
	}

	/**
	 * La frase di un esito buono o senza controllo da fare.
	 *
	 * @param array<string, mixed> $esito Esito.
	 * @return string
	 */
	private static function frase( array $esito ): string {
		$quando = (string) wp_date( 'd/m/Y H:i', (int) $esito['quando'] );

		switch ( $esito['stato'] ) {
			case 'presente':
				/* translators: %s: data e ora. */
				return sprintf( __( 'Ultimo controllo il %s: la pagina iniziale ha il collegamento alla sezione con il testo giusto.', 'trasparenza-pa' ), $quando );
			case 'sezione_in_home':
				return __( 'La pagina della sezione è la pagina iniziale del sito: il collegamento non serve, resta solo il controllo del nome.', 'trasparenza-pa' );
			default:
				return '';
		}
	}
}
