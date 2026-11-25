<?php

namespace Tests\Unit;

use App\Support\Money;
use App\Support\Phone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PhoneTest extends TestCase
{
    public static function validNumbers(): array
    {
        return [
            'espaces' => ['77 123 45 67', '221771234567'],
            'collé' => ['771234567', '221771234567'],
            'indicatif +' => ['+221 78 156 01 56', '221781560156'],
            'indicatif 00' => ['00221 76 000 00 01', '221760000001'],
            'déjà normalisé' => ['221701234567', '221701234567'],
            'fixe' => ['33 820 00 00', '221338200000'],
            'tirets et points' => ['77-123.45.67', '221771234567'],
        ];
    }

    #[DataProvider('validNumbers')]
    public function test_normalizes_senegalese_numbers(string $input, string $expected): void
    {
        $this->assertSame($expected, Phone::normalize($input));
    }

    public function test_rejects_invalid_numbers(): void
    {
        foreach (['', '12345', '7712345678', '601234567', '221991234567', 'abc'] as $bad) {
            $this->assertNull(Phone::normalize($bad), $bad);
        }
    }

    public function test_formats_for_display_and_tel_links(): void
    {
        $this->assertSame('77 123 45 67', Phone::format('221771234567'));
        $this->assertSame('tel:+221781560156', Phone::telLink('78 156 01 56'));
    }

    public function test_money_uses_non_breaking_spaces(): void
    {
        $this->assertSame("16\u{00A0}000", Money::format(16000));
        $this->assertSame("883\u{00A0}200\u{00A0}FCFA", Money::fcfa(883200));
        $this->assertSame('0', Money::format(0));
    }
}
