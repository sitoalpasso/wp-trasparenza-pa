<?php
/**
 * Gli indirizzi dei file sotto la voce dell'albero, con il parametro come ripiego.
 *
 * Righe di collaudo T-200.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa;

defined( 'ABSPATH' ) || exit;

/**
 * L'indirizzo consigliato dalla Guida dell'Autorita: pagina della sezione,
 * voci dell'albero, nome del file.
 *
 * Una regola di riscrittura per ogni voce dell'albero che ha file, solo per
 * nomi di file con la forma giusta. Le regole si ricalcolano a ogni
 * richiesta e si scrivono solo quando cambiano: all'attivazione, al cambio
 * della pagina della sezione o del suo percorso, al cambio dell'albero.
 * Senza indirizzi "belli", senza pagina della sezione, o se una pagina
 * occupa gia l'indirizzo, resta il parametro, che porta allo stesso file.
 * Fuori dalle condizioni, "non trovato" come per il parametro del numero.
 */
final class IndirizziFile {

	/**
	 * Parametro con la voce dell'albero.
	 */
	const PARAMETRO_VOCE = 'trasparenza_file';

	/**
	 * Parametro con il nome del file.
	 */
	const PARAMETRO_NOME = 'trasparenza_nome';

	/**
	 * Opzione con la firma delle regole scritte.
	 */
	const OPZIONE = 'trasparenza_pa_regole_file';

	/**
	 * Regole della richiesta, per voce dell'albero: percorso e espressione.
	 *
	 * @var array<string, array{percorso: string, regola: string}>
	 */
	private static $regole = array();

	/**
	 * Voci dell'albero lasciate al parametro perche l'indirizzo e occupato.
	 *
	 * @var array<int, string>
	 */
	private static $occupate = array();

	/**
	 * Aggancia regole, parametri, consegna e avviso.
	 */
	public static function aggancia(): void {
		add_action( 'init', array( self::class, 'da_init' ), 20 );
		add_action( 'wp_loaded', array( self::class, 'da_wp_loaded' ) );
		add_filter( 'query_vars', array( self::class, 'da_query_vars' ) );
		add_action( 'template_redirect', array( self::class, 'da_template_redirect' ), 1 );
		add_action( 'admin_notices', array( self::class, 'mostra_avvisi' ) );
		add_action( 'admin_notices', array( NomiFile::class, 'mostra_avvisi' ) );
	}

	/**
	 * Aggancio a `init`, dopo l'albero: calcola e aggiunge le regole.
	 */
	public static function da_init(): void {
		self::calcola();

		foreach ( self::$regole as $nodo => $regola ) {
			add_rewrite_rule( $regola['regola'], 'index.php?' . self::PARAMETRO_VOCE . '=' . $nodo . '&' . self::PARAMETRO_NOME . '=$matches[1]', 'top' );
		}
	}

	/**
	 * Aggancio a `wp_loaded`, dopo le regole di tutti: riscrive l'elenco delle regole se le nostre sono cambiate.
	 */
	public static function da_wp_loaded(): void {
		if ( get_option( self::OPZIONE ) === self::firma() ) {
			return;
		}

		flush_rewrite_rules( false );
		update_option( self::OPZIONE, self::firma(), true );
	}

	/**
	 * Calcola le regole della richiesta.
	 *
	 * @internal Le prove lo chiamano dopo aver cambiato pagina, albero o indirizzi.
	 */
	public static function calcola(): void {
		self::$regole   = array();
		self::$occupate = array();

		$regole = NomiFile::caricate();
		$albero = PaginaPubblica::albero();
		$pagina = VecchiIndirizzi::sezione();

		// Con gli indirizzi che passano da index.php la regola non basta: resta il parametro.
		if ( '' === (string) get_option( 'permalink_structure' ) || $GLOBALS['wp_rewrite']->using_index_permalinks() || is_wp_error( $regole ) || null === $albero || null === $pagina ) {
			return;
		}

		$base = trim( (string) get_page_uri( $pagina ), '/' );
		$nomi = array();
		$nodi = array();
		$csv  = ModelliCsv::caricati();

		foreach ( $regole->obblighi() as $obbligo ) {
			foreach ( $regole->voci_obbligo( $obbligo ) as $nodo ) {
				$nodi[ $nodo ]   = true;
				$nomi[ $nodo ][] = NomiFile::nome( (string) $regole->nome_obbligo( $obbligo ), null, null, 'json' );
			}
		}

		foreach ( $csv->identificativi() as $id ) {
			$nodo = $regole->voce_csv( $id );
			$nome = $regole->nome_csv( $id );

			if ( null !== $nodo && null !== $nome ) {
				$nodi[ $nodo ]   = true;
				$nomi[ $nodo ][] = NomiFile::nome( $nome, null, null, 'csv' );
			}
		}

		foreach ( array_keys( $nodi ) as $nodo ) {
			$modulo = $albero->modulo( $nodo );

			if ( null === $modulo || '' === $base ) {
				continue;
			}

			$passi    = array_slice( $albero->percorso( $nodo ), 1 );
			$percorso = $base . '/' . implode( '/', $passi );

			if ( self::occupato( $percorso, $nomi[ $nodo ] ) ) {
				self::$occupate[] = $nodo;
				continue;
			}

			self::$regole[ $nodo ] = array(
				'percorso' => $percorso,
				'regola'   => '^' . preg_quote( $percorso, '#' ) . '/([a-z0-9.-]+\.(?:json|csv))/?$',
			);
		}
	}

	/**
	 * Se una pagina o un allegato del sito risponde gia a uno degli indirizzi fissi di una voce.
	 *
	 * @param string             $percorso Percorso della voce.
	 * @param array<int, string> $nomi     Nomi dell'ultima versione.
	 * @return bool
	 */
	private static function occupato( string $percorso, array $nomi ): bool {
		// Il nome di una pagina salvata non tiene punti (diventano trattini), quindi qui di
		// solito non si trova nulla: il controllo resta per i nomi scritti a mano nella banca dati.
		foreach ( $nomi as $nome ) {
			if ( null !== get_page_by_path( $percorso . '/' . $nome, OBJECT, array( 'page', 'attachment' ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * La firma delle regole di adesso.
	 *
	 * @return string
	 */
	public static function firma(): string {
		return hash( 'sha256', (string) wp_json_encode( self::$regole ) );
	}

	/**
	 * Le regole della richiesta.
	 *
	 * @return array<string, array{percorso: string, regola: string}>
	 */
	public static function regole(): array {
		return self::$regole;
	}

	/**
	 * L'indirizzo di un file: sotto la voce se la regola c'e ed e scritta, altrimenti con i parametri.
	 *
	 * @param string $nodo Voce dell'albero.
	 * @param string $nome Nome del file.
	 * @return string
	 */
	public static function indirizzo( string $nodo, string $nome ): string {
		if ( isset( self::$regole[ $nodo ] ) && get_option( self::OPZIONE ) === self::firma() ) {
			return home_url( '/' . self::$regole[ $nodo ]['percorso'] . '/' . $nome );
		}

		return add_query_arg(
			array(
				self::PARAMETRO_VOCE => $nodo,
				self::PARAMETRO_NOME => $nome,
			),
			home_url( '/' )
		);
	}

	/**
	 * Aggancio a `query_vars`.
	 *
	 * @param mixed $variabili Parametri pubblici.
	 * @return array<int, string>
	 */
	public static function da_query_vars( $variabili ): array {
		$variabili   = is_array( $variabili ) ? $variabili : array();
		$variabili[] = self::PARAMETRO_VOCE;
		$variabili[] = self::PARAMETRO_NOME;

		return $variabili;
	}

	/**
	 * Il file chiesto dalla richiesta, o nullo; falso se la richiesta non chiede un file.
	 *
	 * @return array{nome: string, corpo: string, tipo: string}|null|false
	 */
	public static function chiesto() {
		$nodo = get_query_var( self::PARAMETRO_VOCE );
		$nome = get_query_var( self::PARAMETRO_NOME );

		if ( ( '' === $nodo || null === $nodo ) && ( '' === $nome || null === $nome ) ) {
			return false;
		}

		return FilePubblici::consegna( $nodo, $nome );
	}

	/**
	 * Aggancio a `template_redirect`: consegna il file, o risponde "non trovato".
	 */
	public static function da_template_redirect(): void {
		$consegna = self::chiesto();

		if ( false === $consegna ) {
			return;
		}

		DatiPubblici::servi( $consegna );
	}

	/**
	 * Avviso a chi amministra per le voci lasciate al parametro.
	 */
	public static function mostra_avvisi(): void {
		if ( array() === self::$occupate || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		printf(
			'<div class="notice notice-warning trasparenza-indirizzi-occupati"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: 1: nome del componente, 2: voci dell'albero. */
					__( '%1$s: una pagina del sito occupa già l\'indirizzo dei file di queste voci, che restano scaricabili con l\'indirizzo a parametri: %2$s. Per avere l\'indirizzo consigliato, spostare o rinominare quella pagina.', 'trasparenza-pa' ),
					NOME,
					implode( ', ', self::$occupate )
				)
			)
		);
	}
}
