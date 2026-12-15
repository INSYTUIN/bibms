<?php

namespace Tests\Unit;

use App\RegistrationQrCode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RegistrationQrCodeTest extends TestCase
{
    #[DataProvider('registrationUrls')]
    public function test_registration_images_match_reference_qr_modules(string $host, int $size, string $referenceDigest): void
    {
        $url = 'https://'.$host.'/resident-register#register=RES-000123-0123456789ABCDEF01234567';
        $image = RegistrationQrCode::image($url);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $image);

        $svg = base64_decode(explode(',', $image, 2)[1], true);
        $quietZoneSize = $size + 8;
        $this->assertStringContainsString('viewBox="0 0 '.$quietZoneSize.' '.$quietZoneSize.'"', $svg);
        preg_match_all('/M(\d+) (\d+)h1v1h-1z/', $svg, $matches, PREG_SET_ORDER);
        $modules = str_repeat('0', $size * $size);
        foreach ($matches as [, $x, $y]) {
            $modules[((int) $y - 4) * $size + (int) $x - 4] = '1';
        }

        $this->assertSame($referenceDigest, hash('sha256', $modules));
    }

    public static function registrationUrls(): array
    {
        return [
            'ordinary hostname' => ['portal.example.org', 37, '1747ec1cfa10f8f570d0d6d2dc534a0dc75cecf2f8847b60cb8470d81ab4d313'],
            'long hostname' => [str_repeat('housing.', 10).'example.org', 49, 'e242ec17f1b2fd57ad0266a1fd6c4a4172eff274af6733e58962db5ee9eafc51'],
            'maximum-length hostname' => [str_repeat('housing.', 30).'example.org', 65, '4cf167ac1a3dff74bb487a73fa813c41cdea177e48313b5ad794fc7b709b8454'],
        ];
    }

    public function test_oversized_urls_leave_the_manual_registration_id_available(): void
    {
        $this->assertNull(RegistrationQrCode::image(str_repeat('a', 368)));
    }
}
