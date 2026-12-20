# Nomi dei file con le date, indirizzo dell'ultima versione e versioni precedenti

Scheda dei requisiti, 19 dicembre 2026, scritta prima delle prove e del codice. Secondo
passo del punto 2 del [piano](piano-requisiti-aperti.md): TRASP-21. Righe nuove da T-199.
Si appoggia ai passi [pubblicazione delle voci](pubblicazione-voci.md) (scarico JSON) e
[formati aperti](esportazione-formati-aperti.md) (scarico CSV).

## 1. Il problema, in parole semplici

Oggi il file di una voce si scarica da un indirizzo come `sito.it/?trasparenza_dato=123`
e si chiama `art_13-123.json`. Il nome non dice niente: né di che anno è il dato, né quando
è stato pubblicato o cambiato. Chi raccoglie i dati in automatico (l'Autorità, un
giornalista, un programma) non sa se ha già la versione più recente, e non ha un indirizzo
fisso che porti sempre all'ultima.

In più, quando l'ente aggiorna un dato, la versione di prima sparisce: lo scarico dà solo
quella di adesso. La Guida dell'Autorità chiede invece che le versioni precedenti restino
raggiungibili.

Tre mancanze, quindi:

- **Il nome del file** non porta le date di prima pubblicazione e di ultima modifica.
- **Manca l'indirizzo fisso dell'ultima versione** (`...-latest.json`).
- **Le versioni precedenti non restano raggiungibili.**

## 2. Requisiti e vincoli

### Requisiti (da dove vengono)

| # | Requisito | Fonte | Come è stata letta | Obbligo o consiglio |
|---|---|---|---|---|
| R1 | Ogni file contiene nel nome l'anno di riferimento e la data di pubblicazione o di ultimo aggiornamento | Guida ANAC, pagina "Amministrazione trasparente", paragrafo "Modalità di pubblicazione" ("ogni file dovrà contenere nel nome...") | riletta il 19/12/2026 | obbligo nella Guida (il verbo è "dovrà") |
| R2 | Forma del nome: `<Obbligo>-AAAAMMGG-AAAAMMGG.<estensione>`, prima la data di prima pubblicazione, poi quella di ultima modifica; per l'art. 13 in CSV il codice del modello (`art.13-org-...`), per l'art. 31 e il 4-bis in CSV solo l'articolo (`art.31-...`, `art.4-bis-...`) perché ogni file sta nella sua sottosezione | Guida ANAC, stessa pagina e pagine degli schemi art. 13, 31, 4-bis | riletta il 19/12/2026 | consiglio ("struttura dell'URL consigliata") |
| R3 | L'indirizzo sta sotto la voce dell'albero: `<sito>/<alberatura>/<nome>` | Guida ANAC, stesse pagine | riletta il 19/12/2026 | consiglio |
| R4 | L'ultima versione si raggiunge anche con un nome generico, `<Obbligo>-latest.<estensione>` | Guida ANAC, pagina "Amministrazione trasparente" ("deve essere accessibile anche tramite un alias generico") | riletta il 19/12/2026 | obbligo nella Guida (il verbo è "deve") |
| R5 | Le versioni precedenti restano raggiungibili | Guida ANAC, "Protocollo di esposizione" ("I metadati devono essere aggiornati a ogni nuova pubblicazione per garantire che le versioni precedenti restino accessibili") | riletta il 19/12/2026 | obbligo nella Guida, scritto in modo vago |
| R6 | La data di prima pubblicazione nel dato non si cambia negli aggiornamenti successivi | schema comune ANAC, campo della data di prima pubblicazione nell'intestazione | riletto dal file nel repository | regola dello schema |
| R7 | I dati restano pubblicati cinque anni (poi vanno in archivio) | art. 8 d.lgs. 33/2013 | come già in TRASP-08 | obbligo |

Cosa le fonti **non** dicono: se le date del nome devono coincidere con quelle scritte
nell'intestazione del dato; cosa fare di una versione precedente che conteneva un errore
(per esempio un dato personale pubblicato per sbaglio); il nome dell'ultima versione quando
nella stessa voce ci sono più dati dello stesso obbligo.

Nota: il nostro `docs/requisiti.md` porta come esempio `art.31-cc-...v1.0.csv`, preso dal
nome del modello scaricabile; le pagine della Guida, rilette, usano per gli indirizzi nomi
senza `.v1.0` e, per l'art. 31, senza il codice del modello. Si corregge l'esempio.

### Vincoli (regole del progetto e di sicurezza)

| # | Vincolo | Da dove |
|---|---|---|
| V1 | Un file esce solo alle condizioni già decise (voce pubblicata, dato validato o provvisorio, non scaduto); fuori, "non trovato" uguale per tutti | passo 1d, T-187..T-192 |
| V2 | Il dato pubblicato non si riscrive: il JSON resta quello salvato | passo 1d, R2 del passo 2a (integrità) |
| V3 | Gli indirizzi di oggi (`?trasparenza_dato=`) non si rompono | regola dei vecchi indirizzi del repository |
| V4 | Nessun dato personale resta pubblico oltre ciò che serve | regolamento UE 2016/679, art. 5 (minimizzazione); già regola del passo 1d |
| V5 | Un guasto si dice e non dà un file sbagliato | regola delle letture fallite |
| V6 | Il sito può avere gli indirizzi "semplici" (senza riscrittura): il plugin deve funzionare anche così | regola del repository: nessuna configurazione d'ente data per scontata |

## 3. Le scelte, e quale requisito o vincolo rispetta ciascuna

| Scelta | Perché | Rispetta |
|---|---|---|
| Il nome si compone dall'obbligo (`art.13`, `art.31`, `art.4-bis`), dal codice del modello solo per i CSV dell'art. 13, dalle due date e dall'estensione | come nelle pagine degli schemi | R1, R2 |
| L'indirizzo sta sotto la pagina della sezione e la voce dell'albero, con il nome del file in fondo; se il sito usa gli indirizzi semplici, si usa il parametro come oggi, con il nome giusto nel file scaricato | la Guida lo consiglia, ma non si può pretendere la riscrittura | R3, V6 |
| `...-latest.json` e `...-latest.csv` portano al dato visibile più recente di quell'obbligo in quella voce dell'albero, lo stesso che la pagina mostra per primo | un nome generico deve indicare un file solo | R4 |
| Gli indirizzi di oggi continuano a funzionare e danno lo stesso file | chi li ha salvati non li perde | V3 |
| Ogni passaggio a validato o pubblicabile provvisoriamente conserva una copia del dato pubblicato, che si scarica dal suo nome con le date | è l'unico modo di tenere raggiungibili le versioni precedenti senza riscrivere il dato | R5, V2 |
| Le copie precedenti escono con la voce: voce non pubblicata, scaduta o con l'obbligo sospeso, niente copie; dopo cinque anni vanno in archivio come il resto | stesse condizioni del dato di adesso | V1, R7 |
| Un elenco "Versioni precedenti" sotto ogni dato nella pagina, con le date | chi legge le trova senza conoscere i nomi | R5 |
| **Nomi uguali.** Due file con lo stesso nome nello stesso punto dell'albero non si ammettono: una nuova validazione con la stessa data di ultima modifica della versione di prima, o una seconda voce dello stesso obbligo nella stessa voce dell'albero con le stesse due date, si rifiuta con un avviso che chiede di correggere la data di ultima modifica. Niente suffissi inventati: il nome resta quello della Guida | un nome deve indicare un file solo | R2, R4, V5 |
| **Dove vivono le copie.** Una tabella propria del plugin, creata all'installazione, con: voce, testo del dato tale e quale, codice di versione dello schema (data più impronta), le due date del nome, firma del passaggio di stato, istante. Nessuna interfaccia REST e nessun tipo di contenuto: si leggono solo dagli indirizzi dello scarico. Una riga non si modifica mai: si aggiunge, o si cancella con il ritiro | una copia è una fotografia; una tabella non finisce nelle ricerche e nelle interfacce di WordPress | R5, V2, V5 |
| **CSV delle copie vecchie.** Si offrono anche loro, ricavati al momento con le corrispondenze del numero di versione della copia; se quella versione non ha corrispondenze, solo il JSON | stesso trattamento del dato di adesso | R5, passo 2a |
| **Ritiro di una versione.** Lo fa chi ha il permesso di validare, con un motivo obbligatorio; la copia si cancella davvero dalla tabella (la minimizzazione chiede di togliere, non di nascondere). Nel registro restano voce, date del nome, motivo, chi e quando; mai il contenuto. Accanto al campo del motivo l'avviso di non scrivere dati personali, come per il provvisorio | V4 senza perdere la traccia | V4, TRASP-19 |
| **Indirizzi belli.** Regole di riscrittura sotto il percorso della pagina della sezione, rigenerate all'attivazione, quando cambia la pagina della sezione e quando cambia il file dell'albero; prima di aggiungerle si controlla che nessuna pagina o articolo occupi lo stesso percorso, e in quel caso si resta al parametro e lo si dice a chi amministra. Fuori dalle condizioni la stessa risposta "non trovato" del parametro | lo stesso file con l'indirizzo consigliato, senza rubare indirizzi ad altre pagine | V1, V6, R3 |
| **Date dell'ente.** Alla validazione: le due date nella forma GG/MM/AAAA; ultima modifica non prima della prima pubblicazione e non nel futuro; prima pubblicazione uguale a quella della versione validata di prima (R6), altrimenti avviso. Un dato con date fuori regola si può ancora validare (il dato è dell'ente), ma il file prende il nome di oggi e la colonna "Sul sito" lo dice | la regola dello schema si controlla, senza bloccare l'ente su un difetto di forma | R1, R6, V5 |

### Le decisioni che spettano ad Andrea

- **Da dove prendere le date del nome.** Proposta: **dalle date che l'ente scrive
  nell'intestazione del dato** (prima pubblicazione e ultima modifica). Così il nome e il
  contenuto del file dicono la stessa cosa, e la regola dello schema (R6) si può
  controllare: alla validazione il plugin avvisa se la data di prima pubblicazione è
  cambiata rispetto alla versione precedente. L'alternativa è prenderle dal registro del
  plugin (prima pubblicazione della voce, ultima validazione): sempre giuste come date di
  sito, ma possono non coincidere con quelle scritte nel file.
- **Versioni precedenti e dati sbagliati.** Qui due regole tirano in direzioni opposte: la
  Guida (R5, tenere raggiungibili le versioni precedenti) e la minimizzazione dei dati
  personali (V4). Proposta: **le versioni precedenti restano raggiungibili, e chi valida
  può togliere una singola versione con un motivo scritto, che resta nel registro** (per
  esempio se conteneva un dato personale per errore). L'alternativa è offrire solo la
  versione di adesso e l'ultima, e dichiarare che la R5 non è coperta.
- **Dato di adesso tornato in bozza.** Con il passo 1d il dato cambiato esce subito
  dalla pagina finché non si valida di nuovo. Proposta: **le copie validate prima restano
  scaricabili, e `-latest` porta all'ultima copia validata**, perché è davvero l'ultima
  versione pubblicata; la pagina, sotto la voce, mostra "Versioni precedenti" anche
  mentre il dato nuovo è in lavorazione. L'alternativa è che anche `-latest` e le copie
  rispondano "non trovato" finché il dato nuovo non è validato: più prudente, ma per quel
  tempo la sezione non ha nessun file di quell'obbligo.
- **Indirizzo sotto la voce dell'albero.** Proposta: **sì quando il sito ha gli indirizzi
  "belli"**, con il parametro di oggi come ripiego. L'alternativa è tenere sempre il
  parametro e dare il nome giusto solo al file scaricato: più semplice, ma l'indirizzo non
  ha la forma consigliata (R3 non coperta).

### Decisioni prese

Andrea, 19/12/2026, sulle quattro schede: tutte le proposte. Date del nome
dall'intestazione del dato; versioni precedenti conservate, con ritiro motivato da chi
valida; indirizzo sotto la voce dell'albero con il parametro come ripiego; quando il dato
di adesso torna in bozza, `-latest` e le copie validate restano scaricabili.

## 4. Le prove da scrivere prima del codice

- **T-199**: nome del file JSON e CSV per i tre obblighi, con le date scelte; data mancante,
  fuori forma, ultima modifica prima della prima pubblicazione o nel futuro: il file si
  scarica con il nome di oggi e la colonna "Sul sito" lo dice; nomi uguali (stessa data di
  ultima modifica alla nuova validazione, due voci con le stesse date) rifiutati con
  l'avviso; esempio di `docs/requisiti.md` corretto.
- **T-200**: indirizzo sotto la voce con gli indirizzi belli, parametro con quelli semplici;
  pagina con lo stesso percorso: niente regole e avviso; regole rigenerate al cambio della
  pagina e dell'albero; `-latest` porta al dato visibile più recente della voce; indirizzi
  di oggi invariati; fuori dalle condizioni "non trovato" uguale con il parametro e con
  l'indirizzo bello, anche per `-latest`; nomi strani rifiutati.
- **T-201**: una nuova validazione conserva la copia; la copia si scarica dal suo nome, in
  JSON e nel CSV della sua versione, e compare nell'elenco "Versioni precedenti"; la riga
  non si modifica; nessuna interfaccia REST; voce scaduta, non pubblicata o con l'obbligo
  sospeso, niente copie; dato di adesso in bozza, secondo la scelta di Andrea; ritiro con
  il permesso di validare e il motivo, la copia sparisce dalla tabella, il registro ha
  motivo e date e non il contenuto, chi non ha il permesso è rifiutato; avviso se la data
  di prima pubblicazione cambia.

## 5. Fuori da questo passo

- Il file at_map con gli indirizzi di ogni voce (passo 2c, TRASP-22, TRASP-23).
- Servire i file solo in HTTPS e le intestazioni CORS (passo 2d).
- XML e PDF.

## 6. Com'è andata

- **Dove stanno i file, riletto sulla Guida.** Le pagine degli schemi mettono tutti i file
  dell'art. 13, JSON e CSV, sotto "Organizzazione / Articolazione degli uffici" (anche il
  modello dei recapiti); il JSON dell'art. 31 sotto ciascuna delle tre voci dei controlli;
  il 4-bis sotto "Dati sui pagamenti". Le altre voci dell'art. 13 mostrano il dato come
  prima, e i loro collegamenti portano all'indirizzo sotto l'articolazione degli uffici.
- **Le regole sono dati.** Percorsi delle date, nomi degli obblighi e dei modelli, voci
  dell'albero stanno in `dati/nomi-file.json`; il codice non conosce nessun nome di campo
  (riga T-32). Un file che non va spegne i nomi nuovi e lo dice: lo scarico con il numero
  della voce resta, con il nome neutro di prima.
- **La data di riserva.** Con date fuori regola il nome prende due volte il giorno della
  validazione; per un dato validato prima di questa versione, che non ha copia, il
  giorno del passaggio di stato. Il messaggio della validazione e la colonna "Sul sito"
  lo dicono.
- **Ordine delle scritture.** Il nome si controlla prima del registro; la copia si scrive
  dopo il registro e la segnalazione, prima dello stato; se lo stato non si scrive, la
  copia si toglie, perché non esca una versione di un passaggio non avvenuto.
- **Ritiro.** Sottovoce "Versioni pubblicate" nel menu della sezione, con un riquadro
  nella voce che porta lì. Un ritiro che il registro accetta ma la cancellazione no si
  dice, e il registro resta con una riga di ritiro non avvenuto, come nelle altre
  schermate.
- **Le prove di prima** che validavano più dati dello stesso esempio ufficiale ora danno
  a ogni voce una data di ultima modifica sua: con le stesse date i nomi sarebbero
  uguali, e la validazione li rifiuta. Il nome atteso nelle prove dello scarico è quello
  con le date.
- **Correzione nello stesso giorno.** Il nome della Guida ha solo il giorno e non
  distingue due versioni dello stesso giorno, e la data non può essere nel futuro.
  Decisione del 19/12/2026: la correzione della stessa voce validata lo stesso giorno,
  con lo stesso nome, prende il posto della versione di oggi. La nuova copia si scrive,
  poi quella di oggi si toglie; il passaggio di stato porta nel registro numero, date,
  versione e impronta della versione sostituita, mai il contenuto. Se la cancellazione
  non riesce la correzione resta salvata, il messaggio lo dice e chiede il ritiro da
  "Versioni pubblicate"; finché le due restano, il nome con le date non porta a nessuna.
  Una versione di un altro giorno, o di un'altra voce, con lo stesso nome non si
  sostituisce: si chiede di correggere la data di ultima modifica (righe T-202).
- **Dati di prima delle copie con lo stesso nome.** Due voci dello stesso obbligo
  validate prima delle copie, lo stesso giorno e senza date nel dato, hanno lo stesso
  nome: la pagina usa per ciascuna l'indirizzo con il numero della voce, il nome con le
  date non porta a nessuna delle due e la colonna dello stato chiede di correggere le
  date e validare di nuovo (riga T-199).
- **Prove di rottura.** 33 rotture del codice nuovo: tutte prese dalle prove tranne una,
  il controllo dell'obbligo sospeso nell'elenco dei file, che il controllo della versione
  dello schema copre già (resta per chiarezza).
