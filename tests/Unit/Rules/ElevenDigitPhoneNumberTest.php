<?php

namespace Tests\Unit\Rules;

use App\Rules\ElevenDigitPhoneNumber;
use PHPUnit\Framework\TestCase;

class ElevenDigitPhoneNumberTest extends TestCase
{
    public function test_it_accepts_exactly_eleven_digits(): void
    {
        $this->assertNull($this->validate('08012345678'));
    }

    public function test_it_rejects_ten_digits(): void
    {
        $this->assertNotNull($this->validate('0801234567'));
    }

    public function test_it_rejects_twelve_digits(): void
    {
        $this->assertNotNull($this->validate('080123456789'));
    }

    public function test_it_rejects_letters_and_symbols(): void
    {
        $this->assertNotNull($this->validate('0801234567a'));
        $this->assertNotNull($this->validate('+2348012345678'));
        $this->assertNotNull($this->validate('080-1234-5678'));
    }

    private function validate(mixed $value): ?string
    {
        $failure = null;

        (new ElevenDigitPhoneNumber)->validate(
            'phone',
            $value,
            function (string $message) use (&$failure): void {
                $failure = $message;
            },
        );

        return $failure;
    }
}
