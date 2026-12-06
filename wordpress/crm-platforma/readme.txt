=== CRM platforma ===
Contributors: crm-platforma
Tags: crm, klijenti, projekti, zadaci, portal
Requires at least: 6.2
Tested up to: 6.8
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later

Evidencija klijenata, projekata, zadataka i izveštaja za jednu firmu, sa portalom za klijente. Aplikacija radi na adresi /crm sajta.

== Description ==

* Klijenti: fizičko lice, poljoprivredno gazdinstvo, preduzetnik, privredno društvo; više vrsta proizvodnje; kontrola duplikata (MB, PIB, BPG, JMBG); šifrovan JMBG.
* Projekti vezani za katalog usluga, sa statusom i ugovorenom vrednošću; zadaci sa rokom i izvršiocem.
* Uloge: master (svaki administrator sajta), supervizor (vidi sve, dodeljuje zadatke, menja vlasnike klijenata, pregled tima), korisnik (samo svoji klijenti, projekti i zadaci), klijent (portal).
* Portal za klijente: status projekata, zahtevi za dokumentaciju sa dostavom fajlova, poruke — umesto emaila. Dokumenti se čuvaju zaštićeno.
* Pozivnice, prijava preko linka uz odobrenje, dodatne dozvole za izvoz i JMBG.
* Pretraga i filteri, uvoz iz Excela/CSV-a, osam izveštaja sa izvozom u Excel i PDF, evidencija aktivnosti koja se ne može menjati.

Korisnici CRM-a ne vide WordPress administraciju. Podaci se čuvaju u bazi sajta, u tabelama sa prefiksom crm_.

== Installation ==

1. Dodaci → Dodaj novi → Otpremi dodatak, izaberite crm-platforma.zip i aktivirajte.
2. Svaki administrator sajta je master CRM-a. Otvorite /crm na svom sajtu.
3. Za JMBG: Podešavanja → CRM platforma prikazuje dva reda za wp-config.php.

Detaljno uputstvo: docs/WORDPRESS.md u repozitorijumu projekta.

== Changelog ==

= 1.0.0 =
* Prva verzija: klijenti, projekti, zadaci, tim, portal za klijente sa dokumentima i porukama, katalog usluga, korisnici, uvoz, izveštaji, evidencija aktivnosti.
