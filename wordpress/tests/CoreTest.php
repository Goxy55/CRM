<?php

namespace CrmTests;

use PHPUnit\Framework\TestCase;

use function CrmPlatforma\{format_money, sql, url};

final class CoreTest extends TestCase
{
    public function test_adrese_sa_lepim_i_obicnim_stalnim_vezama(): void
    {
        $this->assertSame('http://localhost:3999/crm/klijenti/5/?tab=saradnje', url('klijenti/5', ['tab' => 'saradnje']));
        $previous = get_option('permalink_structure');
        update_option('permalink_structure', '');
        try {
            $link = url('prijava', ['next' => 'http://localhost:3999/?crm_app=1&crm_route=klijenti']);
            parse_str((string) parse_url($link, PHP_URL_QUERY), $q);
            // Adresa u parametru „next“ ne sme da promeni rutu.
            $this->assertSame(['crm_app' => '1', 'crm_route' => 'prijava', 'next' => 'http://localhost:3999/?crm_app=1&crm_route=klijenti'], $q);
        } finally {
            update_option('permalink_structure', $previous);
        }
    }

    public function test_sql_parametri_se_escape_uju(): void
    {
        $this->assertSame("SELECT 'O\\'Brien', NULL, 5, 1, 'a', 'b'", sql('SELECT ?, ?, ?, ?, ?', ["O'Brien", null, 5, true, ['a', 'b']]));
        $this->assertSame('invalid', outcome(fn() => throw new \CrmPlatforma\AppError('invalid', 'x')));
        $this->expectException(\LogicException::class);
        sql('SELECT ?, ?', [1]);
    }

    public function test_iznosi_bez_float_greske(): void
    {
        $this->assertSame('1.234.567.890,45 EUR', format_money('1234567890.45', 'EUR'));
        $this->assertSame('0,10 RSD', format_money('0.10', 'RSD'));
        $this->assertSame('—', format_money(null, 'RSD'));
    }
}
