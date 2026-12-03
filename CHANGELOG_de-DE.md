# 1.0.1

* Fehlerbehebung: Eine als Text gespeicherte Ja/Nein-Einstellung (z. B. per `system:config:set`) führte zu einem schweren Fehler, trackd.one fehlte dann im Verkaufskanal. Der Zahlungsstatus-Abgleich berücksichtigt nur noch die neueste Transaktion einer Bestellung (ein später Webhook einer verworfenen Zahlungsart storniert keine bezahlte Bestellung mehr), meldet Rückbuchungen (Chargeback) als storniert und Teilerstattungen mit dem erstatteten Betrag (Summe der abgeschlossenen Erstattungen). Bestellungen mit offener, laufender oder unbestätigter Zahlung (PayPal, SEPA, Klarna, Nachnahme …) gelten als offen statt bezahlt. Positionen werden auch bei Kundengruppen mit Nettopreisen brutto gemeldet.

# 1.0.0

* Erste Version für Shopware 6.6 und 6.7: cookieloses Tracking-Script (Web Vitals und Heatmaps optional), Umsatz auf der Bestellbestätigung einmal je Bestellung (Summe, Währung, Bestellnummer, Positionen, Zahlungsstatus – keine Kundendaten), Shop-Funnel (Produkt angesehen, in den Warenkorb inkl. Listen, Checkout gestartet), Testbestellungen per E-Mail oder @Domain ausschließen, Zahlungsstatus-Abgleich über die trackd.one-API (bezahlt, storniert, erstattet), optional „Erst nach Einwilligung laden“ mit Eintrag im Cookie-Banner.
