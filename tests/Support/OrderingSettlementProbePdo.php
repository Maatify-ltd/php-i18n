<?php

declare(strict_types=1);

namespace Maatify\I18n\Tests\Support;

use PDO;
use PDOException;
use PDOStatement;

/** Injects a single kind of transaction-control failure without replacing real MySQL writes. */
final class OrderingSettlementProbePdo extends PDO
{
    /** @var list<string> */
    public array $events = [];

    private bool $failed = false;

    /** @param array{dsn: string, user: string, pass: string} $credentials */
    public function __construct(
        array $credentials,
        private readonly string $failedControl,
        private readonly ?PDOException $failure,
    ) {
        parent::__construct($credentials['dsn'], $credentials['user'], $credentials['pass'], [
            self::ATTR_ERRMODE => self::ERRMODE_EXCEPTION,
            self::ATTR_DEFAULT_FETCH_MODE => self::FETCH_ASSOC,
            self::ATTR_EMULATE_PREPARES => false,
            \Pdo\Mysql::ATTR_FOUND_ROWS => false,
        ]);
    }

    public function exec(string $statement): int|false
    {
        foreach (['SAVEPOINT', 'ROLLBACK TO SAVEPOINT', 'RELEASE SAVEPOINT'] as $control) {
            if (str_starts_with($statement, $control . ' ')) {
                return $this->fails($control) ? false : parent::exec($statement);
            }
        }

        return parent::exec($statement);
    }

    /** @param array<int, mixed> $options */
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($this->failed) {
            $this->events[] = 'PREPARE AFTER FAILED CONTROL';
        }

        return parent::prepare($query, $options);
    }

    public function beginTransaction(): bool
    {
        return !$this->fails('BEGIN') && parent::beginTransaction();
    }

    public function commit(): bool
    {
        return !$this->fails('COMMIT') && parent::commit();
    }

    public function rollBack(): bool
    {
        return !$this->fails('ROLLBACK') && parent::rollBack();
    }

    /** @throws PDOException if configured to throw for the selected control command */
    private function fails(string $control): bool
    {
        $this->events[] = $control;
        if ($control !== $this->failedControl) {
            return false;
        }

        $this->failed = true;
        if ($this->failure !== null) {
            throw $this->failure;
        }

        return true;
    }
}
