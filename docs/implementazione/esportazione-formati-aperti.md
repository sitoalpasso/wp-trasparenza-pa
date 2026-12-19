# Dati dei moduli in formato aperto: JSON e CSV, con le condizioni di riutilizzo

Scheda dei requisiti, 18 dicembre 2026, scritta prima delle prove e del codice. Primo
passo del punto 2 del [piano](piano-requisiti-aperti.md): TRASP-07. Righe nuove da T-196.
Si appoggia alla scheda della [pubblicazione delle voci](pubblicazione-voci.md), che ha già
messo lo scarico in JSON di ogni voce visibile.

## 1. Il problema, in parole semplici

Oggi chi visita la sezione può scaricare i dati dei tre moduli ANAC (organizzazione
dell'ente, pagamenti, controlli) solo in JSON. Il JSON è un formato aperto, quindi la legge
è già rispettata sul formato, ma un cittadino o un giornalista con Excel non lo apre: gli
serve una tabella. In più nessuna parte della sezione dice a quali condizioni quei dati si
possono riutilizzare, e la specifica del plugin lo chiede.

Due mancanze, quindi:

- **Le condizioni di riutilizzo non sono scritte da nessuna parte.** Questa è la mancanza
  vera rispetto alla specifica (TRASP-07).
- **Manca una versione in tabella (CSV) dei dati.** L'Autorità la consiglia per i dati
  tabellari e pubblica i modelli, ma è un consiglio, non un obbligo.

## 2. Requisiti e vincoli

### Requisiti (da dove vengono)

| # | Requisito | Fonte | Come è stata letta | Obbligo o consiglio |
|---|---|---|---|---|
| R1 | I dati pubblicati sono in formato aperto | art. 7 d.lgs. 33/2013; art. 1, c. 1, lett. l-bis e l-ter, d.lgs. 82/2005, citati dalla Guida ANAC | art. 7 a memoria; Guida letta il 18/12/2026 | obbligo, già rispettato dal JSON |
| R2 | Si riutilizzano senza restrizioni diverse dal citare la fonte e rispettarne l'integrità | art. 7 d.lgs. 33/2013 | a memoria | obbligo |
| R3 | Le condizioni di riutilizzo si dichiarano, e sono configurabili dall'ente | `docs/requisiti.md`, TRASP-07 | come già scritto | specifica del plugin |
| R4 | Per i dati tabellari il formato consigliato è il CSV; l'Autorità pubblica i modelli CSV dei tre moduli (art. 13 in cinque file, 4-bis in uno, 31 in tre) | Guida ANAC, "Il formato dei dati" e pagine degli schemi | letta il 18/12/2026, modelli scaricati | consiglio |

Cosa le fonti **non** dicono: nessuna pagina dell'Autorità spiega come le colonne dei
modelli CSV corrispondono ai campi JSON, né chiede una licenza precisa. I modelli scaricati
usano il punto e virgola, date GG/MM/AAAA, virgola nei decimali e una codifica vecchia
(Latin-1).

### Vincoli (regole del progetto e di sicurezza)

| # | Vincolo | Da dove |
|---|---|---|
| V1 | I nomi dei campi degli schemi non stanno nel codice PHP, ma in file di dati | regola del repository, prova T-32 |
| V2 | Nessun valore che dipende dall'ente è scritto nel codice, e nessun valore predefinito che potrebbe essere sbagliato | regola del repository |
| V3 | Un dato esce solo alle condizioni già decise: voce pubblicata, dato validato o provvisorio, non scaduto | passo 1d, righe T-187..T-192 |
| V4 | Niente di ciò che si scarica può danneggiare chi lo apre; ogni valore passa dall'escaping | regola di sicurezza del repository |
| V5 | Un guasto si dice, non produce un dato sbagliato o mezzo vuoto, e non spegne ciò che funziona | regola delle letture fallite |
| V6 | Ogni scelta dell'ente resta tracciata | TRASP-19, registro del componente comune |

## 3. Le scelte, e quale requisito o vincolo rispetta ciascuna

| Scelta | Perché | Rispetta |
|---|---|---|
| Accanto agli scarichi di ogni voce e una volta nella pagina iniziale della sezione, una riga dice a quali condizioni i dati si riutilizzano | è la mancanza vera | R2, R3 |
| Chi amministra la sezione sceglie fra tre testi chiusi: la formula dell'art. 7, Creative Commons Attribuzione 4.0, Creative Commons CC0 1.0; un valore fuori elenco si rifiuta | l'ente decide, il plugin non inventa licenze | R3, V2 |
| Finché l'ente non sceglie vale la formula dell'art. 7 | è quella della legge, quindi non può essere sbagliata | R2, V2 |
| Ogni cambio della scelta lascia una voce nel registro, con prima e dopo | tracciabilità | V6 |
| Il JSON non cambia (il modello ANAC non ammette campi in più): la condizione sta nella pagina | integrità del dato | R2 |
| Scarico in CSV accanto al JSON, con le colonne identiche ai modelli ANAC | risolve il problema di chi usa Excel | R1, R4 |
| I modelli ANAC entrano nel repository così come scaricati; accanto, un file per modello dice da quale campo JSON viene ogni colonna, di che tipo è (testo, data, importo, sì/no) e quale elenco del JSON dà le righe | la corrispondenza non la dà l'Autorità e non può stare nel PHP | V1, R4 |
| Al caricamento le colonne del file di corrispondenza devono essere identiche alla prima riga del modello, e il modello ha un'impronta calcolata sul testo normalizzato (UTF-8, a capo LF, senza segno iniziale) | un modello cambiato o una corrispondenza sbagliata si scoprono subito | V5 |
| Un solo elenco del JSON dà le righe di un modello; i livelli sopra si ripetono su ogni riga, come nei modelli; un campo preso da un elenco "fratello" è un difetto | altrimenti non si saprebbe come combinare le righe | V5 |
| Date convertite in GG/MM/AAAA, importi con la virgola, come nei modelli; un valore che non si converte non diventa una cella vuota ma spegne quel CSV per quella voce, con il motivo | niente dato mezzo vuoto | R4, V5 |
| Il CSV si ricava al momento dello scarico dal dato salvato, alle stesse condizioni del JSON; fuori da queste "non trovato" | nessuna copia che resta fuori quando il dato torna in bozza | V3 |
| Una corrispondenza difettosa spegne solo il CSV di quel modello, con un avviso a chi amministra; il JSON resta | un guasto non spegne ciò che funziona | V5 |

### Le tre decisioni che spettano ad Andrea

- **Codifica del CSV.** Proposta: **UTF-8 con il segno iniziale (BOM)**, che Excel apre
  con gli accenti giusti e che non perde nessun carattere. L'alternativa è Latin-1 come i
  modelli ANAC, che perde le lettere fuori dall'alfabeto occidentale (nomi stranieri).
  Requisiti in gioco: R1 e R4 sono rispettati in tutti e due i casi.
- **Condizione prima della scelta dell'ente.** Proposta: **la formula dell'art. 7**.
  L'alternativa è non mostrare gli scarichi finché l'ente non sceglie. In gioco: R3 e V2.
- **Celle che sembrano formule.** Excel esegue come formula una cella che comincia con
  `=`, `+`, `-`, `@`: un account rubato potrebbe sfruttarlo contro chi scarica (iniezione
  nei CSV, descritta da OWASP). Qui due regole tirano in direzioni opposte: V4 (non
  danneggiare chi apre) e R2 (integrità del dato). Proposta: **un apostrofo davanti** a
  quelle celle di testo, così Excel le mostra come testo; il valore nel CSV cambia di un
  carattere, lo si dichiara nella riga delle condizioni, e il JSON integro resta accanto.
  Un importo negativo come `-5` resta un numero e non si tocca. L'alternativa è lasciare
  le celle come sono e dichiarare il rischio.

## 4. Le prove da scrivere prima del codice

- **T-196**: le corrispondenze dei modelli si caricano (sei, vedi la sezione 6); ciascuna, applicata all'esempio
  ufficiale del suo obbligo, dà un CSV con le intestazioni del modello ANAC; il modello in
  CRLF o in UTF-8 ha la stessa impronta; colonne diverse, campo inventato, tipo
  sconosciuto, elenchi fratelli o impronta sbagliata spengono solo quel modello.
- **T-197**: lo scarico CSV di una voce visibile (intestazioni HTTP come il JSON, nome con
  obbligo, modello e numero); di una in bozza, scaduta o inesistente "non trovato";
  valori con punto e virgola, virgolette, a capo e accenti; date e importi convertiti; un
  valore che non si converte spegne quel CSV; celle `=1+1`, `@A1`, `+1` secondo la scelta
  fatta, e `-5` in una colonna di importi resta `-5`.
- **T-198**: la riga delle condizioni di riutilizzo vicino agli scarichi e nella pagina
  iniziale, con la formula dell'art. 7 senza scelta, con le due licenze dopo la scelta;
  valore fuori elenco rifiutato; voce nel registro a ogni cambio; permesso e nonce.

Il nome dei file con le due date e la versione (`art.31-cc-AAAAMMGG-AAAAMMGG.v1.0.csv`) è
del passo 2b (TRASP-21): qui il nome resta quello di oggi.

## 5. Fuori da questo passo

- Nomi dei file con date e versione e indirizzo stabile `-latest` (passo 2b).
- XML e PDF: il JSON e il CSV coprono i formati che la Guida consiglia per i dati strutturati
  e tabellari.
- Esportare in CSV i contenuti a testo libero: hanno i loro documenti allegati.
- La nota aperta sulla forma canonica dei numeri decimali nell'impronta degli schemi
  (impostazione `serialize_precision` di PHP): entra qui, perché questo passo tocca il
  catalogo, con una prova che la imposta a 17.

## 6. Com'è andata

Decisioni di Andrea del 18/12/2026: il CSV si fa, seguendo il consiglio dell'Autorità;
UTF-8 con il segno iniziale; formula dell'art. 7 finché l'ente non sceglie; apostrofo
davanti alle celle-formula. Una quarta, presa leggendo i modelli: **CSV per i sei modelli
senza dubbi**.

- **Sei modelli su nove.** Pagamenti (art. 4-bis), i tre dell'art. 31 (organismo di
  valutazione, organi di revisione, rilievi della Corte dei conti), organigramma e recapiti
  dell'art. 13. Restano fuori, coperti dal solo JSON, i tre in cui il modulo non dice come
  riempire il modello: organi politici e organi amministrativi (il modulo li tiene in un
  solo elenco, l'Autorità in due file) e ambito soggettivo (l'Autorità dà l'etichetta solo
  per le pubbliche amministrazioni). Torneranno se l'Autorità chiarisce.
- **Atti dell'organismo di valutazione.** Le righe vengono da parti nominate del dato, con
  l'etichetta del modello nella colonna del tipo (copiata dall'esempio dell'Autorità, anche
  dove ha un refuso). Per gli "altri atti" l'Autorità mostra solo un esempio ("Atto n.
  XYZ") e il modulo non ha un campo per il nome dell'atto: quando un dato li contiene,
  quel CSV non si offre per quella voce.
- **Tipi delle colonne.** Testo, intero, data GG/MM/AAAA, somma in euro all'italiana,
  etichetta. Le date e le somme sono già in quella forma nel modulo, quindi non si
  converte niente: si controlla, e un valore fuori forma spegne quel CSV con il motivo
  nella colonna "Sul sito". Il sì/no non serve a nessuno dei sei modelli.
- **Righe.** Da un solo elenco del dato oppure da parti nominate; un campo che passa
  dentro un altro elenco spegne il CSV di quel dato. I livelli sopra l'elenco ripetuti su
  ogni riga non servono ai sei modelli e non ci sono.
- **File.** Righe chiuse da CRLF come vuole la regola dei CSV (RFC 4180); i modelli
  scaricati restano byte per byte, con lo sha256 nella fonte, e l'impronta che si controlla
  è quella del testo normalizzato. Nome del file con modello e numero della voce.
- **Formula dell'art. 7** riletta su Normattiva il 18/12/2026.
- **Decimali nell'impronta degli schemi**: la forma canonica scrive i numeri con le cifre
  più brevi qualunque sia `serialize_precision`, e rimette l'impostazione trovata.

- **In revisione (Codex).** Un nome di campo inesistente passava il caricamento e dava
  una colonna vuota su ogni riga: ora ogni nome della corrispondenza (elenco, parti,
  campi) si confronta con lo schema di ogni versione del catalogo con quel numero, e un
  nome sconosciuto spegne il modello. I modelli spenti e il file illeggibile si dicono in
  bacheca a chi può attivare i plugin, come gli obblighi sospesi.

Le rotture volute, ciascuna da sola, con le prove dei modelli, dello scarico e delle
versioni: 34, tutte rosse, più 9 sul confronto con lo schema e sull'avviso, tutte rosse (una sopravviveva, il controllo sul nome del file del modello;
ora la prova usa lo stesso file scritto con un percorso).
