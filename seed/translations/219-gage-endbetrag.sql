-- Die Gage im Vertrag ist ein Endbetrag, die Posten der Rechnung sind netto.
SET NAMES utf8mb4;

INSERT INTO translations (lang, tkey, value) VALUES
('en','contract_fee_gross','The total the promoter pays. If you charge VAT, it is included.'),
('nl','contract_fee_gross','Het eindbedrag dat de organisator betaalt. Brengen jullie btw in rekening, dan is die inbegrepen.'),
('fr','contract_fee_gross','Le montant total que paie l''organisateur. Si vous facturez la TVA, elle est comprise.'),
('es','contract_fee_gross','El importe total que paga el promotor. Si facturáis IVA, está incluido.'),
('it','contract_fee_gross','L''importo totale che paga l''organizzatore. Se applicate l''IVA, è compresa.'),
('en','inv_items_net','Items are net amounts, VAT is added below. That is why the fee from the contract appears here without tax.'),
('nl','inv_items_net','Posten zijn nettobedragen, de btw komt er onderaan bij. Daarom staat de gage uit het contract hier zonder btw.'),
('fr','inv_items_net','Les postes sont des montants hors taxes, la TVA s''ajoute en dessous. C''est pourquoi le cachet du contrat figure ici sans taxe.'),
('es','inv_items_net','Los conceptos son importes netos, el IVA se añade abajo. Por eso el caché del contrato aparece aquí sin impuesto.'),
('it','inv_items_net','Le voci sono importi netti, l''IVA si aggiunge sotto. Per questo il cachet del contratto compare qui senza imposta.')
ON DUPLICATE KEY UPDATE value = value;
