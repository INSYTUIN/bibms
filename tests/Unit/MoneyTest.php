<?php

namespace Tests\Unit;

use App\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    #[DataProvider('amounts')]
    public function test_peso_amounts_are_parsed_as_exact_integer_centavos(string $amount, int $expected): void
    {
        $this->assertSame($expected, Money::parse($amount));
    }

    public static function amounts(): array
    {
        return [
            'centavo' => ['0.01', 1], 'tenths' => ['0.1', 10], 'whole pesos' => ['123', 12300],
            'two decimals' => ['123.45', 12345], 'leading zeros' => ['0001.02', 102],
            'largest supported amount' => ['9999999999.99', 999999999999],
        ];
    }

    #[DataProvider('invalidAmounts')]
    public function test_invalid_or_ambiguous_amounts_are_rejected(string $amount): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::parse($amount);
    }

    public static function invalidAmounts(): array
    {
        return [
            'zero' => ['0'], 'zero cents' => ['0.00'], 'negative' => ['-1.00'],
            'exponent' => ['1e3'], 'comma' => ['1,000.00'], 'extra decimals' => ['1.005'],
            'trailing dot' => ['1.'], 'missing whole pesos' => ['.50'], 'empty' => [''],
            'over maximum' => ['10000000000.00'], 'non numeric' => ['abc'], 'plus sign' => ['+1'],
        ];
    }

    #[DataProvider('formattedAmounts')]
    public function test_formatting_preserves_centavos_without_float_arithmetic(int $cents, string $decimal, string $formatted): void
    {
        $this->assertSame($decimal, Money::decimal($cents));
        $this->assertSame($formatted, Money::format($cents));
    }

    public static function formattedAmounts(): array
    {
        return [
            'zero' => [0, '0.00', '₱0.00'], 'cent' => [1, '0.01', '₱0.01'],
            'negative cent' => [-1, '-0.01', '-₱0.01'], 'thousands' => [123456, '1234.56', '₱1,234.56'],
            'large' => [999999999999, '9999999999.99', '₱9,999,999,999.99'],
        ];
    }
}
