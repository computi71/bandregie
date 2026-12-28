<?php
declare(strict_types=1);

// Demodaten: füllen eine frische Installation mit einer erfundenen Band, damit
// man alle Funktionen ausprobieren kann. Jede angelegte Zeile wird in demo_rows
// vermerkt — beim Entfernen wird ausschließlich das wieder gelöscht, echte
// Daten bleiben unangetastet.

// Die Demo legt Daueraufträge an und lässt sie gleich buchen. Selbst geholt,
// damit die Datei nicht davon abhängt, wer sie einbindet.
require_once __DIR__ . '/dauerauftrag.php';

/**
 * Ist die Installation schon in Gebrauch? Sobald ein Mitglied oder ein Termin
 * darin steht, den nicht die Demo angelegt hat, gehört sie einer Band — und
 * dann darf man ihr nicht mehr mit einem Klick eine zweite hineinschütten.
 *
 * Das erste Admin-Konto zählt nicht: das legt die Installation selbst an.
 */
function demo_in_real_use(): bool {
  foreach (['users', 'events'] as $table) {
    $extra = $table === 'users' ? " AND t.role <> 'admin'" : '';
    $row = row("SELECT COUNT(*) AS n FROM `$table` t
                WHERE NOT EXISTS (SELECT 1 FROM demo_rows d WHERE d.table_name = ? AND d.row_id = t.id)$extra",
               [$table]);
    if ((int) ($row['n'] ?? 0) > 0) return true;
  }
  return false;
}

function demo_installed(): bool {
  return (int) (row('SELECT COUNT(*) AS n FROM demo_rows')['n'] ?? 0) > 0;
}

/** Merkt sich eine angelegte Zeile und gibt ihre ID zurück. */
function demo_track(string $table, int $id): int {
  q('INSERT INTO demo_rows (table_name, row_id) VALUES (?,?)', [$table, $id]);
  return $id;
}

/** Legt eine Zeile an und vermerkt sie als Demodatum. */
function demo_insert(string $table, array $data): int {
  global $db;
  $cols = implode(', ', array_map(fn($c) => "`$c`", array_keys($data)));
  $marks = implode(',', array_fill(0, count($data), '?'));
  q("INSERT INTO `$table` ($cols) VALUES ($marks)", array_values($data));
  return demo_track($table, (int) $db->lastInsertId());
}

// Normale Installation: schlanke, mitgliederfreie Beispieldaten. Zeigt Songs,
// Setlist und einen Auftritt, ohne fremde Bandmitglieder in die echten Daten zu
// mischen. Rein additiv/getrackt — demo_remove() nimmt es sauber wieder mit.
function demo_install(): void {
  demo_run('demo_light_rows');
}

// Website-Demo (is_demo): die erfundene Band mit ihren Mitgliedern. Nur der
// Demo-Reset ruft das; eine normale Installation sieht es nie.
function demo_install_demoband(): void {
  demo_run('demoband_rows');
}

// Alles oder nichts — bricht etwas ab, bleibt keine halbe Demo zurück.
function demo_run(callable $seed): void {
  global $db;
  if (demo_installed()) return;
  $db->beginTransaction();
  try {
    $seed();
    // Die Tagesmail bleibt in den Beispieldaten aus (#332). Die erfundenen
    // Adressen gehen ins Leere, und eine Demo, die sich stuendlich neu
    // installiert, schriebe sonst stuendlich Post an niemanden - und ihr
    // Mailprotokoll voll. Wer sie ausprobieren will, schaltet sie im Profil an.
    q("UPDATE users SET digest_freq = 'aus'");
    $db->commit();
  } catch (Throwable $e) {
    $db->rollBack();
    throw $e;
  }
}

function demo_light_rows(): void {
  // Ein Ort, drei Songs mit Text, eine Setlist, ein anstehender Auftritt —
  // keine erfundenen Personen, keine Zusage-Umfragen.
  $d = fn(string $rel): string => date('Y-m-d', strtotime($rel));

  $venue = demo_insert('venues', [
    'name' => 'Sampleton Town Hall', 'city' => 'Sampleton',
    'address' => "3 Hall Lane\n12345 Sampleton",
    'contact_name' => 'Ms Sommer', 'contact_email' => 'buehne@example.com', 'contact_phone' => '0123 456789',
    'notes' => 'Stage 8 × 6 m, power 2 × 32 A, parking behind the hall.',
    // Feste Beispiel-Koordinaten (kein Geocoding-Abruf): so ist die punktgenaue
    // Navigation auch mit den Beispieldaten sichtbar.
    'lat' => '52.374500', 'lng' => '9.738600',
  ]);

  $lyrics = [
    'Summer Rain' => "[Strophe]\nGrey clouds gather over the town\nThe first drops fall on empty streets\n\n[Refrain]\nSummer rain, let it pour\nWash the dust from every door",
    'Neon Light' => "[Strophe]\nCity hums a lower key\nSigns are buzzing, half asleep\n\n[Refrain]\nNeon light, neon light\nColour up the empty night",
    'Last Train' => "[Strophe]\nPlatform empty, midnight cold\nOne more coffee, one more mile\n\n[Refrain]\nLast train, take me on\nBefore the night is gone",
  ];
  $songs = [];
  foreach ([
    ['Summer Rain', 'G', '128 BPM', 214],
    ['Neon Light', 'Am', '140 BPM', 186],
    ['Last Train', 'D', '96 BPM', 245],
  ] as [$title, $key, $tempo, $sec]) {
    $songs[] = demo_insert('songs', [
      'title' => $title, 'artist' => 'Own composition', 'song_key' => $key,
      'tempo' => $tempo, 'duration_sec' => $sec, 'status' => 'aktiv', 'notes' => '',
      'lyrics' => $lyrics[$title],
    ]);
  }

  $sl = demo_insert('setlists', ['name' => 'Example set', 'notes' => 'A short running order to try the stage view.']);
  $pos = 1;
  foreach ($songs as $sid) {
    demo_insert('setlist_songs', ['setlist_id' => $sl, 'song_id' => $sid, 'is_break' => 0, 'position' => $pos++]);
  }

  demo_insert('events', [
    'type' => 'gig', 'title' => 'Example gig at the town hall', 'date' => $d('+4 weeks'),
    'time' => '20:00', 'time_meet' => '18:00', 'time_end' => '23:00',
    'venue_id' => $venue, 'location' => '', 'notes' => 'An example event, so a gig has something to show.',
    // Intern: auf einem echten System soll kein Beispiel-Gig auf der
    // öffentlichen Bandseite auftauchen.
    'is_public' => 0, 'setlist_id' => $sl, 'status' => 'bestaetigt',
    'fee' => '750 €', 'invoice_no' => '', 'public_title' => '', 'public_link' => '', 'public_info' => '',
  ]);
}

function demoband_rows(): void {
  $d = fn(string $mod): string => date('Y-m-d', strtotime($mod));

  // --- Mitglieder. Zufallspasswörter, aber gemerkt: ohne sie sieht man die
  // Demo nur als Admin und nie als Mitglied oder Aushilfe — also gerade das
  // nicht, was die Rechte ausmachen. Sie landen einmalig in einer Datei
  // außerhalb des Webroots.
  $logins = [];
  $pw = function (string $email) use (&$logins): string {
    $plain = bin2hex(random_bytes(6));
    $logins[$email] = $plain;
    return password_hash($plain, PASSWORD_DEFAULT);
  };
  $members = [];
  foreach ([
    ['Lisa', 'Berg', 'Lisa', 'lisa@example.com', 'Vocals'],
    ['Tom', 'Krause', 'Tommy', 'tom@example.com', 'Guitar'],
    ['Ines', 'Adler', '', 'ines@example.com', 'Bass'],
    ['Ben', 'Rauch', 'Benny', 'ben@example.com', 'Drums'],
  ] as [$first, $last, $stage, $mail, $instr]) {
    $members[] = demo_insert('users', [
      'name' => "$first $last", 'first_name' => $first, 'last_name' => $last,
      'stage_name' => $stage, 'email' => $mail,
      'password_hash' => $pw($mail), 'role' => 'member', 'instrument' => $instr,
      // Kein erzwungener Wechsel: das Passwort steht in der Datei und soll
      // zum Ausprobieren taugen. Mit der Demo verschwindet das Konto wieder.
      'must_change_pw' => 0,
    ]);
    // Ohne Rechte könnte die Demoband nichts öffnen
    perm_apply_template(end($members), 'member');
  }

  // --- Veranstaltungsorte
  // Feste Beispiel-Koordinaten (kein Geocoding-Abruf): so zeigt die Demo auch
  // die punktgenaue Navigation und die GPS-Zuordnung von Fotos zu Terminen.
  $venue1 = demo_insert('venues', [
    'name' => 'Sampleton Town Hall', 'city' => 'Sampleton',
    'address' => "3 Hall Lane
12345 Sampleton",
    'contact_name' => 'Ms Sommer', 'contact_email' => 'buehne@example.com',
    'contact_phone' => '0123 456789',
    'notes' => 'Stage 8 × 6 m, power 2 × 32 A, parking right behind the hall.',
    'lat' => '52.374500', 'lng' => '9.738600',
  ]);
  $venue2 = demo_insert('venues', [
    'name' => 'Exampleton Barn', 'city' => 'Exampleton',
    'address' => "1 Village Road
12346 Exampleton",
    'contact_name' => 'Mr Winter', 'contact_email' => 'scheune@example.com',
    'contact_phone' => '0123 987654',
    'notes' => 'Small stage, house PA available. Access along the field track.',
    'lat' => '52.520000', 'lng' => '13.405000',
  ]);

  // --- Songs (frei erfundene Titel, damit keine echten Rechte berührt werden)
  // Ein paar bekommen frei erfundene Beispieltexte und einen Notizzettel — kein
  // fremder Songtext, alles Platzhalter —, damit Teleprompter, Abschnitts-Farben
  // und die Akkord-Ansicht (feste Zeichenbreite) sofort etwas zeigen. Die
  // Notdocs stehen bündig links, damit die Akkorde über den Silben bleiben.
  $demoLyrics = [
    'Summer Rain' => <<<'TXT'
[Strophe]
Grey clouds gather over the town
The first drops fall on empty streets
We take the long way, umbrella down
And count the puddles under our feet

[Refrain]
Summer rain, let it pour
Wash the dust from every door
Summer rain, fall on me
This is where I want to be

[Strophe]
The neon flickers, taxis hiss
A busker plays beneath the eaves
We share a laugh, we share a wish
And dance the way the weather leaves

[Bridge]
And when it clears, the sky turns gold
We're soaked right through, but we don't mind

[Solo]

[Refrain]
Summer rain, fall on me
This is where I want to be

[Outro]
Let it pour, let it pour
TXT,
    'Neon Light' => <<<'TXT'
[Strophe]
City hums a lower key
Signs are buzzing, half asleep
We walk where no one else will be
Promises we mean to keep

[Refrain]
Neon light, neon light
Colour up the empty night
Neon light, burning slow
Show us all the way to go

[Bridge]
Turn it down, turn it low
Let the quiet have its show

[Refrain]
Neon light, burning slow
Show us all the way to go
TXT,
    'Last Train' => <<<'TXT'
[Strophe]
Platform empty, midnight cold
One more coffee, one more mile
The last train's here, the story's told
We ride it home in single file

[Refrain]
Last train, take me on
Before the night is gone
Last train, one more time
Down the old familiar line
TXT,
  ];
  $demoChords = [
    'Summer Rain' => <<<'TXT'
[Intro]
G  D  Em  C

[Strophe]
G                 D
Grey clouds gather over the town
Em                 C
The first drops fall on empty streets

[Refrain]
C         G        D
Summer rain, let it pour
C         G           D
Wash the dust from every door

[Bridge]
Em  C  G  D    (quiet, 2x)

[Solo]
G  D  Em  C    (over the verse)
TXT,
    'Neon Light' => <<<'TXT'
[Strophe]
Am        F
City hums a lower key
C         G
Signs are buzzing, half asleep

[Refrain]
F      C      G
Neon light, neon light
F      C          G
Colour up the empty night
TXT,
  ];
  $songs = [];
  foreach ([
    ['Summer Rain', 'Own composition', 'G', '128 BPM', 214, 'aktiv'],
    ['Neon Light', 'Own composition', 'Am', '140 BPM', 186, 'aktiv'],
    ['Last Train', 'Own composition', 'D', '96 BPM', 245, 'aktiv'],
    ['New Shores', 'Own composition', 'C', '132 BPM', 198, 'aktiv'],
    ['Cold Coffee', 'Own composition', 'Em', '150 BPM', 172, 'aktiv'],
    ['Between the Lines', 'Own composition', 'F', '88 BPM', 262, 'aktiv'],
    ['Tailwind', 'Own composition', 'A', '160 BPM', 205, 'in_arbeit'],
    ['Night Shift', 'Own composition', 'Bm', '118 BPM', 228, 'in_arbeit'],
    ['Old Road', 'Own composition', 'G', '104 BPM', 190, 'demo'],
    ['Untitled', 'Own composition', 'C', '', 0, 'vorschlag'],
  ] as [$title, $artist, $key, $tempo, $sec, $status]) {
    $songs[] = demo_insert('songs', [
      'title' => $title, 'artist' => $artist, 'song_key' => $key,
      'tempo' => $tempo, 'duration_sec' => $sec, 'status' => $status,
      'notes' => '',
      'lyrics' => $demoLyrics[$title] ?? '',
    ]);
  }

  // Notizzettel sind musikerspezifisch — ein paar Demo-Einträge, damit der
  // Teleprompter das Umschalten zwischen Musikern zeigt (Summer Rain hat zwei).
  // song_chords hat keinen Auto-Increment-Schlüssel — deshalb roh per q() und
  // nicht über demo_insert(): sonst versuchte der Teardown ein DELETE … WHERE id
  // und bräche ab. Aufräumen erledigt demo_remove über die Demo-Nutzer.
  q('INSERT INTO song_chords (song_id, user_id, content) VALUES (?,?,?)', [$songs[0], $members[0], $demoChords['Summer Rain']]);
  q('INSERT INTO song_chords (song_id, user_id, content) VALUES (?,?,?)', [$songs[1], $members[0], $demoChords['Neon Light']]);
  q('INSERT INTO song_chords (song_id, user_id, content) VALUES (?,?,?)', [$songs[0], $members[1], "[Intro]\nEm  C  G  D\n\n[Refrain]\nandere Lage:\nC  G  D  Em"]);

  // --- Setlists: eine gespielte (wird durch den vergangenen Gig fixiert)
  //     und eine für den nächsten Auftritt, mit Pause und Zugabe
  $slPast = demo_insert('setlists', ['name' => 'Summer festival — as played', 'notes' => 'Running order as agreed.']);
  $pos = 1;
  foreach (array_slice($songs, 0, 6) as $sid) {
    demo_insert('setlist_songs', ['setlist_id' => $slPast, 'song_id' => $sid, 'is_break' => 0, 'position' => $pos++]);
  }

  $slNext = demo_insert('setlists', ['name' => 'Next show', 'notes' => '']);
  $pos = 1;
  foreach (array_slice($songs, 0, 4) as $sid) {
    demo_insert('setlist_songs', ['setlist_id' => $slNext, 'song_id' => $sid, 'is_break' => 0, 'position' => $pos++]);
  }
  demo_insert('setlist_songs', ['setlist_id' => $slNext, 'song_id' => null, 'is_break' => 1, 'position' => $pos++]);
  foreach (array_slice($songs, 4, 2) as $sid) {
    demo_insert('setlist_songs', ['setlist_id' => $slNext, 'song_id' => $sid, 'is_break' => 0, 'position' => $pos++]);
  }
  demo_insert('setlist_songs', ['setlist_id' => $slNext, 'song_id' => null, 'is_break' => 2, 'position' => $pos++]);
  demo_insert('setlist_songs', ['setlist_id' => $slNext, 'song_id' => $songs[2], 'is_break' => 0, 'position' => $pos++]);

  // --- Termine: vergangener Gig (fixiert), kommender Gig, Probe, Besprechung
  $evPast = demo_insert('events', [
    'type' => 'gig', 'title' => 'Summer Festival Sampleton', 'date' => $d('-10 weeks'),
    'time' => '20:00', 'time_meet' => '17:00', 'time_end' => '23:00',
    'venue_id' => $venue1, 'location' => '', 'notes' => 'Went well, they asked for an encore.',
    'is_public' => 1, 'setlist_id' => $slPast, 'status' => 'bestaetigt',
    'fee' => '900 €', 'invoice_no' => 'R-2026-014', 'public_title' => '', 'public_link' => '', 'public_info' => '',
  ]);
  $evNext = demo_insert('events', [
    'type' => 'gig', 'title' => 'Exampleton Barn', 'date' => $d('+6 weeks'),
    'time' => '21:00', 'time_meet' => '18:00', 'time_end' => '00:30',
    'venue_id' => $venue2, 'location' => '', 'notes' => 'Bring our own PA, backline is provided.',
    'is_public' => 1, 'setlist_id' => $slNext, 'status' => 'bestaetigt',
    // Die Gage trägt demo_install_quote() ein, sobald das Angebot gerechnet ist.
    'fee' => '', 'invoice_no' => '', 'public_title' => '', 'public_link' => '',
    'public_info' => 'Doors at 8 pm', 'support_act' => 'The Sample Openers',
  ]);
  demo_insert('events', [
    'type' => 'probe', 'title' => 'Rehearsal before the show', 'date' => $d('+2 weeks'),
    'time' => '19:00', 'time_meet' => '', 'time_end' => '22:00', 'venue_id' => null,
    'location' => 'Rehearsal room', 'notes' => 'Run through the new songs.', 'is_public' => 0,
    'setlist_id' => null, 'status' => 'bestaetigt', 'fee' => '', 'invoice_no' => '',
    'public_title' => '', 'public_link' => '', 'public_info' => '',
  ]);
  demo_insert('events', [
    'type' => 'besprechung', 'title' => 'Band meeting', 'date' => $d('+3 days'),
    'time' => '19:30', 'time_meet' => '', 'time_end' => '21:00', 'venue_id' => null,
    'location' => 'Rehearsal room', 'notes' => 'Autumn planning, merch, photo session.',
    'is_public' => 0, 'setlist_id' => null, 'status' => 'bestaetigt', 'fee' => '',
    'invoice_no' => '', 'public_title' => '', 'public_link' => '', 'public_info' => '',
  ]);

  // --- Rückmeldungen und ein Kommentar am kommenden Gig
  foreach ([[0, 'yes'], [1, 'yes'], [2, 'maybe'], [3, 'no']] as [$i, $status]) {
    q('INSERT INTO attendance (event_id, user_id, status) VALUES (?,?,?)', [$evNext, $members[$i], $status]);
  }
  demo_insert('comments', [
    'event_id' => $evNext, 'user_id' => $members[1],
    'text' => 'I will bring the big amp, there is room in the car for two cabs.',
  ]);

  // --- Aufgaben
  // Aufgaben mit Zustaendigen, Quorum und Verknuepfungen (#366). Vorher hingen
  // drei Aufgaben am alten assigned_to, keine an einem Termin oder Lied - und
  // damit war von dem, was eine Aufgabe seit 2.x kann, in der Demo nichts zu
  // sehen: wer zustaendig ist, das persoenliche Haekchen, "2 von 3".
  //
  // Der Titel war ausserdem deutsch, mitten in einer durchweg englischen
  // Beispielband.
  $auf1 = demo_insert('tasks', [
    'title' => 'Send the tech rider to the promoter', 'notes' => '',
    'due_date' => $d('+10 days'), 'status' => 'offen', 'required_done' => 0,
  ]);
  // Nicht ueber demo_insert: Diese beiden Tabellen haben keinen eigenen
  // Schluessel, sondern einen zusammengesetzten. demo_insert merkte sich die
  // Nummer 0, und demo_remove loeschte dann „WHERE id = 0“ - eine Spalte, die
  // es dort nicht gibt. Aufgeraeumt werden sie weiter unten ueber die Aufgabe,
  // an der sie haengen.
  foreach ([$members[0], $members[1]] as $wer) {
    q('INSERT INTO task_assignees (task_id, user_id) VALUES (?,?)', [$auf1, $wer]);
  }
  q("INSERT INTO task_links (task_id, kind, item_id) VALUES (?, 'event', ?)", [$auf1, $evNext]);

  // Eine, bei der einer von dreien reicht - und einer hat schon abgehakt.
  // Daran zeigt sich "1 von 3" und der Haken mit Namen.
  $auf2 = demo_insert('tasks', [
    'title' => 'Pick new photos for the website',
    'notes' => 'Preferably from the summer festival.',
    'due_date' => $d('+3 weeks'), 'status' => 'offen', 'required_done' => 1,
  ]);
  foreach ([$members[1], $members[2], $members[3]] as $wer) {
    q('INSERT INTO task_assignees (task_id, user_id) VALUES (?,?)', [$auf2, $wer]);
  }

  // Eine am Lied: Der Vorschlag braucht noch einen Text.
  $auf3 = demo_insert('tasks', [
    'title' => 'Write a second verse', 'notes' => '',
    'due_date' => $d('+2 weeks'), 'status' => 'offen', 'required_done' => 0,
  ]);
  q('INSERT INTO task_assignees (task_id, user_id) VALUES (?,?)', [$auf3, $members[0]]);
  q("INSERT INTO task_links (task_id, kind, item_id) VALUES (?, 'song', ?)", [$auf3, $songs[9]]);

  // Und eine erledigte, damit der Unterschied zu sehen ist.
  $auf4 = demo_insert('tasks', [
    'title' => 'Book the trailer in for its test', 'notes' => '',
    'due_date' => $d('-1 week'), 'status' => 'erledigt', 'required_done' => 0,
  ]);
  q('INSERT INTO task_assignees (task_id, user_id, done_at) VALUES (?,?,?)',
    [$auf4, $members[3], date('Y-m-d H:i:s', strtotime('-8 days'))]);

  // --- Abwesenheit (erzeugt die Warnung beim Termin, falls sie zusammenfällt)
  demo_insert('absences', ['user_id' => $members[3], 'date_from' => $d('+13 days'),
    'date_to' => $d('+20 days'), 'note' => 'Holiday']);

  // --- Kasse
  $adminId = (int) (row("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")['id'] ?? 0) ?: null;
  foreach ([
    [$d('-10 weeks'), 'einnahme', 90000, 'gage', 'Summer Festival Sampleton', $evPast],
    [$d('-10 weeks'), 'ausgabe', 60000, 'ausschuettung', 'Payout summer festival', $evPast],
    [$d('-9 weeks'), 'einnahme', 4500, 'merch', 'T-shirt sales', null],
    [$d('-8 weeks'), 'ausgabe', 12000, 'equipment', 'New microphone cables', null],
    [$d('-6 weeks'), 'ausgabe', 15000, 'proberaum', 'Rehearsal room rent (quarterly)', null],
    [$d('-2 weeks'), 'ausgabe', 3200, 'verpflegung', 'Drinks for the rehearsal', null],
  ] as [$date, $type, $cents, $cat, $desc, $ev]) {
    demo_insert('finances', ['date' => $date, 'type' => $type, 'amount_cents' => $cents,
      'category' => $cat, 'description' => $desc, 'event_id' => $ev, 'member_id' => null,
      'created_by' => $adminId]);
  }

  // --- Kanalbelegung (die Inputliste im Stagerider)
  //
  // Der Port ist, was den Veranstalter angeht: da kommt das Kabel rein. Die
  // Kanalnummer ist unsere. Beim Playback zeigt „A11–A12" ein Stereopaar —
  // ein Eingang, zwei Buchsen, ungerade und gerade.
  foreach ([
    [1,  'A1',        'Kick drum', 'Large diaphragm, dynamic', ''],
    [2,  'A2',        'Snare', 'Dynamic, clip-on', ''],
    [3,  'A3',        'HiHat', 'Small diaphragm condenser', 'Phantom power +48 V'],
    [4,  'A4',        'Tom', 'Clip-on condenser', 'Phantom power +48 V'],
    [5,  'A5',        'Floor tom', 'Clip-on condenser', 'Phantom power +48 V'],
    [6,  'A6',        'Overhead left', 'Condenser', 'Phantom power +48 V'],
    [7,  'A7',        'Overhead right', 'Condenser', 'Phantom power +48 V'],
    [8,  'A8',        'Bass', 'DI box', ''],
    [9,  'A9',        'Guitar', 'Dynamic at the amp', ''],
    [10, 'A10',       'Vocals Lisa', 'Vocal microphone', ''],
    [11, 'A13',       'Vocals Tom', 'Vocal microphone', ''],
    [12, 'A11–A12',   'Playback', 'Stereo DI from the laptop', 'only on two songs'],
  ] as [$number, $patch, $name, $source, $chNotes]) {
    demo_insert('channels', ['number' => $number, 'patch' => $patch, 'name' => $name,
                             'source' => $source, 'notes' => $chNotes]);
  }

  // --- Equipment mit Fristen
  $eqTrailer = demo_insert('equipment', ['name' => 'Band trailer', 'category' => 'transport',
    'owner_id' => null, 'location' => 'Yard at the rehearsal room', 'is_standard' => 1,
    'notes' => 'Registration in the glovebox, spare wheel rear left.']);
  demo_insert('equipment_deadlines', ['equipment_id' => $eqTrailer, 'title' => 'Roadworthiness test',
    'due_date' => $d('+5 weeks'), 'interval_months' => 24, 'notes' => '']);
  demo_insert('equipment_deadlines', ['equipment_id' => $eqTrailer, 'title' => 'Insurance',
    'due_date' => $d('+4 months'), 'interval_months' => 12, 'notes' => '']);
  $eqPa = demo_insert('equipment', ['name' => 'PA system (2 tops, 2 subs)', 'category' => 'pa',
    'owner_id' => null, 'location' => 'Rehearsal room', 'is_standard' => 1,
    'notes' => 'Enough for about 300 people.']);
  demo_insert('equipment', ['name' => 'Light set with stands', 'category' => 'licht',
    'owner_id' => $members[3], 'location' => "at Ben's", 'is_standard' => 0, 'notes' => '',
    'purchased_on' => $d('-3 years'), 'price_cents' => 89000]);

  // Ein Koffer mit Inhalt zeigt, wie Bestandteile funktionieren: Besitzer und
  // Lagerort erben sie vom Koffer, eigene Angaben brauchen sie nicht.
  $eqCase = demo_insert('equipment', ['name' => 'Microphone case', 'category' => 'pa',
    'owner_id' => $members[1], 'location' => 'Rehearsal room, left shelf', 'is_standard' => 1,
    'notes' => 'Please put them all back after the gig.',
    'purchased_on' => $d('-2 years'), 'price_cents' => 12900]);
  $mics = [
    ['Vocal microphone', 'Channel 1', 11900],
    ['Vocal microphone', 'Channel 2', 11900],
    ['Kick drum microphone', 'Channel 3', 21900],
    ['Snare microphone', 'Channel 4', 9900],
    ['Overhead left', 'Channel 5', 14900],
    ['Overhead right', 'Channel 6', 14900],
  ];
  foreach ($mics as [$micName, $micSlot, $micPrice]) {
    demo_insert('equipment', ['name' => $micName, 'category' => 'pa',
      'owner_id' => $members[1], 'location' => '', 'is_standard' => 0, 'notes' => '',
      'parent_id' => $eqCase, 'slot' => $micSlot,
      'purchased_on' => $d('-2 years'), 'price_cents' => $micPrice]);
  }

  // Vier Ebenen zeigen, dass die Verschachtelung nicht bei den Bestandteilen
  // aufhört: im Rack steckt ein Empfänger, dazu gehört ein Handsender, und in
  // dem sitzt eine Kapsel.
  $eqRack = demo_insert('equipment', ['name' => 'Wireless rack', 'category' => 'pa',
    'owner_id' => null, 'location' => 'Rehearsal room', 'is_standard' => 1,
    'notes' => 'Fold out the antennas before setting up.',
    'purchased_on' => $d('-18 months'), 'price_cents' => 24900]);
  $eqRx = demo_insert('equipment', ['name' => 'Wireless receiver', 'category' => 'pa',
    'owner_id' => null, 'location' => '', 'is_standard' => 0, 'notes' => '',
    'parent_id' => $eqRack, 'slot' => 'HE 1',
    'purchased_on' => $d('-18 months'), 'price_cents' => 39900]);
  $eqTx = demo_insert('equipment', ['name' => 'Handheld transmitter', 'category' => 'pa',
    'owner_id' => null, 'location' => '', 'is_standard' => 0, 'notes' => '',
    'parent_id' => $eqRx, 'slot' => 'Channel A',
    'purchased_on' => $d('-18 months'), 'price_cents' => 21900]);
  demo_insert('equipment', ['name' => 'Microphone capsule', 'category' => 'pa',
    'owner_id' => null, 'location' => '', 'is_standard' => 0,
    'notes' => 'Cardioid pattern.', 'parent_id' => $eqTx, 'slot' => '',
    'purchased_on' => $d('-18 months'), 'price_cents' => 9900]);

  // Die Kabelkiste ist selbst ein Gerät, kein Ortsname: die Kabel liegen
  // darin, so wie die Mikrofone im Koffer. Eingepackt wird die Kiste, nicht
  // sechs Kabel einzeln.
  $eqCables = demo_insert('equipment', ['name' => 'Cable box', 'category' => 'sonstiges',
    'owner_id' => null, 'location' => 'Rehearsal room', 'is_standard' => 1,
    'notes' => 'Please coil the cables before putting them back.',
    'purchased_on' => $d('-14 months'), 'price_cents' => 4900]);
  for ($i = 1; $i <= 6; $i++) {
    demo_insert('equipment', ['name' => 'XLR cable 10 m #' . $i, 'category' => 'sonstiges',
      'owner_id' => null, 'location' => '', 'is_standard' => 0, 'notes' => '',
      'parent_id' => $eqCables, 'slot' => '',
      'purchased_on' => $d('-14 months'), 'price_cents' => 1490]);
  }

  // Instrumente gehören den Mitgliedern, nicht der Band — der Normalfall, und
  // das deutlichste Beispiel dafür, wofür der Besitzer da ist: den Kaufpreis
  // sieht nur, wem das Gerät gehört.
  foreach ([
    [$members[1], 'Electric guitar', "at Tom's", '-4 years', 129000],
    [$members[2], 'Electric bass', "at Ines's", '-6 years', 98000],
    [$members[3], 'Drums', 'Rehearsal room', '-8 years', 185000],
    [$members[0], 'In-ear system', "at Lisa's", '-1 year', 54900],
  ] as [$ownerId, $name, $where, $when, $price]) {
    demo_insert('equipment', ['name' => $name, 'category' => 'instrument',
      'owner_id' => $ownerId, 'location' => $where, 'is_standard' => 1, 'notes' => '',
      'purchased_on' => $d($when), 'price_cents' => $price]);
  }

  // Packliste für den kommenden Gig: eigene PA, Licht steht vor Ort. Die
  // Verknüpfung hat keine eigene ID, sie hängt an Termin und Gerät und
  // verschwindet mit beiden wieder.
  q("UPDATE events SET pa_source = 'eigene', light_source = 'vorhanden' WHERE id = ?", [$evNext]);
  foreach ([$eqPa, $eqCase, $eqTrailer] as $gearId) {
    q('INSERT IGNORE INTO event_equipment (event_id, equipment_id) VALUES (?,?)', [$evNext, $gearId]);
  }

  // Song-Bewertungen: ein paar Sterne der Mitglieder, damit die Bewertungs-
  // ansicht etwas zeigt. song_ratings hat keinen Auto-Schlüssel → roh; das
  // Aufräumen läuft in demo_remove über die Mitglieder.
  foreach ([[$songs[0], $members[0], 5], [$songs[0], $members[1], 4],
            [$songs[1], $members[2], 4], [$songs[2], $members[0], 3]] as [$sid, $uid, $stars]) {
    q('INSERT IGNORE INTO song_ratings (song_id, user_id, rating) VALUES (?,?,?)', [$sid, $uid, $stars]);
  }

  // Equipment an den nächsten Gig hängen (welche Kiste mitkommt). Ebenfalls ohne
  // Auto-Schlüssel → roh; demo_remove löscht es über den Demo-Termin.
  foreach ([$eqPa, $eqCase, $eqRack] as $eid) {
    q('INSERT IGNORE INTO event_equipment (event_id, equipment_id) VALUES (?,?)', [$evNext, $eid]);
  }

  demo_install_background();
  demo_install_stage_plot($members);
  demo_install_topics($members);
  demo_install_quote($evNext, $members[0]);
  demo_install_contract($evNext, $members[0]);
  demo_install_orders($members);
  $sub = demo_install_substitute($members, $evNext, $pw);
  // Ein Bookingagent daneben (#366): Erst im Vergleich sieht man, was die
  // eingeschraenkte Sicht bedeutet.
  demo_install_booking($pw);
  demo_install_photos($members[0], $evPast, $members);
  demo_install_bereiche($members, $evPast, $evNext, $sub);
  demo_write_logins($logins);
}

/**
 * Was der Demoband sonst fehlte (#297): Gäste mit Buchung und Bewertung, ein
 * Supportact steht schon am Gig, Musik-Links, ein Download, eine Nachricht im
 * Postfach samt Antwort, eine Rechnung, ein Mitglied ohne Adresse und der
 * Zustellstatus einer Einladung. Sonst zeigte die Demo an genau diesen Stellen
 * leere Seiten — dort, wo die Anwendung am meisten zu zeigen hat.
 */
function demo_install_bereiche(array $members, int $evPast, int $evNext, int $sub): void {
  // --- Gäste: eine Tontechnikerin, die schon da war und bewertet ist, eine
  // zweite Gitarre, die für den kommenden Gig zugesagt hat, und ein Trompeter,
  // der noch nicht geantwortet hat. Drei Zeilen, drei Zustände — so haben
  // Karte, Liste, Sterne, Zugangslink und die Gastseite etwas zu zeigen.
  $ton = demo_insert('guests', ['name' => 'Sam Lang', 'function_name' => 'Sound', 'email' => 'sam@example.com',
                                 'phone' => '0170 0000001', 'notes' => 'Own mixing console, knows the town hall PA.']);
  $saite = demo_insert('guests', ['name' => 'Rea Linde', 'function_name' => 'Guitar', 'email' => 'rea@example.com',
                                   'phone' => '0170 0000002', 'notes' => 'Own amp, plays the second set with us.']);
  $blech = demo_insert('guests', ['name' => 'Kim Horn', 'function_name' => 'Trumpet', 'email' => 'kim@example.com',
                                   'phone' => '', 'notes' => '']);
  $evPastDate = (string) (row('SELECT date FROM events WHERE id = ?', [$evPast])['date'] ?? date('Y-m-d'));
  $evNextDate = (string) (row('SELECT date FROM events WHERE id = ?', [$evNext])['date'] ?? date('Y-m-d'));
  $buchungPast = demo_insert('guest_bookings', [
    'guest_id' => $ton, 'event_id' => $evPast, 'function_name' => 'FOH', 'token' => bin2hex(random_bytes(32)),
    'status' => 'zugesagt', 'invited_at' => date('Y-m-d H:i:s', strtotime($evPastDate . ' -3 weeks')),
    'answered_at' => date('Y-m-d H:i:s', strtotime($evPastDate . ' -20 days')),
    'access_until' => guest_access_until($evPastDate), 'created_by' => $members[0],
  ]);
  // guest_ratings hat keinen eigenen Schlüssel, sondern Buchung und Mitglied —
  // also roh per q() wie bei song_ratings. Über demo_insert getrackt bräche das
  // Entfernen der Demo ab: ein DELETE … WHERE id auf eine Tabelle ohne id.
  // Aufräumen läuft unten über die Buchung.
  foreach ([[$members[0], 5, 'Calm, quick, great mix.'], [$members[1], 4, '']] as [$wer, $sterne, $wort]) {
    q('INSERT IGNORE INTO guest_ratings (booking_id, user_id, stars, comment) VALUES (?,?,?,?)',
      [$buchungPast, $wer, $sterne, $wort]);
  }
  // Zugesagt für den kommenden Gig: der Link ist gültig, die Gastseite zeigt
  // Rider und Setliste — mit dem Token aus der Buchung lässt sich das ansehen.
  demo_insert('guest_bookings', [
    'guest_id' => $ton, 'event_id' => $evNext, 'function_name' => 'FOH', 'token' => bin2hex(random_bytes(32)),
    'status' => 'zugesagt', 'invited_at' => date('Y-m-d H:i:s', strtotime('-2 days')),
    'answered_at' => date('Y-m-d H:i:s', strtotime('-1 day')),
    'access_until' => guest_access_until($evNextDate), 'created_by' => $members[0],
  ]);
  demo_insert('guest_bookings', [
    'guest_id' => $saite, 'event_id' => $evNext, 'function_name' => 'Guitar, second set', 'token' => bin2hex(random_bytes(32)),
    'status' => 'zugesagt', 'invited_at' => date('Y-m-d H:i:s', strtotime('-4 days')),
    'answered_at' => date('Y-m-d H:i:s', strtotime('-3 days')),
    'access_until' => guest_access_until($evNextDate), 'created_by' => $members[1],
    'show_songs' => 1,
  ]);
  // Der Gitarrist hat schon angekreuzt, was er spielen kann (#450). Ohne das
  // zeigte die Demo den Filter beim Setlisten-Bauen und die Zeichen an den
  // Liedern nie — die Stelle, an der die Funktion überhaupt etwas nützt.
  //
  // guest_songs hat wie guest_ratings keinen eigenen Schlüssel, sondern Gast
  // und Lied. Über demo_insert getrackt bräche das Entfernen der Demo ab:
  // ein DELETE … WHERE id auf eine Tabelle ohne id. Aufgeräumt wird unten
  // über den Gast.
  $demoLieder = rows("SELECT id FROM songs WHERE status IN ('aktiv', 'in_arbeit') ORDER BY title");
  foreach ($demoLieder as $i => $demoLied) {
    // Zwei Drittel kann er, dann je eines mit Vorbereitung und gar nicht —
    // so hat der Filter etwas zu filtern und die Setliste etwas zu zeigen.
    $wie = $i % 4 === 3 ? 'maybe' : ($i % 7 === 5 ? 'no' : 'yes');
    q('INSERT IGNORE INTO guest_songs (guest_id, song_id, status, updated_at) VALUES (?,?,?,NOW(3))',
      [$saite, (int) $demoLied['id'], $wie]);
  }
  demo_insert('guest_bookings', [
    'guest_id' => $blech, 'event_id' => $evNext, 'function_name' => 'Trumpet, two songs', 'token' => bin2hex(random_bytes(32)),
    'status' => 'angefragt', 'invited_at' => date('Y-m-d H:i:s', strtotime('-1 day')), 'answered_at' => null,
    'access_until' => guest_access_until($evNextDate), 'created_by' => $members[0],
  ]);

  // --- Musik & Videos
  demo_insert('media_links', ['title' => 'Summer Rain – live at the town hall', 'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ']);
  demo_insert('media_links', ['title' => 'Neon Light (single)', 'url' => 'https://open.spotify.com/track/example']);

  // --- Ein Download für Veranstalter. Über denselben Weg wie ein Upload, damit
  // die Datei genauso liegt und, wo ein Schlüssel gesetzt ist, genauso
  // verschlüsselt ist. Getrackt wie alles andere.
  $downloadId = file_store_content('download', 0,
    "Technical rider (demo)\n\nStage 8 x 6 m, 5 monitor mixes, 16 channels.\nGet-in 17:00, soundcheck 18:30.\n",
    'tech-rider-demo.txt', $members[0]);
  if ($downloadId) demo_track('files', $downloadId);

  // --- Post: eine Anfrage und die Antwort darauf
  $nachricht = demo_insert('post_messages', [
    'uid' => 900001, 'folder' => 'INBOX', 'from_name' => 'Culture office Sampleton', 'from_mail' => 'kultur@example.com',
    'subject' => 'Request: town festival next summer', 'sent_at' => date('Y-m-d H:i:s', strtotime('-9 days')),
    'body_text' => "Hello,\n\nwould you be available for the town festival on the last Saturday in June? 90 minutes, outdoor stage, PA provided.\n\nBest regards\nCulture office",
    'size_bytes' => 640, 'event_id' => null, 'replied_at' => date('Y-m-d H:i:s', strtotime('-8 days')),
    'fetched_at' => date('Y-m-d H:i:s', strtotime('-9 days')),
  ]);
  demo_insert('post_replies', [
    'message_id' => $nachricht, 'sent_by' => $members[0], 'to_mail' => 'kultur@example.com',
    'subject' => 'Re: Request: town festival next summer',
    'body' => "Hello,\n\nyes, the date is free — we would love to. Our fee for 90 minutes is 900 €; rider attached.\n\nBest\nLisa",
    'sent_at' => date('Y-m-d H:i:s', strtotime('-8 days')),
  ]);

  // --- Eine Rechnung im Bestand
  demo_insert('invoices', ['supplier' => 'Music store (demo)', 'order_no' => 'B-2026-0042', 'invoice_no' => 'RE-77123',
                           'invoice_date' => date('Y-m-d', strtotime('-5 weeks')), 'total_cents' => 24900,
                           'notes' => 'Two microphone stands and cables.']);

  // --- Ein Mitglied ohne Adresse (#291): Konto ohne Zugang, die Liste sagt es.
  $ohne = demo_insert('users', [
    'name' => 'Mika Sonne', 'first_name' => 'Mika', 'last_name' => 'Sonne', 'stage_name' => '',
    'email' => null, 'password_hash' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
    'role' => 'member', 'instrument' => 'Keys', 'must_change_pw' => 0,
  ]);
  perm_apply_template($ohne, 'member');

  // --- Zustellstatus (#293): die Einladung der Aushilfe kam an. Ihr Konto war
  // nie angemeldet, also zeigt die Liste die Zeile — bis jemand sich als Nora
  // einloggt, dann verschwindet sie, wie im echten Betrieb.
  q('UPDATE users SET start_pw_at = ? WHERE id = ?', [date('Y-m-d H:i:s', strtotime('-2 days')), $sub]);
  demo_insert('mail_log', [
    'user_id' => $sub, 'to_email' => 'nora@example.com', 'kind' => 'einladung',
    'message_id' => 'bandregie-' . bin2hex(random_bytes(16)) . '@demo.example', 'queued_at' => date('Y-m-d H:i:s', strtotime('-2 days')),
    'status' => 'sent', 'status_at' => date('Y-m-d H:i:s', strtotime('-2 days +2 seconds')),
    'detail' => '2.0.0 · mx.example.com · 250 2.0.0 OK', 'queue_id' => strtoupper(bin2hex(random_bytes(5))),
  ]);
  set_setting('mail_status_checked_at', date('Y-m-d H:i:s'));

  // Kasse und Postfach sind ausdrückliche Rechte, auch für Admins (#271) — der
  // Demo-Admin hatte keine Zeile dafür und sah beide Bereiche nie. In der Demo
  // ist jeder Besucher dieser Admin; er soll alles sehen. Nicht getrackt: die
  // Zeile gehört zum Konto, nicht zur Demoband, und darf den Reset überleben.
  foreach (rows("SELECT id FROM users WHERE role = 'admin'") as $adminZeile) {
    foreach (PERM_EXPLICIT_MODULES as $explizit) {
      q('INSERT IGNORE INTO permissions (user_id, module, can_read, can_write) VALUES (?, ?, 1, 1)', [$adminZeile['id'], $explizit]);
    }
  }
}

/**
 * Die Zugangsdaten der Demokonten einmalig festhalten — außerhalb des
 * Webroots und nur für den Eigentümer lesbar, wie beim ersten Admin-Konto.
 * Ein festes Passwort wie „demo" wäre die Alternative gewesen; das steht dann
 * aber auch auf einer Installation, die längst echt genutzt wird.
 */
/**
 * Ein gerechnetes Angebot für den kommenden Gig (#302) — mit Preisliste, damit
 * die Posten Zahlen tragen und nicht 0,00 €.
 *
 * Die Sätze werden nur gesetzt, wenn noch keiner steht: Wer eigene Preise
 * eingetragen hat, bekommt sie von den Demodaten nicht überschrieben.
 */
function demo_install_quote(int $eventId, int $wer): void {
  if ((int) setting('quote_base_cents') === 0) {
    foreach (['quote_base_cents' => '65000', 'quote_hour_cents' => '25000',
              'quote_km_cents' => '45', 'quote_km_free' => '30',
              'quote_night_cents' => '8000', 'quote_pa_cents' => '30000',
              'quote_min_cents' => '50000', 'quote_discount_private' => '10'] as $k => $v) {
      set_setting($k, $v);
    }
    set_setting('demo_quote_rates', '1');
  }
  $event = row('SELECT * FROM events WHERE id = ?', [$eventId]);
  if (!$event) return;
  $minuten = quote_minutes_from_event($event) ?: 180;
  $angebot = [
    'play_minutes' => $minuten, 'km' => 85, 'nights' => 0, 'own_pa' => 1,
    'surcharge_percent' => 0.0, 'discount_show' => 1,
  ];
  $id = demo_insert('quotes', [
    'event_id' => $eventId,
    'title' => (string) $event['title'],
    'customer' => 'Sampleton Town Council',
    'quote_date' => date('Y-m-d', strtotime('-6 days')),
    'play_minutes' => $minuten, 'km' => 85, 'nights' => 0, 'own_pa' => 1,
    'discount_mode' => 'percent', 'discount_percent' => 10, 'discount_cents' => 0,
    'discount_label' => 'Village festival', 'discount_show' => 1,
    'notes' => 'Valid for four weeks. Stage and power as per the stage rider.',
    'created_by' => $wer,
  ]);
  // Erst die Zeilen, dann der Rabatt — er bezieht sich auf ihre Summe.
  quote_save_items($id, $angebot, [['label' => 'Sound engineer (guest)', 'amount_cents' => 18000]]);
  $zwischen = array_sum(array_map(fn($p) => (int) $p['amount_cents'], quote_items($id)));
  q('UPDATE quotes SET discount_cents = ? WHERE id = ?', [(int) round($zwischen * 0.10), $id]);
  // Und der Betrag als Gage in den Termin, wie es der Knopf am Angebot tut —
  // sonst stehen am selben Auftritt zwei Zahlen nebeneinander.
  $summen = quote_totals(row('SELECT * FROM quotes WHERE id = ?', [$id]), quote_items($id));
  q('UPDATE events SET fee = ? WHERE id = ?', [fmt_money($summen['total']), $eventId]);
}

/**
 * Ein Veranstalter und ein Vertrag zum kommenden Gig (#303) — sonst steht der
 * Bereich in der Demo leer da und niemand sieht, wozu er gut ist.
 */
function demo_install_contract(int $eventId, int $wer): void {
  $event = row('SELECT * FROM events WHERE id = ?', [$eventId]);
  if (!$event) return;
  $veranstalter = demo_insert('promoters', [
    'name' => 'Sampleton Town Council', 'contact_name' => 'Ms Sommer',
    'email' => 'buehne@example.com', 'phone' => '0123 456789',
    'street' => '3 Hall Lane', 'postcode' => '12345', 'city' => 'Sampleton',
    'notes' => 'Pays by invoice within two weeks.',
  ]);
  $angebot = row('SELECT * FROM quotes WHERE event_id = ? ORDER BY id DESC LIMIT 1', [$eventId]);
  $gage = $angebot ? quote_totals($angebot, quote_items((int) $angebot['id']))['total'] : 0;
  $id = demo_insert('contracts', [
    'event_id' => $eventId, 'promoter_id' => $veranstalter, 'quote_id' => $angebot['id'] ?? null,
    'contract_no' => 'V-2026-014', 'contract_date' => date('Y-m-d', strtotime('-5 days')),
    'fee_cents' => $gage, 'play_from' => (string) $event['time'], 'play_to' => (string) $event['time_end'],
    'get_in' => (string) $event['time_meet'], 'status' => 'verschickt',
    'sent_at' => date('Y-m-d H:i:s', strtotime('-4 days')), 'created_by' => $wer,
  ]);
  q('UPDATE contracts SET body = ? WHERE id = ?', [contract_render(contract_full($id) ?? []), $id]);

  // Und die Rechnung dazu (#366). Ohne sie zeigt die Demo einen Bereich, den
  // die Anmerkungen zur Fassung ausdruecklich nennen, und ein Besucher
  // schliesst daraus, das Programm koenne keine Rechnung schreiben.
  //
  // Ueber invoice_from_contract() und nicht von Hand zusammengesetzt: Das ist
  // der Weg, den die Band auch geht, und eine Demo, die ihren eigenen Weg
  // nimmt, zeigt etwas anderes als das Programm.
  require_once BASE_DIR . '/app/rechnung.php';
  $rechnung = invoice_from_contract($id, $wer);
  if ($rechnung) {
    demo_track('sales_invoices', $rechnung);
    foreach (rows('SELECT id FROM sales_invoice_items WHERE invoice_id = ?', [$rechnung]) as $posten) {
      demo_track('sales_invoice_items', (int) $posten['id']);
    }
    // Verschickt und bezahlt: Ein Entwurf zeigt den halben Weg. Wer sich die
    // Demo ansieht, will wissen, wie es aussieht, wenn das Geld da ist.
    q("UPDATE sales_invoices SET status = 'bezahlt', invoice_date = ?, sent_at = ?, paid_at = ?
       WHERE id = ?",
      [date('Y-m-d', strtotime('-3 days')), date('Y-m-d H:i:s', strtotime('-3 days')),
       date('Y-m-d H:i:s', strtotime('-1 day')), $rechnung]);
  }
}

function demo_write_logins(array $logins): void {
  if (!$logins) return;
  $text = "Bandregie - demo accounts

"
    . "These accounts exist only while the demo data is installed and are
"
    . "deleted with it. Use them to see the application as a member and as a
"
    . "stand-in, not only as the administrator.

";
  foreach ($logins as $mail => $plain) $text .= str_pad($mail, 24) . $plain . "
";
  $text .= "
Delete this file once you have finished looking around.
";
  @file_put_contents(DATA_DIR . '/DEMO-LOGINS.txt', $text);
  @chmod(DATA_DIR . '/DEMO-LOGINS.txt', 0600);
}

/** Ein Gespräch im Bandbereich — sonst steht dort ein leerer Menüpunkt. */
function demo_install_topics(array $members): void {
  $topic = demo_insert('topics', [
    'title' => 'Merch for the autumn', 'created_by' => $members[0], 'closed' => 0,
  ]);
  foreach ([
    [$members[0], 'I would like T-shirts for the next shows. Who can get us some quotes?'],
    [$members[1], 'On it. Asked two printers, prices should come this week.'],
    [$members[2], 'Ask about tote bags too — they sell better than shirts at small venues.'],
  ] as [$uid, $text]) {
    demo_insert('topic_posts', ['topic_id' => $topic, 'user_id' => $uid, 'text' => $text]);
  }
}

/**
 * Zwei Daueraufträge: die Miete zahlt die Band, dazu die Einzahlung eines
 * Mitglieds. Erst damit zeigt die Kasse, wofür die Gegenüberstellung von
 * Miete und Einzahlungen gut ist.
 */
function demo_install_orders(array $members): void {
  $start = date('Y-m-d', strtotime('-3 months'));
  demo_insert('standing_orders', [
    'owner_id' => null, 'private' => 0, 'type' => 'ausgabe', 'amount_cents' => 5000,
    'category' => 'proberaum', 'description' => 'Rehearsal room rent', 'interval_kind' => 'monthly',
    'start_date' => $start, 'next_date' => $start, 'created_by' => $members[0],
  ]);
  // Jedes Mitglied zahlt monatlich ein — genau dafür ist die
  // Gegenüberstellung mit der Miete da.
  foreach ($members as $memberId) {
    $name = row('SELECT first_name, name FROM users WHERE id = ?', [$memberId]);
    demo_insert('standing_orders', [
      'owner_id' => $memberId, 'private' => 0, 'type' => 'einnahme', 'amount_cents' => 1500,
      'category' => 'einlage', 'description' => 'Deposit ' . ($name['first_name'] ?: $name['name']),
      'interval_kind' => 'monthly', 'start_date' => $start, 'next_date' => $start,
      'created_by' => $memberId,
    ]);
  }
  // Gleich buchen lassen, sonst steht die Kasse bis zum nächsten Seitenaufruf
  // leer. Die dabei entstandenen Zeilen gehören zur Demo und müssen mit ihr
  // wieder verschwinden — orders_run() weiß nichts von Demodaten.
  orders_run();
  foreach (rows('SELECT f.id FROM finances f
                 JOIN demo_rows d ON d.table_name = ? AND d.row_id = f.standing_order_id',
                ['standing_orders']) as $booked) {
    demo_track('finances', (int) $booked['id']);
  }
}

/**
 * Ein Bookingagent (#366).
 *
 * Gerade WEIL die Demo ihre Zugänge öffentlich aushängt, gehört dieses Konto
 * hinein: Der Sinn der Rolle ist, dass sie weniger sieht als die Band, und das
 * lässt sich nur zeigen, indem man beides nebeneinander aufmacht. Mit
 * booking_event_scope auf „belegt“ sieht ein Besucher im einen Fenster den
 * Abend mit Inhalt und im anderen nur, dass der Tag weg ist.
 */
function demo_install_booking(callable $pw): int {
  $agent = demo_insert('users', [
    'name' => 'Rita Sommer', 'first_name' => 'Rita', 'last_name' => 'Sommer', 'stage_name' => '',
    'email' => 'booking@example.com', 'password_hash' => $pw('booking@example.com'),
    'role' => 'booking', 'instrument' => '', 'must_change_pw' => 0,
  ]);
  perm_apply_template($agent, 'booking');
  // Die engere Einstellung, nicht die weite: Was dieses Konto NICHT sieht, ist
  // der Punkt, um den es geht.
  set_setting('booking_event_scope', 'busy');
  return $agent;
}

/**
 * Eine Aushilfe samt Anfrage für den kommenden Gig. Ohne sie ist von den
 * eingeschränkten Rechten und der Anfrage-Logik nichts zu sehen.
 */
function demo_install_substitute(array $members, int $eventId, callable $pw): int {
  $sub = demo_insert('users', [
    'name' => 'Nora Falk', 'first_name' => 'Nora', 'last_name' => 'Falk', 'stage_name' => '',
    'email' => 'nora@example.com', 'password_hash' => $pw('nora@example.com'),
    'role' => 'ersatz', 'instrument' => 'Vocals', 'must_change_pw' => 0,
    'substitute_for' => $members[0], 'substitute_rank' => 1,
  ]);
  perm_apply_template($sub, 'ersatz');
  q('INSERT IGNORE INTO substitute_requests (event_id, user_id, for_user_id, requested_by) VALUES (?,?,?,?)',
    [$eventId, $sub, $members[0], $members[0]]);
  return $sub;
}

/**
 * Die Galerie der Demoband. Ein einzelnes Foto zeigt von der Galerie nichts:
 * kein Ordnerbaum, keine Schlagwörter, keine Presseauswahl, keine Personen,
 * nichts zu suchen. Darum eine kleine Sammlung, verteilt wie sie auch wirklich
 * entstünde — zwei Kameras beim Auftritt, und ein Rest, den noch niemand
 * einsortiert hat.
 *
 * Kopiert wird, nicht verschoben: sonst wäre die Vorlage nach dem ersten
 * Entfernen der Demodaten weg. Alle mitgelieferten Bilder stehen unter CC0,
 * ihre Herkunft steht in seed/demo/CREDITS.md.
 */
function demo_install_photos(int $uploader, int $eventId, array $members): void {
  // Der Ordner vor dem Dateinamen ist im Baum die Gruppe — bei echten Bildern
  // der Ordner, in dem sie ankamen, hier also die Person mit der Kamera. Wer
  // keinen Termin und keinen Ordner hat, landet im Zweig „noch nicht
  // einsortiert", und genau der ist der Stapel, an dem man arbeitet.
  $ordner = 'Photos/2026/07 Summer Festival';
  $bilder = [
    ['datei' => 'stage-openair.jpg', 'text' => 'Main stage at dusk',
     'quelle' => "$ordner/Lisa/IMG_0142.jpg", 'termin' => true,
     'oeffentlich' => 1, 'presse' => 1, 'marken' => ['Stage'], 'wer' => []],
    ['datei' => 'stage-bw.jpg', 'text' => 'Second set, seen from the wings',
     'quelle' => "$ordner/Lisa/IMG_0187.jpg", 'termin' => true,
     'oeffentlich' => 1, 'presse' => 1, 'marken' => ['Stage'], 'wer' => [1]],
    ['datei' => 'crowd-frontrow.jpg', 'text' => 'Front row during the encore',
     'quelle' => "$ordner/Ben/DSC_2291.jpg", 'termin' => true,
     'oeffentlich' => 1, 'presse' => 0, 'marken' => ['Audience'], 'wer' => []],
    ['datei' => 'crowd-hands.jpg', 'text' => 'The hall in the last song',
     'quelle' => "$ordner/Ben/DSC_2304.jpg", 'termin' => true,
     'oeffentlich' => 0, 'presse' => 0, 'marken' => ['Audience'], 'wer' => []],
    // Dasselbe Bild ein zweites Mal, aus einem anderen Ordner: So kommt es
    // wirklich an, wenn zwei Leute dieselbe Datei weiterschicken. Die Suche
    // nach Doppelten hat damit einen echten Fund statt einer leeren Liste —
    // und es kostet keine zusätzliche Datei im Repository.
    ['datei' => 'crowd-hands.jpg', 'text' => 'The hall in the last song (forwarded)',
     'quelle' => "$ordner/Ines/WhatsApp-Image-2026.jpg", 'termin' => true,
     'oeffentlich' => 0, 'presse' => 0, 'marken' => [], 'wer' => []],
    ['datei' => 'from-the-stage.jpg', 'text' => 'Backlight, somewhere in the second set',
     'quelle' => '', 'termin' => false,
     'oeffentlich' => 0, 'presse' => 0, 'marken' => ['Stage'], 'wer' => [0]],
    ['datei' => 'mic-studio.jpg', 'text' => 'The new vocal microphone, tried out in the rehearsal room',
     'quelle' => 'Ines/IMG_0007.jpg', 'termin' => false,
     'oeffentlich' => 0, 'presse' => 0, 'marken' => ['Technology'], 'wer' => []],
  ];

  foreach ($bilder as $b) {
    $quelle = BASE_DIR . '/seed/demo/' . $b['datei'];
    if (!is_file($quelle)) continue;
    $name = 'foto_demo_' . bin2hex(random_bytes(8)) . '.jpg';
    if (!@copy($quelle, UPLOADS_DIR . '/' . $name)) continue;
    $id = demo_insert('photos', [
      'filename' => $name, 'caption' => $b['text'], 'is_public' => $b['oeffentlich'],
      'is_press' => $b['presse'], 'uploaded_by' => $uploader,
      'event_id' => $b['termin'] ? $eventId : null, 'source' => $b['quelle'],
      // Die Prüfsumme gleich mitgeben, statt auf den nächsten Durchlauf zu
      // warten: ohne sie findet die Suche nach Doppelten nichts.
      'checksum' => hash_file('sha256', UPLOADS_DIR . '/' . $name),
    ]);
    // Schlagwörter und Personen hängen an der Foto-Zeile, nicht an demo_rows;
    // demo_remove() nimmt sie über die Foto-Kennung mit.
    foreach ($b['marken'] as $marke) {
      q('INSERT IGNORE INTO photo_tags (photo_id, tag) VALUES (?,?)', [$id, $marke]);
    }
    foreach ($b['wer'] as $i) {
      if (isset($members[$i])) {
        q('INSERT IGNORE INTO photo_people (photo_id, user_id) VALUES (?,?)', [$id, $members[$i]]);
      }
    }
  }
}

/**
 * Bühnenplan der Demoband. Die Standardaufstellung kennt die Instrumente
 * schon; dazu kommt, was auf keinem Plan fehlen darf und wonach der
 * Veranstalter sonst fragt: Verstärker, Monitore, Strom.
 */
function demo_install_stage_plot(array $memberIds): void {
  // Nur die Demoband: auf einer Instanz mit echten Mitgliedern hätte die Demo
  // sonst deren Namen auf die Bühne gestellt.
  if (!$memberIds || rows('SELECT id FROM stage_items LIMIT 1')) return;
  $marks = implode(',', array_fill(0, count($memberIds), '?'));
  // Die Standardaufstellung beschriftet den Strom in der Sprache der Band —
  // richtig für eine echte Installation, aber die Demoband spricht Englisch
  // wie ihre übrigen Daten. Der Plan speichert Text, keine Schlüssel.
  $items = stage_default_items(
    rows("SELECT name, stage_name, instrument FROM users WHERE id IN ($marks) ORDER BY id", $memberIds)
  );
  // Abstand zu den Musikern: zwei Beschriftungen übereinander liest niemand.
  // Die Standardaufstellung setzt Gesang auf 50/78, Gitarre 25/60,
  // Bass 22/25, Schlagzeug 50/12 — daran entlang.
  foreach ($items as $i => $item) {
    if ($item['kind'] === 'strom') $items[$i]['label'] = 'Power';
  }
  $items[] = ['kind' => 'amp', 'label' => 'Bass amp', 'x' => 8, 'y' => 32, 'note' => ''];
  $items[] = ['kind' => 'amp', 'label' => 'Guitar amp', 'x' => 10, 'y' => 58, 'note' => ''];
  $items[] = ['kind' => 'di', 'label' => 'DI Bass', 'x' => 40, 'y' => 34, 'note' => ''];
  // Monitore stehen vor der Person, für die sie da sind — seitlich versetzt,
  // damit ihre Beschriftung nicht auf deren Instrumentenzeile fällt.
  $items[] = ['kind' => 'monitor', 'label' => 'Monitor 1', 'x' => 64, 'y' => 90, 'note' => 'Vocals'];
  $items[] = ['kind' => 'monitor', 'label' => 'Monitor 2', 'x' => 12, 'y' => 82, 'note' => 'Guitar'];
  foreach ($items as $i => $item) {
    demo_insert('stage_items', $item + ['position' => $i]);
  }
}

/**
 * Hintergrundbild der Demoband: eine Bühne mit Publikum. Ohne Bild wirkt die
 * öffentliche Seite leer und man sieht nicht, wofür die Einstellung da ist.
 *
 * Das mitgelieferte Bild bleibt liegen, kopiert wird es — sonst wäre es nach
 * dem ersten Entfernen der Demodaten weg. Ein bereits eingestellter
 * Hintergrund wird nicht angetastet: eine echte Band, die sich die Demo
 * ansieht, soll ihr eigenes Bild behalten.
 */
function demo_install_background(): void {
  if (setting('background_file') !== '') return;
  $source = BASE_DIR . '/seed/demo/stage-crowd.jpg';
  if (!is_file($source)) return;
  $name = 'background_demo_' . bin2hex(random_bytes(8)) . '.jpg';
  if (!@copy($source, UPLOADS_DIR . '/' . $name)) return;
  set_setting('background_file', $name);
}

/**
 * Wer die mitgelieferten Bilder gemacht hat. Die Angaben stehen auch in
 * seed/demo/CREDITS.md — aber die Datei liegt im Repository, und wer die
 * laufende Seite ansieht, kommt dort nie vorbei (#228).
 *
 * Fotograf und Fundstelle je Bild. Geändert wird hier nichts ohne die Datei
 * daneben: zwei Listen, die auseinanderlaufen, sind schlimmer als eine.
 */
const DEMO_PHOTO_CREDITS = [
  'stage-openair.jpg'  => ['Redd Angelo', 'https://commons.wikimedia.org/wiki/File:Concert_in_Gallagher_Park_(Unsplash).jpg'],
  'stage-bw.jpg'       => ['Felix Russell-Saw', 'https://commons.wikimedia.org/wiki/File:Rock_concert_in_black_and_white_(Unsplash).jpg'],
  'from-the-stage.jpg' => ['Axel Antas-Bergkvist', 'https://commons.wikimedia.org/wiki/File:Performing_For_The_Crowd_(Unsplash_XUdIi04ohps).jpg'],
  'crowd-frontrow.jpg' => ['Melanie van Leeuwen', 'https://commons.wikimedia.org/wiki/File:Front_row_audience_(Unsplash).jpg'],
  'crowd-hands.jpg'    => ['Hannah Rodrigo', 'https://commons.wikimedia.org/wiki/File:Concert_crowd_(Unsplash).jpg'],
  'mic-studio.jpg'     => ['Kelly Sikkema', 'https://commons.wikimedia.org/wiki/File:Blue_condenser_microphone_(Unsplash).jpg'],
];

/** Verweis auf die Lizenz, unter der alle mitgelieferten Bilder stehen. */
function demo_cc0_link(): string {
  return '<a href="https://creativecommons.org/publicdomain/zero/1.0/" rel="noopener">CC0</a>';
}

/**
 * Bildnachweise für die mitgelieferten Bilder — je Zeile eine Angabe, und nur
 * solange das jeweilige Bild wirklich im Einsatz ist. CC0 verlangt keine
 * Nennung; wer ein Bild verschenkt, darf trotzdem genannt werden. Stellt die
 * Band ihre eigenen Bilder ein, verschwindet der Hinweis von selbst.
 *
 * Die Zeilen sind fertiges HTML: feste Verweise und maskierte Namen. Wer sie
 * ausgibt, gibt sie unmaskiert aus — deshalb kommt hier nichts aus einer
 * Eingabe.
 */
function demo_image_credits(bool $nurGalerie = false): array {
  $zeilen = [];
  // Auf der Galerieseite hat das Hintergrundbild nichts zu suchen: Dort schaut
  // jemand die Galerie an. Es steht im Impressum, wo es hingehört.
  if (!$nurGalerie && str_starts_with(setting('background_file'), 'background_demo_')) {
    $zeilen[] = e(t('legal_credit_background')) . ' '
      . '<a href="https://www.pexels.com/photo/panoramic-view-of-crowd-at-music-concert-248963/" rel="noopener">Pexels</a>'
      . ' · ' . demo_cc0_link();
  }
  // Erkannt wird über die Prüfsumme, nicht über den Dateinamen: Jede Kopie
  // bekommt beim Einspielen einen Zufallsnamen, und dieselbe Vorlage kann
  // mehrfach in der Galerie liegen. Erst fragen, dann rechnen — auf einer
  // Installation ohne Demobilder wird hier keine Datei angefasst.
  // Genannt wird, was auf der Seite steht. Wer nur die öffentliche Galerie
  // ansieht, sieht drei Bilder — dann dürfen dort nicht sechs Namen stehen.
  $summen = array_column(rows("SELECT DISTINCT checksum FROM photos
                               WHERE filename LIKE 'foto\\_demo\\_%' AND checksum <> ''"
                               . ($nurGalerie ? ' AND is_public = 1 AND archived_at IS NULL' : '')), 'checksum');
  if ($summen) {
    $namen = [];
    foreach (DEMO_PHOTO_CREDITS as $datei => [$wer, $fundstelle]) {
      $pfad = BASE_DIR . '/seed/demo/' . $datei;
      if (is_file($pfad) && in_array(hash_file('sha256', $pfad), $summen, true)) {
        $namen[] = '<a href="' . e($fundstelle) . '" rel="noopener">' . e($wer) . '</a>';
      }
    }
    if ($namen) {
      $zeilen[] = e(t('legal_credit_photos')) . ' ' . implode(' · ', $namen) . ' · ' . demo_cc0_link();
    }
  }
  return $zeilen;
}

/** Das Hintergrundbild der Demo wieder entfernen — aber nur das eigene. */
function demo_remove_background(): void {
  $name = setting('background_file');
  if ($name === '' || !str_starts_with($name, 'background_demo_')) return;
  @unlink(UPLOADS_DIR . '/' . $name);
  set_setting('background_file', '');
}

function demo_remove(): void {
  // Das Bild hängt an keiner Zeile, es erkennt sich am eigenen Namen — und
  // muss deshalb auch weg, wenn sonst nichts mehr zu löschen ist.
  demo_remove_background();
  // Dasselbe für die Preisliste: Sie steht in den Einstellungen und nicht in
  // einer Zeile. Zurückgesetzt wird sie nur, wenn die Demo sie gesetzt hat.
  if (setting('demo_quote_rates') === '1') {
    foreach (QUOTE_RATES as $satz) set_setting($satz, '0');
    set_setting('demo_quote_rates', '');
  }
  @unlink(DATA_DIR . '/DEMO-LOGINS.txt');
  // Fotodateien liegen auf der Platte, nicht in der Tabelle. Erst die Datei,
  // dann fällt die Zeile weiter unten mit allen anderen.
  foreach (rows('SELECT p.filename FROM photos p
                 JOIN demo_rows d ON d.table_name = ? AND d.row_id = p.id', ['photos']) as $p) {
    @unlink(UPLOADS_DIR . '/' . $p['filename']);
  }
  // Der Demo-Download ebenso: erst die Datei im Dateispeicher, dann die Zeile.
  foreach (rows('SELECT f.filename FROM files f
                 JOIN demo_rows d ON d.table_name = ? AND d.row_id = f.id', ['files']) as $f) {
    @unlink(FILES_DIR . '/' . $f['filename']);
  }
  $rows = rows('SELECT table_name, row_id FROM demo_rows');
  if (!$rows) return;

  $byTable = [];
  foreach ($rows as $r) $byTable[$r['table_name']][] = (int) $r['row_id'];

  // Zeilen, die auf Demo-Termine zeigen, aber von echten Mitgliedern stammen
  // (Zusagen, Kommentare), gehören mit weg — sonst bleiben Waisen zurück.
  foreach ($byTable['events'] ?? [] as $eventId) {
    q('DELETE FROM attendance WHERE event_id = ?', [$eventId]);
    q('DELETE FROM comments WHERE event_id = ?', [$eventId]);
    q('DELETE FROM event_equipment WHERE event_id = ?', [$eventId]);
    q('UPDATE finances SET event_id = NULL WHERE event_id = ?', [$eventId]);
    // Ein Gast, den die Band selbst an einen Beispieltermin gebucht hat, hängt
    // genauso an diesem Termin. Die Sterne zuerst: sie kennen nur die Buchung.
    q('DELETE FROM guest_ratings WHERE booking_id IN (SELECT id FROM guest_bookings WHERE event_id = ?)', [$eventId]);
    q('DELETE FROM guest_bookings WHERE event_id = ?', [$eventId]);
  }
  // Dieselbe Aufräumliste wie beim Löschen eines echten Mitglieds — sie wohnt
  // in user_purge(), damit nicht zwei Listen auseinanderlaufen.
  foreach ($byTable['users'] ?? [] as $userId) {
    user_purge((int) $userId);
  }
  foreach ($byTable['setlists'] ?? [] as $setlistId) {
    q('UPDATE events SET setlist_id = NULL WHERE setlist_id = ?', [$setlistId]);
  }
  foreach ($byTable['venues'] ?? [] as $venueId) {
    q('UPDATE events SET venue_id = NULL WHERE venue_id = ?', [$venueId]);
  }
  foreach ($byTable['equipment'] ?? [] as $eqId) {
    q('DELETE FROM equipment_deadlines WHERE equipment_id = ?', [$eqId]);
    q('DELETE FROM event_equipment WHERE equipment_id = ?', [$eqId]);
  }
  // Die Sterne für einen Gast hängen an der Buchung und haben keinen eigenen
  // Schlüssel — sie stehen deshalb in keiner Demo-Liste und müssen hier weg.
  foreach ($byTable['guest_bookings'] ?? [] as $bookingId) {
    q('DELETE FROM guest_ratings WHERE booking_id = ?', [$bookingId]);
  }
  // Genauso die Liedantworten (#450): Sie hängen am Gast, nicht an der
  // Buchung — ohne sie hier bliebe die Liste eines gelöschten Demo-Gasts
  // stehen und zählte beim nächsten Aufbau mit.
  foreach ($byTable['guests'] ?? [] as $guestId) {
    q('DELETE FROM guest_songs WHERE guest_id = ?', [$guestId]);
  }
  foreach ($byTable['songs'] ?? [] as $songId) {
    q('DELETE FROM guest_songs WHERE song_id = ?', [$songId]);
  }
  // Schlagwörter und Personen hängen an der Foto-Zeile und stehen in keiner
  // eigenen Demo-Liste; ohne sie hier bleiben sie als Waisen zurück.
  foreach ($byTable['photos'] ?? [] as $photoId) {
    q('DELETE FROM photo_tags WHERE photo_id = ?', [$photoId]);
    q('DELETE FROM photo_people WHERE photo_id = ?', [$photoId]);
  }
  // Die Posten eines Angebots werden von quote_save_items() geschrieben, nicht
  // von demo_insert() — sie stehen in keiner Demo-Liste und blieben sonst als
  // Waisen zurück, wenn ihr Angebot verschwindet.
  foreach ($byTable['quotes'] ?? [] as $quoteId) {
    q('DELETE FROM quote_items WHERE quote_id = ?', [$quoteId]);
  }

  // Dasselbe beim Chat: Der Lesestand entsteht beim Öffnen eines Themas (#317)
  // und die Freischaltung nach außen beim Zuschalten (#308) — beides schreibt
  // niemand über demo_insert(), beides bliebe sonst als Waise zurück. Keine
  // der beiden Tabellen hat einen eigenen Schlüssel; sie gehören deshalb hier
  // hin und nicht in die Liste unten.
  foreach ($byTable['topics'] ?? [] as $topicId) {
    q('DELETE FROM topic_reads WHERE topic_id = ?', [$topicId]);
    q('DELETE FROM topic_access WHERE topic_id = ?', [$topicId]);
  }
  foreach ($byTable['users'] ?? [] as $userId) {
    q('DELETE FROM topic_reads WHERE user_id = ?', [$userId]);
    q('DELETE FROM topic_access WHERE user_id = ?', [$userId]);
    q('DELETE FROM seen_marks WHERE user_id = ?', [$userId]);
  }

  // Dasselbe für die Gesehen-Marken (#321): Sie haben keinen eigenen Schlüssel
  // und stehen deshalb in keiner Demo-Liste. Bliebe eine auf einer Nummer
  // stehen, die später ein neuer Eintrag bekommt, gälte der von Anfang an als
  // gesehen — und die Demo zeigte die Marken nicht mehr, die sie zeigen soll.
  foreach (ITEM_KINDS as $art => $wie) {
    foreach ($byTable[$wie['tabelle']] ?? [] as $nummer) {
      q('DELETE FROM seen_marks WHERE kind = ? AND item_id = ?', [$art, $nummer]);
    }
  }

  // Kindzeilen zuerst, dann die Haupttabellen
  // Kinder vor Eltern: Buchungen vor Gästen, Antworten vor Nachrichten;
  // mail_log vor den Konten, auf die es zeigt (#297). Die Bewertungen sind
  // oben schon weg — sie haben keinen eigenen Schlüssel und gehören hier
  // deshalb nicht in die Liste.
  // task_assignees vor tasks (#334): Die Zeilen zeigen auf die Aufgabe und
  // auf ein Konto, also müssen sie vor beiden weg.
  $order = ['comments', 'setlist_songs', 'equipment_deadlines', 'finances',
            'important_flags', 'task_assignees', 'task_links', 'tasks',
            'guest_bookings', 'guests',
            // Posten vor Rechnung, Rechnung vor Vertrag und Veranstalter (#366):
            // Jede Zeile zeigt auf die naechste, und eine stehengebliebene
            // Rechnung zeigte nach dem Zuruecksetzen auf einen Vertrag, den es
            // nicht mehr gibt.
            'sales_invoice_items', 'sales_invoices', 'contracts', 'promoters', 'quotes',
            'post_replies', 'post_messages',
            'media_links', 'invoices', 'mail_log', 'files',
            'absences', 'events', 'setlists', 'songs', 'venues', 'equipment', 'users'];
  // Zustaendige und Verknuepfungen haengen an einer Aufgabe und haben keinen
  // eigenen Schluessel (#366). Sie gehen ueber die Aufgabe weg, vor ihr - sonst
  // zeigen sie auf eine Nummer, die neu vergeben wird.
  foreach ($byTable['tasks'] ?? [] as $taskId) {
    q('DELETE FROM task_assignees WHERE task_id = ?', [$taskId]);
    q('DELETE FROM task_links WHERE task_id = ?', [$taskId]);
  }
  foreach (array_unique([...$order, ...array_keys($byTable)]) as $table) {
    foreach ($byTable[$table] ?? [] as $id) {
      // Sicherheitsnetz: der letzte Admin darf niemals gelöscht werden
      if ($table === 'users' && (int) (row('SELECT COUNT(*) AS n FROM users WHERE role = "admin"')['n'] ?? 0) <= 1
          && (row('SELECT role FROM users WHERE id = ?', [$id])['role'] ?? '') === 'admin') {
        continue;
      }
      q("DELETE FROM `$table` WHERE id = ?", [$id]);
    }
  }
  q('DELETE FROM demo_rows');
}
