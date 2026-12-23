<?php

declare(strict_types=1);

namespace Maatify\I18n\Management\Criteria;

use Maatify\I18n\Exception\I18nInvalidArgumentException;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;

/**
 * Paginated key filters for one required scope. Null filters are omitted and
 * the default PageRequest supplies pagination when none is provided.
 */
final readonly class KeyListCriteria
{
    /**
     * Rejects an empty or whitespace-only scope code and non-positive IDs
     * before a query is run. globalSearch matches part of the domain or key
     * part, and a blank value is ignored. The Like filters match part of their
     * column. Surrounding whitespace of the text filters is trimmed when the
     * query is built.
     *
     * @throws I18nInvalidArgumentException
     */
    public function __construct(
        public string $scopeCode,
        public ?string $globalSearch = null,
        public ?int $id = null,
        public ?string $domainLike = null,
        public ?string $keyPartLike = null,
        public PageRequest $page = new PageRequest(),
    ) {
        if (trim($scopeCode) === '') {
            throw I18nInvalidArgumentException::emptyField('scopeCode');
        }

        if ($id !== null && $id <= 0) {
            throw I18nInvalidArgumentException::notPositive('id');
        }
    }
}
