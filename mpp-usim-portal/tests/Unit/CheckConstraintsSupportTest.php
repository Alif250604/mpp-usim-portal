<?php

namespace Tests\Unit;

use App\Support\Database\CheckConstraints;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Review finding 4: the version/driver rule, without needing every server installed. */
class CheckConstraintsSupportTest extends TestCase
{
    public static function cases(): array
    {
        return [
            'tested engine: XAMPP MariaDB 10.4.32' => ['mariadb', '10.4.32-MariaDB', true],
            'MariaDB at the minimum' => ['mariadb', '10.2.1-MariaDB', true],
            'MariaDB 10.1 (no CHECK)' => ['mariadb', '10.1.48-MariaDB', false],
            'MySQL 8.0.16 (first that enforces)' => ['mysql', '8.0.16', true],
            'MySQL 8.0.15 (parses but ignores CHECK)' => ['mysql', '8.0.15', false],
            'MySQL 5.7' => ['mysql', '5.7.44-log', false],
            'mariadb driver on a MySQL server' => ['mariadb', '8.0.36', false],
            'mysql driver on a MariaDB server' => ['mysql', '10.4.32-MariaDB', false],
            'SQLite' => ['sqlite', '3.45.0', false],
            'unreadable version' => ['mariadb', 'unknown', false],
        ];
    }

    #[DataProvider('cases')]
    public function test_support_rule(string $driver, string $version, bool $supported): void
    {
        $problem = CheckConstraints::problemFor($driver, $version);

        $supported ? $this->assertNull($problem) : $this->assertNotNull($problem);
    }
}
