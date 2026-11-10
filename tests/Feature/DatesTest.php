<?php

namespace Tests\Feature;

use App\Support\Dates;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DatesTest extends TestCase
{
    public function test_display_uses_sao_paulo_24h_and_ddmmyyyy(): void
    {
        $utc = Carbon::parse('2026-11-11 01:30:00', 'UTC');
        $this->assertSame('10/11/2026 22:30', Dates::dateTime($utc));
        $this->assertSame('10/11/2026 22:30:00', Dates::dateTime($utc, true));
        $this->assertSame('10/11/2026', Dates::date($utc));
        // data pura (vencimento) não muda de dia
        $this->assertSame('11/11/2026', Dates::date('2026-11-11'));

        Carbon::setTestNow($utc);
        $this->assertSame('2026-11-10', Dates::today());
        Carbon::setTestNow();
    }
}
