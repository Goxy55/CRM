<?php

namespace CrmTests;

use PHPUnit\Framework\TestCase;

use function CrmPlatforma\{build_xlsx, commit_import, create_client, get_client, list_audit, list_clients, parse_import_file, preview_import, suggest_mapping};

final class ImportTest extends TestCase
{
    private const HEADER = 'Tip;Ime;Prezime;Naziv firme;PIB;Matični broj;BPG;Telefon;E-mail;Opština;Delatnost;Status;Proizvodnja;Datum prvog kontakta;Organizacija';

    private static string $existing_pib;
    private static string $existing_email;

    public static function setUpBeforeClass(): void
    {
        self::$existing_pib = digits(9);
        self::$existing_email = 'postojeci-' . unique() . '@example.test';
        create_client(admin(), company(['company_name' => 'TEST Postojeći d.o.o.', 'tax_number' => self::$existing_pib, 'email' => self::$existing_email]));
    }

    private static function file(string $name, string $content): array
    {
        $path = \tempnam(sys_get_temp_dir(), $name);
        file_put_contents($path, $content);
        return [$name, $path, strlen($content)];
    }

    public function test_cita_csv_sa_tackom_zarezom_navodnicima_i_windows_1250(): void
    {
        $utf8 = "\xEF\xBB\xBF" . self::HEADER . "\r\n;Žarko;Čolić;;;;;\"064 111; 222\";;Šid;;;;;\r\n";
        $parsed = parse_import_file(...self::file('klijenti.csv', $utf8));
        $this->assertSame('Tip', $parsed['columns'][0]);
        $this->assertSame(['Žarko', 'Čolić'], array_slice($parsed['rows'][0], 1, 2));
        $this->assertSame('064 111; 222', $parsed['rows'][0][7]);
        $cp1250 = "Ime;Prezime\n\x8Earko;\xC8oli\xE6\n";
        $this->assertSame(['Žarko', 'Čolić'], parse_import_file(...self::file('stari.csv', $cp1250))['rows'][0]);
    }

    public function test_cita_xlsx_ukljucujuci_datume_i_odbija_neispravne_datoteke(): void
    {
        $xlsx = build_xlsx([['Naziv firme', 'PIB', 'Napomena'], ['TEST Excel d.o.o.', 123456789, '=SUM(A1)']]);
        $parsed = parse_import_file(...self::file('klijenti.xlsx', $xlsx));
        $this->assertSame(['columns' => ['Naziv firme', 'PIB', 'Napomena'], 'rows' => [['TEST Excel d.o.o.', '123456789', "'=SUM(A1)"]]], $parsed);
        // Datum kao Excel serijski broj sa datumskim formatom (numFmtId 14).
        $dated = str_replace(['<c r="B2"><v>46096</v></c>', '<cellXfs count="2"><xf fontId="0"/>'], ['<c r="B2" s="2"><v>46096</v></c>', '<cellXfs count="3"><xf fontId="0"/>'],
            build_xlsx([['Naziv firme', 'Datum prvog kontakta'], ['TEST Datum', 46096]]));
        $this->assertSame($dated, $dated);
        $zip_path = \tempnam(sys_get_temp_dir(), 'dated.xlsx');
        file_put_contents($zip_path, build_xlsx([['Naziv firme', 'Datum prvog kontakta'], ['TEST Datum', 46096]]));
        $zip = new \ZipArchive();
        $zip->open($zip_path);
        $zip->addFromString('xl/worksheets/sheet1.xml', str_replace('<c r="B2"><v>46096</v></c>', '<c r="B2" s="2"><v>46096</v></c>', $zip->getFromName('xl/worksheets/sheet1.xml')));
        $zip->addFromString('xl/styles.xml', str_replace('<cellXfs count="2"><xf fontId="0"/><xf fontId="1" applyFont="1"/></cellXfs>',
            '<cellXfs count="3"><xf fontId="0"/><xf fontId="1" applyFont="1"/><xf numFmtId="14" applyNumberFormat="1"/></cellXfs>', $zip->getFromName('xl/styles.xml')));
        $zip->close();
        $this->assertSame([['TEST Datum', '2026-03-15']], parse_import_file('dated.xlsx', $zip_path, filesize($zip_path))['rows']);

        $this->assertSame('invalid', outcome(fn() => parse_import_file(...self::file('slika.png', 'nije tabela'))));
        $this->assertSame('invalid', outcome(fn() => parse_import_file('prazno.csv', \tempnam(sys_get_temp_dir(), 'x'), 0)));
        $this->assertSame('invalid', outcome(fn() => parse_import_file(...self::file('zaglavlje.csv', "Ime;Prezime\n"))));
        $this->assertSame('invalid', outcome(fn() => parse_import_file('veliko.csv', \tempnam(sys_get_temp_dir(), 'x'), 6 * 1024 * 1024)));
        $this->assertSame('invalid', outcome(fn() => parse_import_file(...self::file('lazni.xlsx', "PK\x03\x04nije zip"))));
    }

    public function test_predlaze_mapiranje_po_nazivima_kolona(): void
    {
        $this->assertSame([
            'type' => 0, 'first_name' => 1, 'last_name' => 2, 'company_name' => 3, 'registration_number' => 5, 'tax_number' => 4, 'bpg' => 6, 'phone' => 7,
            'email' => 8, 'municipality' => 9, 'activity' => 10, 'status' => 11, 'first_contact_date' => 13, 'productions' => 12,
        ], suggest_mapping(explode(';', self::HEADER)));
    }

    private function rows(): array
    {
        static $rows;
        if ($rows) {
            return $rows;
        }
        [$pib, $bpg, $repeat] = [digits(9), digits(12), digits(9)];
        $empty = array_fill(0, 15, '');
        $row = static fn(array $set) => array_replace($empty, $set);
        return $rows = [
            $row([3 => 'TEST Uvezena firma d.o.o.', 4 => $pib, 7 => '011/222-333', 8 => 'uvezena-' . unique() . '@example.test', 9 => 'Novi Sad', 10 => 'Trgovina', 11 => 'Aktivan', 13 => '15.03.2026.', 14 => 'Druga firma']),
            $row([0 => 'Gazdinstvo', 1 => 'Milan', 2 => 'Uvozić', 6 => $bpg, 9 => 'Sombor', 10 => 'Poljoprivreda', 12 => 'Ratarstvo, Stočarstvo', 13 => '2026-02-01']),
            $row([1 => 'Bez']),
            $row([3 => 'TEST Duplikat PIB', 4 => self::$existing_pib]),
            $row([1 => 'Moguć', 2 => 'Duplikat', 8 => self::$existing_email]),
            $row([3 => 'TEST Loši podaci', 4 => '12', 8 => 'nije-email', 10 => 'Nepostojeća delatnost', 11 => 'Čudan', 12 => 'Astronomija', 13 => 'juče']),
            $row([3 => 'TEST Ponovljen A', 4 => $repeat]),
            $row([3 => 'TEST Ponovljen B', 4 => $repeat]),
        ];
    }

    private function parsed(): array
    {
        return ['columns' => explode(';', self::HEADER), 'rows' => $this->rows()];
    }

    public function test_pregled_razvrstava_redove_i_objasnjava_greske_bez_upisa(): void
    {
        $mapping = suggest_mapping(explode(';', self::HEADER));
        $before = list_clients(admin())['total'];
        $p = preview_import(admin(), $mapping, $this->parsed());
        $this->assertSame([3, 1, 4], [$p['ok'], $p['warnings'], $p['errors']]);
        $this->assertSame(['2:ok', '3:ok', '4:error', '5:error', '6:warning', '7:error', '8:ok', '9:error'], array_map(fn($r) => "{$r['line']}:{$r['status']}", $p['rows']));
        $messages = fn(int $line) => implode(' | ', array_values(array_filter($p['rows'], fn($r) => $r['line'] === $line))[0]['messages']);
        $this->assertMatchesRegularExpression('/Unesite prezime/', $messages(4));
        $this->assertMatchesRegularExpression('/PIB: klijent već postoji \(„TEST Postojeći d\.o\.o\.“\)/', $messages(5));
        $this->assertMatchesRegularExpression('/Moguć duplikat \(email\)/', $messages(6));
        foreach (['/PIB ima tačno 9 cifara/', '/Neispravna email adresa/', '/Delatnost „Nepostojeća delatnost“ ne postoji/', '/Nepoznat status „Čudan“/',
            '/Vrsta proizvodnje „Astronomija“/', '/Datum „juče“ nije prepoznat/'] as $pattern) {
            $this->assertMatchesRegularExpression($pattern, $messages(7));
        }
        $this->assertMatchesRegularExpression('/se ponavlja u datoteci \(red 8\)/', $messages(9));
        $this->assertSame($before, list_clients(admin())['total']);
    }

    public function test_uvozi_ispravne_redove_i_izvestava_o_odbijenim(): void
    {
        $mapping = suggest_mapping(explode(';', self::HEADER));
        $report = commit_import(admin(), $mapping, $this->parsed(), false);
        $this->assertSame(3, $report['imported']);
        $this->assertSame([4, 5, 6, 7, 9], array_column($report['rejected'], 'line'));
        $this->assertMatchesRegularExpression('/moguć duplikat nije potvrđen/', implode(' ', array_values(array_filter($report['rejected'], fn($r) => $r['line'] === 6))[0]['messages']));
        $firm = get_client(admin(), (int) list_clients(admin(), ['q' => $this->rows()[0][4]])['rows'][0]['id']);
        $this->assertSame(['company', 'active', 'Novi Sad', 'Trgovina', '2026-03-15', '011/222-333'],
            [$firm['type'], $firm['status'], $firm['municipality'], $firm['activity_name'], $firm['first_contact_date'], $firm['phone']]);
        $farm = get_client(admin(), (int) list_clients(admin(), ['q' => $this->rows()[1][6]])['rows'][0]['id']);
        $this->assertSame(['farm', 'Milan Uvozić', 'potential'], [$farm['type'], $farm['display_name'], $farm['status']]);
        $names = array_column($farm['productions'], 'name');
        sort($names);
        $this->assertSame(['Ratarstvo', 'Stočarstvo'], $names);
        $log = list_audit(admin())['rows'];
        $this->assertSame('Uvoz klijenata: uvezeno 3, odbijeno 5', array_values(array_filter($log, fn($r) => $r['action'] === 'import.completed'))[0]['summary']);
    }

    public function test_ponovljeni_uvoz_ne_pravi_duplikate_a_moguci_duplikati_traze_potvrdu(): void
    {
        $mapping = suggest_mapping(explode(';', self::HEADER));
        $this->assertSame(0, commit_import(admin(), $mapping, $this->parsed(), false)['imported']);
        $this->assertSame(['imported' => 1, 'rejected' => []], commit_import(admin(), $mapping, ['columns' => explode(';', self::HEADER), 'rows' => [$this->rows()[4]]], true));
    }

    public function test_uvoz_trazi_dozvolu_za_unos_i_ispravno_mapiranje(): void
    {
        $mapping = suggest_mapping(explode(';', self::HEADER));
        $read_only = portal_user(create_client(admin(), person()));
        $this->assertSame('forbidden', outcome(fn() => preview_import($read_only, $mapping, $this->parsed())));
        $this->assertSame('forbidden', outcome(fn() => commit_import($read_only, $mapping, $this->parsed(), false)));
        $this->assertSame('invalid', outcome(fn() => preview_import(admin(), ['phone' => 7], $this->parsed())));
        $this->assertSame('invalid', outcome(fn() => preview_import(admin(), ['company_name' => 3, 'organizacija' => 14], $this->parsed())));
        $this->assertSame('invalid', outcome(fn() => preview_import(admin(), ['company_name' => 99], $this->parsed())));
    }
}
