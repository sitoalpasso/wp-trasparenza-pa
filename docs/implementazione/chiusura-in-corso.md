# Chiusura dei requisiti in corso (TRASP-02, 03, 08, 09, 10)

Passo 4d del piano (`piano-requisiti-aperti.md`). Scheda dei requisiti: il codice viene
dopo l'approvazione delle scelte.

## 1. Il problema

Cinque requisiti sono segnati "in corso": accesso senza autenticazione (TRASP-02),
indicizzazione consentita (TRASP-03), durata di cinque anni (TRASP-08), scaduto fuori
dalla sezione ma conservato (TRASP-09), data di ultimo aggiornamento (TRASP-10). Le prove
che li riguardano ci sono e sono verdi anche in CI (sulla cima di `main` girano verdi i
quattro controlli: due giri di prove, standard di codifica, `publiccode.yml`). Ma ogni
prova copre un pezzo: i contenuti delle voci, i dati su modulo, il registro degli accessi.
Nessuna prova passa da tutte le cose che la sezione mostra, quindi oggi non si può dire
"ogni pagina e ogni file della sezione" con una prova in mano.

Rileggendo le fonti è emerso anche un buco vero, non solo di prove: i riquadri che il
plugin compone dalle impostazioni (responsabile della trasparenza, istruzioni
dell'accesso civico, dichiarazione e obiettivi di accessibilità, frase del piano
adottato) non hanno una data di ultimo aggiornamento, e i loro cambi non entrano nella
data della voce. Una voce che contiene solo uno di questi riquadri oggi non mostra
nessuna data, e il PNA 2025 considera carente una sottosezione senza data.

## 2. Requisiti

| Requisito | Fonte | Come è stata letta | Obbligo o consiglio |
|---|---|---|---|
| Accesso libero, senza registrazioni, autenticazioni o identificazioni; nessun captcha | art. 9 c. 1 d.lgs. 33/2013; PNA 2025 parte speciale (delibera ANAC 19/2026) par. 2.1 e 2.5.5; Guida ANAC alla sezione (aggiornata al 18/09/2026) | riletti il 24/12 (Normattiva, PDF del PNA, Guida) | obbligo (TRASP-02) |
| Nessun filtro che impedisca l'indicizzazione: niente noindex, niente Disallow sui nodi della sezione | art. 9 c. 1; PNA 2025 par. 2.5.5 | riletti il 24/12 | obbligo (TRASP-03) |
| Dati sensibili e giudiziari esclusi dall'indicizzazione: gli enti "devono provvedere alla relativa deindicizzazione", per esempio con noindex; resi non intelligibili i dati personali non pertinenti e, se sensibili o giudiziari, quelli non indispensabili | art. 7-bis cc. 1 e 4 d.lgs. 33/2013; linee guida del Garante 243/2014 par. 8 | riletti il 24/12 | obbligo; c'è un caso, il dato sensibile o giudiziario indispensabile, che si pubblica senza indicizzarlo (vedi S3) |
| Cinque anni dal 1° gennaio dell'anno dopo l'obbligo, e comunque finché l'atto produce effetti; tre anni dalla cessazione per titolari e consulenti; dati patrimoniali fino alla cessazione | art. 8 c. 3; art. 14 c. 2; art. 15 c. 4 | riletti il 24/12 | obbligo (TRASP-08) |
| Termini più brevi fissati da ANAC | art. 8 c. 3-bis | riletto il 24/12; nel PNA 2025 e nella delibera 1310/2016 nessun caso fissato | nessun caso oggi |
| Dopo i termini il dato non resta nella sezione né in un archivio pubblico; si ottiene con l'accesso civico; conservarlo è opportuno | art. 8 c. 3 (testo dopo il d.lgs. 97/2016, che ha abrogato l'art. 9 c. 2 sull'archivio); delibera ANAC 1310/2016 par. 3; PNA 2025 par. 2.5.2 nota 80 | riletti il 24/12 (la 1310 da una copia pubblicata da un ente pubblico) | obbligo di toglierlo; consiglio di conservarlo (TRASP-09) |
| Ogni sottosezione riporta la data di ultimo aggiornamento, nella pagina della sottosezione | art. 8 cc. 1 e 2 e art. 6; PNA 2025 par. 2.5.2 e raccomandazione | riletti il 24/12 | obbligo (TRASP-10) |
| Per ogni contenuto, la data di prima pubblicazione distinta da quella dell'aggiornamento | delibera ANAC 1310/2016 par. 3, punto 2 | riletta il 24/12 | indicazione ANAC "quale regola generale"; il PNA 2025, più recente, chiede la sola data di ultimo aggiornamento e non la contraddice (vedi S6) |

Le linee guida del Garante del 2014 parlano ancora delle "sezioni di archivio": quella
parte segue l'art. 9 c. 2, abrogato nel 2016. Vale il testo di oggi dell'art. 8 c. 3.

Non rilette: delibera ANAC 50/2013 allegato 2, richiamata dalla 1310 (il sito risponde
403).

### Vincoli

- La scadenza è una proprietà del dato letto: le prove girano con il compito pianificato
  fermo.
- Una lettura fallita non mostra una voce vuota né una data falsa: mostra l'avviso dei
  contenuti non disponibili (come T-74).
- Le date nel fuso e nel formato del sito (`wp_timezone()`, formato di WordPress).
- Nessun campo degli schemi ANAC nel PHP (T-32).

## 3. Le scelte

- **S1. Un giro unico da visitatore anonimo (TRASP-02).** Una prova nuova che, con
  l'albero vero e un contenuto in ogni voce, visita da anonimo ogni pagina della
  sezione, comprese le voci assolte con un collegamento a un'altra parte del sito e
  quelle con un rinvio a una banca dati, e ogni cosa scaricabile che la sezione offre:
  documenti dei contenuti, dati su modulo in JSON e CSV, versioni precedenti, mappa dei
  link, registro degli accessi. Tutto risponde 200, senza rimandi alla pagina di accesso
  e senza campi di verifica (captcha). Rispetta: art. 9 c. 1, PNA par. 2.5.5.
- **S2. Un giro unico dei segnali ai motori (TRASP-03).** La stessa visita controlla che
  nessuna pagina e nessun file abbiano `noindex` nel meta robots o nell'intestazione
  `X-Robots-Tag`, che il robots.txt non chiuda la sezione e che la mappa del sito elenchi
  ogni voce. Rispetta: art. 9 c. 1, PNA par. 2.5.5.
- **S3. Dato sensibile o giudiziario indispensabile: decisione per Andrea.** L'art. 7-bis
  c. 4 chiede di oscurare i dati personali non pertinenti e, se sensibili o giudiziari,
  quelli non indispensabili. Resta quindi un caso, il dato sensibile o giudiziario
  indispensabile, che si pubblica ma non si deve far trovare ai motori (art. 7-bis c. 1,
  Garante par. 8). Oggi il plugin non lo permette. Due strade:
  - a) *limite dichiarato* (proposta): nessun interruttore. Nella scheda, nel README e
    nella guida si scrive che il plugin indicizza tutta la sezione, che i dati personali
    non pertinenti e i sensibili o giudiziari non indispensabili vanno resi non
    intelligibili prima di caricare (art. 7-bis c. 4), e che un dato sensibile o
    giudiziario indispensabile non va pubblicato con questo plugin finché il limite resta.
    Rispetta l'art. 9 c. 1 senza aprire una strada per chiudere la sezione ai motori.
  - b) *casella sul singolo contenuto*, con motivo obbligatorio e traccia nel registro.
    Problema tecnico: il testo del contenuto sta nella pagina della voce insieme agli
    altri, e un noindex sulla pagina chiuderebbe anche quelli. Il noindex si potrebbe
    mettere solo sui file del contenuto (`X-Robots-Tag` sul punto pubblico dei
    documenti), non sul testo: il testo del contenuto dovrebbe quindi restare senza
    dati sensibili, e il dato sensibile stare solo nel file.
- **S4. Durata e scaduti per ogni cosa mostrata (TRASP-08, TRASP-09).** Righe nuove solo
  dove manca la prova che un oggetto scaduto, con il compito fermo, sparisca da ogni
  strada e resti conservato: si fa una tabella "cosa la sezione mostra" per "scade e
  resta conservato", e si aggiunge una prova per ogni casella vuota. Il testo di
  TRASP-09 nel collaudo dice oggi "in archivio controllato": diventa "conservato, non
  pubblico, ottenibile con l'accesso civico", come scrive l'art. 8 c. 3 di oggi.
- **S5. La data della voce conta tutto ciò che la voce mostra (TRASP-10).**
  - *Riquadri delle impostazioni.* Ogni salvataggio delle impostazioni del responsabile,
    dell'accesso civico, dell'accessibilità e del piano adottato conserva l'istante del
    cambio, come già fa il registro degli accessi (T-119). Il riquadro mostra "Ultimo
    aggiornamento". Il riquadro dell'accesso civico mostra anche i recapiti del
    responsabile: la sua data è la più recente fra le due impostazioni.
  - *Rinvii alle banche dati.* Anche il salvataggio di un rinvio conserva l'istante del
    cambio; oggi c'è solo il giorno da cui l'ente rinvia, che è un'altra cosa.
  - *Registro degli accessi.* Ha già la sua data (T-120), ma non la passa alla voce né a
    quelle sopra: la passa.
  - *Regola comune*, la stessa dei collegamenti: ogni istante entra nella data della voce
    e di tutte quelle sopra solo finché la cosa si vede sulla pagina; se una lettura
    fallisce, la voce mostra l'avviso dei contenuti non disponibili (T-74) e nessuna data.
  - *Voci senza niente di visibile, o con la sola dicitura di obbligo non applicabile.*
    Restano senza data, come oggi (T-72): il PNA chiede la data alla sottosezione "in cui
    le informazioni sono pubblicate", e la dicitura non è un'informazione pubblicata. Il
    giorno in cui l'ente dichiara l'obbligo non applicabile non diventa una data di
    aggiornamento. È una scelta dichiarata.
  - *Impostazioni salvate prima di questo cambio.* L'istante si prende dall'ultima riga
    del registro delle operazioni per quell'azione. Se la lettura del registro fallisce,
    è un guasto: avviso dei contenuti non disponibili, non "data non nota". Se la riga non
    c'è, il riquadro si mostra senza data e in bacheca compare l'avviso "salvare di nuovo
    le impostazioni di ... per dare una data al riquadro", finché non si salva: una data
    non nota sul sito non soddisfa il PNA, e senza l'avviso resterebbe così per sempre.
  - Rispetta: art. 8, PNA par. 2.5.2. È codice nuovo, non solo prove.
- **S6. Prima pubblicazione accanto all'aggiornamento, per ogni contenuto.** Sotto ogni
  contenuto si scrive "Pubblicato in questa sezione il ..." e, se il giorno è diverso,
  "aggiornato il ...".
  - Per un contenuto la prima pubblicazione è la data di pubblicazione di WordPress, che
    resta quella della prima volta anche se il contenuto viene tolto e ripubblicato.
  - I contenuti importati dalle pagine del sito nascono in bozza e prendono la data del
    giorno in cui il redattore li pubblica. La data della pagina di partenza non si usa:
    una pagina del 2015 può contenere un file aggiunto nel 2024, e la data direbbe il
    falso; se poi la vecchia pagina viene cancellata dopo il trasloco, una data riletta
    da lì cambierebbe da sola. Per questo la scritta è "Pubblicato in questa sezione il
    ...": dice il vero per tutti i contenuti, importati compresi, senza un campo nuovo
    da compilare.
  - Per i dati su modulo la prima pubblicazione è la prima versione validata o, se la
    voce è uscita dopo, il giorno in cui è uscita. Conta solo un passaggio avvenuto
    davvero: la riga del registro si scrive prima dello stato e resta se lo stato non si
    scrive, quindi un passaggio vale se quello dopo parte dal suo stato di arrivo o, se è
    l'ultimo, se ha la firma dello stato di adesso. Se non si può provare, nessuna data
    di prima pubblicazione: meglio nessuna che una falsa.
  - "aggiornato il ..." si scrive solo se il giorno viene dopo la pubblicazione: un
    contenuto programmato si modifica prima di uscire, e la voce prende il giorno in cui
    esce.
  - Rispetta: delibera 1310/2016. È una indicazione ANAC del 2016 che il PNA 2025 non
    ripete: si può togliere.
- **S7. Gli altri "in corso" del piano.** `requisiti.md` segna ancora "in corso"
  TRASP-05, 06, 19 e 28, che il piano chiude con il punto 1 (PR #49..#53). Tutte le righe
  che il collaudo cita per loro sono "fatto" e verdi; il testo di TRASP-19 ("mancano i
  passaggi fra gli stati editoriali") è superato dalle righe T-177..T-181. Si segnano
  fatti in questa PR, con il testo di TRASP-19 aggiornato.

## 4. Le decisioni per Andrea

1. **S3**: dato sensibile o giudiziario indispensabile. Proposta: a) limite dichiarato.
2. **S5**: la data di ultimo aggiornamento conta i riquadri delle impostazioni, i rinvii
   e il registro degli accessi. Proposta: sì, perché senza una voce che contiene solo
   uno di questi è carente per il PNA 2025.
3. **S6**: mostrare anche la data di prima pubblicazione di ogni contenuto. Proposta: sì;
   è un consiglio, non un obbligo del PNA di oggi.
4. Le altre scelte (S1, S2, S4, S7) come proposte.

### Esito delle decisioni

Andrea, 24/12/2026: "Sì, come proposte" su S3 (limite dichiarato), S5 e S6; le altre
scelte come proposte.

## 5. Com'è andata

### La tabella di S4

Cosa la sezione mostra, e quale prova dice che scade con il compito pianificato fermo e
che resta conservato.

| Cosa si vede | Durata e scadenza (TRASP-08) | Fuori dalla sezione, compito fermo (TRASP-09) | Conservato, non cancellato (TRASP-09) |
|---|---|---|---|
| Contenuti delle voci e loro documenti | T-63..T-66, T-81..T-89 | T-71, T-79, T-156 | T-157, T-158 |
| Dati su modulo: pagina, JSON, CSV, versioni precedenti | T-191 | T-188, T-190, T-197, T-201 | **T-248, nuova** |
| Registro degli accessi | T-112 (cinque anni dalla decisione) | T-120 (le righe oltre i cinque anni non si mostrano) | le righe restano nell'impostazione (T-112) |
| Riquadri delle impostazioni, rinvii, collegamenti | non scadono: sono dichiarazioni di oggi, che l'ente cambia | non serve | non serve |

Una sola casella era vuota: il dato su modulo scaduto non aveva una prova che lo
dicesse conservato. La prova T-248 c'è e passa: non era un buco del codice, che conserva
i due tipi di contenuto della sezione, ma della prova.

### Il codice

- Nuova classe `Istanti`: opzione `trasparenza_pa_istanti` con il giorno dell'ultimo
  cambio per riquadro (responsabile, accesso civico, accessibilità, piano, rinvio di
  ogni voce), accanto all'impronta del valore a cui appartiene e al giorno del valore di
  prima. Si scrive **prima** dell'impostazione, e la pagina usa un giorno solo se
  l'impronta coincide con il valore che legge. Così regge i due guasti (T-244):
  - se il giorno non si scrive, il salvataggio si ferma e niente cambia: il valore nuovo
    non può uscire con la data del vecchio;
  - se il giorno si scrive e l'impostazione no, il valore rimasto coincide con l'impronta
    di prima e tiene la sua data.
- La riga del registro delle operazioni non fa da data. Si scrive prima del salvataggio
  e resta anche quando il salvataggio non riesce: direbbe un cambio che non è avvenuto.
  Per le impostazioni salvate prima di questa versione il riquadro non ha data, la
  bacheca lo dice e chiede di salvare di nuovo; il salvataggio senza cambi dà la data di
  oggi (T-243).
- Un'impostazione che non si legge è un errore, non un riquadro assente: la voce mostra
  l'avviso dei contenuti non disponibili e la bacheca dice che il controllo delle date
  non si è potuto fare (T-243). L'avviso lo vede chi gestisce la sezione, con il permesso
  della sezione, come gli altri promemoria: è chi deve salvare di nuovo.
- La pagina della sezione legge ogni impostazione una volta per le date, non una per voce
  (T-245); la memoria si svuota a ogni scrittura di un'opzione.
- Le condizioni di riutilizzo restano fuori: sono una nota d'uso uguale per ogni dato,
  non un'informazione pubblicata in una voce.
- Un salvataggio senza cambi non sposta una data che c'è; se la data non c'è, cioè per le
  impostazioni salvate prima, prende quella di oggi: è il rimedio che l'avviso in bacheca
  indica. Senza impostazione non promette nessuna data.
- Prima pubblicazione: `ContenutiPubblici::date()` scrive "Pubblicato in questa sezione
  il ..." e, se il giorno è diverso, "aggiornato il ..."; per il dato su modulo la prima
  pubblicazione è il primo passaggio a validato o provvisorio fra i primi venti, o la
  pubblicazione della voce se viene dopo.
- Il giro della sezione (T-247) apre ogni voce dell'albero vero da anonimo. I file che si
  aprono da una voce hanno già le loro prove, e la riga le cita: documenti dei contenuti
  T-79, JSON del dato T-190, CSV T-197, versioni precedenti T-201, registro degli accessi
  T-120, mappa dei link T-203.
- Versione 0.12.0-alpha.

## 6. Gap

- Delibera 50/2013 allegato 2 non riletta (403).
- Casi di durata ridotta dell'art. 8 c. 3-bis: oggi nessuno; se ANAC ne fissa, serve un
  passo nuovo.
- La lettura fallita del registro per la prima pubblicazione di un dato su modulo dà
  l'avviso dei contenuti, ma non ha una prova sua: la stessa lettura, fallita, ferma prima
  l'esame del dato (T-188), e i due guasti separati non si riproducono con i mezzi delle
  prove di oggi.
- Le impostazioni salvate prima di questa versione restano senza data finché qualcuno
  non le salva di nuovo: la bacheca lo chiede.
- Con la scelta a) di S3 il plugin non copre la pubblicazione di un dato sensibile o
  giudiziario indispensabile.
