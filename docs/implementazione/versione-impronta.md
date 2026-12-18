# Versione dello schema come data più impronta

Scheda dei requisiti, 18 dicembre 2026, scritta prima delle prove e del codice. Quinto
passo del punto 1 del [piano](piano-requisiti-aperti.md): TRASP-26. Le righe T-28 e T-37 si
aggiornano prima del codice (vedi sotto); righe nuove da T-193. Si appoggia alla scheda delle
[versioni riconosciute anche dalla data](versioni-per-data.md) e a quella degli
[schemi ufficiali](schemi-ufficiali.md).

## In parole semplici

Fra agosto e settembre 2026 l'Autorità ha cambiato il contenuto dei suoi tre schemi
lasciando lo stesso numero di versione (1.0) e la stessa data di approvazione (10 giugno
2026). Oggi il plugin riconosce una versione da numero e data, `1.0@2026-06-10`: se
l'Autorità lo rifà, il file nuovo non può stare accanto al vecchio, e si potrebbe solo
sostituirlo, controllando con il file nuovo dati raccolti con quello vecchio.

Questo passo fa riconoscere la versione dal **contenuto dei file**, con un'impronta, oltre
che dalla data. Due file diversi sono sempre due versioni, anche con lo stesso numero e la
stessa data, e ogni dato resta legato ai file con cui è stato controllato.

## I requisiti

1. **Il codice della versione.** Per una versione nuova il codice è la data di
   approvazione più l'impronta dei suoi file: per esempio `2026-06-10#a74c839b5d2f1830`.
   Il numero di versione dell'Autorità resta, ma solo per dirla a parole.
2. **Come si calcola l'impronta.** Sul contenuto e non sui byte, così un passaggio che
   cambia gli a capo (da Windows, da git, da uno zip) o toglie il segno BOM non cambia
   niente. Ogni file si legge, si decodifica e si riscrive in forma canonica: JSON
   compatto, chiavi di ogni oggetto in ordine alfabetico, caratteri non ASCII e barre
   scritti come sono. L'impronta del file è lo SHA-256 di questa forma. L'impronta della
   versione è lo SHA-256 dell'elenco, in ordine di identificativo, delle coppie
   "identificativo, impronta del file" del file dello schema e dei file comuni che quella
   versione usa; il codice ne prende le prime 16 cifre esadecimali.
3. **Doppioni e versioni affiancate.** Due voci del catalogo per lo stesso obbligo con la
   stessa data e la stessa impronta sono un doppione. Con la stessa data e un'impronta
   diversa sono due versioni che stanno insieme, ognuna controllata solo con i suoi file.
4. **L'impronta dichiarata deve tornare.** Ogni file del catalogo dichiara la sua
   impronta di contenuto (campo nuovo, accanto a quella dei byte come scaricati, che
   resta per la prova T-34). Se il file sul disco ne ha un'altra, il file non passa per
   quello ufficiale. Oggi lo controlla solo una prova; diventa un controllo al
   caricamento.
5. **Quale versione per un dato nuovo.** Resta la versione in vigore alla data di oggi.
   Per questo ogni versione dello stesso obbligo deve avere una data di entrata in
   vigore diversa. La scrive chi aggiunge il file al catalogo, con la sua fonte: la data
   in cui la Guida dell'Autorità mostra il file aggiornato (`pagina_aggiornata_il`, già
   nel catalogo) o, se la Guida non la mostra, il giorno in cui il file è stato preso
   (`consultato_il`).
6. **Quanto si spegne con un difetto.** Un difetto in un file (impronta che non torna,
   doppione, due date di entrata in vigore uguali) spegne solo gli obblighi che usano
   quel file: i loro moduli e i loro dati pubblici passano a "non disponibile", gli altri
   obblighi restano in funzione, e chi amministra la sezione vede un avviso con il
   motivo. Un catalogo che non si legge per niente (file assente, JSON rotto, formato
   sconosciuto) spegne tutto, come oggi.
7. **I dati già salvati non cambiano.** Le voci compilate finora portano il codice
   `1.0@2026-06-10`. Quel codice resta com'è e si legge come "la versione 1.0 approvata il
   10 giugno 2026", finché nel catalogo ce n'è una sola. Così stati, validazioni e
   pubblicazioni non si toccano (la firma dello stato contiene il codice: riscriverlo
   rimetterebbe in bozza ogni dato). Se un giorno il catalogo avesse due versioni con
   quel numero e quella data, una voce con il codice vecchio diventa "schema da
   chiarire": il dato resta salvato, non si modifica e non si pubblica, e il riquadro lo
   dice. Oggi non succede, perché il catalogo ha una sola versione per obbligo.
8. **A parole.** Si dice come oggi, "versione 1.0 del 10/06/2026". Quando nel catalogo ci
   sono due versioni con lo stesso numero e la stessa data, si aggiunge la data del
   testo, presa dal catalogo e non dal file sul disco (`pagina_aggiornata_il`, o
   `consultato_il` detta "preso il"), per esempio "versione 1.0 del 10/06/2026, testo
   del 17/09/2026", sia nel riquadro sia nella pagina pubblica. Nel riquadro della voce,
   per chi compila e valida, compare anche l'inizio dell'impronta.

## Le prove da aggiornare prima del codice

- **T-28** (catalogo difettoso): il doppione diventa "stessa data e stessa impronta"
  invece di "stesso numero e stessa data"; casi nuovi: impronta dichiarata che non torna,
  impronta mancante, due date di entrata in vigore uguali per lo stesso obbligo. Per
  questi tre l'esito è l'obbligo spento con il suo motivo e gli altri in funzione.
- **T-37** (stesso numero, contenuto diverso): le due "1.0" hanno anche la stessa data di
  approvazione e convivono; il codice è data più impronta; la stessa versione con il
  file in CRLF e con il segno BOM dà la stessa impronta; la frase a parole porta la data
  del testo.

## Due scelte da confermare

- **I codici delle voci già compilate.** Proposta: **restano come sono** (requisito 7).
  L'alternativa è convertirli tutti al codice nuovo, con una voce nel registro per
  ciascuno, ma ogni dato validato tornerebbe in bozza e andrebbe validato di nuovo.
- **La data in più a parole.** Proposta: **solo quando serve a distinguere** due versioni
  con lo stesso numero e la stessa data (requisito 8). L'alternativa è mostrarla sempre.

## Fuori da questo passo

- Scaricare da soli gli schemi nuovi dal sito dell'Autorità: i file si aggiungono a mano,
  con la loro fonte, come oggi.
- Il nome dei file e il resto del blocco 2.
- Come si esce da "schema da chiarire": scegliere a mano la versione di una voce, con una
  voce nel registro. Oggi è un vicolo cieco voluto e non si presenta; si scrive quando il
  catalogo avrà davvero due versioni con lo stesso numero e la stessa data.

## Norme e fonti

| Requisito | Fonte | Come è stata letta |
|---|---|---|
| Schemi versionati con la data di approvazione | delibere ANAC 495/2024 e 481/2025 | a memoria sul modo di numerare |
| Stesso numero, contenuto diverso | file degli schemi scaricati dalla Guida ANAC | verificato il 27/10/2026 (scheda degli schemi ufficiali) |
| Dati legati alla versione con cui sono raccolti | `docs/requisiti.md`, TRASP-26 | come già scritto |

## Com'è andata

Costruito come scritto sopra, prove prima del codice: righe T-28 e T-37 aggiornate, righe
nuove T-193..T-195.

- **Dove sta l'impronta.** Ogni voce del catalogo, file comuni compresi, ha la chiave
  `impronta` accanto a `file`. È lo SHA-256 della forma canonica, la stessa che si ottiene
  in Python con `json.dumps(dato, sort_keys=True, separators=(',', ':'),
  ensure_ascii=False)`: chi aggiunge un file può calcolarla così e il caricamento la
  controlla. I codici dei tre schemi ufficiali sono `2026-06-10#d6f232e76af0e6c7`
  (art. 13), `2026-06-10#d8536dcc91470eb7` (art. 31) e `2026-06-10#7b84a2dc9c650ca6`
  (art. 4-bis); la prova T-34 li fissa, perché i dati salvati li portano.
- **Quali difetti sospendono un obbligo e quali tutto.** Sospendono solo l'obbligo:
  impronta mancante, scritta male o diversa dal contenuto, versione doppia, due versioni in
  vigore dallo stesso giorno. Gli altri difetti del catalogo (file assente, identificativo
  doppio, rimando senza file, fonte mancante, data non valida) lo rifiutano tutto, come
  prima: riguardano la forma del catalogo e non il contenuto di un file.
- **Obbligo sospeso, cosa si vede.** Il riquadro della voce dice il motivo senza campi, la
  voce nuova non può scegliere quell'obbligo, l'avviso del contenuto dice che il modulo è
  sospeso, la colonna "Sul sito" lo dice, la pagina pubblica delle voci di quel modulo
  dice che i dati non sono disponibili (anche quando non ci sono dati compilati: il modulo
  stesso non lo è), e chi può attivare i plugin vede in bacheca un avviso per obbligo con
  il motivo.
- **Codice di prima.** Si risolve nella lettura del catalogo (`versione()` e
  `contenuti()`), quindi validazione, modulo, pagina e scarico lo leggono senza saperlo; il
  dato salvato non si riscrive. "Schema da chiarire" vale nel riquadro, nella colonna e
  nella pagina pubblica, dove la voce non compare.
- **TRASP-26** è segnato fatto: con questo passo il dato resta legato ai file con cui è
  stato controllato anche quando l'Autorità ripubblica lo stesso numero lo stesso giorno.

Le rotture volute, ciascuna da sola, con le prove di catalogo, motore, schemi ufficiali,
moduli e pubblicazione: 31, tutte rosse (una sopravviveva, la frase con la data del testo
per due versioni con lo stesso numero e date diverse; ora la prova la copre).
