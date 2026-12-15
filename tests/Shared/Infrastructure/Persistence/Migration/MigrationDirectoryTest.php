<?php

declare(strict_types=1);

namespace Tests\Shared\Infrastructure\Persistence\Migration;

use App\Shared\Infrastructure\Persistence\Migration\MigrationDirectory;
use App\Shared\Infrastructure\Persistence\Migration\MigrationException;
use App\Shared\Infrastructure\Persistence\Migration\MigrationFile;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Database\MigrationFolder;

#[CoversClass(MigrationDirectory::class)]
#[UsesClass(MigrationFile::class)]
final class MigrationDirectoryTest extends TestCase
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

    /** Las del proyecto. Solo se miran las quince primeras: añadir la 016 no tiene que romper este test. */
    #[Test]
    public function it_lists_the_migrations_of_the_project_in_order(): void
    {
        $files = (new MigrationDirectory(dirname(__DIR__, 5) . '/database/migrations'))->files();

        self::assertSame(
            ['001', '002', '003', '004', '005', '006', '007', '008', '009', '010', '011', '012', '013', '014', '015'],
            array_slice(self::numbers($files), 0, 15),
        );
        self::assertSame('001_create_users_table.sql', $files[0]->name());
    }

    #[Test]
    public function the_order_is_the_one_of_the_numbers_and_not_the_one_they_were_created_in(): void
    {
        $this->folder->add('100_a.sql');
        $this->folder->add('020_b.sql');
        $this->folder->add('003_z.sql');

        self::assertSame(['003', '020', '100'], self::numbers($this->directory()->files()));
    }

    #[Test]
    public function it_ignores_what_is_not_an_sql_file(): void
    {
        $this->folder->add('001_a.sql');
        $this->folder->add('README.md');
        $this->folder->add('002_b.sql.bak');

        self::assertSame(['001'], self::numbers($this->directory()->files()));
    }

    /** Ignorarlo en silencio dejaría una migración sin aplicar sin que nadie se entere. */
    #[Test]
    public function an_sql_file_with_a_wrong_name_is_an_error_that_names_it(): void
    {
        $this->folder->add('001_a.sql');
        $this->folder->add('users.sql');

        $this->expectException(MigrationException::class);
        $this->expectExceptionMessage('"users.sql"');

        $this->directory()->files();
    }

    #[Test]
    public function two_files_with_the_same_number_are_an_error_that_names_both(): void
    {
        $this->folder->add('001_a.sql');
        $this->folder->add('002_b.sql');
        $this->folder->add('002_c.sql');

        $this->expectException(MigrationException::class);
        $this->expectExceptionMessage('"002_b.sql" y "002_c.sql"');

        $this->directory()->files();
    }

    #[Test]
    public function a_folder_without_migrations_is_an_error(): void
    {
        $this->folder->add('README.md');

        $this->expectException(MigrationException::class);
        $this->expectExceptionMessage('No hay ninguna migración');

        $this->directory()->files();
    }

    #[Test]
    public function a_folder_that_does_not_exist_is_an_error(): void
    {
        $this->expectException(MigrationException::class);
        $this->expectExceptionMessage('No se pudo leer la carpeta de migraciones');

        (new MigrationDirectory($this->folder->path() . '/missing'))->files();
    }

    private function directory(): MigrationDirectory
    {
        return new MigrationDirectory($this->folder->path());
    }

    /**
     * @param list<MigrationFile> $files
     *
     * @return list<string>
     */
    private static function numbers(array $files): array
    {
        return array_map(static fn(MigrationFile $file): string => $file->number(), $files);
    }
}
