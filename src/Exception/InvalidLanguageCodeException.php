<?php

declare(strict_types=1);

namespace Maatify\I18n\Exception;

use Maatify\Exceptions\Contracts\ErrorCodeInterface;
use Maatify\I18n\Enum\I18nErrorCodeEnum;

/**
 * Reports a non-null code that violates the LanguageCode technical rules (ADR-019).
 * The diagnostic length counts bytes. The Host owns language semantics.
 */
final class InvalidLanguageCodeException extends I18nBusinessRuleException
{
    public function __construct(string $languageCode)
    {
        parent::__construct(
            sprintf(
                'Invalid language code (length=%d): must be valid UTF-8 with at most 16 characters,'
                . ' and neither Unicode whitespace-only nor empty under the RC.2 trim check.',
                strlen($languageCode),
            ),
        );
    }

    protected function defaultErrorCode(): ErrorCodeInterface
    {
        return I18nErrorCodeEnum::LANGUAGE_CODE_INVALID;
    }
}
