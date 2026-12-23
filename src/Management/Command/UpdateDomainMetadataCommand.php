<?php

declare(strict_types=1);

namespace Maatify\I18n\Management\Command;

use Maatify\I18n\Exception\I18nInvalidArgumentException;

/**
 * Intent: change the descriptive metadata of a domain. `null` leaves a
 * field untouched, so a stored description can be emptied but not reset to null.
 */
final readonly class UpdateDomainMetadataCommand
{
    /**
     * Requires a positive ID and at least one supplied field. A supplied name
     * must be non-blank and no longer than 128 characters; null leaves a field
     * unchanged.
     *
     * @throws I18nInvalidArgumentException
     */
    public function __construct(
        public int $id,
        public ?string $name = null,
        public ?string $description = null,
    ) {
        if ($id <= 0) {
            throw I18nInvalidArgumentException::notPositive('id');
        }

        if ($name === null && $description === null) {
            throw I18nInvalidArgumentException::noChange();
        }

        if ($name !== null && trim($name) === '') {
            throw I18nInvalidArgumentException::emptyField('name');
        }

        if ($name !== null && mb_strlen($name, 'UTF-8') > 128) {
            throw I18nInvalidArgumentException::tooLong('name', 128);
        }
    }
}
