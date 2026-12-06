=== CRM platforma ===
Contributors: crm-platforma
Tags: crm, klijenti, saradnje, izveštaji
Requires at least: 6.2
Tested up to: 6.8
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later

Evidencija klijenata, saradnji, korisnika i izveštaja za jednu firmu. Aplikacija radi na adresi /crm sajta.

== Description ==

* Klijenti: fizičko lice, poljoprivredno gazdinstvo, preduzetnik, privredno društvo; više vrsta proizvodnje; kontrola duplikata (MB, PIB, BPG, JMBG); šifrovan JMBG.
* Saradnje vezane za katalog usluga, sa statusom i ugovorenom vrednošću.
* Korisnici: pozivnice, prijava preko linka uz odobrenje administratora, uloge i dozvole (pregled, unos, izmena, izvoz, osetljivi podaci).
* Pretraga i filteri, uvoz iz Excela/CSV-a, osam izveštaja sa izvozom u Excel i PDF, evidencija aktivnosti koja se ne može menjati.

Korisnici CRM-a ne vide WordPress administraciju. Podaci se čuvaju u bazi sajta, u tabelama sa prefiksom crm_.

== Installation ==

1. Dodaci → Dodaj novi → Otpremi dodatak, izaberite crm-platforma.zip i aktivirajte.
2. Ko aktivira dodatak postaje administrator CRM-a. Otvorite /crm na svom sajtu.
3. Za JMBG: Podešavanja → CRM platforma prikazuje dva reda za wp-config.php.

Detaljno uputstvo: docs/WORDPRESS.md u repozitorijumu projekta.

== Changelog ==

= 1.0.0 =
* Prva verzija: klijenti, saradnje, katalog usluga, korisnici, uvoz, izveštaji, evidencija aktivnosti.
