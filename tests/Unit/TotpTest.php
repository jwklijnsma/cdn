<?php

namespace Tests\Unit;

use App\Services\Totp;
use PHPUnit\Framework\TestCase;

class TotpTest extends TestCase
{
    /** RFC 6238 appendix B, SHA-1: the last six digits of the 8-digit test values. */
    public function test_rfc_vectors(): void
    {
        $secret = Totp::base32Encode('12345678901234567890');
        $this->assertSame('287082', Totp::code($secret, Totp::step(59)));
        $this->assertSame('081804', Totp::code($secret, Totp::step(1111111109)));
        $this->assertSame('005924', Totp::code($secret, Totp::step(1234567890)));
    }

    public function test_base32_round_trip(): void
    {
        $this->assertSame('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', Totp::base32Encode('12345678901234567890'));
        $this->assertSame('12345678901234567890', Totp::base32Decode('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'));
        $this->assertSame(32, strlen(Totp::generateSecret()));
    }

    public function test_verify_accepts_the_neighbouring_steps_only(): void
    {
        $secret = Totp::generateSecret();
        $now = 1_700_000_000;
        $step = Totp::step($now);
        $this->assertSame($step, Totp::verify($secret, Totp::code($secret, $step), time: $now));
        $this->assertSame($step - 1, Totp::verify($secret, Totp::code($secret, $step - 1), time: $now));
        $this->assertNull(Totp::verify($secret, Totp::code($secret, $step - 2), time: $now));
        $this->assertNull(Totp::verify($secret, 'abcdef', time: $now));
        $this->assertNull(Totp::verify($secret, '12345', time: $now));
    }

    public function test_a_code_cannot_be_used_twice(): void
    {
        $secret = Totp::generateSecret();
        $now = 1_700_000_000;
        $code = Totp::code($secret, Totp::step($now));
        $step = Totp::verify($secret, $code, time: $now);
        $this->assertNull(Totp::verify($secret, $code, $step, time: $now));
    }

    public function test_uri(): void
    {
        $this->assertSame(
            'otpauth://totp/CDN%20Control:jan%40example.com?secret=ABC&issuer=CDN%20Control&algorithm=SHA1&digits=6&period=30',
            Totp::uri('CDN Control', 'jan@example.com', 'ABC'),
        );
    }
}
