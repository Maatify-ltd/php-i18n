<?php

declare(strict_types=1);

namespace Maatify\I18n\Tests\Integration;

use DateTimeImmutable;
use DateTimeZone;
use JsonException;
use Maatify\I18n\Exception\I18nInvalidArgumentException;
use Maatify\I18n\Exception\I18nStorageException;
use Maatify\I18n\Repository\Mysql\MysqlTranslationKeyPreviewRepository;
use Maatify\I18n\ValueObject\PreviewTarget;
use Maatify\I18n\Management\Service\TranslationKeyPreviewService;
use Maatify\I18n\Tests\Support\MysqlIntegrationTestCase;
use Maatify\I18n\Tests\Support\PreviewTestClock;
use PHPUnit\Framework\Attributes\DataProvider;

final class TranslationKeyPreviewTest extends MysqlIntegrationTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $sql = file_get_contents(dirname(__DIR__, 2) . '/schema/translation-key-preview.sql');
        self::assertIsString($sql);
        self::$pdo?->exec($sql);
        self::$pdo?->exec($sql);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo()->exec('TRUNCATE TABLE maa_i18n_translation_key_previews');
    }

    public function testRoundTripWithExactTargetsAndExpiry(): void
    {
        $clock = new PreviewTestClock();
        $service = new TranslationKeyPreviewService(new MysqlTranslationKeyPreviewRepository($this->pdo()), $clock);
        $expiry = $clock->now()->modify('+10 minutes');
        $created = $service->activate([
            new PreviewTarget('web', 'account', 'profile.name'),
            new PreviewTarget('web', 'checkout', 'one'),
            new PreviewTarget('web', 'checkout'),
            new PreviewTarget('web', 'checkout', 'two'),
        ], $expiry);

        $preview = $service->getActive($created->id);
        self::assertNotNull($preview);
        self::assertEquals($created->expiresAt, $preview->expiresAt);
        self::assertSame('UTC', $preview->expiresAt->getTimezone()->getName());
        self::assertSame('web.checkout.missing', $preview->labelFor('web', 'checkout', 'missing'));
        self::assertNull($preview->labelFor('other', 'checkout', 'missing'));
        self::assertNull($preview->labelFor('web', 'Checkout', 'missing'));
        self::assertNull($preview->labelFor('web', 'account', 'Profile.name'));
        self::assertSame(
            ['profile.name' => 'web.account.profile.name', 'cancel' => '', 'other' => 'Other'],
            $preview->applyToDomain('web', 'account', ['profile.name' => 'Name', 'cancel' => '', 'other' => 'Other']),
        );

        $clock->instant = $expiry;
        self::assertNull($service->getActive($created->id));
        self::assertSame(1, $service->purgeExpired());
        self::assertFalse($service->deactivate($created->id));
    }

    public function testDeactivationAndRollbackAreOwnedByTheHost(): void
    {
        $clock = new PreviewTestClock();
        $pdo = $this->pdo();
        $service = new TranslationKeyPreviewService(pdo: $pdo, clock: $clock);
        $targets = [new PreviewTarget('web', 'checkout')];
        $expiresAt = $clock->now()->modify('+5 minutes');
        $saved = $service->activate($targets, $expiresAt);

        $pdo->beginTransaction();
        try {
            $temporary = $service->activate($targets, $expiresAt);
            self::assertTrue($service->deactivate($saved->id));
            self::assertNull($service->getActive($saved->id));
            self::assertTrue($pdo->inTransaction());
        } finally {
            $pdo->rollBack();
        }

        self::assertNull($service->getActive($temporary->id));
        self::assertNotNull($service->getActive($saved->id));
        self::assertTrue($service->deactivate($saved->id));
        self::assertFalse($service->deactivate($saved->id));
        self::assertNull($service->getActive($saved->id));
    }

    public function testGeneratedIdOverflowLeavesNoPreviewAndPreservesTheOuterTransaction(): void
    {
        $pdo = $this->pdo();
        $outsideRange = PHP_INT_SIZE === 8 ? '9223372036854775808' : '2147483648';
        $pdo->exec('ALTER TABLE maa_i18n_translation_key_previews AUTO_INCREMENT = ' . $outsideRange);

        $clock = new PreviewTestClock();
        $service = new TranslationKeyPreviewService(new MysqlTranslationKeyPreviewRepository($pdo), $clock);
        $expiresAt = $clock->now()->modify('+5 minutes');

        foreach ([false, true] as $outer) {
            if ($outer) {
                $pdo->beginTransaction();
                $pdo->exec("INSERT INTO maa_i18n_scopes (code, name) VALUES ('kept', 'Kept')");
            }

            try {
                try {
                    $service->activate([new PreviewTarget('web', 'home')], $expiresAt);
                    self::fail('Expected an unrepresentable preview identity to fail.');
                } catch (I18nStorageException $failure) {
                    self::assertSame('I18n storage failure (preview.activate:lastInsertId).', $failure->getMessage());
                }

                self::assertSame($outer, $pdo->inTransaction());
                if ($outer) {
                    self::assertTrue($pdo->commit());
                }
                self::assertSame(0, $this->scalarInt('SELECT COUNT(*) FROM maa_i18n_translation_key_previews'));
            } finally {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
            }
        }

        self::assertSame(1, $this->scalarInt("SELECT COUNT(*) FROM maa_i18n_scopes WHERE code = 'kept'"));
    }

    public function testDirectRepositoryInsertStoresTheSuppliedInstantInUtc(): void
    {
        $repository = new MysqlTranslationKeyPreviewRepository($this->pdo());
        $deadline = new DateTimeImmutable('2030-01-01 12:00:00.250000', new DateTimeZone('+02:00'));

        $created = $repository->insert([new PreviewTarget('web', 'home')], $deadline);

        $stored = $this->pdo()->query('SELECT expires_at FROM maa_i18n_translation_key_previews WHERE id = ' . $created->id);
        self::assertNotFalse($stored);
        self::assertSame('2030-01-01 10:00:00.250000', $stored->fetchColumn());
        self::assertSame('UTC', $created->expiresAt->getTimezone()->getName());
        self::assertEquals($deadline, $created->expiresAt);

        $utc = new DateTimeZone('UTC');
        $active = $repository->getActive($created->id, new DateTimeImmutable('2030-01-01 09:59:59', $utc));
        self::assertNotNull($active);
        self::assertEquals($created->expiresAt, $active->expiresAt);
        self::assertNull($repository->getActive($created->id, new DateTimeImmutable('2030-01-01 11:00:00', $utc)));
    }

    /**
     * @return iterable<string, array{string, class-string<\Throwable>}>
     */
    public static function invalidStoredTargets(): iterable
    {
        yield 'malformed JSON' => ['{"targets":', JsonException::class];
        yield 'rejected target' => ['[["web", "", null]]', I18nInvalidArgumentException::class];
    }

    /**
     * @param class-string<\Throwable> $cause
     */
    #[DataProvider('invalidStoredTargets')]
    public function testInvalidStoredTargetsRetainTheCause(string $targets, string $cause): void
    {
        $repository = new MysqlTranslationKeyPreviewRepository($this->pdo());
        $created = $repository->insert(
            [new PreviewTarget('web', 'home')],
            new DateTimeImmutable('2030-01-01 00:00:00', new DateTimeZone('UTC')),
        );
        $definition = $this->previewTableDefinition();
        // Bypass the JSON column check so malformed stored text reaches hydration.
        $this->pdo()->exec('ALTER TABLE maa_i18n_translation_key_previews MODIFY targets LONGTEXT NOT NULL');

        try {
            $statement = $this->pdo()->prepare('UPDATE maa_i18n_translation_key_previews SET targets = :targets WHERE id = :id');
            $statement->execute(['targets' => $targets, 'id' => $created->id]);

            try {
                $repository->getActive($created->id, new DateTimeImmutable('2029-01-01 00:00:00', new DateTimeZone('UTC')));
                self::fail('Expected invalid stored targets to raise I18nStorageException.');
            } catch (I18nStorageException $failure) {
                self::assertSame('I18n storage failure (preview.hydrateTargets).', $failure->getMessage());
                self::assertInstanceOf($cause, $failure->getPrevious());
            }
        } finally {
            // Reinstall the table from the canonical schema and prove it matches the original definition.
            $this->pdo()->exec('DROP TABLE maa_i18n_translation_key_previews');
            $sql = file_get_contents(dirname(__DIR__, 2) . '/schema/translation-key-preview.sql');
            self::assertIsString($sql);
            $this->pdo()->exec($sql);
        }

        self::assertSame($definition, $this->previewTableDefinition());
    }

    private function previewTableDefinition(): string
    {
        $statement = $this->pdo()->query('SHOW CREATE TABLE maa_i18n_translation_key_previews');
        self::assertNotFalse($statement);
        $row = $statement->fetch(\PDO::FETCH_NUM);
        self::assertIsArray($row);
        self::assertIsString($row[1] ?? null);

        // AUTO_INCREMENT depends on earlier inserts, not on the table definition.
        return (string) preg_replace('/ AUTO_INCREMENT=\d+/', '', $row[1]);
    }

    public function testRejectsInvalidActivation(): void
    {
        $clock = new PreviewTestClock();
        $service = new TranslationKeyPreviewService(new MysqlTranslationKeyPreviewRepository($this->pdo()), $clock);

        foreach ([[], [1 => new PreviewTarget('web', 'home')], ['home']] as $invalid) {
            try {
                $service->activate($invalid, $clock->now()->modify('+5 minutes'));
                self::fail('Expected invalid targets to be rejected.');
            } catch (I18nInvalidArgumentException) {
                self::assertSame(0, $this->scalarInt('SELECT COUNT(*) FROM maa_i18n_translation_key_previews'));
            }
        }

        $this->expectException(I18nInvalidArgumentException::class);
        $service->activate([new PreviewTarget('web', 'home')], $clock->now());
    }
}
