<?php

declare(strict_types=1);

namespace Tests\Shared\Infrastructure\Persistence\Migration;

use App\Shared\Infrastructure\Persistence\Migration\MigrationException;
use App\Shared\Infrastructure\Persistence\Migration\MigrationFile;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\Database\MigrationFolder;

#[CoversClass(MigrationFile::class)]
final class MigrationFileTest extends TestCase
{
    private MigrationFolder $folder;

    protected function setUp(): void
    {
        $this->folder = MigrationFolder::create();
    }

    protected function tearDown(): void
    {
        $this->folder->delete();
    }

    #[Test]
    public function it_takes_the_number_the_name_and_the_sql_from_the_file(): void
    {
        $file = MigrationFile::fromPath($this->folder->add('007_create_things.sql', "SELECT 1;\n"));

        self::assertSame('007', $file->number());
        self::assertSame('007_create_things.sql', $file->name());
        self::assertSame("SELECT 1;\n", $file->sql());
    }

    /** El valor esperado es el de `printf 'SELECT 1;' | sha256sum`, no otro hash() de PHP. */
    #[Test]
    public function the_checksum_is_the_sha256_of_the_content(): void
    {
        $file = MigrationFile::fromPath($this->folder->add('001_a.sql', 'SELECT 1;'));

        self::assertSame('17db4fd369edb9244b9f91d9aeed145c3d04ad8ba6e95d06247f07a63527d11a', $file->checksum());
    }

    /** Lo que se registra tiene que ser lo que se ejecutó, aunque alguien guarde el archivo entre medias. */
    #[Test]
    public function the_sql_and_the_checksum_do_not_change_if_the_file_changes_later(): void
    {
        $file = MigrationFile::fromPath($this->folder->add('001_a.sql', 'SELECT 1;'));
        $checksum = $file->checksum();

        $this->folder->add('001_a.sql', 'SELECT 2;');

        self::assertSame('SELECT 1;', $file->sql());
        self::assertSame($checksum, $file->checksum());
    }

    #[Test]
    #[DataProvider('invalidNames')]
    public function it_refuses_a_name_with_another_format_and_says_which(string $name): void
    {
        $path = $this->folder->add($name, 'SELECT 1;');

        $this->expectException(MigrationException::class);
        $this->expectExceptionMessage('"' . $name . '"');

        MigrationFile::fromPath($path);
    }

    /** @return array<string, array{string}> */
    public static function invalidNames(): array
    {
        return [
            'sin número' => ['create_users.sql'],
            'con dos cifras' => ['16_example.sql'],
            'con cuatro cifras' => ['0016_example.sql'],
            'sin descripción' => ['016_.sql'],
            'sin guion bajo' => ['016.sql'],
            'con guion en vez de guion bajo' => ['016-example.sql'],
            'con otra extensión' => ['016_example.txt'],
        ];
    }

    #[Test]
    public function it_refuses_a_file_that_does_not_exist(): void
    {
        $this->expectException(MigrationException::class);
        $this->expectExceptionMessage('No se pudo leer la migración');

        MigrationFile::fromPath($this->folder->path() . '/016_missing.sql');
    }
}
