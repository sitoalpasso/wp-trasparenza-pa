# Mappa dei link della sezione (at_map) e riga ATmap nel robots

Scheda dei requisiti, 20 dicembre 2026, scritta prima delle prove e del codice. Terzo
passo del punto 2 del [piano](piano-requisiti-aperti.md): TRASP-22 e TRASP-23. Righe
nuove da T-203.

## 1. Il problema, in parole semplici

La sezione "Amministrazione trasparente" è un albero di circa novanta voci. Chi la
controlla in automatico (l'Autorità con la sua piattaforma, un programma di verifica, un
motore di ricerca) oggi deve indovinare dove sta ogni voce: ogni sito la costruisce a modo
suo, con indirizzi diversi.

L'Autorità propone una soluzione semplice: un file, sempre con lo stesso nome
(`at_map.json`), che elenca le voci con il loro indirizzo. Per esempio "la voce
Consulenti e collaboratori sta a questo indirizzo". Chi legge il file sa subito dove
guardare, senza girare per il sito. Una riga facoltativa nel file `robots.txt` dice dove
trovarlo.

Il plugin conosce già l'albero e l'indirizzo di ogni voce: può scrivere il file da solo e
tenerlo aggiornato da solo, senza lavoro in più per chi redige.

C'è però una complicazione scoperta rileggendo la Guida oggi: l'Autorità ha pubblicato una
**versione nuova del modello (2.0)**, con nomi delle voci in parte diversi da quelli che il
plugin usa dal modello di prima. Il file va scritto con i nomi nuovi.

## 2. Requisiti e vincoli

### Requisiti (da dove vengono)

| # | Requisito | Fonte | Come è stata letta | Obbligo o consiglio |
|---|---|---|---|---|
| R1 | Un file che associa a ogni voce della sezione il suo indirizzo, con l'identificativo della voce | Guida ANAC, "La mappa dei link della sezione AT" | riletta il 20/12/2026 (pagina aggiornata al 18/09/2026) | consiglio ("potrebbero implementare") |
| R2 | Il file si chiama `at_map`, in JSON o XML, valido contro lo schema dell'Autorità | stessa pagina | riletta | se lo si pubblica, la forma è questa |
| R3 | Il file è raggiungibile con un collegamento diretto, "tipicamente" `https://www.[dominio]/at_map.json` | stessa pagina | riletta | consiglio sul posto, obbligo l'accesso diretto |
| R4 | La riga `ATmap: <indirizzo assoluto>` nel `robots.txt` | stessa pagina ("si suggerisce") | riletta | consiglio |
| R5 | Accesso libero, senza registrazione, raggiungibile dai motori di ricerca | stessa Guida, sezione "La sezione Amministrazione Trasparente"; d.lgs. 33/2013 art. 9 | Guida riletta; articolo citato a memoria | obbligo |

### Vincoli dello schema 2.0 (scaricato e provato il 20/12/2026)

Schema `urlmap-v2.0.schema.json` (impronta SHA-256 che comincia con `ac7f6ea63139fac6`) e
modello per le pubbliche amministrazioni `urlmap-c1.v2.0.json` (`d13883ca8c93be34`), dalla
cartella `help/trasparenza/sitemap/` della Guida. Provati con un validatore JSON Schema:

- **V1. Tutte le 75 voci del modello sono obbligatorie.** Lo schema elenca per le
  pubbliche amministrazioni 75 voci più `$schema` e `data_ultima_modifica`, e le chiede
  tutte: senza anche una sola il file non è valido.
- **V2. Nessuna chiave in più.** Le voci dell'albero che il modello non ha (per esempio
  "Piano della Performance", "Burocrazia zero", "Benessere organizzativo") non possono
  comparire.
- **V3. I nomi nuovi non coincidono con quelli dell'albero.** Dieci voci hanno un nome
  diverso; in un caso lo stesso nome indica un'altra voce: nel modello 2.0
  `nuclei_di_valutazione` sono i nuclei per gli investimenti pubblici, mentre nell'albero è
  la voce degli organismi di valutazione dei controlli (che nel 2.0 si chiama
  `organismi_indipendenti_valutazione`). Copiare i nomi dell'albero darebbe un file
  sbagliato.
- **V4. La voce dell'art. 23-bis ora è ammessa.** "Controlli sulle attività economiche"
  (`controlli_attivita_economiche`) è fra le voci previste dallo schema 2.0: obbligatoria
  per gli ordini, facoltativa per le pubbliche amministrazioni (il file resta valido con
  o senza, provato). Il rischio scritto nel piano ("resta fuori finché lo
  schema non lo prevede") è superato.
- **V5. Attenzione alle voci degli altri soggetti.** Lo schema ha quattro varianti
  (pubbliche amministrazioni, enti del comma 2, del comma 3, ordini professionali) e il
  file deve corrispondere a una sola. Aggiungere `IBAN_e_pagamenti_informatici` (voce della
  variante del comma 3) rende il file valido per due varianti, e quindi non valido.
- **V6. La data** `data_ultima_modifica` è nella forma GG/MM/AAAA; gli indirizzi
  cominciano con `http://` o `https://`.

### Vincoli del plugin

- Gli identificativi dell'albero restano quelli di oggi: stanno negli indirizzi delle
  pagine e dei file, e cambiarli romperebbe i collegamenti già dati.
- I nomi dei campi degli schemi non stanno nel PHP (riga T-32): la corrispondenza fra
  voci dell'albero e nomi del modello è un file di dati, con la fonte.
- Lo schema dell'Autorità entra nel plugin come file di dati, con la fonte, e il file
  generato si controlla con lo stesso validatore degli schemi dei dati.
- Nessuna costante d'ente: l'indirizzo di ogni voce viene dalla pagina della sezione
  scelta dall'ente.

## 3. Le scelte

### Già decise (dal piano approvato o dalla norma)

- **S1. Il file si scrive da solo**, a ogni richiesta, dall'albero e dalla pagina della
  sezione: nessun compito pianificato, sempre allineato (regola "proprietà del dato
  letto").
- **S2. La riga ATmap nel robots solo se l'ente la accende** (piano, TRASP-23): spenta
  all'inizio, con una casella nelle impostazioni. Se il sito ha un `robots.txt` scritto
  a mano sul server, il plugin non lo può toccare e lo dice in bacheca, con la riga da
  copiare.
- **S3. L'indirizzo di ogni voce è la sua pagina nella sezione**, quella che il plugin già
  mostra (con il nome, la dicitura e i contenuti, o il rinvio). Anche una voce "non
  applicabile" ha la sua pagina con la dicitura: va nel file come le altre.

### Proposte (da confermare)

- **P1. Un file di corrispondenza nomi**: per ciascuna delle 75 voci del modello 2.0, la
  voce dell'albero da cui prendere l'indirizzo. Per 64 il nome è uguale e indica la stessa voce; per le altre undici:

  | Voce del modello 2.0 | Voce dell'albero |
  |---|---|
  | `titolari_incarichi_politici` | Titolari di incarichi politici, di amministrazione, di direzione o di governo |
  | `sanzioni_mancata_comunicazione_dati_org` | Sanzioni per mancata comunicazione dei dati (sotto Organizzazione) |
  | `sanzioni_mancata_comunicazione_dati_pers` | Sanzioni per mancata comunicazione dei dati (sotto Personale) |
  | `personale_non_indeterminato` | Personale non a tempo indeterminato |
  | `dichiarazioni_sostitutive` | Dichiarazioni sostitutive e acquisizione d'ufficio dei dati |
  | `piano_indicatori_e_bilancio` | Piano degli indicatori e dei risultati attesi di bilancio |
  | `organismi_indipendenti_valutazione` | Organismi indipendenti di valutazione, nuclei di valutazione o altri organismi con funzioni analoghe (sotto Controlli e rilievi) |
  | `nuclei_di_valutazione` | Nuclei di valutazione e verifica degli investimenti pubblici (sotto Opere pubbliche) |
  | `pagamenti_informatici` | IBAN e pagamenti informatici |
  | `piao_yyyy` | Piano triennale per la prevenzione della corruzione e della trasparenza (sotto Disposizioni generali: per le pubbliche amministrazioni oggi è parte del PIAO) |
  | `titolari_incarichi_dirigenziali` | **una delle due voci dell'albero**: "Titolari di incarichi dirigenziali amministrativi di vertice" o "Titolari di incarichi dirigenziali (dirigenti non generali)". Il modello per le pubbliche amministrazioni ne ha una sola, e le altre varianti non aiutano: per gli ordini la voce sta accanto a quella "di vertice" (quindi indica gli altri dirigenti), per le società controllate accanto a quella dei "non generali" (quindi indica i generali). Deciso da Andrea il 20/12/2026 (vale l'indicazione ANAC più recente, cioè il modello 2.0 con una sola voce): la voce dei dirigenti non generali, che nelle amministrazioni è il gruppo più numeroso; quella di vertice resta raggiungibile dalla pagina di Personale. |

  La chiave `piao_yyyy` si scrive così, alla lettera: lo schema non ammette l'anno al
  posto di `yyyy`.

- **P2. Il 23-bis dentro.** La voce c'è nell'albero (TRASP-04) e lo schema ora la ammette:
  il file la elenca.
- **P3. Solo JSON.** La Guida ammette JSON o XML, uno dei due basta. Il JSON si controlla
  con il validatore che il plugin ha già; l'XML chiederebbe un secondo formato da tenere
  allineato. Deciso da Andrea il 20/12/2026: solo JSON.
- **P4. L'indirizzo è `<sito>/at_map.json`**, nella cartella principale del sito
  WordPress, quando il sito ha gli indirizzi "belli" (permalink). Con gli indirizzi
  semplici il server non passa quel nome a WordPress: il file si serve da
  `<sito>/?trasparenza_at_map=1` e la bacheca suggerisce di accendere gli indirizzi belli.
  Se sul server c'è già un file `at_map.json` vero, vince quello: il plugin lo dice in
  bacheca.
- **P5. La data di ultima modifica** è il giorno in cui il contenuto della mappa è
  cambiato l'ultima volta (cambio della pagina della sezione, dell'albero o degli
  indirizzi): il plugin tiene l'impronta della mappa e la data in cui è cambiata.
- **P6. Il file si serve solo se è valido.** Prima di uscire si controlla contro lo
  schema: se non lo è (per esempio manca la pagina della sezione, o una voce del modello
  non ha corrispondenza nell'albero in uso) l'indirizzo risponde "non trovato" e la
  bacheca dice perché. Un file non valido verso l'Autorità è peggio di nessun file.
- **P7. Solo la variante per le pubbliche amministrazioni.** L'albero del plugin è quello
  delle pubbliche amministrazioni (art. 2-bis, comma 1). Le altre tre varianti
  (società ed enti controllati, enti del comma 3, ordini) restano fuori finché il plugin
  non ha i loro alberi.

## 4. Cosa resta fuori

- HTTPS e intestazioni per l'accesso da altri siti (CORS): passo 2d (TRASP-24).
- Il formato XML (P3, decisa).
- Le varianti per gli altri soggetti (P7).

## 5. Prove previste (righe T-203 e seguenti)

- Il file generato con l'albero e una pagina della sezione è valido contro lo schema 2.0
  e il modello per le pubbliche amministrazioni; ogni indirizzo risponde con la pagina
  della voce giusta (anche per le dieci voci con nome diverso, e per lo scambio dei
  nuclei di valutazione).
- Nessuna voce dell'albero fuori dal modello compare; la voce 23-bis sì.
- Senza pagina della sezione, o con una corrispondenza mancante, nessun file e avviso in
  bacheca; con indirizzi semplici, il parametro; con un `at_map.json` vero sul server,
  l'avviso.
- La data cambia solo quando cambia il contenuto.
- Riga ATmap: assente da spenta, presente e con l'indirizzo assoluto da accesa; con un
  `robots.txt` scritto a mano, l'avviso con la riga da copiare.
- I nomi del modello non compaiono nel PHP (T-32).

## 6. Com'è andata

- **Decisioni di Andrea, 20/12/2026.** Una sola voce per i dirigenti, come nel modello
  2.0 ("vale sempre la delibera ANAC più recente"): punta ai dirigenti non generali. Solo
  JSON. Le altre scelte come proposte.
- **Dove stanno i dati.** La corrispondenza è `dati/at-map/at-map.json`, con la fonte,
  il giorno di consultazione e l'impronta dello schema; lo schema ufficiale è accanto,
  `dati/at-map/urlmap-v2.0.schema.json`, e si controlla byte per byte con l'impronta.
  Sta fuori da `schemas/`: quella cartella è degli schemi dei dati su modulo, e i nomi
  delle voci della mappa (parole come "personale" o "bilanci") renderebbero la prova
  T-32 una proibizione di parole comuni nel PHP. I nomi del modello restano comunque solo
  nei file di dati.
- **Controllo.** Il file esce solo se il validatore degli schemi lo accetta, con lo
  schema dei campi comuni già nel plugin. Il file generato è stato riprovato anche con un
  validatore indipendente, fuori dal plugin: valido.
- **Schermata.** Sottovoce "Mappa dei link" nel menu della sezione: indirizzo, stato e
  casella della riga ATmap. La riga si aggiunge al robots.txt che WordPress costruisce;
  quello scritto a mano sul server non si tocca, e la bacheca dà la riga da copiare.
- **Revisione, giro 1 di Codex.** La data di ultima modifica si rilegge dopo averla
  scritta: se non è conservata la mappa non esce, perché il giorno dopo lo stesso
  contenuto avrebbe una data nuova. Il file vero `at_map.json`, e anche `robots.txt`, si
  cerca nella cartella che risponde all'indirizzo del sito, non sempre in quella di
  WordPress (classe `CartellaSito`, riga T-208).
- **Versione** 0.5.0-alpha.
- **Avvisi.** In bacheca solo i guasti veri; la pagina della sezione non ancora scelta la dice la schermata della mappa, non ogni pagina (le prove di avvio vogliono un avvio senza avvisi).
- **Prove di rottura.** 16 rotture del codice nuovo, tutte prese dopo due prove in più
  (registro che non accetta il cambio; schema cambiato di un solo carattere).
