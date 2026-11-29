<?php

declare(strict_types=1);

namespace Maatify\I18n\Tests\Integration;

use Maatify\I18n\Tests\Support\MysqlIntegrationTestCase;
use Maatify\I18n\Tests\Support\MysqlTestEnvironment;
use PDO;
use PDOException;

final class ExactLanguageWritesMigrationTest extends MysqlIntegrationTestCase
{
    public function testUpgradeRejectsInvalidLegacyCodesBeforeDdlAndPreservesValidRows(): void
    {
        $pdo = $this->pdo();
        $root = dirname(__DIR__, 2);
        $legacy = file_get_contents($root . '/tests/Fixtures/Schema/schema.pre-s1.i18n.sql');
        $translationType = file_get_contents($root . '/schema/migrations/2026-10-02-translation-type.sql');
        $migration = file_get_contents($root . '/schema/migrations/2026-11-18-exact-language-writes.sql');
        self::assertIsString($legacy);
        self::assertIsString($translationType);
        self::assertIsString($migration);

        $pdo->exec('DROP TABLE maa_i18n_language_write_locks');
        $pdo->exec($legacy);
        $pdo->exec($translationType);
        $pdo->exec("INSERT INTO maa_i18n_scopes (code, name) VALUES ('ct', 'Core')");
        $pdo->exec("INSERT INTO maa_i18n_domains (code, name, sort_order) VALUES ('home', 'Home', 1), ('next', 'Next', 1)");
        $pdo->exec("INSERT INTO maa_i18n_keys (id, scope, domain, key_part) VALUES (1, 'ct', 'home', 'legacy')");
        $pdo->exec(
            "INSERT INTO maa_i18n_translations (id, key_id, language_code, value, type)
             VALUES (1, 1, 'ar', 'Original value', 'client.text'),
                    (2, 1, CONVERT(0xC2A0 USING utf8mb4), 'Invalid legacy code', NULL)",
        );

        try {
            $pdo->exec($migration);
            self::fail('The upgrade must stop before modifying an invalid legacy schema.');
        } catch (PDOException $failure) {
            self::assertSame(3819, $failure->errorInfo[1] ?? null);
        }

        self::assertSame('utf8mb4_bin', $this->languageCollation());
        self::assertSame(0, $this->scalarInt(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
             AND TABLE_NAME = 'maa_i18n_language_write_locks'",
        ));
        self::assertSame(2, $this->scalarInt('SELECT COUNT(*) FROM maa_i18n_translations'));

        // Apply an explicit Host data decision before retrying the schema upgrade.
        $pdo->exec("UPDATE maa_i18n_translations SET language_code = 'retained' WHERE id = 2");
        $pdo->exec("UPDATE maa_i18n_scopes SET is_active = 2 WHERE code = 'ct'");
        try {
            $pdo->exec($migration);
            self::fail('Invalid legacy activity must stop the upgrade before persistent DDL.');
        } catch (PDOException $failure) {
            self::assertSame(3819, $failure->errorInfo[1] ?? null);
            self::assertStringContainsString('chk_i18n_upgrade_requires_valid_active_flags', $failure->getMessage());
        }

        self::assertSame('utf8mb4_bin', $this->languageCollation());
        $pdo->exec("UPDATE maa_i18n_scopes SET is_active = 0 WHERE code = 'ct'");
        $pdo->exec($migration);
        $pdo->exec($migration);
        self::assertSame(2, $this->scalarInt(
            "SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
             WHERE TABLE_SCHEMA = DATABASE()
               AND CONSTRAINT_NAME IN ('chk_maa_i18n_scopes_active', 'chk_maa_i18n_domains_active')",
        ));
        self::assertSame(1, $this->scalarInt("SELECT sort_order FROM maa_i18n_domains WHERE code = 'home'"));
        self::assertSame(2, $this->scalarInt("SELECT sort_order FROM maa_i18n_domains WHERE code = 'next'"));
        self::assertSame(0, $this->scalarInt("SELECT sort_order FROM maa_i18n_scopes WHERE code = 'ct'"));
        self::assertSame(0, $this->scalarInt("SELECT is_active FROM maa_i18n_scopes WHERE code = 'ct'"));
        $pdo->exec("UPDATE maa_i18n_scopes SET is_active = 1 WHERE code = 'ct'");

        self::assertSame('utf8mb4_0900_bin', $this->languageCollation());
        self::assertSame(2, $this->scalarInt('SELECT COUNT(*) FROM maa_i18n_translations'));
        $stored = $this->translations->getByLanguageAndKey('ar', 1);
        self::assertNotNull($stored);
        self::assertSame(1, $stored->id);
        self::assertSame('Original value', $stored->value);
        self::assertSame('client.text', $stored->type);

        $this->upsert('ar ', 1, 'Distinct exact code', null);
        self::assertSame('Original value', $this->reader->getValue('ar', 'ct', 'home', 'legacy'));
        self::assertSame('Distinct exact code', $this->reader->getValue('ar ', 'ct', 'home', 'legacy'));
    }

    public function testPublishedRc2UpgradePreservesBytesAndResumesAfterCommittedDdl(): void
    {
        $root = dirname(__DIR__, 2);
        $legacy = $root . '/tests/Fixtures/Schema/schema.rc2.i18n.sql';
        self::assertSame('47f2f37290399f8f69ac111ddb282db13061cb37cd7aec197e63efd6760821cc', hash_file('sha256', $legacy));
        $migration = file_get_contents($root . '/schema/migrations/2026-11-18-exact-language-writes.sql');
        self::assertIsString($migration);

        $pdo = $this->pdo();
        $schema = MysqlTestEnvironment::randomSchemaName('published_rc2');
        $pdo->exec('CREATE DATABASE `' . $schema . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        try {
            $pdo->exec('USE `' . $schema . '`');
            $pdo->exec((string) file_get_contents($legacy));
            $pdo->exec("INSERT INTO maa_i18n_scopes (code, name, sort_order) VALUES ('ct', 'Core', 3), ('rt', 'Other', 3)");
            $pdo->exec("INSERT INTO maa_i18n_domains (code, name, sort_order) VALUES ('home', 'Home', 4), ('next', 'Next', 4)");
            $pdo->exec("INSERT INTO maa_i18n_domain_scopes (scope_code, domain_code) VALUES ('ct', 'home')");
            $pdo->exec("INSERT INTO maa_i18n_keys (id, scope, domain, key_part) VALUES (1, 'ct', 'home', 'legacy')");
            $pdo->exec(
                "INSERT INTO maa_i18n_translations (id, key_id, language_code, value, type, created_at, updated_at)
                 VALUES (1, 1, 'ar ', 'Opaque value  ', 'client.text ', '2026-01-02 03:04:05', '2026-02-03 04:05:06'),
                        (2, 1, 'AR', '', NULL, '2026-01-02 03:04:05', NULL),
                        (3, 1, NULL, 'Neutral', 'client.text', '2026-01-02 03:04:05', NULL),
                        (4, 1, CONVERT(0x00C2A0 USING utf8mb4), 'Legacy mixed code', NULL, '2026-01-02 03:04:05', NULL)",
            );
            $pdo->exec(
                "INSERT INTO maa_i18n_domain_language_summary
                    (scope, domain, language_code, total_keys, translated_count, missing_count, updated_at)
                 VALUES ('ct', 'home', 'ar ', 1, 1, 0, '2026-01-01 00:00:00'),
                        ('ct', 'home', CONVERT(0x00C2A0 USING utf8mb4), 1, 1, 0, '2026-01-01 00:00:00')",
            );
            $pdo->exec('INSERT INTO maa_i18n_key_stats (key_id, translated_count) VALUES (1, 4)');

            $translationBytes = 'SELECT id, key_id, HEX(language_code), HEX(value), HEX(type), created_at, updated_at
                                 FROM maa_i18n_translations ORDER BY id';
            $summaryBytes = 'SELECT id, scope, domain, HEX(language_code), total_keys, translated_count, missing_count,
                                    updated_at FROM maa_i18n_domain_language_summary ORDER BY id';
            $statBytes = 'SELECT id, key_id, translated_count, updated_at FROM maa_i18n_key_stats ORDER BY id';
            $before = $this->snapshot($pdo, $translationBytes, $summaryBytes, $statBytes);
            $preflight = [
                ["UPDATE maa_i18n_translations SET language_code = CONVERT(0xC2A0 USING utf8mb4) WHERE id = 1",
                    "UPDATE maa_i18n_translations SET language_code = 'ar ', updated_at = '2026-02-03 04:05:06' WHERE id = 1",
                    'chk_i18n_language_upgrade_requires_valid_codes'],
                ["UPDATE maa_i18n_translations SET language_code = CONVERT(CHAR(0) USING utf8mb4) WHERE id = 1",
                    "UPDATE maa_i18n_translations SET language_code = 'ar ', updated_at = '2026-02-03 04:05:06' WHERE id = 1",
                    'chk_i18n_language_upgrade_requires_valid_codes'],
                ["UPDATE maa_i18n_domain_language_summary SET language_code = CONVERT(0xC285 USING utf8mb4) WHERE id = 1",
                    "UPDATE maa_i18n_domain_language_summary SET language_code = 'ar ', updated_at = '2026-01-01 00:00:00' WHERE id = 1",
                    'chk_i18n_language_upgrade_requires_valid_codes'],
                ["UPDATE maa_i18n_domain_language_summary SET language_code = CONVERT(0x002009 USING utf8mb4) WHERE id = 1",
                    "UPDATE maa_i18n_domain_language_summary SET language_code = 'ar ', updated_at = '2026-01-01 00:00:00' WHERE id = 1",
                    'chk_i18n_language_upgrade_requires_valid_codes'],
                ["UPDATE maa_i18n_scopes SET is_active = 2 WHERE code = 'ct'",
                    "UPDATE maa_i18n_scopes SET is_active = 1 WHERE code = 'ct'",
                    'chk_i18n_upgrade_requires_valid_active_flags'],
                ["UPDATE maa_i18n_domains SET is_active = 2 WHERE code = 'home'",
                    "UPDATE maa_i18n_domains SET is_active = 1 WHERE code = 'home'",
                    'chk_i18n_upgrade_requires_valid_active_flags'],
            ];
            foreach ($preflight as [$invalid, $restore, $constraint]) {
                $pdo->exec($invalid);
                $this->assertMysqlFailure($pdo, $migration, 3819, $constraint);
                self::assertSame('utf8mb4_bin', $this->languageCollation());
                self::assertSame('utf8mb4_bin', $this->languageCollation('maa_i18n_domain_language_summary'));
                self::assertSame(0, $this->lockTableCount());
                self::assertSame(0, $this->activeCheckCount());
                self::assertSame(2, $this->scalarInt('SELECT COUNT(*) FROM maa_i18n_domains WHERE sort_order = 4'));
                $pdo->exec($restore);
            }
            self::assertSame($before, $this->snapshot($pdo, $translationBytes, $summaryBytes, $statBytes));

            $secondAlter = strpos($migration, 'ALTER TABLE maa_i18n_domain_language_summary');
            self::assertNotFalse($secondAlter);
            $interrupted = substr($migration, 0, $secondAlter)
                . "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'F4 simulated interruption';";
            $this->assertMysqlFailure($pdo, $interrupted, 1644, 'F4 simulated interruption');
            self::assertSame('utf8mb4_0900_bin', $this->languageCollation());
            self::assertSame('utf8mb4_bin', $this->languageCollation('maa_i18n_domain_language_summary'));
            self::assertSame(0, $this->lockTableCount());
            self::assertSame($before, $this->snapshot($pdo, $translationBytes, $summaryBytes, $statBytes));

            $credentials = MysqlTestEnvironment::credentials();
            self::assertNotNull($credentials);
            $resumed = MysqlTestEnvironment::connect($credentials);
            $resumed->exec('USE `' . $schema . '`');
            $resumed->exec($migration);
            $resumed->exec($migration);
            self::assertSame('utf8mb4_0900_bin', $this->languageCollation('maa_i18n_domain_language_summary'));
            self::assertSame(1, $this->lockTableCount());
            self::assertSame(2, $this->activeCheckCount());
            self::assertSame(1, $this->scalarInt("SELECT sort_order FROM maa_i18n_domains WHERE code = 'home'"));
            self::assertSame(2, $this->scalarInt("SELECT sort_order FROM maa_i18n_domains WHERE code = 'next'"));
            self::assertSame(1, $this->scalarInt("SELECT sort_order FROM maa_i18n_scopes WHERE code = 'ct'"));
            self::assertSame(2, $this->scalarInt("SELECT sort_order FROM maa_i18n_scopes WHERE code = 'rt'"));
            self::assertSame($before, $this->snapshot($pdo, $translationBytes, $summaryBytes, $statBytes));

            $this->rebuilder->fullRebuild();
            self::assertSame($before[0], $this->snapshot($pdo, $translationBytes)[0]);
            self::assertSame(4, $this->scalarInt('SELECT translated_count FROM maa_i18n_key_stats WHERE key_id = 1'));
            $this->upsert('ar', 1, 'Without trailing space', null);
            self::assertSame('Opaque value  ', $this->reader->getValue('ar ', 'ct', 'home', 'legacy'));
            self::assertSame('Without trailing space', $this->reader->getValue('ar', 'ct', 'home', 'legacy'));
            self::assertSame('', $this->reader->getValue('AR', 'ct', 'home', 'legacy'));
            self::assertSame('Neutral', $this->reader->getValue(null, 'ct', 'home', 'legacy'));
            self::assertSame('Legacy mixed code', $this->reader->getValue("\0\u{00A0}", 'ct', 'home', 'legacy'));
        } finally {
            $pdo->exec('USE `' . self::schemaName() . '`');
            $pdo->exec('DROP DATABASE `' . $schema . '`');
        }
    }

    private function assertMysqlFailure(PDO $pdo, string $sql, int $error, string $message): void
    {
        try {
            $pdo->exec($sql);
            self::fail('Expected the migration to stop.');
        } catch (PDOException $failure) {
            self::assertSame($error, $failure->errorInfo[1] ?? null);
            self::assertStringContainsString($message, $failure->getMessage());
        }
    }

    /** @return list<string> */
    private function snapshot(PDO $pdo, string ...$queries): array
    {
        $result = [];
        foreach ($queries as $query) {
            $statement = $pdo->query($query);
            self::assertNotFalse($statement);
            $result[] = serialize($statement->fetchAll(PDO::FETCH_ASSOC));
        }

        return $result;
    }

    private function lockTableCount(): int
    {
        return $this->scalarInt(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
             AND TABLE_NAME = 'maa_i18n_language_write_locks'",
        );
    }

    private function activeCheckCount(): int
    {
        return $this->scalarInt(
            "SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE()
             AND CONSTRAINT_NAME IN ('chk_maa_i18n_scopes_active', 'chk_maa_i18n_domains_active')",
        );
    }

    private function languageCollation(string $table = 'maa_i18n_translations'): string
    {
        $statement = $this->pdo()->query(
            "SELECT COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
             AND TABLE_NAME = '$table' AND COLUMN_NAME = 'language_code_identity'",
        );
        self::assertNotFalse($statement);
        $collation = $statement->fetchColumn();
        self::assertIsString($collation);

        return $collation;
    }
}
