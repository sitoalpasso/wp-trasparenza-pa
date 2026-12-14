# Ruoli della redazione

Scheda di lavorazione, 14 dicembre 2026. Primo passo del punto 1 del
[piano per chiudere i requisiti aperti](piano-requisiti-aperti.md): TRASP-28, parte
dei ruoli. Righe di collaudo T-173..T-176.

## Il problema

Oggi tutto il lavoro sulla sezione lo fa l'amministratore del sito: è il solo ruolo
che riceve i permessi delle voci e dei contenuti. Le istruzioni operative dell'Autorità
distinguono invece chi prepara e pubblica il dato da chi lo **valida**: è il
responsabile della validazione che, se trova difformità, segnala al responsabile della
trasparenza che il dato è pubblicabile provvisoriamente o non è pubblicabile. Gli
stati (PR 1b) e la segnalazione (PR 1c) hanno bisogno prima di sapere **chi** può
validare.

## Cosa si costruisce

Due ruoli propri del componente e un permesso nuovo.

| Ruolo | Identificativo | Riceve |
|---|---|---|
| Redattore della trasparenza | `trasparenza_pa_redattore` | i permessi delle voci e dei contenuti che oggi ha l'amministratore, compresa la consultazione dei contenuti scaduti (serve a rispondere all'accesso civico). Quindi **pubblica, modifica e cancella anche i contenuti pubblicati degli altri**: è il responsabile della pubblicazione delle istruzioni operative, non un collaboratore che propone |
| Responsabile della validazione | `trasparenza_pa_validatore` | gli stessi, più il permesso di validare |

Il permesso di validare (`trasparenza_pa_validazione`) da solo non fa niente in questa
PR: lo useranno gli stati della PR 1b. Arriva insieme ai ruoli perché la scelta su chi
lo riceve è la stessa.

Nessuno dei due ruoli riceve il permesso di amministrare la sezione (stato delle voci,
responsabile, accesso civico, rinvii, importazione): resta dell'amministratore o di chi
l'ente sceglie.

## Le regole

1. **I ruoli nascono una volta.** Si creano alla prima versione che li porta e la
   nascita si ricorda in un'opzione solo dopo averli riletti dalla banca dati. Un ente
   che toglie un ruolo ha fatto una scelta: un aggiornamento non lo ricrea.
2. **I permessi delle voci e dei contenuti si completano a ogni versione** sui ruoli che
   ci sono, come oggi per l'amministratore: una versione nuova porta con sé i permessi
   nuovi. Un ruolo tolto si salta.
3. **Il permesso di validare va una volta sola**, alla nascita dei ruoli, al
   responsabile della validazione e all'amministratore. Stessa ragione del permesso di
   amministrare la sezione: un ente che lo toglie all'amministratore per riservarlo al
   validatore non se lo ritrova restituito da un aggiornamento.
4. **Un ruolo con lo stesso identificativo che non è nostro non si tocca.** I ruoli
   nostri portano un permesso che fa da marcatore. Se esiste già un ruolo con lo stesso
   identificativo senza marcatore, nessun ruolo si crea, nessun permesso si dà, e in
   bacheca compare un avviso che dice quale ruolo rinominare o togliere: adottarlo
   darebbe i permessi della sezione a chiunque lo possieda già.
5. **Una lettura fallita non tocca i ruoli.** Se non si riesce a leggere se i ruoli sono
   già nati, non si crea niente e si ritenta, con avviso.
6. **Una nascita non riuscita non blocca il cambio di versione.** I permessi vanno ai
   ruoli che ci sono e la versione si ricorda lo stesso: un ruolo omonimo di altri
   aspetta una persona, e ritentare a ogni richiesta, pagine pubbliche comprese,
   costerebbe letture e scritture senza risolvere niente. La nascita si ritenta **solo
   all'apertura della bacheca**, finché il ricordo della nascita manca, e l'avviso resta
   finché non riesce. Riuscita, i ruoli nati ricevono subito i permessi delle voci e dei
   contenuti; se quei permessi non risultano scritti, si cancella la versione installata,
   così la richiesta dopo rifà il giro del cambio di versione e li ritenta, con l'avviso.
7. **Anche il ricordo della nascita si rilegge.** Se la scrittura dell'opzione va persa,
   al cambio di versione dopo i ruoli risulterebbero mai nati e un ruolo o un permesso
   tolto dall'ente tornerebbe: finché il ricordo non risulta scritto, la bacheca
   ritenta.
8. **Ogni scrittura si rilegge** dalla banca dati e non dall'oggetto in memoria, come
   per i permessi di oggi.

## Fuori da questa PR

- **Togliere un permesso.** `Permessi::applica()` aggiunge e non toglie mai. Se uno dei
  passi dopo dovesse levare un permesso a un ruolo (per esempio la pubblicazione dei dati
  su modulo al redattore, PR 1b), servirà un meccanismo apposito, che oggi non c'è.
- **Pulizia alla rimozione del componente.** Non c'è `uninstall.php`: togliendo il
  componente restano nella banca dati i due ruoli, il permesso di validare
  sull'amministratore e i permessi delle voci e dei contenuti, come già oggi per
  l'amministratore. Si farà con una PR a parte sulla rimozione, insieme alle opzioni del
  componente, nel punto 4 del piano.

- Gli stati del dato e chi può passare da uno all'altro: PR 1b.
- La segnalazione al responsabile della trasparenza: PR 1c.
- La pubblicazione dei dati su modulo, ancora chiusa dalla riga T-40: PR 1d.

## Norme e fonti

| Regola | Fonte | Come è stata letta |
|---|---|---|
| Il responsabile della validazione, se i dati non sono conformi o non rispettano i requisiti di qualità, segnala al responsabile della trasparenza che il dato è pubblicabile provvisoriamente (difformità lievi, da sostituire appena ci sono dati conformi) o non pubblicabile (difformità macroscopiche) | delibera ANAC 495/2024, Allegato 4 "Istruzioni operative", confermato per tutti gli schemi dalla delibera ANAC 497/2025, punto 4 (a memoria) | letta il 14/12/2026 nella riproduzione testuale del Quaderno ANCI sulla trasparenza dei comuni (maggio 2025); il testo dell'Allegato sul sito dell'Autorità non è stato riaperto |
| Ruoli: responsabile della pubblicazione o trasmissione del dato; responsabile della validazione, per esempio il dirigente dell'ufficio che elabora i dati | come sopra | come sopra |
| Il responsabile della trasparenza controlla l'adempimento degli obblighi di pubblicazione | d.lgs. 33/2013, art. 43 | a memoria |

## Com'è andata

Costruito come scritto sopra, prove prima del codice. La versione interna passa a
0.3.0-alpha: è il cambio di versione che fa nascere i ruoli anche sui siti già installati.
Le rotture volute, ciascuna da sola, con `RuoliRedazioneTest` e le prove dei permessi di
prima (`GestioneStatiTest`, `DocumentiScadutiTest`, `VoceTest`), tutte rosse:

| Rottura | Prova rossa |
|---|---|
| Ruolo di altri completato come se fosse nostro | T-175 |
| Ruolo di altri non riconosciuto alla nascita | T-175 |
| Permesso di validare non dato all'amministratore | T-173 e prove dei permessi di prima |
| Permesso di validare dato anche al redattore | T-173 |
| Ruoli fatti rinascere a ogni versione | T-174 |
| Lettura fallita presa per "mai nati" | T-176 |
| Ruolo creato a metà non tolto | T-176 |
| Nascita non riletta dalla banca dati | T-176 |
| Nascita fallita che blocca il cambio di versione | T-175 |
| Nascita non ritentata nella bacheca | T-175 |
| Ritentata a ogni richiesta e non solo nella bacheca | T-175 |
| Ruoli nati nella bacheca senza i permessi | T-175 |
| Ricordo della nascita non riletto | T-176 |
| Permessi non scritti dopo la nascita in bacheca, senza ritentativo | T-176 |
| Una chiave generica tolta per sbaglio dall'elenco dei permessi (la prova scrive a mano l'elenco atteso) | T-173 |
| Redattore senza i permessi delle voci e dei contenuti | T-173 |
