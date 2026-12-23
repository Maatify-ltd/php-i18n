<?php

declare(strict_types=1);

namespace Maatify\I18n\Management\Service;

use Maatify\I18n\DTO\DomainAssignmentDTO;
use Maatify\I18n\DTO\DomainDTO;
use Maatify\I18n\DTO\DomainOptionCollectionDTO;
use Maatify\I18n\DTO\KeyTranslationSummaryDTO;
use Maatify\I18n\DTO\LanguageTranslationValueDTO;
use Maatify\I18n\DTO\ScopeDTO;
use Maatify\I18n\DTO\TranslationGridRowDTO;
use Maatify\I18n\DTO\TranslationKeyDTO;
use Maatify\I18n\Exception\DomainNotFoundException;
use Maatify\I18n\Exception\I18nInvalidArgumentException;
use Maatify\I18n\Exception\ScopeNotFoundException;
use Maatify\I18n\Exception\TranslationKeyNotFoundException;
use Maatify\I18n\Management\Criteria\DomainKeySummaryCriteria;
use Maatify\I18n\Management\Criteria\DomainListCriteria;
use Maatify\I18n\Management\Criteria\DomainTranslationGridCriteria;
use Maatify\I18n\Management\Criteria\KeyListCriteria;
use Maatify\I18n\Management\Criteria\LanguageTranslationValuesCriteria;
use Maatify\I18n\Management\Criteria\ScopeDomainListCriteria;
use Maatify\I18n\Management\Criteria\ScopeListCriteria;
use Maatify\I18n\Repository\DomainRepositoryInterface;
use Maatify\I18n\Repository\DomainScopeRepositoryInterface;
use Maatify\I18n\Repository\ScopeRepositoryInterface;
use Maatify\I18n\Repository\TranslationKeyRepositoryInterface;
use Maatify\I18n\Repository\TranslationQueryRepositoryInterface;
use Maatify\PhpPersistence\Pagination\DTO\PageResultDTO;

/**
 * Management read API: details and paginated lists of the Package-owned state.
 *
 * Read-only. Not-found for a requested identity is an exception. Lists do not
 * check that their parent scope or domain has a record. Pagination mechanics come from
 * maatify/php-persistence (PageResultDTO); the Host adapts the result to its own
 * response contract.
 */
final readonly class I18nManagementReadService
{
    public function __construct(
        private ScopeRepositoryInterface $scopes,
        private DomainRepositoryInterface $domains,
        private DomainScopeRepositoryInterface $domainScopes,
        private TranslationKeyRepositoryInterface $keys,
        private TranslationQueryRepositoryInterface $queries,
    ) {}

    /**
     * @throws ScopeNotFoundException
     * @throws I18nInvalidArgumentException when id is not positive
     */
    public function getScope(int $id): ScopeDTO
    {
        if ($id <= 0) {
            throw I18nInvalidArgumentException::notPositive('id');
        }

        return $this->scopes->getById($id) ?? throw new ScopeNotFoundException((string) $id);
    }

    /**
     * @throws ScopeNotFoundException
     */
    public function getScopeByCode(string $code): ScopeDTO
    {
        return $this->scopes->getByCode($code) ?? throw new ScopeNotFoundException($code);
    }

    /**
     * @return PageResultDTO<ScopeDTO>
     */
    public function searchScopes(ScopeListCriteria $criteria): PageResultDTO
    {
        return $this->scopes->search($criteria);
    }

    /**
     * @throws DomainNotFoundException
     * @throws I18nInvalidArgumentException when id is not positive
     */
    public function getDomain(int $id): DomainDTO
    {
        if ($id <= 0) {
            throw I18nInvalidArgumentException::notPositive('id');
        }

        return $this->domains->getById($id) ?? throw new DomainNotFoundException((string) $id);
    }

    /**
     * @return PageResultDTO<DomainDTO>
     */
    public function searchDomains(DomainListCriteria $criteria): PageResultDTO
    {
        return $this->domains->search($criteria);
    }

    /**
     * Domains with their assignment flag for one scope.
     *
     * @return PageResultDTO<DomainAssignmentDTO>
     */
    public function searchScopeDomains(ScopeDomainListCriteria $criteria): PageResultDTO
    {
        return $this->domains->pageWithAssignment($criteria);
    }

    /**
     * Whether the domain is assigned to the scope.
     */
    public function isDomainAssigned(string $scopeCode, string $domainCode): bool
    {
        return $this->domainScopes->isDomainAllowedForScope($scopeCode, $domainCode);
    }

    /**
     * (code, name) of the domains assigned to the scope, for selectors.
     */
    public function listDomainOptionsForScope(string $scopeCode): DomainOptionCollectionDTO
    {
        return $this->domainScopes->listDomainOptionsForScope($scopeCode);
    }

    /**
     * @throws TranslationKeyNotFoundException
     * @throws I18nInvalidArgumentException when keyId is not positive
     */
    public function getKey(int $keyId): TranslationKeyDTO
    {
        if ($keyId <= 0) {
            throw I18nInvalidArgumentException::notPositive('keyId');
        }

        return $this->keys->getById($keyId) ?? throw new TranslationKeyNotFoundException($keyId);
    }

    /**
     * @return PageResultDTO<TranslationKeyDTO>
     */
    public function searchKeys(KeyListCriteria $criteria): PageResultDTO
    {
        return $this->keys->search($criteria);
    }

    /**
     * @return PageResultDTO<KeyTranslationSummaryDTO>
     */
    public function pageDomainKeySummaries(DomainKeySummaryCriteria $criteria): PageResultDTO
    {
        return $this->queries->pageDomainKeySummaries($criteria);
    }

    /**
     * @return PageResultDTO<TranslationGridRowDTO>
     */
    public function pageDomainTranslationGrid(DomainTranslationGridCriteria $criteria): PageResultDTO
    {
        return $this->queries->pageDomainTranslationGrid($criteria);
    }

    /**
     * @return PageResultDTO<LanguageTranslationValueDTO>
     */
    public function pageLanguageTranslationValues(LanguageTranslationValuesCriteria $criteria): PageResultDTO
    {
        return $this->queries->pageLanguageTranslationValues($criteria);
    }
}
