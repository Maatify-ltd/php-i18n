<?php

declare(strict_types=1);

namespace Maatify\I18n\Exception;

use Maatify\Exceptions\Contracts\ErrorCodeInterface;
use Maatify\I18n\Enum\I18nErrorCodeEnum;

/** The Host selected the optional container adapter without its dependencies. */
final class PhpDiUnavailableException extends I18nSystemException
{
    protected function defaultErrorCode(): ErrorCodeInterface
    {
        return I18nErrorCodeEnum::PHP_DI_UNAVAILABLE;
    }
}
