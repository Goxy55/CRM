# CRM kao WordPress plugin

Plugin `crm-platforma` je CRM za **jednu firmu** na njenom WordPress sajtu. Aplikacija radi na adresi `https://vas-sajt.rs/crm`, sa sopstvenim izgledom; korisnici CRM-a ne vide WordPress administraciju. Zamenjuje verziju na Render-u (vidi „Prelazak sa Render verzije“).

## Šta je potrebno

| | Minimum | Napomena |
| --- | --- | --- |
| WordPress | 6.2 | provereno na 6.8.3 |
| PHP | 8.1 | proširenja `mysqli`, `mbstring`, `sodium` (JMBG), `zip` (Excel) — uobičajena na cPanel hostingu |
| Baza | MySQL 5.7 / MariaDB 10.3 | provereno na MariaDB 11.4; tabele su InnoDB |
| HTTPS | obavezno | podaci o klijentima i lozinke |

Na cPanel-u PHP verziju vidite i menjate u **Select PHP Version** (ili **MultiPHP Manager**).

## Instalacija

1. Preuzmite `crm-platforma.zip`.
2. U WordPress administraciji: **Dodaci → Dodaj novi → Otpremi dodatak**, izaberite ZIP, **Instaliraj**, pa **Aktiviraj**.
3. Svaki administrator sajta (WordPress uloga „Administrator“) je automatski **master** CRM-a.
4. Otvorite `https://vas-sajt.rs/crm` (link je i u listi dodataka: **Otvori CRM**).
5. U **Podešavanja** CRM-a upišite naziv firme i, po želji, logo.
6. U **Administracija → Katalog usluga** dodajte usluge koje firma pruža.

Ako stranica `/crm` daje „Stranica nije pronađena“: **Podešavanja → Stalne veze → Sačuvaj promene** (bez menjanja), pa probajte ponovo. CRM radi i kada su stalne veze „Obično“, samo preko duže adrese.

U meni sajta možete dodati stavku **Prilagođena veza** ka `/crm` (npr. „Prijava za klijente“).

## Uloge

| Uloga | Ko | Šta vidi i radi |
| --- | --- | --- |
| **Master** | svaki administrator sajta, automatski | sve podatke; korisnici, katalog usluga, šifarnici, evidencija aktivnosti, podešavanja firme |
| **Supervizor** | dodeljuje master | sve klijente, projekte i zadatke; stranica **Tim** (po osobi: broj klijenata, aktivni projekti, otvoreni zadaci, ugovorene vrednosti); dodeljuje zadatke; menja vlasnika klijenta i prenosi sve klijente jedne osobe drugoj |
| **Korisnik** | dodeljuje master | samo svoje klijente (kojima je vlasnik), njihove i svoje projekte i svoje zadatke; klijent koga unese postaje njegov |
| **Klijent** | poziva ga zaposleni sa kartice klijenta | samo portal: svoje projekte i njihov status (bez ugovorene vrednosti i internih napomena), zahteve za dokumentaciju, poruke i dokumente |

Dodatne dozvole po osobi (Administracija → Korisnici): **Izvoz izveštaja** i **Osetljivi podaci (JMBG)**. JMBG zahteva izričito uključenje i za mastera.

> Pošto je master svaki administrator sajta, administratorski nalog sajta dajte samo osobama koje smeju da vide sve podatke klijenata. Urednicima sajta dovoljna je uloga „Urednik“.

## Korisnici

- **Pozivnica zaposlenom:** Administracija → Korisnici → Pozovi zaposlenog (uloga supervizor ili korisnik). Stiže email sa linkom; ako pošta ne stigne, link se prikazuje i na ekranu.
- **Link za prijavu (testeri):** Administracija → Korisnici → **Uključi link za prijavu**. Ko ima link pravi nalog, ali nema pristup dok ga ne odobrite i ne dodelite ulogu. Kada testiranje završi, isključite link.
- Nalozi CRM korisnika i klijenata su WordPress nalozi sa ulogom „CRM korisnik“, koja nema nikakva prava u WordPress administraciji. Ako pokušaju da otvore `/wp-admin`, vraćaju se u CRM.
- Postojeći korisnik sajta (npr. urednik) može dobiti pristup CRM-u pozivnicom; njegova lozinka i uloga na sajtu se ne menjaju.
- Zaboravljena lozinka koristi standardni WordPress postupak.
- Posle 8 neuspelih prijava nalog se zaključava na 15 minuta; to važi za svaku prijavu na sajt, uključujući `wp-admin`.

## Portal za klijente

1. Na kartici klijenta otvorite **Komunikacija i dokumenti** → **Pristup portalu** i pošaljite pozivnicu osobi klijenta.
2. Klijent postavlja lozinku i prijavljuje se na istoj adresi `/crm`; vidi samo svoj portal.
3. **Zatraži dokumentaciju**: klijent dobija email (bez sadržaja), na portalu dostavlja fajl, a vi ga **prihvatate** ili tražite **dopunu** uz napomenu.
4. **Poruke** idu u oba smera, sa prilogom; obaveštenje stiže emailom, ali sam tekst ostaje u CRM-u.
5. Dokument firme možete označiti kao vidljiv klijentu ili ga čuvati kao interni.

Fajlovi (do 10 MB; PDF, slike, Word, Excel, OpenDocument, TXT, CSV, ZIP) čuvaju se u `wp-content/uploads/crm-private/` pod nasumičnim imenima, a fascikla je zatvorena za direktan pristup (`.htaccess`). Otvaraju se samo kroz CRM, uz proveru prava, i svako preuzimanje se evidentira. Na serveru koji ne čita `.htaccess` (npr. Nginx) zabranite pristup toj fascikli u podešavanjima servera. Fascikla je deo rezervne kopije sajta (fajlovi), ne baze.

## Email

Plugin šalje poštu preko WordPress-a (`wp_mail`), što na cPanel hostingu obično radi odmah. Ako poruke ne stižu ili završavaju u neželjenoj pošti, instalirajte dodatak za SMTP (npr. WP Mail SMTP) i povežite ga sa email nalogom domena.

## JMBG

Unos JMBG-a je isključen dok se ne podese ključevi. Ako firma ima pravni osnov za obradu JMBG-a:

1. U WordPress administraciji otvorite **Podešavanja → CRM platforma**. Tamo su dva reda sa nasumično napravljenim ključevima.
2. Kroz cPanel **File Manager** otvorite `wp-config.php` i dodajte ta dva reda iznad reda `/* That's all, stop editing! */`.
3. Sačuvajte ključeve i na sigurnom mestu van servera. **Ne menjajte ih kasnije**: sa drugim ključem upisani JMBG-ovi se više ne mogu pročitati.
4. Osobi koja sme da radi sa JMBG-om dodelite dozvolu **Osetljivi podaci (JMBG)**; ni master je nema podrazumevano.

## Rezervne kopije

CRM podaci su u bazi sajta (tabele `wp_crm_…`), a dokumenti klijenata u `wp-content/uploads/crm-private/`; rezervna kopija mora obuhvatiti i bazu i fajlove. Na cPanel-u: **Backup** ili **JetBackup** (zavisno od hostinga). Preporuka: dnevna automatska kopija baze, čuvana i van servera, i povremena proba vraćanja. Ključeve za JMBG čuvajte odvojeno od kopija baze.

## Ažuriranje i uklanjanje

- **Nova verzija:** Dodaci → Dodaj novi → Otpremi dodatak sa novim ZIP-om → „Zameni postojeći“. Podaci ostaju; promene baze se primenjuju same.
- **Deaktivacija ili brisanje plugina ne briše podatke.** Trajno brisanje svih CRM podataka uključuje se izričito u **Podešavanja → CRM platforma → Brisanje plugina**.
- **Pristup izgubljen** nije moguć dok sajt ima administratora: svaki administrator sajta je master CRM-a.

## Bezbednost

- Izolacija više firmi ovde nije potrebna: jedan sajt drži podatke jedne firme.
- CRM deli bazu i server sa sajtom. Ranjiv dodatak ili tema na sajtu može ugroziti i CRM podatke, pa redovno ažurirajte WordPress, teme i dodatke, i uklonite one koje ne koristite.
- Sve izmene idu kroz zaštitni token (WordPress nonce), upiti su parametrizovani, ispis se escape-uje, a stranice CRM-a se ne keširaju i ne mogu se ugraditi u tuđi sajt.
- Ako sajt koristi dodatak za keširanje stranica, izuzmite putanju `/crm/` (većina dodataka sama preskače prijavljene korisnike).

## Prelazak sa Render verzije

Podaci se ne prenose sami. Ako ste u Render verziju uneli stvarne klijente, izvezite ih u Excel/CSV i uvezite u plugin kroz **Klijenti → Uvoz iz Excela**; projekte i korisnike treba uneti ponovo. Posle prelaska Render servis i bazu možete ugasiti u Render nalogu, čime prestaje i trošak.

## Za razvoj

```bash
cd wordpress
composer install
```

Lokalni WordPress (MariaDB na `127.0.0.1:3307`, korisnik `wp`; podešava se promenljivama `WP_DB_*` iz `dev/wp-config.php`):

```bash
wordpress/dev/setup.sh /putanja/do/wp-test
```

```bash
cd wordpress && WP_DIR=/putanja/do/wp-test vendor/bin/phpunit
```

```bash
WP_DIR=/putanja/do/wp-e2e npx tsx wordpress/e2e/smoke.ts
```

Testovi **brišu i prave iznova** baze `wp_test` i `wp_e2e`; nikada ih ne usmeravajte na bazu sajta. CSS se gradi sa `npm run build:wp-css`, a ZIP sa `npm run wp:zip`.
