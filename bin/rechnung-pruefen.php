<?php
// Angebot, Vertrag und Rechnung nennen denselben Endbetrag.
//
// Die Gage im Vertrag ist ein Endbetrag: Sie kommt brutto aus dem Angebot, und
// ohne Angebot als die Zahl, die am Termin steht. Die Rechnung hat sie als
// Netto gelesen und die Umsatzsteuer ein zweites Mal aufgeschlagen — aus
// 1.932,62 € wurden 2.299,82 €. Jede der drei Seiten sah für sich richtig aus;
// auffallen konnte es nur, wer sie nebeneinanderlegt. Genau das tut diese
// Prüfung.
//
// SIE SCHREIBT TESTDATEN und läuft deshalb nur auf dem Entwicklungsserver, nie
// auf einer Bandinstanz. Alles geschieht in einer Transaktion, die am Ende
// zurückgerollt wird — auch die Rechnungsnummern.
//
//   sudo -u www-data php bin/rechnung-pruefen.php /var/www/bandroadie-oss --schreibt-testdaten
//
// Rückgabewert 0, wenn alles stimmt, sonst 1.
declare(strict_types=1);

$basis = $argv[1] ?? '';
if ($basis === '' || !in_array('--schreibt-testdaten', $argv, true)) {
    fwrite(STDERR, "Aufruf: php bin/rechnung-pruefen.php <Verzeichnis> --schreibt-testdaten\n");
    exit(2);
}
chdir($basis);
require $basis . '/app/bootstrap.php';
require_once $basis . '/app/demo.php';

$ok = 0;
$fehler = 0;
$pruefe = static function (string $was, bool $erfuellt, string $mehr = '') use (&$ok, &$fehler): void {
    printf("%-66s %s%s%s", $was, $erfuellt ? 'ok' : 'FEHLER', $erfuellt || $mehr === '' ? '' : "  — $mehr", PHP_EOL);
    $erfuellt ? $ok++ : $fehler++;
};

$GLOBALS['db']->beginTransaction();
try {
    $steuer = static function (bool $klein, int $satz): void {
        set_setting('tax_small_business', $klein ? '1' : '0');
        set_setting('tax_vat_rate', (string) $satz);
    };
    $vertrag = static function (int $gage, ?int $termin = null, ?int $angebot = null): int {
        q("INSERT INTO contracts (event_id, quote_id, contract_no, contract_date, fee_cents) VALUES (?,?,'ZZRE',CURDATE(),?)",
          [$termin, $angebot, $gage]);
        return (int) $GLOBALS['db']->lastInsertId();
    };
    /** Die Rechnung zum Vertrag: die Zeile und das, was auf dem Blatt steht. */
    $rechnung = static function (int $vertragId): array {
        $id = invoice_from_contract($vertragId, 1);
        $zeile = row('SELECT * FROM sales_invoices WHERE id = ?', [$id]) ?? [];
        return [$zeile, invoice_totals($zeile, invoice_items($id))];
    };

    // ------------------------------------------------ Angebot → Vertrag → Rechnung
    foreach ([[false, 19], [false, 7], [true, 19]] as [$klein, $satz]) {
        $steuer($klein, $satz);
        $lage = $klein ? 'Kleinunternehmer' : "$satz % USt";

        q("INSERT INTO events (type, title, date, status, created_by) VALUES ('gig', 'ZZRE Auftritt', CURDATE(), 'bestaetigt', 1)");
        $termin = (int) $GLOBALS['db']->lastInsertId();
        q("INSERT INTO quotes (event_id, title, quote_date) VALUES (?, 'ZZRE Angebot', CURDATE())", [$termin]);
        $angebotId = (int) $GLOBALS['db']->lastInsertId();
        q("INSERT INTO quote_items (quote_id, label, amount_cents) VALUES (?, 'ZZRE Posten', 162405)", [$angebotId]);
        $angebot = quote_totals(row('SELECT * FROM quotes WHERE id = ?', [$angebotId]), quote_items($angebotId));

        $vId = $vertrag($angebot['total'], $termin, $angebotId);
        [$zeile, $blatt] = $rechnung($vId);
        $pruefe("$lage: Rechnung nennt den Endbetrag des Angebots", $blatt['total'] === $angebot['total'],
                fmt_money($blatt['total']) . ' statt ' . fmt_money($angebot['total']));
        $pruefe("$lage: Netto und Steuer wie im Angebot",
                $blatt['net'] === $angebot['net'] && $blatt['vat'] === $angebot['vat'],
                fmt_money($blatt['net']) . ' + ' . fmt_money($blatt['vat']));
        $pruefe("$lage: gespeichert ist, was auf dem Blatt steht",
                (int) $zeile['net_cents'] === $blatt['net'] && (int) $zeile['vat_cents'] === $blatt['vat']
                && (int) $zeile['total_cents'] === $blatt['total']);
        $pruefe("$lage: der Vertragstext nennt denselben Betrag",
                contract_values(contract_full($vId) ?? [])['{gage}'] === fmt_money($blatt['total']));
    }

    // -------------------------------------------------------- Vertrag ohne Angebot
    //
    // Eine frei eingetippte Gage lässt sich nicht immer in ein Netto zerlegen,
    // das mit gerundeter Steuer wieder genau sie ergibt. Der Endbetrag gilt
    // trotzdem, denn er steht im Vertrag. 1 bis 200 Cent treffen alle Reste.
    $steuer(false, 19);
    [, $blatt] = $rechnung($vertrag(75000));
    $pruefe('750 € Gage ohne Angebot ergeben eine Rechnung über 750 €', $blatt['total'] === 75000, fmt_money($blatt['total']));

    $daneben = [];
    for ($cent = 75001; $cent <= 75200; $cent++) {
        [$zeile, $blatt] = $rechnung($vertrag($cent));
        if ($blatt['total'] !== $cent || (int) $zeile['total_cents'] !== $cent) $daneben[] = $cent;
    }
    $pruefe('200 krumme Gagen kommen centgenau auf der Rechnung an', !$daneben, count($daneben) . ' daneben');

    // -------------------------------------------- Was schon geschrieben ist, bleibt
    //
    // Eine Rechnung aus der Zeit davor: netto die Gage, Steuer obendrauf. Sie
    // ist womöglich verschickt und darf sich beim Ansehen nicht ändern.
    q("INSERT INTO sales_invoices (invoice_no, invoice_date, net_cents, vat_percent, vat_cents, total_cents)
       VALUES ('ZZRE-ALT', CURDATE(), 193262, 19, 36720, 229982)");
    $altId = (int) $GLOBALS['db']->lastInsertId();
    q("INSERT INTO sales_invoice_items (invoice_id, label, amount_cents, sort) VALUES (?, 'ZZRE alt', 193262, 1)", [$altId]);
    $alt = invoice_totals(row('SELECT * FROM sales_invoices WHERE id = ?', [$altId]), invoice_items($altId));
    $pruefe('Eine bestehende Rechnung behält ihre Zahlen', $alt === ['net' => 193262, 'vat' => 36720, 'total' => 229982]);

    q("INSERT INTO sales_invoice_items (invoice_id, label, amount_cents, sort) VALUES (?, 'ZZRE Fahrt', 10000, 2)", [$altId]);
    $mehr = invoice_totals(row('SELECT * FROM sales_invoices WHERE id = ?', [$altId]), invoice_items($altId));
    $pruefe('Ein weiterer Posten kommt netto dazu, die Steuer rechnet neu',
            $mehr === ['net' => 203262, 'vat' => 38620, 'total' => 241882]);

    // ------------------------------------------------------------------ Die Demo
    //
    // Sie ist das Erste, was jemand sieht, und zeigte 750 € am Termin neben
    // 1.932,62 € im Vertrag und 2.299,82 € auf der Rechnung.
    q("INSERT INTO events (type, title, date, time, time_end, status, fee, created_by)
       VALUES ('gig', 'ZZRE Demo', CURDATE(), '21:00', '00:30', 'bestaetigt', '750 €', 1)");
    $demoTermin = (int) $GLOBALS['db']->lastInsertId();
    demo_install_quote($demoTermin, 1);
    demo_install_contract($demoTermin, 1);
    $q = row('SELECT * FROM quotes WHERE event_id = ?', [$demoTermin]);
    $soll = quote_totals($q, quote_items((int) $q['id']))['total'];
    $v = row('SELECT * FROM contracts WHERE event_id = ?', [$demoTermin]);
    $r = row('SELECT * FROM sales_invoices WHERE event_id = ?', [$demoTermin]);
    $am = (string) row('SELECT fee FROM events WHERE id = ?', [$demoTermin])['fee'];
    $pruefe('Demo: Angebot, Vertrag und Rechnung nennen denselben Betrag',
            (int) $v['fee_cents'] === $soll && (int) $r['total_cents'] === $soll,
            fmt_money($soll) . ' / ' . fmt_money((int) $v['fee_cents']) . ' / ' . fmt_money((int) $r['total_cents']));
    $pruefe('Demo: am Termin steht derselbe Betrag', price_to_cents($am) === $soll, "$am statt " . fmt_money($soll));
} finally {
    $GLOBALS['db']->rollBack();
}

printf("%s%d ok, %d Fehler%s", PHP_EOL, $ok, $fehler, PHP_EOL);
exit($fehler ? 1 : 0);
