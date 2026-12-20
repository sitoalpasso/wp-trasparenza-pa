# Accesso libero in HTTPS a pagine e file della sezione

Scheda dei requisiti, 20 dicembre 2026, scritta prima delle prove e del codice. Quarto
passo del punto 2 del [piano](piano-requisiti-aperti.md): TRASP-24. Righe nuove da T-209.

## 1. Il problema, in parole semplici

La sezione e i suoi file devono arrivare a chiunque li chieda: un cittadino, un motore di
ricerca, la piattaforma dell'Autorità. Per i file la Guida chiede anche un collegamento
sicuro (HTTPS, il lucchetto nel browser).

Il plugin scrive pagine e file corretti, ma non decide come il server li consegna. Il
server può mettere una password davanti al sito, chiedere un controllo "non sono un
robot", bloccare i programmi automatici, o rispondere ancora senza HTTPS. Sono scelte
fatte fuori da WordPress, spesso dimenticate (per esempio la password messa su una copia
di prova). Chi amministra il sito oggi non ha modo di accorgersene dalla bacheca.

In più, un programma che legge i file da un altro sito (per esempio una pagina di
controllo nel browser) può essere fermato dal browser stesso se il file non dice
esplicitamente che può essere letto da altri siti (CORS).

## 2. Requisiti e vincoli

### Requisiti (da dove vengono)

| # | Requisito | Fonte | Come è stata letta | Obbligo o consiglio |
|---|---|---|---|---|
| R1 | Nessun filtro né altra soluzione tecnica che impedisca ai motori di ricerca di indicizzare e cercare nella sezione | d.lgs. 33/2013, art. 9, c. 1 | riletto su Normattiva il 20/12/2026 | obbligo |
| R2 | Accesso libero, non condizionato a registrazioni, autenticazioni o identificazioni | Guida ANAC, pagina "Amministrazione trasparente" (aggiornata al 18/09/2026) | riletta il 20/12/2026 | obbligo (la Guida riprende l'art. 2-bis e le linee guida) |
| R3 | Ogni file pubblicato e disponibile tramite un indirizzo HTTPS accessibile pubblicamente | stessa pagina, "Raggiungibilità della risorsa" e "Protocollo di esposizione" | riletta il 20/12/2026 | obbligo per i file della Guida |
| R4 | Intestazioni HTTP che permettono la lettura da altri siti (CORS) "se necessario" | stessa pagina, "Protocollo di esposizione" | riletta il 20/12/2026 | consiglio |

### Vincoli

- **Il plugin non governa il server.** Il certificato HTTPS, una password sulla
  cartella, un firewall o un controllo anti robot si configurano fuori da WordPress: il
  plugin può solo accorgersene e dirlo.
- **Il controllo dal server stesso è un indizio, non una prova.** Una richiesta fatta dal
  sito a se stesso non vede i blocchi che il fornitore mette solo verso l'esterno (per
  esempio per paese o per indirizzo). Va detto chiaramente.
- **La conformità non dipende dal controllo.** Se il controllo non gira, le pagine e i
  file restano quelli di prima; il controllo serve solo ad avvisare (regola del
  repository: nessuna funzione assume che un compito pianificato sia stato eseguito).
- **Sicurezza.** Le richieste partono solo verso gli indirizzi del sito (quelli della
  mappa dei link), con tempo massimo e senza seguire i rinvii verso altri siti. La
  schermata e il pulsante chiedono il permesso della sezione e il nonce.
- **Nessuna costante d'ente.** Gli indirizzi vengono dalla mappa dei link, cioè dalla
  pagina della sezione scelta dall'ente.

## 3. Le scelte

### Già decise dal piano

- **S1. Avviso se il sito non è in HTTPS**: se l'indirizzo del sito impostato in
  WordPress comincia con `http://`, la bacheca lo dice, perché pagine, file e mappa dei
  link escono con quell'indirizzo.

### Proposte (da confermare)

- **P1. Un controllo degli indirizzi della mappa dei link.** Il sito chiede a se stesso,
  come un visitatore anonimo, la mappa e ogni indirizzo che contiene (circa 80). Per
  ciascuno guarda che: l'indirizzo sia HTTPS; la risposta sia "trovato" (codice 200)
  subito, senza rinvii a una pagina di accesso; non chieda una password (codice 401) e
  non rifiuti (403, 429, 503); non porti un'intestazione che vieta l'indicizzazione. Se
  la richiesta a se stesso non riesce del tutto, l'esito è "non verificabile", non
  "guasto", e lo si dice.
- **P2. Quando gira.** Con il pulsante "Controlla adesso" nella schermata "Mappa dei
  link", e da solo una volta al giorno. L'ultimo esito resta in una sola opzione (data,
  indirizzi con problemi e motivo) e, se c'è un problema, compare un avviso in bacheca
  con il collegamento alla schermata. Decisione chiesta ad Andrea.
- **P3. Lettura da altri siti (CORS).** I file dei dati (JSON e CSV) e la mappa dei link
  escono con l'intestazione `Access-Control-Allow-Origin: *`: sono dati pubblici, in sola
  lettura, senza credenziali, quindi permettere la lettura da altri siti non espone
  niente. Le pagine HTML non cambiano. Decisione chiesta ad Andrea, perché è un consiglio
  della Guida e non un obbligo.
- **P4. Niente rinvio automatico da HTTP a HTTPS fatto dal plugin.** È compito del server
  (o delle impostazioni di WordPress); un rinvio fatto dal plugin solo per le sue pagine
  lascerebbe il resto del sito diverso. Il controllo lo segnala.

## 4. Cosa resta fuori

- Il controllo da fuori (da un altro server): il plugin non lo può fare. La schermata
  suggerisce di provare la mappa da un browser fuori dalla rete dell'ente.
- La configurazione del server (certificato, password, firewall).

## 5. Prove previste (righe T-209 e seguenti)

- Sito in `http://`: avviso; in `https://`: niente avviso.
- Controllo su risposte finte: tutto 200 in HTTPS, esito buono; un indirizzo con 401,
  uno con 403, uno con rinvio alla pagina di accesso, uno con `noindex`, uno in `http://`:
  ciascuno nell'esito con il suo motivo e avviso in bacheca; richiesta a se stesso che
  non riesce: "non verificabile".
- Richieste solo verso gli indirizzi della mappa, con tempo massimo e senza rinvii.
- Pulsante: permesso e nonce; giro giornaliero registrato e tolto alla disattivazione.
- Con P3: l'intestazione sui file JSON, CSV e sulla mappa, non sulle pagine.

## 6. Com'è andata

- **Decisioni di Andrea, 20/12/2026.** Lettura da altri siti solo sui file dei dati e
  sulla mappa; controllo con il pulsante e ogni giorno; le altre scelte come proposte.
- **Dove sta.** Classe `ControlloAccesso`; il riquadro con esito e pulsante sta nella
  schermata "Mappa dei link". L'esito è un'opzione sola, riscritta a ogni controllo.
- **Le richieste.** `wp_safe_remote_get` solo verso il nome del sito, solo in HTTPS, senza
  credenziali, con 5 secondi per richiesta, senza seguire rinvii e leggendo al massimo
  64 KB; tutto il controllo dura al massimo un minuto, poi gli indirizzi restanti restano
  "non controllati". In revisione: il minuto si accorcia al tempo massimo di PHP (che
  molti server tengono a 30 secondi e non lasciano allungare) meno l'ultima richiesta e
  10 secondi di margine, così il controllo non si ferma a metà senza salvare l'esito. Con il sito in `http://` non si chiede niente: ogni indirizzo è già
  uno scarto.
- **Gli esiti.** Buono; problemi (avviso in bacheca); incompleto (qualche richiesta non
  riuscita, nessun blocco: niente avviso); non verificabile (nessuna risposta, o mappa che
  non esce). Le richieste non riuscite non fanno avviso perché sul server succedono per
  motivi che non toccano chi legge (il sito che non raggiunge il proprio nome).
- **Avvisi.** Come per la mappa, solo con la pagina della sezione scelta: prima non esce
  niente da leggere, e le prove di avvio vogliono un avvio senza avvisi. Nella schermata
  un esito di più di due giorni fa dice che il compito giornaliero potrebbe essere fermo.
- **Revisione, giro 1 di Codex.** Un esito che non si legge dalla banca dati, o scritto
  male, non sembra più "nessun controllo": bacheca e schermata dicono che non si è potuto
  leggere. I file e la mappa escono da un solo punto (`DatiPubblici::manda`), che conserva
  le intestazioni mandate: la prova T-213 ora le guarda sulla risposta vera.
- **Revisione, giro 2 di Codex.** Lo schema del sito si legge dall'opzione `home` e non
  da `home_url()`, che in una richiesta in HTTPS (bacheca con il certificato solo
  sull'amministrazione) scrive https anche con il sito pubblico in http: avviso e pulsante
  danno lo stesso esito del compito giornaliero.
- **Compito giornaliero.** Pianificato all'avvio della sezione, una volta sola, tolto alla
  disattivazione del componente.
- **Versione** 0.6.0-alpha.
- **Prove di rottura.** 31 rotture (20 al primo giro, 11 in revisione) del codice nuovo, tutte prese, al primo giro dopo due prove in più
  (cookie di chi preme il pulsante; compito già in coda con un altro orario).
