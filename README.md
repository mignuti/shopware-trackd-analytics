# trackd.one für Shopware 6

Verbindet deinen Shopware-Shop mit [trackd.one](https://trackd.one), der datenschutzfreundlichen Analyse ohne
Cookies und ohne Fingerprinting, gehostet in der EU:

- **Reichweite:** Seitenaufrufe, Besucher, Herkunft und Kampagnen (UTM), optional Web Vitals und Heatmaps.
- **Umsatz:** Auf der Bestellbestätigung meldet der Shop jede Bestellung genau einmal – Summe, Währung,
  Bestellnummer, Positionen (Artikelnummer, Name, Preis, Menge) und Zahlungsstatus. **Keine Kundendaten:** kein
  Name, keine Adresse, keine E-Mail-Adresse.
- **Shop-Funnel:** Produkt angesehen, in den Warenkorb (Produktseite und Listen), Checkout gestartet.
- **Zahlungsstatus (optional, mit API-Schlüssel):** Wird eine Bestellung später bezahlt (Vorkasse, Rechnung),
  storniert, zurückgebucht oder (auch teilweise) erstattet, meldet der Shop das an trackd.one – der Umsatz bleibt
  korrekt. Maßgeblich ist die neueste Zahlung einer Bestellung.
- **Testbestellungen ausschließen:** per E-Mail-Adresse oder @Domain (der Vergleich passiert im Shop).
- **Einwilligung (optional):** trackd.one braucht meist keine Einwilligung. Wer trotzdem fragen möchte, schaltet
  „Erst nach Einwilligung laden“ ein – trackd.one erscheint dann im Cookie-Banner unter „Statistik“.

Das Script kommt über eine Template-Erweiterung in jede Storefront-Seite, ohne Theme-Anpassung. In der
Administration fügt das Plugin nichts ein. Alle Einstellungen gelten pro Verkaufskanal.

Kompatibel: **Shopware 6.6 und 6.7** (PHP 8.2 oder neuer). Getestet mit 6.6.10 und 6.7.2.

**Ladezeit:** `t.js` (≈ 2 KB komprimiert) und das Shop-Script (≈ 1,5 KB) laden mit `defer` und blockieren den
Seitenaufbau nicht.

## Voraussetzung: trackd.one-Konto und Website

1. Auf **[trackd.one](https://trackd.one/app/register)** registrieren (7 Tage alle Funktionen kostenlos testen).
2. Den Shop als **Website** anlegen – die Domain muss zur Domain des Verkaufskanals passen.
3. Die **Website-ID** unter Website → Einstellungen → Installation kopieren.
4. Optional für den Zahlungsstatus: unter Konto → API-Schlüssel einen Schlüssel mit der Berechtigung
   „Darf Bestellstatus ändern“ erstellen.

## Installation

- **Composer (empfohlen):** `composer require mignuti/shopware-trackd-analytics`, dann
  `bin/console plugin:refresh && bin/console plugin:install --activate TrackdAnalytics && bin/console cache:clear`.
  Updates kommen mit `composer update mignuti/shopware-trackd-analytics`.
- **Administration:** Erweiterungen → Meine Erweiterungen → **Erweiterung hochladen** → `trackd-shopware.zip`,
  dann installieren und aktivieren.
- **Konsole:** ZIP nach `custom/plugins/` entpacken (Ordner `TrackdAnalytics`), dann
  `bin/console plugin:refresh && bin/console plugin:install --activate TrackdAnalytics && bin/console cache:clear`.

## Einrichten

Erweiterungen → Meine Erweiterungen → **trackd.one** → Konfigurieren (oben den Verkaufskanal wählen, sonst gilt
die Einstellung für alle):

| Einstellung | Standard | Bedeutung |
|---|---|---|
| Website-ID | – | Pflicht; ohne ID bindet das Plugin nichts ein |
| Web Vitals / Heatmaps | aus | Ladezeiten echter Besuche / zusammengefasste Klickpositionen |
| Erst nach Einwilligung laden | aus | Eintrag im Cookie-Banner (Statistik), t.js erst nach Zustimmung |
| Bestellungen als Umsatz melden | an | Kauf-Event auf der Bestellbestätigung |
| Shop-Funnel | an | Produkt angesehen, in den Warenkorb, Checkout gestartet |
| Testbestellungen ignorieren | – | eine E-Mail-Adresse oder @Domain pro Zeile |
| API-Schlüssel | – | für den Zahlungsstatus-Abgleich |
| Server-URL | https://trackd.one | nur für eigene trackd-Server |

Danach den Cache leeren und den Shop in einem privaten Fenster öffnen – der Besuch erscheint in trackd.one in
Echtzeit.

## Datenschutz

Nenne trackd.one in der Datenschutzerklärung deines Shops (Textvorschlag und Auftragsverarbeitungsvertrag:
<https://trackd.one/docs/privacy-gdpr/>, <https://trackd.one/legal/avv/>). Gespeichert wird vom Plugin nur die
Markierung `customFields.trackd_reported` an gemeldeten Bestellungen, damit ein Neuladen der Bestellbestätigung
keinen zweiten Kauf meldet.

Doku: <https://trackd.one/docs/shopware/> · Lizenz: MIT · Mignuti Media
