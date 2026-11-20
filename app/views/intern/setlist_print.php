<?php
// Druckversion nach Band-Vorlage: pro Set eine A4-Seite.
// Kopf: Titel links (unterstrichen), Logo rechts; darunter die Songs 32 pt fett.
// Passt ein Set nicht auf die Seite, wird die Schrift automatisch verkleinert —
// gerechnet mit knappen Rändern (10/12 mm) und Umbruch langer Titel.

// Sets an den Pausen-Markern trennen (is_break 1 = Pause, 2 = Zugabe-Strich)
$sets = [[]];
foreach ($entries as $entry) {
  if ((int) $entry['is_break'] === 1) {
    $sets[] = [];
  } else {
    $sets[count($sets) - 1][] = $entry;
  }
}
$sets = array_values(array_filter($sets, fn($s) => $s !== []));

// Logo-Ecke und Wasserzeichen kommen aus dem gemeinsamen Druckkopf (#304) —
// welches Bild, ob überhaupt, und woher der Ersatz kommt, entscheidet er.
$printDoc = 'setlist';

// Infozeile: ganzer Gig (alle Sets zusammen)
$songCount = count(array_filter($entries, fn($x) => !$x['is_break']));
$totalMin = (int) round(array_sum(array_map(fn($x) => (int) ($x['duration_sec'] ?? 0), $entries)) / 60);
$pauseCount = count(array_filter($entries, fn($x) => (int) $x['is_break'] === 1));
// „zzgl." und nicht „mit": Die Minuten sind Spielzeit, die Pause kommt obendrauf.
// „mit Pause" ließ die Zahl wie die Gesamtdauer des Abends lesen, und danach
// richtet der Veranstalter seinen Ablauf (#243).
$pauseText = $pauseCount === 0 ? ''
  : ($pauseCount === 1 ? t('sl_print_plus_break')
     : str_replace('%1', (string) $pauseCount, t('sl_print_plus_breaks')));

// Startwert für die Schriftgröße pro Set. Das letzte Wort hat der Browser
// (print-fit.js misst und passt an) — diese Rechnung gilt, wenn kein JavaScript
// läuft, und soll deshalb eher etwas zu klein als zu groß liegen.
//
// Bedruckbar: 296 mm Blatt − 12 mm oben − 10 mm unten − Kopfblock (Logo bis
// 22 mm, Infozeile, 8 mm Abstand ≈ 45 mm) ≈ 230 mm. Eine Liedzeile braucht
// F pt × 0,3528 mm/pt × 1,18 ≈ 0,42×F mm. Eine nackte Trennlinie ist KEINE
// Textzeile: sie braucht rund 3 mm, unabhängig von der Schrift. Trägt sie ein
// Wort (Zugabe, Ansage), ist sie so hoch wie das Wort — 45 % der Schrift, also
// 0,45×F pt × 1,2 × 0,3528 ≈ 0,19×F mm, plus 2,5 mm Abstände (#253).
//
// Und der Umbruch hängt an der Schrift, nicht an einer festen Zeichenzahl: In
// die 182 mm Textbreite passen bei 32 pt etwa 28 Zeichen, also grob 900/F. Bei
// 25 pt sind das 36 — „Du hast den Farbfilm vergessen" passt dort längst in eine
// Zeile, und genau dafür hatte die alte Rechnung eine Zeile verschenkt (#252).
//
// Seit #430 steht der Titel nie mehr umgebrochen da, dafuer duerfen Interpret,
// Notiz, BPM und Laenge daneben zwei Zeilen fuellen — die zusammen seit #431
// so hoch sind wie EINE Titelzeile. Deshalb zaehlt hier wieder eine Zeile je
// Lied: Ob das Beiwerk danebenpasst oder umbricht, aendert an der Hoehe
// nichts mehr.
$fontFor = function (array $set): int {
  $linien = 0;      // nackte Trennlinien
  $beschriftet = 0; // Trennlinien mit Wort darin
  $titel = [];
  foreach ($set as $entry) {
    $art = (int) $entry['is_break'];
    if ($art === 2) { $beschriftet++; continue; }
    if ($art === 3) { (string) $entry['item_note'] !== '' ? $beschriftet++ : $linien++; continue; }
    $titel[] = mb_strlen((string) $entry['title']);
  }
  $passt = function (int $f) use ($linien, $beschriftet, $titel): bool {
    $zeichen = max(12, intdiv(900, $f));
    $mm = $linien * 3.0 + $beschriftet * (0.19 * $f + 2.5);
    foreach ($titel as $len) $mm += 0.42 * $f * (int) ceil($len / $zeichen);
    return $mm <= 230.0;
  };
  for ($f = 32; $f > 14; $f--) if ($passt($f)) return $f;
  return 14;
};
?>
<!DOCTYPE html>
<html lang="de">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Setlist · <?= e($setlist['name']) ?></title>
  <style>
<?php require BASE_DIR . '/app/views/intern/_print_style.php'; ?>
    /* Eigenes Blatt: feste Höhe, weil pro Set genau eine Seite gedruckt wird und
       die Schriftgröße darauf gerechnet ist. Knappere Ränder als sonst — jeder
       Millimeter hier ist unten eine Zeile Repertoire. */
    .sheet { height: 296mm; padding: 12mm 14mm 10mm; break-after: page; overflow: hidden; }
    .sheet:last-child { break-after: auto; }
    /* Der Titel bleibt auf einer Zeile: „Setlist Mittwochs Konzert Gemeindehalle –
       19. August 2026" brach neben dem Logo um und stand zweizeilig unter dem
       Bandnamen. Ein Kopf, der über zwei Zeilen läuft, drückt die Songs nach
       unten — und auf einem Blatt, das ohnehin knapp ist, kostet das eine Zeile
       Repertoire. Nur der Titel selbst wird schmaler, wenn der Platz nicht
       reicht; umgebrochen wird er nicht (#240). */
    .head {
      font-weight: 700;
      text-decoration: underline;
      font-size: 14pt;
      white-space: nowrap;
      /* Damit der Flex-Kasten den Titel schrumpfen lässt statt ihn zu brechen */
      min-width: 0;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    /* Lange Namen: eine Stufe kleiner, statt abgeschnitten zu werden. */
    .head.head-long { font-size: 12pt; }
    .head.head-verylong { font-size: 10.5pt; }
    .sub { font-size: 12pt; margin-top: 4mm; line-height: 1.35; }
    /* Größer als auf den anderen Bögen: Die Setliste liest jemand aus zwei
       Metern Entfernung, im Halbdunkel, auf der Bühne. */
    .logo img { max-height: 22mm; max-width: 75mm; }
    .logo .bandname { font-size: 22pt; }
    .songs { margin-top: 8mm; position: relative; z-index: 1; }
    .song { font-weight: 700; line-height: 1.18; }
    /* Schmale Schrift auf dem ganzen Blatt — nur der Liedtitel nicht (#430).
       Der Titel ist das, was vom Notenpult aus gelesen wird; alles andere muss
       nur auffindbar sein. Schmal gesetzt passt es überhaupt erst daneben.

       Mitgeliefert und nicht erbeten (#433): Windows und macOS haben Arial
       Narrow, Linux Liberation Sans Narrow, Android sans-serif-condensed —
       iOS keines davon, und dann druckte dieselbe Setliste je nach Gerät
       anders. Saira Extra Condensed ist die schmalste der geprüften freien
       Schriften: 64 % der Arial-Breite. Die Systemschnitte bleiben als
       Rückfall dahinter stehen, falls die Datei einmal nicht ankommt.

       font-display: block — lieber einen Wimpernschlag warten als das Blatt
       in der falschen Schrift ausmessen; print-fit.js rechnet mit dem, was da
       ist. Die Datei liegt lokal, das sind Millisekunden. */
    @font-face {
      font-family: 'Saira Extra Condensed';
      font-style: normal;
      font-weight: 400;
      font-display: block;
      src: url('<?= e(asset('/assets/fonts/saira-extracondensed-400.woff2')) ?>') format('woff2');
    }
    @font-face {
      font-family: 'Saira Extra Condensed';
      font-style: normal;
      font-weight: 700;
      font-display: block;
      src: url('<?= e(asset('/assets/fonts/saira-extracondensed-700.woff2')) ?>') format('woff2');
    }
    .sheet {
      font-family: 'Saira Extra Condensed', 'Arial Narrow', 'Liberation Sans Narrow',
                   'Nimbus Sans Narrow', 'Roboto Condensed', sans-serif-condensed,
                   Calibri, Arial, sans-serif;
      font-stretch: condensed;
    }
    .songline .titel { font-family: Calibri, Arial, Helvetica, sans-serif; font-stretch: normal; }
    /* Titel links, alles Weitere daneben — und das darf zwei Zeilen hoch sein
       (#430). Der Titel bricht nie um: white-space hält ihn zusammen, und wird
       es zu eng, sieht print-fit.js den Überlauf und verkleinert. */
    .songline { display: flex; align-items: center; gap: 0 0.45em; }
    .songline .titel { white-space: nowrap; }
    /* Zwei Zeilen Beiwerk sind so hoch wie eine Zeile Titel (#431).
       Der Kasten steht auf halber Größe und behält die Zeilenhöhe 1,18 —
       2 × 1,18 × 0,5 = 1,18, also genau eine Titelzeile. Ein Lied ist damit
       immer gleich hoch, ob der Bandname danebenpasst oder unter die BPM
       rutscht; vorher wurde die Zeile doppelt so hoch, und das ganze Set
       bezahlte es mit kleinerer Schrift.
       Mittig und nicht auf der Grundlinie: Bei zwei Zeilen gäbe die
       Grundlinie der ersten den Ton an, und die zweite hinge unter dem
       Titel heraus. */
    .songline .meta { flex: 1 1 auto; min-width: 0; font-size: 50%; line-height: 1.18; }
    /* Innerhalb des Kastens wieder relativ zu IHM, sonst halbiert sich alles
       ein zweites Mal. */
    .songline .meta .feld { font-size: 100%; }
    .song .note { font-weight: 400; font-size: 55%; }
    /* Die Ansage faellt durch Fettung auf und nicht durch Groesse: Eine groessere
       Schrift macht ihre Zeile hoeher, und dann sind zwei Zeilen Beiwerk eben
       NICHT mehr so hoch wie eine Titelzeile. Genau daran ist die erste Fassung
       von #431 gescheitert — sichtbar nur im Haertefall mit zwei Zeilen. */
    .songline .meta .note { font-size: 100%; font-weight: 700; }
    /* Waehlbare Zusatzfelder (#255): Sie stehen immer im HTML und werden ueber
       Klassen am body eingeschaltet — so wirkt ein Haken sofort, ohne die Seite
       neu zu laden, und der Druck nimmt genau das mit, was zu sehen ist. */
    .feld { display: none; font-weight: 400; font-size: 50%; }
    /* Ein Punkt ist ein Ding und bleibt eins (#432): Trennzeichen und Wert
       gehören zusammen, und ein Bandname wird nicht in der Mitte zerrissen.
       Umgebrochen wird ZWISCHEN den Punkten — die Gelegenheit dazu ist das
       Leerzeichen, das im HTML zwischen den Spannen steht. Deshalb trägt das
       Trennzeichen hier keines mehr vorn: Es saß in der nicht trennbaren
       Spanne und hätte den Abstand verdoppelt. */
    .songline .meta .feld, .songline .meta .note { white-space: nowrap; }
    .feld::before { content: '· '; }
    body.mit-interpret .feld-interpret,
    body.mit-jahr .feld-jahr,
    body.mit-bpm .feld-bpm,
    body.mit-zeit .feld-zeit { display: inline; }
    .notiz-kurz { display: none; }
    body.mit-notiz-kurz .notiz-kurz { display: inline; }
    .notiz-lang { display: none; font-weight: 400; font-size: 50%; white-space: pre-line; }
    body.mit-notiz-lang .notiz-lang { display: block; }
    /* Zugabe: das Wort steht IN der Linie, wie es auf dem Papier gezogen wird —
       ein kurzes Stück voraus, dann das Wort, dann die Linie bis zum Rand. Durch-
       gezogen und dicker als die Sprechpause: Die trennt innerhalb des Sets, die
       Zugabe trennt, was nur bei Zugabe gespielt wird (#253). */
    .encore-rule { display: flex; align-items: center; gap: 2mm; margin: 1.5mm 0; border: 0; }
    .encore-rule::before { content: ''; flex: 0 0 8mm; border-top: 0.6mm solid #000; }
    .encore-rule::after { content: ''; flex: 1; border-top: 0.6mm solid #000; }
    .encore-rule span { font-size: 45%; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; white-space: nowrap; }
    /* Sprechpause: gestrichelt und dünner als der Zugabe-Strich — auf einen Blick
       zu unterscheiden, auch aus zwei Metern auf einem Notenpult (#241). */
    .block-line { border: 0; border-top: 0.35mm dashed #000; margin: 1.5mm 0; }
    /* Mit Anweisung: der Text sitzt in der Linie, links ausgerichtet, damit das
       Auge ihn beim Abwärtslesen findet. */
    .block-rule { display: flex; align-items: center; gap: 2mm; margin: 1.5mm 0; }
    .block-rule::after { content: ''; flex: 1; border-top: 0.35mm dashed #000; }
    .block-rule span { font-size: 45%; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; }
    /* Eine Ansage gilt für das, was UNTER der Linie kommt — deshalb sitzt sie
       optisch näher daran als an den Liedern darüber (#241). */
    .block-rule { margin: 2mm 0 0.5mm; }
    /* Die Klammer vom Zettel: Titel links, geschweifte Klammer rechts daneben,
       Anweisung dahinter. Gezeichnet aus einem Rahmen mit runden Ecken — das
       kommt der Handschrift näher als eine Glyphe, die je Drucker anders sitzt
       und bei zwei Zeilen zu groß wäre (#242). */
    .braced { display: flex; align-items: stretch; gap: 2mm; }
    .braced-songs { flex: 0 1 auto; }
    .brace {
      flex: 0 0 2.5mm;
      border: 0.5mm solid #000;
      border-left: 0;
      border-radius: 0 3mm 3mm 0;
      margin: 0.8mm 0;
    }
    .brace-note {
      align-self: center;
      font-size: 45%;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.04em;
      white-space: nowrap;
    }
  </style>
</head>
<body>
  <?php // Gemessen statt geschätzt: print-fit.js vergrößert die Schrift, solange
          // die Liste auf das Blatt passt. Ohne JavaScript bleibt der Startwert
          // von oben stehen — dann ist der Ausdruck kleiner, aber nie zu groß. ?>
  <script src="<?= e(asset('/assets/print-fit.js')) ?>" defer></script>
  <script src="<?= e(asset('/assets/print-fields.js')) ?>" defer></script>
  <?php
    // Zurück zur Setliste, aus der der Ausdruck geöffnet wurde (#263) — oder
    // auf die Seite eines Gasts, wenn der hier liest (#294).
    $zurueckUrl = $zurueckUrl ?? '/intern/setlists/' . (int) $setlist['id'];
    ob_start(); ?>
      <strong><?= e(t('sl_print_fields')) ?></strong>
      <label><input type="checkbox" data-feld="interpret"> <?= e(t('songs_col_original')) ?></label>
      <label><input type="checkbox" data-feld="jahr"> <?= e(t('song_year')) ?></label>
      <label><input type="checkbox" data-feld="bpm"> BPM</label>
      <label><input type="checkbox" data-feld="zeit"> <?= e(t('sl_print_f_time')) ?></label>
      <label><?= e(t('notes')) ?>
        <select data-notiz>
          <option value="">— <?= e(t('sl_print_f_off')) ?> —</option>
          <option value="kurz" selected><?= e(t('sl_print_f_first')) ?></option>
          <option value="lang"><?= e(t('sl_print_f_full')) ?></option>
        </select>
      </label>
    <?php $leisteExtra = ob_get_clean();
    require BASE_DIR . '/app/views/intern/_printbar.php'; ?>
<?php
  // EINE Groesse fuer alle Blaetter (#434): Jeder Satz fuer sich gerechnet
  // ergab drei verschiedene Groessen in einem Ausdruck — 30, 32, 26 pt —, und
  // beim Umblaettern sprang die Schrift. Die Blaetter gehoeren zusammen und
  // sollen auch so aussehen. Genommen wird die kleinste, denn sie ist die
  // einzige, bei der jeder Satz noch auf sein Blatt passt.
  $fontSize = min(array_map($fontFor, $sets));
?>
  <?php foreach ($sets as $set): ?>
    <div class="sheet">
      <?= print_watermark_html($printDoc) ?>
      <div class="head-row">
        <div>
          <?php // Je länger der Name, desto kleiner die Zeile — gerechnet, nicht
              // geraten: 14 pt tragen etwa 46 Zeichen neben dem Logo. ?>
        <?php $headText = 'Setlist ' . $setlist['name']; ?>
        <?php $headClass = mb_strlen($headText) > 62 ? ' head-verylong' : (mb_strlen($headText) > 46 ? ' head-long' : ''); ?>
        <div class="head<?= $headClass ?>"><?= e($headText) ?></div>
          <?php // Eine Zeile, nicht zwei: „38 Songs = 130 Min zzgl. Pause" liest
                // sich in einem Blick, und der Kopf bleibt flach — jede Zeile hier
                // fehlt unten beim Repertoire. ?>
          <div class="sub"><?= e(str_replace('%1', (string) $songCount, t('sl_print_songs'))) ?><?php
            if ($totalMin > 0): ?> = <?= e(str_replace('%1', (string) $totalMin, t('sl_print_min'))) ?><?php endif; ?><?php
            if ($pauseText !== ''): ?> <?= e($pauseText) ?><?php endif; ?></div>
        </div>
        <?= print_logo_html($printDoc) ?>
      </div>
      <div class="songs" style="font-size: <?= $fontSize ?>pt">
        <?php
          // Zeilen mit derselben Klammernummer zu Gruppen zusammenfassen — die
          // gezeichnete Klammer vom Zettel (#242). Alles ohne Nummer bleibt für
          // sich; die Reihenfolge bleibt in jedem Fall die der Setliste.
          $gruppen = [];
          foreach ($set as $entry) {
            $nr = $entry['bracket'] !== null ? (int) $entry['bracket'] : 0;
            $letzte = $gruppen ? array_key_last($gruppen) : null;
            if ($nr > 0 && $letzte !== null && $gruppen[$letzte]['nr'] === $nr) {
              $gruppen[$letzte]['zeilen'][] = $entry;
            } else {
              $gruppen[] = ['nr' => $nr, 'zeilen' => [$entry]];
            }
          }
        ?>
        <?php foreach ($gruppen as $gruppe): ?>
        <?php // Eine Klammer nur, wo sie etwas umfasst — über einer Zeile wäre sie Zierrat. ?>
        <?php $geklammert = $gruppe['nr'] > 0 && count($gruppe['zeilen']) > 1; ?>
        <?php $klammerText = $geklammert ? (string) $gruppe['zeilen'][0]['bracket_note'] : ''; ?>
        <?php if ($geklammert): ?><div class="braced"><div class="braced-songs"><?php endif; ?>
        <?php foreach ($gruppe['zeilen'] as $entry): ?>
          <?php if ((int) $entry['is_break'] === 2): ?>
            <div class="encore-rule"><span><?= e(t('sl_encore_word')) ?></span></div>
          <?php elseif ((int) $entry['is_break'] === 3): ?>
            <?php // Sprechpause wie der Strich auf dem Papier — gestrichelt, damit
                  // sie sich vom durchgezogenen Zugabe-Strich unterscheidet. Steht
                  // eine Anweisung dabei, steht sie in der Linie (#241). ?>
            <?php if ((string) $entry['item_note'] !== ''): ?>
              <div class="block-rule"><span><?= e($entry['item_note']) ?></span></div>
            <?php else: ?>
              <hr class="block-line">
            <?php endif; ?>
          <?php else: ?>
            <?php // Die Anweisung der Zeile gilt für diesen Abend und steht immer da.
                  // Die Notiz am Lied gilt immer — was davon mitkommt, entscheidet
                  // die Auswahl in der Leiste (#255). ?>
            <?php $zuruf = (string) $entry['item_note']; ?>
            <?php $notizKurz = song_note_cue((string) $entry['notes']); ?>
            <?php $notizLang = trim((string) $entry['notes']); ?>
            <?php // Titel und Zusatzfelder stehen in einer eigenen Hülle (#428):
                  // print-fit.js misst daran, ob die Zeile umgebrochen ist, und
                  // verkleinert so lange, bis jedes Lied wieder auf einer Zeile
                  // steht. Ein Bandname wie „Me First and the Gimme Gimmes“
                  // schob die Zeile sonst über die Breite, und der Name stand
                  // allein darunter. Die lange Notiz bleibt draußen — sie ist ein
                  // eigener Block und soll eine eigene Zeile haben. ?>
            <div class="song">
              <?php // Zwischen den Spannen steht je ein Leerzeichen, und das ist keine
                    // Formatierung, sondern die einzige Stelle, an der das Beiwerk
                    // umbrechen darf (#432). Ohne es hängen alle Punkte in einer
                    // untrennbaren Reihe und die zweite Zeile aus #430 gäbe es
                    // nicht mehr. ?>
              <span class="songline"><span class="titel"><?= e($entry['title']) ?></span><span class="meta"><?php
                if ($zuruf !== ''): ?><span class="note">(<?= e($zuruf) ?>)</span> <?php endif;
                if ($notizKurz !== '' && $notizKurz !== $zuruf): ?><span class="note notiz-kurz">(<?= e($notizKurz) ?>)</span> <?php endif;
                if ($entry['artist']): ?><span class="feld feld-interpret"><?= e($entry['artist']) ?></span> <?php endif;
                if ($entry['release_year']): ?><span class="feld feld-jahr"><?= (int) $entry['release_year'] ?></span> <?php endif;
                if ($entry['tempo']): ?><span class="feld feld-bpm"><?= e($entry['tempo']) ?></span> <?php endif;
                if ($entry['duration_sec']): ?><span class="feld feld-zeit"><?= fmt_duration((int) $entry['duration_sec']) ?></span><?php endif;
              ?></span></span>
              <?php if ($notizLang !== ''): ?><span class="notiz-lang"><?= e($notizLang) ?></span><?php endif; ?>
            </div>
          <?php endif; ?>
        <?php endforeach; ?>
        <?php if ($geklammert): ?>
          </div>
          <?php // Die Klammer selbst: rechts neben den Titeln, mit der Anweisung
                // daneben — so wie sie auf dem Zettel gezeichnet ist. ?>
          <div class="brace" aria-hidden="true"></div>
          <?php if ($klammerText !== ''): ?><div class="brace-note"><?= e($klammerText) ?></div><?php endif; ?>
        </div>
        <?php endif; ?>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endforeach; ?>
</body>
</html>
