<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Database\Migrator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\NullOutput;

final class MigratorSchemaTest extends TestCase
{
    /** @return array<string,mixed> Phinx-Umgebung "app" */
    private function umgebung(?string $pgSchema): array
    {
        $db = new class ('sqlite::memory:') extends \PDO {
            #[\ReturnTypeWillChange]
            public function getAttribute(int $attribute): mixed
            {
                return $attribute === \PDO::ATTR_DRIVER_NAME ? 'pgsql' : parent::getAttribute($attribute);
            }

            #[\ReturnTypeWillChange]
            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false
            {
                return parent::query("SELECT 'bk_test'");
            }
        };
        $m = new \ReflectionMethod(Migrator::class, 'manager');
        $manager = $m->invoke(null, $db, new NullOutput(), $pgSchema);
        $env = $manager->getConfig()->getEnvironment('app');
        $this->assertIsArray($env);
        return $env;
    }

    public function testLiveMigrationSetztKeinSchema(): void
    {
        $this->assertArrayNotHasKey('schema', $this->umgebung(null));
    }

    public function testProbeSetztSchema(): void
    {
        $this->assertSame('bk_probe_1', $this->umgebung('bk_probe_1')['schema'] ?? null);
    }
}
