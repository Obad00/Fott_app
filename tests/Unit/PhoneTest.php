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
            'indicatif +221' => ['+221 78 156 01 56', '221781560156'],
            'indicatif 00221' => ['00221 76 000 00 01', '221760000001'],
            'indicatif 221 sans +' => ['221 75 123 45 67', '221751234567'],
            'déjà normalisé' => ['221701234567', '221701234567'],
            'préfixe 71' => ['71 123 45 67', '221711234567'],
            'tirets et points' => ['77-123.45.67', '221771234567'],
            'espaces autour' => ['  70 000 00 00  ', '221700000000'],
        ];
    }

    #[DataProvider('validNumbers')]
    public function test_normalizes_senegalese_mobile_numbers(string $input, string $expected): void
    {
        $this->assertSame($expected, Phone::normalize($input));
    }

    public function test_every_listed_mobile_prefix_is_accepted(): void
    {
        $this->assertSame(['70', '71', '75', '76', '77', '78'], Phone::MOBILE_PREFIXES);
        foreach (Phone::MOBILE_PREFIXES as $prefix) {
            $this->assertSame('221'.$prefix.'1234567', Phone::normalize($prefix.' 123 45 67'));
        }
    }

    public static function invalidNumbers(): array
    {
        return [
            'vide' => [''],
            'trop court' => ['77 123 45'],
            'trop long' => ['77 123 45 678'],
            'fixe 33' => ['33 820 00 00'],
            'préfixe 72' => ['72 123 45 67'],
            'préfixe 60' => ['60 123 45 67'],
            'autre pays' => ['+33 6 12 34 56 78'],
            'indicatif seul' => ['+221'],
            'lettres' => ['abc'],
        ];
    }

    #[DataProvider('invalidNumbers')]
    public function test_rejects_invalid_numbers(string $input): void
    {
        $this->assertNull(Phone::normalize($input));
        $this->assertFalse(Phone::isValid($input));
    }

    public function test_formats_for_display_and_links(): void
    {
        $this->assertSame('77 123 45 67', Phone::format('221771234567'));
        $this->assertSame('77 123 45 67', Phone::format('+221 77 123 45 67'));
        $this->assertSame('tel:+221781560156', Phone::telLink('78 156 01 56'));
        $this->assertSame('https://wa.me/221781560156', Phone::whatsappLink('78 156 01 56'));
    }

    public function test_money_uses_non_breaking_spaces(): void
    {
        $this->assertSame("16\u{00A0}000", Money::format(16000));
        $this->assertSame("883\u{00A0}200\u{00A0}FCFA", Money::fcfa(883200));
        $this->assertSame('0', Money::format(0));
    }
}
