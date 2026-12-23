<?php

declare(strict_types=1);

namespace Maatify\I18n\Management\Service;

use Maatify\I18n\Repository\DomainRepositoryInterface;
use Maatify\I18n\Repository\DomainScopeRepositoryInterface;
use Maatify\I18n\DTO\DomainCollectionDTO;

/**
 * Reads the domains assigned to a scope, for selectors.
 */
final readonly class I18nDomainReadService
{
    public function __construct(
        private DomainRepositoryInterface $domainRepository,
        private DomainScopeRepositoryInterface $domainScopeRepository,
    ) {}

    /**
     * List the active domains assigned to a scope, in display order.
     *
     * Only the stored assignments of the scope code are read: neither the
     * existence nor the active state of the scope record is checked. The
     * collection is empty when no assignment leads to an active domain. Storage
     * failures propagate.
     */
    public function listDomainsForScope(string $scopeCode): DomainCollectionDTO
    {
        // 1) Get allowed domain codes for scope
        $domainCodes = $this->domainScopeRepository
            ->listDomainsForScope($scopeCode);

        if ($domainCodes === []) {
            return new DomainCollectionDTO([]);
        }

        // 2) Resolve full domain records
        return $this->domainRepository
            ->listByCodes($domainCodes);
    }
}
