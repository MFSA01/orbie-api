<?php

namespace Tests\Unit;

use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Thumbnails\ThumbnailDecoder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Images;

class ThumbnailDecoderTest extends TestCase
{
    use Images;

    public function test_it_accepts_png_and_webp_with_or_without_a_data_url(): void
    {
        $decoder = new ThumbnailDecoder;

        $this->assertSame('png', $decoder->decode(base64_encode(self::png()))->extension);
        $this->assertSame('png', $decoder->decode('data:image/png;base64,'.base64_encode(self::png()))->extension);
        $this->assertSame('webp', $decoder->decode('data:image/webp;base64,'.base64_encode(self::webp()))->extension);
    }

    public function test_the_type_comes_from_the_bytes(): void
    {
        $this->assertSame('webp', (new ThumbnailDecoder)->decode('data:image/png;base64,'.base64_encode(self::webp()))->extension);
    }

    public function test_the_size_limit_is_exact(): void
    {
        $exact = self::pngOfSize(262_144);
        $this->assertSame($exact, (new ThumbnailDecoder)->decode(base64_encode($exact))->bytes);

        $this->assertRejected(ErrorCode::ThumbnailTooLarge, base64_encode(self::pngOfSize(262_145)));
        $this->assertRejected(ErrorCode::ThumbnailTooLarge, base64_encode(self::pngOfSize(2_000_000)));
    }

    #[DataProvider('invalid')]
    public function test_it_rejects_other_input(mixed $value): void
    {
        $this->assertRejected(ErrorCode::ThumbnailInvalid, $value);
    }

    public static function invalid(): array
    {
        ob_start();
        imagegif(imagecreatetruecolor(4, 4));
        $gif = ob_get_clean();
        $png = self::png();
        $header = substr($png, 0, 33);

        return [
            'empty' => [''],
            'number' => [5],
            'not base64' => ['data:image/png;base64,***'],
            'text labelled png' => ['data:image/png;base64,'.base64_encode('hello')],
            'gif' => [base64_encode($gif)],
            'svg' => [base64_encode('<svg xmlns="http://www.w3.org/2000/svg"/>')],
            'png signature only' => [base64_encode("\x89PNG\r\n\x1a\n")],
            'png header followed by html' => [base64_encode($header.'<script>alert(1)</script>')],
            'png header followed by noise' => [base64_encode($header.str_repeat("\x5a\x13", 100_000))],
            'png with a wrong checksum' => [base64_encode(substr($png, 0, 29).'AAAA'.substr($png, 33))],
            'truncated png' => [base64_encode(substr(self::png(64), 0, -30))],
            'truncated webp' => [base64_encode(substr(self::webp(), 0, 30))],
            'too many pixels' => [base64_encode(self::png(2049))],
        ];
    }

    private function assertRejected(ErrorCode $code, mixed $value): void
    {
        try {
            (new ThumbnailDecoder)->decode($value);
            $this->fail('Expected the thumbnail to be rejected.');
        } catch (ApiException $e) {
            $this->assertSame($code, $e->errorCode);
        }
    }
}
