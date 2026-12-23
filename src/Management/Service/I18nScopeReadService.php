<?php

declare(strict_types=1);

namespace Maatify\I18n\Management\Service;

use Maatify\I18n\Repository\ScopeRepositoryInterface;
use Maatify\I18n\DTO\ScopeCollectionDTO;

/**
 * Lists scopes in display order, for administration and selectors.
 */
final readonly class I18nScopeReadService
{
    public function __construct(
        private ScopeRepositoryInterface $scopeRepository,
    ) {}

    /**
     * List all scopes, active and inactive. No scopes yields an empty
     * collection; storage failures propagate.
     */
    public function listScopes(): ScopeCollectionDTO
    {
        return $this->scopeRepository->listAll();
    }

    /**
     * List only active scopes. None yields an empty collection; storage
     * failures propagate.
     */
    public function listActiveScopes(): ScopeCollectionDTO
    {
        return $this->scopeRepository->listActive();
    }

}
