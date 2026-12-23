<?php

declare(strict_types=1);

namespace Maatify\I18n\Enum;

/**
 * How the governance policy treats scopes and domains that have no stored record.
 */
enum I18nPolicyModeEnum: string
{
    /** The scope and the domain must exist, be active, and be assigned to each other. */
    case STRICT = 'strict';
    /**
     * An unknown scope or domain is accepted. A known one must still be active,
     * and the assignment is required when both are known.
     */
    case PERMISSIVE = 'permissive';
}
