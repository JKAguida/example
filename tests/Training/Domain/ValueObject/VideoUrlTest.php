<?php

declare(strict_types=1);

namespace Tests\Training\Domain\ValueObject;

use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Training\Domain\ValueObject\VideoUrl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * El enlace a un vídeo o GIF de la ejecución. La página lo pone en un <a href>, así que solo se acepta
 * https: ni http (sin cifrar), ni javascript: o data: (ejecutarían código en la página). Hasta 500
 * caracteres, con host y sin usuario ni contraseña dentro de la URL.
 */
#[CoversClass(VideoUrl::class)]
final class VideoUrlTest extends TestCase
{
    #[Test]
    #[DataProvider('validUrls')]
    public function it_accepts_an_https_url(string $url): void
    {
        self::assertSame($url, VideoUrl::create($url)->value());
    }

    /** @return array<string, array{string}> */
    public static function validUrls(): array
    {
        return [
            'YouTube'                => ['https://www.youtube.com/watch?v=abc123'],
            'un GIF'                 => ['https://example.com/gifs/press-banca.gif'],
            'con puerto y fragmento' => ['https://example.com:8443/v#t=30'],
        ];
    }

    #[Test]
    public function the_spaces_at_both_ends_are_not_kept(): void
    {
        self::assertSame('https://example.com/v', VideoUrl::create('  https://example.com/v ')->value());
    }

    #[Test]
    #[DataProvider('invalidUrls')]
    public function it_rejects_anything_that_is_not_a_plain_https_url(string $url): void
    {
        $this->expectException(InvalidInputException::class);

        VideoUrl::create($url);
    }

    /** @return array<string, array{string}> */
    public static function invalidUrls(): array
    {
        return [
            'vacío'                    => [''],
            'http'                     => ['http://example.com/v'],
            'javascript:'              => ['javascript:alert(1)'],
            'javascript: con barras'   => ['javascript://example.com/%0Aalert(1)'],
            'data:'                    => ['data:text/html,<script>alert(1)</script>'],
            'ftp'                      => ['ftp://example.com/v'],
            'sin esquema'              => ['www.youtube.com/watch?v=abc'],
            'esquema relativo'         => ['//example.com/v'],
            'sin host'                 => ['https:///v'],
            'con usuario y contraseña' => ['https://ana:secreto@example.com/v'],
            'con solo usuario'         => ['https://ana@example.com/v'],
            'con espacios dentro'      => ['https://example.com/mi video'],
            'con un salto de línea'    => ["https://example.com/v\nx"],
            'más de 500 caracteres'    => ['https://example.com/' . str_repeat('a', 481)],
            'HTTPS en mayúsculas'      => ['HTTPS://example.com/v'],
        ];
    }

    #[Test]
    public function exactly_500_characters_are_accepted(): void
    {
        $url = 'https://example.com/' . str_repeat('a', 480);

        self::assertSame(500, strlen(VideoUrl::create($url)->value()));
    }

    #[Test]
    public function an_absent_or_blank_value_means_no_link(): void
    {
        self::assertNull(VideoUrl::fromOptional(null));
        self::assertNull(VideoUrl::fromOptional(''));
        self::assertNull(VideoUrl::fromOptional('  '));
        self::assertSame('https://example.com/v', VideoUrl::fromOptional('https://example.com/v')?->value());
    }

    #[Test]
    public function an_optional_value_that_breaks_the_rule_is_still_client_input(): void
    {
        $this->expectException(InvalidInputException::class);

        VideoUrl::fromOptional('javascript:alert(1)');
    }

    #[Test]
    public function a_stored_value_loads_as_it_is_and_one_that_breaks_the_rule_is_corrupted_data(): void
    {
        self::assertSame('https://example.com/v', VideoUrl::fromString('https://example.com/v')->value());

        $this->expectException(CorruptedPersistedDataException::class);
        VideoUrl::fromString('javascript:alert(1)');
    }
}
