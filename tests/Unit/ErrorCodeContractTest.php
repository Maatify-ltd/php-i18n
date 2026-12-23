<?php

declare(strict_types=1);

namespace Maatify\I18n\Tests\Unit;

use Maatify\Exceptions\Contracts\ApiAwareExceptionInterface;
use Maatify\I18n\Enum\I18nErrorCodeEnum;
use Maatify\I18n\Exception\DomainAlreadyExistsException;
use Maatify\I18n\Exception\DomainInUseException;
use Maatify\I18n\Exception\DomainNotAllowedException;
use Maatify\I18n\Exception\DomainNotFoundException;
use Maatify\I18n\Exception\DomainScopeAlreadyAssignedException;
use Maatify\I18n\Exception\DomainScopeNotAssignedException;
use Maatify\I18n\Exception\DomainScopeViolationException;
use Maatify\I18n\Exception\I18nBusinessRuleException;
use Maatify\I18n\Exception\I18nConflictException;
use Maatify\I18n\Exception\I18nNotFoundException;
use Maatify\I18n\Exception\I18nStorageException;
use Maatify\I18n\Exception\I18nSystemException;
use Maatify\I18n\Exception\InvalidLanguageCodeException;
use Maatify\I18n\Exception\LanguageCodeAlreadyInUseException;
use Maatify\I18n\Exception\PhpDiUnavailableException;
use Maatify\I18n\Exception\ScopeAlreadyExistsException;
use Maatify\I18n\Exception\ScopeInUseException;
use Maatify\I18n\Exception\ScopeNotAllowedException;
use Maatify\I18n\Exception\ScopeNotFoundException;
use Maatify\I18n\Exception\TranslationKeyAlreadyExistsException;
use Maatify\I18n\Exception\TranslationKeyCreateFailedException;
use Maatify\I18n\Exception\TranslationKeyNotFoundException;
use Maatify\I18n\Exception\TranslationUpdateFailedException;
use Maatify\I18n\Exception\TranslationUpsertFailedException;
use Maatify\I18n\Exception\TranslationWriteFailedException;
use PHPUnit\Framework\TestCase;

/** Consumers map errors by code and category, so both are part of the public contract. */
final class ErrorCodeContractTest extends TestCase
{
    public function testEveryPublishedErrorCodeKeepsItsExceptionAndCategory(): void
    {
        $contract = [
            'SCOPE_NOT_ALLOWED' => [new ScopeNotAllowedException('ct'), I18nBusinessRuleException::class, 'BUSINESS_RULE'],
            'DOMAIN_NOT_ALLOWED' => [new DomainNotAllowedException('home'), I18nBusinessRuleException::class, 'BUSINESS_RULE'],
            'DOMAIN_SCOPE_VIOLATION' => [new DomainScopeViolationException('ct', 'home'), I18nBusinessRuleException::class, 'BUSINESS_RULE'],
            'LANGUAGE_CODE_INVALID' => [new InvalidLanguageCodeException(''), I18nBusinessRuleException::class, 'BUSINESS_RULE'],
            'TRANSLATION_KEY_ALREADY_EXISTS' => [new TranslationKeyAlreadyExistsException('ct', 'home', 'title'), I18nConflictException::class, 'CONFLICT'],
            'LANGUAGE_CODE_ALREADY_IN_USE' => [new LanguageCodeAlreadyInUseException('en'), I18nConflictException::class, 'CONFLICT'],
            'SCOPE_ALREADY_EXISTS' => [new ScopeAlreadyExistsException('ct'), I18nConflictException::class, 'CONFLICT'],
            'DOMAIN_ALREADY_EXISTS' => [new DomainAlreadyExistsException('home'), I18nConflictException::class, 'CONFLICT'],
            'SCOPE_IN_USE' => [new ScopeInUseException('ct'), I18nConflictException::class, 'CONFLICT'],
            'DOMAIN_IN_USE' => [new DomainInUseException('home'), I18nConflictException::class, 'CONFLICT'],
            'DOMAIN_SCOPE_ALREADY_ASSIGNED' => [new DomainScopeAlreadyAssignedException('ct', 'home'), I18nConflictException::class, 'CONFLICT'],
            'TRANSLATION_KEY_NOT_FOUND' => [new TranslationKeyNotFoundException(1), I18nNotFoundException::class, 'NOT_FOUND'],
            'SCOPE_NOT_FOUND' => [new ScopeNotFoundException('ct'), I18nNotFoundException::class, 'NOT_FOUND'],
            'DOMAIN_NOT_FOUND' => [new DomainNotFoundException('home'), I18nNotFoundException::class, 'NOT_FOUND'],
            'DOMAIN_SCOPE_NOT_ASSIGNED' => [new DomainScopeNotAssignedException('ct', 'home'), I18nNotFoundException::class, 'NOT_FOUND'],
            'TRANSLATION_KEY_CREATE_FAILED' => [new TranslationKeyCreateFailedException('ct', 'home', 'title'), I18nSystemException::class, 'SYSTEM'],
            'TRANSLATION_UPDATE_FAILED' => [new TranslationUpdateFailedException('update'), I18nSystemException::class, 'SYSTEM'],
            'TRANSLATION_UPSERT_FAILED' => [new TranslationUpsertFailedException(null, 1), I18nSystemException::class, 'SYSTEM'],
            'TRANSLATION_WRITE_FAILED' => [new TranslationWriteFailedException('write'), I18nSystemException::class, 'SYSTEM'],
            'STORAGE_FAILURE' => [new I18nStorageException('read'), I18nSystemException::class, 'SYSTEM'],
            'PHP_DI_UNAVAILABLE' => [new PhpDiUnavailableException('missing'), I18nSystemException::class, 'SYSTEM'],
        ];

        foreach ($contract as $code => [$exception, $categoryBase, $category]) {
            self::assertInstanceOf(ApiAwareExceptionInterface::class, $exception);
            self::assertSame($code, $exception->getErrorCode()->getValue(), $exception::class);
            self::assertInstanceOf($categoryBase, $exception);
            self::assertSame($category, $exception->getCategory()->getValue(), $exception::class);
        }

        self::assertEqualsCanonicalizing(
            array_map(static fn(I18nErrorCodeEnum $case): string => $case->value, I18nErrorCodeEnum::cases()),
            array_keys($contract),
            'Every published error code needs an entry here and in Package Reference §6.2.',
        );
    }
}
