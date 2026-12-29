import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useState,
  type ReactNode,
} from "react"
import { useAuth } from "../auth/AuthContext"

export type AppLanguage = "bs" | "en" | "de"

const translations: Record<string, Partial<Record<Exclude<AppLanguage, 'bs'>, string>>> = {
  "Provjera prijave...": {
    "en": "Checking sign-in...",
    "de": "Anmeldung wird geprüft..."
  },
  "Provjera dozvola...": {
    "en": "Checking permissions...",
    "de": "Berechtigungen werden geprüft..."
  },
  "GLAVNO": {
    "en": "MAIN",
    "de": "HAUPTMENÜ"
  },
  "Nova ponuda": {
    "en": "New quote",
    "de": "Neues Angebot"
  },
  "Pretraži ponude": {
    "en": "Search quotes",
    "de": "Angebote suchen"
  },
  "Pretraži poziciju": {
    "en": "Search position",
    "de": "Position suchen"
  },
  "Historija kalkulacija": {
    "en": "Calculation history",
    "de": "Kalkulationshistorie"
  },
  "Analiza": {
    "en": "Analytics",
    "de": "Analyse"
  },
  "BAZA PODATAKA": {
    "en": "DATABASE",
    "de": "DATENBANK"
  },
  "Kupci": {
    "en": "Customers",
    "de": "Kunden"
  },
  "Materijali": {
    "en": "Materials",
    "de": "Materialien"
  },
  "Mašine i satnice": {
    "en": "Machines and hourly rates",
    "de": "Maschinen und Stundensätze"
  },
  "Obrade": {
    "en": "Treatments",
    "de": "Bearbeitungen"
  },
  "POSTAVKE": {
    "en": "SETTINGS",
    "de": "EINSTELLUNGEN"
  },
  "Korisnici i privilegije": {
    "en": "Users and permissions",
    "de": "Benutzer und Berechtigungen"
  },
  "Evidencija aktivnosti": {
    "en": "Activity log",
    "de": "Aktivitätsprotokoll"
  },
  "Postavke": {
    "en": "Settings",
    "de": "Einstellungen"
  },
  "Sistem aktivan": {
    "en": "System active",
    "de": "System aktiv"
  },
  "Odjava": {
    "en": "Log out",
    "de": "Abmelden"
  },
  "Otvori meni": {
    "en": "Open menu",
    "de": "Menü öffnen"
  },
  "Zatvori meni": {
    "en": "Close menu",
    "de": "Menü schließen"
  },
  "ADMINISTRACIJA": {
    "en": "ADMINISTRATION",
    "de": "VERWALTUNG"
  },
  "Pregled ko je i kada kreirao, mijenjao ili brisao podatke u sistemu.": {
    "en": "View who created, changed or deleted data in the system, and when.",
    "de": "Zeigt, wer wann Daten im System erstellt, geändert oder gelöscht hat."
  },
  "Posljednje aktivnosti": {
    "en": "Recent activity",
    "de": "Letzte Aktivitäten"
  },
  "Prikazano je najviše 300 posljednjih zapisa.": {
    "en": "Up to 300 most recent entries are shown.",
    "de": "Es werden maximal 300 der letzten Einträge angezeigt."
  },
  "Sve radnje": {
    "en": "All actions",
    "de": "Alle Aktionen"
  },
  "Svi moduli": {
    "en": "All modules",
    "de": "Alle Module"
  },
  "Učitavanje evidencije...": {
    "en": "Loading activity log...",
    "de": "Aktivitätsprotokoll wird geladen..."
  },
  "Datum i vrijeme": {
    "en": "Date and time",
    "de": "Datum und Uhrzeit"
  },
  "Korisnik": {
    "en": "User",
    "de": "Benutzer"
  },
  "Radnja": {
    "en": "Action",
    "de": "Aktion"
  },
  "Modul": {
    "en": "Module",
    "de": "Modul"
  },
  "Predmet": {
    "en": "Item",
    "de": "Objekt"
  },
  "Detalji": {
    "en": "Details",
    "de": "Details"
  },
  "Evidencija prikazuje aktivnosti korisnika CNC modula.": {
    "en": "This log shows user activity in the CNC module.",
    "de": "Dieses Protokoll zeigt die Benutzeraktivitäten im CNC-Modul."
  },
  "Upravljanje kupcima.": {
    "en": "Customer management.",
    "de": "Kundenverwaltung."
  },
  "Kupci koji će biti dostupni prilikom izrade ponude.": {
    "en": "Customers available when creating a quote.",
    "de": "Kunden, die bei der Angebotserstellung verfügbar sind."
  },
  "Podrazumijevane postavke ponude": {
    "en": "Default quote settings",
    "de": "Standard-Angebotseinstellungen"
  },
  "Ove vrijednosti se automatski primjenjuju nakon odabira kupca. Mogu se promijeniti po poziciji.": {
    "en": "These values are applied automatically when the customer is selected. They can be changed per position.",
    "de": "Diese Werte werden nach Auswahl des Kunden automatisch angewendet. Sie können je Position geändert werden."
  },
  "Marža za ovog kupca (%)": {
    "en": "Margin for this customer (%)",
    "de": "Marge für diesen Kunden (%)"
  },
  "Prazno koristi maržu iz općih postavki.": {
    "en": "Leave blank to use the margin from general settings.",
    "de": "Leer lassen, um die Marge aus den allgemeinen Einstellungen zu verwenden."
  },
  "Transport kod novih ponuda": {
    "en": "Transport for new quotes",
    "de": "Transport für neue Angebote"
  },
  "Standardno (sa transportom)": {
    "en": "Default (with transport)",
    "de": "Standard (mit Transport)"
  },
  "Opća marža": {
    "en": "General margin",
    "de": "Allgemeine Marge"
  },
  "Postavke ponude": {
    "en": "Quote settings",
    "de": "Angebotseinstellungen"
  },
  "Standardno": {
    "en": "Default",
    "de": "Standard"
  },
  "Marža kupca mora biti između 0% i 200%.": {
    "en": "Customer margin must be between 0% and 200%.",
    "de": "Die Kundenmarge muss zwischen 0 % und 200 % liegen."
  },
  "Naziv kupca": {
    "en": "Customer name",
    "de": "Kundenname"
  },
  "Ulica i broj": {
    "en": "Street and number",
    "de": "Straße und Hausnummer"
  },
  "Poštanski broj": {
    "en": "Postal code",
    "de": "Postleitzahl"
  },
  "Grad": {
    "en": "City",
    "de": "Stadt"
  },
  "Država": {
    "en": "Country",
    "de": "Land"
  },
  "Aktivno": {
    "en": "Active",
    "de": "Aktiv"
  },
  "Napomena": {
    "en": "Note",
    "de": "Hinweis"
  },
  "Otkaži": {
    "en": "Cancel",
    "de": "Abbrechen"
  },
  "Naziv": {
    "en": "Name",
    "de": "Bezeichnung"
  },
  "Adresa": {
    "en": "Address",
    "de": "Adresse"
  },
  "Status": {
    "en": "Status",
    "de": "Status"
  },
  "Akcije": {
    "en": "Actions",
    "de": "Aktionen"
  },
  "Učitavanje kupaca...": {
    "en": "Loading customers...",
    "de": "Kunden werden geladen..."
  },
  "Nema unesenih kupaca.": {
    "en": "No customers have been added.",
    "de": "Es wurden noch keine Kunden angelegt."
  },
  "Uredi": {
    "en": "Edit",
    "de": "Bearbeiten"
  },
  "Obriši": {
    "en": "Delete",
    "de": "Löschen"
  },
  "Pregled poslovanja": {
    "en": "Business overview",
    "de": "Geschäftsübersicht"
  },
  "Pregled ponuda, prodajnih aktivnosti i zadataka koji traže pažnju.": {
    "en": "Overview of quotes, sales activities and tasks that need attention.",
    "de": "Übersicht über Angebote, Vertriebsaktivitäten und Aufgaben, die Aufmerksamkeit erfordern."
  },
  "Rezime ponuda": {
    "en": "Quote summary",
    "de": "Angebotsübersicht"
  },
  "Finansijski pokazatelji se računaju iz spremljenih ponuda.": {
    "en": "Financial indicators are calculated from saved quotes.",
    "de": "Finanzkennzahlen werden anhand gespeicherter Angebote berechnet."
  },
  "Period izvještaja": {
    "en": "Reporting period",
    "de": "Berichtszeitraum"
  },
  "Ovaj mjesec": {
    "en": "This month",
    "de": "Dieser Monat"
  },
  "Prethodni mjesec": {
    "en": "Previous month",
    "de": "Vorheriger Monat"
  },
  "Ova godina": {
    "en": "This year",
    "de": "Dieses Jahr"
  },
  "Sve vrijeme": {
    "en": "All time",
    "de": "Gesamter Zeitraum"
  },
  "Prilagođeni period": {
    "en": "Custom period",
    "de": "Benutzerdefinierter Zeitraum"
  },
  "Od": {
    "en": "From",
    "de": "Von"
  },
  "Do": {
    "en": "To",
    "de": "Bis"
  },
  "Datum početka ne može biti poslije datuma završetka.": {
    "en": "The start date cannot be later than the end date.",
    "de": "Das Startdatum darf nicht nach dem Enddatum liegen."
  },
  "Pokušaj ponovo": {
    "en": "Try again",
    "de": "Erneut versuchen"
  },
  "Nove ponude": {
    "en": "New quotes",
    "de": "Neue Angebote"
  },
  "Otvorene ponude": {
    "en": "Open quotes",
    "de": "Offene Angebote"
  },
  "Vrijednost ponuda": {
    "en": "Quote value",
    "de": "Angebotswert"
  },
  "Za praćenje": {
    "en": "Follow-up",
    "de": "Nachverfolgung"
  },
  "Poslane ponude starije od 7 dana ili s dospjelim kontaktom": {
    "en": "Sent quotes older than 7 days or with a follow-up due",
    "de": "Versendete Angebote, die älter als 7 Tage sind oder bei denen ein Kontakt fällig ist"
  },
  "Započni novu kalkulaciju": {
    "en": "Start a new calculation",
    "de": "Neue Kalkulation starten"
  },
  "Uvoz upita kupca": {
    "en": "Import customer inquiry",
    "de": "Kundenanfrage importieren"
  },
  "Excel ili tekstualni PDF": {
    "en": "Excel or text-based PDF",
    "de": "Excel oder durchsuchbares PDF"
  },
  "Pregled i upravljanje ponudama": {
    "en": "View and manage quotes",
    "de": "Angebote anzeigen und verwalten"
  },
  "Pronađi raniju kalkulaciju": {
    "en": "Find a previous calculation",
    "de": "Frühere Kalkulation finden"
  },
  "Nedavne ponude": {
    "en": "Recent quotes",
    "de": "Aktuelle Angebote"
  },
  "Ponude kreirane ili ažurirane u posljednje vrijeme.": {
    "en": "Quotes created or updated recently.",
    "de": "Kürzlich erstellte oder aktualisierte Angebote."
  },
  "Sve ponude": {
    "en": "All quotes",
    "de": "Alle Angebote"
  },
  "Učitavanje ponuda…": {
    "en": "Loading quotes…",
    "de": "Angebote werden geladen…"
  },
  "Još nema spremljenih ponuda": {
    "en": "No saved quotes yet",
    "de": "Noch keine gespeicherten Angebote"
  },
  "Kada napraviš prvu ponudu, ovdje će se prikazati pregled.": {
    "en": "Once you create your first quote, an overview will appear here.",
    "de": "Sobald Sie Ihr erstes Angebot erstellen, wird hier eine Übersicht angezeigt."
  },
  "Kreiraj prvu ponudu": {
    "en": "Create your first quote",
    "de": "Erstes Angebot erstellen"
  },
  "Broj ponude": {
    "en": "Quote number",
    "de": "Angebotsnummer"
  },
  "Kupac": {
    "en": "Customer",
    "de": "Kunde"
  },
  "Datum": {
    "en": "Date",
    "de": "Datum"
  },
  "Prodajna vrijednost": {
    "en": "Sales value",
    "de": "Verkaufswert"
  },
  "Otvori": {
    "en": "Open",
    "de": "Öffnen"
  },
  "Ponude za praćenje": {
    "en": "Quotes to follow up",
    "de": "Angebote zur Nachverfolgung"
  },
  "Zahtijevaju provjeru odgovora kupca.": {
    "en": "Require a customer response check.",
    "de": "Erfordern eine Überprüfung der Kundenrückmeldung."
  },
  "Učitavanje…": {
    "en": "Loading…",
    "de": "Wird geladen…"
  },
  "Nema ponuda za praćenje": {
    "en": "No quotes to follow up",
    "de": "Keine Angebote zur Nachverfolgung"
  },
  "Nema poslanih ponuda sa dospjelim kontaktom ili starijih od 7 dana.": {
    "en": "There are no sent quotes with an overdue follow-up or older than 7 days.",
    "de": "Es gibt keine versendeten Angebote mit überfälligem Kontakt oder einem Alter von mehr als 7 Tagen."
  },
  "Prikaži sve ponude za praćenje": {
    "en": "Show all quotes to follow up",
    "de": "Alle Angebote zur Nachverfolgung anzeigen"
  },
  "Statusi ponuda": {
    "en": "Quote statuses",
    "de": "Angebotsstatus"
  },
  "Raspored svih spremljenih ponuda.": {
    "en": "Distribution of all saved quotes.",
    "de": "Verteilung aller gespeicherten Angebote."
  },
  "ukupno": {
    "en": "total",
    "de": "gesamt"
  },
  "Prikaz se zasniva na podacima iz spremljenih ponuda. Vrijednosti ne uključuju ponude koje još nisu sačuvane.": {
    "en": "This view is based on saved quotes. Values do not include quotes that have not yet been saved.",
    "de": "Diese Ansicht basiert auf gespeicherten Angeboten. Noch nicht gespeicherte Angebote sind nicht enthalten."
  },
  "Prijava u sistem": {
    "en": "Sign in",
    "de": "Anmelden"
  },
  "Unesite svoje korisničke podatke za nastavak.": {
    "en": "Enter your user credentials to continue.",
    "de": "Geben Sie Ihre Anmeldedaten ein, um fortzufahren."
  },
  "E-mail adresa": {
    "en": "Email address",
    "de": "E-Mail-Adresse"
  },
  "Lozinka": {
    "en": "Password",
    "de": "Passwort"
  },
  "Pristup je dozvoljen samo registrovanim korisnicima.": {
    "en": "Access is restricted to registered users.",
    "de": "Der Zugriff ist nur registrierten Benutzern gestattet."
  },
  "Baza CNC mašina sa zasebnim satnicama programiranja, pripreme i obrade.": {
    "en": "CNC machine database with separate hourly rates for programming, setup and machining.",
    "de": "CNC-Maschinendatenbank mit separaten Stundensätzen für Programmierung, Rüsten und Bearbeitung."
  },
  "Osvježi": {
    "en": "Refresh",
    "de": "Aktualisieren"
  },
  "Napomena:": {
    "en": "Note:",
    "de": "Hinweis:"
  },
  "Satnice programiranja, pripreme i obrade podešavaju se zasebno za svaku mašinu. Starije mašine bez unesene satnice programiranja zadržavaju dosadašnju vrijednost od 35 €/h. Mašine deaktiviramo umjesto da ih brišemo, kako bismo sačuvali historijske ponude.": {
    "en": "Programming, setup and machining rates are configured separately for each machine. Older machines without a programming rate keep the previous value of €35/hour. Machines are deactivated instead of deleted to preserve historical quotes.",
    "de": "Die Stundensätze für Programmierung, Rüsten und Bearbeitung werden für jede Maschine separat festgelegt. Ältere Maschinen ohne hinterlegten Programmiersatz behalten den bisherigen Wert von 35 €/h. Maschinen werden deaktiviert statt gelöscht, damit historische Angebote erhalten bleiben."
  },
  "Odustani od uređivanja": {
    "en": "Cancel editing",
    "de": "Bearbeitung abbrechen"
  },
  "Oznaka mašine *": {
    "en": "Machine code *",
    "de": "Maschinenkennung *"
  },
  "Oznaka se ne mijenja jer se koristi u postojećim i novim pozicijama.": {
    "en": "The code cannot be changed because it is used in existing and new positions.",
    "de": "Die Kennung kann nicht geändert werden, da sie in bestehenden und neuen Positionen verwendet wird."
  },
  "Naziv mašine *": {
    "en": "Machine name *",
    "de": "Maschinenname *"
  },
  "Vrsta mašine": {
    "en": "Machine type",
    "de": "Maschinentyp"
  },
  "Satnica programiranja (€/h) *": {
    "en": "Programming rate (€/h) *",
    "de": "Programmiersatz (€/h) *"
  },
  "Satnica pripreme (€/h) *": {
    "en": "Setup rate (€/h) *",
    "de": "Rüststundensatz (€/h) *"
  },
  "Satnica obrade (€/h) *": {
    "en": "Machining rate (€/h) *",
    "de": "Bearbeitungsstundensatz (€/h) *"
  },
  "Aktivna mašina": {
    "en": "Active machine",
    "de": "Aktive Maschine"
  },
  "Očisti polja": {
    "en": "Clear fields",
    "de": "Felder leeren"
  },
  "Pregled mašina": {
    "en": "Machine overview",
    "de": "Maschinenübersicht"
  },
  "Ukupno evidentirano:": {
    "en": "Total recorded:",
    "de": "Insgesamt erfasst:"
  },
  ". Aktivne:": {
    "en": ". Active:",
    "de": ". Aktiv:"
  },
  "Samo aktivne": {
    "en": "Active only",
    "de": "Nur aktive"
  },
  "Samo neaktivne": {
    "en": "Inactive only",
    "de": "Nur inaktive"
  },
  "Sve mašine": {
    "en": "All machines",
    "de": "Alle Maschinen"
  },
  "Učitavanje mašina...": {
    "en": "Loading machines...",
    "de": "Maschinen werden geladen..."
  },
  "Nema mašina za odabrani filter.": {
    "en": "No machines match the selected filter.",
    "de": "Keine Maschinen für den ausgewählten Filter."
  },
  "Oznaka": {
    "en": "Code",
    "de": "Kennung"
  },
  "Vrsta": {
    "en": "Type",
    "de": "Typ"
  },
  "Programiranje (€/h)": {
    "en": "Programming (€/h)",
    "de": "Programmierung (€/h)"
  },
  "Priprema (€/h)": {
    "en": "Setup (€/h)",
    "de": "Rüsten (€/h)"
  },
  "Obrada (€/h)": {
    "en": "Machining (€/h)",
    "de": "Bearbeitung (€/h)"
  },
  "Baza materijala i nabavnih cijena za CNC kalkulaciju.": {
    "en": "Material and purchase price database for CNC calculations.",
    "de": "Material- und Einkaufspreisdatenbank für CNC-Kalkulationen."
  },
  "Početne cijene prenesene su iz dosadašnjeg kalkulatora. Prije upotrebe u stvarnim ponudama potvrdi ih prema aktuelnim cijenama dobavljača. Deaktivacija materijala čuva ga u bazi i ne briše historijske ponude.": {
    "en": "Initial prices were transferred from the previous calculator. Before using them in real quotes, verify them against current supplier prices. Deactivating a material keeps it in the database and preserves historical quotes.",
    "de": "Die Anfangspreise wurden aus dem bisherigen Rechner übernommen. Bitte prüfen Sie diese vor Verwendung in echten Angeboten anhand der aktuellen Lieferantenpreise. Durch Deaktivieren bleibt das Material in der Datenbank und historische Angebote bleiben erhalten."
  },
  "Oznaka materijala *": {
    "en": "Material code *",
    "de": "Materialkennzeichnung *"
  },
  "Oznaka se ne mijenja nakon kreiranja jer se koristi kao ključ u postojećim pozicijama.": {
    "en": "The code cannot be changed after creation because it is used as a key in existing positions.",
    "de": "Die Kennzeichnung kann nach der Erstellung nicht geändert werden, da sie als Schlüssel in bestehenden Positionen verwendet wird."
  },
  "Naziv *": {
    "en": "Name *",
    "de": "Name *"
  },
  "Grupa": {
    "en": "Group",
    "de": "Gruppe"
  },
  "Standard": {
    "en": "Standard",
    "de": "Norm"
  },
  "Gustina (kg/m³) *": {
    "en": "Density (kg/m³) *",
    "de": "Dichte (kg/m³) *"
  },
  "Nabavna cijena (€/kg) *": {
    "en": "Purchase price (€/kg) *",
    "de": "Einkaufspreis (€/kg) *"
  },
  "Aktivan materijal": {
    "en": "Active material",
    "de": "Aktives Material"
  },
  "Pregled materijala": {
    "en": "Material overview",
    "de": "Materialübersicht"
  },
  "Ukupno u bazi:": {
    "en": "Total in database:",
    "de": "Gesamt in Datenbank:"
  },
  "· Aktivni:": {
    "en": "· Active:",
    "de": "· Aktiv:"
  },
  "Aktivni": {
    "en": "Active",
    "de": "Aktiv"
  },
  "Neaktivni": {
    "en": "Inactive",
    "de": "Inaktiv"
  },
  "Svi": {
    "en": "All",
    "de": "Alle"
  },
  "Učitavanje materijala...": {
    "en": "Loading materials...",
    "de": "Materialien werden geladen..."
  },
  "Nema materijala za prikaz u odabranom filteru.": {
    "en": "No materials match the selected filter.",
    "de": "Keine Materialien für den ausgewählten Filter."
  },
  "Gustina (kg/m³)": {
    "en": "Density (kg/m³)",
    "de": "Dichte (kg/m³)"
  },
  "Nabavna cijena (€/kg)": {
    "en": "Purchase price (€/kg)",
    "de": "Einkaufspreis (€/kg)"
  },
  "Provjeravam radnu ponudu...": {
    "en": "Checking the working quote...",
    "de": "Arbeitsangebot wird geprüft..."
  },
  "Vraćam posljednje automatski sačuvane podatke.": {
    "en": "Restoring the last automatically saved data.",
    "de": "Die zuletzt automatisch gespeicherten Daten werden wiederhergestellt."
  },
  "Pronađene su nedovršene ponude": {
    "en": "Unfinished quotes found",
    "de": "Unvollständige Angebote gefunden"
  },
  "Možeš nastaviti neku raniju kalkulaciju ili započeti novu. Trenutni unos još nije započet.": {
    "en": "You can continue a previous calculation or start a new one. No new entry has been started yet.",
    "de": "Sie können eine frühere Kalkulation fortsetzen oder eine neue beginnen. Die aktuelle Eingabe wurde noch nicht begonnen."
  },
  "Nastavi": {
    "en": "Continue",
    "de": "Fortsetzen"
  },
  "Započni novu ponudu": {
    "en": "Start a new quote",
    "de": "Neues Angebot starten"
  },
  "Izvoz PDF": {
    "en": "Export PDF",
    "de": "PDF exportieren"
  },
  "Izgled PDF ponude": {
    "en": "Quote PDF template",
    "de": "Angebots-PDF-Vorlage"
  },
  "Učitavanje šablona...": {
    "en": "Loading templates...",
    "de": "Vorlagen werden geladen..."
  },
  "Nije moguće učitati PDF šablone.": {
    "en": "Could not load PDF templates.",
    "de": "PDF-Vorlagen konnten nicht geladen werden."
  },
  "Šabloni nisu učitani. Koristi se standardni dizajn.": {
    "en": "Saved templates could not be loaded. The standard design will be used.",
    "de": "Gespeicherte Vorlagen konnten nicht geladen werden. Das Standarddesign wird verwendet."
  },
  "Izaberi sačuvani izgled PDF ponude.": {
    "en": "Choose a saved quote PDF template.",
    "de": "Wählen Sie eine gespeicherte Angebots-PDF-Vorlage aus."
  },
  "Unesi rok isporuke za ponudu.": {
    "en": "Enter the delivery time for this quote.",
    "de": "Geben Sie die Lieferzeit für dieses Angebot ein."
  },
  "Rok isporuke (dana)": {
    "en": "Delivery time (days)",
    "de": "Lieferzeit (Tage)"
  },
  "npr. 30": {
    "en": "e.g. 30",
    "de": "z. B. 30"
  },
  "Unesi cijeli broj dana veći od 0.": {
    "en": "Enter a whole number of days greater than 0.",
    "de": "Geben Sie eine ganze Anzahl von Tagen größer als 0 ein."
  },
  "Unesi ispravnu maržu od 0% ili više. Možeš koristiti decimalni zarez.": {
    "en": "Enter a valid margin of 0% or higher. You can use a decimal comma.",
    "de": "Geben Sie einen gültigen Aufschlag von mindestens 0 % ein. Sie können ein Dezimalkomma verwenden."
  },
  "Pregled PDF-a je blokiran. Dozvoli iskačuće prozore za ovu aplikaciju i pokušaj ponovo.": {
    "en": "The PDF preview was blocked. Allow pop-ups for this application and try again.",
    "de": "Die PDF-Vorschau wurde blockiert. Erlauben Sie Pop-ups für diese Anwendung und versuchen Sie es erneut."
  },
  "Generiši PDF": {
    "en": "Generate PDF",
    "de": "PDF erstellen"
  },
  "Izvoz PDF TG": {
    "en": "Export TG PDF",
    "de": "TG-PDF exportieren"
  },
  "Unesi dodatnu maržu koja će se dodati na postojeće prodajne cijene.": {
    "en": "Enter an additional margin to be added to the existing sales prices.",
    "de": "Geben Sie einen zusätzlichen Aufschlag ein, der zu den bestehenden Verkaufspreisen addiert wird."
  },
  "Dodatna marža (%)": {
    "en": "Additional margin (%)",
    "de": "Zusätzlicher Aufschlag (%)"
  },
  "Primjer: postojeća cijena 100,00 € uz dodatnu maržu od 15% postaje 115,00 €.": {
    "en": "Example: an existing price of €100.00 with an additional 15% margin becomes €115.00.",
    "de": "Beispiel: Ein bestehender Preis von 100,00 € wird mit einem zusätzlichen Aufschlag von 15 % zu 115,00 €."
  },
  "Ovaj dodatak važi samo za PDF TG. Standardna ponuda i cijene spremljene u bazi ostaju nepromijenjene.": {
    "en": "This adjustment applies only to the TG PDF. The standard quote and prices saved in the database remain unchanged.",
    "de": "Dieser Aufschlag gilt nur für das TG-PDF. Das Standardangebot und die in der Datenbank gespeicherten Preise bleiben unverändert."
  },
  "Odustani": {
    "en": "Cancel",
    "de": "Abbrechen"
  },
  "Generiši PDF TG": {
    "en": "Generate TG PDF",
    "de": "TG-PDF erstellen"
  },
  "Historijska kalkulacija je učitana.": {
    "en": "Historical calculation loaded.",
    "de": "Historische Kalkulation wurde geladen."
  },
  "Provjera uvezenog upita": {
    "en": "Imported inquiry review",
    "de": "Prüfung der importierten Anfrage"
  },
  "Datoteka:": {
    "en": "File:",
    "de": "Datei:"
  },
  ". Provjeri šifre, nazive i količine prije primjene.": {
    "en": ". Check codes, names and quantities before applying.",
    "de": ". Bitte prüfen Sie Kennungen, Namen und Mengen vor der Übernahme."
  },
  "Zatvori": {
    "en": "Close",
    "de": "Schließen"
  },
  "Odaberi:": {
    "en": "Select:",
    "de": "Auswählen:"
  },
  "Uvoz zamjenjuje trenutni spisak pozicija tek nakon potvrde. Za PDF je obavezna ručna potvrda; skenirani PDF bez tekstualnog sloja zahtijeva OCR.": {
    "en": "The import replaces the current position list only after confirmation. Manual confirmation is required for PDFs; scanned PDFs without a text layer require OCR.",
    "de": "Der Import ersetzt die aktuelle Positionsliste erst nach Bestätigung. Bei PDFs ist eine manuelle Bestätigung erforderlich; gescannte PDFs ohne Textebene benötigen OCR."
  },
  "Provjera postojećih pozicija": {
    "en": "Check existing positions",
    "de": "Bestehende Positionen prüfen"
  },
  "Provjeri šifre u bazi prije nastavka. Kod razlike u nazivu tehnički podaci se neće automatski preuzeti dok to ne potvrdiš.": {
    "en": "Check the codes in the database before continuing. If the name differs, technical data will not be imported automatically until you confirm it.",
    "de": "Prüfen Sie vor dem Fortfahren die Kennungen in der Datenbank. Bei abweichender Bezeichnung werden technische Daten erst nach Ihrer Bestätigung automatisch übernommen."
  },
  "Provjereno": {
    "en": "Checked",
    "de": "Geprüft"
  },
  "poznatih,": {
    "en": "known,",
    "de": "bekannt,"
  },
  "novih,": {
    "en": "new,",
    "de": "neu,"
  },
  "razlika u nazivu,": {
    "en": "name differences,",
    "de": "abweichende Bezeichnungen,"
  },
  "grešaka.": {
    "en": "errors.",
    "de": "Fehler."
  },
  "Prepoznavanje Excel kolona": {
    "en": "Excel column detection",
    "de": "Excel-Spaltenerkennung"
  },
  "Ako nazivi ili količine nisu prepoznati pravilno, odaberi kolone ručno. Ovo ne mijenja originalnu datoteku.": {
    "en": "If names or quantities were not detected correctly, select the columns manually. This does not change the original file.",
    "de": "Wenn Namen oder Mengen nicht korrekt erkannt wurden, wählen Sie die Spalten manuell aus. Die Originaldatei wird nicht verändert."
  },
  "Prvi red podataka": {
    "en": "First data row",
    "de": "Erste Datenzeile"
  },
  "— Ne koristi —": {
    "en": "— Do not use —",
    "de": "— Nicht verwenden —"
  },
  "Primijeni mapiranje": {
    "en": "Apply mapping",
    "de": "Zuordnung anwenden"
  },
  "Br.": {
    "en": "No.",
    "de": "Nr."
  },
  "Šifra": {
    "en": "Code",
    "de": "Kennung"
  },
  "Price Scale / Dodatne količine": {
    "en": "Price Scale / Additional quantities",
    "de": "Staffelmenge / zusätzliche Mengen"
  },
  "Provjera": {
    "en": "Check",
    "de": "Prüfung"
  },
  "Naziv u bazi:": {
    "en": "Name in database:",
    "de": "Name in der Datenbank:"
  },
  "Koristi tehničke podatke iz baze": {
    "en": "Use technical data from database",
    "de": "Technische Daten aus der Datenbank verwenden"
  },
  "Potvrđujem da sam pregledao podatke iz PDF-a.": {
    "en": "I confirm that I have reviewed the data from the PDF.",
    "de": "Ich bestätige, dass ich die Daten aus dem PDF geprüft habe."
  },
  "Provjerio sam brojeve pozicija, šifre artikala, nazive i količine te ispravio sve uočene greške.": {
    "en": "I have checked the position numbers, item codes, names and quantities, and corrected all detected errors.",
    "de": "Ich habe Positionsnummern, Artikelnummern, Bezeichnungen und Mengen geprüft und alle erkannten Fehler korrigiert."
  },
  "Kalkulacija CNC pozicija i priprema ponude.": {
    "en": "CNC position costing and quote preparation.",
    "de": "Kalkulation von CNC-Positionen und Angebotserstellung."
  },
  "Vrijeme izrade ponude": {
    "en": "Quote preparation time",
    "de": "Angebotserstellungszeit"
  },
  "📄 Izvezi PDF TG": {
    "en": "📄 Export TG PDF",
    "de": "📄 TG-PDF exportieren"
  },
  "Odaberi firmu za koju pripremaš ponudu.": {
    "en": "Select the company for which you are preparing the quote.",
    "de": "Wählen Sie das Unternehmen aus, für das Sie das Angebot erstellen."
  },
  "Odaberi kupca": {
    "en": "Select customer",
    "de": "Kunden auswählen"
  },
  "-- Odaberi kupca --": {
    "en": "-- Select customer --",
    "de": "-- Kunden auswählen --"
  },
  "Broj upita": {
    "en": "Inquiry number",
    "de": "Anfragenummer"
  },
  "Opcionalni broj upita kupca.": {
    "en": "Optional customer inquiry number.",
    "de": "Optionale Kundennummer der Anfrage."
  },
  "Broj upita kupca (nije obavezno)": {
    "en": "Customer inquiry number (optional)",
    "de": "Kunden-Anfragenummer (optional)"
  },
  "Ako kupac nije naveo broj upita, ostavi prazno.": {
    "en": "Leave this blank if the customer did not provide an inquiry number.",
    "de": "Leer lassen, wenn der Kunde keine Anfragenummer angegeben hat."
  },
  "UVOZ DOKUMENTACIJE": {
    "en": "DOCUMENT IMPORT",
    "de": "DOKUMENTENIMPORT"
  },
  "Uvezi Excel ili tekstualni PDF upit. Prije uvoza možeš provjeriti i urediti prepoznate pozicije.": {
    "en": "Import an Excel or text-based PDF inquiry. Before importing, you can review and edit the detected positions.",
    "de": "Importieren Sie eine Excel- oder durchsuchbare PDF-Anfrage. Vor dem Import können Sie die erkannten Positionen prüfen und bearbeiten."
  },
  "Količinske cijene (Staffelpreise)": {
    "en": "Tiered pricing (Staffelpreise)",
    "de": "Staffelpreise"
  },
  "Uključi kada kupac traži prodajnu cijenu za više različitih količina. Cijene se izračunavaju zasebno za svaku količinu i svaku poziciju.": {
    "en": "Enable this when the customer requests prices for several different quantities. Prices are calculated separately for each quantity and each position.",
    "de": "Aktivieren Sie diese Option, wenn der Kunde Verkaufspreise für mehrere unterschiedliche Mengen anfordert. Die Preise werden für jede Menge und jede Position separat berechnet."
  },
  "Uključi Staffelpreise": {
    "en": "Enable tiered pricing",
    "de": "Staffelpreise aktivieren"
  },
  "Iste količine za sve pozicije": {
    "en": "Same quantities for all positions",
    "de": "Gleiche Mengen für alle Positionen"
  },
  "Posebne količine za svaku poziciju": {
    "en": "Different quantities for each position",
    "de": "Individuelle Mengen je Position"
  },
  "Tražene količine za sve pozicije (komadi; zarez ili tačka-zarez)": {
    "en": "Requested quantities for all positions (pieces; comma or semicolon)",
    "de": "Angeforderte Mengen für alle Positionen (Stück; Komma oder Semikolon)"
  },
  "kom.": {
    "en": "pcs",
    "de": "Stk."
  },
  "Unesi barem jednu pozitivnu količinu.": {
    "en": "Enter at least one positive quantity.",
    "de": "Geben Sie mindestens eine positive Menge ein."
  },
  "Koristi pozitivne cijele brojeve, razdvojene zarezom ili tačka-zarezom. Primjer: 1; 2; 4.": {
    "en": "Use positive whole numbers separated by commas or semicolons. Example: 1; 2; 4.",
    "de": "Verwenden Sie positive ganze Zahlen, getrennt durch Kommas oder Semikolons. Beispiel: 1; 2; 4."
  },
  "Maksimalno je dozvoljeno 30 različitih količina po ponudi.": {
    "en": "A maximum of 30 different quantities is allowed per quote.",
    "de": "Pro Angebot sind maximal 30 unterschiedliche Mengen zulässig."
  },
  "Unesi količine odvojene tačka-zarezom ili zarezom u novoj koloni „Price Scale / Dodatne količine” u tabeli pozicija. Svaka pozicija može imati različite količine. Kod prelaska iz zajedničkog načina, postojeća lista je kopirana u prazne pozicije.": {
    "en": "Enter quantities separated by semicolons or commas in the new “Price Scale / Additional quantities” column in the positions table. Each position can have different quantities. When switching from the shared mode, the existing list is copied to empty positions.",
    "de": "Geben Sie die Mengen, getrennt durch Semikolon oder Komma, in der neuen Spalte „Staffelmenge / zusätzliche Mengen“ der Positionstabelle ein. Jede Position kann unterschiedliche Mengen haben. Beim Wechsel aus dem gemeinsamen Modus wird die bestehende Liste in leere Positionen kopiert."
  },
  "Programiranje, priprema i trošak kontrole za seriju raspoređuju se prema svakoj količini. PDF i Excel prikazuju alternativne količine, a ne zbir narudžbi. Osnovna „Required Qty” ostaje odvojena od cjenovnih nivoa.": {
    "en": "Programming, setup and batch inspection costs are allocated to each quantity. PDF and Excel show alternative quantities, not cumulative orders. The base “Required Qty” remains separate from the pricing tiers.",
    "de": "Programmier-, Rüst- und Prüfkosten für die Serie werden auf jede Menge umgelegt. PDF und Excel zeigen alternative Mengen, keine addierten Bestellungen. Die Basisangabe „Required Qty“ bleibt von den Preisstaffeln getrennt."
  },
  "Paste iz Excela": {
    "en": "Paste from Excel",
    "de": "Aus Excel einfügen"
  },
  "Podržani formati uključuju Br., Šifra, Naziv, Količina ili kupčev SAP No. / Text / Required Qty / ... / Price Scale. Klikni bilo gdje u ovom polju i pritisni Ctrl+V.": {
    "en": "Supported formats include No., Code, Name, Quantity or customer SAP No. / Text / Required Qty / ... / Price Scale. Click anywhere in this field and press Ctrl+V.",
    "de": "Unterstützte Formate sind Nr., Kennung, Bezeichnung, Menge oder Kunden-SAP-Nr. / Text / Required Qty / ... / Price Scale. Klicken Sie in dieses Feld und drücken Sie Strg+V."
  },
  "Pozicije": {
    "en": "Positions",
    "de": "Positionen"
  },
  "+ Dodaj poziciju": {
    "en": "+ Add position",
    "de": "+ Position hinzufügen"
  },
  "Količina": {
    "en": "Quantity",
    "de": "Menge"
  },
  "Status u bazi": {
    "en": "Database status",
    "de": "Datenbankstatus"
  },
  "Status kalkulacije": {
    "en": "Calculation status",
    "de": "Kalkulationsstatus"
  },
  "Potrebna kalkulacija": {
    "en": "Calculation needed",
    "de": "Kalkulation erforderlich"
  },
  "Kalkulacija urađena": {
    "en": "Calculation completed",
    "de": "Kalkulation abgeschlossen"
  },
  "Koristi pozitivne cijele brojeve.": {
    "en": "Use positive whole numbers.",
    "de": "Verwenden Sie positive ganze Zahlen."
  },
  "BRZI PRENOS PODATAKA": {
    "en": "QUICK DATA TRANSFER",
    "de": "SCHNELLER DATENTRANSFER"
  },
  "Kopiraj podatke sa pozicije": {
    "en": "Copy data from position",
    "de": "Daten von Position kopieren"
  },
  "Odaberi poziciju iz ove ponude čije tehničke podatke želiš prenijeti.": {
    "en": "Select a position in this quote whose technical data you want to copy.",
    "de": "Wählen Sie eine Position aus diesem Angebot, deren technische Daten übernommen werden sollen."
  },
  "Kopiraj →": {
    "en": "Copy →",
    "de": "Kopieren →"
  },
  "U ponudi nema drugih pozicija iz kojih se mogu kopirati podaci.": {
    "en": "There are no other positions in this quote to copy data from.",
    "de": "Es gibt keine weiteren Positionen in diesem Angebot, aus denen Daten kopiert werden können."
  },
  "Šifra, naziv, količina, marža, transport i prodajna cijena ostaju nepromijenjeni.": {
    "en": "Code, name, quantity, margin, transport and sales price remain unchanged.",
    "de": "Kennung, Bezeichnung, Menge, Aufschlag, Transport und Verkaufspreis bleiben unverändert."
  },
  "Pozicija": {
    "en": "Position",
    "de": "Position"
  },
  "⧉ Kopiraj podatke s druge pozicije": {
    "en": "⧉ Copy data from another position",
    "de": "⧉ Daten von anderer Position kopieren"
  },
  "Osnovni podaci": {
    "en": "Basic data",
    "de": "Grunddaten"
  },
  "Posljednja cijena iz ranije ponude": {
    "en": "Last price from a previous quote",
    "de": "Letzter Preis aus einem früheren Angebot"
  },
  "Provjeravam ranije ponude...": {
    "en": "Checking previous quotes...",
    "de": "Frühere Angebote werden geprüft..."
  },
  "Historiju cijena trenutno nije moguće učitati.": {
    "en": "Price history cannot be loaded at the moment.",
    "de": "Derzeit kann die Preishistorie nicht geladen werden."
  },
  "Ponuda": {
    "en": "Quote",
    "de": "Angebot"
  },
  "Kupac:": {
    "en": "Customer:",
    "de": "Kunde:"
  },
  "Količina:": {
    "en": "Quantity:",
    "de": "Menge:"
  },
  "Informativni podatak. Cijena se ne preuzima automatski u novu kalkulaciju.": {
    "en": "For information only. The price is not automatically transferred to the new calculation.",
    "de": "Nur zur Information. Der Preis wird nicht automatisch in die neue Kalkulation übernommen."
  },
  "Poređenje s trenutnom kalkulacijom": {
    "en": "Comparison with current calculation",
    "de": "Vergleich mit aktueller Kalkulation"
  },
  "Trenutna cijena:": {
    "en": "Current price:",
    "de": "Aktueller Preis:"
  },
  "u odnosu na posljednju ponudu.": {
    "en": "compared with the last quote.",
    "de": "im Vergleich zum letzten Angebot."
  },
  "Prikaži historiju cijena (": {
    "en": "Show price history (",
    "de": "Preishistorie anzeigen ("
  },
  "Cijena / kom": {
    "en": "Price / pc",
    "de": "Preis / Stk."
  },
  "Nema ranije sačuvane cijene za ovu šifru.": {
    "en": "No previous saved price exists for this code.",
    "de": "Für diese Kennung ist kein früherer Preis gespeichert."
  },
  "Oblik": {
    "en": "Shape",
    "de": "Form"
  },
  "Odaberi oblik sirovine": {
    "en": "Select raw material shape",
    "de": "Rohmaterialform auswählen"
  },
  "Ostali oblici i profili": {
    "en": "Other shapes and profiles",
    "de": "Andere Formen und Profile"
  },
  "Dimenzije": {
    "en": "Dimensions",
    "de": "Abmessungen"
  },
  "Dimenzije možeš unijeti i kao formulu, npr. 100+50, (200/2)+25 ili 12,5*4. Pritisni Enter za izračun. Decimalni zarez je podržan.": {
    "en": "You can also enter dimensions as formulas, e.g. 100+50, (200/2)+25 or 12.5*4. Press Enter to calculate. Decimal commas are supported.",
    "de": "Abmessungen können auch als Formeln eingegeben werden, z. B. 100+50, (200/2)+25 oder 12,5*4. Drücken Sie Enter zum Berechnen. Dezimalkommas werden unterstützt."
  },
  "Koristi ovu opciju za presjeke koji nisu navedeni u meniju. Unesi površinu presjeka iz crteža ili tehničkog kataloga; težina se računa kao površina × dužina × gustina materijala.": {
    "en": "Use this option for cross-sections not listed in the menu. Enter the cross-sectional area from the drawing or technical catalogue; weight is calculated as area × length × material density.",
    "de": "Verwenden Sie diese Option für Querschnitte, die nicht im Menü aufgeführt sind. Geben Sie die Querschnittsfläche aus der Zeichnung oder dem technischen Katalog ein; das Gewicht wird als Fläche × Länge × Materialdichte berechnet."
  },
  "Težina sirovog komada [kg]": {
    "en": "Raw piece weight [kg]",
    "de": "Rohteilgewicht [kg]"
  },
  "Unesi težinu ako ne želiš unositi dimenzije. Ako je unesena, ova težina ima prednost u obračunu sirovog materijala; u suprotnom se računa iz dimenzija.": {
    "en": "Enter the weight if you do not want to enter dimensions. If provided, this weight takes precedence in the raw material calculation; otherwise, it is calculated from the dimensions.",
    "de": "Geben Sie das Gewicht ein, wenn Sie keine Abmessungen eingeben möchten. Falls angegeben, hat dieses Gewicht bei der Rohmaterialberechnung Vorrang; andernfalls wird es aus den Abmessungen berechnet."
  },
  "Trošak materijala i težina bit će 0 dok ne uneseš ispravne dimenzije ili težinu sirovog komada.": {
    "en": "Material cost and weight will remain 0 until valid dimensions or raw piece weight are entered.",
    "de": "Materialkosten und Gewicht bleiben 0, bis gültige Abmessungen oder ein Rohteilgewicht eingegeben werden."
  },
  "Obračun koristi idealizirani presjek i ne uključuje radijuse zaobljenja, kosine ni odstupanja standardnih profila. Za preciznu nabavnu kalkulaciju provjeri masu po metru iz kataloga dobavljača.": {
    "en": "The calculation uses an idealized cross-section and does not include fillet radii, chamfers or deviations in standard profiles. For accurate purchasing calculations, check the mass per metre in the supplier catalogue.",
    "de": "Die Berechnung verwendet einen idealisierten Querschnitt und berücksichtigt keine Verrundungsradien, Fasen oder Abweichungen bei Standardprofilen. Für eine genaue Einkaufskalkulation prüfen Sie die Masse pro Meter im Lieferantenkatalog."
  },
  "Materijal": {
    "en": "Material",
    "de": "Material"
  },
  "Učitavanje baze materijala...": {
    "en": "Loading material database...",
    "de": "Materialdatenbank wird geladen..."
  },
  "Baza materijala nije dostupna. Privremeno se koriste postojeće početne vrijednosti; provjeri vezu i prava pristupa.": {
    "en": "The material database is unavailable. Existing default values are being used temporarily; check the connection and access permissions.",
    "de": "Die Materialdatenbank ist nicht verfügbar. Vorübergehend werden die vorhandenen Standardwerte verwendet. Bitte die Verbindung und die Zugriffsrechte prüfen."
  },
  "Baza materijala je prazna. Privremeno se koriste početne vrijednosti iz starog kalkulatora. U stranici „Materijali“ dodaj početne materijale da bi cijene dolazile iz baze.": {
    "en": "The material database is empty. Default values from the old calculator are being used temporarily. Add initial materials on the “Materials” page so prices can be loaded from the database.",
    "de": "Die Materialdatenbank ist leer. Vorübergehend werden Standardwerte aus dem alten Rechner verwendet. Fügen Sie auf der Seite „Materialien“ Ausgangsmaterialien hinzu, damit die Preise aus der Datenbank geladen werden."
  },
  "Gustina": {
    "en": "Density",
    "de": "Dichte"
  },
  "Cijena materijala": {
    "en": "Material price",
    "de": "Materialpreis"
  },
  "Površina presjeka": {
    "en": "Cross-sectional area",
    "de": "Querschnittsfläche"
  },
  "Ulazna težina sirovine": {
    "en": "Incoming raw material weight",
    "de": "Eingangsgewicht des Rohmaterials"
  },
  "Materijal / komad": {
    "en": "Material / piece",
    "de": "Material / Stück"
  },
  "Stvarna težina nakon obrade [kg]": {
    "en": "Actual weight after machining [kg]",
    "de": "Tatsächliches Gewicht nach der Bearbeitung [kg]"
  },
  "Mašina i vrijeme": {
    "en": "Machine and time",
    "de": "Maschine und Zeit"
  },
  "Mašina": {
    "en": "Machine",
    "de": "Maschine"
  },
  "Učitavanje baze mašina i satnica...": {
    "en": "Loading machine database and hourly rates...",
    "de": "Maschinendatenbank und Stundensätze werden geladen..."
  },
  "Baza mašina nije dostupna. Privremeno se koriste početne satnice; provjeri vezu i prava pristupa.": {
    "en": "The machine database is unavailable. Default hourly rates are being used temporarily; check the connection and access permissions.",
    "de": "Die Maschinendatenbank ist nicht verfügbar. Vorübergehend werden Standardstundensätze verwendet. Bitte die Verbindung und die Zugriffsrechte prüfen."
  },
  "Baza mašina je prazna. Privremeno se koriste stare satnice. U stranici „Mašine i satnice“ dodaj početne mašine da bi se cijene učitavale iz baze.": {
    "en": "The machine database is empty. Previous hourly rates are being used temporarily. Add initial machines on the “Machines and hourly rates” page so rates can be loaded from the database.",
    "de": "Die Maschinendatenbank ist leer. Vorübergehend werden die bisherigen Stundensätze verwendet. Fügen Sie auf der Seite „Maschinen und Stundensätze“ Maschinen hinzu, damit die Sätze aus der Datenbank geladen werden."
  },
  "Satnica programiranja": {
    "en": "Programming rate",
    "de": "Programmiersatz"
  },
  "Satnica pripreme": {
    "en": "Setup rate",
    "de": "Rüstsatz"
  },
  "Satnica obrade": {
    "en": "Machining rate",
    "de": "Bearbeitungssatz"
  },
  "Programiranje [min]": {
    "en": "Programming [min]",
    "de": "Programmierung [min]"
  },
  "Priprema [min]": {
    "en": "Setup [min]",
    "de": "Rüsten [min]"
  },
  "Izrada [min]": {
    "en": "Machining [min]",
    "de": "Fertigung [min]"
  },
  "Vrijeme možeš unijeti i kao formulu, npr. 15+20 ili (60/4)+5. Pritisni Enter za izračun. Decimalni zarez je podržan.": {
    "en": "You can also enter time as a formula, e.g. 15+20 or (60/4)+5. Press Enter to calculate. Decimal commas are supported.",
    "de": "Zeit kann auch als Formel eingegeben werden, z. B. 15+20 oder (60/4)+5. Drücken Sie Enter zum Berechnen. Dezimalkommas werden unterstützt."
  },
  "Površinska, termička i ostala obrada": {
    "en": "Surface, heat and other treatments",
    "de": "Oberflächen-, Wärme- und sonstige Bearbeitung"
  },
  "Površinska zaštita": {
    "en": "Surface treatment",
    "de": "Oberflächenschutz"
  },
  "Bez površinske zaštite": {
    "en": "No surface treatment",
    "de": "Kein Oberflächenschutz"
  },
  "Odabrana zaštita": {
    "en": "Selected treatment",
    "de": "Ausgewählter Schutz"
  },
  "Cijena zaštite / komad": {
    "en": "Treatment price / piece",
    "de": "Schutzkosten / Stück"
  },
  "Termička obrada": {
    "en": "Heat treatment",
    "de": "Wärmebehandlung"
  },
  "Bez termičke obrade": {
    "en": "No heat treatment",
    "de": "Keine Wärmebehandlung"
  },
  "Odabrana obrada": {
    "en": "Selected treatment",
    "de": "Ausgewählte Bearbeitung"
  },
  "Cijena obrade / komad": {
    "en": "Treatment price / piece",
    "de": "Bearbeitungskosten / Stück"
  },
  "Ostali zahvati": {
    "en": "Other operations",
    "de": "Sonstige Arbeitsgänge"
  },
  "Bez dodatnog zahvata": {
    "en": "No additional operation",
    "de": "Kein zusätzlicher Arbeitsgang"
  },
  "Cijena zahvata / komad": {
    "en": "Operation price / piece",
    "de": "Kosten des Arbeitsgangs / Stück"
  },
  "Učitavanje zaštita, termičkih obrada i ostalih zahvata...": {
    "en": "Loading surface treatments, heat treatments and other operations...",
    "de": "Oberflächenbehandlungen, Wärmebehandlungen und sonstige Arbeitsgänge werden geladen..."
  },
  "Marža i prodajna cijena": {
    "en": "Margin and sales price",
    "de": "Marge und Verkaufspreis"
  },
  "Marža se primjenjuje samo na poziciju": {
    "en": "Margin applies to this position only",
    "de": "Die Marge gilt nur für diese Position"
  },
  "Marža [%]": {
    "en": "Margin [%]",
    "de": "Marge [%]"
  },
  "Popust [%]": {
    "en": "Discount [%]",
    "de": "Rabatt [%]"
  },
  "Marža prije popusta / komad": {
    "en": "Margin before discount / piece",
    "de": "Marge vor Rabatt / Stück"
  },
  "Popust / komad": {
    "en": "Discount / piece",
    "de": "Rabatt / Stück"
  },
  "Brzi izbor:": {
    "en": "Quick select:",
    "de": "Schnellauswahl:"
  },
  "Trošak kontrole za seriju": {
    "en": "Batch inspection cost",
    "de": "Prüfkosten für die Serie"
  },
  "Trošak / komad": {
    "en": "Cost / piece",
    "de": "Kosten / Stück"
  },
  "Marža / komad": {
    "en": "Margin / piece",
    "de": "Marge / Stück"
  },
  "Prodajna cijena / komad": {
    "en": "Sales price / piece",
    "de": "Verkaufspreis / Stück"
  },
  "Ukupna prodajna vrijednost": {
    "en": "Total sales value",
    "de": "Gesamtverkaufswert"
  },
  "Ostali troškovi": {
    "en": "Other costs",
    "de": "Sonstige Kosten"
  },
  "Iznosi se unose po komadu.": {
    "en": "Amounts are entered per piece.",
    "de": "Beträge werden pro Stück eingegeben."
  },
  "Ostali trošak 1 — opis": {
    "en": "Other cost 1 — description",
    "de": "Sonstige Kosten 1 — Beschreibung"
  },
  "Ostali trošak 1 — iznos / komad (€)": {
    "en": "Other cost 1 — amount / piece (€)",
    "de": "Sonstige Kosten 1 — Betrag / Stück (€)"
  },
  "Ostali trošak 2 — opis": {
    "en": "Other cost 2 — description",
    "de": "Sonstige Kosten 2 — Beschreibung"
  },
  "Ostali trošak 2 — iznos / komad (€)": {
    "en": "Other cost 2 — amount / piece (€)",
    "de": "Sonstige Kosten 2 — Betrag / Stück (€)"
  },
  "Broj Ensata po komadu": {
    "en": "Number of Ensat inserts per piece",
    "de": "Anzahl Ensat-Einsätze pro Stück"
  },
  "Cijena Ensata": {
    "en": "Ensat price",
    "de": "Ensat-Preis"
  },
  "Trošak Ensata / komad": {
    "en": "Ensat cost / piece",
    "de": "Ensat-Kosten / Stück"
  },
  "Ukupno ostali troškovi / komad": {
    "en": "Total other costs / piece",
    "de": "Sonstige Kosten gesamt / Stück"
  },
  "Transport – ova pozicija": {
    "en": "Transport – this position",
    "de": "Transport – diese Position"
  },
  "Postavke transporta važe samo za poziciju": {
    "en": "Transport settings apply only to position",
    "de": "Transporteinstellungen gelten nur für Position"
  },
  "Obračun transporta": {
    "en": "Transport calculation",
    "de": "Transportberechnung"
  },
  "Sa transportom": {
    "en": "Including transport",
    "de": "Mit Transport"
  },
  "Bez transporta": {
    "en": "Without transport",
    "de": "Ohne Transport"
  },
  "Cijena transporta (€/kg)": {
    "en": "Transport price (€/kg)",
    "de": "Transportkosten (€/kg)"
  },
  "Vrati cijenu iz općih postavki": {
    "en": "Restore price from general settings",
    "de": "Preis aus allgemeinen Einstellungen übernehmen"
  },
  "Transport / komad": {
    "en": "Transport / piece",
    "de": "Transport / Stück"
  },
  "Transport nije uključen u trošak ni prodajnu cijenu ove pozicije.": {
    "en": "Transport is not included in the cost or sales price of this position.",
    "de": "Transport ist weder in den Kosten noch im Verkaufspreis dieser Position enthalten."
  },
  "Programiranje – ukupno": {
    "en": "Programming – total",
    "de": "Programmierung – gesamt"
  },
  "Priprema – ukupno": {
    "en": "Setup – total",
    "de": "Rüsten – gesamt"
  },
  "Kontrola / komad": {
    "en": "Inspection / piece",
    "de": "Prüfung / Stück"
  },
  "Izrada": {
    "en": "Machining",
    "de": "Fertigung"
  },
  "Površinska zaštita / komad": {
    "en": "Surface treatment / piece",
    "de": "Oberflächenschutz / Stück"
  },
  "Termička obrada / komad": {
    "en": "Heat treatment / piece",
    "de": "Wärmebehandlung / Stück"
  },
  "Ostali zahvat / komad": {
    "en": "Other operation / piece",
    "de": "Sonstiger Arbeitsgang / Stück"
  },
  "Ensati / komad": {
    "en": "Ensat inserts / piece",
    "de": "Ensat-Einsätze / Stück"
  },
  "Ostali troškovi / komad": {
    "en": "Other costs / piece",
    "de": "Sonstige Kosten / Stück"
  },
  "Marža": {
    "en": "Margin",
    "de": "Marge"
  },
  "UKUPNA PRODAJNA VRIJEDNOST": {
    "en": "TOTAL SALES VALUE",
    "de": "GESAMTVERKAUFSWERT"
  },
  "PREGLED CIJENA": {
    "en": "PRICE OVERVIEW",
    "de": "PREISÜBERSICHT"
  },
  "Staffelpreise — pozicija": {
    "en": "Tiered pricing — position",
    "de": "Staffelpreise — Position"
  },
  "Ove količinske cijene će biti sačuvane uz ponudu i uključene u PDF i Excel.": {
    "en": "These tiered prices will be saved with the quote and included in PDF and Excel exports.",
    "de": "Diese Staffelpreise werden mit dem Angebot gespeichert und in PDF- und Excel-Exporten ausgegeben."
  },
  "količinskih nivoa": {
    "en": "quantity tiers",
    "de": "Mengenstaffeln"
  },
  "Trošak / kom. (interno)": {
    "en": "Cost / pc (internal)",
    "de": "Kosten / Stk. (intern)"
  },
  "Prodajna cijena / kom.": {
    "en": "Sales price / pc",
    "de": "Verkaufspreis / Stk."
  },
  "Ukupno za ovu količinu": {
    "en": "Total for this quantity",
    "de": "Gesamt für diese Menge"
  },
  "Kontrola profitabilnosti": {
    "en": "Profitability check",
    "de": "Rentabilitätskontrolle"
  },
  "Pregled rezultata prema troškovima i prodajnim cijenama iz trenutne kalkulacije.": {
    "en": "Overview of results based on costs and sales prices from the current calculation.",
    "de": "Ergebnisübersicht auf Basis der Kosten und Verkaufspreise der aktuellen Kalkulation."
  },
  "Informativni pregled": {
    "en": "Informational overview",
    "de": "Informative Übersicht"
  },
  "Zarada / komad – odabrana pozicija": {
    "en": "Profit / piece – selected position",
    "de": "Gewinn / Stück – ausgewählte Position"
  },
  "Prodajna cijena umanjena za evidentirani trošak.": {
    "en": "Sales price minus recorded cost.",
    "de": "Verkaufspreis abzüglich der erfassten Kosten."
  },
  "Zarada za seriju – odabrana pozicija": {
    "en": "Profit for batch – selected position",
    "de": "Gewinn für Serie – ausgewählte Position"
  },
  "Ukupni trošak ponude": {
    "en": "Total quote cost",
    "de": "Gesamtkosten des Angebots"
  },
  "Zbir evidentiranih troškova svih pozicija.": {
    "en": "Sum of recorded costs for all positions.",
    "de": "Summe der erfassten Kosten aller Positionen."
  },
  "Zbir prodajnih vrijednosti svih pozicija.": {
    "en": "Sum of sales values for all positions.",
    "de": "Summe der Verkaufswerte aller Positionen."
  },
  "Očekivana zarada cijele ponude": {
    "en": "Expected profit for the entire quote",
    "de": "Erwarteter Gewinn des gesamten Angebots"
  },
  "Prodajna vrijednost minus evidentirani troškovi.": {
    "en": "Sales value minus recorded costs.",
    "de": "Verkaufswert abzüglich der erfassten Kosten."
  },
  "Zarada kao dio prodajne vrijednosti": {
    "en": "Profit as a share of sales value",
    "de": "Gewinnanteil am Verkaufswert"
  },
  "Ovo nije isto što i uvećanje troška odabrano kroz maržu.": {
    "en": "This is not the same as the cost markup selected through margin.",
    "de": "Dies ist nicht dasselbe wie der über die Marge gewählte Kostenaufschlag."
  },
  "Ovaj rezultat obuhvata samo troškove unesene i izračunate u aplikaciji. Ne uključuje druge režijske troškove ili poreze koji nisu uneseni u kalkulaciju.": {
    "en": "This result includes only costs entered and calculated in the application. It does not include other overheads or taxes that were not entered into the calculation.",
    "de": "Dieses Ergebnis umfasst nur die in der Anwendung eingegebenen und berechneten Kosten. Andere Gemeinkosten oder Steuern, die nicht in die Kalkulation aufgenommen wurden, sind nicht enthalten."
  },
  "Simulacija promjene prodajne cijene": {
    "en": "Sales price change simulation",
    "de": "Simulation einer Verkaufspreisänderung"
  },
  "Promijeni probnu cijenu za trenutno odabranu poziciju i vidi uticaj na zaradu. Simulacija ne mijenja niti snima cijenu ponude.": {
    "en": "Change the test price for the currently selected position and see the impact on profit. The simulation does not change or save the quote price.",
    "de": "Ändern Sie den Testpreis für die aktuell ausgewählte Position und sehen Sie die Auswirkung auf den Gewinn. Die Simulation ändert oder speichert den Angebotspreis nicht."
  },
  "Vrati izračunatu cijenu": {
    "en": "Restore calculated price",
    "de": "Berechneten Preis wiederherstellen"
  },
  "Probna prodajna cijena / kom (€)": {
    "en": "Test sales price / pc (€)",
    "de": "Test-Verkaufspreis / Stk. (€)"
  },
  "Rezultat / komad": {
    "en": "Result / piece",
    "de": "Ergebnis / Stück"
  },
  "Rezultat serije": {
    "en": "Batch result",
    "de": "Serienergebnis"
  },
  "Promjena zarade na seriji": {
    "en": "Change in batch profit",
    "de": "Änderung des Seriengewinns"
  },
  "Rezultat cijele ponude s probnom cijenom": {
    "en": "Result for the entire quote with test price",
    "de": "Ergebnis des gesamten Angebots mit Testpreis"
  },
  "Unesi važeću cijenu od 0 € ili više da prikažeš simulaciju.": {
    "en": "Enter a valid price of €0 or more to display the simulation.",
    "de": "Geben Sie einen gültigen Preis ab 0 € ein, um die Simulation anzuzeigen."
  },
  "Učitavanje PDF dizajnera...": {
    "en": "Loading PDF designer...",
    "de": "PDF-Designer wird geladen..."
  },
  "Uredi izgled ponude i pregledaj promjene prije čuvanja.": {
    "en": "Edit the quote layout and preview changes before saving.",
    "de": "Bearbeiten Sie das Angebotslayout und prüfen Sie die Änderungen vor dem Speichern."
  },
  "Moji šabloni": {
    "en": "My templates",
    "de": "Meine Vorlagen"
  },
  "Odaberi šablon": {
    "en": "Choose a template",
    "de": "Vorlage auswählen"
  },
  "Broj pozicije": {
    "en": "Position number",
    "de": "Positionsnummer"
  },
  "Količina staffel": {
    "en": "Price scale quantity",
    "de": "Staffelmenge"
  },
  "Cijena po komadu": {
    "en": "Unit price",
    "de": "Stückpreis"
  },
  "Novi šablon": {
    "en": "New template",
    "de": "Neue Vorlage"
  },
  "Sačuvaj kao novi": {
    "en": "Save as new",
    "de": "Als neue Vorlage speichern"
  },
  "Postavi kao podrazumijevani": {
    "en": "Set as default",
    "de": "Als Standard festlegen"
  },
  "Podrazumijevani": {
    "en": "Default",
    "de": "Standard"
  },
  "Podrazumijevani šablon je promijenjen.": {
    "en": "The default template has been changed.",
    "de": "Die Standardvorlage wurde geändert."
  },
  "Šablon je sačuvan kao novi.": {
    "en": "The template was saved as a new template.",
    "de": "Die Vorlage wurde als neue Vorlage gespeichert."
  },
  "Šablon je uspješno sačuvan.": {
    "en": "The template was saved successfully.",
    "de": "Die Vorlage wurde erfolgreich gespeichert."
  },
  "Unesi naziv šablona.": {
    "en": "Enter a template name.",
    "de": "Geben Sie einen Vorlagennamen ein."
  },
  "Poravnanje naslova": {
    "en": "Title alignment",
    "de": "Titelausrichtung"
  },
  "Lijevo": {
    "en": "Left",
    "de": "Links"
  },
  "Centar": {
    "en": "Center",
    "de": "Zentriert"
  },
  "Desno": {
    "en": "Right",
    "de": "Rechts"
  },
  "Širina kolona (%)": {
    "en": "Column widths (%)",
    "de": "Spaltenbreiten (%)"
  },
  "Širine se proporcionalno prilagode ukupnoj širini tabele.": {
    "en": "Widths are scaled proportionally to the total table width.",
    "de": "Die Breiten werden proportional an die gesamte Tabellenbreite angepasst."
  },
  "Razmak ćelija tabele (px)": {
    "en": "Table cell padding (px)",
    "de": "Zellenabstand der Tabelle (px)"
  },
  "Napomena za poziciju": {
    "en": "Position note",
    "de": "Positionshinweis"
  },
  "Vrati originalni dizajn": {
    "en": "Restore original design",
    "de": "Originaldesign wiederherstellen"
  },
  "Postavke stranice": {
    "en": "Page settings",
    "de": "Seiteneinstellungen"
  },
  "Naziv šablona": {
    "en": "Template name",
    "de": "Vorlagenname"
  },
  "Orijentacija": {
    "en": "Orientation",
    "de": "Ausrichtung"
  },
  "A4 vodoravno": {
    "en": "A4 landscape",
    "de": "A4 quer"
  },
  "A4 uspravno": {
    "en": "A4 portrait",
    "de": "A4 hoch"
  },
  "Margina (mm)": {
    "en": "Margin (mm)",
    "de": "Rand (mm)"
  },
  "Font": {
    "en": "Font",
    "de": "Schriftart"
  },
  "Veličina fonta (pt)": {
    "en": "Font size (pt)",
    "de": "Schriftgröße (pt)"
  },
  "Boje": {
    "en": "Colors",
    "de": "Farben"
  },
  "Glavna boja": {
    "en": "Primary color",
    "de": "Hauptfarbe"
  },
  "Boja teksta": {
    "en": "Text color",
    "de": "Textfarbe"
  },
  "Zaglavlje tabele": {
    "en": "Table header",
    "de": "Tabellenkopf"
  },
  "Linije tabele": {
    "en": "Table borders",
    "de": "Tabellenlinien"
  },
  "Kolone i elementi": {
    "en": "Columns and elements",
    "de": "Spalten und Elemente"
  },
  "Tekst podnožja": {
    "en": "Footer text",
    "de": "Fußzeilentext"
  },
  "Odabrani element:": {
    "en": "Selected element:",
    "de": "Ausgewähltes Element:"
  },
  "Element možeš pomjerati mišem na pregledu. Za precizno podešavanje koristi X/Y.": {
    "en": "You can move the element with the mouse in the preview. Use X/Y for precise positioning.",
    "de": "Sie können das Element mit der Maus in der Vorschau verschieben. Für die genaue Positionierung verwenden Sie X/Y."
  },
  "Pregled A4 dokumenta": {
    "en": "A4 document preview",
    "de": "A4-Dokumentvorschau"
  },
  "Povuci elemente mišem da promijeniš raspored": {
    "en": "Drag elements with the mouse to change the layout",
    "de": "Elemente mit der Maus ziehen, um das Layout zu ändern"
  },
  "PONUDA": {
    "en": "QUOTE",
    "de": "ANGEBOT"
  },
  "KUPAC": {
    "en": "CUSTOMER",
    "de": "KUNDE"
  },
  "Primjer kupca GmbH": {
    "en": "Example Customer GmbH",
    "de": "Beispielkunde GmbH"
  },
  "Adresa kupca · Datum ponude · Broj upita": {
    "en": "Customer address · Quote date · Inquiry number",
    "de": "Kundenadresse · Angebotsdatum · Anfragenummer"
  },
  "Staffel": {
    "en": "Tier",
    "de": "Staffel"
  },
  "Cijena": {
    "en": "Price",
    "de": "Preis"
  },
  "Ukupno": {
    "en": "Total",
    "de": "Gesamt"
  },
  "Primjer CNC pozicije": {
    "en": "Example CNC position",
    "de": "Beispiel-CNC-Position"
  },
  "Druga pozicija": {
    "en": "Second position",
    "de": "Zweite Position"
  },
  "UKUPNA VRIJEDNOST": {
    "en": "TOTAL VALUE",
    "de": "GESAMTWERT"
  },
  "Pregled ranijih ponuda za istu poziciju, sa sačuvanim troškovima i prodajnim cijenama.": {
    "en": "Review previous quotes for the same position, including saved costs and sales prices.",
    "de": "Übersicht früherer Angebote für dieselbe Position mit gespeicherten Kosten und Verkaufspreisen."
  },
  "← Pretraži poziciju": {
    "en": "← Search position",
    "de": "← Position suchen"
  },
  "Šifra pozicije": {
    "en": "Position code",
    "de": "Positionskennung"
  },
  "Prikaži historiju": {
    "en": "Show history",
    "de": "Historie anzeigen"
  },
  "Historija se čita iz spremljenih ponuda. Stare cijene se ne preračunavaju prema današnjim cijenama materijala ili satnicama.": {
    "en": "History is read from saved quotes. Old prices are not recalculated using current material prices or hourly rates.",
    "de": "Die Historie wird aus gespeicherten Angeboten gelesen. Alte Preise werden nicht anhand aktueller Materialpreise oder Stundensätze neu berechnet."
  },
  "Učitavanje historije ponuda…": {
    "en": "Loading quote history…",
    "de": "Angebotshistorie wird geladen…"
  },
  "Unesi šifru pozicije da prikažemo ranije kalkulacije, cijene i kupce kojima je pozicija nuđena.": {
    "en": "Enter a position code to display previous calculations, prices and customers who received an offer for the position.",
    "de": "Geben Sie eine Positionskennung ein, um frühere Kalkulationen, Preise und Kunden anzuzeigen, denen diese Position angeboten wurde."
  },
  "Nije pronađena nijedna spremljena ponuda za šifru": {
    "en": "No saved quote was found for code",
    "de": "Für diese Kennung wurde kein gespeichertes Angebot gefunden"
  },
  "Provjeri šifru ili da li je pozicija ranije bila sačuvana u ponudi.": {
    "en": "Check the code or whether the position was previously saved in a quote.",
    "de": "Prüfen Sie die Kennung oder ob die Position zuvor in einem Angebot gespeichert wurde."
  },
  "Rezultati za": {
    "en": "Results for",
    "de": "Ergebnisse für"
  },
  "Pronađeno kalkulacija:": {
    "en": "Calculations found:",
    "de": "Gefundene Kalkulationen:"
  },
  "Svi kupci": {
    "en": "All customers",
    "de": "Alle Kunden"
  },
  "Poređenje posljednje dvije kalkulacije": {
    "en": "Compare the last two calculations",
    "de": "Vergleich der letzten zwei Kalkulationen"
  },
  "Poređenje sačuvanih vrijednosti": {
    "en": "Comparison of saved values",
    "de": "Vergleich gespeicherter Werte"
  },
  "Prethodno:": {
    "en": "Previous:",
    "de": "Vorher:"
  },
  "Trošak materijala / kom.": {
    "en": "Material cost / pc",
    "de": "Materialkosten / Stk."
  },
  "Ako nisu izabrani pojedinačni kupci, poređenje može obuhvatiti dvije ponude za različite kupce. Izaberite kupca u filteru za pregled historije samo tog kupca.": {
    "en": "If individual customers are not selected, the comparison may include two quotes for different customers. Select a customer in the filter to view only that customer's history.",
    "de": "Wenn keine einzelnen Kunden ausgewählt sind, kann der Vergleich zwei Angebote für unterschiedliche Kunden umfassen. Wählen Sie im Filter einen Kunden aus, um nur dessen Historie anzuzeigen."
  },
  "Ranije kalkulacije": {
    "en": "Previous calculations",
    "de": "Frühere Kalkulationen"
  },
  "Najnovija ponuda je na vrhu. Detalji i sačuvane Staffelpreise dostupni su po svakom redu.": {
    "en": "The latest quote is at the top. Details and saved tiered prices are available for each row.",
    "de": "Das neueste Angebot steht oben. Details und gespeicherte Staffelpreise sind für jede Zeile verfügbar."
  },
  "＋ Nova kalkulacija": {
    "en": "＋ New calculation",
    "de": "＋ Neue Kalkulation"
  },
  "Najnovija": {
    "en": "Latest",
    "de": "Neueste"
  },
  "Tehnički podaci sačuvani uz ponudu": {
    "en": "Technical data saved with the quote",
    "de": "Mit dem Angebot gespeicherte technische Daten"
  },
  "Troškovi sačuvani uz ponudu (po komadu, gdje je primjenjivo)": {
    "en": "Costs saved with the quote (per piece, where applicable)",
    "de": "Mit dem Angebot gespeicherte Kosten (gegebenenfalls pro Stück)"
  },
  "Historijski ulazni podaci kalkulacije": {
    "en": "Historical calculation input data",
    "de": "Historische Kalkulationseingabedaten"
  },
  "Ukupan trošak": {
    "en": "Total cost",
    "de": "Gesamtkosten"
  },
  "Ovo su vrijednosti sačuvane u originalnoj ponudi. Ako su neka polja prazna, starija ponuda ih možda nije sadržavala.": {
    "en": "These values were saved in the original quote. If some fields are blank, the older quote may not have included them.",
    "de": "Dies sind die im Originalangebot gespeicherten Werte. Wenn einige Felder leer sind, enthielt das ältere Angebot diese möglicherweise nicht."
  },
  "BAZA PODATAKA / CNC": {
    "en": "DATABASE / CNC",
    "de": "DATENBANK / CNC"
  },
  "Pronađite tehničke podatke i historiju kalkulacija prema šifri artikla.": {
    "en": "Find technical data and calculation history by item code.",
    "de": "Technische Daten und Kalkulationshistorie anhand der Artikelnummer finden."
  },
  "Pretraga": {
    "en": "Search",
    "de": "Suche"
  },
  "pozicija": {
    "en": "position",
    "de": "Position"
  },
  "Koju poziciju tražite?": {
    "en": "Which position are you looking for?",
    "de": "Welche Position suchen Sie?"
  },
  "Pretraga obuhvata spremljene pozicije i sve ranije ponude.": {
    "en": "Search includes saved positions and all previous quotes.",
    "de": "Die Suche umfasst gespeicherte Positionen und alle früheren Angebote."
  },
  "Pretražujem...": {
    "en": "Searching...",
    "de": "Suche läuft..."
  },
  "PRONAĐENA POZICIJA": {
    "en": "POSITION FOUND",
    "de": "POSITION GEFUNDEN"
  },
  "Šifra:": {
    "en": "Code:",
    "de": "Kennung:"
  },
  "Tip komada": {
    "en": "Part type",
    "de": "Werkstücktyp"
  },
  "Tehnički podaci": {
    "en": "Technical data",
    "de": "Technische Daten"
  },
  "Geometrija i dimenzije komada": {
    "en": "Part geometry and dimensions",
    "de": "Geometrie und Abmessungen des Werkstücks"
  },
  "Naziv pozicije": {
    "en": "Position name",
    "de": "Positionsbezeichnung"
  },
  "Oblik komada": {
    "en": "Part shape",
    "de": "Werkstückform"
  },
  "Pravougaoni": {
    "en": "Rectangular",
    "de": "Rechteckig"
  },
  "Valjak": {
    "en": "Cylinder",
    "de": "Zylinder"
  },
  "Šestkant": {
    "en": "Hexagon",
    "de": "Sechskant"
  },
  "Osmokant": {
    "en": "Octagon",
    "de": "Achtkant"
  },
  "L-profil": {
    "en": "L-profile",
    "de": "L-Profil"
  },
  "I-profil": {
    "en": "I-profile",
    "de": "I-Profil"
  },
  "H-profil": {
    "en": "H-profile",
    "de": "H-Profil"
  },
  "U-profil": {
    "en": "U-profile",
    "de": "U-Profil"
  },
  "T-profil": {
    "en": "T-profile",
    "de": "T-Profil"
  },
  "Kvadratna cijev": {
    "en": "Square tube",
    "de": "Vierkantrohr"
  },
  "Pravougaona cijev": {
    "en": "Rectangular tube",
    "de": "Rechteckrohr"
  },
  "Okrugla cijev": {
    "en": "Round tube",
    "de": "Rundrohr"
  },
  "Poseban profil": {
    "en": "Custom profile",
    "de": "Sonderprofil"
  },
  "Prečnik [mm]": {
    "en": "Diameter [mm]",
    "de": "Durchmesser [mm]"
  },
  "Dužina [mm]": {
    "en": "Length [mm]",
    "de": "Länge [mm]"
  },
  "Širina [mm]": {
    "en": "Width [mm]",
    "de": "Breite [mm]"
  },
  "Visina [mm]": {
    "en": "Height [mm]",
    "de": "Höhe [mm]"
  },
  "Debljina [mm]": {
    "en": "Thickness [mm]",
    "de": "Dicke [mm]"
  },
  "Ulazna težina [kg]": {
    "en": "Input weight [kg]",
    "de": "Eingangsgewicht [kg]"
  },
  "Izlazna težina [kg]": {
    "en": "Output weight [kg]",
    "de": "Ausgangsgewicht [kg]"
  },
  "Proizvodnja": {
    "en": "Production",
    "de": "Fertigung"
  },
  "Materijal, mašina i vremena obrade": {
    "en": "Material, machine and machining times",
    "de": "Material, Maschine und Bearbeitungszeiten"
  },
  "Ukupno vrijeme po stavkama": {
    "en": "Total time by operation",
    "de": "Gesamtzeit nach Arbeitsgang"
  },
  "Dodatne obrade": {
    "en": "Additional treatments",
    "de": "Zusätzliche Bearbeitungen"
  },
  "Zaštita i dodatni proizvodni zahvati": {
    "en": "Coating and additional production operations",
    "de": "Schutz und zusätzliche Fertigungsschritte"
  },
  "PREGLED KALKULACIJA": {
    "en": "CALCULATION OVERVIEW",
    "de": "KALKULATIONSÜBERSICHT"
  },
  "Historija ponuda": {
    "en": "Quote history",
    "de": "Angebotshistorie"
  },
  "Pozicija je pronađena u": {
    "en": "Position found in",
    "de": "Position gefunden in"
  },
  "Nema ranijih ponuda": {
    "en": "No previous quotes",
    "de": "Keine früheren Angebote"
  },
  "Za ovu poziciju još nije pronađena nijedna spremljena ponuda.": {
    "en": "No saved quote has been found for this position yet.",
    "de": "Für diese Position wurde noch kein gespeichertes Angebot gefunden."
  },
  "Želite ponovo ponuditi ovu poziciju?": {
    "en": "Would you like to quote this position again?",
    "de": "Möchten Sie diese Position erneut anbieten?"
  },
  "Kreiraj novu ponudu": {
    "en": "Create a new quote",
    "de": "Neues Angebot erstellen"
  },
  "↻ Osvježi": {
    "en": "↻ Refresh",
    "de": "↻ Aktualisieren"
  },
  "FINANSIJSKI PREGLED": {
    "en": "FINANCIAL OVERVIEW",
    "de": "FINANZÜBERSICHT"
  },
  "Kontrolna tabla profitabilnosti": {
    "en": "Profitability dashboard",
    "de": "Rentabilitäts-Dashboard"
  },
  "Finansijski pokazatelji prema izabranom periodu ponuda.": {
    "en": "Financial indicators for the selected quote period.",
    "de": "Finanzkennzahlen für den ausgewählten Angebotszeitraum."
  },
  "ponuda u periodu": {
    "en": "quotes in period",
    "de": "Angebote im Zeitraum"
  },
  "Svi datumi": {
    "en": "All dates",
    "de": "Alle Daten"
  },
  "Od datuma": {
    "en": "From date",
    "de": "Ab Datum"
  },
  "Do datuma": {
    "en": "To date",
    "de": "Bis Datum"
  },
  "Aktivni period": {
    "en": "Active period",
    "de": "Aktiver Zeitraum"
  },
  "Učitavanje finansijskih pokazatelja…": {
    "en": "Loading financial indicators…",
    "de": "Finanzkennzahlen werden geladen…"
  },
  "Vrijednost ponuda u periodu": {
    "en": "Quote value for the period",
    "de": "Angebotswert im Zeitraum"
  },
  "Svi statusi unutar odabranog perioda": {
    "en": "All statuses within the selected period",
    "de": "Alle Status innerhalb des ausgewählten Zeitraums"
  },
  "Troškovi kalkulacija": {
    "en": "Calculation costs",
    "de": "Kalkulationskosten"
  },
  "ponuda s potpunim finansijskim podacima": {
    "en": "quotes with complete financial data",
    "de": "Angebote mit vollständigen Finanzdaten"
  },
  "Očekivana bruto zarada": {
    "en": "Expected gross profit",
    "de": "Erwarteter Bruttogewinn"
  },
  "Prodajna vrijednost minus kalkulisani troškovi": {
    "en": "Sales value minus calculated costs",
    "de": "Verkaufswert abzüglich kalkulierter Kosten"
  },
  "Bruto marža": {
    "en": "Gross margin",
    "de": "Bruttomarge"
  },
  "Zarada / prodajna vrijednost potpunih kalkulacija": {
    "en": "Profit / sales value of complete calculations",
    "de": "Gewinn / Verkaufswert vollständiger Kalkulationen"
  },
  "Prihvaćene ponude": {
    "en": "Accepted quotes",
    "de": "Angenommene Angebote"
  },
  "prihvaćenih ponuda": {
    "en": "accepted quotes",
    "de": "angenommene Angebote"
  },
  "Nacrt": {
    "en": "Draft",
    "de": "Entwurf"
  },
  "Poslane": {
    "en": "Sent",
    "de": "Versendet"
  },
  "Prihvaćene": {
    "en": "Accepted",
    "de": "Angenommen"
  },
  "Odbijene": {
    "en": "Rejected",
    "de": "Abgelehnt"
  },
  "Pozicije s najnižom bruto maržom": {
    "en": "Positions with the lowest gross margin",
    "de": "Positionen mit der niedrigsten Bruttomarge"
  },
  "Prikaz do pet pozicija za koje postoje i trošak i prodajna cijena.": {
    "en": "Displays up to five positions for which both cost and sales price are available.",
    "de": "Zeigt bis zu fünf Positionen an, für die sowohl Kosten als auch Verkaufspreis vorliegen."
  },
  "Još nema dovoljno potpunih kalkulacija za poređenje marži.": {
    "en": "There are not enough complete calculations to compare margins yet.",
    "de": "Es liegen noch nicht genügend vollständige Kalkulationen für einen Margenvergleich vor."
  },
  "Šifra / naziv": {
    "en": "Code / name",
    "de": "Kennung / Bezeichnung"
  },
  "Ponuda / kupac": {
    "en": "Quote / customer",
    "de": "Angebot / Kunde"
  },
  "Trošak / kom": {
    "en": "Cost / pc",
    "de": "Kosten / Stk."
  },
  "Zarada / kom": {
    "en": "Profit / pc",
    "de": "Gewinn / Stk."
  },
  "ORGANIZACIJA RADA": {
    "en": "WORK ORGANIZATION",
    "de": "ARBEITSORGANISATION"
  },
  "Vrijeme izrade ponuda": {
    "en": "Quote preparation time",
    "de": "Angebotserstellungszeit"
  },
  "Vrijeme se mjeri od otvaranja nove ponude do njenog prvog uspješnog spremanja ili izvoza ponude u PDF/Excel.": {
    "en": "Time is measured from opening a new quote until its first successful save or PDF/Excel export.",
    "de": "Die Zeit wird ab dem Öffnen eines neuen Angebots bis zum ersten erfolgreichen Speichern oder PDF-/Excel-Export gemessen."
  },
  "Učitavanje podataka o vremenu izrade…": {
    "en": "Loading preparation time data…",
    "de": "Daten zur Erstellungszeit werden geladen…"
  },
  "Prosječno vrijeme po ponudi": {
    "en": "Average time per quote",
    "de": "Durchschnittliche Zeit pro Angebot"
  },
  "Na osnovu": {
    "en": "Based on",
    "de": "Basierend auf"
  },
  "izmjerenih ponuda": {
    "en": "measured quotes",
    "de": "gemessenen Angeboten"
  },
  "Izmjerene ponude": {
    "en": "Measured quotes",
    "de": "Gemessene Angebote"
  },
  "Broj ponuda s evidentiranim vremenom izrade": {
    "en": "Number of quotes with recorded preparation time",
    "de": "Anzahl der Angebote mit erfasster Erstellungszeit"
  },
  "Ukupno utrošeno vrijeme": {
    "en": "Total time spent",
    "de": "Gesamter Zeitaufwand"
  },
  "Zbir trajanja svih izmjerenih ponuda u periodu": {
    "en": "Total duration of all measured quotes in the period",
    "de": "Gesamtdauer aller gemessenen Angebote im Zeitraum"
  },
  "Najbrže izrađena ponuda": {
    "en": "Fastest quote",
    "de": "Schnellstes Angebot"
  },
  "Najkraće evidentirano vrijeme izrade": {
    "en": "Shortest recorded preparation time",
    "de": "Kürzeste erfasste Erstellungszeit"
  },
  "Najduže izrađena ponuda": {
    "en": "Longest quote",
    "de": "Längstes Angebot"
  },
  "Najduže evidentirano vrijeme izrade": {
    "en": "Longest recorded preparation time",
    "de": "Längste erfasste Erstellungszeit"
  },
  "Prosječno vrijeme po kalkulantu": {
    "en": "Average time per estimator",
    "de": "Durchschnittliche Zeit pro Kalkulator"
  },
  "Poređenje prosječnog vremena izrade po osobi koja je napravila ponudu.": {
    "en": "Comparison of average preparation time by the person who created the quote.",
    "de": "Vergleich der durchschnittlichen Erstellungszeit nach der Person, die das Angebot erstellt hat."
  },
  "korisnika": {
    "en": "users",
    "de": "Benutzer"
  },
  "Još nema izmjerenih ponuda u odabranom periodu.": {
    "en": "There are no measured quotes in the selected period yet.",
    "de": "Im ausgewählten Zeitraum gibt es noch keine gemessenen Angebote."
  },
  "Kalkulant": {
    "en": "Estimator",
    "de": "Kalkulator"
  },
  "Broj ponuda": {
    "en": "Number of quotes",
    "de": "Anzahl der Angebote"
  },
  "Ukupno vrijeme": {
    "en": "Total time",
    "de": "Gesamtzeit"
  },
  "Prosjek po ponudi": {
    "en": "Average per quote",
    "de": "Durchschnitt pro Angebot"
  },
  "Posljednjih 10 izmjerenih ponuda": {
    "en": "Last 10 measured quotes",
    "de": "Die letzten 10 gemessenen Angebote"
  },
  "Pregled trajanja pojedinačnih ponuda u odabranom periodu.": {
    "en": "Overview of individual quote durations in the selected period.",
    "de": "Übersicht der Dauer einzelner Angebote im ausgewählten Zeitraum."
  },
  "ponuda": {
    "en": "quotes",
    "de": "Angebote"
  },
  "Nema ponuda s evidentiranim vremenom izrade.": {
    "en": "There are no quotes with recorded preparation time.",
    "de": "Es gibt keine Angebote mit erfasster Erstellungszeit."
  },
  "Broj ponude / datum": {
    "en": "Quote number / date",
    "de": "Angebotsnummer / Datum"
  },
  "Vrijeme": {
    "en": "Time",
    "de": "Zeit"
  },
  "KUPCI I PRODAJA": {
    "en": "CUSTOMERS AND SALES",
    "de": "KUNDEN UND VERTRIEB"
  },
  "Analiza poslovanja po kupcima": {
    "en": "Customer business analysis",
    "de": "Geschäftsanalyse nach Kunden"
  },
  "Uporedi vrijednost ponuda i uspješnost po kupcu. Ova analiza koristi isti period kao kontrolna tabla profitabilnosti.": {
    "en": "Compare quote value and success by customer. This analysis uses the same period as the profitability dashboard.",
    "de": "Vergleichen Sie Angebotswert und Erfolgsquote je Kunde. Diese Analyse verwendet denselben Zeitraum wie das Rentabilitäts-Dashboard."
  },
  "Učitavanje analize kupaca…": {
    "en": "Loading customer analysis…",
    "de": "Kundenanalyse wird geladen…"
  },
  "Broj kupaca": {
    "en": "Number of customers",
    "de": "Anzahl der Kunden"
  },
  "Jedinstveni kupci u odabranom periodu": {
    "en": "Unique customers in the selected period",
    "de": "Eindeutige Kunden im ausgewählten Zeitraum"
  },
  "Svi statusi u odabranom periodu": {
    "en": "All statuses in the selected period",
    "de": "Alle Status im ausgewählten Zeitraum"
  },
  "Ukupna ponuđena vrijednost": {
    "en": "Total quoted value",
    "de": "Gesamter Angebotswert"
  },
  "Vrijednost ponuda svih statusa": {
    "en": "Value of quotes in all statuses",
    "de": "Wert aller Angebote unabhängig vom Status"
  },
  "Vrijednost prihvaćenih": {
    "en": "Value of accepted quotes",
    "de": "Wert angenommener Angebote"
  },
  "Samo ponude sa statusom „Prihvaćena“": {
    "en": "Only quotes with “Accepted” status",
    "de": "Nur Angebote mit Status „Angenommen“"
  },
  "Stopa uspješnosti": {
    "en": "Success rate",
    "de": "Erfolgsquote"
  },
  "Prihvaćene / (prihvaćene + odbijene)": {
    "en": "Accepted / (accepted + rejected)",
    "de": "Angenommen / (angenommen + abgelehnt)"
  },
  "Rezultati po kupcu": {
    "en": "Results by customer",
    "de": "Ergebnisse je Kunde"
  },
  "Sortirano od najveće do najmanje ukupne ponuđene vrijednosti.": {
    "en": "Sorted from highest to lowest total quoted value.",
    "de": "Sortiert nach Gesamtangebotswert, absteigend."
  },
  "grupa": {
    "en": "group",
    "de": "Gruppe"
  },
  "Nema ponuda za izabrani period.": {
    "en": "There are no quotes for the selected period.",
    "de": "Für den ausgewählten Zeitraum liegen keine Angebote vor."
  },
  "Ukupna vrijednost": {
    "en": "Total value",
    "de": "Gesamtwert"
  },
  "Provjeri podatke kupca": {
    "en": "Check customer details",
    "de": "Kundendaten prüfen"
  },
  "Nema odluka": {
    "en": "No decisions",
    "de": "Keine Entscheidungen"
  },
  "HISTORIJA SARADNJE": {
    "en": "CUSTOMER HISTORY",
    "de": "KUNDENHISTORIE"
  },
  "Pregled svih ponuda ovog kupca, neovisno o trenutno odabranom periodu kontrolne table.": {
    "en": "Overview of all quotes for this customer, regardless of the currently selected dashboard period.",
    "de": "Übersicht aller Angebote dieses Kunden, unabhängig vom aktuell gewählten Dashboard-Zeitraum."
  },
  "Zatvori historiju ✕": {
    "en": "Close history ✕",
    "de": "Historie schließen ✕"
  },
  "Ova grupa sadrži ponude bez dodijeljenog kupca. Preporučujemo da provjeriš podatke i povežeš ponude s odgovarajućim kupcima.": {
    "en": "This group contains quotes without an assigned customer. We recommend checking the data and linking the quotes to the correct customers.",
    "de": "Diese Gruppe enthält Angebote ohne zugeordneten Kunden. Wir empfehlen, die Daten zu prüfen und die Angebote den entsprechenden Kunden zuzuordnen."
  },
  "Ukupno ponuda": {
    "en": "Total quotes",
    "de": "Angebote gesamt"
  },
  "odbijenih ponuda · najnovije prvo": {
    "en": "rejected quotes · newest first",
    "de": "abgelehnte Angebote · neueste zuerst"
  },
  "zapisa": {
    "en": "records",
    "de": "Einträge"
  },
  "Za ovog kupca nema evidentiranih ponuda.": {
    "en": "No quotes have been recorded for this customer.",
    "de": "Für diesen Kunden wurden keine Angebote erfasst."
  },
  "Autor": {
    "en": "Created by",
    "de": "Ersteller"
  },
  "Akcija": {
    "en": "Action",
    "de": "Aktion"
  },
  "Otvori ponudu": {
    "en": "Open quote",
    "de": "Angebot öffnen"
  },
  "PRODAJNE AKTIVNOSTI": {
    "en": "SALES ACTIVITIES",
    "de": "VERTRIEBSAKTIVITÄTEN"
  },
  "otvorenih aktivnosti": {
    "en": "open activities",
    "de": "offene Aktivitäten"
  },
  "Učitavanje ponuda za praćenje…": {
    "en": "Loading quotes for follow-up…",
    "de": "Angebote zur Nachverfolgung werden geladen…"
  },
  "Nema označenih ponuda. U tabeli ispod pronađi ponudu i klikni „Dodaj u praćenje“ ili „Poslano + prati“.": {
    "en": "No quotes have been marked for follow-up. Find a quote in the table below and click “Add to follow-up” or “Sent + follow”.",
    "de": "Es wurden keine Angebote zur Nachverfolgung markiert. Suchen Sie unten in der Tabelle ein Angebot und klicken Sie auf „Zur Nachverfolgung hinzufügen“ oder „Versendet + verfolgen“."
  },
  "Vrijednost": {
    "en": "Value",
    "de": "Wert"
  },
  "Datum slanja": {
    "en": "Sent date",
    "de": "Versanddatum"
  },
  "Posljednji kontakt": {
    "en": "Last contact",
    "de": "Letzter Kontakt"
  },
  "Sljedeći kontakt": {
    "en": "Next contact",
    "de": "Nächster Kontakt"
  },
  "Aktivnost": {
    "en": "Activity",
    "de": "Aktivität"
  },
  "Otvori praćenje": {
    "en": "Open follow-up",
    "de": "Nachverfolgung öffnen"
  },
  "Status:": {
    "en": "Status:",
    "de": "Status:"
  },
  "Svi statusi": {
    "en": "All statuses",
    "de": "Alle Status"
  },
  "Poslana": {
    "en": "Sent",
    "de": "Versendet"
  },
  "Sortiranje:": {
    "en": "Sort by:",
    "de": "Sortierung:"
  },
  "Najnovije prvo": {
    "en": "Newest first",
    "de": "Neueste zuerst"
  },
  "Najstarije prvo": {
    "en": "Oldest first",
    "de": "Älteste zuerst"
  },
  "Broj ponude A–Z": {
    "en": "Quote number A–Z",
    "de": "Angebotsnummer A–Z"
  },
  "Broj ponude Z–A": {
    "en": "Quote number Z–A",
    "de": "Angebotsnummer Z–A"
  },
  "Kupac A–Z": {
    "en": "Customer A–Z",
    "de": "Kunde A–Z"
  },
  "Kupac Z–A": {
    "en": "Customer Z–A",
    "de": "Kunde Z–A"
  },
  "Najveća vrijednost": {
    "en": "Highest value",
    "de": "Höchster Wert"
  },
  "Najmanja vrijednost": {
    "en": "Lowest value",
    "de": "Niedrigster Wert"
  },
  "Datum od:": {
    "en": "Date from:",
    "de": "Datum von:"
  },
  "Datum do:": {
    "en": "Date to:",
    "de": "Datum bis:"
  },
  "Pronađeno:": {
    "en": "Found:",
    "de": "Gefunden:"
  },
  "Učitavanje ponuda...": {
    "en": "Loading quotes...",
    "de": "Angebote werden geladen..."
  },
  "Nema pronađenih ponuda.": {
    "en": "No quotes found.",
    "de": "Keine Angebote gefunden."
  },
  "Kreirao": {
    "en": "Created by",
    "de": "Erstellt von"
  },
  "Prikazano": {
    "en": "Showing",
    "de": "Angezeigt"
  },
  "Prikaži:": {
    "en": "Show:",
    "de": "Anzeigen:"
  },
  "Prethodna": {
    "en": "Previous",
    "de": "Zurück"
  },
  "Sljedeća": {
    "en": "Next",
    "de": "Weiter"
  },
  "Prethodna pozicija": {
    "en": "Previous position",
    "de": "Vorherige Position"
  },
  "Sljedeća pozicija": {
    "en": "Next position",
    "de": "Nächste Position"
  },
  "Datum:": {
    "en": "Date:",
    "de": "Datum:"
  },
  "📄 Izvezi PDF": {
    "en": "📄 Export PDF",
    "de": "📄 PDF exportieren"
  },
  "📊 Izvezi Excel": {
    "en": "📊 Export Excel",
    "de": "📊 Excel exportieren"
  },
  "📄 Kopiraj ponudu": {
    "en": "📄 Copy quote",
    "de": "📄 Angebot kopieren"
  },
  "✏️ Uredi ponudu": {
    "en": "✏️ Edit quote",
    "de": "✏️ Angebot bearbeiten"
  },
  "Praćenje kupca": {
    "en": "Customer follow-up",
    "de": "Kundennachverfolgung"
  },
  "Prati rokove, evidentiraj kontakte i zabilježi konačan ishod ponude. Historija kontakata ostaje sačuvana i nakon završetka aktivnosti.": {
    "en": "Track deadlines, record contacts and log the final outcome of the quote. Contact history remains saved after the activity is completed.",
    "de": "Verfolgen Sie Fristen, erfassen Sie Kontakte und dokumentieren Sie das endgültige Ergebnis des Angebots. Die Kontakthistorie bleibt auch nach Abschluss der Aktivität gespeichert."
  },
  "Ishod:": {
    "en": "Outcome:",
    "de": "Ergebnis:"
  },
  "Status aktivnosti": {
    "en": "Activity status",
    "de": "Aktivitätsstatus"
  },
  "Čekamo odgovor": {
    "en": "Waiting for response",
    "de": "Warten auf Rückmeldung"
  },
  "Kontaktirati kupca": {
    "en": "Contact customer",
    "de": "Kunden kontaktieren"
  },
  "Završeno": {
    "en": "Completed",
    "de": "Abgeschlossen"
  },
  "Ishod ponude": {
    "en": "Quote outcome",
    "de": "Angebotsergebnis"
  },
  "Poslana / čeka odgovor": {
    "en": "Sent / awaiting response",
    "de": "Versendet / wartet auf Rückmeldung"
  },
  "Napomena o komunikaciji": {
    "en": "Communication note",
    "de": "Kommunikationsnotiz"
  },
  "Historija kontakata": {
    "en": "Contact history",
    "de": "Kontakthistorie"
  },
  "Svaki poziv, e-mail ili sastanak ostaje evidentiran uz ovu ponudu.": {
    "en": "Every call, email or meeting is recorded with this quote.",
    "de": "Jeder Anruf, jede E-Mail und jedes Treffen wird zu diesem Angebot dokumentiert."
  },
  "Datum kontakta": {
    "en": "Contact date",
    "de": "Kontaktdatum"
  },
  "Način kontakta": {
    "en": "Contact method",
    "de": "Kontaktart"
  },
  "Telefon": {
    "en": "Phone",
    "de": "Telefon"
  },
  "Sastanak": {
    "en": "Meeting",
    "de": "Besprechung"
  },
  "Drugo": {
    "en": "Other",
    "de": "Sonstiges"
  },
  "Kontakt osoba": {
    "en": "Contact person",
    "de": "Ansprechpartner"
  },
  "Rezultat kontakta": {
    "en": "Contact result",
    "de": "Kontaktergebnis"
  },
  "Nema odgovora": {
    "en": "No response",
    "de": "Keine Antwort"
  },
  "Traži izmjene": {
    "en": "Requests changes",
    "de": "Wünscht Änderungen"
  },
  "Traži dodatne informacije": {
    "en": "Requests additional information",
    "de": "Wünscht weitere Informationen"
  },
  "Pregovori": {
    "en": "Negotiations",
    "de": "Verhandlungen"
  },
  "Pozitivan odgovor": {
    "en": "Positive response",
    "de": "Positive Rückmeldung"
  },
  "Negativan odgovor": {
    "en": "Negative response",
    "de": "Negative Rückmeldung"
  },
  "Bilješka o kontaktu": {
    "en": "Contact note",
    "de": "Kontaktnotiz"
  },
  "Još nema evidentiranih kontakata za ovu ponudu.": {
    "en": "No contacts have been recorded for this quote yet.",
    "de": "Für dieses Angebot wurden noch keine Kontakte erfasst."
  },
  "Ukupni trošak": {
    "en": "Total cost",
    "de": "Gesamtkosten"
  },
  "Dodatak važi samo za ovaj PDF TG. Originalna ponuda i cijene u bazi ostaju nepromijenjene.": {
    "en": "This adjustment applies only to this TG PDF. The original quote and database prices remain unchanged.",
    "de": "Dieser Aufschlag gilt nur für dieses TG-PDF. Das Originalangebot und die Datenbankpreise bleiben unverändert."
  },
  "Upravljanje površinskim zaštitama, termičkim obradama i kupcima.": {
    "en": "Manage surface treatments, heat treatments and customers.",
    "de": "Verwaltung von Oberflächenschutz, Wärmebehandlungen und Kunden."
  },
  "Učitavanje...": {
    "en": "Loading...",
    "de": "Wird geladen..."
  },
  "Kalkulacija": {
    "en": "Calculation",
    "de": "Kalkulation"
  },
  "Upravljanje CNC kalkulacijom i bazom podataka": {
    "en": "Manage CNC calculations and the data library",
    "de": "CNC-Kalkulation und Datenbank verwalten"
  },
  "Baza podataka": {
    "en": "Data library",
    "de": "Datenbank"
  },
  "Postavke kalkulacije": {
    "en": "Calculation settings",
    "de": "Kalkulationseinstellungen"
  },
  "Sve postavke": {
    "en": "All settings",
    "de": "Alle Einstellungen"
  },
  "Podrazumijevana marža": {
    "en": "Default margin",
    "de": "Standardmarge"
  },
  "Upravljanje kupcima": {
    "en": "Customer management",
    "de": "Kundenverwaltung"
  },
  "Pretraga, adrese i statusi": {
    "en": "Search, addresses and statuses",
    "de": "Suche, Adressen und Status"
  },
  "Usluge i cijene": {
    "en": "Services and prices",
    "de": "Dienstleistungen und Preise"
  },
  "Cijene po kg ili komadu": {
    "en": "Prices per kg or piece",
    "de": "Preise pro kg oder Stück"
  },
  "Dodatne usluge": {
    "en": "Additional services",
    "de": "Zusätzliche Dienstleistungen"
  },
  "Cijene i jedinice obračuna": {
    "en": "Prices and billing units",
    "de": "Preise und Abrechnungseinheiten"
  },
  "Opće postavke koje se koriste u CNC kalkulaciji.": {
    "en": "General settings used in CNC calculations.",
    "de": "Allgemeine Einstellungen für die CNC-Kalkulation."
  },
  "Transport": {
    "en": "Transport",
    "de": "Transport"
  },
  "Podrazumijevana marža (%)": {
    "en": "Default margin (%)",
    "de": "Standardmarge (%)"
  },
  "Ova marža se automatski postavlja na svaku novu ponudu. Na ponudi je i dalje možeš promijeniti.": {
    "en": "This margin is automatically applied to every new quote. You can still change it in the quote.",
    "de": "Diese Marge wird automatisch auf jedes neue Angebot angewendet. Im Angebot kann sie weiterhin geändert werden."
  },
  "Odaberi kupca za početak": {
    "en": "Select a customer to start",
    "de": "Kunden auswählen, um zu starten"
  },
  "Mjerenje je u toku": {
    "en": "Timer is running",
    "de": "Zeitmessung läuft"
  },
  "Vrijeme sačuvano": {
    "en": "Time saved",
    "de": "Zeit gespeichert"
  },
  "Kupci koji će biti dostupni u novoj ponudi.": {
    "en": "Customers available in a new quote.",
    "de": "Kunden, die in einem neuen Angebot verfügbar sind."
  },
  "kupaca": {
    "en": "customers",
    "de": "Kunden"
  },
  "Površinske zaštite": {
    "en": "Surface treatments",
    "de": "Oberflächenschutz"
  },
  "Zaštite koje će biti dostupne u novoj ponudi.": {
    "en": "Treatments available in a new quote.",
    "de": "Schutzbehandlungen, die in einem neuen Angebot verfügbar sind."
  },
  "stavki": {
    "en": "items",
    "de": "Positionen"
  },
  "Tip cijene": {
    "en": "Price type",
    "de": "Preistyp"
  },
  "Fiksna cijena": {
    "en": "Fixed price",
    "de": "Festpreis"
  },
  "Nema unesenih površinskih zaštita.": {
    "en": "No surface treatments have been added.",
    "de": "Es wurden keine Oberflächenschutzarten hinzugefügt."
  },
  "Termičke obrade": {
    "en": "Heat treatments",
    "de": "Wärmebehandlungen"
  },
  "Termičke obrade koje će biti dostupne u novoj ponudi.": {
    "en": "Heat treatments available in a new quote.",
    "de": "Wärmebehandlungen, die in einem neuen Angebot verfügbar sind."
  },
  "Nema unesenih termičkih obrada.": {
    "en": "No heat treatments have been added.",
    "de": "Es wurden keine Wärmebehandlungen hinzugefügt."
  },
  "Ostali zahvati koji će biti dostupni u novoj ponudi.": {
    "en": "Other operations available in a new quote.",
    "de": "Sonstige Arbeitsgänge, die in einem neuen Angebot verfügbar sind."
  },
  "Nema unesenih ostalih zahvata.": {
    "en": "No other operations have been added.",
    "de": "Es wurden keine weiteren Arbeitsgänge hinzugefügt."
  },
  "Obrade i zaštite": {
    "en": "Treatments and protection",
    "de": "Bearbeitungen und Schutz"
  },
  "Upravljanje površinskim zaštitama i termičkim obradama.": {
    "en": "Manage surface treatments and heat treatments.",
    "de": "Verwaltung von Oberflächenschutz und Wärmebehandlungen."
  },
  "+ Dodaj": {
    "en": "+ Add",
    "de": "+ Hinzufügen"
  },
  "Obračun": {
    "en": "Calculation",
    "de": "Berechnung"
  },
  "ADMINISTRACIJA SISTEMA": {
    "en": "SYSTEM ADMINISTRATION",
    "de": "SYSTEMVERWALTUNG"
  },
  "Dodavanje korisničkih računa, dodjela pristupa i deaktiviranje naloga.": {
    "en": "Create user accounts, assign access and deactivate accounts.",
    "de": "Benutzerkonten anlegen, Zugriffsrechte zuweisen und Konten deaktivieren."
  },
  "＋ Novi korisnik": {
    "en": "＋ New user",
    "de": "＋ Neuer Benutzer"
  },
  "Korisnički računi": {
    "en": "User accounts",
    "de": "Benutzerkonten"
  },
  "korisnika ukupno · Administratorski računi imaju sva prava.": {
    "en": "users total · Administrator accounts have full permissions.",
    "de": "Benutzer insgesamt · Administratorkonten verfügen über alle Berechtigungen."
  },
  "Učitavanje korisnika...": {
    "en": "Loading users...",
    "de": "Benutzer werden geladen..."
  },
  "Nema korisnika koji odgovaraju pretrazi.": {
    "en": "No users match the search.",
    "de": "Keine Benutzer entsprechen der Suche."
  },
  "Uloga": {
    "en": "Role",
    "de": "Rolle"
  },
  "Dodijeljena prava": {
    "en": "Assigned permissions",
    "de": "Zugewiesene Berechtigungen"
  },
  "Zaštićen račun": {
    "en": "Protected account",
    "de": "Geschütztes Konto"
  },
  "Napomena o finansijskim podacima:": {
    "en": "Financial data note:",
    "de": "Hinweis zu Finanzdaten:"
  },
  "korisnik s pravom pregleda ponuda može vidjeti prodajne cijene, interne troškove i maržu pojedinačne ponude. Pristup stranici Analiza dodjeljuje se zasebno.": {
    "en": "A user with permission to view quotes can see sales prices, internal costs and the margin of an individual quote. Access to the Analytics page is granted separately.",
    "de": "Ein Benutzer mit Angebots-Leserecht kann Verkaufspreise, interne Kosten und die Marge einzelner Angebote sehen. Der Zugriff auf die Analyseseite wird separat vergeben."
  },
  "KORISNIČKI RAČUN": {
    "en": "USER ACCOUNT",
    "de": "BENUTZERKONTO"
  },
  "Ime i prezime": {
    "en": "Full name",
    "de": "Vor- und Nachname"
  },
  "Početna lozinka": {
    "en": "Initial password",
    "de": "Startpasswort"
  },
  "Najmanje 8 znakova. Korisnik kasnije može zatražiti novu lozinku putem e-maila.": {
    "en": "At least 8 characters. The user can request a new password by email later.",
    "de": "Mindestens 8 Zeichen. Der Benutzer kann später per E-Mail ein neues Passwort anfordern."
  },
  "Korisnički račun je aktivan": {
    "en": "User account is active",
    "de": "Benutzerkonto ist aktiv"
  },
  "Privilegije": {
    "en": "Permissions",
    "de": "Berechtigungen"
  },
  "Označi šta korisnik smije pregledati, kreirati, mijenjati ili brisati.": {
    "en": "Select what the user is allowed to view, create, edit or delete.",
    "de": "Wählen Sie aus, was der Benutzer anzeigen, erstellen, bearbeiten oder löschen darf."
  },
  "Pregled uključuje troškove i maržu ponude.": {
    "en": "Viewing includes quote costs and margin.",
    "de": "Die Ansicht umfasst Angebotskosten und Marge."
  },
  "Oznaka mašine": {
    "en": "Machine code",
    "de": "Maschinenkennung"
  },
  "Aktivna": {
    "en": "Active",
    "de": "Aktiv"
  },
  "Neaktivna": {
    "en": "Inactive",
    "de": "Inaktiv"
  },
  "Samo aktivni": {
    "en": "Active only",
    "de": "Nur aktive"
  },
  "Samo neaktivni": {
    "en": "Inactive only",
    "de": "Nur inaktive"
  },
  "Pretraži": {
    "en": "Search",
    "de": "Suchen"
  },
  "pozicija ·": {
    "en": "position ·",
    "de": "Position ·"
  },
  "od": {
    "en": "of",
    "de": "von"
  },
  "Broj pozicija": {
    "en": "Number of positions",
    "de": "Anzahl der Positionen"
  },
  "Trošak / kom.": {
    "en": "Cost / pc",
    "de": "Kosten / Stk."
  },
  "Cijena / kom.": {
    "en": "Price / pc",
    "de": "Preis / Stk."
  },
  "Napomena: ovo su očekivani rezultati prema sačuvanim ponudama, a ne potvrđena realizovana dobit. Profitabilnost se računa samo za ponude s pozitivnom prodajnom vrijednošću i evidentiranim troškovima. Vrijednost ponuda obuhvata sve statuse unutar odabranog perioda.": {
    "en": "Note: these are expected results based on saved quotes, not confirmed realized profit. Profitability is calculated only for quotes with a positive sales value and recorded costs. Quote value includes all statuses within the selected period.",
    "de": "Hinweis: Dies sind erwartete Ergebnisse auf Grundlage gespeicherter Angebote und kein bestätigter realisierter Gewinn. Die Rentabilität wird nur für Angebote mit positivem Verkaufswert und erfassten Kosten berechnet. Der Angebotswert umfasst alle Status innerhalb des ausgewählten Zeitraums."
  },
  "Starije ponude koje su spremljene prije uvođenja tajmera nemaju ovaj podatak i nisu uključene u prosjek. Uređivanje već postojeće ponude ne mijenja originalno evidentirano vrijeme.": {
    "en": "Older quotes saved before the timer was introduced do not have this data and are not included in the average. Editing an existing quote does not change the originally recorded time.",
    "de": "Ältere Angebote, die vor Einführung des Timers gespeichert wurden, enthalten diese Angabe nicht und werden nicht in den Durchschnitt einbezogen. Das Bearbeiten eines bestehenden Angebots ändert die ursprünglich erfasste Zeit nicht."
  },
  "Stopa uspješnosti računa se kao broj prihvaćenih podijeljen zbirom prihvaćenih i odbijenih ponuda. Nacrti i poslane ponude nisu uključeni jer odluka kupca još nije poznata. Ovo je analiza ponuda, ne potvrda realizovanog prometa niti naplaćenih prihoda. Grupe bez naziva kupca prikazane su zasebno kako se njihove ponude ne bi izgubile.": {
    "en": "The success rate is calculated as accepted quotes divided by the sum of accepted and rejected quotes. Draft and sent quotes are excluded because the customer's decision is not yet known. This is an analysis of quotes, not confirmation of realized sales or collected revenue. Groups without a customer name are shown separately so their quotes are not lost.",
    "de": "Die Erfolgsquote wird berechnet, indem die angenommenen Angebote durch die Summe der angenommenen und abgelehnten Angebote geteilt werden. Entwürfe und versendete Angebote werden nicht berücksichtigt, da die Entscheidung des Kunden noch nicht bekannt ist. Dies ist eine Angebotsanalyse und keine Bestätigung realisierter Umsätze oder Zahlungseingänge. Gruppen ohne Kundennamen werden separat angezeigt, damit ihre Angebote nicht verloren gehen."
  },
  "Ovdje su samo ponude koje si označio za praćenje. U tabeli ponuda izaberi „Dodaj u praćenje“; za nacrt će aplikacija prvo tražiti potvrdu da je ponuda poslana.": {
    "en": "Only quotes you have marked for follow-up are shown here. In the quotes table, select “Add to follow-up”; for a draft, the application will first ask you to confirm that the quote has been sent.",
    "de": "Hier werden nur Angebote angezeigt, die Sie zur Nachverfolgung markiert haben. Wählen Sie in der Angebotstabelle „Zur Nachverfolgung hinzufügen“. Bei einem Entwurf bittet die Anwendung zunächst um Bestätigung, dass das Angebot versendet wurde."
  },
  "Prihvaćena": {
    "en": "Accepted",
    "de": "Angenommen"
  },
  "Odbijena": {
    "en": "Rejected",
    "de": "Abgelehnt"
  },
  "👁 Otvori": {
    "en": "👁 Open",
    "de": "👁 Öffnen"
  },
  "📄 Kopiraj": {
    "en": "📄 Copy",
    "de": "📄 Kopieren"
  },
  "E-mail": {
    "en": "Email",
    "de": "E-Mail"
  },
  "· Evidentirao:": {
    "en": "· Recorded by:",
    "de": "· Erfasst von:"
  },
  "X (px)": {
    "en": "X (px)",
    "de": "X (px)"
  },
  "Y (px)": {
    "en": "Y (px)",
    "de": "Y (px)"
  },
  "TRENDY GERMANY GMBH · LOGO / PODACI FIRME": {
    "en": "TRENDY GERMANY GMBH · LOGO / COMPANY DETAILS",
    "de": "TRENDY GERMANY GMBH · LOGO / FIRMENDATEN"
  },
  ". Provjeri šifru ili da li je pozicija ranije bila sačuvana u ponudi.": {
    "en": ". Check the code or whether the position was previously saved in a quote.",
    "de": ". Prüfen Sie die Kennung oder ob die Position zuvor in einem Angebot gespeichert wurde."
  },
  "Pretraži korisnika ili aktivnost...": {
    "en": "Search users or activity...",
    "de": "Benutzer oder Aktivitäten suchen..."
  },
  "Pretraži evidenciju aktivnosti": {
    "en": "Search activity log",
    "de": "Aktivitätsprotokoll durchsuchen"
  },
  "Filtriraj po radnji": {
    "en": "Filter by action",
    "de": "Nach Aktion filtern"
  },
  "Filtriraj po modulu": {
    "en": "Filter by module",
    "de": "Nach Modul filtern"
  },
  "npr. Trendy Germany": {
    "en": "e.g. Trendy Germany",
    "de": "z. B. Trendy Germany"
  },
  "npr. Kaiserstrasse 150": {
    "en": "e.g. Kaiserstrasse 150",
    "de": "z. B. Kaiserstraße 150"
  },
  "npr. 51643": {
    "en": "e.g. 51643",
    "de": "z. B. 51643"
  },
  "npr. Gummersbach": {
    "en": "e.g. Gummersbach",
    "de": "z. B. Gummersbach"
  },
  "npr. Njemačka": {
    "en": "e.g. Germany",
    "de": "z. B. Deutschland"
  },
  "Opcionalna napomena": {
    "en": "Optional note",
    "de": "Optionale Notiz"
  },
  "Filter perioda": {
    "en": "Period filter",
    "de": "Zeitraumfilter"
  },
  "Ključni pokazatelji": {
    "en": "Key indicators",
    "de": "Kennzahlen"
  },
  "Brze akcije": {
    "en": "Quick actions",
    "de": "Schnellaktionen"
  },
  "ime@firma.ba": {
    "en": "name@company.com",
    "de": "name@firma.de"
  },
  "Unesite lozinku": {
    "en": "Enter password",
    "de": "Passwort eingeben"
  },
  "npr. Haas_UMC500": {
    "en": "e.g. Haas_UMC500",
    "de": "z. B. Haas_UMC500"
  },
  "npr. Haas UMC500": {
    "en": "e.g. Haas UMC500",
    "de": "z. B. Haas UMC500"
  },
  "npr. CNC glodalica, 5 osa": {
    "en": "e.g. 5-axis CNC milling machine",
    "de": "z. B. CNC-Fräsmaschine, 5 Achsen"
  },
  "Dodatne informacije...": {
    "en": "Additional information...",
    "de": "Zusätzliche Informationen..."
  },
  "Pretraga mašina": {
    "en": "Search machines",
    "de": "Maschinensuche"
  },
  "Traži mašinu...": {
    "en": "Search machine...",
    "de": "Maschine suchen..."
  },
  "Filter statusa mašina": {
    "en": "Machine status filter",
    "de": "Maschinenstatusfilter"
  },
  "npr. S235": {
    "en": "e.g. S235",
    "de": "z. B. S235"
  },
  "npr. Konstrukcijski čelik": {
    "en": "e.g. structural steel",
    "de": "z. B. Baustahl"
  },
  "Čelik, aluminij...": {
    "en": "Steel, aluminium...",
    "de": "Stahl, Aluminium..."
  },
  "npr. EN ...": {
    "en": "e.g. EN ...",
    "de": "z. B. EN ..."
  },
  "Dobavljač, komentar ili druge informacije": {
    "en": "Supplier, comment or other information",
    "de": "Lieferant, Kommentar oder weitere Informationen"
  },
  "Pretraži materijale": {
    "en": "Search materials",
    "de": "Materialien suchen"
  },
  "Pretraži oznaku, naziv, grupu...": {
    "en": "Search code, name, group...",
    "de": "Kennung, Bezeichnung, Gruppe suchen..."
  },
  "Filter statusa materijala": {
    "en": "Material status filter",
    "de": "Materialstatusfilter"
  },
  "npr. 100+50": {
    "en": "e.g. 100+50",
    "de": "z. B. 100+50"
  },
  "npr. 15": {
    "en": "e.g. 15",
    "de": "z. B. 15"
  },
  "Dodatna marža u procentima": {
    "en": "Additional margin in percent",
    "de": "Zusätzlicher Aufschlag in Prozent"
  },
  "npr. 1; 2; 4": {
    "en": "e.g. 1; 2; 4",
    "de": "z. B. 1; 2; 4"
  },
  "Kupac ponude": {
    "en": "Quote customer",
    "de": "Angebotskunde"
  },
  "Broj upita kupca": {
    "en": "Customer inquiry number",
    "de": "Kunden-Anfragenummer"
  },
  "Komentar uz poziciju": {
    "en": "Position comment",
    "de": "Positionskommentar"
  },
  "Opciono: napomena za ovu poziciju": {
    "en": "Optional: note for this position",
    "de": "Optional: Hinweis zu dieser Position"
  },
  "Komentar će se prikazati u PDF ponudi uz ovu poziciju.": {
    "en": "The comment will appear next to this position in the quote PDF.",
    "de": "Der Kommentar erscheint neben dieser Position im Angebots-PDF."
  },
  "Komentar": {
    "en": "Comment",
    "de": "Kommentar"
  },
  "Crtež pozicije": {
    "en": "Position drawing",
    "de": "Positionszeichnung"
  },
  "Crtež se čuva uz artikal i ostaje dostupan u narednim ponudama.": {
    "en": "The drawing is saved with the part and remains available in future quotes.",
    "de": "Die Zeichnung wird beim Artikel gespeichert und bleibt für künftige Angebote verfügbar."
  },
  "Odaberi crtež": {
    "en": "Select drawing",
    "de": "Zeichnung auswählen"
  },
  "Unesi šifru artikla prije uploada crteža.": {
    "en": "Enter the part number before uploading a drawing.",
    "de": "Geben Sie vor dem Hochladen einer Zeichnung die Artikelnummer ein."
  },
  "Artikal još nema crtež": {
    "en": "This part has no drawing yet",
    "de": "Für diesen Artikel ist noch keine Zeichnung vorhanden"
  },
  "Prevuci PDF ili sliku ovdje, ili klikni za odabir": {
    "en": "Drop a PDF or image here, or click to choose a file",
    "de": "PDF oder Bild hier ablegen oder klicken, um eine Datei auszuwählen"
  },
  "PDF, JPG/JPEG, PNG, TIF/TIFF, BMP, GIF, WebP, AVIF, HEIC/HEIF · do 25 MB": {
    "en": "PDF, JPG/JPEG, PNG, TIF/TIFF, BMP, GIF, WebP, AVIF, HEIC/HEIF · up to 25 MB",
    "de": "PDF, JPG/JPEG, PNG, TIF/TIFF, BMP, GIF, WebP, AVIF, HEIC/HEIF · bis zu 25 MB"
  },
  "Sačuvan uz artikal": {
    "en": "Saved with the part",
    "de": "Beim Artikel gespeichert"
  },
  "Otvori crtež": {
    "en": "Open drawing",
    "de": "Zeichnung öffnen"
  },
  "Zamijeni crtež": {
    "en": "Replace drawing",
    "de": "Zeichnung ersetzen"
  },
  "Učitavanje crteža...": {
    "en": "Loading drawing...",
    "de": "Zeichnung wird geladen..."
  },
  "Prenos crteža...": {
    "en": "Uploading drawing...",
    "de": "Zeichnung wird hochgeladen..."
  },
  "Crtež nije trenutno moguće otvoriti.": {
    "en": "The drawing cannot be opened right now.",
    "de": "Die Zeichnung kann derzeit nicht geöffnet werden."
  },
  "Nepodržan format. Izaberi PDF ili podržanu slikovnu datoteku.": {
    "en": "Unsupported format. Choose a PDF or a supported image file.",
    "de": "Nicht unterstütztes Format. Wählen Sie eine PDF- oder unterstützte Bilddatei."
  },
  "Crtež je veći od dozvoljenih 25 MB.": {
    "en": "The drawing exceeds the 25 MB limit.",
    "de": "Die Zeichnung überschreitet die zulässigen 25 MB."
  },
  "Upload crteža nije uspio. Provjeri vezu i Storage pristup.": {
    "en": "The drawing upload failed. Check your connection and Storage access.",
    "de": "Der Upload der Zeichnung ist fehlgeschlagen. Prüfen Sie die Verbindung und den Storage-Zugriff."
  },
  "Crtež je prenesen, ali veza s artiklom nije sačuvana. Provjeri vezu i snimi ponudu.": {
    "en": "The drawing was uploaded, but the link to the part was not saved. Check your connection and save the quote.",
    "de": "Die Zeichnung wurde hochgeladen, aber die Verknüpfung mit dem Artikel wurde nicht gespeichert. Prüfen Sie die Verbindung und speichern Sie das Angebot."
  },
  "Pozicija postoji u bazi. Sačuvani podaci su učitani; naziv i količina iz upita ostaju sačuvani.": {
    "en": "The part exists in the database. Saved data was loaded; the inquiry name and quantity are preserved.",
    "de": "Der Artikel ist in der Datenbank vorhanden. Gespeicherte Daten wurden geladen; Name und Menge aus der Anfrage bleiben erhalten."
  },
  "npr. 61045570": {
    "en": "e.g. 61045570",
    "de": "z. B. 61045570"
  },
  "Odaberi Excel datoteku upita": {
    "en": "Select inquiry Excel file",
    "de": "Excel-Datei der Anfrage auswählen"
  },
  "Odaberi PDF datoteku upita": {
    "en": "Select inquiry PDF file",
    "de": "PDF-Datei der Anfrage auswählen"
  },
  "Količinske cijene": {
    "en": "Tiered prices",
    "de": "Staffelpreise"
  },
  "Način unosa dodatnih količina": {
    "en": "Additional quantity entry method",
    "de": "Eingabemethode für zusätzliche Mengen"
  },
  "1, 2, 3, 5, 10, 15, 20": {
    "en": "1, 2, 3, 5, 10, 15, 20",
    "de": "1, 2, 3, 5, 10, 15, 20"
  },
  "Klikni bilo gdje u ovom polju i pritisni Ctrl+V da zalijepiš pozicije iz Excela.": {
    "en": "Click anywhere in this field and press Ctrl+V to paste positions from Excel.",
    "de": "Klicken Sie in dieses Feld und drücken Sie Strg+V, um Positionen aus Excel einzufügen."
  },
  "Paste pozicija iz Excela": {
    "en": "Paste positions from Excel",
    "de": "Positionen aus Excel einfügen"
  },
  "Zalijepi pozicije iz Excela ovdje (Ctrl+V)": {
    "en": "Paste positions from Excel here (Ctrl+V)",
    "de": "Positionen hier aus Excel einfügen (Strg+V)"
  },
  "Odabir oblika sirovine": {
    "en": "Raw material shape selection",
    "de": "Rohmaterialform auswählen"
  },
  "Pravougaoni komad": {
    "en": "Rectangular piece",
    "de": "Rechteckiges Werkstück"
  },
  "Okrugli puni materijal": {
    "en": "Round solid material",
    "de": "Rundes Vollmaterial"
  },
  "Okrugli puni materijal (valjak)": {
    "en": "Round solid material (cylinder)",
    "de": "Rundes Vollmaterial (Zylinder)"
  },
  "Kvadratna cijev, šuplji profil": {
    "en": "Square tube, hollow section",
    "de": "Vierkantrohr, Hohlprofil"
  },
  "Kvadratna cijev / šuplji profil": {
    "en": "Square tube / hollow section",
    "de": "Vierkantrohr / Hohlprofil"
  },
  "npr. 15+20": {
    "en": "e.g. 15+20",
    "de": "z. B. 15+20"
  },
  "npr. Dodatna obrada": {
    "en": "e.g. Additional operation",
    "de": "z. B. Zusätzliche Bearbeitung"
  },
  "npr. Pakovanje": {
    "en": "e.g. Packaging",
    "de": "z. B. Verpackung"
  },
  "Staffelpreise za odabranu poziciju": {
    "en": "Tiered prices for selected position",
    "de": "Staffelpreise für die ausgewählte Position"
  },
  "Probna prodajna cijena po komadu za simulaciju": {
    "en": "Test sales price per piece for simulation",
    "de": "Test-Verkaufspreis pro Stück für die Simulation"
  },
  "Unesi šifru artikla, npr. 2185028310": {
    "en": "Enter item code, e.g. 2185028310",
    "de": "Artikelnummer eingeben, z. B. 2185028310"
  },
  "Preuzmi tehničke podatke i ponovo izračunaj cijenu": {
    "en": "Load technical data and recalculate price",
    "de": "Technische Daten übernehmen und Preis neu berechnen"
  },
  "Unesite šifru pozicije, npr. 65009439": {
    "en": "Enter position code, e.g. 65009439",
    "de": "Positionskennung eingeben, z. B. 65009439"
  },
  "Obriši pretragu": {
    "en": "Clear search",
    "de": "Suche löschen"
  },
  "Broj ponuda po statusu": {
    "en": "Number of quotes by status",
    "de": "Anzahl der Angebote nach Status"
  },
  "Analiza vremena izrade ponuda": {
    "en": "Quote preparation time analysis",
    "de": "Analyse der Angebotserstellungszeit"
  },
  "Prikaži kompletnu historiju saradnje": {
    "en": "Show full customer history",
    "de": "Vollständige Kundenhistorie anzeigen"
  },
  "Ponude za praćenje kupaca": {
    "en": "Customer follow-up quotes",
    "de": "Angebote zur Kundennachverfolgung"
  },
  "Broj ponude, broj upita kupca, kupac, šifra ili naziv pozicije, korisnik...": {
    "en": "Quote number, customer inquiry number, customer, position code or name, user...",
    "de": "Angebotsnummer, Kunden-Anfragenummer, Kunde, Positionskennung oder -bezeichnung, Benutzer..."
  },
  "Kreiraj novu ponudu na osnovu ove ponude": {
    "en": "Create a new quote based on this quote",
    "de": "Neues Angebot auf Grundlage dieses Angebots erstellen"
  },
  "Trajno obriši ovu ponudu": {
    "en": "Permanently delete this quote",
    "de": "Dieses Angebot endgültig löschen"
  },
  "Broj ponuda po stranici": {
    "en": "Quotes per page",
    "de": "Angebote pro Seite"
  },
  "Prva stranica": {
    "en": "First page",
    "de": "Erste Seite"
  },
  "Posljednja stranica": {
    "en": "Last page",
    "de": "Letzte Seite"
  },
  "Otvori ponudu za štampu ili čuvanje kao PDF": {
    "en": "Open quote for printing or saving as PDF",
    "de": "Angebot zum Drucken oder Speichern als PDF öffnen"
  },
  "Generiši Trendy Germany Angebot sa dodatnom maržom": {
    "en": "Generate Trendy Germany offer with additional margin",
    "de": "Trendy-Germany-Angebot mit zusätzlichem Aufschlag erstellen"
  },
  "Preuzmi Excel-kompatibilnu tabelu pozicija bez zaglavlja ponude": {
    "en": "Download an Excel-compatible positions table without the quote header",
    "de": "Excel-kompatible Positionstabelle ohne Angebotskopf herunterladen"
  },
  "Praćenje odabrane ponude": {
    "en": "Follow-up for selected quote",
    "de": "Nachverfolgung des ausgewählten Angebots"
  },
  "Npr. kupac će provjeriti ponudu i javiti se do petka...": {
    "en": "E.g. the customer will review the quote and get back to us by Friday...",
    "de": "Z. B. der Kunde prüft das Angebot und meldet sich bis Freitag..."
  },
  "Ime osobe kod kupca": {
    "en": "Customer contact name",
    "de": "Name des Kundenansprechpartners"
  },
  "Šta je dogovoreno, koji je odgovor kupca i šta je sljedeći korak?": {
    "en": "What was agreed, what was the customer's response and what is the next step?",
    "de": "Was wurde vereinbart, wie hat der Kunde reagiert und was ist der nächste Schritt?"
  },
  "npr. Bruniranje": {
    "en": "e.g. Burnishing",
    "de": "z. B. Brünieren"
  },
  "npr. Kaljenje": {
    "en": "e.g. Hardening",
    "de": "z. B. Härten"
  },
  "npr. Peglanje, pjeskarenje, staklarenje": {
    "en": "e.g. burnishing, sandblasting, glass bead blasting",
    "de": "z. B. Glätten, Sandstrahlen, Glasperlenstrahlen"
  },
  "Naziv zaštite": {
    "en": "Treatment name",
    "de": "Bezeichnung des Schutzes"
  },
  "Naziv termičke obrade": {
    "en": "Heat treatment name",
    "de": "Bezeichnung der Wärmebehandlung"
  },
  "Pretraži ime ili e-mail...": {
    "en": "Search name or email...",
    "de": "Name oder E-Mail suchen..."
  },
  "Pretraži korisnike": {
    "en": "Search users",
    "de": "Benutzer suchen"
  },
  "CNC": {
    "en": "CNC",
    "de": "CNC"
  },
  "CNC Quoting": {
    "en": "CNC Quoting",
    "de": "CNC Quoting"
  },
  "System": {
    "en": "System",
    "de": "System"
  },
  "CNC Quoting System": {
    "en": "CNC Quoting System",
    "de": "CNC Quoting System"
  },
  "CNC QUOTING SYSTEM": {
    "en": "CNC QUOTING SYSTEM",
    "de": "CNC QUOTING SYSTEM"
  },
  "Dashboard": {
    "en": "Dashboard",
    "de": "Dashboard"
  },
  "PDF Designer": {
    "en": "PDF Designer",
    "de": "PDF Designer"
  },
  "Required Qty": {
    "en": "Required Qty",
    "de": "Required Qty"
  },
  "Price Scale Qty": {
    "en": "Price Scale Qty",
    "de": "Staffelmenge"
  },
  "Arial": {
    "en": "Arial",
    "de": "Arial"
  },
  "Helvetica": {
    "en": "Helvetica",
    "de": "Helvetica"
  },
  "Verdana": {
    "en": "Verdana",
    "de": "Verdana"
  },
  "Tahoma": {
    "en": "Tahoma",
    "de": "Tahoma"
  },
  "Georgia": {
    "en": "Georgia",
    "de": "Georgia"
  },
  "TG-2026-001": {
    "en": "TG-2026-001",
    "de": "TG-2026-001"
  },
  "Superadministrator": {
    "en": "Super administrator",
    "de": "Superadministrator"
  },
  "Trenutna lozinka": {"en": "Current password", "de": "Aktuelles Passwort"},
  "Nova lozinka": {"en": "New password", "de": "Neues Passwort"},
  "Potvrdi novu lozinku": {"en": "Confirm new password", "de": "Neues Passwort bestätigen"},
  "Promijeni lozinku": {"en": "Change password", "de": "Passwort ändern"},
  "Lozinka je promijenjena.": {"en": "Password changed.", "de": "Passwort geändert."},
  "Administrator": {
    "en": "Administrator",
    "de": "Administrator"
  },
  "U pripremi": {
    "en": "In preparation",
    "de": "In Vorbereitung"
  },
  "Nepoznat status": {
    "en": "Unknown status",
    "de": "Unbekannter Status"
  },
  "Kreiranje": {
    "en": "Created",
    "de": "Erstellt"
  },
  "Izmjena": {
    "en": "Updated",
    "de": "Geändert"
  },
  "Brisanje": {
    "en": "Deleted",
    "de": "Gelöscht"
  },
  "Aktiviranje": {
    "en": "Activated",
    "de": "Aktiviert"
  },
  "Deaktiviranje": {
    "en": "Deactivated",
    "de": "Deaktiviert"
  },
  "Reset lozinke": {
    "en": "Password reset",
    "de": "Passwort zurücksetzen"
  },
  "Mašina / satnica": {
    "en": "Machine / hourly rate",
    "de": "Maschine / Stundensatz"
  },
  "Ostali zahvat": {
    "en": "Other operation",
    "de": "Sonstiger Arbeitsgang"
  },
  "Dostupno": {
    "en": "Available",
    "de": "Verfügbar"
  },
  "Nedostupno": {
    "en": "Unavailable",
    "de": "Nicht verfügbar"
  },
  "Nema rezultata": {
    "en": "No results",
    "de": "Keine Ergebnisse"
  },
  "Datum ponude": {
    "en": "Quote date",
    "de": "Angebotsdatum"
  },
  "Cijena / kom (€)": {
    "en": "Price / pc (€)",
    "de": "Preis / Stk. (€)"
  },
  "Ukupno za količinu (€)": {
    "en": "Total for quantity (€)",
    "de": "Gesamt für Menge (€)"
  },
  "Ponuda nema pozicija.": {
    "en": "The quote has no positions.",
    "de": "Das Angebot enthält keine Positionen."
  },
  "Cijene su izražene u EUR.": {
    "en": "Prices are expressed in EUR.",
    "de": "Alle Preise sind in EUR angegeben."
  },
  "Navedene količine su alternativni cjenovni nivoi za isti artikal. Ukupne vrijednosti različitih količina se ne sabiraju.": {
    "en": "The listed quantities are alternative price tiers for the same item. Totals for different quantities are not added together.",
    "de": "Die angegebenen Mengen sind alternative Preisstaffeln für denselben Artikel. Gesamtwerte unterschiedlicher Mengen werden nicht addiert."
  },
  "Poslana ponuda": {
    "en": "Sent quote",
    "de": "Versendetes Angebot"
  },
  "Nije planirano": {
    "en": "Not scheduled",
    "de": "Nicht geplant"
  },
  "Kasni": {
    "en": "Overdue",
    "de": "Überfällig"
  },
  "Danas": {
    "en": "Today",
    "de": "Heute"
  },
  "Planirano": {
    "en": "Scheduled",
    "de": "Geplant"
  },
  "Pregled": {
    "en": "View",
    "de": "Ansehen"
  },
  "Ponude": {
    "en": "Quotes",
    "de": "Angebote"
  },
  "Pretraživanje pozicija": {
    "en": "Position search",
    "de": "Positionssuche"
  },
  "Analiza i profitabilnost": {
    "en": "Analytics and profitability",
    "de": "Analyse und Rentabilität"
  },
  "Površinske i termičke obrade": {
    "en": "Surface and heat treatments",
    "de": "Oberflächen- und Wärmebehandlungen"
  },
  "Sva prava": {
    "en": "All permissions",
    "de": "Alle Berechtigungen"
  },
  "privilegija": {
    "en": "permissions",
    "de": "Berechtigungen"
  },
  "Aktivan": {
    "en": "Active",
    "de": "Aktiv"
  },
  "Neaktivan": {
    "en": "Inactive",
    "de": "Inaktiv"
  },
  "Spremanje...": {
    "en": "Saving...",
    "de": "Wird gespeichert..."
  },
  "Sačuvaj izmjene": {
    "en": "Save changes",
    "de": "Änderungen speichern"
  },
  "Kreiraj korisnika": {
    "en": "Create user",
    "de": "Benutzer erstellen"
  },
  "Uredi korisnika": {
    "en": "Edit user",
    "de": "Benutzer bearbeiten"
  },
  "Novi korisnik": {
    "en": "New user",
    "de": "Neuer Benutzer"
  },
  "Promijeni podatke, status i privilegije.": {
    "en": "Change the details, status and permissions.",
    "de": "Daten, Status und Berechtigungen ändern."
  },
  "Kreiraj kalkulanta i odredi mu početne privilegije.": {
    "en": "Create a calculator user and assign initial permissions.",
    "de": "Einen Kalkulator-Benutzer erstellen und anfängliche Berechtigungen zuweisen."
  },
  "Zaglavlje": {
    "en": "Header",
    "de": "Kopfzeile"
  },
  "Podaci kupca": {
    "en": "Customer details",
    "de": "Kundendaten"
  },
  "Tabela pozicija": {
    "en": "Position table",
    "de": "Positionstabelle"
  },
  "Podnožje": {
    "en": "Footer",
    "de": "Fußzeile"
  },
  "Unesi dužinu komada/profila veću od 0 mm.": {
    "en": "Enter a part/profile length greater than 0 mm.",
    "de": "Geben Sie eine Werkstück-/Profillänge größer als 0 mm ein."
  },
  "Za pravougaoni komad unesi širinu i visinu veću od 0 mm.": {
    "en": "For a rectangular part, enter a width and height greater than 0 mm.",
    "de": "Geben Sie für ein rechteckiges Werkstück eine Breite und Höhe größer als 0 mm ein."
  },
  "Unesi vanjski prečnik veći od 0 mm.": {
    "en": "Enter an outside diameter greater than 0 mm.",
    "de": "Geben Sie einen Außendurchmesser größer als 0 mm ein."
  },
  "Unesi širinu preko ravnih strana veću od 0 mm.": {
    "en": "Enter an across-flats width greater than 0 mm.",
    "de": "Geben Sie eine Schlüsselweite größer als 0 mm ein."
  },
  "Za L-profil unesi širinu, visinu i debljinu krakova.": {
    "en": "For an L-profile, enter the width, height and leg thickness.",
    "de": "Geben Sie für ein L-Profil Breite, Höhe und Schenkeldicke ein."
  },
  "Debljina L-profila mora biti manja od širine i visine krakova.": {
    "en": "The L-profile thickness must be less than the leg width and height.",
    "de": "Die Dicke des L-Profils muss kleiner als Schenkelbreite und -höhe sein."
  },
  "Unesi širinu, ukupnu visinu, debljinu prirubnice i debljinu rebra.": {
    "en": "Enter the width, overall height, flange thickness and web thickness.",
    "de": "Geben Sie Breite, Gesamthöhe, Flanschdicke und Stegdicke ein."
  },
  "Dvije prirubnice moraju biti tanje od ukupne visine profila.": {
    "en": "The two flanges must be thinner than the overall profile height.",
    "de": "Die beiden Flansche müssen dünner als die Gesamthöhe des Profils sein."
  },
  "Debljina rebra mora biti manja od širine profila.": {
    "en": "The web thickness must be less than the profile width.",
    "de": "Die Stegdicke muss kleiner als die Profilbreite sein."
  },
  "Za T-profil unesi širinu, ukupnu visinu, debljinu prirubnice i debljinu rebra.": {
    "en": "For a T-profile, enter the width, overall height, flange thickness and web thickness.",
    "de": "Geben Sie für ein T-Profil Breite, Gesamthöhe, Flanschdicke und Stegdicke ein."
  },
  "Debljina prirubnice mora biti manja od ukupne visine T-profila.": {
    "en": "The flange thickness must be less than the overall T-profile height.",
    "de": "Die Flanschdicke muss kleiner als die Gesamthöhe des T-Profils sein."
  },
  "Za kvadratnu cijev unesi vanjsku stranicu i debljinu stijenke.": {
    "en": "For a square tube, enter the outside width and wall thickness.",
    "de": "Geben Sie für ein Vierkantrohr die Außenbreite und Wanddicke ein."
  },
  "Debljina stijenke mora biti manja od polovine vanjske stranice.": {
    "en": "The wall thickness must be less than half the outside width.",
    "de": "Die Wanddicke muss kleiner als die Hälfte der Außenbreite sein."
  },
  "Za pravougaonu cijev unesi vanjsku širinu, visinu i debljinu stijenke.": {
    "en": "For a rectangular tube, enter the outside width, height and wall thickness.",
    "de": "Geben Sie für ein Rechteckrohr Außenbreite, Höhe und Wanddicke ein."
  },
  "Debljina stijenke mora biti manja od polovine manje vanjske dimenzije.": {
    "en": "The wall thickness must be less than half the smaller outside dimension.",
    "de": "Die Wanddicke muss kleiner als die Hälfte des kleineren Außenmaßes sein."
  },
  "Za okruglu cijev unesi vanjski prečnik i debljinu stijenke.": {
    "en": "For a round tube, enter the outside diameter and wall thickness.",
    "de": "Geben Sie für ein Rundrohr Außendurchmesser und Wanddicke ein."
  },
  "Debljina stijenke mora biti manja od polovine vanjskog prečnika.": {
    "en": "The wall thickness must be less than half the outside diameter.",
    "de": "Die Wanddicke muss kleiner als die Hälfte des Außendurchmessers sein."
  },
  "Unesi površinu poprečnog presjeka iz crteža ili kataloga, veću od 0 mm².": {
    "en": "Enter a cross-sectional area from the drawing or catalogue greater than 0 mm².",
    "de": "Geben Sie einen Querschnittswert aus Zeichnung oder Katalog größer als 0 mm² ein."
  },
  "Odabrani oblik nije podržan za obračun materijala.": {
    "en": "The selected shape is not supported for material calculation.",
    "de": "Die ausgewählte Form wird für die Materialberechnung nicht unterstützt."
  },
  "Prijava u toku...": {
    "en": "Signing in...",
    "de": "Anmeldung läuft..."
  },
  "Prijavi se": {
    "en": "Sign in",
    "de": "Anmelden"
  },
  "Uredi kupca": {
    "en": "Edit customer",
    "de": "Kunden bearbeiten"
  },
  "Dodaj kupca": {
    "en": "Add customer",
    "de": "Kunden hinzufügen"
  },
  "kupac": {
    "en": "customer",
    "de": "Kunde"
  },
  "kupca": {
    "en": "customers",
    "de": "Kunden"
  },
  "Uredi mašinu": {
    "en": "Edit machine",
    "de": "Maschine bearbeiten"
  },
  "Nova mašina": {
    "en": "New machine",
    "de": "Neue Maschine"
  },
  "Izmijeni naziv, vrstu ili satnice.": {
    "en": "Change the name, type or hourly rates.",
    "de": "Name, Typ oder Stundensätze ändern."
  },
  "Dodaj CNC mašinu u bazu kalkulacije.": {
    "en": "Add a CNC machine to the calculation database.",
    "de": "Eine CNC-Maschine zur Kalkulationsdatenbank hinzufügen."
  },
  "Dodaj mašinu": {
    "en": "Add machine",
    "de": "Maschine hinzufügen"
  },
  "Uredi materijal": {
    "en": "Edit material",
    "de": "Material bearbeiten"
  },
  "Novi materijal": {
    "en": "New material",
    "de": "Neues Material"
  },
  "Izmijeni tehničke podatke ili nabavnu cijenu.": {
    "en": "Change technical data or purchase price.",
    "de": "Technische Daten oder Einkaufspreis ändern."
  },
  "Dodaj materijal koji će se koristiti u kalkulaciji.": {
    "en": "Add a material to be used in calculations.",
    "de": "Ein Material hinzufügen, das in Kalkulationen verwendet wird."
  },
  "Dodaj materijal": {
    "en": "Add material",
    "de": "Material hinzufügen"
  },
  "Dodaj zaštitu": {
    "en": "Add surface treatment",
    "de": "Oberflächenschutz hinzufügen"
  },
  "Dodaj obradu": {
    "en": "Add treatment",
    "de": "Behandlung hinzufügen"
  },
  "Dodaj zahvat": {
    "en": "Add operation",
    "de": "Arbeitsgang hinzufügen"
  },
  "Sačuvaj postavke": {
    "en": "Save settings",
    "de": "Einstellungen speichern"
  },
  "Sačuvaj dizajn": {
    "en": "Save design",
    "de": "Design speichern"
  },
  "Čuvanje...": {
    "en": "Saving...",
    "de": "Wird gespeichert..."
  },
  "Deaktiviraj": {
    "en": "Deactivate",
    "de": "Deaktivieren"
  },
  "Aktiviraj": {
    "en": "Activate",
    "de": "Aktivieren"
  },
  "Operacije CNC izrade": {
    "en": "CNC machining operations",
    "de": "CNC-Bearbeitungsoperationen"
  },
  "Razrada po mašinama": {
    "en": "Breakdown by machine",
    "de": "Aufteilung nach Maschinen"
  },
  "Nazivi operacija za kalkulaciju": {
    "en": "Operation names used in calculations",
    "de": "Operationsnamen für die Kalkulation"
  },
  "Operacije koje se mogu izabrati pri razradi izrade po mašinama.": {
    "en": "Operations available when breaking down production by machine.",
    "de": "Operationen, die bei der Aufteilung der Fertigung nach Maschinen ausgewählt werden können."
  },
  "Artikal se računa jednim blokom.": {
    "en": "The item is calculated as one block.",
    "de": "Der Artikel wird als ein Arbeitsblock kalkuliert."
  },
  "Razrada po operacijama je uključena.": {
    "en": "Operation breakdown is enabled.",
    "de": "Die Aufteilung nach Arbeitsgängen ist aktiviert."
  },
  "Svaka operacija koristi satnice svoje odabrane mašine.": {
    "en": "Each operation uses the hourly rates of its selected machine.",
    "de": "Jeder Arbeitsgang verwendet die Stundensätze seiner ausgewählten Maschine."
  },
  "Razradom po operacijama zadržavaš postojeće minute i možeš ih rasporediti po mašinama.": {
    "en": "Break the existing time into operations and assign each one to a machine.",
    "de": "Teile die vorhandene Zeit in Arbeitsgänge auf und ordne jedem eine Maschine zu."
  },
  "Razradi po operacijama": {
    "en": "Break down into operations",
    "de": "Nach Arbeitsgängen aufteilen"
  },
  "Vrati na jedan blok": {
    "en": "Return to one block",
    "de": "Zu einem Arbeitsblock zurückkehren"
  },
  "Razrada po operacijama": {
    "en": "Operation breakdown",
    "de": "Aufteilung nach Arbeitsgängen"
  },
  "Operacije nisu učitane. Provjeri vezu i prava pristupa.": {
    "en": "Operations could not be loaded. Check the connection and access permissions.",
    "de": "Die Arbeitsgänge konnten nicht geladen werden. Prüfe Verbindung und Zugriffsrechte."
  },
  "Nema definisanih aktivnih operacija. Dodaj ih u Postavke → Operacije CNC izrade.": {
    "en": "No active operations are configured. Add them under Settings → CNC machining operations.",
    "de": "Es sind keine aktiven Arbeitsgänge definiert. Füge sie unter Einstellungen → CNC-Bearbeitungsoperationen hinzu."
  },
  "Učitavanje operacija...": {
    "en": "Loading operations...",
    "de": "Arbeitsgänge werden geladen..."
  },
  "Operacija": {
    "en": "Operation",
    "de": "Arbeitsgang"
  },
  "Odaberi operaciju": {
    "en": "Select an operation",
    "de": "Arbeitsgang auswählen"
  },
  "Mašina i satnice": {
    "en": "Machine and hourly rates",
    "de": "Maschine und Stundensätze"
  },
  "Programiranje min": {
    "en": "Programming min",
    "de": "Programmierung Min."
  },
  "Priprema min": {
    "en": "Setup min",
    "de": "Rüsten Min."
  },
  "Izrada min/kom": {
    "en": "Machining min/pc",
    "de": "Bearbeitung Min./Stk."
  },
  "Programiranje + priprema / kom": {
    "en": "Programming + setup / pc",
    "de": "Programmierung + Rüsten / Stk."
  },
  "Izrada / kom": {
    "en": "Machining / pc",
    "de": "Bearbeitung / Stk."
  },
  "Ukupno / kom": {
    "en": "Total / pc",
    "de": "Gesamt / Stk."
  },
  "Neaktivna ili uklonjena operacija": {
    "en": "Inactive or deleted operation",
    "de": "Inaktiver oder gelöschter Arbeitsgang"
  },
  "uklonjena": {
    "en": "deleted",
    "de": "gelöscht"
  },
  "neaktivna": {
    "en": "inactive",
    "de": "inaktiv"
  },
  "neaktivna ili nije u bazi": {
    "en": "inactive or unavailable",
    "de": "inaktiv oder nicht verfügbar"
  },
  "Obriši operaciju": {
    "en": "Remove operation",
    "de": "Arbeitsgang entfernen"
  },
  "Dodaj operaciju": {
    "en": "Add operation",
    "de": "Arbeitsgang hinzufügen"
  },
  "Troškovi po mašini, za seriju": {
    "en": "Machine costs for the batch",
    "de": "Maschinenkosten für die Serie"
  },
  "Zauzetost serije": {
    "en": "Batch machine time",
    "de": "Maschinenbelegung der Serie"
  },
  "Dodaj operaciju da bi se prikazali troškovi mašina.": {
    "en": "Add an operation to see machine costs.",
    "de": "Füge einen Arbeitsgang hinzu, um die Maschinenkosten zu sehen."
  },
  "Trošak operacija po komadu": {
    "en": "Operation cost per piece",
    "de": "Arbeitskosten pro Stück"
  },
  "Ukupno operacije / komad": {
    "en": "Total operations / piece",
    "de": "Arbeitsgänge gesamt / Stück"
  },
  "Programiranje i priprema su trošak serije i dijele se količinom.": {
    "en": "Programming and setup are batch costs and are divided by the quantity.",
    "de": "Programmierung und Rüsten sind Serienkosten und werden durch die Stückzahl geteilt."
  },
  "Za svaku razrađenu poziciju odaberi najmanje jednu operaciju i mašinu.": {
    "en": "Select at least one operation and machine for each item broken down into operations.",
    "de": "Wähle für jede nach Arbeitsgängen aufgeteilte Position mindestens einen Arbeitsgang und eine Maschine."
  },
  "Naziv operacije": {
    "en": "Operation name",
    "de": "Name des Arbeitsgangs"
  },
  "npr. Rezanje, Bušenje, Glodanje": {
    "en": "e.g. Cutting, Drilling, Milling",
    "de": "z. B. Sägen, Bohren, Fräsen"
  },
  "Nema definisanih operacija CNC izrade.": {
    "en": "No CNC machining operations are configured.",
    "de": "Es sind keine CNC-Bearbeitungsoperationen definiert."
  },
  "Unesi naziv operacije.": {
    "en": "Enter an operation name.",
    "de": "Gib einen Namen für den Arbeitsgang ein."
  },
  "Greška pri spremanju operacije.": {
    "en": "Error saving the operation.",
    "de": "Fehler beim Speichern des Arbeitsgangs."
  },
  "Greška pri brisanju operacije.": {
    "en": "Error deleting the operation.",
    "de": "Fehler beim Löschen des Arbeitsgangs."
  },
  "Operacija s tim nazivom već postoji.": {
    "en": "An operation with this name already exists.",
    "de": "Ein Arbeitsgang mit diesem Namen ist bereits vorhanden."
  },
  "Operacija nije pronađena.": {
    "en": "The operation was not found.",
    "de": "Der Arbeitsgang wurde nicht gefunden."
  },
  "Greška pri promjeni statusa operacije.": {
    "en": "Error changing the operation status.",
    "de": "Fehler beim Ändern des Status des Arbeitsgangs."
  },
  "Da li sigurno želiš obrisati": {
    "en": "Are you sure you want to delete",
    "de": "Möchtest du wirklich Folgendes löschen"
  },
  "Fiksno": {
    "en": "Fixed",
    "de": "Fest"
  },
  "Neaktivno": {
    "en": "Inactive",
    "de": "Inaktiv"
  },
}

let activeLanguage: AppLanguage = "bs"

function normalizeText(value: string): string {
  return value.replace(/\s+/g, " ").trim()
}

export function translateText(value: string, language: AppLanguage = activeLanguage): string {
  if (language === "bs") return value
  const key = normalizeText(value)
  return translations[key]?.[language] ?? value
}

/**
 * Translate text and common accessibility/form attributes in generated HTML.
 * Used by the standard customer-facing PDF so it follows the selected UI language.
 */
export function translateHtmlContent(html: string, language: AppLanguage = activeLanguage): string {
  if (language === "bs" || typeof DOMParser === "undefined") return html
  const parsed = new DOMParser().parseFromString(html, "text/html")
  parsed.documentElement.lang = language
  const walker = parsed.createTreeWalker(parsed.body, NodeFilter.SHOW_TEXT)
  const nodes: Text[] = []
  let current = walker.nextNode()
  while (current) {
    const parent = current.parentElement
    if (parent && !["SCRIPT", "STYLE"].includes(parent.tagName)) nodes.push(current as Text)
    current = walker.nextNode()
  }
  for (const node of nodes) {
    const original = node.nodeValue ?? ""
    const trimmed = original.trim()
    if (!trimmed) continue
    const translated = translateText(trimmed, language)
    if (translated !== trimmed) {
      const leading = original.match(/^\s*/)?.[0] ?? ""
      const trailing = original.match(/\s*$/)?.[0] ?? ""
      node.nodeValue = `${leading}${translated}${trailing}`
    }
  }
  parsed.querySelectorAll<HTMLElement>("*").forEach((element) => {
    for (const attribute of ["placeholder", "title", "aria-label", "alt"]) {
      const value = element.getAttribute(attribute)
      if (value) element.setAttribute(attribute, translateText(value, language))
    }
  })
  return "<!doctype html>\n" + parsed.documentElement.outerHTML
}

type LanguageContextValue = {
  language: AppLanguage
  setLanguage: (language: AppLanguage) => void
  t: (value: string) => string
}

const LanguageContext = createContext<LanguageContextValue | undefined>(undefined)

function storageKey(uid: string): string {
  return `cnc-quoting-system-language:${uid}`
}

export function LanguageProvider({ children }: { children: ReactNode }) {
  const { profile } = useAuth()
  const [language, setLanguageState] = useState<AppLanguage>("bs")

  useEffect(() => {
    if (!profile?.uid) {
      activeLanguage = "bs"
      setLanguageState("bs")
      return
    }
    try {
      const saved = localStorage.getItem(storageKey(profile.uid))
      const next: AppLanguage = saved === "en" || saved === "de" ? saved : "bs"
      activeLanguage = next
      setLanguageState(next)
    } catch {
      activeLanguage = "bs"
      setLanguageState("bs")
    }
  }, [profile?.uid])

  const setLanguage = useCallback((next: AppLanguage) => {
    activeLanguage = next
    setLanguageState(next)
    if (profile?.uid) {
      try {
        localStorage.setItem(storageKey(profile.uid), next)
      } catch (error) {
        console.warn("Jezik nije moguće sačuvati u ovom pregledniku.", error)
      }
    }
    document.documentElement.lang = next
  }, [profile?.uid])

  useEffect(() => {
    document.documentElement.lang = language
  }, [language])

  const value = useMemo<LanguageContextValue>(() => ({
    language,
    setLanguage,
    t: (value: string) => translateText(value, language),
  }), [language, setLanguage])

  return <LanguageContext.Provider value={value}>{children}</LanguageContext.Provider>
}

export function useLanguage() {
  const context = useContext(LanguageContext)
  if (!context) throw new Error("useLanguage se mora koristiti unutar LanguageProvider komponente.")
  return context
}

export function LanguageSwitcher() {
  const { language, setLanguage } = useLanguage()
  return (
    <label className="language-switcher" aria-label="Choose application language">
      <span aria-hidden="true">🌐</span>
      <select
        value={language}
        onChange={(event) => setLanguage(event.target.value as AppLanguage)}
        aria-label="Application language"
        title="Application language"
      >
        <option value="bs">🇧🇦 Bosanski</option>
        <option value="en">🇬🇧 English</option>
        <option value="de">🇩🇪 Deutsch</option>
      </select>
    </label>
  )
}
